<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Csv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_nonaktif_tidak_bisa_akses_halaman_auth(): void
    {
        $user = User::create([
            'name' => 'Non Aktif',
            'username' => 'nonaktif',
            'password' => 'password123',
            'role' => 'kasir',
            'is_active' => false,
        ]);

        $this->actingAs($user)->get(route('pos.index'))->assertForbidden();
    }

    public function test_security_headers_terpasang(): void
    {
        $response = $this->get(route('login'));

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_csv_injection_dinetralkan(): void
    {
        $this->assertSame("'=cmd|'/c calc'!A0", Csv::safe("=cmd|'/c calc'!A0"));
        $this->assertSame("'+628123", Csv::safe('+628123'));
        $this->assertSame('Budi', Csv::safe('Budi'));
    }
}
