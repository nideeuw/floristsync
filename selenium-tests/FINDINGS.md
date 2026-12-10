# Temuan audit keamanan (Selenium)

Audit eksplorasi ini dijalankan **hanya** ke server lokal (`php artisan serve` di 127.0.0.1) dan database TEST.
Tidak ada request ke website yang sudah online. Semua test ada di
`selenium-tests\tests\security\test_sec_audit.py`.

Keempat temuan sudah diperbaiki di kode aplikasi (lihat "Perbaikan" di tiap temuan). Sebelum perbaikan,
test-nya ditandai `xfail`; marker itu sudah dihapus, jadi sekarang test tersebut lolos dan menjaga agar
bug tidak kembali.

```powershell
selenium-tests\.venv\Scripts\pytest selenium-tests\tests\security
```

| ID | Judul | Risiko | Test | Status |
|----|-------|--------|------|--------|
| FND-01 | API lacak pesanan membuka pesanan member lain (IDOR) | Tinggi | AT-SEC-012 | Diperbaiki |
| FND-04 | Batas percobaan login bisa direset dengan header `X-Forwarded-For` | Sedang (bila aplikasi diakses tanpa proxy) | AT-SEC-042 | Diperbaiki |
| FND-02 | Kasir bisa membuka struk penjualan kasir lain | Rendah | AT-SEC-013 | Diperbaiki |
| FND-03 | Batas login dihitung per pintu, bukan per akun | Rendah | AT-SEC-041 | Diperbaiki |

---

## FND-01: `GET /api/track/{orderNumber}` mengembalikan pesanan siapa pun

**Lokasi:** `routes/api.php` (grup `role:member`), `App\Http\Controllers\Api\OrderController::track`.

**Langkah reproduksi**
1. Member A punya pesanan online, misalnya nomor `FS-20261209-000027`.
2. Login sebagai member B (member lain) di `/login`.
3. Dari browser yang sama, jalankan `fetch('/api/track/FS-20261209-000027', {headers: {Accept: 'application/json'}})`.

**Hasil:** status 200 dengan data pesanan A: status, status pembayaran, total, kurir, nomor resi,
nama produk, jumlah, subtotal, dan data pelacakan kurir jika ada resi. Kueri `whereOrderNumber`
juga menerima `midtrans_order_id` dan nomor POS (`POS-000123`), jadi penjualan kasir ikut terbaca.

**Seharusnya:** 404, seperti halaman `/track` (test AT-GM-041 menampilkan "Order not found") dan
`TransactionPolicy::view` (`denyAsNotFound` bila `user_id` berbeda).

**Risiko:** nomor pesanan hanya berisi tanggal dan id berurutan (`FS-YYYYMMDD-` + id 6 digit), jadi
mudah ditebak. Member mana pun bisa membaca isi dan nilai semua pesanan, nomor resi pelanggan lain,
dan riwayat pelacakan kurirnya. Batasnya 30 request per menit per user.

**Perbaikan:** `OrderController::track` sekarang menambah `->where('transaction_type', 'online')` dan
`->where('user_id', $request->user()->id)` sebelum `firstOrFail()`. Pesanan orang lain dan penjualan
POS menghasilkan 404. Tidak ada kode front-end yang memanggil endpoint ini.

## FND-04: `trustProxies(at: '*')` membuat batas login bisa dilewati

**Lokasi:** `bootstrap/app.php` (`$middleware->trustProxies(at: env('TRUSTED_PROXIES', '*'))`),
`App\Services\AreaAuthService::attempt` (kunci throttle = email | IP | role).

**Langkah reproduksi**
1. Gagal login 5 kali di `/admin/login` untuk `admin.order@floristsync.test`. Percobaan berikutnya
   menampilkan "Too many login attempts" (AT-SEC-040).
2. Dari halaman `/admin/login`, kirim POST `/admin/login` dengan `_token`, email, password, dan
   header `X-Forwarded-For: 203.0.113.77`.

**Hasil:** login berhasil dan diarahkan ke `/admin`. Laravel memakai IP dari header itu, jadi kunci
throttle berganti. Penyerang bisa terus menebak password dengan mengganti nilai header pada tiap request.

**Seharusnya:** tetap terkena batas.

**Risiko:** brute force password tanpa batas di ketiga pintu login, bila aplikasi bisa diakses
langsung tanpa proxy di depannya (seperti server lokal pada test ini). Koreksi dari versi awal laporan
ini: di belakang proxy yang menambahkan IP asli ke `X-Forwarded-For` (misalnya load balancer Render),
Laravel memakai IP paling kanan yang tidak dipercaya, jadi pemalsuan kemungkinan tidak tembus di sana.
Nilai `TRUSTED_PROXIES` di produksi tidak diperiksa (file `.env` utama sengaja tidak dibuka). Test
PHPUnit yang ada (`ErrorPagesAndHardeningTest`) juga mengandalkan proxy yang dibatasi.

