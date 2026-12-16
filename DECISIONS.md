# DECISIONS — Proyek Ganapatra

Catatan keputusan teknis yang diambil selama eksekusi. Brief tetap menjadi sumber kebenaran; dokumen ini mencatat penafsiran dan penyimpangan yang disetujui pemilik proyek.

## Fase 1

1. **Versi framework: Laravel 13.46, PHP 8.3.**
   Repo awal sudah berisi Laravel 13.46 dengan PHP 8.3.22. Brief semula menetapkan Laravel 11; disepakati tetap memakai Laravel 13 dan mengunci `config.platform.php` di `composer.json` ke `8.3.0`. Catatan versi di brief diperbarui. Target hosting wajib menyediakan PHP 8.3.

2. **Activity log memakai tabel sendiri (`activity_logs`), bukan `spatie/laravel-activitylog`.**
   Brief memperbolehkan tabel sendiri. Lebih sedikit dependensi dan struktur persis sesuai Bagian 4.6.

3. **`member.manage` hanya untuk owner.**
   `rental.status.update` diberikan ke `owner`, `admin_operasional`, dan `staf_gudang` (serah terima/pengembalian).

4. **`DemoSeeder` tidak dipanggil otomatis.**
   Harus dijalankan manual dan hanya berjalan jika `APP_ENV=local`:
   `php artisan db:seed --class=DemoSeeder`

5. **Kolom `transactions.transfer_account_id` ditambahkan sekarang.**
   Nullable FK ke `cash_accounts`. Representasi jurnal transfer antar akun (satu baris vs dua baris) diputuskan pada Fase 5.

6. **Tes memakai database terpisah `ganapatra_testing`.**
   Diatur di `phpunit.xml` dan `.env.testing`. Database dev `ganapatra-system` tidak dipakai oleh `RefreshDatabase`. `.env.testing` di-ignore dari git.

7. **Frontend tetap Tailwind CSS 4 + Vite.**
   Breeze sempat memasang Tailwind 3; dikembalikan ke Tailwind 4 (`@tailwindcss/vite`, `@import 'tailwindcss'`) agar sesuai brief.

8. **Registrasi publik dimatikan.**
   Route dan view registrasi/verifikasi email Breeze dihapus. Akun dibuat melalui owner/modul pengguna pada fase berikutnya.

9. **Key `settings` disimpan dengan cast JSON.**
   Nilai skalar (angka/string) tetap dapat dibaca sebagai tipe aslinya melalui `Setting::get()`.

10. **MariaDB belum diuji langsung.**
    Hanya MySQL 8.0.30 tersedia di mesin pengembangan. Migrasi menghindari fitur eksklusif MySQL 8. Uji MariaDB dilakukan saat deploy/tersedia server terpisah.

11. **Penghapusan akun mandiri dinonaktifkan.**
    Sesuai brief, akun dibuat dan dikelola oleh owner. Fitur hapus akun Breeze dihapus agar tidak bertabrakan dengan relasi `members`/data bisnis. Pengelolaan user akan ada di modul Pengguna pada fase berikutnya.

12. **Aturan password minimal 10 karakter.**
    Diterapkan global lewat `Password::defaults()` di `AppServiceProvider`.

## Fase 2

1. **Rumus ketersediaan memakai minimum per hari (koreksi Bagian 5.1 brief).**
   `sisa(varian, [start, end]) = min` untuk setiap hari `d` dalam rentang dari `stock_total - SUM(qty sewa booked/picked_up yang efektif mencakup d)`. Definisi status kalender: `available` = seluruh stok aktif bebas, `limited` = sebagian terpakai, `full` = sisa 0 atau stok aktif 0.
   **Direvisi pada Fase 3:** buffer kini hanya sesudah tanggal selesai dan ketersediaan publik berbasis tanggal acara; lihat Fase 3 nomor 1.

2. **`intervention/image` v3 dipakai untuk gambar katalog.**
   Batas dimensi 5000×5000 px dicek lewat `getimagesize()` (membaca header) sebelum dekode. Orientasi EXIF diperbaiki dengan `orient()`, metadata dihapus dengan re-encode (encoders JPEG/WebP memakai `strip: true`). Output WebP bila GD mendukung, jika tidak JPG/PNG sesuai MIME sumber. Ekstensi nama file akhir ditentukan dari MIME hasil `finfo`/header gambar, bukan nama file pengguna. Ukuran maksimum 2 MB per file, maksimal 8 file per unggahan. Medium 900px + thumb 400px disimpan di disk `public_uploads` (`public/uploads/products/{product_id}/`); path thumb diturunkan dengan akhiran `-thumb`.

3. **Keamanan direktori unggahan.**
   `public/uploads/.htaccess` menolak eksekusi PHP/PHTML/PHAR/CGI dan ekstensi skrip lain, mematikan `php_flag engine`, serta menonaktifkan `Indexes`/`ExecCGI`. File `.htaccess` dan `.gitignore` ikut di-commit.

4. **Permission baru `catalog.stock.manage`.**
   Diberikan ke `owner`, `admin_operasional`, dan `staf_gudang`. CRUD produk/kategori/gambar/varian tetap memakai `catalog.manage` (owner & admin_operasional). `staf_gudang` dapat melihat katalog (`catalog.view`) dan hanya mengubah stok varian lewat `PATCH /admin/catalog/variants/{variant}/stock`.

5. **Soft delete produk & aturan varian.**
   Hapus produk = soft delete + hapus permanen seluruh `product_images` dan berkasnya (medium + thumb), `thumbnail_path` dikosongkan. Validasi slug unik memakai `withTrashed()` (mencakup produk terhapus sementara). Varian yang sudah punya `rental_items` tidak dihapus permanen melainkan dinonaktifkan (`is_active=false`); varian tanpa pemakaian boleh dihapus. Gambar pertama (urutan terkecil) menjadi `thumbnail_path`, sinkron ulang saat urutan/hapus gambar.

