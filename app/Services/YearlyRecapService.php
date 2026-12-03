<?php

namespace App\Services;

use App\Models\DailyReportMenu1;
use App\Models\Outlet;
use Carbon\Carbon;

class YearlyRecapService
{
    private const MONTH_LABELS = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /**
     * Build yearly monthly pivot recap for all active outlets + inactive outlets with data in $year.
     *
     * @return array<string, mixed>
     */
    public function getYearlyRecap(int $year): array
    {
        $startDate = sprintf('%04d-01-01', $year);
        $endDate = sprintf('%04d-12-31', $year);

        $reports = DailyReportMenu1::query()
            ->select([
                'stand_id',
                'tanggal',
                'total_semua_penjualan',
                'nominal_qris',
                'nominal_tunai',
                'total_biaya',
            ])
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->get();

        // Aggregate per stand_id x month in PHP (database-agnostic for MySQL & SQLite)
        $grouped = [];
        $standIdsWithData = [];
        $monthTotalsRaw = [];

        foreach ($reports as $rep) {
            $standId = (int) $rep->stand_id;
            $month = (int) substr((string) $rep->tanggal, 5, 2);
            if ($month < 1 || $month > 12) {
                continue;
            }

            $standIdsWithData[$standId] = true;

            if (! isset($grouped[$standId][$month])) {
                $grouped[$standId][$month] = [
                    'omzet' => 0,
                    'hari_lapor' => 0,
                    'qris' => 0,
                    'tunai' => 0,
                    'biaya' => 0,
                ];
            }

            $omzet = (int) $rep->total_semua_penjualan;
            $qris = (int) $rep->nominal_qris;
            $tunai = (int) $rep->nominal_tunai;
            $biaya = (int) $rep->total_biaya;

            $grouped[$standId][$month]['omzet'] += $omzet;
            $grouped[$standId][$month]['hari_lapor'] += 1;
            $grouped[$standId][$month]['qris'] += $qris;
            $grouped[$standId][$month]['tunai'] += $tunai;
            $grouped[$standId][$month]['biaya'] += $biaya;

            if (! isset($monthTotalsRaw[$month])) {
                $monthTotalsRaw[$month] = [
                    'omzet' => 0,
                    'hari_lapor' => 0,
                    'qris' => 0,
                    'tunai' => 0,
                    'biaya' => 0,
                ];
            }

            $monthTotalsRaw[$month]['omzet'] += $omzet;
            $monthTotalsRaw[$month]['hari_lapor'] += 1;
            $monthTotalsRaw[$month]['qris'] += $qris;
            $monthTotalsRaw[$month]['tunai'] += $tunai;
            $monthTotalsRaw[$month]['biaya'] += $biaya;
        }

        // All active outlets + inactive outlets that have data in this year
        $allOutlets = Outlet::query()
            ->where(function ($query) use ($standIdsWithData) {
                $query->where('status_aktif', true);
                if (! empty($standIdsWithData)) {
                    $query->orWhereIn('id', array_keys($standIdsWithData));
                }
            })
            ->get();

        // Sort by blok_wa, active before inactive within the same blok, then urutan_tampil, then id
        $sortedOutlets = $allOutlets->sort(function (Outlet $a, Outlet $b) {
            $blokCmp = strcmp((string) $a->blok_wa, (string) $b->blok_wa);
            if ($blokCmp !== 0) {
                return $blokCmp;
            }

            $activeA = $a->status_aktif ? 0 : 1;
            $activeB = $b->status_aktif ? 0 : 1;
            if ($activeA !== $activeB) {
                return $activeA <=> $activeB;
            }

            $orderCmp = ((int) $a->urutan_tampil) <=> ((int) $b->urutan_tampil);
            if ($orderCmp !== 0) {
                return $orderCmp;
            }

            return ((int) $a->id) <=> ((int) $b->id);
        })->values();

        // Build months metadata (1..12) and totals_per_month
        $monthsMeta = [];
        $totalsPerMonth = [];
        $grandTotalOmzet = 0;
        $grandTotalHariLapor = 0;
        $grandTotalQris = 0;
        $grandTotalTunai = 0;
        $grandTotalBiaya = 0;
        $activeMonthsCount = 0;

        for ($m = 1; $m <= 12; $m++) {
            $hasData = isset($monthTotalsRaw[$m]);
            $monthsMeta[] = [
                'month' => $m,
                'label' => self::MONTH_LABELS[$m],
                'days_in_month' => Carbon::createFromDate($year, $m, 1)->daysInMonth,
                'has_data' => $hasData,
            ];

            if ($hasData) {
                $mt = $monthTotalsRaw[$m];
                $totalsPerMonth[(string) $m] = [
                    'omzet' => $mt['omzet'],
                    'hari_lapor' => $mt['hari_lapor'],
                    'rata_harian' => $mt['hari_lapor'] > 0 ? (int) round($mt['omzet'] / $mt['hari_lapor']) : 0,
                    'qris' => $mt['qris'],
                    'tunai' => $mt['tunai'],
                    'biaya' => $mt['biaya'],
                ];

                $grandTotalOmzet += $mt['omzet'];
                $grandTotalHariLapor += $mt['hari_lapor'];
                $grandTotalQris += $mt['qris'];
                $grandTotalTunai += $mt['tunai'];
                $grandTotalBiaya += $mt['biaya'];
                $activeMonthsCount++;
            } else {
                $totalsPerMonth[(string) $m] = null;
            }
        }

        // Build per-outlet pivot rows
        $outletRows = [];
        foreach ($sortedOutlets as $outlet) {
            $standId = (int) $outlet->id;
            $monthly = [];
            $totalOmzet = 0;
            $totalHariLapor = 0;
            $totalQris = 0;
            $totalTunai = 0;
            $totalBiaya = 0;
            $monthsWithData = 0;
            $bestMonth = null;
            $bestOmzet = null;
            $worstMonth = null;
            $worstOmzet = null;

            for ($m = 1; $m <= 12; $m++) {
                if (isset($grouped[$standId][$m])) {
                    $cell = $grouped[$standId][$m];
                    $hariLapor = $cell['hari_lapor'];
                    $omzet = $cell['omzet'];

                    $monthly[(string) $m] = [
                        'omzet' => $omzet,
                        'hari_lapor' => $hariLapor,
                        'rata_harian' => $hariLapor > 0 ? (int) round($omzet / $hariLapor) : 0,
                        'qris' => $cell['qris'],
                        'tunai' => $cell['tunai'],
                        'biaya' => $cell['biaya'],
                    ];

                    $totalOmzet += $omzet;
                    $totalHariLapor += $hariLapor;
                    $totalQris += $cell['qris'];
                    $totalTunai += $cell['tunai'];
                    $totalBiaya += $cell['biaya'];
                    $monthsWithData++;

                    if ($bestOmzet === null || $omzet > $bestOmzet) {
                        $bestOmzet = $omzet;
                        $bestMonth = $m;
                    }
                    if ($worstOmzet === null || $omzet < $worstOmzet) {
                        $worstOmzet = $omzet;
                        $worstMonth = $m;
                    }
                } else {
                    $monthly[(string) $m] = null;
                }
            }

            $outletRows[] = [
                'stand_id' => $standId,
                'kode_stand' => $outlet->kode_stand,
                'nama_stand' => $outlet->nama_stand,
                'blok_wa' => $outlet->blok_wa,
                'status_aktif' => (bool) $outlet->status_aktif,
                'monthly' => $monthly,
                'total' => [
                    'omzet' => $totalOmzet,
                    'hari_lapor' => $totalHariLapor,
                    'rata_harian' => $totalHariLapor > 0 ? (int) round($totalOmzet / $totalHariLapor) : 0,
                    'rata_bulanan' => $monthsWithData > 0 ? (int) round($totalOmzet / $monthsWithData) : 0,
                    'qris' => $totalQris,
                    'tunai' => $totalTunai,
                    'biaya' => $totalBiaya,
                    'kontribusi_persen' => $grandTotalOmzet > 0
                        ? round(($totalOmzet / $grandTotalOmzet) * 100, 2)
                        : 0,
                ],
                'best_month' => $bestMonth,
                'worst_month' => $worstMonth,
            ];
        }

        return [
            'year' => $year,
            'months' => $monthsMeta,
            'outlets' => $outletRows,
            'totals_per_month' => $totalsPerMonth,
            'grand_total' => [
                'omzet' => $grandTotalOmzet,
                'hari_lapor' => $grandTotalHariLapor,
                'rata_harian' => $grandTotalHariLapor > 0 ? (int) round($grandTotalOmzet / $grandTotalHariLapor) : 0,
                'rata_bulanan' => $activeMonthsCount > 0 ? (int) round($grandTotalOmzet / $activeMonthsCount) : 0,
                'qris' => $grandTotalQris,
                'tunai' => $grandTotalTunai,
                'biaya' => $grandTotalBiaya,
            ],
        ];
    }

