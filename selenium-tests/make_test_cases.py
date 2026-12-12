"""Builds TEST_CASES.md from the case table below and the real results in last-run.json.

    selenium-tests\\.venv\\Scripts\\python selenium-tests\\make_test_cases.py

Actual Result and Status come only from last-run.json (written by conftest after a run). A case
without a result there is listed as "Belum dijalankan".
"""
import json
from pathlib import Path

HERE = Path(__file__).resolve().parent

M = "member@floristsync.test"
PW = "password: password"

SCENARIOS = {
    "SC-FND-01": "Guest diarahkan ke pintu login yang benar",
    "SC-FND-02": "Tiga halaman login",
    "SC-GM-01": "Jelajah katalog",
    "SC-GM-02": "Login, register, lupa password member",
    "SC-GM-03": "Keranjang",
    "SC-GM-04": "Checkout sampai halaman pembayaran",
    "SC-GM-05": "Lacak pesanan dan ajukan pembatalan",
    "SC-GM-06": "Profil dan ganti email",
    "SC-GM-07": "Member diblokir dari URL staff",
    "SC-AO-01": "Login admin order",
    "SC-AO-02": "Kelola pesanan online",
    "SC-AO-03": "Admin order diblokir dari URL role lain",
    "SC-AI-01": "Login admin inventory",
    "SC-AI-02": "Kelola produk",
    "SC-AI-03": "Restock dan penyesuaian stok",
    "SC-AI-04": "Import produk dari CSV",
    "SC-AI-05": "Admin inventory diblokir dari URL role lain",
    "SC-OWN-01": "Login owner",
    "SC-OWN-02": "Laporan",
    "SC-OWN-03": "Kelola staff",
    "SC-OWN-04": "Owner diblokir dari URL role lain",
    "SC-OWN-05": "Keputusan permintaan pembatalan POS",
    "SC-CSH-01": "Login kasir",
    "SC-CSH-02": "Penjualan tunai di POS",
    "SC-CSH-03": "Pembatalan penjualan POS",
    "SC-CSH-04": "Kasir diblokir dari URL role lain",
    "SC-CSH-05": "Buka dan tutup shift",
    "SC-CSH-06": "Permintaan pembatalan ke owner",
    "SC-SEC-01": "Audit: tanpa login dan CSRF",
    "SC-SEC-02": "Audit: IDOR pesanan dan struk",
    "SC-SEC-03": "Audit: role lain ke fitur owner",
    "SC-SEC-04": "Audit: file CSV aneh",
    "SC-SEC-05": "Audit: batas percobaan login",
    "SC-RSP-01": "Tampilan di HP, tablet, dan laptop",
}

# (ID, scenario, title, precondition, steps, test data, expected, actual when xfail (known bug))
CASES = []


def case(tc, sc, title, pre, steps, data, expected, bug=None):
    CASES.append((tc, sc, title, pre, steps, data, expected, bug))


GUEST = [("001", "/admin", "/admin/login"), ("002", "/admin/orders", "/admin/login"),
         ("003", "/admin/products", "/admin/login"), ("004", "/admin/reports", "/admin/login"),
         ("005", "/admin/staff", "/admin/login"), ("006", "/pos", "/pos/login"),
         ("007", "/pos/history", "/pos/login"), ("008", "/pos/cancel", "/pos/login"),
         ("009", "/checkout", "/login"), ("010", "/track", "/login"), ("011", "/profile", "/login"),
         ("012", "/notifications", "/login")]
for n, page, door in GUEST:
    case(f"AT-FND-{n}", "SC-FND-01", f"Guest membuka {page}", "Belum login", f"Buka {page}", page,
         f"Diarahkan ke {door}")
for n, door, h1 in [("013", "/login", "Welcome back"), ("014", "/admin/login", "Staff sign in"),
                    ("015", "/pos/login", "Cashier sign in")]:
    case(f"AT-FND-{n}", "SC-FND-02", f"Halaman {door} tampil", "Belum login", f"Buka {door}", door,
         f"Judul \"{h1}\", kolom email dan tombol login tampil")

# ---- guest / member ----
case("AT-GM-001", "SC-GM-01", "Beranda tampil dan menaut ke katalog", "-", "Buka /, klik tautan katalog", "-",
     "Beranda tampil, tautan membuka katalog")
case("AT-GM-002", "SC-GM-01", "Cari produk di katalog", "Data demo", "Buka katalog, isi pencarian, klik Apply",
     "q = peony", "Hanya \"Peony Dream Flower Box\" tampil")
