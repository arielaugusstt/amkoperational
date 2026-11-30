<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitMenu1Request;
use App\Http\Requests\SubmitMenu2Request;
use App\Http\Requests\SubmitMenu3Request;
use App\Http\Requests\SubmitStockOpnameRequest;
use App\Models\DailyInventoryMenu3;
use App\Models\DailyReportMenu1;
use App\Models\DailySaleMenu2;
use App\Models\Ingredient;
use App\Models\Menu;
use App\Models\Menu1NominalConfig;
use App\Models\Menu1QtyConfig;
use App\Models\MenuPrice;
use App\Models\Outlet;
use App\Models\StandIngredientStock;
use App\Models\StockOpnameRequest;
use App\Models\User;
use App\Services\ReverseAnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OperationalController extends Controller
{
    public function initialData()
    {
        $stands = Outlet::where('status_aktif', true)->orderBy('blok_wa')->orderBy('urutan_tampil')->get();
        $spgList = User::where('role', 'spg')->where('status_aktif', true)->orderBy('name')->get(['id', 'id_spg', 'name', 'username']);
        $menu1Nominals = Menu1NominalConfig::where('status_aktif', true)->orderBy('urutan')->get();
        $menu1Qtys = Menu1QtyConfig::where('status_aktif', true)->orderBy('urutan')->get();

        $menu2Items = Menu::with(['prices', 'cupIngredient', 'recipeItems'])->where('is_active', true)->orderBy('sort_order')->get();
        $menu2Prices = MenuPrice::all()->groupBy('menu_id');

        $ingredients = Ingredient::where('is_active', true)->orderBy('dashboard_tier')->orderBy('display_order')->get();
        $stocks = StandIngredientStock::all()->groupBy('stand_id');

        return response()->json([
            'stands' => $stands,
            'spg_list' => $spgList,
            'menu1_nominals' => $menu1Nominals,
            'menu1_qtys' => $menu1Qtys,
            'menu2_items' => $menu2Items,
            'menu2_prices' => $menu2Prices,
            'ingredients' => $ingredients,
            'stocks' => $stocks,
        ]);
    }

    public function todayStatus(Request $request)
    {
        $standId = $request->query('stand_id');
        $tanggal = $request->query('tanggal', date('Y-m-d'));

        if (! $standId) {
            return response()->json(['error' => 'stand_id diperlukan'], 400);
        }

        $m1 = DailyReportMenu1::where('stand_id', $standId)->where('tanggal', $tanggal)->first();
        $m2 = DailySaleMenu2::where('stand_id', $standId)->where('tanggal', $tanggal)->first();
        $m3 = DailyInventoryMenu3::where('stand_id', $standId)->where('tanggal', $tanggal)->first();

        return response()->json([
            'stand_id' => (int) $standId,
            'tanggal' => $tanggal,
            'menu1' => [
                'status' => $m1 ? 'Sudah Input' : 'Belum Input',
                'id' => $m1 ? $m1->id : null,
                'total_penjualan' => $m1 ? $m1->total_semua_penjualan : 0,
                'qty_per_item' => $m1 ? $m1->qty_per_item : [],
            ],
            'menu2' => [
                'status' => $m2 ? 'Sudah Input' : 'Belum Input',
                'id' => $m2 ? $m2->id : null,
                'grand_total' => $m2 ? $m2->grand_total : 0,
            ],
            'menu3' => [
                'status' => $m3 ? 'Sudah Input' : 'Belum Input',
                'id' => $m3 ? $m3->id : null,
            ],
        ]);
    }

    public function getMenu1(Request $request)
    {
        $standId = $request->query('stand_id');
        $tanggal = $request->query('tanggal', date('Y-m-d'));

        $report = DailyReportMenu1::where('stand_id', $standId)->where('tanggal', $tanggal)->first();
        if ($report) {
            $hasProof = ! empty($report->qris_proof_path) || ! empty($report->qris_proof_base64);
            $report->has_qris_proof = $hasProof;
            $report->qris_proof_url = $hasProof ? url('/api/qris-proof/'.$report->id) : null;
        }

        return response()->json(['data' => $report]);
    }

    public function submitMenu1(SubmitMenu1Request $request)
    {
        $standId = (int) $request->input('stand_id');
        $tanggal = $request->input('tanggal');
        $totalPenjualan = (int) $request->input('total_semua_penjualan');
        $qris = (int) $request->input('nominal_qris');
        $tunai = (int) $request->input('nominal_tunai');

        if (($qris + $tunai) !== $totalPenjualan) {
            $selisih = abs($totalPenjualan - ($qris + $tunai));

            return response()->json([
                'success' => false,
                'message' => 'Selisih Rp '.number_format($selisih, 0, ',', '.').' dengan Total Penjualan! Nominal QRIS + Tunai harus sama dengan Total Penjualan.',
            ], 422);
        }

        $userId = Auth::id();

        // Handle QRIS proof file storage
        $qrisProofPath = null;

        if ($request->hasFile('qris_proof')) {
            $file = $request->file('qris_proof');
            $qrisProofPath = $file->store('qris-proofs', 'local');
        } elseif ($request->filled('qris_proof_base64')) {
            $rawBase64 = $request->input('qris_proof_base64');
            if (preg_match('/^data:image\/(\w+);base64,/', $rawBase64, $matches)) {
                $ext = strtolower($matches[1]);
                if ($ext === 'jpeg') {
                    $ext = 'jpg';
                }
                if (! in_array($ext, ['jpg', 'png', 'webp'], true)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Format gambar bukti QRIS tidak didukung. Hanya JPG, PNG, dan WebP yang diizinkan.',
                    ], 422);
                }

                $cleanData = substr($rawBase64, strpos($rawBase64, ',') + 1);
                $decoded = base64_decode($cleanData);

                if ($decoded === false || strlen($decoded) > 2048 * 1024) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Gambar bukti QRIS melebihi batas ukuran maksimal 2MB atau rusak.',
                    ], 422);
                }

                $filename = 'qris-proofs/'.Str::uuid().'.'.$ext;
                Storage::disk('local')->put($filename, $decoded);
                $qrisProofPath = $filename;
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Format bukti QRIS harus berupa file gambar valid.',
                ], 422);
            }
        }

        $existingReport = DailyReportMenu1::where('stand_id', $standId)->where('tanggal', $tanggal)->first();
        if (! $qrisProofPath && $existingReport) {
            $qrisProofPath = $existingReport->qris_proof_path;
        }

        $report = DailyReportMenu1::updateOrCreate(
            ['stand_id' => $standId, 'tanggal' => $tanggal],
            [
                'spg_list' => $request->input('spg_list', []),
                'nominal_per_kategori' => $request->input('nominal_per_kategori', []),
                'penjualan_tambahan' => $request->input('penjualan_tambahan', []),
                'total_semua_penjualan' => $totalPenjualan,
                'nominal_qris' => $qris,
                'nominal_tunai' => $tunai,
                'biaya_harian' => $request->input('biaya_harian', []),
                'total_biaya' => (int) $request->input('total_biaya', 0),
                'sisa_setoran_tunai' => (int) $request->input('sisa_setoran_tunai', 0),
                'qris_proof_path' => $qrisProofPath,
                'qris_proof_base64' => null,
                'qty_per_item' => $request->input('qty_per_item', []),
                'submitted_by' => $existingReport ? $existingReport->submitted_by : $userId,
                'updated_by' => $userId,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Laporan Harian (Menu 1) berhasil disimpan!',
            'data' => $report,
        ]);
    }

    public function viewQrisProof($id)
    {
        $report = DailyReportMenu1::findOrFail($id);
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Only superadmin or the submitting SPG can view proof
        $isSuperadmin = $user->role === 'superadmin';
        $isOwner = (int) $report->submitted_by === (int) $user->id;

        if (! $isSuperadmin && ! $isOwner) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak berhak melihat bukti QRIS ini.',
            ], 403);
        }

        if (empty($report->qris_proof_path) || ! Storage::disk('local')->exists($report->qris_proof_path)) {
            return response()->json([
                'success' => false,
                'message' => 'File bukti QRIS tidak ditemukan di server.',
            ], 404);
        }

        return Storage::disk('local')->response($report->qris_proof_path);
    }

    public function getMenu2(Request $request, ReverseAnalyticsService $reverseService)
    {
        $standId = $request->query('stand_id');
        $tanggal = $request->query('tanggal', date('Y-m-d'));

        $menu1 = DailyReportMenu1::where('stand_id', $standId)->where('tanggal', $tanggal)->first();
        $menu2 = DailySaleMenu2::where('stand_id', $standId)->where('tanggal', $tanggal)->first();

        $filteredMenus = $standId ? $reverseService->getMenusForOutlet((int) $standId) : collect([]);

        return response()->json([
            'menu1_available' => $menu1 !== null,
            'menu1_total' => $menu1 ? $menu1->total_semua_penjualan : 0,
            'filtered_menus' => $filteredMenus,
            'data' => $menu2,
        ]);
    }

    public function submitMenu2(SubmitMenu2Request $request)
    {
        $standId = (int) $request->input('stand_id');
        $tanggal = $request->input('tanggal');
        $grandTotal = (int) $request->input('grand_total');

        $menu1 = DailyReportMenu1::where('stand_id', $standId)->where('tanggal', $tanggal)->first();
        if (! $menu1) {
            return response()->json([
                'success' => false,
                'message' => 'Data Laporan Harian (Menu 1) untuk Stand dan Tanggal ini belum tersedia! Harap segera input di Menu 1 terlebih dahulu.',
            ], 422);
        }

        if ($grandTotal !== (int) $menu1->total_semua_penjualan) {
            $selisih = abs((int) $menu1->total_semua_penjualan - $grandTotal);

            return response()->json([
                'success' => false,
                'message' => 'Grand Total Menu 2 (Rp '.number_format($grandTotal, 0, ',', '.').') berbeda Rp '.number_format($selisih, 0, ',', '.').' dengan Total Penjualan di Menu 1 (Rp '.number_format($menu1->total_semua_penjualan, 0, ',', '.').')! Nominal harus sama persis.',
            ], 422);
        }

        $userId = Auth::id();
        $existing = DailySaleMenu2::where('stand_id', $standId)->where('tanggal', $tanggal)->first();

        $sale = DailySaleMenu2::updateOrCreate(
            ['stand_id' => $standId, 'tanggal' => $tanggal],
            [
                'menu1_report_id' => $menu1->id,
                'items_sold' => $request->input('items_sold'),
                'unregistered_items' => $request->input('unregistered_items', []),
                'grand_total' => $grandTotal,
                'submitted_by' => $existing ? $existing->submitted_by : $userId,
                'updated_by' => $userId,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Form Penjualan (Menu 2) berhasil disimpan!',
            'data' => $sale,
        ]);
    }

    public function getMenu3(Request $request)
    {
        $standId = $request->query('stand_id');
        $tanggal = $request->query('tanggal', date('Y-m-d'));

        $menu1 = DailyReportMenu1::where('stand_id', $standId)->where('tanggal', $tanggal)->first();
        $existing = DailyInventoryMenu3::where('stand_id', $standId)->where('tanggal', $tanggal)->first();

        $prevDate = Carbon::parse($tanggal)->subDay()->format('Y-m-d');
        $prevReport = DailyInventoryMenu3::where('stand_id', $standId)->where('tanggal', $prevDate)->first();

        $prevStocksMap = [];
        if ($prevReport && ! empty($prevReport->inventory_items)) {
            foreach ($prevReport->inventory_items as $item) {
                $prevStocksMap[$item['ingredient_id']] = (float) ($item['stok_akhir'] ?? 0);
            }
        }

        $masterStocks = StandIngredientStock::where('stand_id', $standId)->get()->keyBy('ingredient_id');
        $ingredients = Ingredient::where('is_active', true)->orderBy('dashboard_tier')->orderBy('display_order')->get();

        $preparedItems = [];
        foreach ($ingredients as $ing) {
            $stokAwal = 0.0;
            if (isset($prevStocksMap[$ing->id])) {
                $stokAwal = $prevStocksMap[$ing->id];
            } elseif (isset($masterStocks[$ing->id])) {
                $stokAwal = (float) $masterStocks[$ing->id]->stok_terkini;
            }

            $refMenu1Qty = null;
            if ($ing->link_kode_qty_menu1 && $menu1 && isset($menu1->qty_per_item[$ing->link_kode_qty_menu1])) {
                $refMenu1Qty = (float) $menu1->qty_per_item[$ing->link_kode_qty_menu1];
            }

            $preparedItems[] = [
                'ingredient_id' => $ing->id,
                'kode_bahan' => $ing->code,
                'kategori_bahan' => $ing->category,
                'nama_bahan_baku' => $ing->name,
                'satuan' => $ing->base_unit,
                'link_kode_qty_menu1' => $ing->link_kode_qty_menu1,
                'ref_menu1_qty' => $refMenu1Qty,
                'stok_awal' => $stokAwal,
                'barang_masuk' => 0,
                'barang_terpakai' => $refMenu1Qty !== null ? $refMenu1Qty : 0,
                'barang_rusak' => 0,
                'stok_akhir' => $stokAwal,
            ];
        }

        return response()->json([
            'menu1_available' => $menu1 !== null,
            'existing' => $existing,
            'prepared_items' => $preparedItems,
        ]);
    }

    public function submitMenu3(SubmitMenu3Request $request)
    {
        $standId = (int) $request->input('stand_id');
        $tanggal = $request->input('tanggal');

        $menu1 = DailyReportMenu1::where('stand_id', $standId)->where('tanggal', $tanggal)->first();
        if (! $menu1) {
            return response()->json([
                'success' => false,
                'message' => 'Data Laporan Harian (Menu 1) untuk Stand dan Tanggal ini belum tersedia! Harap segera input di Menu 1 terlebih dahulu.',
            ], 422);
        }

        $userId = Auth::id();
        $items = $request->input('inventory_items');

        foreach ($items as &$item) {
            $awal = (float) ($item['stok_awal'] ?? 0);
            $masuk = (float) ($item['barang_masuk'] ?? 0);
            $terpakai = (float) ($item['barang_terpakai'] ?? 0);
            $rusak = (float) ($item['barang_rusak'] ?? 0);
            $item['stok_akhir'] = $awal + $masuk - $terpakai - $rusak;

            StandIngredientStock::updateOrCreate(
                ['stand_id' => $standId, 'ingredient_id' => $item['ingredient_id']],
                ['stok_terkini' => $item['stok_akhir']]
            );
        }

        $existing = DailyInventoryMenu3::where('stand_id', $standId)->where('tanggal', $tanggal)->first();

        $inventory = DailyInventoryMenu3::updateOrCreate(
            ['stand_id' => $standId, 'tanggal' => $tanggal],
            [
                'menu1_report_id' => $menu1->id,
                'inventory_items' => $items,
                'submitted_by' => $existing ? $existing->submitted_by : $userId,
                'updated_by' => $userId,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Form Bahan Baku (Menu 3) berhasil disimpan!',
            'data' => $inventory,
        ]);
    }

    public function submitStockOpname(SubmitStockOpnameRequest $request)
    {
        $userId = Auth::id();
        $opname = StockOpnameRequest::create([
            'stand_id' => $request->input('stand_id'),
            'tanggal' => $request->input('tanggal'),
            'opname_items' => $request->input('opname_items'),
            'catatan_spg' => $request->input('catatan_spg'),
            'status' => 'Pending',
            'requested_by' => $userId,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan Stock Opname berhasil dikirim dan menunggu persetujuan Superadmin.',
            'data' => $opname,
        ]);
    }
}
