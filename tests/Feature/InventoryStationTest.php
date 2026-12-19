<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashTransaction;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryStationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $spv;

    private User $kitchen;

    private User $bar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->spv = User::create(['name' => 'SPV', 'username' => 'spv', 'password' => 'password123', 'role' => 'spv']);
        $this->kitchen = User::create(['name' => 'Kitchen', 'username' => 'kitchen', 'password' => 'password123', 'role' => 'kitchen']);
        $this->bar = User::create(['name' => 'Bar', 'username' => 'bar', 'password' => 'password123', 'role' => 'bar']);
    }

    public function test_kitchen_dan_bar_hanya_melihat_bahan_stationnya_dan_shared(): void
    {
        Ingredient::create(['name' => 'Beras', 'station' => 'kitchen', 'base_unit' => 'g', 'pack_size' => 1000, 'stock_qty' => 5000]);
        Ingredient::create(['name' => 'Susu UHT', 'station' => 'shared', 'base_unit' => 'ml', 'pack_size' => 1000, 'stock_qty' => 3000]);
        Ingredient::create(['name' => 'Sirup', 'station' => 'bar', 'base_unit' => 'ml', 'pack_size' => 1000, 'stock_qty' => 2000]);

        $this->actingAs($this->kitchen)->get(route('inventory.index'))
            ->assertOk()->assertSee('Beras')->assertSee('Susu UHT')->assertDontSee('Sirup');

        $this->actingAs($this->bar)->get(route('inventory.index'))
            ->assertOk()->assertSee('Sirup')->assertSee('Susu UHT')->assertDontSee('Beras');
    }

    public function test_kitchen_menambah_bahan_sendiri_tidak_bisa_station_lain(): void
    {
        $this->actingAs($this->kitchen)->post(route('inventory.ingredients.store'), [
            'name' => 'Kentang',
            'base_unit' => 'g',
            'pack_size' => 1000,
            'pack_label' => '1 kg',
            'min_stock' => 500,
        ])->assertRedirect();

        $this->assertDatabaseHas('ingredients', ['name' => 'Kentang', 'station' => 'kitchen']);

        $barIngredient = Ingredient::create(['name' => 'Kopi', 'station' => 'bar', 'base_unit' => 'g', 'pack_size' => 1000, 'stock_qty' => 1000]);

        $this->actingAs($this->kitchen)->put(route('inventory.ingredients.update', $barIngredient), [
            'name' => 'Kopi Diubah',
            'base_unit' => 'g',
            'pack_size' => 1000,
        ])->assertForbidden();

        $shared = Ingredient::create(['name' => 'Susu UHT', 'station' => 'shared', 'base_unit' => 'ml', 'pack_size' => 1000, 'stock_qty' => 1000]);

        $this->actingAs($this->bar)->put(route('inventory.ingredients.update', $shared), [
            'name' => 'Susu Diubah',
            'base_unit' => 'ml',
            'pack_size' => 1000,
        ])->assertForbidden();
    }

    public function test_es_batu_pack_lima_kg_dan_satuan_hanya_g_ml(): void
    {
        $this->actingAs($this->kitchen)->post(route('inventory.ingredients.store'), [
            'name' => 'Es Batu',
            'base_unit' => 'g',
            'pack_size' => 5000,
            'pack_label' => 'pack',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $es = Ingredient::where('name', 'Es Batu')->firstOrFail();
        $this->assertSame('1 pack', $es->packEquivalent(5000));

        $this->actingAs($this->kitchen)->post(route('inventory.ingredients.store'), [
            'name' => 'Gelas',
            'base_unit' => 'pcs',
            'pack_size' => 100,
        ])->assertSessionHasErrors('base_unit');
    }

    public function test_pemakaian_mengurangi_stok_kolom_used_dan_koreksi(): void
    {
        $beras = Ingredient::create([
            'name' => 'Beras', 'station' => 'kitchen', 'base_unit' => 'g',
            'pack_size' => 1000, 'stock_qty' => 5000, 'avg_cost_k' => 12000,
        ]);

        $this->actingAs($this->kitchen)->post(route('inventory.usage.store'), [
            'ingredient_id' => $beras->id,
            'qty' => 250,
            'usage_category' => 'test',
            'note' => 'Tes resep baru',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(4750, $beras->fresh()->stock_qty);
        $movement = IngredientMovement::where('type', 'use')->firstOrFail();
        $this->assertSame(-250, $movement->qty_delta);
        $this->assertSame('test', $movement->usage_category);

        $this->actingAs($this->kitchen)->get(route('inventory.index'))
            ->assertOk()->assertSee('Terpakai hari ini')->assertSee('250');

        $this->actingAs($this->bar)->post(route('inventory.usage.store'), [
            'ingredient_id' => $beras->id, 'qty' => 10, 'usage_category' => 'test',
        ])->assertForbidden();

        $this->actingAs($this->kitchen)->post(route('inventory.usage.reverse', $movement))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(5000, $beras->fresh()->stock_qty);
        $this->assertDatabaseHas('ingredient_movements', [
            'type' => 'use_reversal', 'reversal_of_id' => $movement->id, 'qty_delta' => 250,
        ]);

        $this->actingAs($this->kitchen)->post(route('inventory.usage.reverse', $movement))
            ->assertSessionHasErrors('movement');
        $this->assertSame(1, IngredientMovement::where('type', 'use_reversal')->count());
    }

    public function test_pengajuan_belanja_approval_owner_dan_penerimaan_tanpa_kas(): void
    {
        $beras = Ingredient::create([
            'name' => 'Beras', 'station' => 'kitchen', 'base_unit' => 'g',
            'pack_size' => 1000, 'stock_qty' => 1000, 'avg_cost_k' => 10000,
        ]);
        $sirup = Ingredient::create([
            'name' => 'Sirup', 'station' => 'bar', 'base_unit' => 'ml',
            'pack_size' => 1000, 'stock_qty' => 500, 'avg_cost_k' => 20000,
        ]);

        $this->actingAs($this->kitchen)->post(route('purchase.store'), [
            'station' => 'bar',
            'items' => [['ingredient_id' => $sirup->id, 'qty' => 1000, 'estimated_cost' => 25000]],
        ])->assertSessionHasErrors('items');

        $this->actingAs($this->kitchen)->post(route('purchase.store'), [
            'items' => [['ingredient_id' => $beras->id, 'qty' => 2000, 'estimated_cost' => 22000]],
            'note' => 'Restock beras',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $purchase = PurchaseRequest::with('items')->firstOrFail();
        $this->assertSame('kitchen', $purchase->station);
        $this->assertSame('pending', $purchase->status);
        $this->assertSame(0, CashTransaction::count());
        $this->assertSame(0, (int) CashAccount::main()->balance);

        $this->actingAs($this->spv)->post(route('purchase.approve', $purchase))->assertForbidden();
        $this->actingAs($this->kitchen)->post(route('purchase.approve', $purchase))->assertForbidden();

        $this->actingAs($this->owner)->post(route('purchase.approve', $purchase))->assertRedirect()->assertSessionHasNoErrors();
        $purchase->refresh();
        $this->assertSame('approved', $purchase->status);
        $this->assertSame($this->owner->id, (int) $purchase->approved_by);

        $item = $purchase->items->first();
        $this->actingAs($this->bar)->post(route('purchase.receive', $purchase), [
            'items' => [$item->id => ['received_qty' => 2000, 'received_cost' => 22000]],
        ])->assertForbidden();

        $this->actingAs($this->kitchen)->post(route('purchase.receive', $purchase), [
            'items' => [$item->id => ['received_qty' => 2000, 'received_cost' => 22000]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $purchase->refresh();
        $this->assertSame('received', $purchase->status);
        $beras->refresh();
        $this->assertSame(3000, $beras->stock_qty);
        $this->assertSame(10667, $beras->avg_cost_k);
        $this->assertDatabaseHas('ingredient_movements', [
            'ingredient_id' => $beras->id, 'type' => 'purchase', 'qty_delta' => 2000,
            'purchase_request_id' => $purchase->id,
        ]);
        $this->assertSame(0, CashTransaction::count());
        $this->assertSame(0, (int) CashAccount::main()->balance);

        $receivedItem = $purchase->items()->first();
        $this->actingAs($this->kitchen)->post(route('purchase.receive', $purchase), [
            'items' => [$receivedItem->id => ['received_qty' => 1000, 'received_cost' => 12000]],
        ])->assertSessionHasErrors('purchase');
    }

    public function test_shared_uht_bisa_diajukan_kitchen_dan_bar(): void
    {
        $uht = Ingredient::create([
            'name' => 'Susu UHT', 'station' => 'shared', 'base_unit' => 'ml',
            'pack_size' => 1000, 'stock_qty' => 0, 'avg_cost_k' => 0,
        ]);

        foreach ([$this->kitchen, $this->bar] as $user) {
            $this->actingAs($user)->post(route('purchase.store'), [
                'items' => [['ingredient_id' => $uht->id, 'qty' => 1000]],
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame(2, PurchaseRequest::count());
    }

    public function test_owner_melihat_halaman_pembelian_dan_tidak_bisa_kasir(): void
    {
        $this->actingAs($this->owner)->get(route('purchase.index'))->assertOk();
        $this->actingAs($this->spv)->get(route('purchase.index'))->assertOk();
        $this->actingAs($this->kitchen)->get(route('purchase.index'))->assertForbidden();
        $kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);
        $this->actingAs($kasir)->get(route('purchase.index'))->assertForbidden();
    }
}
