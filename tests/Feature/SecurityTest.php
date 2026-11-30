<?php

namespace Tests\Feature;

use App\Models\Outlet;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * Test 1: Endpoint admin & master-data -> 401 tanpa login, 403 untuk SPG
     */
    public function test_admin_and_master_data_endpoints_require_superadmin_role(): void
    {
        // 401 Unauthenticated
        $this->getJson('/api/admin/dashboard-stats')->assertStatus(401);
        $this->getJson('/api/master-data')->assertStatus(401);
        $this->postJson('/api/admin/delete-operational-data', [])->assertStatus(401);
        $this->postJson('/api/master-data/stand', ['nama_stand' => 'Test'])->assertStatus(401);

        // SPG Authenticated -> 403 Forbidden
        $spg = User::create([
            'id_spg' => 'SPG-02',
            'name' => 'SPG Security Test',
            'username' => 'spg_sec',
            'email' => 'spg_sec@amk.ops',
            'role' => 'spg',
            'password' => Hash::make('1234'),
            'status_aktif' => true,
        ]);

        $this->actingAs($spg)->getJson('/api/admin/dashboard-stats')->assertStatus(403);
        $this->actingAs($spg)->getJson('/api/master-data')->assertStatus(403);
        $this->actingAs($spg)->postJson('/api/admin/delete-operational-data', [])->assertStatus(403);
        $this->actingAs($spg)->postJson('/api/master-data/stand', ['nama_stand' => 'Test'])->assertStatus(403);
    }

    /**
     * Test 2: pin_plain / password tidak muncul di respons /api/login, /api/me, /api/master-data
     */
    public function test_pin_and_password_never_leaked_in_json_responses(): void
    {
        $spg = User::create([
            'id_spg' => 'SPG-03',
            'name' => 'SPG Leak Check',
            'username' => 'spg_leak',
            'email' => 'spg_leak@amk.ops',
            'role' => 'spg',
            'password' => Hash::make('1234'),
            'status_aktif' => true,
        ]);

        // Login response
        $loginRes = $this->postJson('/api/login', [
            'username' => 'spg_leak',
            'password' => '1234',
        ]);
        $loginRes->assertStatus(200);
        $loginContent = $loginRes->getContent();
        $this->assertStringNotContainsString('"pin_plain"', $loginContent);
        $this->assertStringNotContainsString('"password"', $loginContent);

        // /api/me response
        $meRes = $this->actingAs($spg)->getJson('/api/me');
        $meRes->assertStatus(200);
        $meContent = $meRes->getContent();
        $this->assertStringNotContainsString('"pin_plain"', $meContent);
        $this->assertStringNotContainsString('"password"', $meContent);

        // /api/master-data response (as superadmin)
        $admin = User::where('role', 'superadmin')->first();
        $masterRes = $this->actingAs($admin)->getJson('/api/master-data');
        $masterRes->assertStatus(200);
        $masterContent = $masterRes->getContent();
        $this->assertStringNotContainsString('"pin_plain"', $masterContent);
        $this->assertStringNotContainsString('"password"', $masterContent);
    }

    /**
     * Test 3: Login gagal ke-6 dalam 1 menit -> 429 dengan pesan Bahasa Indonesia
     */
    public function test_login_rate_limiting_triggers_429_on_6th_attempt(): void
    {
        $username = 'rate_limit_user';
        User::create([
            'name' => 'Rate Limit Test User',
            'username' => $username,
            'email' => 'rl@amk.ops',
            'role' => 'spg',
            'password' => Hash::make('secret123'),
            'status_aktif' => true,
        ]);

        RateLimiter::clear(strtolower($username).'|127.0.0.1');

        // First 5 attempts fail with 401
        for ($i = 1; $i <= 5; $i++) {
            $res = $this->postJson('/api/login', [
                'username' => $username,
                'password' => 'wrongpass',
            ]);
            $res->assertStatus(401);
            $res->assertJsonFragment(['message' => 'Username atau PIN salah.']);
        }

        // 6th attempt should be blocked with 429
        $blockedRes = $this->postJson('/api/login', [
            'username' => $username,
            'password' => 'wrongpass',
        ]);
        $blockedRes->assertStatus(429);
        $this->assertStringContainsString('Terlalu banyak percobaan login', $blockedRes->json('message'));
    }

    /**
     * Test 4: User nonaktif ditolak pada login dan middleware
     */
    public function test_inactive_user_is_rejected_on_login_and_middleware(): void
    {
        $inactive = User::create([
            'id_spg' => 'SPG-INACTIVE',
            'name' => 'Inactive User',
            'username' => 'inactive_spg',
            'email' => 'inactive@amk.ops',
            'role' => 'spg',
            'password' => Hash::make('1234'),
            'status_aktif' => false,
        ]);

        // Login attempt -> 403
        $loginRes = $this->postJson('/api/login', [
            'username' => 'inactive_spg',
            'password' => '1234',
        ]);
        $loginRes->assertStatus(403);
        $loginRes->assertJsonFragment(['message' => 'Akun Anda dinonaktifkan.']);

        // Authenticated request in middleware -> 403
        $reqRes = $this->actingAs($inactive)->getJson('/api/initial-data');
        $reqRes->assertStatus(403);
        $reqRes->assertJsonFragment(['message' => 'Akun Anda dinonaktifkan.']);
    }

    /**
     * Test 5: delete-operational-data tanpa confirm_password benar -> 422
     */
    public function test_delete_operational_data_without_valid_password_returns_422(): void
    {
        $admin = User::where('role', 'superadmin')->first();

        // Without confirm_password
        $resNoPass = $this->actingAs($admin)->postJson('/api/admin/delete-operational-data', [
            'scope' => 'date',
            'tanggal' => '2026-11-30',
        ]);
        $resNoPass->assertStatus(422);
        $resNoPass->assertJsonFragment(['message' => 'Konfirmasi password Superadmin tidak valid.']);

        // With wrong confirm_password
        $resWrongPass = $this->actingAs($admin)->postJson('/api/admin/delete-operational-data', [
            'scope' => 'date',
            'tanggal' => '2026-11-30',
            'confirm_password' => 'passwordsalah123',
        ]);
        $resWrongPass->assertStatus(422);
        $resWrongPass->assertJsonFragment(['message' => 'Konfirmasi password Superadmin tidak valid.']);
    }

    /**
     * Test 6: Upload QRIS non-gambar ditolak (422)
     */
    public function test_non_image_qris_proof_upload_is_rejected(): void
    {
        $spg = User::create([
            'id_spg' => 'SPG-04',
            'name' => 'SPG Upload Test',
            'username' => 'spg_upload',
            'email' => 'spg_upload@amk.ops',
            'role' => 'spg',
            'password' => Hash::make('1234'),
            'status_aktif' => true,
        ]);
        $stand = Outlet::first();

        $fakePdf = UploadedFile::fake()->create('malicious.pdf', 50, 'application/pdf');

        $res = $this->actingAs($spg)->postJson('/api/menu1/submit', [
            'stand_id' => $stand->id,
            'tanggal' => '2026-11-30',
            'spg_list' => [$spg->id],
            'nominal_per_kategori' => ['NOM_AMK' => 100000],
            'total_semua_penjualan' => 100000,
            'nominal_qris' => 50000,
            'nominal_tunai' => 50000,
            'qris_proof' => $fakePdf,
        ]);

        $res->assertStatus(422);
        $res->assertJsonValidationErrors(['qris_proof']);
    }
}