case("AT-GM-003", "SC-GM-01", "Pencarian tanpa hasil", "Data demo", "Cari kata yang tidak ada",
     "q = zzzz-no-such-flower", "\"No flowers found\", tidak ada kartu produk")
case("AT-GM-004", "SC-GM-01", "Detail produk", "Data demo", "Klik produk dari katalog", "Produk demo",
     "Judul halaman detail \"Peony Dream Flower Box\"")
case("AT-GM-010", "SC-GM-02", "Login member valid", "Akun member aktif", "Login di /login", f"{M}, {PW}",
     "Keluar dari /login, /track bisa dibuka (200)")
for n, who, door, data in [("011", "member, password salah", "/login", f"{M}, password salah"),
                           ("012", "admin order", "/login", "admin.order@floristsync.test"),
                           ("013", "kasir", "/login", "cashier@floristsync.test"),
                           ("014", "member", "/admin/login", M), ("015", "member", "/pos/login", M)]:
    case(f"AT-GM-{n}", "SC-GM-02", f"Login {who} di {door} ditolak", "Akun ada", f"Login di {door}", data,
         "Tetap di halaman login dengan pesan \"These credentials do not match our records.\"")
case("AT-GM-016", "SC-GM-02", "Register dengan kode email", "Email belum terdaftar",
     "Isi form register, baca kode 6 digit dari laravel.log, isi kode", "Email acak @gmail.com",
     "Akun member dibuat dan langsung login (/track 200)")
case("AT-GM-017", "SC-GM-02", "Register dengan kode salah", "Form register sudah dikirim", "Isi kode salah",
     "Kode salah", "\"That code is not correct.\", akun tidak dibuat")
case("AT-GM-018", "SC-GM-02", "Lupa password mengirim tautan", "Akun member ada", "Isi email di lupa password",
     "demo.member4@floristsync.test", "\"We have emailed you a password reset link.\", tautan /reset-password/ ada di log")
case("AT-GM-019", "SC-GM-02", "Lupa password email tidak dikenal", "-", "Isi email yang tidak terdaftar",
     "nobody@floristsync.test", "\"We could not find an account with this email address.\"")
case("AT-GM-020", "SC-GM-03", "Guest menambah ke keranjang", "Belum login", "Buka produk, klik Add to cart",
     "Peony Dream Flower Box", "Flash \"Peony Dream Flower Box added to cart.\"")
case("AT-GM-021", "SC-GM-03", "Checkout oleh guest", "Keranjang guest berisi produk", "Klik Checkout",
     "-", "Diarahkan ke /login")
case("AT-GM-022", "SC-GM-03", "Member menambah ke keranjang", "Login member", "Add to cart", "Produk demo",
     "Baris cart_items tersimpan di database")
case("AT-GM-023", "SC-GM-03", "Ubah jumlah di keranjang", "Keranjang berisi produk", "Ubah qty jadi 3, Update",
     "qty 3", "Flash \"Cart updated.\", qty 3")
case("AT-GM-024", "SC-GM-03", "Hapus dari keranjang", "Keranjang berisi produk", "Klik Remove", "-",
     "Flash \"Item removed.\", \"Your cart is empty\"")
case("AT-GM-025", "SC-GM-03", "Keranjang guest digabung saat login", "Guest punya keranjang",
     "Login sebagai member", "Member baru", "Produk dari keranjang guest ada di keranjang member")
case("AT-GM-030", "SC-GM-04", "Checkout ambil di toko", "Login member, keranjang berisi produk, key Midtrans sandbox",
     "Checkout, pilih pickup, Place order", "1 produk",
     "Pesanan pending_payment, stok -1, diarahkan ke /track/{id}/pay")
case("AT-GM-031", "SC-GM-04", "Checkout kirim kurir", "Seperti AT-GM-030, RajaOngkir/Nominatim palsu lokal",
     "Pilih delivery, cari \"kebayoran\", pilih tujuan, pilih JNE REG", "Tujuan 31555, REG Rp18.000",
     "Ongkir 18.000 tampil, pesanan menyimpan kurir jne/REG, total = item + 18.000")
case("AT-GM-040", "SC-GM-05", "Lacak pesanan sendiri", "Pesanan demo milik demo.member1", "Buka /track",
     "Pesanan selesai demo", "Detail status pesanan terbuka (\"Hide status\")")