6. **Penjagaan penurunan stok varian.**
   `VariantService` menolak `stock_total` baru bila lebih kecil dari `AvailabilityService::peakBookedFromToday()` (qty puncak sewa `booked`/`picked_up` pada hari mana pun mulai hari ini ke depan, termasuk buffer). Berlaku untuk update varian di halaman admin/gudang. Nilai sekarang 0 bila belum ada pesanan aktif.

7. **Cache ketersediaan memakai kunci versi.**
   Store cache `file` tidak mendukung tag. `AvailabilityService::forgetProduct()` menaikkan `availability:v:{product_id}`; kunci cache bulanan `availability:{product_id}:v{versi}:b{buffer}:{YYYY-MM}` (TTL 300 detik). **Fase 3 wajib memanggil `forgetProduct()` untuk setiap produk pada sewa yang dibuat/diubah/dibatalkan/dikembalikan.** Perubahan varian lewat admin sudah memanggilnya.
   Endpoint publik `GET /api/products/{slug}/availability?month=YYYY-MM` (kalender agregat) dan `?start=&end=` (sisa per varian aktif, maksimal 366 hari), keduanya `throttle:60,1`, hanya mengeluarkan data agregat stok.

8. **Konten landing memakai `config/landing.php` + override `settings`.**
   Key override yang didukung: `landing.hero_badge`, `landing.hero_title`, `landing.hero_subtitle`, `landing.about_title`, `landing.about_body`, `landing.testimonials`, `landing.faq`, `landing.gallery`, `landing.map_embed_url`. Galeri otomatis memakai gambar produk terbit bila `landing.gallery` kosong. **Editor konten landing dari panel admin baru tersedia setelah halaman Pengaturan (Fase 7)**, sesuai rencana yang disetujui.

9. **Form ajuan sewa landing.**
   Honeypot field `website` (`prohibited`), `throttle:5,1`, batas panjang: nama 100, telepon 20, email 100, qty_note 100, pesan 1000. Nomor telepon dibersihkan menjadi hanya angka, `+`, spasi, dan `-` sebelum validasi (regex 6–20 karakter). `ip` dipotong 45 karakter; `user_agent` dipotong 500 karakter. Notifikasi in-app diwujudkan sebagai kartu jumlah ajuan baru dan daftar 5 ajuan terbaru di dashboard untuk pemegang `booking_request.manage`. Daftar penuh/ubah status/konversi ajuan tetap di Fase 3.

10. **Ambang stok menipis konfigurabel.**
    `config/ganapatra.php` → `catalog.low_stock_threshold` (default 2, env `CATALOG_LOW_STOCK_THRESHOLD`). Dashboard menghitung varian aktif dengan `stock_total <= threshold`.

11. **SEO dan berkas statis.**
    `/sitemap.xml` dan `/robots.txt` dilayani route dinamis (`SitemapController`) agar domain mengikuti `APP_URL`; `public/robots.txt` statis dihapus. Halaman detail produk memakai canonical, meta per produk, Open Graph + `og:image`.

12. **Produk dibuat dulu, gambar & varian ditambahkan di halaman edit.**
    Form tambah produk hanya mengisi data utama; setelah tersimpan admin diarahkan ke halaman edit untuk mengunggah gambar dan menambah varian. Validasi dimensi/berkas tetap dijalankan server.

13. **Dependensi & autoload.**
    `intervention/image` v3 ditambahkan di `require`. `spatie/laravel-permission` dipindahkan dari `require-dev` ke `require` agar ikut terpasang saat `composer install --no-dev` di hosting. Helper `app/Helpers/rupiah.php` didaftarkan di autoload `files`.
    Bahasa validasi/auth Indonesia ditambahkan di `lang/id/`.

## Fase 3

1. **Revisi aturan ketersediaan & model tanggal acara (menggantikan Fase 2 nomor 1).**
   - Buffer hanya sesudah batas kembali: sewa menempati `[start_date, end_date + buffer]`. Tidak ada buffer sebelum `start_date`.
   - Sewa `picked_up` yang melewati `end_date` tetap menempati stok sampai `max(end_date, hari_ini) + buffer`.
   - `rentals.start_date` = tanggal kirim, `rentals.end_date` = batas kembali; kolom baru `event_start_date`/`event_end_date` = tanggal acara. Validasi: `start_date ≤ event_start_date ≤ event_end_date ≤ end_date` dan panjang masa sewa (`start..end` inklusif) ≤ `rental.max_days` (default 14).
   - Default tanggal kirim = `event_start_date − rental.default_lead_days` (4) dan batas kembali = `event_end_date + rental.default_return_days` (2), boleh diedit admin per sewa.
   - Ketersediaan publik/beranda katalog/detail produk memakai **tanggal acara**: acara `[E1,E2]` diperluas ke jendela `[E1 − lead, E2 + return + buffer]`; sisa = minimum per hari pada jendela tersebut. Kalender menandai tanggal `D` dengan jendela `[D − lead, D + return + buffer]`. Endpoint `?start=&end=` memakai tanggal acara. Form sewa admin memakai masa sewa aktual `[start_date, end_date + buffer]`.
   - `rental.buffer_days` diubah default-nya menjadi **0** (migrasi data + seeder) agar rotasi mingguan tidak terblokir. Tes wajib A(1–2)+B(4–5) stok 2 dengan buffer 1 dicek pada masa sewa 1–5 → qty 1 tersedia, qty 2 ditolak.

2. **Cancel hanya `rental.manage`.** `rental.status.update` (owner/admin/staf_gudang) untuk `booked → picked_up` dan `returned → completed`; pengembalian memakai `return.manage`. `staf_gudang` tidak dapat membuat/mengubah item sewa maupun membatalkan.

