<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DailySummary;
use App\Models\MenuItem;
use App\Models\Printer;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HppTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private MenuItem $food;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Printer Kasir', 'station' => 'cashier', 'ip' => '192.168.1.10', 'paper_width_mm' => 58]);

        $category = Category::create(['name' => 'Makanan']);
        $this->food = MenuItem::create([
            'category_id' => $category->id,
            'name' => 'Nasi Goreng',
            'price' => 30000,
            'hpp' => 12000,
        ]);

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir A', 'username' => 'kasira', 'password' => 'password123', 'role' => 'kasir']);

        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 100000, 'opened_at' => now()]);
    }

    public function test_hpp_masuk_ke_snapshot_order_dan_ringkasan_harian(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'hpp-1',
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 100000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 2]],
        ])->assertOk()->assertJsonPath('status', 'paid');

        $this->assertDatabaseHas('order_items', ['unit_hpp' => 12000, 'qty' => 2]);

        $summary = DailySummary::where('date', now()->toDateString())->firstOrFail();
        $this->assertSame(60000, (int) $summary->revenue);
        $this->assertSame(24000, (int) $summary->hpp_total);
    }

    public function test_dashboard_menampilkan_omset_bersih(): void
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'hpp-2',
            'type' => 'takeaway',
            'queue_no' => '2',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => 'cash',
            'cash_received' => 50000,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => 1]],
        ])->assertOk();

        $this->actingAs($this->owner)->get(route('dashboard', ['range' => 'today']))
            ->assertOk()
            ->assertSee('Omset Bersih')
            ->assertSee('18.000');
    }

    public function test_menu_hpp_dapat_disimpan_dan_diedit(): void
    {
        $this->actingAs($this->owner)->put(route('menu.update', $this->food), [
            'category_id' => $this->food->category_id,
            'name' => $this->food->name,
            'price' => 32000,
            'hpp' => 14000,
        ])->assertRedirect();

        $this->assertDatabaseHas('menu_items', ['id' => $this->food->id, 'hpp' => 14000, 'price' => 32000]);
    }
}