case("AT-GM-041", "SC-GM-05", "Lacak pesanan member lain", "Login member lain", "Cari nomor pesanan orang lain",
     "Nomor pesanan demo", "\"Order not found\"")
case("AT-GM-042", "SC-GM-05", "Ajukan pembatalan pesanan dibayar", "Pesanan processing milik member",
     "Klik Cancel, isi alasan, konfirmasi", "Alasan teks",
     "Flash \"Your cancellation request ... has been sent\", cancel_request_status = pending")
case("AT-GM-043", "SC-GM-05", "Tidak ada pembatalan saat siap diambil", "Pesanan ready_for_pickup",
     "Buka /track", "-", "Tombol Cancel tidak ada")
case("AT-GM-050", "SC-GM-06", "Ubah profil", "Login member", "Ubah nama dan telepon, Save", "Nama/telepon baru",
     "\"Saved.\", data tersimpan")
case("AT-GM-051", "SC-GM-06", "Ganti email dengan kode", "Login member", "Isi email baru + password, isi kode dari log",
     "Email baru", "\"Your new email is confirmed and saved.\"")
case("AT-GM-052", "SC-GM-06", "Kode ganti email salah", "Ganti email sedang berjalan", "Isi kode salah", "000000",
     "\"That code is not correct.\", email lama tetap")
case("AT-GM-060", "SC-GM-07", "Member membuka 13 halaman staff", "Login member", "GET tiap halaman staff",
     "/admin/..., /pos/...", "403 semua")
case("AT-GM-061", "SC-GM-07", "Member mengirim aksi staff", "Login member", "POST/PATCH dengan token CSRF",
     "Ubah status, restock, staff, batal POS", "403 semua")

# ---- admin_order ----
case("AT-AO-001", "SC-AO-01", "Login admin order valid", "Akun admin order", "Login di /admin/login",
     f"admin.order@floristsync.test, {PW}", "Masuk ke /admin, /admin/orders 200")
for n, why, door in [("002", "password salah", "/admin/login"), ("003", "di pintu member", "/login"),
                     ("004", "di pintu POS", "/pos/login")]:
    case(f"AT-AO-{n}", "SC-AO-01", f"Login admin order {why} ditolak", "Akun admin order", f"Login di {door}",
         "admin.order@floristsync.test", "Tetap di halaman login dengan pesan gagal, /admin/orders tidak bisa dibuka")
case("AT-AO-010", "SC-AO-02", "Cari dan buka pesanan", "Pesanan processing", "Filter nomor, klik Open",
     "Nomor FS-SEL-...", "Baris pesanan tampil, halaman detail berjudul nomor itu")
case("AT-AO-011", "SC-AO-02", "Pickup: siap diambil lalu selesai", "Pesanan pickup processing",
     "Mark ready, lalu Mark picked up", "-", "\"Order status updated.\", status completed, tanpa tombol aksi")
case("AT-AO-012", "SC-AO-02", "Delivery: isi resi lalu selesai", "Pesanan delivery processing",
     "Isi resi, lalu Mark delivered", "JNE-SEL-0001",
     "\"Tracking number saved. Order marked as shipped.\", lalu completed")
case("AT-AO-013", "SC-AO-02", "Resi dengan karakter tidak sah", "Pesanan delivery processing", "Isi resi",
     "Resi dengan simbol", "\"The tracking number may only contain letters, numbers, and dashes.\"")
case("AT-AO-014", "SC-AO-02", "Pesanan belum dibayar", "Pesanan pending_payment", "Buka detail", "-",
     "Tanpa tombol aksi, \"Waiting for the customer to pay.\"")
case("AT-AO-020", "SC-AO-03", "Admin order membuka 21 halaman role lain", "Login admin order", "GET tiap halaman",
     "Halaman inventory, owner, kasir, member", "403 semua")
case("AT-AO-021", "SC-AO-03", "Admin order mengirim aksi role lain", "Login admin order",
     "POST/PATCH dengan token CSRF", "Produk, restock, staff, setting, batal POS, checkout", "403 semua")

# ---- admin_inventory ----
case("AT-AI-001", "SC-AI-01", "Login admin inventory valid", "Akun admin inventory", "Login di /admin/login",
     f"admin.inventory@floristsync.test, {PW}", "Masuk ke /admin, /admin/products 200")