3. **Penghapusan.** Hapus sewa hanya untuk status `draft` dan bersifat hard delete (item ikut terhapus lewat cascade); status lain memakai cancel dengan alasan. Pelanggan memakai soft delete dan ditolak bila memiliki sewa (termasuk sewa terhapus sementara).

4. **Harga & `rental_items.days`.** `rental.pricing_mode = per_package` → `line_total = qty × price_per_day`, `days = 1`. Mode `per_day` → `line_total = qty × price_per_day × jumlah hari acara` (`event_end_date − event_start_date + 1`), `days = jumlah hari acara`. Kolom `price_per_day` dipertahankan sebagai snapshot harga yang boleh diubah admin per sewa; perubahan harga produk tidak memengaruhi sewa lama. `grand_total = subtotal − diskon + penalty_total`, deposit tidak masuk.

5. **Item/tanggal/diskon/deposit/catatan terkunci setelah `picked_up`.** Hanya dapat diubah saat `draft`/`booked` (dan re-validasi stok untuk edit `booked`, mengecualikan sewa sendiri). Referrer/penyiap disimpan di `rental_members` (satu referrer opsional, 0..n penyiap dengan weight ≥ 1; satu orang boleh merangkap) dan masih dapat diubah sampai status `returned` (sebelum `completed`), tercatat di activity log. Placeholder Invoice/Pembayaran (Fase 4) dan Bagi Hasil/V (Fase 6) hanya kosong, belum dibangun.

6. **Anti-oversell.** Transisi & perubahan sewa lewat `RentalService` dalam `DB::transaction`. Sebelum `assertAvailable`, baris `product_variants` yang terlibat (gabungan varian lama + baru saat edit) dikunci `lockForUpdate()` urut `id` naik. `assertAvailable` menghitung jendela `[start_date, end_date + buffer]` dengan `ignoreRentalId` saat edit. `AvailabilityService::forgetProduct()` dipanggil untuk gabungan produk lama+baru pada create/update/book/pick_up/cancel/return/complete/hapus draft. Pesan galat menyebut SKU varian dan sisa minimum.

7. **Pengembalian selalu penuh dan sekali per sewa.** Form hanya untuk status `picked_up`. `late_days = max(0, tanggal(returned_at) − end_date)`, denda otomatis = `Σ(late_days × products.late_fee_per_day × qty)`; nilai `penalty_amount` yang dikirim menggantikan denda otomatis (boleh untuk denda kerusakan). `returned_at` tidak boleh sebelum `start_date`; pengembalian lebih awal normal (telat 0) dan langsung membebaskan stok. Grand total sewa diperbarui = `subtotal − diskon + denda`. Transisi `picked_up → returned` tetap dijalankan oleh `RentalService::returnRental()`; `RentalReturnService` hanya delegasi tipis.

8. **Konversi ajuan.** `booking_requests.start_date/end_date` dimaknai sebagai tanggal acara. Konversi hanya dari status `new`/`contacted`; dilakukan dalam transaksi dengan `lockForUpdate` pada ajuan sehingga idempoten (percobaan kedua ditolak). Pelanggan dicocokkan dengan normalisasi nomor telepon (digit saja, awalan `62` → `0`, dibandingkan 8 digit terakhir) dan dipakai ulang bila ada; jika tidak ada dibuat baru dari data ajuan. Hasil: sewa draft `source=landing` + `booking_request_id`, ajuan `converted` + `converted_rental_id`. Ubah status manual hanya ke `new`/`contacted`/`rejected`; ajuan `converted` terkunci.

9. **Pelanggan.** Pencarian nama/institusi/telepon; `id_card_no` terenkripsi tidak dapat dicari. Duplikat nomor telepon hanya memberi peringatan (non-blokir). Masking KTP `**** **** **** 1234` hanya ditampilkan untuk pemegang `customer.manage`.

10. **Jadwal sewa & privasi.** `/admin/schedule` dan detail ringkasnya memakai query `ScheduleService` yang hanya memilih kolom aman (`id`, `code`, tanggal, status) dan eager-load item/produk serta nama pengurus; kolom pelanggan dan seluruh nominal tidak pernah di-select/dimuat. DTO berisi kode, produk+varian+qty, tanggal kirim/acara/batas kembali, status, nama referrer/penyiap. Kalender menandai Kirim, Acara (tebal), Batas kembali dan masa sewa pucat; tersedia "Tugas minggu ini" (kirim status `booked` dengan `start_date` ≤ 7 hari; kembali status `picked_up` dengan `end_date` ≤ 7 hari termasuk terlambat).

11. **Dashboard operasional.** Sewa aktif = `booked` + `picked_up`. "Kirim ≤ 7 hari" = `booked` dengan `start_date ≤ hari_ini + 7`. "Kembali ≤ 7 hari" = `booked` + `picked_up` dengan `end_date ≤ hari_ini + 7` (termasuk terlambat), sesuai definisi yang disetujui pemilik proyek. Ajuan baru dan stok menipis tetap seperti Fase 2.

12. **Nomor & log.** `NumberSequenceService::next(prefix, date)` memakai `insertOrIgnore` + `lockForUpdate` pada `number_sequences` dalam transaksi, format `PREFIX/YYYY/MM/0001`, reset per bulan; `nextRental()` menghasilkan kode `SWA/...`. `ActivityLogger` mencatat `rental.created`, `rental.updated`, `rental.status_changed`, `rental.members_updated`, `rental.cancelled`, `rental.returned`, `rental.deleted`, serta perubahan/konversi ajuan.

13. **Endpoint ketersediaan admin.** `GET /admin/rentals/availability` (`rental.manage`) menerima `start_date`, `end_date`, `variant_ids[]`, `ignore_rental_id` dan mengembalikan sisa minimum per varian berdasarkan `AvailabilityService` yang sama; mendukung varian produk belum terbit dan pengecualian sewa sendiri saat edit.

