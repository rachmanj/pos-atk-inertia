<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\CashierShift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class EmployeePerformanceController extends Controller
{
    private const BULAN_ID = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    private const BULAN_SINGKAT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    public function index(Request $request)
    {
        $user = $request->user();

        abort_unless($user->can('reports.employee_performance'), 403);

        $request->validate([
            'mode' => 'nullable|in:monthly,weekly,range',
            'bulan' => 'nullable|date_format:Y-m',
            'tanggal' => 'nullable|date',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $mode = $request->input('mode', 'monthly');
        $now = Carbon::now();

        if ($mode === 'weekly') {
            $tanggalInput = $request->filled('tanggal')
                ? $request->tanggal
                : $now->toDateString();
            $anchor = Carbon::parse($tanggalInput);
            $start = $anchor->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
            $end = $anchor->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay();
            $bulanFilter = '';
            $tanggalFilter = $tanggalInput;
            $startDateFilter = $start->toDateString();
            $endDateFilter = $end->toDateString();
        } elseif ($mode === 'range') {
            $startDateFilter = $request->filled('start_date')
                ? $request->start_date
                : $now->toDateString();
            $endDateFilter = $request->filled('end_date')
                ? $request->end_date
                : $now->toDateString();
            $start = Carbon::parse($startDateFilter)->startOfDay();
            $end = Carbon::parse($endDateFilter)->endOfDay();
            $bulanFilter = '';
            $tanggalFilter = '';
        } else {
            $mode = 'monthly';
            $bulanFilter = $request->filled('bulan')
                ? $request->bulan
                : $now->format('Y-m');
            $monthAnchor = Carbon::parse($bulanFilter . '-01');
            $start = $monthAnchor->copy()->startOfMonth();
            $end = $monthAnchor->copy()->endOfMonth();
            $tanggalFilter = '';
            $startDateFilter = $start->toDateString();
            $endDateFilter = $end->toDateString();
        }

        $filters = [
            'mode' => $mode,
            'bulan' => $bulanFilter,
            'tanggal' => $tanggalFilter,
            'start_date' => $startDateFilter,
            'end_date' => $endDateFilter,
            'label_periode' => $this->buildLabelPeriode($mode, $start, $end),
        ];

        $salesByCashier = $this->fetchSalesByCashier($start, $end);
        $profitByCashier = $this->fetchProfitByCashier($start, $end);
        $shiftStatsByUser = $this->fetchShiftStatsByUser($start, $end);

        $users = User::query()
            ->with('roles')
            ->orderBy('name')
            ->get(['id', 'name', 'monthly_sales_target']);

        $rows = $users->map(function (User $employee) use (
            $salesByCashier,
            $profitByCashier,
            $shiftStatsByUser,
            $mode
        ) {
            $userId = $employee->id;
            $sales = $salesByCashier[$userId] ?? null;
            $omzetToko = (int) ($sales->omzet_toko ?? 0);
            $omzetPpob = (int) ($sales->omzet_ppob ?? 0);
            $omzetTotal = $omzetToko + $omzetPpob;
            $transaksi = (int) ($sales->transaksi ?? 0);
            $laba = (int) ($profitByCashier[$userId]->laba ?? 0);
            $shiftRow = $shiftStatsByUser[$userId] ?? [
                'shift' => 0,
                'selisih_kas' => 0,
                'jam_kerja_menit' => 0,
                'ada_shift_berjalan' => false,
            ];

            $target = $employee->monthly_sales_target !== null
                ? (int) $employee->monthly_sales_target
                : null;

            $pencapaianPersen = null;
            if ($mode === 'monthly' && $target !== null && $target > 0) {
                $pencapaianPersen = (int) round(($omzetTotal / $target) * 100);
            }

            return [
                'user_id' => $userId,
                'name' => $employee->name,
                'role' => $employee->roles->first()?->name ?? '',
                'omzet_toko' => $omzetToko,
                'omzet_ppob' => $omzetPpob,
                'omzet_total' => $omzetTotal,
                'transaksi' => $transaksi,
                'rata_rata' => (int) round($omzetTotal / max($transaksi, 1)),
                'laba' => $laba,
                'jam_kerja_menit' => (int) $shiftRow['jam_kerja_menit'],
                'shift' => (int) $shiftRow['shift'],
                'selisih_kas' => (int) $shiftRow['selisih_kas'],
                'ada_shift_berjalan' => (bool) $shiftRow['ada_shift_berjalan'],
                'target' => $target,
                'pencapaian_persen' => $pencapaianPersen,
                'peringkat' => 0,
            ];
        });

        $karyawan = $rows
            ->sortByDesc(fn (array $row) => [$row['omzet_total'], $row['transaksi']])
            ->values()
            ->map(function (array $row, int $index) {
                $row['peringkat'] = $index + 1;

                return $row;
            });

        $totalOmzetToko = (int) $karyawan->sum('omzet_toko');
        $totalOmzetPpob = (int) $karyawan->sum('omzet_ppob');
        $totalOmzet = $totalOmzetToko + $totalOmzetPpob;
        $totalTransaksi = (int) $karyawan->sum('transaksi');
        $totalLaba = (int) $karyawan->sum('laba');
        $totalJamKerja = (int) $karyawan->sum('jam_kerja_menit');
        $totalShift = (int) $karyawan->sum('shift');
        $totalSelisihKas = (int) $karyawan->sum('selisih_kas');

        $ringkasan = [
            'omzet_toko' => $totalOmzetToko,
            'omzet_ppob' => $totalOmzetPpob,
            'omzet_total' => $totalOmzet,
            'transaksi' => $totalTransaksi,
            'rata_rata' => (int) round($totalOmzet / max($totalTransaksi, 1)),
            'laba' => $totalLaba,
            'jam_kerja_menit' => $totalJamKerja,
            'shift' => $totalShift,
            'selisih_kas' => $totalSelisihKas,
            'jumlah_karyawan' => $karyawan->count(),
        ];

        $trenHarian = $this->buildTrenHarian($start, $end);

        return Inertia::render('Account/Reports/EmployeePerformance', [
            'filters' => $filters,
            'ringkasan' => $ringkasan,
            'karyawan' => $karyawan,
            'tren_harian' => $trenHarian,
        ]);
    }

    private function applyPaidTransactionPeriod($query, Carbon $start, Carbon $end): void
    {
        $query
            ->where('t.payment_status', 'paid')
            ->where('t.status', '<>', 'voided')
            ->whereBetween(
                DB::raw('COALESCE(t.paid_at, t.created_at)'),
                [$start, $end]
            );
    }

    /**
     * @return array<int, object>
     */
    private function fetchSalesByCashier(Carbon $start, Carbon $end): array
    {
        $rows = DB::table('transactions as t')
            ->leftJoin('transaction_details as d', 'd.transaction_id', '=', 't.id')
            ->leftJoin('products as p', 'p.id', '=', 'd.product_id')
            ->tap(fn ($query) => $this->applyPaidTransactionPeriod($query, $start, $end))
            ->groupBy('t.cashier_id')
            ->selectRaw('t.cashier_id as user_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN p.product_type <> ? THEN d.subtotal ELSE 0 END), 0) as omzet_toko', ['ppob'])
            ->selectRaw('COALESCE(SUM(CASE WHEN p.product_type = ? THEN d.subtotal ELSE 0 END), 0) as omzet_ppob', ['ppob'])
            ->selectRaw('COUNT(DISTINCT t.id) as transaksi')
            ->get();

        return $rows->keyBy('user_id')->all();
    }

    /**
     * @return array<int, object>
     */
    private function fetchProfitByCashier(Carbon $start, Carbon $end): array
    {
        $rows = DB::table('profits')
            ->join('transactions as t', 't.id', '=', 'profits.transaction_id')
            ->tap(fn ($query) => $this->applyPaidTransactionPeriod($query, $start, $end))
            ->groupBy('t.cashier_id')
            ->selectRaw('t.cashier_id as user_id')
            ->selectRaw('COALESCE(SUM(profits.profit_amount), 0) as laba')
            ->get();

        return $rows->keyBy('user_id')->all();
    }

    /**
     * @return array<int, array{shift: int, selisih_kas: int, jam_kerja_menit: int, ada_shift_berjalan: bool}>
     */
    private function fetchShiftStatsByUser(Carbon $start, Carbon $end): array
    {
        $shifts = CashierShift::query()
            ->whereBetween('opened_at', [$start, $end])
            ->get(['user_id', 'opened_at', 'closed_at', 'difference']);

        $stats = [];
        $now = Carbon::now();

        foreach ($shifts as $shift) {
            $userId = $shift->user_id;
            if (! isset($stats[$userId])) {
                $stats[$userId] = [
                    'shift' => 0,
                    'selisih_kas' => 0,
                    'jam_kerja_menit' => 0,
                    'ada_shift_berjalan' => false,
                ];
            }

            $stats[$userId]['shift']++;
            $stats[$userId]['selisih_kas'] += (int) ($shift->difference ?? 0);

            $openedAt = Carbon::parse($shift->opened_at);
            $closedAt = $shift->closed_at ? Carbon::parse($shift->closed_at) : $now;
            if ($shift->closed_at === null) {
                $stats[$userId]['ada_shift_berjalan'] = true;
            }

            $stats[$userId]['jam_kerja_menit'] += (int) $openedAt->diffInMinutes($closedAt);
        }

        return $stats;
    }

    /**
     * @return list<array{tanggal: string, omzet_toko: int, omzet_ppob: int, transaksi: int}>
     */
    private function buildTrenHarian(Carbon $start, Carbon $end): array
    {
        $rows = DB::table('transactions as t')
            ->leftJoin('transaction_details as d', 'd.transaction_id', '=', 't.id')
            ->leftJoin('products as p', 'p.id', '=', 'd.product_id')
            ->tap(fn ($query) => $this->applyPaidTransactionPeriod($query, $start, $end))
            ->groupBy(DB::raw('DATE(COALESCE(t.paid_at, t.created_at))'))
            ->orderBy('tanggal')
            ->selectRaw('DATE(COALESCE(t.paid_at, t.created_at)) as tanggal')
            ->selectRaw('COALESCE(SUM(CASE WHEN p.product_type <> ? THEN d.subtotal ELSE 0 END), 0) as omzet_toko', ['ppob'])
            ->selectRaw('COALESCE(SUM(CASE WHEN p.product_type = ? THEN d.subtotal ELSE 0 END), 0) as omzet_ppob', ['ppob'])
            ->selectRaw('COUNT(DISTINCT t.id) as transaksi')
            ->get()
            ->keyBy('tanggal');

        $tren = [];
        $cursor = $start->copy()->startOfDay();
        $lastDay = $end->copy()->startOfDay();

        while ($cursor->lte($lastDay)) {
            $tanggal = $cursor->toDateString();
            $row = $rows->get($tanggal);

            $tren[] = [
                'tanggal' => $tanggal,
                'omzet_toko' => (int) ($row->omzet_toko ?? 0),
                'omzet_ppob' => (int) ($row->omzet_ppob ?? 0),
                'transaksi' => (int) ($row->transaksi ?? 0),
            ];

            $cursor->addDay();
        }

        return $tren;
    }

    private function buildLabelPeriode(string $mode, Carbon $start, Carbon $end): string
    {
        if ($mode === 'monthly') {
            $bulan = self::BULAN_ID[(int) $start->month] ?? $start->format('F');

            return $bulan . ' ' . $start->year;
        }

        if ($mode === 'weekly') {
            $d1 = $start->day;
            $d2 = $end->day;
            if ($start->month === $end->month && $start->year === $end->year) {
                $mon = self::BULAN_SINGKAT[(int) $start->month] ?? $start->format('M');

                return "Minggu {$d1}–{$d2} {$mon} {$start->year}";
            }

            $mon1 = self::BULAN_SINGKAT[(int) $start->month] ?? $start->format('M');
            $mon2 = self::BULAN_SINGKAT[(int) $end->month] ?? $end->format('M');

            return "Minggu {$d1} {$mon1} – {$d2} {$mon2} {$end->year}";
        }

        $fmt = fn (Carbon $date) => sprintf(
            '%d %s %d',
            $date->day,
            self::BULAN_SINGKAT[(int) $date->month] ?? $date->format('M'),
            $date->year
        );

        return $fmt($start) . ' – ' . $fmt($end);
    }
}