# FITUR BARU — Rekap Tahunan (Pivot Bulanan + Grafik + Export Excel)

**INSTRUKSI PENTING:** Ini fitur TAMBAHAN. Jangan mengubah tampilan, alur, atau logika fitur yang sudah ada (Menu 1/2/3, Master Data, Reverse Analytic, BI & Pivot Center, Generator WA, Stock Opname). Ikuti aturan keamanan di CLAUDE.md (auth + role superadmin, Form Request, `$fillable`, Pint, PHPUnit). Pakai helper `apiFetch` yang sudah ada.

---

## 1. Tujuan
Superadmin bisa melihat rekap **per bulan dalam satu tahun** (Jan–Des) untuk semua stand, dalam bentuk:
1. Tabel pivot: baris = stand, kolom = Jan … Des + Total + Rata-rata/bulan + % kontribusi.
2. Grafik pergerakan bulanan per stand (misal R-1 Jan → Nov, nanti Des), bisa membandingkan beberapa stand sekaligus.
3. Export seluruh pivot setahun ke Excel.

**Catatan data:** Data Jan–Okt 2026 hasil import hanya berisi `total_semua_penjualan` (tanpa SPG, QRIS, biaya, qty). Jadi metrik utama = **Omzet** dari `daily_reports_menu1.total_semua_penjualan`. Metrik lain hanya terisi untuk bulan yang diinput lewat app.

## 2. Backend

### Endpoint
`GET /api/admin/bi-yearly?year=2026` → masukkan ke grup route `auth` + `role:superadmin` (sama seperti `/api/admin/bi-analytics`).

- Validasi lewat Form Request baru `BiYearlyRequest`: `year` → `required|integer|min:2020|max:2100` (default tahun berjalan bila kosong).
- Method baru `AdminController::biYearly()` (atau service baru `YearlyRecapService` — lebih disukai, controller tetap tipis).

### Query
- Ambil `DailyReportMenu1` dengan `whereBetween('tanggal', ["{$year}-01-01", "{$year}-12-31"])`, select kolom yang perlu saja: `stand_id, tanggal, total_semua_penjualan, nominal_qris, nominal_tunai, total_biaya`.
- Kelompokkan per `stand_id` × bulan **di PHP** (jangan pakai fungsi SQL `MONTH()` / `strftime` agar jalan di MySQL dan SQLite test).
- Daftar stand: **semua stand aktif + stand nonaktif yang punya data di tahun itu** (contoh: RAMAYANA, TRANS yang sudah tutup harus tetap muncul). Urutkan seperti pivot yang ada: `blok_wa`, lalu `urutan_tampil`. Stand nonaktif ditaruh di akhir bloknya.

### Struktur respons (JSON)
```json
{
  "year": 2026,
  "months": [{"month":1,"label":"Jan","days_in_month":31,"has_data":true}, ... 12 item],
  "outlets": [
    {
      "stand_id": 1, "kode_stand": "R-1", "nama_stand": "Royal Plaza 1",
      "blok_wa": "Blok 2", "status_aktif": true,
      "monthly": {
        "1": {"omzet": 47400000, "hari_lapor": 31, "rata_harian": 1529032, "qris": 0, "tunai": 0, "biaya": 0},
        "12": null
      },
      "total": {"omzet": 0, "hari_lapor": 0, "rata_harian": 0, "rata_bulanan": 0, "kontribusi_persen": 0},
      "best_month": 3, "worst_month": 9
    }
  ],
  "totals_per_month": {"1": {"omzet": 529800000, "hari_lapor": 0}, "12": null},
  "grand_total": {"omzet": 0}
}
```
- Bulan tanpa data sama sekali → `null` (BUKAN 0), supaya Desember yang belum berjalan tampil "–" dan tidak menarik garis grafik ke nol.
- `rata_harian` = omzet ÷ hari_lapor (hari yang ada laporannya).
- `rata_bulanan` = total omzet ÷ jumlah bulan yang ada datanya.
- `best_month` / `worst_month` hanya dari bulan yang ada datanya.
- Jangan kirim gambar / base64 apa pun.

## 3. Frontend

### Menu baru
- Tambah tab superadmin baru **"Rekap Tahunan"** (`activeTab === 'admin_yearly'`) di navigasi admin (Navbar) dan di `app.jsx`, setelah "BI & Pivot Center". Komponen baru: `resources/js/pages/admin/RekapTahunan.jsx`.

### Kontrol atas
- Pemilih tahun (default tahun berjalan, tombol ◀ ▶).
- Tab metrik: **Omzet** (default) · **Rata-rata Harian** · **Jumlah Hari Lapor** · **QRIS vs Tunai** · **Biaya**. Pada metrik selain Omzet, tampilkan catatan kecil: "Data sebelum app dipakai hanya berisi omzet."
- Toggle tampilan: **Nominal** / **Pertumbuhan MoM %** (persen naik-turun dibanding bulan sebelumnya, hijau naik, merah turun).
- Filter blok (Semua / Blok 1 / Blok 2 / Blok 3) dan checkbox "Tampilkan stand nonaktif" (default dicentang).

