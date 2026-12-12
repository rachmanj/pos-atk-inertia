<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\RestockList;
use App\Models\RestockListItem;
use App\Services\StockAlertService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class RestockListController extends Controller
{
    public function index(Request $request, StockAlertService $stockAlertService)
    {
        $user = $request->user();
        $today = today();

        $list = RestockList::query()->firstOrNew(['list_date' => $today]);

        if ($list->exists) {
            $list->load([
                'closedByUser:id,name',
                'items' => fn ($query) => $query
                    ->with([
                        'product:id,title,stock,unit',
                        'creator:id,name',
                    ])
                    ->orderBy('id'),
            ]);
        }

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('title')
            ->limit(200)
            ->get(['id', 'title', 'stock', 'unit']);

        $threshold = $stockAlertService->threshold();
        $alertProductIds = $stockAlertService->alertProductIds();

        $lowStockCount = $alertProductIds === []
            ? 0
            : Product::query()
                ->whereIn('id', $alertProductIds)
                ->where('is_active', true)
                ->where('stock', '<=', $threshold)
                ->count();

        $items = $list->exists
            ? $list->items->map(fn (RestockListItem $item) => $this->serializeItem($item, $user))
            : collect();

        $listPayload = [
            'id' => $list->id,
            'list_date' => ($list->list_date ?? $today)->toDateString(),
            'status' => $list->exists ? $list->status : 'open',
            'note' => $list->note,
            'items' => $items->values()->all(),
        ];

        if ($list->exists && $list->status === 'closed') {
            $listPayload['closed_at'] = $list->closed_at?->toDateTimeString();
            $listPayload['closed_by'] = $list->closedByUser?->name;
        }

        return Inertia::render('Account/RestockList/Index', [
            'list' => $listPayload,
            'products' => $products,
            'lowStockCount' => $lowStockCount,
            'threshold' => $threshold,
            'can' => [
                'create' => $user->can('restock_lists.create'),
                'check' => $user->can('restock_lists.check'),
                'close' => $user->can('restock_lists.close'),
            ],
        ]);
    }

    public function storeItem(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'nullable|exists:products,id',
            'name' => 'nullable|string|max:150',
            'unit' => 'nullable|string|max:30',
            'qty' => 'required|integer|min:1|max:9999',
            'note' => 'nullable|string|max:255',
        ], [
            'product_id.exists' => 'Produk tidak ditemukan.',
            'name.max' => 'Nama barang maksimal 150 karakter.',
            'unit.max' => 'Satuan maksimal 30 karakter.',
            'qty.required' => 'Jumlah wajib diisi.',
            'qty.integer' => 'Jumlah harus berupa angka.',
            'qty.min' => 'Jumlah minimal 1.',
            'qty.max' => 'Jumlah maksimal 9999.',
            'note.max' => 'Catatan maksimal 255 karakter.',
        ]);

        if (empty($validated['product_id']) && empty($validated['name'])) {
            throw ValidationException::withMessages([
                'name' => 'Pilih produk dari daftar atau isi nama barang.',
            ]);
        }

        $list = RestockList::query()->firstOrCreate(
            ['list_date' => today()],
            ['status' => 'open'],
        );

        if ($list->status === 'closed') {
            throw ValidationException::withMessages([
                'list' => 'Daftar belanja hari ini sudah ditutup.',
            ]);
        }

        $user = $request->user();
        $product = null;

        if (! empty($validated['product_id'])) {
            $product = Product::query()->find($validated['product_id']);
        }

        $existing = null;
        if (! empty($validated['product_id'])) {
            $existing = RestockListItem::query()
                ->where('restock_list_id', $list->id)
                ->where('product_id', $validated['product_id'])
                ->first();
        }

        if ($existing !== null) {
            $existing->qty += (int) $validated['qty'];

            if ($product !== null) {
                if (empty($existing->name)) {
                    $existing->name = $product->title;
                }
                if (empty($existing->unit)) {
                    $existing->unit = $product->unit;
                }
            }

            if (! empty($validated['note'])) {
                $existing->note = $validated['note'];
            }

            $existing->save();
        } else {
            $name = $validated['name'] ?? null;
            $unit = $validated['unit'] ?? null;

            if ($product !== null) {
                $name = $name ?: $product->title;
                $unit = $unit ?: $product->unit;
            }

            RestockListItem::query()->create([
                'restock_list_id' => $list->id,
                'product_id' => $validated['product_id'] ?? null,
                'name' => $name,
                'unit' => $unit,
                'qty' => (int) $validated['qty'],
                'note' => $validated['note'] ?? null,
                'state' => 'pending',
                'created_by' => $user->id,
            ]);
        }

        return back()->with('success', 'Barang berhasil ditambahkan ke daftar belanja.');
    }

    public function destroyItem(Request $request, RestockListItem $item)
    {
        $item->load('restockList');
        $list = $item->restockList;

        if ($list->status === 'closed') {
            throw ValidationException::withMessages([
                'list' => 'Daftar belanja hari ini sudah ditutup.',
            ]);
        }

        if ($item->state !== 'pending') {
            throw ValidationException::withMessages([
                'item' => 'Hanya barang yang belum dibeli yang dapat dihapus.',
            ]);
        }

        $user = $request->user();
        $isOwner = (int) $item->created_by === (int) $user->id;
        $canCheck = $user->can('restock_lists.check');

        if (! $isOwner && ! $canCheck) {
            abort(403, 'Anda tidak berhak menghapus barang ini.');
        }

        $item->delete();

        return back()->with('success', 'Barang berhasil dihapus dari daftar.');
    }

    public function state(Request $request, RestockListItem $item)
    {
        $validated = $request->validate([
            'state' => 'required|in:pending,bought,unavailable',
        ], [
            'state.required' => 'Status wajib dipilih.',
            'state.in' => 'Status tidak valid.',
        ]);

        $item->load('restockList');
        $list = $item->restockList;

        if ($list->status === 'closed') {
            throw ValidationException::withMessages([
                'list' => 'Daftar belanja hari ini sudah ditutup.',
            ]);
        }

        $user = $request->user();

        $item->state = $validated['state'];
        $item->state_changed_at = now();
        $item->state_changed_by = $user->id;
        $item->save();

        $message = match ($validated['state']) {
            'bought' => 'Barang ditandai sudah dibeli.',
            'unavailable' => 'Barang ditandai tidak ada.',
            default => 'Barang dikembalikan ke belum dibeli.',
        };

        return back()->with('success', $message);
    }

    public function close(Request $request)
    {
        $list = RestockList::query()->firstOrCreate(
            ['list_date' => today()],
            ['status' => 'open'],
        );

        if ($list->status === 'closed') {
            throw ValidationException::withMessages([
                'list' => 'Daftar belanja hari ini sudah ditutup.',
            ]);
        }

        $user = $request->user();

        $list->status = 'closed';
        $list->closed_at = now();
        $list->closed_by = $user->id;
        $list->save();

        return back()->with('success', 'Daftar belanja ditutup.');
    }

    public function lowStock(Request $request, StockAlertService $stockAlertService)
    {
        $list = RestockList::query()->firstOrCreate(
            ['list_date' => today()],
            ['status' => 'open'],
        );

        if ($list->status === 'closed') {
            throw ValidationException::withMessages([
                'list' => 'Daftar belanja hari ini sudah ditutup.',
            ]);
        }

        $productIds = $stockAlertService->alertProductIds();
        $threshold = $stockAlertService->threshold();

        if ($productIds === []) {
            return back()->with('success', 'Tidak ada barang stok menipis yang perlu ditambahkan.');
        }

        $candidates = Product::query()
            ->whereIn('id', $productIds)
            ->where('is_active', true)
            ->where('stock', '<=', $threshold)
            ->orderBy('title')
            ->get();

        $existingProductIds = RestockListItem::query()
            ->where('restock_list_id', $list->id)
            ->whereNotNull('product_id')
            ->pluck('product_id')
            ->flip();

        $user = $request->user();
        $added = 0;

        foreach ($candidates as $product) {
            if ($existingProductIds->has($product->id)) {
                continue;
            }

            RestockListItem::query()->create([
                'restock_list_id' => $list->id,
                'product_id' => $product->id,
                'name' => $product->title,
                'unit' => $product->unit,
                'qty' => 1,
                'state' => 'pending',
                'created_by' => $user->id,
            ]);

            $existingProductIds->put($product->id, true);
            $added++;
        }

        if ($added === 0) {
            return back()->with('success', 'Tidak ada barang stok menipis yang perlu ditambahkan.');
        }

        return back()->with(
            'success',
            $added . ' barang dari stok menipis ditambahkan.',
        );
    }

    private function serializeItem(RestockListItem $item, $user): array
    {
        $isOwner = (int) $item->created_by === (int) $user->id;
        $canCheck = $user->can('restock_lists.check');

        return [
            'id' => $item->id,
            'product_id' => $item->product_id,
            'name' => $item->name,
            'unit' => $item->unit,
            'qty' => $item->qty,
            'note' => $item->note,
            'state' => $item->state,
            'product' => $item->product,
            'creator' => $item->creator,
            'can_delete' => $item->state === 'pending' && ($isOwner || $canCheck),
        ];
    }
}