for n, why, door in [("002", "password salah", "/admin/login"), ("003", "di pintu POS", "/pos/login")]:
    case(f"AT-AI-{n}", "SC-AI-01", f"Login admin inventory {why} ditolak", "Akun admin inventory",
         f"Login di {door}", "admin.inventory@floristsync.test",
         "Tetap di halaman login dengan pesan gagal, /admin/products tidak bisa dibuka")
case("AT-AI-010", "SC-AI-02", "Tambah produk dengan stok awal", "Login admin inventory",
     "Isi form produk, Save", "Harga 210.000, stok 7, Flower Box",
     "\"Product created.\", produk available, stok 7")
case("AT-AI-011", "SC-AI-02", "Tambah produk tanpa nama", "Login admin inventory",
     "Kosongkan nama (validasi browser dimatikan), Save", "Nama kosong",
     "Error validasi nama, jumlah produk tidak bertambah")
case("AT-AI-012", "SC-AI-02", "Ubah harga dan status", "Produk ada", "Edit harga dan status, Save",
     "175.000, Unavailable", "\"Product updated.\", data tersimpan")
case("AT-AI-013", "SC-AI-02", "Nonaktifkan produk", "Produk aktif", "Klik toggle, konfirmasi", "-",
     "\"Product deactivated.\", halaman produk di katalog 404")
case("AT-AI-020", "SC-AI-03", "Restock", "Produk stok 4", "Pilih produk, isi jumlah, Submit", "6, catatan",
     "\"Stock added to ...\", stok 10")
case("AT-AI-021", "SC-AI-03", "Penyesuaian negatif dengan alasan", "Produk stok 10",
     "Isi -3, alasan Wilted, catatan", "-3", "\"Stock adjusted for ...\", stok 7, alasan dan catatan tersimpan")
case("AT-AI-022", "SC-AI-03", "Penyesuaian nol ditolak", "Produk stok 5", "Isi 0, Submit", "0",
     "Error pada kolom change, stok tetap 5")
case("AT-AI-023", "SC-AI-03", "Penyesuaian di bawah nol ditolak", "Produk stok 5", "Isi -50, Submit", "-50",
     "\"... cannot go below zero.\", stok tetap 5")
case("AT-AI-024", "SC-AI-03", "Penyesuaian negatif tanpa alasan", "Produk stok 5", "Isi -1 tanpa alasan", "-1",
     "Error alasan wajib, stok tetap 5")
case("AT-AI-025", "SC-AI-03", "Kurangi stok dari halaman edit produk", "Produk stok 5",
     "Isi -2, pilih alasan, Adjust stock", "-2", "\"Stock updated.\", stok 3")
case("AT-AI-030", "SC-AI-04", "Import CSV satu baris baik satu buruk", "Login admin inventory",
     "Upload CSV", "1 baris valid, 1 baris kategori tidak ada",
     "Rows read 2, Created 1, satu baris gagal dengan pesan kategori, produk valid stok 5")
case("AT-AI-031", "SC-AI-04", "Import file yang sama dua kali", "Login admin inventory", "Upload CSV dua kali",
     "1 baris", "Impor kedua: Created 0, Unchanged 1, tidak ada duplikat, stok tetap 3")
case("AT-AI-032", "SC-AI-04", "Import tanpa kolom wajib", "Login admin inventory", "Upload CSV", "Kolom name,price",
     "\"Missing required column(s)\"")
case("AT-AI-033", "SC-AI-04", "Tombol Import CSV di daftar produk", "Login admin inventory",
     "Buka Product Catalog, klik Import CSV", "-", "Halaman import terbuka")
case("AT-AI-040", "SC-AI-05", "Admin inventory membuka halaman role lain", "Login admin inventory",
     "GET tiap halaman", "19 halaman", "403 semua")
case("AT-AI-041", "SC-AI-05", "Admin inventory mengirim aksi role lain", "Login admin inventory",
     "POST/PATCH dengan token CSRF", "7 aksi", "403 semua")

# ---- owner ----
case("AT-OWN-001", "SC-OWN-01", "Login owner valid", "Akun owner", "Login di /admin/login",
     f"owner@floristsync.test, {PW}", "Masuk ke /admin, /admin/reports 200")
for n, why, door in [("002", "password salah", "/admin/login"), ("003", "di pintu POS", "/pos/login"),
                     ("004", "di pintu member", "/login")]:
    case(f"AT-OWN-{n}", "SC-OWN-01", f"Login owner {why} ditolak", "Akun owner", f"Login di {door}",
         "owner@floristsync.test", "Tetap di halaman login dengan pesan gagal, /admin/reports tidak bisa dibuka")
