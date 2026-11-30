# REVISI KEAMANAN & STABILITAS — AMK Operational

**INSTRUKSI PENTING:** Jangan mengubah tampilan, alur, atau logika bisnis fitur yang sudah ada (Menu 1/2/3, Master Data, Reverse Analytic, BI & Pivot Center, Generator WA, Stock Opname). Fokus HANYA pada keamanan, otorisasi, dan stabilitas. Ikuti aturan di CLAUDE.md (Pint, PHPUnit, konvensi Laravel). Setelah semua selesai dan test hijau, commit & push ke git (lihat bagian 9).

---

## 1. AUTENTIKASI & OTORISASI SEMUA ENDPOINT (KRITIS)
Saat ini semua route di `routes/web.php` bisa diakses tanpa login.
- Biarkan publik HANYA: `POST /api/login`, `GET /api/me`, dan SPA fallback.
- Buat middleware role `EnsureUserHasRole` (alias `role`), daftarkan di `bootstrap/app.php`.
- Kelompokkan route:
  - `auth` + `role:spg,superadmin`: `/api/initial-data`, `/api/status-today`, `/api/menu1/*`, `/api/menu2/*`, `/api/menu3/*`, `/api/stock-opname/submit`, `/api/logout`.
  - `auth` + `role:superadmin`: semua `/api/admin/*` dan `/api/master-data/*`.
- Request tanpa login → 401 JSON; role salah → 403 JSON.
- Cek ulang user `status_aktif`: user nonaktif yang sedang login harus otomatis ditolak (403) di middleware.
- Frontend: jika respons API 401, arahkan kembali ke halaman Login. Pastikan SEMUA request POST/PUT/DELETE mengirim header `X-CSRF-TOKEN` dari meta tag (buat satu helper `apiFetch` di `resources/js/utils/` dan pakai di semua halaman).

## 2. PIN & PASSWORD (KRITIS)
- Masukkan `pin_plain` ke `#[Hidden]` di `app/Models/User.php` SEKARANG, agar tidak bocor di `/api/login`, `/api/me`, `/api/master-data`.
- Buat migration baru yang: (a) memastikan setiap user punya `password` hash dari `pin_plain`, lalu (b) menghapus kolom `pin_plain`. Login hanya memakai `Hash::check`. Hapus semua pembandingan PIN plain-text di `AuthController` (login & changePassword) dan di `MasterDataController` (createSPG, updateSPG, importMasterData) — simpan hanya hash.
- Master Data SPG di admin tidak boleh lagi menampilkan PIN. Ganti dengan tombol "Reset PIN" (admin mengetik PIN baru).
- Minimal panjang password Superadmin 8 karakter.

## 3. HAPUS AKUN ADMIN DEFAULT & SELF-HEALING DI REQUEST (KRITIS)
- Hapus total pembuatan otomatis user `admin` / `admin123` di `AuthController::ensureUsersTable()` dan fallback di `login()`.
- Hapus `ensureUsersTable()` dan `ensureSystemBootstrapped()` dari semua controller. Tidak boleh ada `Artisan::call('migrate')`, `Schema::table`, atau seeder yang berjalan dari HTTP request.
- Pembuatan superadmin pertama dipindah ke Artisan command `php artisan amk:create-admin` (interaktif: username + password), dan seeder hanya membuat admin jika `app()->environment('local','testing')`.
- Endpoint `POST /api/master-data/seed-defaults` hanya boleh di environment `local` (selain itu 403).
- Hapus kredensial demo dari README.md (ganti dengan petunjuk `amk:create-admin`).

## 4. LOGIN HARDENING
- Rate limit login: maksimal 5 percobaan per menit per kombinasi username+IP (`RateLimiter` / `throttle`), respons 429 dengan pesan Bahasa Indonesia.
- Setelah login sukses panggil `$request->session()->regenerate()` (cegah session fixation).
- Samakan pesan gagal login: "Username atau PIN salah." (jangan bedakan user tidak ada vs PIN salah).
- `remember me` jangan dipaksa `true`; ikuti checkbox dari form (default false).

## 5. ENDPOINT DESTRUKTIF
Untuk `delete-operational-data`, semua `*/delete-all`, `*/bulk-delete`, dan `master-data/import` mode replace:
- Wajib role superadmin + field `confirm_password` yang dicek dengan `Hash::check` terhadap password admin yang login.
- `scope=all` hanya diizinkan bila `config('app.env') !== 'production'` ATAU ada konfirmasi teks `HAPUS SEMUA`.
- Bungkus penghapusan multi-tabel dengan `DB::transaction`.
- Catat ke log (`Log::channel('daily')`) siapa, kapan, IP, scope, jumlah baris terhapus.