    /**
     * Get raw daily rows for a full year (used for Excel "Data Harian" export).
     *
     * @return array<string, mixed>
     */
    public function getDailyRows(int $year): array
    {
        $startDate = sprintf('%04d-01-01', $year);
        $endDate = sprintf('%04d-12-31', $year);

        $outletsById = Outlet::all()->keyBy('id');

        $reports = DailyReportMenu1::query()
            ->select([
                'stand_id',
                'tanggal',
                'total_semua_penjualan',
                'nominal_qris',
                'nominal_tunai',
                'total_biaya',
            ])
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->orderBy('tanggal')
            ->get();

        $rows = $reports->map(function (DailyReportMenu1 $rep) use ($outletsById) {
            $outlet = $outletsById->get($rep->stand_id);

            return [
                'tanggal' => (string) $rep->tanggal,
                'stand_id' => (int) $rep->stand_id,
                'kode_stand' => $outlet ? $outlet->kode_stand : '-',
                'nama_stand' => $outlet ? $outlet->nama_stand : '-',
                'blok_wa' => $outlet ? $outlet->blok_wa : '',
                'urutan_tampil' => $outlet ? (int) $outlet->urutan_tampil : 999,
                'status_aktif' => $outlet ? (bool) $outlet->status_aktif : false,
                'omzet' => (int) $rep->total_semua_penjualan,
                'qris' => (int) $rep->nominal_qris,
                'tunai' => (int) $rep->nominal_tunai,
                'biaya' => (int) $rep->total_biaya,
            ];
        })->sort(function (array $a, array $b) {
            $dateCmp = strcmp($a['tanggal'], $b['tanggal']);
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            $blokCmp = strcmp($a['blok_wa'], $b['blok_wa']);
            if ($blokCmp !== 0) {
                return $blokCmp;
            }

            $activeCmp = ($a['status_aktif'] ? 0 : 1) <=> ($b['status_aktif'] ? 0 : 1);
            if ($activeCmp !== 0) {
                return $activeCmp;
            }

            $orderCmp = $a['urutan_tampil'] <=> $b['urutan_tampil'];
            if ($orderCmp !== 0) {
                return $orderCmp;
            }

            return strcmp($a['kode_stand'], $b['kode_stand']);
        })->map(fn (array $r) => [
            'tanggal' => $r['tanggal'],
            'stand_id' => $r['stand_id'],
            'kode_stand' => $r['kode_stand'],
            'nama_stand' => $r['nama_stand'],
            'omzet' => $r['omzet'],
            'qris' => $r['qris'],
            'tunai' => $r['tunai'],
            'biaya' => $r['biaya'],
        ])->values()->all();

        return [
            'year' => $year,
            'rows' => $rows,
        ];
    }
}