case("AT-OWN-010", "SC-OWN-02", "Laporan penjualan", "Data demo 30 hari", "Buka /admin/reports", "-",
     "Tab Sales aktif, ada baris data")
case("AT-OWN-011", "SC-OWN-02", "Semua tab laporan", "Login owner", "Klik tiap tab",
     "Sales, Products, Stock, Waste, Cancellations, Shifts", "Tiap tab terbuka dan aktif")
for n, kind, ctype in [("012", "PDF", "application/pdf"), ("013", "Excel", "xlsx"), ("014", "CSV", "text/csv")]:
    case(f"AT-OWN-{n}", "SC-OWN-02", f"Ekspor laporan {kind}", "Login owner", f"Unduh ekspor {kind} (hanya header dicek)",
         "-", f"200, tipe {ctype}, attachment")
case("AT-OWN-015", "SC-OWN-02", "Rentang tanggal terbalik", "Login owner", "Isi from > to, Apply",
     "2026-12-01 s/d 2026-11-01", "Pesan \"must be a date after or equal to\"")
case("AT-OWN-016", "SC-OWN-02", "Filter laporan tanpa reload", "Login owner", "Isi from/to, Apply, lalu tombol Back",
     "2026-01-01 s/d 2026-01-02", "Isi dan URL berubah tanpa reload, Back mengembalikan filter awal")
case("AT-OWN-020", "SC-OWN-03", "Tambah kasir lalu login di POS", "Login owner, konfirmasi password",
     "Isi form staff role Cashier, Save, login di /pos/login", "Email acak, password 19 karakter",
     "\"Staff account ... created.\", role cashier, kasir masuk /pos")
case("AT-OWN-021", "SC-OWN-03", "Ubah staff", "Staff ada", "Ganti nama dan role", "Admin Inventory",
     "\"Staff account ... updated.\", nama dan role tersimpan")
case("AT-OWN-022", "SC-OWN-03", "Staff dinonaktifkan tidak bisa login", "Staff aktif", "Deactivate, konfirmasi, login",
     "-", "\"Staff account ... deactivated.\", login ditolak")
case("AT-OWN-023", "SC-OWN-03", "Password staff kurang dari 10", "Login owner", "Isi password pendek", "short1",
     "\"at least 10 characters\", akun tidak dibuat")
case("AT-OWN-024", "SC-OWN-03", "Simpan staff meminta password owner", "Belum konfirmasi password",
     "Isi form staff, Save, isi password owner", "-",
     "Modal meminta password owner, lalu akun langsung dibuat tanpa mengisi ulang form")
case("AT-OWN-025", "SC-OWN-03", "Ubah staff dengan password owner salah lalu benar", "Belum konfirmasi password",
     "Isi nama dan password baru, Save, isi password owner salah lalu benar", "-",
     "Password salah: error, isian tetap ada, data belum berubah. Password benar: tersimpan, staff bisa login")
case("AT-OWN-030", "SC-OWN-04", "Owner membuka halaman role lain", "Login owner", "GET tiap halaman",
     "20 halaman", "403 semua")
case("AT-OWN-031", "SC-OWN-04", "Owner mengirim aksi role lain", "Login owner", "POST/PATCH dengan token CSRF",
     "7 aksi", "403 semua")
case("AT-OWN-040", "SC-OWN-05", "Owner menyetujui permintaan", "Permintaan Pending dari kasir",
     "Cek badge, buka detail, Approve, konfirmasi", "-",
     "Transaksi cancelled, stok kembali sekali, audit mencatat owner")
case("AT-OWN-041", "SC-OWN-05", "Tolak tanpa catatan", "Permintaan Pending",
     "Reject tanpa catatan (validasi browser dimatikan)", "-",
     "\"Write a note for the cashier when you reject a request.\", tetap Pending")
case("AT-OWN-042", "SC-OWN-05", "Tolak dengan catatan", "Permintaan Pending", "Isi catatan, Reject, login kasir",
     "Catatan teks", "Transaksi dan stok tetap, kasir melihat Rejected dan catatannya")
case("AT-OWN-043", "SC-OWN-05", "Role lain tidak bisa memutuskan", "Login kasir, admin order, admin inventory",
     "GET halaman, PATCH approve/reject", "3 role", "403 semua, tetap Pending")

