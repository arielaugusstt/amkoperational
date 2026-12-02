<?php

namespace Tests\Feature;

use App\Models\DailyReportMenu1;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ImportMenu1CommandTest extends TestCase
{
    use RefreshDatabase;

    private string $tempFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempFile = storage_path('framework/testing/import_menu1_test_'.uniqid().'.json');
        if (! is_dir(dirname($this->tempFile))) {
            mkdir(dirname($this->tempFile), 0755, true);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->tempFile) && is_file($this->tempFile)) {
            @unlink($this->tempFile);
        }
        parent::tearDown();
    }

    public function test_import_menu1_creates_updates_skips_and_resolves_spg_users(): void
    {
        $outletR1 = Outlet::create([
            'kode_stand' => 'R-1',
            'nama_stand' => 'Royal Plaza 1',
            'wilayah_laporan' => 'Selatan',
            'blok_wa' => 'Blok 2',
            'urutan_tampil' => 1,
            'status_aktif' => true,
        ]);

        $outletR2 = Outlet::create([
            'kode_stand' => 'R-2',
            'nama_stand' => 'Royal Plaza 2',
            'wilayah_laporan' => 'Selatan',
            'blok_wa' => 'Blok 2',
            'urutan_tampil' => 2,
            'status_aktif' => true,
        ]);

        // Existing SPG matched case-insensitively by name
        $existingByName = User::create([
            'name' => 'Dodik',
            'username' => 'spg_dodik',
            'email' => 'dodik@amk.ops',
            'role' => 'spg',
            'password' => Hash::make('1234'),
            'status_aktif' => true,
        ]);

        // Existing SPG matched case-insensitively by username
        $existingByUsername = User::create([
            'name' => 'Martha Sari',
            'username' => 'MARTHA',
            'email' => 'martha@amk.ops',
            'role' => 'spg',
            'password' => Hash::make('1234'),
            'status_aktif' => true,
        ]);

        $payload = [
            'meta' => [
                'sumber' => 'Google Sheet nov26',
                'bulan' => '2026-11',
                'jumlah_laporan' => 3,
            ],
            'reports' => [
                [
                    'kode_stand' => 'R-1',
                    'tanggal' => '2026-11-01',
                    'spg_names' => ['dodik', 'martha', 'daffa'],
                    'nominal_per_kategori' => [
                        'NOM_AMK' => 4005000,
                        'NOM_KURMA' => 0,
                        'NOM_AMKOPI' => 984000,
                        'NOM_KEMASAN' => 0,
                    ],
                    'qty_per_item' => [
                        'QTY_CUP_12' => 286,
                        'QTY_CUP_22' => 183,
                        'QTY_CUP_16' => 0,
                        'QTY_CUP_KURMA' => 0,
                        'QTY_CUP_KOPI' => 79,
                        'QTY_PTT' => 0,
                    ],
                    'total_semua_penjualan' => 4989000,
                    'nominal_qris' => 0,
                    'nominal_tunai' => 4989000,
                    'biaya_harian' => [],
                    'total_biaya' => 0,
                    'sisa_setoran_tunai' => 4989000,
                    'penjualan_tambahan' => [],
                ],
                [
                    'kode_stand' => 'R-2',
                    'tanggal' => '2026-11-21',
                    'spg_names' => [],
                    'nominal_per_kategori' => [
                        'NOM_AMK' => 2528000,
                        'NOM_KURMA' => 0,
                        'NOM_AMKOPI' => 308000,
                        'NOM_KEMASAN' => 0,
                    ],
                    'qty_per_item' => [
                        'QTY_CUP_12' => 182,
                        'QTY_CUP_22' => 122,
                        'QTY_CUP_16' => 0,
                        'QTY_CUP_KURMA' => 0,
                        'QTY_CUP_KOPI' => 24,
                        'QTY_PTT' => 0,
                    ],
                    'total_semua_penjualan' => 2836000,
                    'nominal_qris' => 0,
                    'nominal_tunai' => 2836000,
                    'biaya_harian' => [],
                    'total_biaya' => 0,
                    'sisa_setoran_tunai' => 2836000,
                    'penjualan_tambahan' => [],
                ],
                [
                    'kode_stand' => 'TIDAK-ADA',
                    'tanggal' => '2026-11-01',
                    'spg_names' => ['daffa'],
                    'nominal_per_kategori' => ['NOM_AMK' => 100000],
                    'qty_per_item' => ['QTY_CUP_12' => 10],
                    'total_semua_penjualan' => 100000,
                    'nominal_qris' => 0,
                    'nominal_tunai' => 100000,
                    'biaya_harian' => [],
                    'total_biaya' => 0,
                    'sisa_setoran_tunai' => 100000,
                    'penjualan_tambahan' => [],
                ],
            ],
        ];

        file_put_contents($this->tempFile, json_encode($payload, JSON_PRETTY_PRINT));

        // 1st run: 2 created, 0 updated, 1 skipped
        $this->artisan('amk:import-menu1', ['file' => $this->tempFile])
            ->expectsOutputToContain("kode_stand: 'TIDAK-ADA'")
            ->expectsOutputToContain('Dibuat         : 2')
            ->expectsOutputToContain('Diupdate       : 0')
            ->expectsOutputToContain('Dilewati       : 1')
            ->expectsOutputToContain('Total Nominal  : Rp 7.825.000')
            ->assertExitCode(0);

        // Verify newly created SPG user 'daffa'
        $newSpg = User::where('username', 'daffa')->first();
        $this->assertNotNull($newSpg);
        $this->assertSame('spg', $newSpg->role);
        $this->assertFalse($newSpg->status_aktif);
        $this->assertNotSame('daffa', $newSpg->password);
        $this->assertNotSame('unknown', password_get_info($newSpg->password)['algoName']);

        // Verify report R-1
        $reportR1 = DailyReportMenu1::where('stand_id', $outletR1->id)
            ->where('tanggal', '2026-11-01')
            ->first();

        $this->assertNotNull($reportR1);
        $this->assertSame([$existingByName->id, $existingByUsername->id, $newSpg->id], $reportR1->spg_list);
        $this->assertSame(4989000, $reportR1->total_semua_penjualan);
        $this->assertSame(4005000, $reportR1->nominal_per_kategori['NOM_AMK']);
        $this->assertSame(79, $reportR1->qty_per_item['QTY_CUP_KOPI']);
        $this->assertNull($reportR1->submitted_by);
        $this->assertNull($reportR1->updated_by);

        // Verify report R-2 with empty spg_names
        $reportR2 = DailyReportMenu1::where('stand_id', $outletR2->id)
            ->where('tanggal', '2026-11-21')
            ->first();

        $this->assertNotNull($reportR2);
        $this->assertSame([], $reportR2->spg_list);
        $this->assertSame(2836000, $reportR2->total_semua_penjualan);

        // 2nd run: update existing report R-1 & ensure idempotency (no duplicate users or rows)
        $payload['reports'] = [
            array_merge($payload['reports'][0], [
                'total_semua_penjualan' => 5000000,
                'nominal_tunai' => 5000000,
                'sisa_setoran_tunai' => 5000000,
            ]),
        ];
        file_put_contents($this->tempFile, json_encode($payload, JSON_PRETTY_PRINT));

        $this->artisan('amk:import-menu1', ['file' => $this->tempFile])
            ->expectsOutputToContain('Dibuat         : 0')
            ->expectsOutputToContain('Diupdate       : 1')
            ->expectsOutputToContain('Dilewati       : 0')
            ->expectsOutputToContain('Total Nominal  : Rp 5.000.000')
            ->assertExitCode(0);

        $this->assertSame(2, DailyReportMenu1::count());
        $this->assertSame(3, User::where('role', 'spg')->count());

        $reportR1->refresh();
        $this->assertSame(5000000, $reportR1->total_semua_penjualan);
        $this->assertNull($reportR1->submitted_by);
        $this->assertNull($reportR1->updated_by);
    }

    public function test_import_menu1_fails_gracefully_when_file_missing(): void
    {
        $this->artisan('amk:import-menu1', ['file' => '/path/tidak/ada.json'])
            ->expectsOutputToContain('File tidak ditemukan')
            ->assertExitCode(1);
    }
}
