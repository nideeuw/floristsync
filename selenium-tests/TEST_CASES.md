# Test case Selenium FloristSync

Dibuat oleh `make_test_cases.py` dari `last-run.json` (run selesai 2026-12-10 14:52:32; semua test keamanan AT-SEC diulang, selesai 2026-12-10 15:05:06).
Actual Result dan Status berasal dari run itu. Jangan diedit manual; jalankan ulang test lalu script ini.

**Ringkasan (134 test case):** Lulus: 134.

Bug yang ditemukan audit, beserta perbaikannya, ada di `FINDINGS.md`.

## Skenario

| ID Skenario | Skenario |
|---|---|
| SC-FND-01 | Guest diarahkan ke pintu login yang benar |
| SC-FND-02 | Tiga halaman login |
| SC-GM-01 | Jelajah katalog |
| SC-GM-02 | Login, register, lupa password member |
| SC-GM-03 | Keranjang |
| SC-GM-04 | Checkout sampai halaman pembayaran |
| SC-GM-05 | Lacak pesanan dan ajukan pembatalan |
| SC-GM-06 | Profil dan ganti email |
| SC-GM-07 | Member diblokir dari URL staff |
| SC-AO-01 | Login admin order |
| SC-AO-02 | Kelola pesanan online |
| SC-AO-03 | Admin order diblokir dari URL role lain |
| SC-AI-01 | Login admin inventory |
| SC-AI-02 | Kelola produk |
| SC-AI-03 | Restock dan penyesuaian stok |
| SC-AI-04 | Import produk dari CSV |
| SC-AI-05 | Admin inventory diblokir dari URL role lain |
| SC-OWN-01 | Login owner |
| SC-OWN-02 | Laporan |
| SC-OWN-03 | Kelola staff |
| SC-OWN-04 | Owner diblokir dari URL role lain |
| SC-OWN-05 | Keputusan permintaan pembatalan POS |
| SC-CSH-01 | Login kasir |
| SC-CSH-02 | Penjualan tunai di POS |
| SC-CSH-03 | Pembatalan penjualan POS |
| SC-CSH-04 | Kasir diblokir dari URL role lain |
| SC-CSH-05 | Buka dan tutup shift |
| SC-CSH-06 | Permintaan pembatalan ke owner |
| SC-SEC-01 | Audit: tanpa login dan CSRF |
| SC-SEC-02 | Audit: IDOR pesanan dan struk |
| SC-SEC-03 | Audit: role lain ke fitur owner |
| SC-SEC-04 | Audit: file CSV aneh |
| SC-SEC-05 | Audit: batas percobaan login |

## Test case