# ---- cashier ----
case("AT-CSH-001", "SC-CSH-01", "Login kasir valid", "Akun kasir", "Login di /pos/login",
     f"cashier@floristsync.test, {PW}", "Masuk ke /pos, /pos/history 200")
for n, why, door in [("002", "password salah", "/pos/login"), ("003", "di pintu admin", "/admin/login"),
                     ("004", "di pintu member", "/login")]:
    case(f"AT-CSH-{n}", "SC-CSH-01", f"Login kasir {why} ditolak", "Akun kasir", f"Login di {door}",
         "cashier@floristsync.test", "Tetap di halaman login dengan pesan gagal, /pos tidak bisa dibuka")
case("AT-CSH-010", "SC-CSH-02", "Penjualan tunai", "Produk harga 45.000 stok 10", "Cari produk, tambah, bayar tunai",
     "Uang 50.000", "\"Payment successful\", transaksi completed/cash/settlement, stok 9")
case("AT-CSH-011", "SC-CSH-02", "Struk penjualan tunai", "Penjualan selesai", "Buka /pos/receipt/{id}", "-",
     "Nomor pesanan dan nama produk tampil")
case("AT-CSH-012", "SC-CSH-02", "Uang tunai kurang", "Produk 45.000 di keranjang", "Isi uang", "1.000",
     "\"Cash is short by ...\", tombol bayar nonaktif, tidak ada transaksi")
case("AT-CSH-013", "SC-CSH-02", "Layar jual muat di HP", "Shift terbuka", "Buka /pos pada lebar 375",
     "375 x 667", "Daftar produk lebih lebar dari 300 px, tanpa geser samping")
case("AT-CSH-020", "SC-CSH-03", "Batalkan penjualan", "Penjualan tunai hari ini", "Cancel, refund Cash, isi alasan",
     "Alasan teks", "Flash \"Transaction ... has been cancelled and stock has been returned.\", stok kembali, struk tidak tersedia")
case("AT-CSH-021", "SC-CSH-03", "Batal tanpa alasan", "Penjualan tunai hari ini",
     "Kosongkan alasan (validasi browser dimatikan)", "-", "Error alasan, transaksi tetap completed")
case("AT-CSH-030", "SC-CSH-04", "Kasir membuka halaman role lain", "Login kasir", "GET tiap halaman", "17 halaman",
     "403 semua")
case("AT-CSH-031", "SC-CSH-04", "Kasir mengirim aksi role lain", "Login kasir", "POST/PATCH dengan token CSRF",
     "6 aksi", "403 semua")
case("AT-CSH-040", "SC-CSH-05", "Login tidak membuka shift", "Kasir baru tanpa shift", "Login, buka /pos, Open Shift",
     "Uang awal 200.000", "Form Open Shift tampil, shift baru ada setelah dibuka manual")
case("AT-CSH-041", "SC-CSH-05", "Shift berlanjut setelah logout", "Shift terbuka", "Logout, login lagi", "-",
     "Shift yang sama tetap terbuka")
case("AT-CSH-042", "SC-CSH-05", "Tutup shift menghitung selisih", "Uang awal 200.000, penjualan tunai 45.000",
     "Close Shift, isi uang hasil hitung", "240.000", "\"Cash Shortage\", selisih -5.000, shift tertutup")
case("AT-CSH-043", "SC-CSH-05", "Shift hari sebelumnya", "Shift dua hari lalu masih terbuka", "Buka /pos, tutup shift, buka baru",
     "100.000", "Tidak bisa jualan sebelum shift lama ditutup")
case("AT-CSH-044", "SC-CSH-05", "Tutup shift tanpa menghitung uang", "Shift terbuka",
     "Kosongkan jumlah (validasi browser dimatikan)", "-", "Error, shift tetap terbuka")
case("AT-CSH-050", "SC-CSH-06", "Kirim permintaan pembatalan", "Penjualan di luar shift aktif",
     "Request Cancellation, isi alasan, coba kirim lagi", "Alasan teks",
     "Status Pending, hanya satu permintaan, transaksi tetap completed")
case("AT-CSH-051", "SC-CSH-06", "Permintaan tanpa alasan", "Penjualan di luar shift aktif",
     "Kosongkan alasan (validasi browser dimatikan)", "-", "Error alasan, permintaan tidak dibuat")
case("AT-CSH-052", "SC-CSH-06", "Penjualan kasir lain", "Penjualan dan permintaan milik kasir lain",
     "Buka /pos/cancel, kirim permintaan untuk id itu", "-", "Tidak tampil, 403/404, permintaan tidak dibuat")