14. **Uji beban anti-oversell.** Command `php artisan ganapatra:stress-book-rentals {variant_id} {qty=1} {--iterations=10}` membuat draft lalu memesan berulang; jalankan di dua terminal dengan varian dan tanggal acara sama untuk memverifikasi stok tidak terlampaui. Draft yang gagal dipesan dibersihkan otomatis.

15. **Pengecualian kecil:** `rental.max_days` dihitung pada panjang masa sewa `start_date..end_date` inklusif (bukan durasi acara). `rental_returns.returned_at` tidak dibatasi tanggal masa depan di server (form memakai waktu saat ini); validasi hanya `>= start_date`.


## Fase 4

### Perbaikan review Fase 3 (Langkah 0)
1. **`rentals.pricing_mode` dikunci per sewa.** Kolom string default `per_package` ditambahkan lewat migrasi dan di-backfill dari setting `rental.pricing_mode` saat migrasi. Sewa baru mengisi nilai dari setting saat dibuat; `RentalService::update` tidak pernah mengubahnya dan perhitungan item edit memakai `rentals.pricing_mode`. Mengganti setting global hanya memengaruhi sewa baru.
2. **Validasi `returned_at`.** Tanggal kembali ditolak bila di masa depan (`> now()`) atau tanggalnya sebelum tanggal `picked_up_at` (dibandingkan per tanggal). Tes terkait diperbarui agar memakai tanggal relatif hari ini.
3. **Kartu dashboard "Kembali ≤ 7 hari"** hanya menghitung sewa `picked_up` dengan `end_date ≤ hari_ini + 7` (termasuk terlambat). Sewa `booked` tidak lagi masuk kartu ini dan tetap terhitung di "Kirim ≤ 7 hari". "Tugas minggu ini" di jadwal tidak berubah.
4. **`ganapatra:stress-book-rentals` menolak berjalan saat `APP_ENV=production`** (keluar dengan kode gagal sebelum menyentuh data).

