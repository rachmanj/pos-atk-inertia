<?php

namespace Tests\Feature;

use App\Models\RestockList;
use App\Models\RestockListItem;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PosTestHelpers;
use Tests\TestCase;

class RestockListTest extends TestCase
{
    use PosTestHelpers;
    use RefreshDatabase;

    private function seedRestockPermissions(): void
    {
        $this->seedPermissions([
            'restock_lists.index',
            'restock_lists.create',
            'restock_lists.check',
            'restock_lists.close',
        ]);
    }

    private function createAdminWithRestockPermissions(): User
    {
        $this->seedRestockPermissions();

        $role = Role::findOrCreate(config('roles.admin', 'admin'));
        $role->syncPermissions(Permission::all());

        $user = User::create([
            'name' => 'Test Admin',
            'username' => 'admin-restock-' . uniqid(),
            'email' => 'admin-restock-' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
        ]);

        $user->assignRole($role);

        return $user;
    }

    private function createCashierWithRestockPermissions(): User
    {
        return $this->createCashierUser([
            'restock_lists.index',
            'restock_lists.create',
        ]);
    }

    public function test_cashier_can_add_free_text_item(): void
    {
        $cashier = $this->createCashierWithRestockPermissions();

        $response = $this->actingAs($cashier)->post(route('account.restock-lists.items.store'), [
            'name' => 'Kertas HVS A4',
            'unit' => 'rim',
            'qty' => 2,
            'note' => 'Stok tipis',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('restock_list_items', [
            'name' => 'Kertas HVS A4',
            'unit' => 'rim',
            'qty' => 2,
            'created_by' => $cashier->id,
            'state' => 'pending',
        ]);

        $this->assertDatabaseCount('restock_lists', 1);
    }

    public function test_adding_same_product_twice_increments_qty(): void
    {
        $cashier = $this->createCashierWithRestockPermissions();
        ['product' => $product] = $this->createPhysicalProduct([
            'title' => 'Produk Duplikat Test',
        ]);

        $this->actingAs($cashier)->post(route('account.restock-lists.items.store'), [
            'product_id' => $product->id,
            'qty' => 3,
        ])->assertRedirect();

        $this->actingAs($cashier)->post(route('account.restock-lists.items.store'), [
            'product_id' => $product->id,
            'qty' => 5,
        ])->assertRedirect();

        $list = RestockList::query()->whereDate('list_date', today())->first();
        $this->assertNotNull($list);

        $this->assertDatabaseCount('restock_list_items', 1);
        $this->assertDatabaseHas('restock_list_items', [
            'restock_list_id' => $list->id,
            'product_id' => $product->id,
            'qty' => 8,
        ]);
    }

    public function test_cashier_cannot_delete_another_cashiers_pending_item(): void
    {
        $cashierA = $this->createCashierWithRestockPermissions();
        $cashierB = $this->createCashierWithRestockPermissions();

        $this->actingAs($cashierA)->post(route('account.restock-lists.items.store'), [
            'name' => 'Item Milik Kasir A',
            'qty' => 1,
        ])->assertRedirect();

        $item = RestockListItem::query()->first();
        $this->assertNotNull($item);

        $this->actingAs($cashierB)
            ->delete(route('account.restock-lists.items.destroy', $item))
            ->assertForbidden();

        $this->assertDatabaseHas('restock_list_items', ['id' => $item->id]);
    }

    public function test_admin_with_check_permission_can_delete_another_users_item(): void
    {
        $cashier = $this->createCashierWithRestockPermissions();
        $admin = $this->createAdminWithRestockPermissions();

        $this->actingAs($cashier)->post(route('account.restock-lists.items.store'), [
            'name' => 'Item untuk dihapus admin',
            'qty' => 1,
        ])->assertRedirect();

        $item = RestockListItem::query()->first();

        $this->actingAs($admin)
            ->delete(route('account.restock-lists.items.destroy', $item))
            ->assertRedirect();

        $this->assertDatabaseMissing('restock_list_items', ['id' => $item->id]);
    }

    private function seedStockAlertSettings(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'stock_alert.threshold'],
            ['value' => '10', 'group' => 'stock_alert'],
        );

        Setting::query()->updateOrCreate(
            ['key' => 'stock_alert.product_ids'],
            ['value' => '', 'group' => 'stock_alert'],
        );

        Setting::query()->updateOrCreate(
            ['key' => 'stock_alert.keyword'],
            ['value' => 'METERAI', 'group' => 'stock_alert'],
        );
    }

    public function test_cashier_cannot_patch_state_or_close_list(): void
    {
        $cashier = $this->createCashierWithRestockPermissions();

        $this->actingAs($cashier)->post(route('account.restock-lists.items.store'), [
            'name' => 'Item uji akses',
            'qty' => 1,
        ])->assertRedirect();

        $item = RestockListItem::query()->first();
        $this->assertNotNull($item);

        $this->actingAs($cashier)
            ->patch(route('account.restock-lists.items.state', $item), [
                'state' => 'bought',
            ])
            ->assertForbidden();

        $this->actingAs($cashier)
            ->post(route('account.restock-lists.close'))
            ->assertForbidden();
    }

    public function test_admin_can_mark_item_bought(): void
    {
        $cashier = $this->createCashierWithRestockPermissions();
        $admin = $this->createAdminWithRestockPermissions();

        $this->actingAs($cashier)->post(route('account.restock-lists.items.store'), [
            'name' => 'Barang untuk dibeli',
            'qty' => 1,
        ])->assertRedirect();

        $item = RestockListItem::query()->first();
        $this->assertNotNull($item);

        $this->actingAs($admin)
            ->patch(route('account.restock-lists.items.state', $item), [
                'state' => 'bought',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('restock_list_items', [
            'id' => $item->id,
            'state' => 'bought',
            'state_changed_by' => $admin->id,
        ]);
    }

    public function test_admin_can_close_todays_list(): void
    {
        $admin = $this->createAdminWithRestockPermissions();

        $this->actingAs($admin)->post(route('account.restock-lists.items.store'), [
            'name' => 'Item sebelum tutup',
            'qty' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)
            ->post(route('account.restock-lists.close'))
            ->assertRedirect();

        $list = RestockList::query()->whereDate('list_date', today())->first();
        $this->assertNotNull($list);
        $this->assertSame('closed', $list->status);
        $this->assertSame($admin->id, (int) $list->closed_by);
    }

    public function test_low_stock_endpoint_is_idempotent_and_filters_monitored_products(): void
    {
        $this->seedStockAlertSettings();

        $cashier = $this->createCashierWithRestockPermissions();

        ['product' => $meterai] = $this->createPhysicalProduct([
            'title' => 'METERAI 10000',
            'stock' => 3,
        ]);

        $this->createPhysicalProduct([
            'title' => 'Pulpen Standard',
            'stock' => 3,
        ]);

        $this->actingAs($cashier)
            ->post(route('account.restock-lists.low-stock'))
            ->assertRedirect();

        $this->assertDatabaseCount('restock_list_items', 1);
        $this->assertDatabaseHas('restock_list_items', [
            'product_id' => $meterai->id,
            'qty' => 1,
            'state' => 'pending',
        ]);

        $this->actingAs($cashier)
            ->post(route('account.restock-lists.low-stock'))
            ->assertRedirect();

        $this->assertDatabaseCount('restock_list_items', 1);
    }
}