case("AT-CSH-053", "SC-CSH-06", "Refund yang disetujui masuk shift aktif", "Penjualan di shift lama, shift baru terbuka",
     "Kasir meminta, owner Approve, kasir tutup shift", "Uang awal 200.000, refund 45.000",
     "Stok kembali, kas shift baru berkurang sekali, selisih kedua shift 0")

# ---- security ----
case("AT-SEC-001", "SC-SEC-01", "Guest mengirim aksi staff", "Belum login", "POST/PATCH ke 4 aksi staff", "-",
     "Diarahkan ke halaman login, tidak ada perubahan")
case("AT-SEC-002", "SC-SEC-01", "Guest memanggil API internal", "Belum login", "GET 5 endpoint /api", "-", "401")
case("AT-SEC-003", "SC-SEC-01", "CSRF dari origin lain", "Login admin order, pesanan processing",
     "Form dari 127.0.0.1:8002 mengirim PATCH status", "Tanpa token", "419, status pesanan tetap")
case("AT-SEC-010", "SC-SEC-02", "Member membuka pesanan member lain (web)", "Pesanan milik member lain",
     "GET pay/invoice, POST cancel/received/resend", "id pesanan orang lain", "404 semua, data tetap")
case("AT-SEC-011", "SC-SEC-02", "API pembayaran pesanan member lain", "Pesanan milik member lain",
     "POST charge, payment-status, cancel-charge", "id pesanan orang lain", "403/404")
case("AT-SEC-012", "SC-SEC-02", "API lacak pesanan member lain", "Pesanan milik member lain",
     "GET /api/track/{nomor}", "Nomor pesanan orang lain", "404",
     "200 dengan isi pesanan member lain (FND-01)")
case("AT-SEC-013", "SC-SEC-02", "Struk kasir lain", "Penjualan milik kasir lain", "Kasir kedua membuka struk",
     "/pos/receipt/{id}", "403/404", "200, struk tampil (FND-02)")
case("AT-SEC-014", "SC-SEC-02", "Batalkan penjualan kasir lain", "Penjualan milik kasir lain",
     "Kasir kedua POST /pos/cancel/{id}", "-", "Ditolak, transaksi tetap completed")
case("AT-SEC-020", "SC-SEC-03", "Kasir/admin ke fitur owner", "Login kasir, admin order, admin inventory",
     "GET ekspor laporan, staff, setting, API dashboard", "3 role", "403 semua")
case("AT-SEC-021", "SC-SEC-03", "Owner membuat owner baru", "Login owner, konfirmasi password",
     "Cek opsi role, kirim role_id owner", "role_id owner", "Opsi tidak ada, akun tidak dibuat")
case("AT-SEC-030", "SC-SEC-04", "CSV berisi formula", "Login admin inventory", "Import CSV",
     "=HYPERLINK(...)", "Nama disimpan apa adanya sebagai teks")
case("AT-SEC-031", "SC-SEC-04", "File biner berekstensi .csv", "Login admin inventory", "Upload", "PNG palsu",
     "\"The file must be a plain text CSV file.\"")
case("AT-SEC-032", "SC-SEC-04", "CSV BOM + titik koma, dan Windows-1252", "Login admin inventory", "Import dua file",
     "Nama dengan é dan ï", "Kedua produk dibuat dengan nama benar")
case("AT-SEC-033", "SC-SEC-04", "CSV berisi HTML/script", "Login admin inventory", "Import lalu buka daftar produk",
     "<img onerror=...>", "Script tidak jalan")
case("AT-RSP-001", "SC-RSP-01", "Halaman guest tanpa geser samping", "Lebar 375, 768, 1280",
     "Buka tiap halaman", "Beranda, katalog, produk, keranjang, login, register", "Lebar halaman tidak melebihi layar")
case("AT-RSP-002", "SC-RSP-01", "Halaman member tanpa geser samping", "Lebar 375, 768, 1280",
     "Buka tiap halaman", "Keranjang, checkout, pesanan, profil", "Lebar halaman tidak melebihi layar")
case("AT-RSP-003", "SC-RSP-01", "Halaman admin order tanpa geser samping", "Lebar 375, 768, 1280",
     "Buka tiap halaman", "Dashboard, pesanan, pengiriman, pembatalan", "Lebar halaman tidak melebihi layar")
