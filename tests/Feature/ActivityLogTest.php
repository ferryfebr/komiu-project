<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
        $this->kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        ActivityLog::create(['user_id' => $this->kasir->id, 'action' => 'login', 'description' => 'Masuk sistem']);
        ActivityLog::create(['user_id' => $this->kasir->id, 'action' => 'order_paid', 'description' => 'Pesanan lunas']);
    }

    public function test_owner_melihat_semua_log(): void
    {
        $this->actingAs($this->owner)
            ->get(route('activity.index'))
            ->assertOk()
            ->assertSee('Masuk sistem')
            ->assertSee('Pesanan lunas')
            ->assertSee('Pembayaran pesanan');
    }

    public function test_filter_aksi_menyaring_log(): void
    {
        $this->actingAs($this->owner)
            ->get(route('activity.index', ['action' => 'order_paid']))
            ->assertOk()
            ->assertSee('Pesanan lunas')
            ->assertDontSee('Masuk sistem');
    }

    public function test_filter_pengguna_menyaring_log(): void
    {
        $other = User::create(['name' => 'Lain', 'username' => 'lain', 'password' => 'password123', 'role' => 'kasir']);
        ActivityLog::create(['user_id' => $other->id, 'action' => 'logout', 'description' => 'Keluar lain']);

        $this->actingAs($this->owner)
            ->get(route('activity.index', ['user_id' => $other->id]))
            ->assertOk()
            ->assertSee('Keluar lain')
            ->assertDontSee('Pesanan lunas');
    }

    public function test_export_excel_mengikuti_filter(): void
    {
        $response = $this->actingAs($this->owner)
            ->get(route('activity.export', ['action' => 'order_paid']));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));

        $this->assertStringStartsWith('PK', $response->streamedContent());
    }

    public function test_kasir_tidak_bisa_akses_log(): void
    {
        $this->actingAs($this->kasir)->get(route('activity.index'))->assertForbidden();
    }
}
