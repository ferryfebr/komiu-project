<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OwnerApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::create([
            'name' => 'Owner',
            'username' => 'owner',
            'password' => 'password123',
            'pin_hash' => Hash::make('482615'),
            'role' => 'owner',
        ]);

        $this->kasir = User::create([
            'name' => 'Kasir',
            'username' => 'kasir',
            'password' => 'password123',
            'pin_hash' => Hash::make('739104'),
            'role' => 'kasir',
        ]);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'username' => 'superadmin',
            'password' => 'password123',
            'role' => 'super_admin',
        ]);
    }

    public function test_pin_owner_benar_mengembalikan_approver_dan_dicatat(): void
    {
        $this->actingAs($this->kasir)
            ->postJson(route('owner.approval.verify'), ['pin' => '482615'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('approver.id', $this->owner->id);

        $this->assertDatabaseHas('activity_logs', ['action' => 'owner_approval_granted']);
    }

    public function test_pin_owner_salah_ditolak_dan_dicatat(): void
    {
        $this->actingAs($this->kasir)
            ->postJson(route('owner.approval.verify'), ['pin' => '739104'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('pin');

        $this->assertDatabaseHas('activity_logs', ['action' => 'owner_approval_failed']);
    }

    public function test_owner_nonaktif_tidak_bisa_memberi_persetujuan(): void
    {
        $this->owner->update(['is_active' => false]);

        $this->actingAs($this->kasir)
            ->postJson(route('owner.approval.verify'), ['pin' => '482615'])
            ->assertStatus(422);
    }

    public function test_super_admin_tidak_bisa_memakai_persetujuan_owner(): void
    {
        $this->actingAs($this->superAdmin)
            ->postJson(route('owner.approval.verify'), ['pin' => '482615'])
            ->assertForbidden();
    }

    public function test_percobaan_pin_owner_dibatasi(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($this->kasir)
                ->postJson(route('owner.approval.verify'), ['pin' => '111112'])
                ->assertStatus(422);
        }

        $this->actingAs($this->kasir)
            ->postJson(route('owner.approval.verify'), ['pin' => '482615'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('pin');
    }

    public function test_activity_log_mencatat_approval(): void
    {
        $this->actingAs($this->kasir)->postJson(route('owner.approval.verify'), ['pin' => '482615']);

        $log = ActivityLog::where('action', 'owner_approval_granted')->firstOrFail();
        $this->assertSame($this->owner->id, $log->user_id);
    }
}
