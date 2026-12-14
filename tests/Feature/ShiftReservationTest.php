<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\Reservation;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftReservationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private MenuItem $menu;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Kasir', 'station' => 'cashier', 'ip' => '10.0.0.1']);

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        $category = Category::create(['name' => 'Makanan']);
        $this->menu = MenuItem::create(['category_id' => $category->id, 'name' => 'Nasi', 'price' => 25000]);
    }

    public function test_buka_shift_dan_tolak_buka_ganda(): void
    {
        $this->actingAs($this->kasir)
            ->post(route('shift.open'), ['opening_cash' => 100000])
            ->assertRedirect();

        $this->assertSame(1, Shift::where('user_id', $this->kasir->id)->count());

        $this->actingAs($this->kasir)
            ->post(route('shift.open'), ['opening_cash' => 50000])
            ->assertSessionHasErrors('shift');
    }

    public function test_tutup_shift_menghitung_selisih(): void
    {
        $shift = Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 100000, 'opened_at' => now()]);

        $order = Order::create([
            'order_no' => 'A-CLOSE-1', 'type' => 'dine-in', 'status' => 'paid',
            'subtotal' => 50000, 'total' => 50000,
            'cashier_id' => $this->kasir->id, 'shift_id' => $shift->id,
            'idempotency_key' => 'close-1', 'opened_at' => now(), 'paid_at' => now(),
        ]);
        Payment::create([
            'order_id' => $order->id, 'method' => 'cash', 'amount' => 50000,
            'received_by' => $this->kasir->id, 'paid_at' => now(),
        ]);

        $this->actingAs($this->kasir)
            ->post(route('shift.close'), ['closing_cash' => 145000])
            ->assertRedirect();

        $shift->refresh();
        $this->assertSame(150000, $shift->expected_cash);
        $this->assertSame(-5000, $shift->variance);
        $this->assertNotNull($shift->closed_at);
    }

    public function test_kasir_tidak_bisa_tutup_shift_dengan_order_terbuka(): void
    {
        $shift = Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 0, 'opened_at' => now()]);

        Order::create([
            'order_no' => 'A-OPEN-1', 'type' => 'dine-in', 'status' => 'open',
            'subtotal' => 25000, 'total' => 25000,
            'cashier_id' => $this->kasir->id, 'shift_id' => $shift->id,
            'idempotency_key' => 'open-1', 'opened_at' => now(),
        ]);

        $this->actingAs($this->kasir)
            ->post(route('shift.close'), ['closing_cash' => 0])
            ->assertSessionHasErrors('shift');

        $this->assertNull($shift->fresh()->closed_at);
    }

    public function test_export_shift_csv(): void
    {
        Shift::create(['user_id' => $this->kasir->id, 'opening_cash' => 0, 'opened_at' => now()]);

        $response = $this->actingAs($this->kasir)->get(route('shift.export'));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));
    }

    public function test_reservasi_store_update_delete(): void
    {
        $this->actingAs($this->kasir)->post(route('reservations.store'), [
            'customer_name' => 'Budi',
            'phone' => '08123',
            'party_size' => 4,
            'reserved_at' => now()->addDay()->format('Y-m-d H:i'),
            'table_label' => 'A1',
        ])->assertRedirect();

        $reservation = Reservation::where('customer_name', 'Budi')->firstOrFail();

        $this->actingAs($this->kasir)
            ->post(route('reservations.status', $reservation), ['status' => 'confirmed'])
            ->assertRedirect();
        $this->assertSame('confirmed', $reservation->fresh()->status);

        $this->actingAs($this->kasir)
            ->delete(route('reservations.destroy', $reservation))
            ->assertRedirect();
        $this->assertDatabaseMissing('reservations', ['id' => $reservation->id]);
    }

    public function test_reservasi_validasi_party_size(): void
    {
        $this->actingAs($this->kasir)->post(route('reservations.store'), [
            'customer_name' => 'Budi',
            'party_size' => 0,
            'reserved_at' => now()->addDay()->format('Y-m-d H:i'),
        ])->assertSessionHasErrors('party_size');
    }
}