### Tabel pivot
- Baris = stand (dikelompokkan per blok, dengan baris subtotal per blok), kolom = Jan … Des + **Total** + **Rata-rata/bln** + **% Kontribusi**.
- Baris paling bawah = **TOTAL SEMUA STAND** per bulan.
- Header kolom & kolom pertama sticky (bisa scroll horizontal di HP).
- Heatmap per baris: sel bulan terbaik hijau muda, terburuk merah muda (pakai `best_month`/`worst_month`).
- Format Rupiah memakai `formatters.js` yang ada. Bulan `null` tampil "–".
- Stand nonaktif diberi badge kecil abu-abu "Tutup".
- Klik nama stand → stand itu otomatis terpilih di grafik di bawah.

### Grafik
- Tambahkan library grafik **recharts** (saya MENYETUJUI penambahan dependensi ini).
- **Grafik garis "Pergerakan Omzet Bulanan"**: sumbu X Jan–Des, sumbu Y Rupiah (format ringkas: 47,4 jt). Multi-select stand (maks 6 garis, default R-1) + opsi garis "Total Semua Stand". Bulan `null` tidak digambar (`connectNulls={false}`). Tooltip: nama stand, bulan, omzet, perubahan % vs bulan sebelumnya.
- **Grafik batang "Total Omzet per Bulan"**: total semua stand Jan–Des, batang bulan tertinggi diberi warna berbeda.
- Grafik responsif (`ResponsiveContainer`), tetap terbaca di HP.
- Gaya visual mengikuti halaman BI & Pivot Center (Tailwind, warna & radius sama).

### Export Excel
Tombol **"Export Excel Setahun"** memakai `exceljs` (sudah terpasang — JANGAN pakai `xlsx`/SheetJS lama). Taruh fungsi baru di `resources/js/utils/yearlyExcelExporter.js`. Nama file: `Rekap Tahunan AMK {tahun}.xlsx`. Isi:
1. Sheet **"Omzet {tahun}"**: stand × Jan–Des + Total + Rata-rata/bln + % Kontribusi, subtotal per blok, baris TOTAL. Format angka `#,##0`, header tebal berwarna, freeze pane di B2, lebar kolom rapi, stand nonaktif ditandai "(Tutup)".
2. Sheet **"Rata-rata Harian"**: struktur sama, isi rata-rata harian.
3. Sheet **"Hari Lapor"**: jumlah hari laporan per stand per bulan.
4. Sheet **"Pertumbuhan MoM"**: % perubahan per bulan.
5. Sheet **"Data Harian"**: data mentah setahun (Tanggal, Kode Stand, Nama Stand, Omzet, QRIS, Tunai, Biaya), diurutkan tanggal lalu stand. Untuk ini buat endpoint kedua `GET /api/admin/bi-yearly/daily?year=` (superadmin, Form Request yang sama) yang mengembalikan baris harian.
Bulan tanpa data dibiarkan kosong di Excel (bukan 0).

## 4. Test (PHPUnit, `php artisan make:test --phpunit YearlyRecapTest`)
- `/api/admin/bi-yearly` → 401 tanpa login, 403 untuk SPG, 200 untuk superadmin.
- `year` tidak valid (huruf, 1999) → 422.
- Penjumlahan per bulan benar (buat beberapa laporan di 2 bulan dan 2 stand, cek `omzet`, `hari_lapor`, `rata_harian`, total per bulan & grand total).
- Bulan tanpa data bernilai `null`.
- Stand nonaktif yang punya data di tahun itu ikut muncul; stand nonaktif tanpa data tidak muncul.
- Data tahun lain tidak ikut terhitung.
- Endpoint `/daily` mengembalikan baris yang benar dan juga terlindungi auth/role.

## 5. Penutup
- Jalankan `vendor/bin/pint --dirty --format agent`, `php artisan test --compact` (SEMUA hijau, termasuk test lama), dan `npm run build` (harus sukses).
- Hanya jika semua lulus:
```bash
git add -A
git status   # pastikan .env, vendor/, node_modules/, storage/app/import/ TIDAK ikut
git commit -m "feat: menu Rekap Tahunan (pivot bulanan, grafik pergerakan omzet, export Excel setahun)"
git push origin HEAD
```
- Jika ada test gagal, JANGAN push — laporkan test mana dan alasannya.
- Di akhir berikan ringkasan: file baru/diubah, endpoint baru, dependensi baru, dan cara mencoba fitur (langkah klik).
