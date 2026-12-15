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