### Invoice, pembayaran, kwitansi, transaksi otomatis
5. **Paket PDF:** `barryvdh/laravel-dompdf` ^3.1 ditambahkan ke `require`. `config/dompdf.php` di-commit: `default_font = DejaVu Sans`, `font_dir`/`font_cache = storage/fonts`, `temp_dir = storage/app/dompdf`, `chroot = [storage, resources]`, `enable_remote = false`, `enable_javascript = false`, `isRemoteEnabled = false` juga dipaksa di `PdfService`. Logo/tanda tangan dibaca sebagai data URI (base64) dari disk lokal sehingga tidak butuh akses file/remote di DomPDF. Tanpa binary eksternal. Direktori `storage/fonts` dan `storage/app/dompdf` disiapkan (gitignore isinya, dibuat ulang otomatis oleh service bila belum ada).
6. **Satu invoice per sewa.** Unique index `invoices.rental_id` ditambahkan. `InvoiceService::issueFor` mengunci baris `rentals` dengan `lockForUpdate()` di dalam transaksi, idempoten bila invoice sudah ada, nomor `INV/{YYYY}/{MM}/{0001}`, `issue_date = tanggal terbit`, `due_date = issue_date + invoice.due_days`. Dipanggil otomatis saat `RentalService::book()`.
7. **Backfill invoice.** Command `invoices:backfill {--dry-run}` membuatkan invoice untuk sewa berstatus `booked`/`picked_up`/`returned`/`completed` yang belum punya invoice. `issue_date` = tanggal `created_at` sewa, `due_date = issue_date + invoice.due_days`. Dijalankan ulang tidak membuat duplikat.
8. **Sinkronisasi invoice.** `InvoiceService::sync(Rental)` dipanggil saat edit sewa `booked`, saat `book()`, dan saat denda pengembalian tersimpan (`picked_up → returned`). `invoices.total = rentals.grand_total`, `paid` = Σ pembayaran non-void, `rentals.paid_total` disinkronkan. Status: `paid` bila `paid >= total`, `unpaid` bila `paid <= 0`, selain itu `partial` (total 0 dengan paid 0 dianggap `paid`). Edit sewa dengan total baru < pembayaran aktif ditolak (`ValidationException`).
9. **Pembatalan sewa.** Ditolak bila ada pembayaran aktif ("void pembayaran terlebih dahulu") atau saldo deposit ditahan > 0 ("kembalikan deposit terlebih dahulu"). Bila lolos, invoice di-void (`InvoiceService::voidFor`) lalu sewa dibatalkan. Pengembalian dana/DP hangus penuh belum dibuat di Fase 4 — menjadi batasan yang ditangani di Fase 5 (keuangan); untuk sekarang admin harus melakukan void pembayaran dan mengembalikan deposit terlebih dahulu sebelum membatalkan sewa.
10. **Peringatan DP non-blokir.** Bila `paid < ceil(total × rental.dp_min_percent / 100)`, detail sewa menampilkan banner peringatan, konfirmasi tombol serah terima menyebut peringatan, dan setelah `booked → picked_up` flash `warning` ditampilkan. Transisi tetap diizinkan.
11. **Metode pembayaran `deposit`.** `PaymentMethod` mendapat case `Deposit` (`deposit`). Form pembayaran biasa hanya menawarkan `cash|transfer|qris|other` dan `StorePaymentRequest` menolak `deposit`; nilai `deposit` hanya dibuat oleh `DepositService::apply`. Brief Bagian 4.3 diperbarui.
12. **Pencatatan pembayaran.** `PaymentService::record` menjalankan seluruh proses dalam satu `DB::transaction` dengan `lockForUpdate()` pada baris invoice dan memeriksa ulang `payments.client_token` (unique, nullable) untuk mencegah klik ganda. Validasi nominal 1..sisa tagihan, `paid_at` tidak di masa depan, akun kas aktif. Satu pembayaran → satu `receipts` (`KWT/...`) → satu transaksi income `TRX/...` (`is_system=true`, kategori `Pendapatan Sewa`, referensi `Payment`, `date = paid_at`, deskripsi memuat kode sewa & nama pelanggan) → sync invoice/rental → `activity_logs` (`payment.created`). Bukti (opsional, ≤ 2 MB, JPG/PNG/PDF, nama acak, disk `private`, ekstensi dari deteksi MIME `finfo` via `PrivateFileService`) di-link ke `transaction_attachments` dengan path yang sama tanpa menggandakan berkas.
13. **Void pembayaran.** Kolom `voided_at`, `voided_by`, `void_reason` ditambahkan ke `payments`, `receipts`, dan `transactions`. Tidak ada hapus fisik. `PaymentService::void` mengunci payment & invoice, mewajibkan alasan, menandai void payment, receipt, dan transaksi income terkait, lalu `InvoiceService::sync`. Semua agregat memakai scope `notVoided()` (`whereNull('voided_at')`). Untuk pembayaran bermetode `deposit`, void wajib menemukan `deposit_movements` bertipe `applied` yang belum void dan ikut men-void movement tersebut beserta transaksi expense non-laba terkait; bila movement tidak ada, void ditolak ("tidak dapat di-void sendirian"). Semuanya satu transaksi DB.
14. **Bukti pembayaran/deposit privat.** Diakses lewat `GET /admin/payments/{payment}/proof` dan `GET /admin/deposits/{deposit}/proof` yang dijaga policy `viewProof` (`payment.manage` atau `transaction.view`); tanpa permission → 403.
15. **Terbilang.** Helper `terbilang()` di `app/Helpers/terbilang.php` (autoload `files`), selalu mengakhiri "Rupiah" dengan Title Case per kata (mis. `1.250.000` → "Satu Juta Dua Ratus Lima Puluh Ribu Rupiah", `1.000` → "Seribu Rupiah", `0` → "Nol Rupiah"), mendukung sampai triliun dan nominal negatif.
16. **PDF.** `PdfService` merender `resources/views/pdf/invoice.blade.php` dan `kwitansi.blade.php` (A4, DejaVu Sans, tanpa aset remote). Invoice memuat kop, tanggal, data pelanggan, item sesuai `pricing_mode`, diskon, denda bila ada, total/dibayar/sisa, info DP minimum, rekening, tanda tangan, stempel LUNAS/BELUM LUNAS/BATAL, dan informasi deposit terpisah "dikembalikan setelah barang kembali". Kwitansi memuat nomor, diterima dari, jumlah + terbilang, untuk pembayaran (kode sewa/invoice), metode, tanggal, sisa tagihan setelah pembayaran tersebut, tanda tangan, dan watermark/stempel BATAL bila void. Parameter `?download=1` mengubah disposisi menjadi attachment; default inline. Respons PDF diuji tetap valid saat logo/rekening/telepon kosong, teks panjang, invoice void, dan kwitansi void.
17. **Halaman & hak akses.** `/admin/invoices` (filter status/periode/pelanggan/cari nomor, penanda jatuh tempo dari `due_date`, total piutang di header) untuk `invoice.view`. PDF invoice & kwitansi untuk `invoice.view`/`payment.manage` sesuai policy. Form/aksi pembayaran, void, dan aksi deposit untuk `payment.manage`. `InvoicePolicy`, `PaymentPolicy`, `DepositMovementPolicy` ditambahkan. Matrix default: `invoice.view` (owner, admin_operasional, keuangan); `invoice.manage` & `payment.manage` (owner, keuangan); staf_gudang & pengurus tidak punya akses. Aksi sensitif tercatat di `activity_logs`: `invoice.issued`, `invoice.voided`, `payment.created`, `payment.voided`, `transaction.voided`, `deposit.received`, `deposit.refunded`, `deposit.applied`. Sidebar "Invoice & Pembayaran" diaktifkan.

### Keuangan minimal & deposit
18. **`FinanceService` minimal.** `recordPaymentIncome()`, `createSystemTransaction()`, `voidTransaction()`, `accountBalance()` (opening + income − expense ± transfer, tanpa void), `totalBalance()`, `newMoneyIn()` (income `affects_profit=true`, mengecualikan pembayaran bermetode `deposit`), serta guard `assertManualEditable()`/`updateManualTransaction()`/`deleteManualTransaction()` yang menolak transaksi `is_system`. UI keuangan penuh tetap Fase 5.
19. **Deposit uang jaminan (Bagian D) dikerjakan penuh** karena deposit sudah menjadi bagian data sewa/brief. `finance_categories.affects_profit` (default true) ditambahkan; seeder sistem kini 11 kategori dengan dua kategori baru `affects_profit=false`: "Deposit Diterima (Titipan)" (income) dan "Deposit Dikembalikan/Dipakai" (expense). Kategori sistem di-seed dengan `updateOrCreate` agar flag tersinkron.
20. **Tabel `deposit_movements`.** Sesuai brief, ditambah kolom `payment_id` (nullable, FK `payments`) untuk mengaitkan pemakaian deposit dengan pembayaran bermetode `deposit`, sehingga void pembayaran dapat menemukan movement & transaksi expense terkait secara deterministik.
21. **Aturan deposit.** `DepositService::heldBalance` = received − refunded − applied (non-void). `receive`: hanya untuk sewa tidak `cancelled` dengan `rentals.deposit > 0`, total deposit diterima (non-void) ≤ `rentals.deposit`; membuat income kategori titipan. `refund`: hanya saat sewa `returned`/`completed`, nominal ≤ saldo ditahan; membuat expense kategori titipan. `apply`: sewa tidak `cancelled`, invoice ada & tidak void, nominal ≤ saldo ditahan dan ≤ sisa tagihan; membuat payment method `deposit` (kwitansi normal, income `Pendapatan Sewa`) + transaksi expense titipan senilai sama di akun kas yang sama sehingga saldo kas tidak berubah tetapi pendapatan tercatat dan kewajiban deposit turun; semuanya satu `DB::transaction`. Saldo deposit ditahan dan riwayat mutasi tampil di detail sewa, dengan form terima/kembalikan/pakai untuk `payment.manage`.
22. **Peringatan `returned → completed`.** Bila saldo deposit ditahan > 0 setelah `complete`, controller memberi flash `warning` "Deposit belum dikembalikan..." (non-blokir) dan detail sewa menampilkan banner selama status `completed` dan deposit masih ditahan. Diuji.
23. **Uji.** Ditambahkan `tests/Unit/TerbilangTest.php`, `tests/Feature/Phase3ReviewFixTest.php`, `tests/Feature/InvoiceTest.php`, `tests/Feature/PaymentTest.php`, `tests/Feature/DepositTest.php` serta penyesuaian `DashboardTest`, `RentalReturnTest`, `RentalServiceTest`, `SeederTest`. Cakupan mencakup seluruh 12 butir tes wajib Fase 4 beserta tambahan a–e dari pemilik proyek.

