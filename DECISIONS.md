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