## 6. VALIDASI INPUT & MASS ASSIGNMENT
- Ganti `protected $guarded = [];` di semua model menjadi `$fillable` eksplisit.
- Pindahkan validasi ke Form Request (`php artisan make:request`), termasuk:
  - nominal & qty: `integer|min:0|max:1000000000`;
  - isi array (`items_sold.*`, `qty_per_item.*`, `biaya_harian.*`, `opname_items.*`) divalidasi tipe & batasnya;
  - `updateSettings`: hanya izinkan key yang ada di whitelist (jangan terima key sembarang);
  - `updateRecipeParam`: whitelist `param_key`.
- `submitted_by` / `updated_by` wajib terisi dari `Auth::id()` (karena kini wajib login).

## 7. BUKTI QRIS (UPLOAD)
- Ganti penyimpanan `qris_proof_base64` ke file: validasi `image|mimes:jpg,jpeg,png,webp|max:2048`, simpan di disk `local` (private) folder `qris-proofs/`, simpan path di kolom `qris_proof_path`.
- Buat route `auth`-protected untuk melihat gambar (superadmin, atau SPG pemilik laporan).
- `dashboardStats` dan `biAnalytics` JANGAN mengirim isi gambar; cukup flag `has_qris_proof` + URL.
- Buat migration yang memindahkan data base64 lama ke file lalu mengosongkan kolom base64 (jangan hapus data).

## 8. KONFIGURASI, HEADER & DEPENDENSI
- Tambah middleware security headers untuk semua respons web: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, dan HSTS bila request HTTPS.
- `.env.example` untuk produksi: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `SESSION_LIFETIME=480`.
- Pastikan `.env` tidak ter-track git (`git rm --cached .env` bila ternyata ter-track) dan tidak ada secret di repo.
- Saya MENYETUJUI perubahan dependensi ini: paket npm `xlsx@0.18.5` punya kerentanan yang diketahui (prototype pollution & ReDoS). Pindahkan semua pemakaian SheetJS ke `exceljs` (sudah terpasang) lalu hapus `xlsx` dari package.json. Jika ada fitur yang tidak bisa diganti, pakai SheetJS resmi versi ≥ 0.20.2 dari `https://cdn.sheetjs.com`.
- Jalankan `composer audit` dan `npm audit`, perbaiki temuan high/critical yang aman diperbaiki.

## 9. MIGRATION BERBAHAYA
- `2026_11_19_150000_upgrade_to_3layer_bom_and_seed_all_data.php` bisa men-drop tabel transaksi. Tambahkan pengaman: jika tabel `daily_reports_menu1` (atau tabel transaksi lain) berisi data, BATALKAN dengan exception berisi pesan jelas — jangan pernah drop tabel berisi data.
- Hapus pemanggilan seeder dari dalam migration; seeding hanya lewat `db:seed`.

## 10. RAPIKAN KODE
- Hapus `app/Services/ReverseAnalyticService.php` (alias duplikat); pakai `ReverseAnalyticsService` di semua tempat.
- Hapus `resources/views/welcome.blade.php` jika tidak dipakai route mana pun.
- Hapus `.phpunit.result.cache` dari repo bila ter-track.

## 11. TEST
- Perbaiki 6 test di `tests/Feature/AmkOperationalTest.php` yang saat ini gagal/error, sesuaikan dengan login wajib (`actingAs`).
- Buat test baru `SecurityTest` (`php artisan make:test --phpunit SecurityTest`) yang membuktikan:
  - endpoint admin & master-data → 401 tanpa login, 403 untuk SPG;
  - `pin_plain`/`password` tidak muncul di respons `/api/login`, `/api/me`, `/api/master-data`;
  - login gagal ke-6 dalam 1 menit → 429;
  - user nonaktif ditolak;
  - `delete-operational-data` tanpa `confirm_password` benar → 422;
  - upload QRIS non-gambar ditolak.
- Jalankan `vendor/bin/pint --dirty --format agent`, lalu `php artisan test --compact`. SEMUA test harus hijau dan `npm run build` harus sukses.

## 12. COMMIT & PUSH
Hanya jika langkah 11 lulus semua:
```bash
git add -A
git status   # pastikan .env, vendor/, node_modules/ TIDAK ikut
git commit -m "security: wajib auth & role di semua API, hash PIN, hapus admin default, rate limit login, hardening upload & endpoint destruktif"
git push origin HEAD
```
Jika ada test yang gagal, JANGAN push — laporkan test mana yang gagal dan alasannya.

Di akhir, berikan ringkasan: file yang diubah, migration baru, dan langkah manual yang perlu saya lakukan setelah deploy.