## Fase 5

### Perbaikan review Fase 4 (Langkah 0)
1. **Nomor kwitansi memakai tanggal terbit.** `PaymentService::record` menerbitkan nomor `KWT/{YYYY}/{MM}/{0001}` dari tanggal saat pencatatan (hari input) dan `receipts.issued_at = waktu terbit`. `paid_at` (tanggal pembayaran) tetap tersimpan dan tampil di kwitansi; transaksi income tetap bertanggal `paid_at`. Kwitansi lama tidak diubah.
2. **DepositService dibatasi per status sewa.** `received`: `booked|picked_up|returned`; `applied`: `returned|completed`; `refunded`: `booked|returned|completed`. Selain itu ditolak dengan pesan Bahasa Indonesia (termasuk draft, cancelled, apply saat booked, dan refund saat picked_up).
3. **Invoice total Rp 0 = Lunas.** `InvoiceService::issueFor`/`sync` memberi status `paid` bila total 0 (`statusFor` sudah mengembalikan Paid untuk `paid >= total`), dan `PaymentService::record` menolak pembayaran dengan pesan "Invoice sudah lunas dan tidak dapat menerima pembayaran.".

### Skema & master data
4. **Migrasi baru (migrasi lama tidak diedit):** `finance_categories.allow_manual` (default true) dan `finance_categories.is_active` (default true); `rentals.refunded_amount` dan `rentals.forfeited_amount` (BIGINT unsigned default 0, ditambah pada migrasi terpisah agar mudah dibaca); tabel `rental_refunds`; index `transactions(date)`, `(cash_account_id, date)`, `(finance_category_id)`, `(voided_at)`, `payments(invoice_id, voided_at)`; data seed kategori + settings.
5. **Kategori sistem otomatis** (`allow_manual=false`): `Pendapatan Sewa`, `Pembayaran V Pengurus`, `Deposit Diterima (Titipan)`, `Deposit Dikembalikan/Dipakai`, dan kategori baru `Pengembalian Pembayaran Sewa` (expense, `affects_profit=true`). Kategori sistem tetap terkunci; kategori non-sistem dapat dinonaktifkan (`is_active=false`) sehingga tidak muncul di form transaksi manual, dan tidak dapat dihapus bila sudah dipakai transaksi. Form transaksi manual hanya menampilkan kategori `allow_manual=true` dan `is_active=true`.
6. **Settings baru:** `finance.allow_negative_balance=0`, `finance.require_proof_expense=0`, `finance.locked_until` (nullable, tanggal), dan `share.forfeit_policy='kas_umum'`. `SettingSeeder`, `FinanceCategorySeeder`, dan migrasi data Phase 5 di-update agar aman dijalankan ulang.
7. **Akun kas:** saldo selalu dihitung (`FinanceService::accountBalance` / agregat SQL), tidak disimpan. Ubah `opening_balance` hanya owner (policy `updateOpeningBalance`), dengan konfirmasi di form dan activity log `cash_account.opening_balance_updated` (nilai lama/baru). Akun yang sudah dipakai transaksi/dokumen tidak dapat dihapus fisik; akun hanya boleh dinonaktifkan bila saldonya 0 (pesan "saldonya tidak nol"), dan akun nonaktif tetap muncul di halaman akun, filter transaksi, serta riwayat. Nomor rekening disamarkan (`******7890`) bagi yang tidak memegang `cashaccount.manage` (policy `viewAccountNumber`).

