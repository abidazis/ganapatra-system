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
   `sisa(varian, [start, end]) = min` untuk setiap hari `d` dalam rentang dari `stock_total - SUM(qty sewa booked/picked_up yang efektif mencakup d)`. Sewa efektif memblokir `[start_date - buffer, end_date + buffer]`; dengan buffer 1 dua sewa berdekatan saling mengunci. Brief Bagian 5.1 sudah diperbarui beserta contoh.
   Tes wajib pengguna (stok 2; sewa A 1–2; sewa B 4–5; rentang 1–5) dijalankan dengan `rental.buffer_days = 0` agar menguji rumus minimum per hari secara terpisah; skenario buffer 1 diuji pada tes tersendiri.
   Definisi status kalender: `available` = seluruh stok aktif bebas, `limited` = sebagian terpakai, `full` = sisa 0 atau stok aktif 0.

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

