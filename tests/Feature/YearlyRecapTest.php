<?php

namespace Tests\Feature;

use App\Models\DailyReportMenu1;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class YearlyRecapTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private User $spg;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superadmin = User::create([
            'id_spg' => 'ADM-YR',
            'name' => 'Superadmin Yearly',
            'username' => 'admin_yearly',
            'email' => 'admin_yearly@amk.ops',
            'role' => 'superadmin',
            'password' => Hash::make('secret1234'),
            'status_aktif' => true,
        ]);

        $this->spg = User::create([
            'id_spg' => 'SPG-YR',
            'name' => 'SPG Yearly',
            'username' => 'spg_yearly',
            'email' => 'spg_yearly@amk.ops',
            'role' => 'spg',
            'password' => Hash::make('1234'),
            'status_aktif' => true,
        ]);
    }

    private function createReport(Outlet $outlet, string $tanggal, int $omzet, int $qris = 0, int $tunai = 0, int $biaya = 0): DailyReportMenu1
    {
        return DailyReportMenu1::create([
            'stand_id' => $outlet->id,
            'tanggal' => $tanggal,
            'spg_list' => [],
            'nominal_per_kategori' => ['NOM_AMK' => $omzet],
            'penjualan_tambahan' => [],
            'total_semua_penjualan' => $omzet,
            'nominal_qris' => $qris,
            'nominal_tunai' => $tunai,
            'biaya_harian' => [],
            'total_biaya' => $biaya,
            'sisa_setoran_tunai' => max(0, $tunai - $biaya),
            'qty_per_item' => [],
            'submitted_by' => null,
            'updated_by' => null,
        ]);
    }

    public function test_bi_yearly_endpoint_requires_superadmin_auth_and_role(): void
    {
        $this->getJson('/api/admin/bi-yearly?year=2026')->assertStatus(401);
        $this->actingAs($this->spg)->getJson('/api/admin/bi-yearly?year=2026')->assertStatus(403);
        $this->actingAs($this->superadmin)->getJson('/api/admin/bi-yearly?year=2026')
            ->assertStatus(200)
            ->assertJsonPath('year', 2026)
            ->assertJsonCount(12, 'months');
    }

    public function test_bi_yearly_rejects_invalid_year_with_422(): void
    {
        $this->actingAs($this->superadmin)
            ->getJson('/api/admin/bi-yearly?year=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['year']);

        $this->actingAs($this->superadmin)
            ->getJson('/api/admin/bi-yearly?year=1999')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['year']);

        $this->actingAs($this->superadmin)
            ->getJson('/api/admin/bi-yearly?year=2101')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['year']);
    }

    public function test_bi_yearly_aggregates_monthly_totals_and_null_months_accurately(): void
    {
        $r1 = Outlet::create([
            'kode_stand' => 'R-1',
            'nama_stand' => 'Royal Plaza 1',
            'wilayah_laporan' => 'Selatan',
            'blok_wa' => 'Blok 2',
            'urutan_tampil' => 1,
            'status_aktif' => true,
        ]);

        $r2 = Outlet::create([
            'kode_stand' => 'R-2',
            'nama_stand' => 'Royal Plaza 2',
            'wilayah_laporan' => 'Selatan',
            'blok_wa' => 'Blok 2',
            'urutan_tampil' => 2,
            'status_aktif' => true,
        ]);

        // Jan 2026: R-1 has 2 reports (1,000,000 + 2,000,000 = 3,000,000; avg 1,500,000)
        $this->createReport($r1, '2026-01-01', 1000000, 400000, 600000, 20000);
        $this->createReport($r1, '2026-01-02', 2000000, 500000, 1500000, 30000);

        // Feb 2026: R-1 has 1 report (5,000,000)
        $this->createReport($r1, '2026-02-05', 5000000, 0, 5000000, 0);

        // Jan 2026: R-2 has 1 report (2,000,000)
        $this->createReport($r2, '2026-01-01', 2000000, 0, 2000000, 0);

        // Different year (2025) — MUST NOT be included in 2026 recap
        $this->createReport($r1, '2025-12-31', 9900000, 0, 9900000, 0);
        $this->createReport($r2, '2027-01-01', 8800000, 0, 8800000, 0);

        $res = $this->actingAs($this->superadmin)
            ->getJson('/api/admin/bi-yearly?year=2026');

        $res->assertStatus(200);
        $data = $res->json();

        // Grand total: 3,000,000 + 5,000,000 + 2,000,000 = 10,000,000
        $this->assertSame(10000000, $data['grand_total']['omzet']);

        // Monthly totals: Jan = 5,000,000 (3 hari), Feb = 5,000,000 (1 hari), Mar..Dec = null
        $this->assertSame(5000000, $data['totals_per_month']['1']['omzet']);
        $this->assertSame(3, $data['totals_per_month']['1']['hari_lapor']);
        $this->assertSame(5000000, $data['totals_per_month']['2']['omzet']);
        $this->assertSame(1, $data['totals_per_month']['2']['hari_lapor']);
        $this->assertNull($data['totals_per_month']['3']);
        $this->assertNull($data['totals_per_month']['12']);

        // Check months metadata has_data
        $this->assertTrue($data['months'][0]['has_data']);
        $this->assertTrue($data['months'][1]['has_data']);
        $this->assertFalse($data['months'][11]['has_data']);

        // Check R-1 details
        $r1Row = collect($data['outlets'])->firstWhere('kode_stand', 'R-1');
        $this->assertNotNull($r1Row);
        $this->assertSame(3000000, $r1Row['monthly']['1']['omzet']);
        $this->assertSame(2, $r1Row['monthly']['1']['hari_lapor']);
        $this->assertSame(1500000, $r1Row['monthly']['1']['rata_harian']);
        $this->assertSame(900000, $r1Row['monthly']['1']['qris']);
        $this->assertSame(2100000, $r1Row['monthly']['1']['tunai']);
        $this->assertSame(50000, $r1Row['monthly']['1']['biaya']);
        $this->assertSame(5000000, $r1Row['monthly']['2']['omzet']);
        $this->assertNull($r1Row['monthly']['3']);
        $this->assertNull($r1Row['monthly']['12']);
        $this->assertSame(8000000, $r1Row['total']['omzet']);
        $this->assertSame(3, $r1Row['total']['hari_lapor']);
        $this->assertSame(4000000, $r1Row['total']['rata_bulanan']);
        $this->assertEquals(80.0, $r1Row['total']['kontribusi_persen']);
        $this->assertSame(2, $r1Row['best_month']);
        $this->assertSame(1, $r1Row['worst_month']);

        // Check R-2 details
        $r2Row = collect($data['outlets'])->firstWhere('kode_stand', 'R-2');
        $this->assertNotNull($r2Row);
        $this->assertSame(2000000, $r2Row['monthly']['1']['omzet']);
        $this->assertNull($r2Row['monthly']['2']);
        $this->assertSame(2000000, $r2Row['total']['omzet']);
        $this->assertEquals(20.0, $r2Row['total']['kontribusi_persen']);
    }

    public function test_inactive_outlets_only_appear_when_having_data_in_that_year(): void
    {
        $activeStand = Outlet::create([
            'kode_stand' => 'R-1',
            'nama_stand' => 'Royal Plaza 1',
            'wilayah_laporan' => 'Selatan',
            'blok_wa' => 'Blok 2',
            'urutan_tampil' => 1,
            'status_aktif' => true,
        ]);

        $closedWithData = Outlet::create([
            'kode_stand' => 'TRANS',
            'nama_stand' => 'Trans Icon Mall',
            'wilayah_laporan' => 'Selatan',
            'blok_wa' => 'Blok 2',
            'urutan_tampil' => 0, // Even with lower urutan_tampil, inactive goes to end of its block
            'status_aktif' => false,
        ]);

        $closedWithoutData = Outlet::create([
            'kode_stand' => 'RAMAYANA',
            'nama_stand' => 'Ramayana Lama',
            'wilayah_laporan' => 'Selatan',
            'blok_wa' => 'Blok 2',
            'urutan_tampil' => 3,
            'status_aktif' => false,
        ]);

        $this->createReport($closedWithData, '2026-03-10', 1250000);
        // Report in previous year for RAMAYANA should not pull it into 2026
        $this->createReport($closedWithoutData, '2025-11-10', 900000);

        $res = $this->actingAs($this->superadmin)
            ->getJson('/api/admin/bi-yearly?year=2026')
            ->assertStatus(200);

        $codes = collect($res->json('outlets'))->pluck('kode_stand')->all();
        $this->assertSame(['R-1', 'TRANS'], $codes);
        $this->assertFalse(collect($res->json('outlets'))->firstWhere('kode_stand', 'TRANS')['status_aktif']);
    }

    public function test_bi_yearly_daily_endpoint_is_protected_and_returns_sorted_rows(): void
    {
        $r1 = Outlet::create([
            'kode_stand' => 'R-1',
            'nama_stand' => 'Royal Plaza 1',
            'wilayah_laporan' => 'Selatan',
            'blok_wa' => 'Blok 2',
            'urutan_tampil' => 1,
            'status_aktif' => true,
        ]);

        $wtc = Outlet::create([
            'kode_stand' => 'WTC',
            'nama_stand' => 'WTC Surabaya',
            'wilayah_laporan' => 'Utara',
            'blok_wa' => 'Blok 1',
            'urutan_tampil' => 1,
            'status_aktif' => true,
        ]);

        $this->createReport($r1, '2026-05-02', 3000000, 1000000, 2000000, 50000);
        $this->createReport($r1, '2026-05-01', 2500000, 500000, 2000000, 25000);
        $this->createReport($wtc, '2026-05-01', 1200000, 0, 1200000, 0);
        // Another year should be excluded
        $this->createReport($wtc, '2025-05-01', 700000, 0, 700000, 0);

        // Auth & role protection
        $this->getJson('/api/admin/bi-yearly/daily?year=2026')->assertStatus(401);
        $this->actingAs($this->spg)->getJson('/api/admin/bi-yearly/daily?year=2026')->assertStatus(403);
        $this->actingAs($this->superadmin)->getJson('/api/admin/bi-yearly/daily?year=invalid')->assertStatus(422);

        $res = $this->actingAs($this->superadmin)
            ->getJson('/api/admin/bi-yearly/daily?year=2026')
            ->assertStatus(200);

        $rows = $res->json('rows');
        $this->assertCount(3, $rows);

        // Sorted by tanggal asc, then stand (Blok 1 WTC before Blok 2 R-1)
        $this->assertSame('2026-05-01', $rows[0]['tanggal']);
        $this->assertSame('WTC', $rows[0]['kode_stand']);
        $this->assertSame(1200000, $rows[0]['omzet']);

        $this->assertSame('2026-05-01', $rows[1]['tanggal']);
        $this->assertSame('R-1', $rows[1]['kode_stand']);
        $this->assertSame(2500000, $rows[1]['omzet']);
        $this->assertSame(500000, $rows[1]['qris']);
        $this->assertSame(2000000, $rows[1]['tunai']);
        $this->assertSame(25000, $rows[1]['biaya']);

        $this->assertSame('2026-05-02', $rows[2]['tanggal']);
        $this->assertSame('R-1', $rows[2]['kode_stand']);

        // Ensure no image/base64 leaks
        $this->assertArrayNotHasKey('qris_proof_base64', $rows[0]);
    }
}