### Transaksi manual, transfer, lampiran, penguncian periode, saldo negatif
8. **Transaksi manual:** kode `TRX/...` via `NumberSequenceService`, `is_system=false`, edit boleh (activity log nilai lama/baru), tanpa hapus fisik — pembatalan hanya lewat void beralasan (wajib alasan, tercatat). Transaksi `is_system` hanya bisa dilihat lewat modul manual; service menolak edit/void/hapus dan policy mengembalikan 403. Deskripsi wajib minimal 10 karakter untuk semua transaksi manual; sesuai keputusan pemilik, tidak ada kategori koreksi baru untuk refund, sehingga transaksi koreksi refund oleh owner memakai kategori manual yang relevan dan wajib menyebut kode sewa terkait di deskripsi (minimal 10 karakter).
9. **Transfer antar akun:** satu baris `transactions` `type=transfer` dengan `cash_account_id` (asal) dan `transfer_account_id` (tujuan); akun wajib berbeda, nominal > 0, `finance_category_id` nullable (tanpa kategori). Transfer mengurangi saldo asal dan menambah saldo tujuan, tetapi tidak dihitung sebagai pemasukan/pengeluaran/laba di kartu, grafik, maupun laporan. Void transfer berlasan; void memeriksa saldo akun tujuan (karena menghapus dana di tujuan).
10. **Lampiran bukti transaksi:** multi-file JPG/PNG/PDF ≤ 2 MB per file, maksimal 5 file per transaksi (dihitung total), nama acak, ekstensi dari deteksi MIME `finfo` (`PrivateFileService`), disk `private`. Hanya transaksi manual non-void non-sistem yang boleh menambah/menghapus lampiran; hapus lampiran dicatat `transaction.attachment_deleted` (path/old values). Akses berkas lewat `GET /admin/finance/attachments/{attachment}` dijaga policy `TransactionPolicy::viewProof` (`transaction.view` atau `payment.manage`), inline untuk pratinjau/gambar dan `?download=1` untuk unduh; pengurus/admin/gudang → 403. Transaksi otomatis hasil pembayaran/deposit/refund memakai path bukti yang sama di `transaction_attachments` tanpa menggandakan berkas. Bila `finance.require_proof_expense=1`, pengeluaran manual wajib punya minimal satu lampiran saat buat/ubah dan tidak boleh menghapus lampiran terakhir; default 0, dan daftar transaksi menampilkan badge "Tanpa bukti" untuk pengeluaran manual non-void yang belum berlampiran.
11. **Daftar transaksi:** filter periode, akun (sebagai akun asal maupun tujuan), kategori, tipe, sumber (manual/sistem), cari kode/deskripsi, paginasi 20/halaman dengan query string, eager loading relasi, tanpa N+1. Total footer (pemasukan, pengeluaran, selisih) dihitung di SQL untuk hasil filter, mengecualikan transaksi void dan transfer.
12. **Penguncian periode (`finance.locked_until`):** semua aksi finansial bertanggal pada atau sebelum tanggal kunci ditolak dengan pesan Indonesia. Tanggal yang dicek selalu tanggal aksi, bukan hari ini: tambah transaksi manual (tanggal transaksi), edit transaksi manual (tanggal LAMA dan tanggal BARU keduanya harus > kunci), void transaksi (tanggal asli transaksi), pembayaran baru dan void pembayaran (tanggal `paid_at` asli), refund pembatalan (`refunded_at`), serta deposit (`moved_at` untuk receive/refund/apply). Halaman Pengaturan Keuangan (`finance.locked_until`, `finance.allow_negative_balance`, `finance.require_proof_expense`) hanya dapat diakses/diubah owner dengan `settings.manage` (403 bagi lainnya).
13. **Saldo negatif & penguncian akun kas:** kecuali `finance.allow_negative_balance=1`, pengecekan saldo negatif dilakukan di dalam `DB::transaction` setelah `lockForUpdate()` pada baris `cash_accounts` yang terlibat, diurutkan `id` naik untuk menghindari deadlock, sebelum saldo dihitung. Berlaku untuk pengeluaran manual, transfer (akun asal), refund pembatalan sewa, deposit `refunded`, void transaksi/pembayaran bertipe income (menghapus pemasukan mengurangi saldo), dan void transfer (akun tujuan). `FinanceService::lockAccountsAndAssertBalances()` dipakai bersama oleh `TransactionService`, `DepositService`, `RentalCancellationService`, dan `FinanceService::voidTransaction`; void transaksi mengunci semua akun yang terlibat. Pemasukan baru, deposit `received`, dan deposit `applied` (income + expense titipan pada akun yang sama, net 0) tidak memerlukan pengecekan negatif.

### Pembatalan sewa berpembayaran
14. **Aturan refund/DP hangus:** form pembatalan menampilkan total pembayaran aktif dan input `refund_amount` (0..total dibayar aktif), akun kas, metode (cash/transfer/qris/other; `deposit` ditolak), tanggal, bukti opsional, catatan, dan alasan wajib. `forfeited_amount = total dibayar aktif − refund_amount`; DP hangus tetap tercatat sebagai pendapatan (pembayaran lama tidak di-void). Bila `refund_amount > 0`, dalam satu `DB::transaction` (setelah lock baris rental dan invoice) dibuat `rental_refunds` + transaksi expense sistem kategori `Pengembalian Pembayaran Sewa` (`affects_profit=true`, referensi `RentalRefund`, bukti di-link tanpa duplikasi) dan saldo akun dicek/dikunci; `rentals.refunded_amount`/`forfeited_amount` diisi; status `cancelled`; invoice di-void dengan `InvoiceService::voidFor(..., allowActivePayments: true)`; pembayaran, receipt, dan transaksi income lama tetap aktif; stok dibebaskan (`AvailabilityService::forgetProducts`); activity log `rental.refund_created` dan `rental.cancelled`.
15. **Otorisasi pembatalan berpembayaran:** pembatalan sewa yang memiliki pembayaran aktif (termasuk refund 0/hangus penuh) membutuhkan `rental.manage` DAN `payment.manage`; `admin_operasional` saja atau `keuangan` saja ditolak (AuthorizationException/403). Deposit yang masih ditahan tetap memblokir pembatalan ("Kembalikan deposit terlebih dahulu"). Pembatalan tetap hanya untuk status `draft|booked`; pembatalan setelah `picked_up` tidak didukung dan ditangani lewat pengembalian + diskon/denda (batasan yang diketahui, disetujui pemilik).
16. **Void refund:** `rental_refunds` memiliki kolom void sesuai skema, tetapi refund tidak dapat di-void setelah sewa dibatalkan (tidak ada endpoint void refund). Koreksi dilakukan owner lewat transaksi manual dengan kategori manual yang relevan dan deskripsi minimal 10 karakter yang menyebut kode sewa terkait (disetujui pemilik).
17. **Kebijakan DP hangus untuk V:** sesuai keputusan pemilik, untuk sewa `cancelled` nilai `forfeited_amount` masuk 100% ke Kas Umum tanpa bagi hasil pengurus, dikonfigurasi lewat setting `share.forfeit_policy = kas_umum`; perhitungan V diimplementasikan pada Fase 6.