| ID Skenario | ID Test Case | Judul | Pre-kondisi | Langkah | Data Uji | Expected Result | Actual Result | Status |
|---|---|---|---|---|---|---|---|---|
| SC-FND-01 | AT-FND-001 | Guest membuka /admin | Belum login | Buka /admin | /admin | Diarahkan ke /admin/login | Diarahkan ke /admin/login | Lulus |
| SC-FND-01 | AT-FND-002 | Guest membuka /admin/orders | Belum login | Buka /admin/orders | /admin/orders | Diarahkan ke /admin/login | Diarahkan ke /admin/login | Lulus |
| SC-FND-01 | AT-FND-003 | Guest membuka /admin/products | Belum login | Buka /admin/products | /admin/products | Diarahkan ke /admin/login | Diarahkan ke /admin/login | Lulus |
| SC-FND-01 | AT-FND-004 | Guest membuka /admin/reports | Belum login | Buka /admin/reports | /admin/reports | Diarahkan ke /admin/login | Diarahkan ke /admin/login | Lulus |
| SC-FND-01 | AT-FND-005 | Guest membuka /admin/staff | Belum login | Buka /admin/staff | /admin/staff | Diarahkan ke /admin/login | Diarahkan ke /admin/login | Lulus |
| SC-FND-01 | AT-FND-006 | Guest membuka /pos | Belum login | Buka /pos | /pos | Diarahkan ke /pos/login | Diarahkan ke /pos/login | Lulus |
| SC-FND-01 | AT-FND-007 | Guest membuka /pos/history | Belum login | Buka /pos/history | /pos/history | Diarahkan ke /pos/login | Diarahkan ke /pos/login | Lulus |
| SC-FND-01 | AT-FND-008 | Guest membuka /pos/cancel | Belum login | Buka /pos/cancel | /pos/cancel | Diarahkan ke /pos/login | Diarahkan ke /pos/login | Lulus |
| SC-FND-01 | AT-FND-009 | Guest membuka /checkout | Belum login | Buka /checkout | /checkout | Diarahkan ke /login | Diarahkan ke /login | Lulus |
| SC-FND-01 | AT-FND-010 | Guest membuka /track | Belum login | Buka /track | /track | Diarahkan ke /login | Diarahkan ke /login | Lulus |
| SC-FND-01 | AT-FND-011 | Guest membuka /profile | Belum login | Buka /profile | /profile | Diarahkan ke /login | Diarahkan ke /login | Lulus |
| SC-FND-01 | AT-FND-012 | Guest membuka /notifications | Belum login | Buka /notifications | /notifications | Diarahkan ke /login | Diarahkan ke /login | Lulus |
| SC-FND-02 | AT-FND-013 | Halaman /login tampil | Belum login | Buka /login | /login | Judul "Welcome back", kolom email dan tombol login tampil | Judul "Welcome back", kolom email dan tombol login tampil | Lulus |
| SC-FND-02 | AT-FND-014 | Halaman /admin/login tampil | Belum login | Buka /admin/login | /admin/login | Judul "Staff sign in", kolom email dan tombol login tampil | Judul "Staff sign in", kolom email dan tombol login tampil | Lulus |
| SC-FND-02 | AT-FND-015 | Halaman /pos/login tampil | Belum login | Buka /pos/login | /pos/login | Judul "Cashier sign in", kolom email dan tombol login tampil | Judul "Cashier sign in", kolom email dan tombol login tampil | Lulus |
| SC-GM-01 | AT-GM-001 | Beranda tampil dan menaut ke katalog | - | Buka /, klik tautan katalog | - | Beranda tampil, tautan membuka katalog | Beranda tampil, tautan membuka katalog | Lulus |
| SC-GM-01 | AT-GM-002 | Cari produk di katalog | Data demo | Buka katalog, isi pencarian, klik Apply | q = peony | Hanya "Peony Dream Flower Box" tampil | Hanya "Peony Dream Flower Box" tampil | Lulus |
| SC-GM-01 | AT-GM-003 | Pencarian tanpa hasil | Data demo | Cari kata yang tidak ada | q = zzzz-no-such-flower | "No flowers found", tidak ada kartu produk | "No flowers found", tidak ada kartu produk | Lulus |
| SC-GM-01 | AT-GM-004 | Detail produk | Data demo | Klik produk dari katalog | Produk demo | Judul halaman detail "Peony Dream Flower Box" | Judul halaman detail "Peony Dream Flower Box" | Lulus |
| SC-GM-02 | AT-GM-010 | Login member valid | Akun member aktif | Login di /login | member@floristsync.test, password: password | Keluar dari /login, /track bisa dibuka (200) | Keluar dari /login, /track bisa dibuka (200) | Lulus |
| SC-GM-02 | AT-GM-011 | Login member, password salah di /login ditolak | Akun ada | Login di /login | member@floristsync.test, password salah | Tetap di halaman login dengan pesan "These credentials do not match our records." | Tetap di halaman login dengan pesan "These credentials do not match our records." | Lulus |
| SC-GM-02 | AT-GM-012 | Login admin order di /login ditolak | Akun ada | Login di /login | admin.order@floristsync.test | Tetap di halaman login dengan pesan "These credentials do not match our records." | Tetap di halaman login dengan pesan "These credentials do not match our records." | Lulus |
| SC-GM-02 | AT-GM-013 | Login kasir di /login ditolak | Akun ada | Login di /login | cashier@floristsync.test | Tetap di halaman login dengan pesan "These credentials do not match our records." | Tetap di halaman login dengan pesan "These credentials do not match our records." | Lulus |
| SC-GM-02 | AT-GM-014 | Login member di /admin/login ditolak | Akun ada | Login di /admin/login | member@floristsync.test | Tetap di halaman login dengan pesan "These credentials do not match our records." | Tetap di halaman login dengan pesan "These credentials do not match our records." | Lulus |
| SC-GM-02 | AT-GM-015 | Login member di /pos/login ditolak | Akun ada | Login di /pos/login | member@floristsync.test | Tetap di halaman login dengan pesan "These credentials do not match our records." | Tetap di halaman login dengan pesan "These credentials do not match our records." | Lulus |
| SC-GM-02 | AT-GM-016 | Register dengan kode email | Email belum terdaftar | Isi form register, baca kode 6 digit dari laravel.log, isi kode | Email acak @gmail.com | Akun member dibuat dan langsung login (/track 200) | Akun member dibuat dan langsung login (/track 200) | Lulus |
| SC-GM-02 | AT-GM-017 | Register dengan kode salah | Form register sudah dikirim | Isi kode salah | Kode salah | "That code is not correct.", akun tidak dibuat | "That code is not correct.", akun tidak dibuat | Lulus |
| SC-GM-02 | AT-GM-018 | Lupa password mengirim tautan | Akun member ada | Isi email di lupa password | demo.member4@floristsync.test | "We have emailed you a password reset link.", tautan /reset-password/ ada di log | "We have emailed you a password reset link.", tautan /reset-password/ ada di log | Lulus |
| SC-GM-02 | AT-GM-019 | Lupa password email tidak dikenal | - | Isi email yang tidak terdaftar | nobody@floristsync.test | "We could not find an account with this email address." | "We could not find an account with this email address." | Lulus |
| SC-GM-03 | AT-GM-020 | Guest menambah ke keranjang | Belum login | Buka produk, klik Add to cart | Peony Dream Flower Box | Flash "Peony Dream Flower Box added to cart." | Flash "Peony Dream Flower Box added to cart." | Lulus |
| SC-GM-03 | AT-GM-021 | Checkout oleh guest | Keranjang guest berisi produk | Klik Checkout | - | Diarahkan ke /login | Diarahkan ke /login | Lulus |
| SC-GM-03 | AT-GM-022 | Member menambah ke keranjang | Login member | Add to cart | Produk demo | Baris cart_items tersimpan di database | Baris cart_items tersimpan di database | Lulus |
| SC-GM-03 | AT-GM-023 | Ubah jumlah di keranjang | Keranjang berisi produk | Ubah qty jadi 3, Update | qty 3 | Flash "Cart updated.", qty 3 | Flash "Cart updated.", qty 3 | Lulus |
| SC-GM-03 | AT-GM-024 | Hapus dari keranjang | Keranjang berisi produk | Klik Remove | - | Flash "Item removed.", "Your cart is empty" | Flash "Item removed.", "Your cart is empty" | Lulus |
| SC-GM-03 | AT-GM-025 | Keranjang guest digabung saat login | Guest punya keranjang | Login sebagai member | Member baru | Produk dari keranjang guest ada di keranjang member | Produk dari keranjang guest ada di keranjang member | Lulus |
| SC-GM-04 | AT-GM-030 | Checkout ambil di toko | Login member, keranjang berisi produk, key Midtrans sandbox | Checkout, pilih pickup, Place order | 1 produk | Pesanan pending_payment, stok -1, diarahkan ke /track/{id}/pay | Pesanan pending_payment, stok -1, diarahkan ke /track/{id}/pay | Lulus |
| SC-GM-04 | AT-GM-031 | Checkout kirim kurir | Seperti AT-GM-030, RajaOngkir/Nominatim palsu lokal | Pilih delivery, cari "kebayoran", pilih tujuan, pilih JNE REG | Tujuan 31555, REG Rp18.000 | Ongkir 18.000 tampil, pesanan menyimpan kurir jne/REG, total = item + 18.000 | Ongkir 18.000 tampil, pesanan menyimpan kurir jne/REG, total = item + 18.000 | Lulus |
| SC-GM-05 | AT-GM-040 | Lacak pesanan sendiri | Pesanan demo milik demo.member1 | Buka /track | Pesanan selesai demo | Detail status pesanan terbuka ("Hide status") | Detail status pesanan terbuka ("Hide status") | Lulus |
| SC-GM-05 | AT-GM-041 | Lacak pesanan member lain | Login member lain | Cari nomor pesanan orang lain | Nomor pesanan demo | "Order not found" | "Order not found" | Lulus |
| SC-GM-05 | AT-GM-042 | Ajukan pembatalan pesanan dibayar | Pesanan processing milik member | Klik Cancel, isi alasan, konfirmasi | Alasan teks | Flash "Your cancellation request ... has been sent", cancel_request_status = pending | Flash "Your cancellation request ... has been sent", cancel_request_status = pending | Lulus |
| SC-GM-05 | AT-GM-043 | Tidak ada pembatalan saat siap diambil | Pesanan ready_for_pickup | Buka /track | - | Tombol Cancel tidak ada | Tombol Cancel tidak ada | Lulus |
| SC-GM-06 | AT-GM-050 | Ubah profil | Login member | Ubah nama dan telepon, Save | Nama/telepon baru | "Saved.", data tersimpan | "Saved.", data tersimpan | Lulus |
| SC-GM-06 | AT-GM-051 | Ganti email dengan kode | Login member | Isi email baru + password, isi kode dari log | Email baru | "Your new email is confirmed and saved." | "Your new email is confirmed and saved." | Lulus |
| SC-GM-06 | AT-GM-052 | Kode ganti email salah | Ganti email sedang berjalan | Isi kode salah | 000000 | "That code is not correct.", email lama tetap | "That code is not correct.", email lama tetap | Lulus |
| SC-GM-07 | AT-GM-060 | Member membuka 13 halaman staff | Login member | GET tiap halaman staff | /admin/..., /pos/... | 403 semua | 403 semua | Lulus |
| SC-GM-07 | AT-GM-061 | Member mengirim aksi staff | Login member | POST/PATCH dengan token CSRF | Ubah status, restock, staff, batal POS | 403 semua | 403 semua | Lulus |
| SC-AO-01 | AT-AO-001 | Login admin order valid | Akun admin order | Login di /admin/login | admin.order@floristsync.test, password: password | Masuk ke /admin, /admin/orders 200 | Masuk ke /admin, /admin/orders 200 | Lulus |
| SC-AO-01 | AT-AO-002 | Login admin order password salah ditolak | Akun admin order | Login di /admin/login | admin.order@floristsync.test | Tetap di halaman login dengan pesan gagal, /admin/orders tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /admin/orders tidak bisa dibuka | Lulus |
| SC-AO-01 | AT-AO-003 | Login admin order di pintu member ditolak | Akun admin order | Login di /login | admin.order@floristsync.test | Tetap di halaman login dengan pesan gagal, /admin/orders tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /admin/orders tidak bisa dibuka | Lulus |
| SC-AO-01 | AT-AO-004 | Login admin order di pintu POS ditolak | Akun admin order | Login di /pos/login | admin.order@floristsync.test | Tetap di halaman login dengan pesan gagal, /admin/orders tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /admin/orders tidak bisa dibuka | Lulus |
| SC-AO-02 | AT-AO-010 | Cari dan buka pesanan | Pesanan processing | Filter nomor, klik Open | Nomor FS-SEL-... | Baris pesanan tampil, halaman detail berjudul nomor itu | Baris pesanan tampil, halaman detail berjudul nomor itu | Lulus |
| SC-AO-02 | AT-AO-011 | Pickup: siap diambil lalu selesai | Pesanan pickup processing | Mark ready, lalu Mark picked up | - | "Order status updated.", status completed, tanpa tombol aksi | "Order status updated.", status completed, tanpa tombol aksi | Lulus |
| SC-AO-02 | AT-AO-012 | Delivery: isi resi lalu selesai | Pesanan delivery processing | Isi resi, lalu Mark delivered | JNE-SEL-0001 | "Tracking number saved. Order marked as shipped.", lalu completed | "Tracking number saved. Order marked as shipped.", lalu completed | Lulus |
| SC-AO-02 | AT-AO-013 | Resi dengan karakter tidak sah | Pesanan delivery processing | Isi resi | Resi dengan simbol | "The tracking number may only contain letters, numbers, and dashes." | "The tracking number may only contain letters, numbers, and dashes." | Lulus |
| SC-AO-02 | AT-AO-014 | Pesanan belum dibayar | Pesanan pending_payment | Buka detail | - | Tanpa tombol aksi, "Waiting for the customer to pay." | Tanpa tombol aksi, "Waiting for the customer to pay." | Lulus |
| SC-AO-03 | AT-AO-020 | Admin order membuka 21 halaman role lain | Login admin order | GET tiap halaman | Halaman inventory, owner, kasir, member | 403 semua | 403 semua | Lulus |
| SC-AO-03 | AT-AO-021 | Admin order mengirim aksi role lain | Login admin order | POST/PATCH dengan token CSRF | Produk, restock, staff, setting, batal POS, checkout | 403 semua | 403 semua | Lulus |
| SC-AI-01 | AT-AI-001 | Login admin inventory valid | Akun admin inventory | Login di /admin/login | admin.inventory@floristsync.test, password: password | Masuk ke /admin, /admin/products 200 | Masuk ke /admin, /admin/products 200 | Lulus |
| SC-AI-01 | AT-AI-002 | Login admin inventory password salah ditolak | Akun admin inventory | Login di /admin/login | admin.inventory@floristsync.test | Tetap di halaman login dengan pesan gagal, /admin/products tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /admin/products tidak bisa dibuka | Lulus |
| SC-AI-01 | AT-AI-003 | Login admin inventory di pintu POS ditolak | Akun admin inventory | Login di /pos/login | admin.inventory@floristsync.test | Tetap di halaman login dengan pesan gagal, /admin/products tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /admin/products tidak bisa dibuka | Lulus |
| SC-AI-02 | AT-AI-010 | Tambah produk dengan stok awal | Login admin inventory | Isi form produk, Save | Harga 210.000, stok 7, Flower Box | "Product created.", produk available, stok 7 | "Product created.", produk available, stok 7 | Lulus |
| SC-AI-02 | AT-AI-011 | Tambah produk tanpa nama | Login admin inventory | Kosongkan nama (validasi browser dimatikan), Save | Nama kosong | Error validasi nama, jumlah produk tidak bertambah | Error validasi nama, jumlah produk tidak bertambah | Lulus |
| SC-AI-02 | AT-AI-012 | Ubah harga dan status | Produk ada | Edit harga dan status, Save | 175.000, Unavailable | "Product updated.", data tersimpan | "Product updated.", data tersimpan | Lulus |
| SC-AI-02 | AT-AI-013 | Nonaktifkan produk | Produk aktif | Klik toggle, konfirmasi | - | "Product deactivated.", halaman produk di katalog 404 | "Product deactivated.", halaman produk di katalog 404 | Lulus |
| SC-AI-03 | AT-AI-020 | Restock | Produk stok 4 | Pilih produk, isi jumlah, Submit | 6, catatan | "Stock added to ...", stok 10 | "Stock added to ...", stok 10 | Lulus |
| SC-AI-03 | AT-AI-021 | Penyesuaian negatif dengan alasan | Produk stok 10 | Isi -3, alasan Wilted, catatan | -3 | "Stock adjusted for ...", stok 7, alasan dan catatan tersimpan | "Stock adjusted for ...", stok 7, alasan dan catatan tersimpan | Lulus |
| SC-AI-03 | AT-AI-022 | Penyesuaian nol ditolak | Produk stok 5 | Isi 0, Submit | 0 | Error pada kolom change, stok tetap 5 | Error pada kolom change, stok tetap 5 | Lulus |
| SC-AI-03 | AT-AI-023 | Penyesuaian di bawah nol ditolak | Produk stok 5 | Isi -50, Submit | -50 | "... cannot go below zero.", stok tetap 5 | "... cannot go below zero.", stok tetap 5 | Lulus |
| SC-AI-03 | AT-AI-024 | Penyesuaian negatif tanpa alasan | Produk stok 5 | Isi -1 tanpa alasan | -1 | Error alasan wajib, stok tetap 5 | Error alasan wajib, stok tetap 5 | Lulus |
| SC-AI-04 | AT-AI-030 | Import CSV satu baris baik satu buruk | Login admin inventory | Upload CSV | 1 baris valid, 1 baris kategori tidak ada | Rows read 2, Created 1, satu baris gagal dengan pesan kategori, produk valid stok 5 | Rows read 2, Created 1, satu baris gagal dengan pesan kategori, produk valid stok 5 | Lulus |
| SC-AI-04 | AT-AI-031 | Import file yang sama dua kali | Login admin inventory | Upload CSV dua kali | 1 baris | Impor kedua: Created 0, Unchanged 1, tidak ada duplikat, stok tetap 3 | Impor kedua: Created 0, Unchanged 1, tidak ada duplikat, stok tetap 3 | Lulus |
| SC-AI-04 | AT-AI-032 | Import tanpa kolom wajib | Login admin inventory | Upload CSV | Kolom name,price | "Missing required column(s)" | "Missing required column(s)" | Lulus |
| SC-AI-05 | AT-AI-040 | Admin inventory membuka halaman role lain | Login admin inventory | GET tiap halaman | 19 halaman | 403 semua | 403 semua | Lulus |
| SC-AI-05 | AT-AI-041 | Admin inventory mengirim aksi role lain | Login admin inventory | POST/PATCH dengan token CSRF | 7 aksi | 403 semua | 403 semua | Lulus |
| SC-OWN-01 | AT-OWN-001 | Login owner valid | Akun owner | Login di /admin/login | owner@floristsync.test, password: password | Masuk ke /admin, /admin/reports 200 | Masuk ke /admin, /admin/reports 200 | Lulus |
| SC-OWN-01 | AT-OWN-002 | Login owner password salah ditolak | Akun owner | Login di /admin/login | owner@floristsync.test | Tetap di halaman login dengan pesan gagal, /admin/reports tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /admin/reports tidak bisa dibuka | Lulus |
| SC-OWN-01 | AT-OWN-003 | Login owner di pintu POS ditolak | Akun owner | Login di /pos/login | owner@floristsync.test | Tetap di halaman login dengan pesan gagal, /admin/reports tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /admin/reports tidak bisa dibuka | Lulus |
| SC-OWN-01 | AT-OWN-004 | Login owner di pintu member ditolak | Akun owner | Login di /login | owner@floristsync.test | Tetap di halaman login dengan pesan gagal, /admin/reports tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /admin/reports tidak bisa dibuka | Lulus |
| SC-OWN-02 | AT-OWN-010 | Laporan penjualan | Data demo 30 hari | Buka /admin/reports | - | Tab Sales aktif, ada baris data | Tab Sales aktif, ada baris data | Lulus |
| SC-OWN-02 | AT-OWN-011 | Semua tab laporan | Login owner | Klik tiap tab | Sales, Products, Stock, Waste, Cancellations, Shifts | Tiap tab terbuka dan aktif | Tiap tab terbuka dan aktif | Lulus |
| SC-OWN-02 | AT-OWN-012 | Ekspor laporan PDF | Login owner | Unduh ekspor PDF (hanya header dicek) | - | 200, tipe application/pdf, attachment | 200, tipe application/pdf, attachment | Lulus |
| SC-OWN-02 | AT-OWN-013 | Ekspor laporan Excel | Login owner | Unduh ekspor Excel (hanya header dicek) | - | 200, tipe xlsx, attachment | 200, tipe xlsx, attachment | Lulus |
| SC-OWN-02 | AT-OWN-014 | Ekspor laporan CSV | Login owner | Unduh ekspor CSV (hanya header dicek) | - | 200, tipe text/csv, attachment | 200, tipe text/csv, attachment | Lulus |
| SC-OWN-02 | AT-OWN-015 | Rentang tanggal terbalik | Login owner | Isi from > to, Apply | 2026-12-01 s/d 2026-11-01 | Pesan "must be a date after or equal to" | Pesan "must be a date after or equal to" | Lulus |
| SC-OWN-02 | AT-OWN-016 | Filter laporan tanpa reload | Login owner | Isi from/to, Apply, lalu tombol Back | 2026-01-01 s/d 2026-01-02 | Isi dan URL berubah tanpa reload, Back mengembalikan filter awal | Isi dan URL berubah tanpa reload, Back mengembalikan filter awal | Lulus |
| SC-OWN-03 | AT-OWN-020 | Tambah kasir lalu login di POS | Login owner, konfirmasi password | Isi form staff role Cashier, Save, login di /pos/login | Email acak, password 19 karakter | "Staff account ... created.", role cashier, kasir masuk /pos | "Staff account ... created.", role cashier, kasir masuk /pos | Lulus |
| SC-OWN-03 | AT-OWN-021 | Ubah staff | Staff ada | Ganti nama dan role | Admin Inventory | "Staff account ... updated.", nama dan role tersimpan | "Staff account ... updated.", nama dan role tersimpan | Lulus |
| SC-OWN-03 | AT-OWN-022 | Staff dinonaktifkan tidak bisa login | Staff aktif | Deactivate, konfirmasi, login | - | "Staff account ... deactivated.", login ditolak | "Staff account ... deactivated.", login ditolak | Lulus |
| SC-OWN-03 | AT-OWN-023 | Password staff kurang dari 10 | Login owner | Isi password pendek | short1 | "at least 10 characters", akun tidak dibuat | "at least 10 characters", akun tidak dibuat | Lulus |
| SC-OWN-03 | AT-OWN-024 | Simpan staff meminta password owner | Belum konfirmasi password | Isi form staff, Save, isi password owner | - | Modal meminta password owner, lalu akun langsung dibuat tanpa mengisi ulang form | Modal meminta password owner, lalu akun langsung dibuat tanpa mengisi ulang form | Lulus |
| SC-OWN-03 | AT-OWN-025 | Ubah staff dengan password owner salah lalu benar | Belum konfirmasi password | Isi nama dan password baru, Save, isi password owner salah lalu benar | - | Password salah: error, isian tetap ada, data belum berubah. Password benar: tersimpan, staff bisa login | Password salah: error, isian tetap ada, data belum berubah. Password benar: tersimpan, staff bisa login | Lulus |
| SC-OWN-04 | AT-OWN-030 | Owner membuka halaman role lain | Login owner | GET tiap halaman | 20 halaman | 403 semua | 403 semua | Lulus |
| SC-OWN-04 | AT-OWN-031 | Owner mengirim aksi role lain | Login owner | POST/PATCH dengan token CSRF | 7 aksi | 403 semua | 403 semua | Lulus |
| SC-OWN-05 | AT-OWN-040 | Owner menyetujui permintaan | Permintaan Pending dari kasir | Cek badge, buka detail, Approve, konfirmasi | - | Transaksi cancelled, stok kembali sekali, audit mencatat owner | Transaksi cancelled, stok kembali sekali, audit mencatat owner | Lulus |
| SC-OWN-05 | AT-OWN-041 | Tolak tanpa catatan | Permintaan Pending | Reject tanpa catatan (validasi browser dimatikan) | - | "Write a note for the cashier when you reject a request.", tetap Pending | "Write a note for the cashier when you reject a request.", tetap Pending | Lulus |
| SC-OWN-05 | AT-OWN-042 | Tolak dengan catatan | Permintaan Pending | Isi catatan, Reject, login kasir | Catatan teks | Transaksi dan stok tetap, kasir melihat Rejected dan catatannya | Transaksi dan stok tetap, kasir melihat Rejected dan catatannya | Lulus |
| SC-OWN-05 | AT-OWN-043 | Role lain tidak bisa memutuskan | Login kasir, admin order, admin inventory | GET halaman, PATCH approve/reject | 3 role | 403 semua, tetap Pending | 403 semua, tetap Pending | Lulus |
| SC-CSH-01 | AT-CSH-001 | Login kasir valid | Akun kasir | Login di /pos/login | cashier@floristsync.test, password: password | Masuk ke /pos, /pos/history 200 | Masuk ke /pos, /pos/history 200 | Lulus |
| SC-CSH-01 | AT-CSH-002 | Login kasir password salah ditolak | Akun kasir | Login di /pos/login | cashier@floristsync.test | Tetap di halaman login dengan pesan gagal, /pos tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /pos tidak bisa dibuka | Lulus |
| SC-CSH-01 | AT-CSH-003 | Login kasir di pintu admin ditolak | Akun kasir | Login di /admin/login | cashier@floristsync.test | Tetap di halaman login dengan pesan gagal, /pos tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /pos tidak bisa dibuka | Lulus |
| SC-CSH-01 | AT-CSH-004 | Login kasir di pintu member ditolak | Akun kasir | Login di /login | cashier@floristsync.test | Tetap di halaman login dengan pesan gagal, /pos tidak bisa dibuka | Tetap di halaman login dengan pesan gagal, /pos tidak bisa dibuka | Lulus |
| SC-CSH-02 | AT-CSH-010 | Penjualan tunai | Produk harga 45.000 stok 10 | Cari produk, tambah, bayar tunai | Uang 50.000 | "Payment successful", transaksi completed/cash/settlement, stok 9 | "Payment successful", transaksi completed/cash/settlement, stok 9 | Lulus |
| SC-CSH-02 | AT-CSH-011 | Struk penjualan tunai | Penjualan selesai | Buka /pos/receipt/{id} | - | Nomor pesanan dan nama produk tampil | Nomor pesanan dan nama produk tampil | Lulus |
| SC-CSH-02 | AT-CSH-012 | Uang tunai kurang | Produk 45.000 di keranjang | Isi uang | 1.000 | "Cash is short by ...", tombol bayar nonaktif, tidak ada transaksi | "Cash is short by ...", tombol bayar nonaktif, tidak ada transaksi | Lulus |
| SC-CSH-03 | AT-CSH-020 | Batalkan penjualan | Penjualan tunai hari ini | Cancel, refund Cash, isi alasan | Alasan teks | Flash "Transaction ... has been cancelled and stock has been returned.", stok kembali, struk tidak tersedia | Flash "Transaction ... has been cancelled and stock has been returned.", stok kembali, struk tidak tersedia | Lulus |
| SC-CSH-03 | AT-CSH-021 | Batal tanpa alasan | Penjualan tunai hari ini | Kosongkan alasan (validasi browser dimatikan) | - | Error alasan, transaksi tetap completed | Error alasan, transaksi tetap completed | Lulus |
| SC-CSH-04 | AT-CSH-030 | Kasir membuka halaman role lain | Login kasir | GET tiap halaman | 17 halaman | 403 semua | 403 semua | Lulus |
| SC-CSH-04 | AT-CSH-031 | Kasir mengirim aksi role lain | Login kasir | POST/PATCH dengan token CSRF | 6 aksi | 403 semua | 403 semua | Lulus |
| SC-CSH-05 | AT-CSH-040 | Login tidak membuka shift | Kasir baru tanpa shift | Login, buka /pos, Open Shift | Uang awal 200.000 | Form Open Shift tampil, shift baru ada setelah dibuka manual | Form Open Shift tampil, shift baru ada setelah dibuka manual | Lulus |
| SC-CSH-05 | AT-CSH-041 | Shift berlanjut setelah logout | Shift terbuka | Logout, login lagi | - | Shift yang sama tetap terbuka | Shift yang sama tetap terbuka | Lulus |
| SC-CSH-05 | AT-CSH-042 | Tutup shift menghitung selisih | Uang awal 200.000, penjualan tunai 45.000 | Close Shift, isi uang hasil hitung | 240.000 | "Cash Shortage", selisih -5.000, shift tertutup | "Cash Shortage", selisih -5.000, shift tertutup | Lulus |
| SC-CSH-05 | AT-CSH-043 | Shift hari sebelumnya | Shift dua hari lalu masih terbuka | Buka /pos, tutup shift, buka baru | 100.000 | Tidak bisa jualan sebelum shift lama ditutup | Tidak bisa jualan sebelum shift lama ditutup | Lulus |
| SC-CSH-05 | AT-CSH-044 | Tutup shift tanpa menghitung uang | Shift terbuka | Kosongkan jumlah (validasi browser dimatikan) | - | Error, shift tetap terbuka | Error, shift tetap terbuka | Lulus |
| SC-CSH-06 | AT-CSH-050 | Kirim permintaan pembatalan | Penjualan di luar shift aktif | Request Cancellation, isi alasan, coba kirim lagi | Alasan teks | Status Pending, hanya satu permintaan, transaksi tetap completed | Status Pending, hanya satu permintaan, transaksi tetap completed | Lulus |
| SC-CSH-06 | AT-CSH-051 | Permintaan tanpa alasan | Penjualan di luar shift aktif | Kosongkan alasan (validasi browser dimatikan) | - | Error alasan, permintaan tidak dibuat | Error alasan, permintaan tidak dibuat | Lulus |
| SC-CSH-06 | AT-CSH-052 | Penjualan kasir lain | Penjualan dan permintaan milik kasir lain | Buka /pos/cancel, kirim permintaan untuk id itu | - | Tidak tampil, 403/404, permintaan tidak dibuat | Tidak tampil, 403/404, permintaan tidak dibuat | Lulus |
| SC-CSH-06 | AT-CSH-053 | Refund yang disetujui masuk shift aktif | Penjualan di shift lama, shift baru terbuka | Kasir meminta, owner Approve, kasir tutup shift | Uang awal 200.000, refund 45.000 | Stok kembali, kas shift baru berkurang sekali, selisih kedua shift 0 | Stok kembali, kas shift baru berkurang sekali, selisih kedua shift 0 | Lulus |
| SC-SEC-01 | AT-SEC-001 | Guest mengirim aksi staff | Belum login | POST/PATCH ke 4 aksi staff | - | Diarahkan ke halaman login, tidak ada perubahan | Diarahkan ke halaman login, tidak ada perubahan | Lulus |
| SC-SEC-01 | AT-SEC-002 | Guest memanggil API internal | Belum login | GET 5 endpoint /api | - | 401 | 401 | Lulus |
| SC-SEC-01 | AT-SEC-003 | CSRF dari origin lain | Login admin order, pesanan processing | Form dari 127.0.0.1:8002 mengirim PATCH status | Tanpa token | 419, status pesanan tetap | 419, status pesanan tetap | Lulus |
| SC-SEC-02 | AT-SEC-010 | Member membuka pesanan member lain (web) | Pesanan milik member lain | GET pay/invoice, POST cancel/received/resend | id pesanan orang lain | 404 semua, data tetap | 404 semua, data tetap | Lulus |
| SC-SEC-02 | AT-SEC-011 | API pembayaran pesanan member lain | Pesanan milik member lain | POST charge, payment-status, cancel-charge | id pesanan orang lain | 403/404 | 403/404 | Lulus |
| SC-SEC-02 | AT-SEC-012 | API lacak pesanan member lain | Pesanan milik member lain | GET /api/track/{nomor} | Nomor pesanan orang lain | 404 | 404 | Lulus |
| SC-SEC-02 | AT-SEC-013 | Struk kasir lain | Penjualan milik kasir lain | Kasir kedua membuka struk | /pos/receipt/{id} | 403/404 | 403/404 | Lulus |
| SC-SEC-02 | AT-SEC-014 | Batalkan penjualan kasir lain | Penjualan milik kasir lain | Kasir kedua POST /pos/cancel/{id} | - | Ditolak, transaksi tetap completed | Ditolak, transaksi tetap completed | Lulus |
| SC-SEC-03 | AT-SEC-020 | Kasir/admin ke fitur owner | Login kasir, admin order, admin inventory | GET ekspor laporan, staff, setting, API dashboard | 3 role | 403 semua | 403 semua | Lulus |
| SC-SEC-03 | AT-SEC-021 | Owner membuat owner baru | Login owner, konfirmasi password | Cek opsi role, kirim role_id owner | role_id owner | Opsi tidak ada, akun tidak dibuat | Opsi tidak ada, akun tidak dibuat | Lulus |
| SC-SEC-04 | AT-SEC-030 | CSV berisi formula | Login admin inventory | Import CSV | =HYPERLINK(...) | Nama disimpan apa adanya sebagai teks | Nama disimpan apa adanya sebagai teks | Lulus |
| SC-SEC-04 | AT-SEC-031 | File biner berekstensi .csv | Login admin inventory | Upload | PNG palsu | "The file must be a plain text CSV file." | "The file must be a plain text CSV file." | Lulus |
| SC-SEC-04 | AT-SEC-032 | CSV BOM + titik koma, dan Windows-1252 | Login admin inventory | Import dua file | Nama dengan é dan ï | Kedua produk dibuat dengan nama benar | Kedua produk dibuat dengan nama benar | Lulus |
| SC-SEC-04 | AT-SEC-033 | CSV berisi HTML/script | Login admin inventory | Import lalu buka daftar produk | <img onerror=...> | Script tidak jalan | Script tidak jalan | Lulus |
| SC-SEC-05 | AT-SEC-040 | Login dibatasi setelah 5 gagal | Akun admin order | 5 kali password salah, lalu password benar | - | "Too many login attempts" | "Too many login attempts" | Lulus |
| SC-SEC-05 | AT-SEC-041 | Batas login berlaku di semua pintu | 5 gagal di /admin/login | Coba lagi di /pos/login | - | "Too many login attempts" | "Too many login attempts" | Lulus |
| SC-SEC-05 | AT-SEC-042 | Batas login tidak bisa direset X-Forwarded-For | 5 gagal di /admin/login | Login benar dengan header X-Forwarded-For lain | 203.0.113.77 | Tetap dibatasi | Tetap dibatasi | Lulus |
