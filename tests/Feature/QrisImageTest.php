<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QrisImageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->owner = User::create(['name' => 'Owner', 'username' => 'owner', 'password' => 'password123', 'role' => 'owner']);
    }

    public function test_owner_mengunggah_qris_dan_gambar_tampil_di_pembayaran(): void
    {
        $this->actingAs($this->owner)
            ->post(route('settings.qris'), [
                'qris_image' => UploadedFile::fake()->image('qris.png', 400, 400),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $path = Setting::get('qris_image');

        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
        $this->assertNotNull(Setting::qrisImageUrl());

        $this->actingAs($this->owner)->get(route('settings.index'))->assertOk()->assertSee('Gambar QRIS');
        Shift::create(['user_id' => $this->owner->id, 'opening_cash' => 100000, 'opened_at' => now()]);
        $this->actingAs($this->owner)->get(route('pos.index'))->assertOk()->assertSee('qris-section', false);
        $this->actingAs($this->owner)->get(route('orders.index'))->assertOk()->assertSee('order-qris-section', false);
        $this->actingAs($this->owner)->get(route('storage.qris.show'))->assertOk();
    }

    public function test_upload_qris_baru_menghapus_file_lama(): void
    {
        Storage::disk('public')->put('qris/lama.png', 'gambar');
        Setting::put('qris_image', 'qris/lama.png');

        $this->actingAs($this->owner)
            ->post(route('settings.qris'), [
                'qris_image' => UploadedFile::fake()->image('baru.png', 400, 400),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $newPath = Setting::get('qris_image');

        $this->assertNotSame('qris/lama.png', $newPath);
        Storage::disk('public')->assertMissing('qris/lama.png');
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_upload_qris_harus_berupa_gambar(): void
    {
        $this->actingAs($this->owner)
            ->post(route('settings.qris'), [
                'qris_image' => UploadedFile::fake()->create('qris.txt', 10, 'text/plain'),
            ])
            ->assertSessionHasErrors('qris_image');
    }

    public function test_qris_tidak_tersedia_jika_file_setting_hilang(): void
    {
        Setting::put('qris_image', 'qris/hilang.png');

        $this->assertNull(Setting::qrisImagePath());
        $this->assertNull(Setting::qrisImageUrl());

        $this->actingAs($this->owner)
            ->get(route('storage.qris.show'))
            ->assertNotFound();
    }

    public function test_gambar_qris_bisa_dihapus(): void
    {
        Storage::disk('public')->put('qris/lama.png', 'gambar');
        Setting::put('qris_image', 'qris/lama.png');

        $this->actingAs($this->owner)
            ->delete(route('settings.qris.destroy'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Storage::disk('public')->assertMissing('qris/lama.png');
        $this->assertNull(Setting::get('qris_image'));
    }

    public function test_kasir_tidak_bisa_mengunggah_qris(): void
    {
        $kasir = User::create(['name' => 'Kasir', 'username' => 'kasir', 'password' => 'password123', 'role' => 'kasir']);

        $this->actingAs($kasir)
            ->post(route('settings.qris'), [
                'qris_image' => UploadedFile::fake()->image('qris.png', 400, 400),
            ])
            ->assertForbidden();
    }
}