### Dashboard keuangan
18. **Definisi angka (basis kas, pendapatan diakui saat uang diterima):**
    - Pemasukan (laba) = `income` dengan `finance_categories.affects_profit=true`, non-void, bukan transfer, pada periode terpilih.
    - Pengeluaran (laba) = `expense` dengan `affects_profit=true`, non-void, bukan transfer, pada periode terpilih. Kategori `affects_profit=false` (dua kategori deposit) dan transfer tidak ikut laba.
    - Laba bersih = Pemasukan − Pengeluaran periode terpilih.
    - Saldo Kas = Σ saldo akun aktif (`opening_balance + Σ income − Σ expense ± transfer`, non-void, semua kategori) — posisi saat ini; rincian per akun aktif disertakan nama + saldo.
    - Piutang = Σ(`invoices.total − invoices.paid`) untuk invoice berstatus `unpaid`/`partial` pada sewa non-cancelled dan tidak terhapus — posisi saat ini; ditampilkan juga jumlah dan total invoice jatuh tempo (`due_date < hari ini`).
    - Deposit ditahan = Σ(`received − refunded − applied`) `deposit_movements` non-void semua sewa.
    - Kewajiban V belum dibayar = `ShareLiabilityProvider::unpaidLiability()` yang saat Fase 5 mengembalikan 0 (kartu diberi keterangan "aktif di Fase 6"); siap diganti implementasi V Fase 6.
    - Saldo Bersih Kas Umum = Saldo Kas − Kewajiban V − Deposit ditahan.
    - Pembayaran deposit `applied` menambah pendapatan (income `Pendapatan Sewa`) tanpa mengubah saldo kas karena berpasangan dengan expense titipan `affects_profit=false` pada akun yang sama.
19. **Periode & tampilan:** filter `bulan ini` (default), `bulan lalu`, `tahun ini`, `rentang kustom` (validasi FormRequest `FinanceDashboardRequest`). Kartu Pemasukan/Pengeluaran/Laba/Donut mengikuti periode; Saldo Kas dan Piutang adalah posisi saat ini. Grafik garis pemasukan vs pengeluaran 12 bulan terakhir; grafik donat pengeluaran per kategori periode terpilih; keduanya disertai tabel ringkas sebagai fallback aksesibilitas/JS gagal. Tabel transaksi terbaru (10, hanya bila `transaction.view`), invoice jatuh tempo (hanya bila `invoice.view`), dan sewa harus kembali (`picked_up`, `end_date <= hari ini + 7`, hanya bila `rental.view`).
20. **Privasi pengurus:** dashboard memakai query/DTO agregat; untuk pengurus (`finance.dashboard.view` tanpa izin transaksi/invoice/rental) tidak dijalankan query tabel transaksi/invoice/sewa dan HTML maupun JSON data grafik hanya memuat angka agregat tanpa nama pelanggan, nomor rekening, kode sewa, nomor invoice, deskripsi transaksi, kode TRX, atau lampiran. Diuji dengan assertion HTML dan JSON.
21. **Query agregat & performa:** seluruh agregat dashboard memakai SQL `SUM`/`GROUP BY`/`DATE_FORMAT` yang kompatibel MySQL 5.7 dan MariaDB 10.4, saldo per akun dihitung massal dengan grouped query (tanpa N+1), dan tes memastikan jumlah query tetap konstan saat dataset transaksi/invoice ditambah.
22. **Chart.js:** `chart.js` versi `4.6.3` dipasang lewat npm (`npm install chart.js@^4 --save`), terkunci pada `package-lock.json`, `npm audit` 0 vulnerabilities. Entry Vite terpisah `resources/js/finance-dashboard.js` hanya dimuat di halaman dashboard keuangan (`@push('scripts') @vite(...)`), dan di dalamnya `import('chart.js/auto')` bersifat dinamis sehingga chunk Chart.js (`auto-*.js`) menjadi chunk terpisah yang tidak diunduh di halaman lain. Tanpa CDN.
23. **Hak akses & policy:** `TransactionPolicy`, `CashAccountPolicy` ditambahkan; route finance memakai permission (`finance.dashboard.view`, `transaction.view/manage`, `cashaccount.manage`, `settings.manage`) sesuai matriks Bagian 3.3. `admin_operasional` dan `staf_gudang` ditolak 403 di seluruh rute keuangan baru; `pengurus` hanya dashboard. Sidebar Keuangan mengaktifkan tautan Dashboard Keuangan, Invoice & Pembayaran, Transaksi, Kategori Keuangan, Akun Kas, dan Pengaturan Keuangan sesuai izin (badge "Fase 5" dihapus).
24. **Uji:** ditambahkan `FinanceCashAccountTest`, `FinanceTransactionTest`, `FinanceAttachmentTest`, `FinancePeriodLockTest`, `FinanceDashboardTest`, `RentalCancellationRefundTest`, serta tambahan tes di `PaymentTest` (nomor kwitansi memakai tanggal terbit; invoice Rp 0 ditolak pembayaran), `DepositTest` (pembatasan status deposit), dan penyesuaian `InvoiceTest`/`SeederTest`. Mencakup 10 kelompok tes wajib Fase 5 beserta tambahan a–d (edit memindahkan tanggal keluar periode kunci, dua operasi berurutan + verifikasi lock query, penonaktifan akun bersaldo, dan tes HTTP alur CRUD/transaksi/lampiran).