**Perbaikan:** kunci throttle di `AreaAuthService::attempt` sekarang hanya email
(`login:<email>`), tanpa IP dan tanpa role. Ini sekaligus memperbaiki FND-03.
Efek samping: siapa pun yang tahu email seseorang bisa membuat akun itu terkunci paling lama 60 detik
dengan 5 password salah. Batas kasar per IP (`ThrottleLoginRequests`, 30 per menit per pintu) tetap
ada. Saran lanjutan (konfigurasi, bukan kode): isi `TRUSTED_PROXIES` di host dengan proxy yang
sebenarnya, karena throttle lain (register, lupa password, kode verifikasi) masih memakai IP.

## FND-02: struk POS milik kasir lain bisa dibuka

**Lokasi:** `App\Http\Controllers\Cashier\TransactionController::receipt`, yang hanya memeriksa
role kasir dan tipe `pos`.

**Langkah reproduksi**
1. Ada penjualan POS milik kasir A (id 16 di data demo).
2. Login sebagai kasir B di `/pos/login`.
3. Buka `/pos/receipt/16`.

**Hasil:** 200, struk lengkap tampil: item, total, metode bayar, nama kasir A, dan member jika ada.

**Seharusnya:** 403/404, sejalan dengan pembatalan POS yang memang menolak transaksi kasir lain
("You can only cancel your own transactions.", AT-SEC-014 lolos).

**Risiko:** rendah. Hanya sesama kasir, dan id berurutan memudahkan melihat semua struk.

**Perbaikan:** `TransactionController::receipt` sekarang menolak (404) bila `cashier_id` transaksi
bukan kasir yang login, sama seperti aturan pembatalan POS.

## FND-03: batas login dihitung per pintu

**Lokasi:** `AreaAuthService::attempt`, yang kuncinya memasukkan daftar role pintu.

**Langkah reproduksi:** gagal login 5 kali di `/admin/login` dengan satu email, lalu coba lagi di
`/pos/login` dengan email yang sama.

**Hasil:** percobaan ke-6 di `/pos/login` diproses biasa ("These credentials do not match our
records."), tanpa "Too many login attempts".

**Risiko:** rendah. Satu akun mendapat 5 percobaan di tiap pintu (`/login`, `/admin/login`,
`/pos/login`), jadi 15 percobaan per menit, bukan 5.

**Perbaikan:** lihat FND-04 (satu kunci per email untuk semua pintu).

---

## Diperiksa dan aman

| Test | Pemeriksaan | Hasil |
|------|-------------|-------|
| AT-SEC-001 | Guest mengirim POST/PATCH ke aksi staff | Diarahkan ke halaman login, tidak ada perubahan |
| AT-SEC-002 | Guest memanggil API internal | 401 |
| AT-SEC-003 | Form dari origin lain tanpa token CSRF (CSRF sungguhan) | 419, status pesanan tidak berubah |
| AT-SEC-010 | Member membuka/membayar/membatalkan pesanan member lain lewat web | 404 semua, data tidak berubah |
| AT-SEC-011 | Member memakai API pembayaran pada pesanan member lain | 403/404 |
| AT-SEC-014 | Kasir membatalkan penjualan kasir lain | Ditolak, status tetap `completed` |
| AT-SEC-020 | Kasir, admin_order, admin_inventory membuka ekspor laporan, staff, setting, API dashboard owner | 403 semua |
| AT-SEC-021 | Owner membuat akun owner baru (opsi tidak ada, `role_id` dipalsukan) | Ditolak |
| AT-SEC-030 | Nama produk CSV berisi formula `=HYPERLINK(...)` | Disimpan sebagai teks. Ekspor memakai pelindung formula (`ReportExport::FORMULA_STARTERS`) |
| AT-SEC-031 | File biner berekstensi `.csv` | "The file must be a plain text CSV file." |
| AT-SEC-032 | CSV dengan BOM + titik koma, dan CSV Windows-1252 | Terbaca benar |
| AT-SEC-033 | Nama produk CSV berisi `<img onerror=...>` | Di-escape, script tidak jalan |
| AT-SEC-040 | 5 kali gagal login | "Too many login attempts", password benar pun ditolak |

Blokir lintas role untuk halaman (GET) dan aksi (POST/PATCH dengan token CSRF) di setiap bagian
menghasilkan 403: AT-GM-060..061, AT-AO-020..021, AT-AI-040..041, AT-OWN-030..031, AT-CSH-030..031.

**Catatan tentang CSRF:** Laravel 13 (`PreventRequestForgery`) sengaja menerima request tanpa token
bila browser mengirim `Sec-Fetch-Site: same-origin`. Header ini diisi browser dan tidak bisa dipalsukan
oleh situs lain. Karena itu request tanpa token dari halaman aplikasi sendiri diterima, dan ini
**bukan** celah. Test CSRF yang benar adalah AT-SEC-003, yang mengirim form dari origin lain.

## Tidak dicakup

- API v1 dengan bearer token (Sanctum): login, abilities, dan token kedaluwarsa.
- Webhook Midtrans (`/api/midtrans/notification`) dan verifikasi signature-nya.
- Upload gambar produk (jenis file, ukuran).
- Hal yang butuh server produksi: HTTPS, header keamanan dari hosting, nilai `.env` produksi.