case("AT-RSP-004", "SC-RSP-01", "Halaman admin inventory tanpa geser samping", "Lebar 375, 768, 1280",
     "Buka tiap halaman", "Dashboard, produk, stok", "Lebar halaman tidak melebihi layar")
case("AT-RSP-005", "SC-RSP-01", "Halaman owner tanpa geser samping", "Lebar 375, 768, 1280",
     "Buka tiap halaman", "Dashboard, laporan, transaksi, staff, setting", "Lebar halaman tidak melebihi layar")
case("AT-RSP-006", "SC-RSP-01", "Halaman kasir tanpa geser samping", "Lebar 375, 768, 1280",
     "Buka tiap halaman", "Jual, riwayat, pembatalan", "Lebar halaman tidak melebihi layar")
case("AT-SEC-040", "SC-SEC-05", "Login dibatasi setelah 5 gagal", "Akun admin order",
     "5 kali password salah, lalu password benar", "-", "\"Too many login attempts\"")
case("AT-SEC-041", "SC-SEC-05", "Batas login berlaku di semua pintu", "5 gagal di /admin/login",
     "Coba lagi di /pos/login", "-", "\"Too many login attempts\"",
     "Diproses biasa, pesan kredensial salah (FND-03)")
case("AT-SEC-042", "SC-SEC-05", "Batas login tidak bisa direset X-Forwarded-For", "5 gagal di /admin/login",
     "Login benar dengan header X-Forwarded-For lain", "203.0.113.77", "Tetap dibatasi",
     "Login berhasil ke /admin (FND-04)")

STATUS = {"passed": "Lulus", "failed": "Gagal", "skipped": "Di-skip", "xfail": "Gagal (bug, xfail)",
          "xpass": "Lulus (xfail tak terduga)", "none": "Belum dijalankan"}


def merge(records):
    """Several records for one ID (parametrized tests): the worst outcome wins."""
    order = ["failed", "xpass", "xfail", "skipped", "passed"]
    worst = min(records, key=lambda r: order.index(r["outcome"]))
    return worst["outcome"], worst["message"]


def cell(text):
    return str(text).replace("|", "\\|").replace("\n", " ")


def main():
    data = json.loads((HERE / "last-run.json").read_text(encoding="utf-8"))
    by_id = {}
    for r in data["results"]:
        by_id.setdefault(r["id"], []).append(r)
    known = {c[0] for c in CASES}
    missing = sorted(set(by_id) - known)
    if missing:
        raise SystemExit(f"Add these IDs to make_test_cases.py: {missing}")

    counts = {}
    rows = []
    for tc, sc, title, pre, steps, test_data, expected, bug in CASES:
        outcome, message = merge(by_id[tc]) if tc in by_id else ("none", "")
        counts[outcome] = counts.get(outcome, 0) + 1
        if outcome == "passed":
            actual = expected
        elif outcome == "xfail":
            actual = bug or message
        elif outcome == "skipped":
            actual = f"Di-skip: {message}"
        elif outcome == "none":
            actual = "-"
        else:
            actual = message
        rows.append(f"| {sc} | {tc} | {cell(title)} | {cell(pre)} | {cell(steps)} | {cell(test_data)} | "
                    f"{cell(expected)} | {cell(actual)} | {STATUS[outcome]} |")

    summary = ", ".join(f"{STATUS[k]}: {v}" for k, v in sorted(counts.items()))
    out = [
        "# Test case Selenium FloristSync",
        "",
        f"Dibuat oleh `make_test_cases.py` dari `last-run.json` (run selesai {data['finished']}).",
        "Actual Result dan Status berasal dari run itu. Jangan diedit manual; jalankan ulang test lalu script ini.",
        "",
        f"**Ringkasan ({len(CASES)} test case):** {summary}.",
        "",
        "Bug yang ditemukan audit, beserta perbaikannya, ada di `FINDINGS.md`.",
        "",
        "## Skenario",
        "",
        "| ID Skenario | Skenario |",
        "|---|---|",
        *[f"| {k} | {v} |" for k, v in SCENARIOS.items()],
        "",
        "## Test case",
        "",
        "| ID Skenario | ID Test Case | Judul | Pre-kondisi | Langkah | Data Uji | Expected Result | Actual Result | Status |",
        "|---|---|---|---|---|---|---|---|---|",
        *rows,
        "",
    ]
    (HERE / "TEST_CASES.md").write_text("\n".join(out), encoding="utf-8", newline="\n")
    print(f"TEST_CASES.md written: {summary}")


if __name__ == "__main__":
    main()
