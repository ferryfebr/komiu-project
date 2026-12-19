<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashTransaction;
use App\Models\CashWithdrawal;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Printer;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $spv;

    private User $kasir;

    private MenuItem $food;

    protected function setUp(): void
    {
        parent::setUp();

        Printer::create(['name' => 'Printer Kasir', 'station' => 'cashier', 'ip' => '192.168.1.10', 'paper_width_mm' => 58]);

        $this->food = MenuItem::create([
            'category_id' => Category::create(['name' => 'Makanan Berat', 'station' => 'kitchen'])->id,
            'name' => 'Nasi Goreng', 'price' => 28000,
        ]);

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->spv = User::create(['name' => 'SPV', 'username' => 'spv', 'password' => 'password123', 'role' => 'spv']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        foreach ([$this->owner, $this->spv, $this->kasir] as $user) {
            Shift::create(['user_id' => $user->id, 'opening_cash' => 100000, 'opened_at' => now()]);
        }
    }

    private function makePaidOrder(string $method, int $qty = 1): Order
    {
        $this->actingAs($this->kasir)->postJson('/pos/order', [
            'idempotency_key' => 'cash-'.$method.'-'.uniqid(),
            'type' => 'takeaway',
            'queue_no' => '1',
            'customer_name' => 'Budi',
            'pay' => true,
            'method' => $method,
            'cash_received' => $method === 'cash' ? 100000 : null,
            'items' => [['menu_item_id' => $this->food->id, 'qty' => $qty]],
        ])->assertOk();

        return Order::latest('id')->firstOrFail();
    }

    public function test_penjualan_tunai_menambah_kas_dan_non_tunai_tidak(): void
    {
        $this->makePaidOrder('cash', 2);
        $this->assertSame(56000, (int) CashAccount::main()->balance);
        $this->assertDatabaseHas('cash_transactions', ['direction' => 'in', 'amount' => 56000, 'category' => 'Penjualan tunai']);

        $this->makePaidOrder('qris', 1);
        $this->assertSame(56000, (int) CashAccount::main()->balance);
        $this->assertSame(1, CashTransaction::count());
    }

    public function test_refund_qris_tetap_mengurangi_kas_hari_ini(): void
    {
        $order = $this->makePaidOrder('qris', 2);
        $this->assertSame(0, (int) CashAccount::main()->balance);

        $item = $order->items()->firstOrFail();

        $this->actingAs($this->kasir)->post("/orders/{$order->id}/refund", [
            'reason' => 'Salah input',
            'items' => [['id' => $item->id, 'qty' => 1]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(-28000, (int) CashAccount::main()->balance);
        $this->assertDatabaseHas('cash_transactions', [
            'direction' => 'out', 'amount' => 28000, 'category' => 'Refund', 'reference_id' => $order->id,
        ]);
        $this->assertDatabaseHas('order_refunds', ['order_id' => $order->id, 'method' => 'cash']);
    }

    public function test_pengajuan_ambil_kas_dan_approval_owner(): void
    {
        $this->makePaidOrder('cash', 2); // saldo 56.000

        $this->actingAs($this->kasir)->post(route('cash.withdrawals.store'), [
            'amount' => 20000, 'reason' => 'Gaji karyawan harian',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $withdrawal = CashWithdrawal::firstOrFail();
        $this->assertSame('pending', $withdrawal->status);
        $this->assertSame(56000, (int) CashAccount::main()->balance);

        $this->actingAs($this->spv)->post(route('cash.withdrawals.approve', $withdrawal))->assertForbidden();
        $this->actingAs($this->kasir)->post(route('cash.withdrawals.approve', $withdrawal))->assertForbidden();

        $this->actingAs($this->owner)->post(route('cash.withdrawals.approve', $withdrawal))
            ->assertRedirect()->assertSessionHasNoErrors();

        $withdrawal->refresh();
        $this->assertSame('approved', $withdrawal->status);
        $this->assertSame($this->owner->id, (int) $withdrawal->approved_by);
        $this->assertSame(36000, (int) CashAccount::main()->balance);
        $this->assertDatabaseHas('cash_transactions', [
            'direction' => 'out', 'amount' => 20000, 'category' => 'Ambil kas', 'reference_id' => $withdrawal->id,
        ]);

        $this->actingAs($this->owner)->post(route('cash.withdrawals.approve', $withdrawal))
            ->assertSessionHasErrors('withdrawal');
        $this->assertSame(36000, (int) CashAccount::main()->balance);
    }

    public function test_pengajuan_melebihi_saldo_tidak_bisa_disetujui_dan_bisa_ditolak(): void
    {
        $this->makePaidOrder('cash', 1); // 28.000

        $this->actingAs($this->kasir)->post(route('cash.withdrawals.store'), [
            'amount' => 50000, 'reason' => 'Keperluan mendadak',
        ])->assertRedirect();

        $withdrawal = CashWithdrawal::firstOrFail();

        $this->actingAs($this->owner)->post(route('cash.withdrawals.approve', $withdrawal))
            ->assertSessionHasErrors('withdrawal');
        $this->assertSame(28000, (int) CashAccount::main()->balance);
        $this->assertSame('pending', $withdrawal->fresh()->status);

        $this->actingAs($this->owner)->post(route('cash.withdrawals.reject', $withdrawal), [
            'rejected_reason' => 'Saldo tidak cukup',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $withdrawal->refresh();
        $this->assertSame('rejected', $withdrawal->status);
        $this->assertSame('Saldo tidak cukup', $withdrawal->rejected_reason);
        $this->assertSame(28000, (int) CashAccount::main()->balance);
    }

    public function test_kas_manual_owner_spv_dan_halaman_kas_sesuai_peran(): void
    {
        $this->actingAs($this->owner)->post(route('cash.manual'), [
            'direction' => 'in', 'amount' => 100000, 'category' => 'Setoran pemilik', 'description' => 'Modal tambahan',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(100000, (int) CashAccount::main()->balance);

        $this->actingAs($this->spv)->post(route('cash.manual'), [
            'direction' => 'out', 'amount' => 15000, 'description' => 'Beli tisu',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(85000, (int) CashAccount::main()->balance);

        $this->actingAs($this->kasir)->post(route('cash.manual'), [
            'direction' => 'in', 'amount' => 5000, 'description' => 'Coba',
        ])->assertForbidden();

        $this->actingAs($this->owner)->get(route('cash.index'))->assertOk()->assertSee('Kas Harian')->assertSee('85.000');
        $this->actingAs($this->spv)->get(route('cash.index'))->assertOk();
        $this->actingAs($this->kasir)->get(route('cash.index'))->assertOk()->assertSee('Ambil uang kas');
    }

    public function test_cash_transaction_append_only(): void
    {
        $this->makePaidOrder('cash', 1);
        $transaction = CashTransaction::firstOrFail();

        $transaction->update(['amount' => 1]);
        $this->assertSame(28000, (int) $transaction->fresh()->amount);

        $transaction->delete();
        $this->assertDatabaseHas('cash_transactions', ['id' => $transaction->id]);
    }
}
