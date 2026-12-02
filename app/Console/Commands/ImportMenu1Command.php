<?php

namespace App\Console\Commands;

use App\Models\DailyReportMenu1;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ImportMenu1Command extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'amk:import-menu1 {file : Path ke file JSON laporan Menu 1}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import data laporan harian Menu 1 dari file JSON ke tabel daily_reports_menu1';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $file = (string) $this->argument('file');

        if (! is_file($file) || ! is_readable($file)) {
            $this->error("File tidak ditemukan atau tidak dapat dibaca: {$file}");

            return self::FAILURE;
        }

        $raw = file_get_contents($file);
        if ($raw === false) {
            $this->error("Gagal membaca isi file: {$file}");

            return self::FAILURE;
        }

        $payload = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($payload)) {
            $this->error('Format JSON tidak valid: '.json_last_error_msg());

            return self::FAILURE;
        }

        if (! isset($payload['reports']) || ! is_array($payload['reports'])) {
            $this->error('Struktur JSON tidak valid: key "reports" harus berupa array.');

            return self::FAILURE;
        }

        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
        if (! empty($meta['sumber']) || ! empty($meta['bulan'])) {
            $this->info('Memulai import Menu 1'.(! empty($meta['sumber']) ? " ({$meta['sumber']})" : '').(! empty($meta['bulan']) ? " [{$meta['bulan']}]" : '').'...');
        }

        $reports = $payload['reports'];
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $newSpgCount = 0;
        $totalNominal = 0;
        $skippedMessages = [];

        DB::transaction(function () use (
            $reports,
            &$created,
            &$updated,
            &$skipped,
            &$newSpgCount,
            &$totalNominal,
            &$skippedMessages
        ): void {
            $outlets = Outlet::all()->keyBy('kode_stand');

            $spgByUsername = [];
            $spgByName = [];
            foreach (User::where('role', 'spg')->get() as $existingSpg) {
                $usernameKey = mb_strtolower(trim((string) $existingSpg->username));
                $nameKey = mb_strtolower(trim((string) $existingSpg->name));
                if ($usernameKey !== '') {
                    $spgByUsername[$usernameKey] = $existingSpg;
                }
                if ($nameKey !== '') {
                    $spgByName[$nameKey] = $existingSpg;
                }
            }

            foreach ($reports as $index => $report) {
                if (! is_array($report)) {
                    $skipped++;
                    $skippedMessages[] = "Index #{$index}: format item laporan tidak valid.";

                    continue;
                }

                $kodeStand = isset($report['kode_stand']) ? trim((string) $report['kode_stand']) : '';
                $tanggal = isset($report['tanggal']) ? trim((string) $report['tanggal']) : '';

                $outlet = $outlets->get($kodeStand);
                if (! $outlet) {
                    $skipped++;
                    $skippedMessages[] = "Index #{$index} (kode_stand: '{$kodeStand}', tanggal: '{$tanggal}'): outlet tidak ditemukan.";

                    continue;
                }

                if ($tanggal === '') {
                    $skipped++;
                    $skippedMessages[] = "Index #{$index} (kode_stand: '{$kodeStand}'): tanggal kosong.";

                    continue;
                }

                $spgIds = [];
                $spgNames = is_array($report['spg_names'] ?? null) ? $report['spg_names'] : [];

                foreach ($spgNames as $rawName) {
                    $cleanName = trim((string) $rawName);
                    if ($cleanName === '') {
                        continue;
                    }

                    $lower = mb_strtolower($cleanName);
                    $spgUser = $spgByUsername[$lower] ?? $spgByName[$lower] ?? null;

                    if (! $spgUser) {
                        $emailBase = preg_replace('/[^a-z0-9._-]/', '', $lower) ?: 'spg';
                        $email = $emailBase.'@amk.ops';
                        $suffix = 1;
                        while (User::where('email', $email)->exists()) {
                            $email = $emailBase.$suffix.'@amk.ops';
                            $suffix++;
                        }

                        $spgUser = User::create([
                            'name' => $cleanName,
                            'username' => $cleanName,
                            'email' => $email,
                            'role' => 'spg',
                            'password' => Hash::make(Str::random(32)),
                            'status_aktif' => false,
                        ]);

                        $spgByUsername[$lower] = $spgUser;
                        $spgByName[$lower] = $spgUser;
                        $newSpgCount++;
                    }

                    $spgId = (int) $spgUser->id;
                    if (! in_array($spgId, $spgIds, true)) {
                        $spgIds[] = $spgId;
                    }
                }

                $attributes = [
                    'spg_list' => $spgIds,
                    'nominal_per_kategori' => $report['nominal_per_kategori'] ?? [],
                    'penjualan_tambahan' => $report['penjualan_tambahan'] ?? [],
                    'total_semua_penjualan' => (int) ($report['total_semua_penjualan'] ?? 0),
                    'nominal_qris' => (int) ($report['nominal_qris'] ?? 0),
                    'nominal_tunai' => (int) ($report['nominal_tunai'] ?? 0),
                    'biaya_harian' => $report['biaya_harian'] ?? [],
                    'total_biaya' => (int) ($report['total_biaya'] ?? 0),
                    'sisa_setoran_tunai' => (int) ($report['sisa_setoran_tunai'] ?? 0),
                    'qty_per_item' => $report['qty_per_item'] ?? [],
                    'submitted_by' => null,
                    'updated_by' => null,
                ];

                if (array_key_exists('qris_proof_base64', $report)) {
                    $attributes['qris_proof_base64'] = $report['qris_proof_base64'];
                }

                if (array_key_exists('qris_proof_path', $report)) {
                    $attributes['qris_proof_path'] = $report['qris_proof_path'];
                }

                $record = DailyReportMenu1::updateOrCreate(
                    [
                        'stand_id' => $outlet->id,
                        'tanggal' => $tanggal,
                    ],
                    $attributes
                );

                if ($record->wasRecentlyCreated) {
                    $created++;
                } else {
                    $updated++;
                }

                $totalNominal += (int) $record->total_semua_penjualan;
            }
        });

        foreach ($skippedMessages as $message) {
            $this->warn("Dilewati - {$message}");
        }

        $this->newLine();
        $this->info('=== RINGKASAN IMPORT MENU 1 ===');
        $this->line("Dibuat         : {$created}");
        $this->line("Diupdate       : {$updated}");
        $this->line("Dilewati       : {$skipped}");
        $this->line("User SPG Baru  : {$newSpgCount}");
        $this->line('Total Nominal  : Rp '.number_format($totalNominal, 0, ',', '.'));

        return self::SUCCESS;
    }
}
