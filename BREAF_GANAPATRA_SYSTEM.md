# AGENT BRIEF — Sistem Landing Page & Manajemen Internal Ganapatra

> Dokumen ini adalah **sumber kebenaran tunggal (single source of truth)** untuk AI agent yang mengeksekusi proyek.
> Baca seluruhnya sebelum menulis kode. Jika ada konflik antara asumsi pribadi agent dan dokumen ini, **dokumen ini menang**.
> Bagian bertanda **[ASUMSI]** boleh dikonfirmasi ulang ke pemilik proyek; jadikan nilainya konfigurabel, jangan di-hardcode.

---

## 0. Ringkasan Proyek

**Ganapatra** adalah organisasi manajemen yang menyewakan **kostum, seragam, dan atribut paskibra**. Sistem terdiri dari:

1. **Landing page publik**: profil Ganapatra + katalog penyewaan dengan kalender ketersediaan.
2. **Sistem manajemen internal** (login): penyewaan, invoice, kwitansi, keuangan, dashboard, dan **perhitungan V (bagi hasil pengurus)**.

**Stack wajib:** Laravel + MySQL/MariaDB. **Wajib bisa di-deploy di shared hosting Rumahweb (cPanel)**. Lihat Bagian 2 sebagai batasan keras.

**Bahasa antarmuka:** Bahasa Indonesia. **Zona waktu:** `Asia/Jakarta`. **Mata uang:** Rupiah, disimpan sebagai **integer (BIGINT)**, tanpa desimal.

---

## 1. Istilah

| Istilah | Arti |
|---|---|
| Pengurus | Anggota manajemen Ganapatra; punya akun login, hak akses terbatas |
| Referrer | Pengurus yang mereferensikan/mendapatkan proyek sewa |
| Preparer (Penyiap) | Pengurus yang menyiapkan atribut: persiapan, maintenance, hingga pengembalian |
| **V** | **[ASUMSI]** Nilai bagi hasil (Rp) yang diterima tiap pengurus dari penyewaan. Di UI tulis label **"Perhitungan V (Bagi Hasil)"** supaya jelas |
| Kas Umum | Pemasukan bersih organisasi (porsi 50%) |
| Dasar Bagi Hasil | Nilai pesanan yang dijadikan basis pembagian (lihat 5.2) |

---

## 2. Batasan Hosting (Rumahweb Shared Hosting) — WAJIB DIPATUHI

Agent **dilarang** memakai fitur yang tidak tersedia di shared hosting.

| Batasan | Konsekuensi untuk implementasi |
|---|---|
| PHP via cPanel (pilih 8.2/8.3 di "Select PHP Version") | Gunakan **Laravel 13 (PHP ≥ 8.3)** untuk proyek ini. (Brief awal: Laravel 11/PHP ≥ 8.2; jika target hosting hanya PHP 8.2, turunkan ke Laravel 11; jika hanya 8.1, turun ke Laravel 10.) Cek dulu `php -v` pada target. Keputusan tercatat di `DECISIONS.md` |
| Tidak ada Node.js di server | **Build aset di lokal** (`npm run build`), lalu upload `public/build`. Jangan butuh `npm` di server |
| SSH/Composer mungkin tidak tersedia | **Jalankan `composer install --no-dev --optimize-autoloader` di lokal**, upload folder `vendor/`. Siapkan route/skrip setup sekali pakai sebagai alternatif artisan (lihat 12.5) |
| Tidak ada daemon (Supervisor/Redis/Horizon) | `QUEUE_CONNECTION=sync` (default). Jika perlu antrean: `database` + cron `queue:work --stop-when-empty`. **Dilarang Redis, Octane, WebSocket, Horizon** |
| Cron tersedia | Scheduler via 1 cron: `* * * * * /usr/local/bin/php /home/USER/public_html/artisan schedule:run >/dev/null 2>&1` (sesuaikan path PHP) |
| Document root = `public_html` | **Satu project Laravel standar (MVC biasa, tanpa memisah folder)**. Akses diarahkan ke `public/` lewat `.htaccess` (lihat 12.1) |
| Symlink `storage:link` sering tidak berfungsi | **Jangan andalkan symlink**. Gunakan disk khusus (lihat 12.2) |
| Memory & execution time terbatas | Batasi ukuran upload (≤ 2 MB per gambar), kompres gambar, export besar di-*chunk*, hindari proses > 30 detik |
| Ekstensi PHP terbatas | Pastikan aktif: `pdo_mysql, mbstring, openssl, tokenizer, xml, ctype, json, fileinfo, gd, zip`. Jika `zip`/`gd` tidak ada, fallback export ke **CSV** |
| Database MySQL/**MariaDB** | Tulis SQL & migrasi yang kompatibel **MySQL 5.7+ dan MariaDB 10.4+**. Hindari fitur eksklusif MySQL 8 (mis. CTE rekursif, functional index) |
| Cache/session | `CACHE_STORE=file`, `SESSION_DRIVER=file` (atau `database`) |
| Email | Gunakan SMTP hosting (opsional). Fitur inti **tidak boleh** bergantung pada email |

### Paket Composer yang diizinkan
`laravel/breeze` (Blade stack), `spatie/laravel-permission`, `barryvdh/laravel-dompdf`, `intervention/image` (driver GD), `maatwebsite/excel` (opsional; fallback CSV), `spatie/laravel-activitylog` (opsional, boleh tabel sendiri).
**Dilarang:** paket yang butuh Node di server, Redis, Imagick wajib, Docker, atau binary eksternal (mis. wkhtmltopdf).

### Frontend
Blade + **Tailwind CSS + Alpine.js** (via Vite, di-build lokal). Chart.js untuk grafik. **Bukan SPA.** Kalender ketersediaan memakai JS ringan (vanilla/Alpine) yang memanggil endpoint JSON.

---

## 3. Peran & Hak Akses (RBAC)

Gunakan `spatie/laravel-permission`. Satu user = satu role utama. **Pengurus wajib punya akses login** walau terbatas.

### 3.1 Role

| Role | Deskripsi |
|---|---|
| `owner` | Akses penuh termasuk pengaturan, persentase bagi hasil, hapus data |
| `admin_operasional` | Kelola katalog, pelanggan, sewa, invoice, pengembalian |
| `keuangan` | Kelola transaksi, pembayaran, kas, payout V, laporan |
| `staf_gudang` | Serah terima & pengembalian barang, update kondisi/stok |
| `pengurus` | **Read-only terbatas**: lihat jadwal sewa, dashboard keuangan organisasi, dan **V miliknya sendiri** |

> Seorang pengurus bisa merangkap peran operasional. Karena itu role bisa diberikan **tambahan** (multi-role Spatie diperbolehkan), tetapi seeder default memberi `pengurus` saja.

### 3.2 Permission (nama baku)

```
dashboard.view                  # dashboard operasional
finance.dashboard.view          # dashboard keuangan organisasi (read-only)
catalog.view | catalog.manage | catalog.stock.manage
customer.view | customer.manage
rental.view | rental.manage | rental.status.update
rental.schedule.view            # hanya jadwal/kalender sewa (tanpa data sensitif)
return.manage
invoice.view | invoice.manage
payment.manage
transaction.view | transaction.manage
cashaccount.manage
report.view | report.export
share.view.own                  # lihat V milik sendiri
share.view.all                  # lihat V semua pengurus
share.settings.manage           # ubah persentase (owner saja)
payout.manage                   # catat pencairan V
member.manage
booking_request.manage
user.manage | role.manage | settings.manage
auditlog.view
```

### 3.3 Matriks default

| Permission | owner | admin_op | keuangan | gudang | pengurus |
|---|:-:|:-:|:-:|:-:|:-:|
| dashboard.view | ✔ | ✔ | ✔ | ✔ | ✔ |
| finance.dashboard.view | ✔ | – | ✔ | – | ✔ |
| rental.schedule.view | ✔ | ✔ | ✔ | ✔ | ✔ |
| rental.view / manage | ✔ | ✔ | view | view | – |
| catalog.manage | ✔ | ✔ | – | – | – |
| catalog.stock.manage | ✔ | ✔ | – | ✔ | – |
| invoice/payment | ✔ | ✔ view | ✔ | – | – |
| transaction.manage | ✔ | – | ✔ | – | – |
| share.view.own | ✔ | ✔ | ✔ | ✔ | ✔ |
| share.view.all, payout.manage | ✔ | – | ✔ | – | – |
| share.settings.manage | ✔ | – | – | – | – |
| user/role/settings | ✔ | – | – | – | – |

### 3.4 Aturan privasi untuk role `pengurus`
- Jadwal sewa **hanya menampilkan**: kode sewa, produk, qty, tanggal, status, nama referrer & penyiap. **Sembunyikan**: no. KTP, alamat, telepon pelanggan, nominal pembayaran per pelanggan.
- Dashboard keuangan: tampil agregat (saldo, pemasukan/pengeluaran, grafik). Detail transaksi & bukti **tidak** ditampilkan kecuali diberi permission `transaction.view`.
- Menu "V Saya" hanya menampilkan data milik `members.user_id == auth()->id()`. Terapkan di **query scope + policy**, bukan hanya menyembunyikan menu.

---

## 4. Rancangan Database

Konvensi: nama tabel jamak snake_case; PK `id` BIGINT unsigned; uang `BIGINT unsigned` (Rupiah); timestamps + `softDeletes` pada data bisnis utama (`products`, `customers`, `rentals`, `members`, `transactions`); FK dengan index; enum diimplementasikan sebagai **string + konstanta PHP Enum** (bukan kolom ENUM MySQL, demi kompatibilitas).

### 4.1 Katalog
- `categories`: id, name, slug (unique), type (`kostum|seragam|atribut_paskibra`), sort, is_active
- `products`: id, category_id, name, slug (unique), description, price_per_day, deposit, late_fee_per_day, is_published, thumbnail_path, meta_title, meta_description
- `product_images`: id, product_id, path, sort
- `product_variants`: id, product_id, size, color, sku (unique), stock_total, is_active

### 4.2 Pelanggan & Penyewaan
- `customers`: id, name, institution, phone, email, address, id_card_no (**terenkripsi** `encrypted` cast), notes
- `rentals`: id, code (unique, `SWA/2026/12/0001`), customer_id, start_date (**tanggal kirim**), end_date (**batas kembali**), event_start_date, event_end_date (**tanggal acara**), status, subtotal, discount, deposit, penalty_total, grand_total, paid_total, refunded_amount (default 0, total dana dikembalikan saat pembatalan berpembayaran), forfeited_amount (default 0, DP hangus saat pembatalan berpembayaran), notes, source (`manual|landing`), booking_request_id (nullable), created_by, picked_up_at, picked_up_by, cancelled_at, cancel_reason
  - **Status:** `draft → booked → picked_up → returned → completed`, plus `cancelled`. Transisi hanya lewat `RentalService`. Label UI `picked_up` = "Dikirim/Diserahkan" (key enum tetap `picked_up`).
  - **Model tanggal:** atribut umumnya dipakai untuk acara/lomba. Barang dikirim H-3/H-4 sebelum acara dan dikembalikan maksimal H+2 setelah acara. `start_date` = tanggal kirim dan `end_date` = batas kembali; keduanya adalah masa sewa yang menjadi dasar ketersediaan stok. Aturan validasi: `start_date ≤ event_start_date ≤ event_end_date ≤ end_date`, masa sewa maksimal `rental.max_days` hari. Tanggal kirim/batas kembali terisi otomatis dari setting (`rental.default_lead_days`, `rental.default_return_days`) dan boleh diedit admin.
  - **Harga:** `rental.pricing_mode = per_package` → `line_total = qty × harga` (`days = 1`); `per_day` → `line_total = qty × harga × jumlah hari acara` (`event_end_date − event_start_date + 1`, BUKAN panjang masa sewa). Kolom `price_per_day` dipertahankan sebagai snapshot harga; label UI mengikuti mode.
  - `grand_total = subtotal - discount + penalty_total` (**deposit tidak termasuk**, deposit dicatat terpisah sebagai uang jaminan)
- `rental_items`: id, rental_id, product_variant_id, qty, price_per_day, days, line_total
- `rental_returns`: id, rental_id, returned_at, condition_notes, late_days, penalty_amount, received_by
- `booking_requests`: id, name, phone, email, product_id, start_date, end_date, qty_note, message, status (`new|contacted|converted|rejected`), converted_rental_id, ip, user_agent

### 4.3 Dokumen & Pembayaran
- `invoices`: id, number (unique), rental_id (**unique, satu invoice per sewa**), issue_date, due_date, total (**= rentals.grand_total**, deposit tidak termasuk), paid (jumlah pembayaran non-void), status (`unpaid|partial|paid|void`)
- `payments`: id, invoice_id, client_token (nullable, unique — token acak form untuk mencegah klik ganda), amount, method (`cash|transfer|qris|other|deposit`; `deposit` khusus alur pemakaian deposit, tidak muncul di form pembayaran biasa), paid_at, proof_path (private), cash_account_id, note, created_by, voided_at, voided_by, void_reason
- `receipts`: id, number (unique — nomor `KWT/...` memakai tanggal terbit/hari input, `issued_at` = waktu terbit; `paid_at` tetap tampil di kwitansi), payment_id, issued_at, voided_at, voided_by, void_reason
- `rental_refunds`: id, rental_id, invoice_id, amount, method (`cash|transfer|qris|other`), cash_account_id, refunded_at, proof_path (private), note, transaction_id, voided_at, voided_by, void_reason, created_by, timestamps — mencatat pengembalian dana saat pembatalan sewa berpembayaran (refund tidak dapat di-void setelah sewa cancelled; koreksi lewat transaksi manual oleh owner)
- `number_sequences`: id, key (mis. `INV-2026-12`), last_number — diakses dengan `lockForUpdate()` di dalam transaksi DB
- Format nomor: `INV/2026/12/0001`, `KWT/2026/12/0001`, `SWA/2026/12/0001`, `TRX/2026/12/0001`, `PAY/2026/12/0001` (payout V)
- **Void (pembatalan dokumen/pembayaran) tanpa hapus fisik:** kolom `voided_at`, `voided_by`, `void_reason` ada pada `payments`, `receipts`, dan `transactions`; semua agregat/saldo/laporan WAJIB memakai scope `notVoided()` (`whereNull('voided_at')`). Pembayaran bermetode `deposit` hanya dapat di-void lewat `PaymentService::void()` yang dalam satu `DB::transaction` ikut menandai void `deposit_movements` bertipe `applied` dan transaksi pengeluaran non-laba terkait (tidak bisa di-void sendirian).

### 4.4 Keuangan
- `cash_accounts`: id, name, type (`cash|bank|ewallet`), account_number, opening_balance, is_active
- `finance_categories`: id, name, type (`income|expense`), is_system, allow_manual (bool default true; `false` = kategori sistem yang hanya dibuat otomatis sehingga tidak dapat dipakai transaksi manual), is_active (bool default true; kategori non-sistem dapat dinonaktifkan), affects_profit (bool default true; `false` = titipan/non-laba, dikecualikan dari laba rugi dan kartu pemasukan/pengeluaran tetapi tetap memengaruhi saldo kas)
- `transactions`: id, code, date, type (`income|expense|transfer`), finance_category_id (nullable khusus `transfer`), cash_account_id (akun asal untuk transfer), transfer_account_id (akun tujuan transfer), amount, description (transaksi manual wajib minimal 10 karakter), reference_type, reference_id (polimorfik), is_system (bool, **true = dibuat otomatis, tidak boleh diedit/hapus manual**), created_by, voided_at, voided_by, void_reason. Tidak ada hapus fisik; pembatalan transaksi manual hanya lewat void beralasan. Index performa: `(date)`, `(cash_account_id, date)`, `(finance_category_id)`, `(voided_at)`, `payments(invoice_id, voided_at)`.
- `transaction_attachments`: id, transaction_id, path (private), original_name, mime, size. Bukti pembayaran di-link memakai path yang sama dengan `payments.proof_path` (tanpa menggandakan berkas).
- `deposit_movements` (uang jaminan): id, rental_id, type (`received|refunded|applied`), amount, method (nullable), cash_account_id, moved_at, proof_path (private), note, payment_id (nullable, FK pembayaran untuk `applied`), transaction_id (nullable, FK transaksi kas terkait), voided_at, voided_by, void_reason, created_by. Saldo deposit ditahan = `received − refunded − applied` (non-void).
- Kategori sistem (seed, 12 kategori): Pemasukan: `Pendapatan Sewa` (**allow_manual=false**), `Denda`, `Lain-lain`, `Deposit Diterima (Titipan)` (**affects_profit=false, allow_manual=false**). Pengeluaran: `Pembayaran V Pengurus` (**allow_manual=false**), `Pengembalian Pembayaran Sewa` (**affects_profit=true, allow_manual=false** — dibuat otomatis saat refund pembatalan sewa), `Maintenance & Perawatan`, `Pembelian Atribut`, `Operasional`, `Pengembalian Deposit`, `Deposit Dikembalikan/Dipakai` (**affects_profit=false, allow_manual=false**), `Lain-lain`. Kategori sistem terkunci (tidak dapat diubah/dihapus); kategori non-sistem dapat dinonaktifkan dan tidak dapat dihapus bila sudah dipakai transaksi.
- Saldo akun = `opening_balance + Σ income − Σ expense ± transfer`, **mengecualikan baris void**. **Dihitung dari transaksi**, bukan disimpan. Akun tidak dapat dinonaktifkan bila saldonya tidak nol dan tidak dapat dihapus fisik bila sudah dipakai transaksi/dokumen; akun nonaktif tetap muncul di laporan/riwayat. Nomor rekening disamarkan bila pengguna tidak memegang `cashaccount.manage`; `opening_balance` hanya dapat diubah owner dengan konfirmasi dan activity log. Laporan "uang masuk baru" mengecualikan pembayaran bermetode `deposit` dan kategori `affects_profit=false`.

### 4.5 Pengurus & Bagi Hasil (V)
- `members`: id, user_id (unique, FK users), name, position, phone, bank_name, bank_account_no, bank_account_name, is_active
- `rental_members`: id, rental_id, member_id, role (`referrer|preparer`), weight (default 1; dipakai membagi porsi penyiap jika lebih dari satu)
- `rental_shares`: id, rental_id (unique), base_amount, pct_referrer, pct_preparer, pct_kas (disimpan sebagai **snapshot persentase saat dihitung**), amount_referrer, amount_preparer, amount_kas, status (`estimated|confirmed|void`), confirmed_at
- `member_earnings`: id, rental_share_id, rental_id, member_id, role, amount, status (`estimated|confirmed|paid|void`), payout_id (nullable)
- `member_payouts`: id, code, member_id, total, paid_at, cash_account_id, transaction_id (FK transaksi pengeluaran otomatis), proof_path (private), note, created_by
- `settings`: id, key (unique), value (text/JSON) — lihat 5.6 untuk key baku

### 4.6 Sistem
- `users` (bawaan Breeze + `is_active`), tabel Spatie, `activity_logs` (id, user_id, action, subject_type, subject_id, old_values JSON, new_values JSON, ip, created_at). Catat: perubahan status sewa, pembayaran, transaksi, payout, perubahan persentase, login gagal.

---

## 5. Logika Bisnis Inti

### 5.1 Ketersediaan stok
Stok tersedia per varian pada rentang `[start, end]` dihitung **per hari lalu diambil nilai minimum**. Jangan menjumlahkan qty seluruh sewa yang beririsan dengan rentang, karena dua sewa yang tidak saling bertabrakan dapat ikut dijumlahkan dan stok tampak habis padahal tidak.

```
sisa(varian, [start, end]) = min untuk setiap hari d dalam [start, end] dari
    ( stock_total - SUM(qty sewa booked/picked_up yang efektif mencakup d, dengan buffer) )
```

- **Buffer hanya sesudah tanggal selesai.** Sewa efektif memblokir hari pada rentang `[rental.start_date, rental.end_date + buffer]`, tanpa buffer sebelum `start_date`. Buffer hari (cuci/maintenance) dari setting `rental.buffer_days` (default **0** agar rotasi mingguan—kembali Senin, kirim Selasa—tidak terblokir). Sewa berstatus `draft`, `returned`, `completed`, dan `cancelled` tidak mengunci stok.
- **Sewa `picked_up` yang melewati batas kembali** (`end_date` sudah lewat tetapi belum dikembalikan) tetap menempati stok sampai hari ini (+buffer): pendudukan = `[start_date, max(end_date, hari_ini) + buffer]`.
- **Model tanggal acara.** Request publik memakai tanggal acara. Untuk acara `[E1, E2]`, masa sewa yang akan ditempati adalah `[E1 − lead_days, E2 + return_days + buffer]` dengan `lead_days = rental.default_lead_days` (default 4) dan `return_days = rental.default_return_days` (default 2). Sisa stok = nilai minimum pada seluruh hari jendela masa sewa tersebut.
- **Contoh (buffer 1, aturan buffer sesudah):** stok varian = 2; sewa A qty 1 tanggal 1–2; sewa B qty 1 tanggal 4–5. Pendudukan A = 1–3, B = 4–6. Untuk permintaan masa sewa 1–5 (jendela termasuk buffer = 1–6), sisa tiap hari = 1 sehingga minimum = **1**: permintaan qty 1 **tersedia**, qty 2 **tidak tersedia**. Hari 3 hanya diblokir A (bukan keduanya).
- **Contoh rotasi mingguan (stok 1, buffer 0, lead 4, return 2):** sewa A acara Sabtu 19 Des 2026 → kirim Selasa 15 Des, batas kembali Senin 21 Des. Sewa B acara Sabtu 26 Des → kirim Selasa 22 Des, kembali Senin 28 Des. Tidak bentrok, B tersedia. Sewa C acara Jumat 25 Des → kirim Minggu 21 Des sehingga bentrok dengan A pada 21 Des (penuh). Dengan buffer 1, A menempati sampai 22 Des sehingga B pun tidak tersedia—alasan default buffer 0.
- Endpoint publik: `GET /api/products/{slug}/availability?month=YYYY-MM` → JSON per tanggal: `{date, status: available|limited|full, remaining}`. Tanggal `D` pada kalender berarti **ketersediaan bila acara jatuh pada tanggal D**, dihitung dari jendela `[D − lead_days, D + return_days + buffer]`. Definisi status: `available` bila seluruh stok aktif bebas, `limited` bila sebagian terpakai, `full` bila tidak ada unit tersisa (atau stok aktif 0). Endpoint yang sama menerima `?start=YYYY-MM-DD&end=YYYY-MM-DD` sebagai **tanggal acara** dan mengembalikan sisa stok **per varian aktif** setelah memperluas ke jendela masa sewa tersebut (maksimal 366 hari). Hitung per hari **tanpa N+1**: tarik semua sewa beririsan dalam sebulan/rentang sekali, olah di PHP. Cache `file` 5 menit memakai kunci versi `availability:v:{product_id}` yang dinaikkan oleh `AvailabilityService::forgetProduct()`; kunci cache bulanan memuat versi, buffer, lead, dan return. **Fase 3 wajib memanggil `forgetProduct()` untuk setiap produk pada sewa yang dibuat/diubah/dipesan/dibatalkan/dikembalikan.**
- Saat membuat/mengubah sewa, **validasi ulang di dalam DB transaction dengan `lockForUpdate`** (kunci baris `product_variants`) untuk mencegah double booking.

### 5.2 Dasar Bagi Hasil (base_amount)
```
base_amount = subtotal − discount
```
**Dikecualikan dari dasar:** deposit (uang jaminan, wajib dikembalikan) dan denda (`penalty_total`).
**[ASUMSI]** Denda masuk 100% ke Kas Umum (setting `share.penalty_policy = kas_umum`; opsi lain: `include_in_base`).

### 5.3 Aturan pembagian (default, konfigurabel di `settings`)

| Porsi | Persen | Penerima |
|---|:-:|---|
| Referrer | **30%** | Pengurus yang mereferensikan/mendapatkan proyek |
| Preparer | **20%** | Pengurus yang menyiapkan atribut (persiapan → maintenance → pengembalian) |
| Kas Umum | **50%** | Pemasukan bersih organisasi |

Ketentuan:
1. Total persen **harus = 100**, divalidasi saat disimpan di Pengaturan. Hanya `owner` yang bisa mengubah; perubahan **tidak memengaruhi** sewa yang sudah `confirmed` (karena snapshot).
2. **Pembulatan:** `amount_referrer = floor(base × pct_ref/100)`, `amount_preparer = floor(base × pct_prep/100)`, `amount_kas = base − amount_referrer − amount_preparer` (sisa pembulatan masuk kas).
3. **Beberapa penyiap:** porsi penyiap dibagi sesuai `weight` (default sama rata). Sisa pembulatan pembagian internal diberikan ke penyiap dengan weight terbesar/urutan pertama.
4. **Satu orang merangkap referrer & penyiap** → menerima kedua porsi (dua baris `member_earnings`).
5. **Tidak ada referrer** (mis. order datang dari landing page tanpa referensi) → **[ASUMSI]** porsi referrer jatuh ke Kas Umum (setting `share.no_referrer_policy = kas_umum`). Sama untuk penyiap tidak ditunjuk (`share.no_preparer_policy`).
6. Sewa `cancelled` → seluruh `rental_shares`/`member_earnings` menjadi `void`. **DP hangus** (`rentals.forfeited_amount`) dari pembatalan sewa berpembayaran masuk **100% ke Kas Umum** tanpa bagi hasil pengurus, dikonfigurasi lewat setting `share.forfeit_policy = kas_umum` (diimplementasikan pada Fase 6); `refunded_amount` adalah pengembalian dana ke pelanggan dan dicatat sebagai expense kategori `Pengembalian Pembayaran Sewa` (`affects_profit=true`).

### 5.4 Siklus status V
```
estimated  → dihitung otomatis saat sewa dibuat/diubah (tampil sebagai "perkiraan", belum bisa dicairkan)
confirmed  → saat sewa status `completed` DAN invoice lunas (paid_total ≥ grand_total)   [setting share.trigger]
paid       → saat dimasukkan ke payout (member_payouts) dan transaksi pengeluaran tercatat
void       → sewa dibatalkan
```
- Hitung ulang `estimated` setiap kali item/diskon/pengurus pada sewa berubah (selama belum `confirmed`).
- Pada saat `confirmed`: kunci angka, simpan snapshot persen.
- **Pencairan (payout):** pilih pengurus → sistem menampilkan semua earning `confirmed` miliknya → pilih (default semua) → simpan. Sistem otomatis membuat **transaksi pengeluaran** (kategori `Pembayaran V Pengurus`, `is_system=true`, referensi ke payout) pada akun kas yang dipilih, dan boleh melampirkan bukti transfer. Semua dalam satu DB transaction.

### 5.5 Perlakuan akuntansi (agar dashboard benar)
- Seluruh pembayaran pelanggan masuk ke akun kas sebagai **income** `Pendapatan Sewa` (otomatis dari `payments`, tidak input dua kali). Pembayaran yang di-void tidak dihitung di semua agregat, saldo, maupun laporan.
- Porsi V pengurus yang belum dicairkan adalah **kewajiban**, bukan pengeluaran. Dashboard menampilkan:
  - **Saldo Kas** (fisik/bank, tanpa baris void)
  - **Kewajiban V belum dibayar** = Σ earnings berstatus `confirmed`
  - **Saldo Bersih Kas Umum** = Saldo Kas − Kewajiban V − Deposit Pelanggan yang masih ditahan
  - **Estimasi V mendatang** = Σ earnings `estimated` (informasi saja)
- Deposit (uang jaminan): `received` dicatat sebagai income kategori "Deposit Diterima (Titipan)" (`affects_profit=false`, **bukan** pendapatan/laba); `refunded` sebagai expense "Deposit Dikembalikan/Dipakai" (`affects_profit=false`). `applied` (pemakaian deposit untuk tagihan) membuat payment bermetode `deposit` pada invoice (income `Pendapatan Sewa` + kwitansi) **dan** transaksi expense titipan senilai sama pada akun kas yang sama sehingga saldo kas tidak berubah, pendapatan tercatat, dan kewajiban deposit turun — semuanya dalam satu `DB::transaction`. Kategori `affects_profit=false` dikecualikan dari laba rugi dan kartu pemasukan/pengeluaran, tetapi tetap memengaruhi saldo kas. "Uang masuk baru" untuk laporan mengecualikan pembayaran bermetode `deposit` (lihat `FinanceService::newMoneyIn()`).
- **Definisi angka Dashboard Keuangan (Fase 5, basis kas — pendapatan diakui saat uang diterima):**
  - **Pemasukan (laba)** = transaksi `income` dengan `finance_categories.affects_profit=true`, non-void, bukan transfer, pada periode terpilih.
  - **Pengeluaran (laba)** = transaksi `expense` dengan `affects_profit=true`, non-void, bukan transfer, pada periode terpilih. Kategori `affects_profit=false` (deposit) dan transfer tidak ikut.
  - **Laba bersih** = Pemasukan − Pengeluaran (periode terpilih).
  - **Saldo Kas** = Σ saldo akun kas aktif (`opening_balance + Σ income − Σ expense ± transfer`, non-void, semua kategori) — posisi saat ini, dengan rincian nama akun dan saldo per akun aktif.
  - **Piutang** = Σ(`invoices.total − invoices.paid`) untuk invoice berstatus `unpaid`/`partial` pada sewa non-cancelled — posisi saat ini; ditampilkan juga jumlah dan total invoice jatuh tempo (`due_date < hari ini`).
  - **Deposit Ditahan** = Σ(`received − refunded − applied`) pada `deposit_movements` non-void semua sewa.
  - **Kewajiban V belum dibayar** = Σ earnings `confirmed` yang belum dibayar; pada Fase 5 nilainya 0 melalui `ShareLiabilityProvider` (kartu diberi keterangan "aktif di Fase 6", implementasi penuh Fase 6).
  - **Saldo Bersih Kas Umum** = Saldo Kas − Kewajiban V − Deposit ditahan.
  - Pembayaran deposit `applied` menambah Pemasukan (income `Pendapatan Sewa`) tanpa mengubah Saldo Kas karena berpasangan dengan expense titipan `affects_profit=false` pada akun yang sama.
  - Transfer antar akun, transaksi void, dan kategori `affects_profit=false` tidak pernah masuk Pemasukan/Pengeluaran/Laba maupun grafik garis/donut laba.
  - Filter periode: bulan ini (default), bulan lalu, tahun ini, rentang kustom. Kartu Pemasukan/Pengeluaran/Laba dan donut mengikuti periode; Saldo Kas dan Piutang adalah posisi saat ini. Grafik garis pemasukan vs pengeluaran 12 bulan terakhir; donut pengeluaran per kategori periode terpilih; Chart.js (`4.6.3`) di-bundle lokal melalui Vite dan dimuat dinamis hanya di halaman dashboard keuangan, disertai tabel ringkas sebagai alternatif aksesibilitas.
  - Privasi `pengurus`: hanya agregat (kartu, grafik, jumlah dan total invoice jatuh tempo). Tabel transaksi, nama pelanggan, nomor rekening, lampiran, deskripsi transaksi, kode sewa, kode TRX, dan nomor invoice tidak pernah dirender maupun dikirim dalam JSON untuk peran tanpa izin terkait; query/DTO agregat dijalankan terpisah dan seluruh agregat dihitung di SQL (`SUM`/`GROUP BY`, kompatibel MySQL 5.7/MariaDB 10.4) tanpa N+1.

### 5.6 Key `settings` baku
```
rental.buffer_days            = 0                 (buffer hanya sesudah batas kembali)
rental.late_fee_policy        = per_day_per_qty   (denda = hari_telat × late_fee_per_day × qty; boleh diedit manual)
rental.dp_min_percent         = 30                [ASUMSI]
rental.max_days               = 14                (masa sewa maksimal)
rental.default_lead_days      = 4                 (kirim H-4 sebelum acara)
rental.default_return_days    = 2                 (kembali maksimal H+2 setelah acara)
rental.pricing_mode           = per_package       (opsi: per_day)
share.pct_referrer            = 30
share.pct_preparer            = 20
share.pct_kas                 = 50
share.trigger                 = completed_and_paid
share.penalty_policy          = kas_umum
share.no_referrer_policy      = kas_umum
share.no_preparer_policy      = kas_umum
company.name / address / phone / whatsapp / email / logo_path / signature_path / bank_accounts(JSON)
invoice.due_days              = 3
finance.allow_negative_balance = 0                (1 = izinkan saldo akun kas negatif; default 0 menolak pengeluaran/transfer/refund/void income yang membuat saldo < 0)
finance.require_proof_expense = 0                (1 = pengeluaran manual wajib minimal satu lampiran bukti)
finance.locked_until          = null             (tanggal YYYY-MM-DD; semua aksi finansial bertanggal <= tanggal ini ditolak; hanya owner/settings.manage)
share.forfeit_policy          = kas_umum         (DP hangus sewa cancelled masuk 100% Kas Umum, proses V Fase 6)
```

### 5.7 Contoh perhitungan (WAJIB dijadikan unit test)

Sewa: subtotal Rp 2.500.000, diskon Rp 500.000, deposit Rp 300.000, denda Rp 100.000.
- `base_amount` = 2.500.000 − 500.000 = **Rp 2.000.000**
- Referrer (Andi) 30% = **Rp 600.000**
- Preparer 20% = Rp 400.000 → dua penyiap (Budi & Citra, weight sama) = **Rp 200.000 masing-masing**
- Kas Umum 50% = **Rp 1.000.000**, ditambah denda Rp 100.000 → Kas Umum total Rp 1.100.000
- Cek: 600.000 + 400.000 + 1.000.000 = 2.000.000 ✔

Kasus pembulatan: base = 1.000.001 → referrer `floor(300.000,3)=300.000`, preparer `floor(200.000,2)=200.000`, kas = 500.001.

---

## 6. Alur Bisnis End-to-End

1. Pelanggan melihat katalog & kalender **untuk tanggal acara** → kirim **Ajuan Sewa** (`booking_requests`, `start_date/end_date` = tanggal acara) atau tombol WhatsApp.
2. Admin menindaklanjuti → **Konversi ke Sewa**: tanggal ajuan menjadi `event_start_date/event_end_date`, `start_date` (kirim) dan `end_date` (batas kembali) dihitung otomatis dari setting. Pelanggan dicocokkan berdasarkan nomor telepon (dipakai ulang bila ada, dibuat baru bila belum). Admin memilih varian + qty, menentukan **referrer** dan **penyiap**. Hasil: sewa `draft`, `source=landing`, ajuan `converted` + `converted_rental_id` (satu ajuan hanya sekali).
3. Sewa `booked` → stok masa sewa `[start_date, end_date + buffer]` terkunci → **invoice** terbit (PDF).
4. Pelanggan membayar DP/lunas → `payments` → **kwitansi otomatis** (PDF) → **transaksi income otomatis** → status invoice terupdate.
5. Penyiap menyiapkan atribut → serah terima/dikirim (`picked_up`, label "Dikirim/Diserahkan") pada `start_date`.
6. Pengembalian: cek kondisi, `late_days = max(0, tanggal kembali − end_date)` (batas kembali), denda otomatis / override manual → `returned` (stok langsung bebas) → maintenance → `completed`. Sewa `picked_up` yang melewati `end_date` tetap mengunci stok sampai hari ini (+buffer).
7. Jika invoice lunas & `completed` → V berubah `confirmed`.
8. Keuangan melakukan **payout** V ke pengurus (dengan bukti transfer) → `paid`.

---

## 7. Landing Page (Publik)

### 7.1 Halaman
| Route | Isi |
|---|---|
| `/` | Hero, profil Ganapatra, layanan (kostum / seragam / atribut paskibra), cara sewa (langkah), galeri, testimoni (statis/konfigurabel di Pengaturan), FAQ, kontak + peta embed, CTA WhatsApp |
| `/penyewaan` | Katalog produk: filter kategori, pencarian, filter **tanggal acara** (tampilkan hanya yang tersedia), paginasi 12/halaman |
| `/penyewaan/{slug}` | Galeri foto, deskripsi, harga sesuai mode (`per_package`/`per_day`), deposit, pilihan ukuran + stok, **kalender ketersediaan untuk tanggal acara** (hijau/kuning/merah), info "Barang dikirim sekitar H-4 dan dikembalikan maksimal H+2 setelah acara", form ajuan sewa dengan label **Tanggal acara (mulai/selesai)**, tombol WhatsApp dengan pesan otomatis |
| `/tentang`, `/kontak` | Opsional (boleh digabung di beranda) |

### 7.2 Persyaratan
- Responsif **mobile-first** (mayoritas pengunjung via HP).
- SEO dasar: `<title>`/meta per halaman, Open Graph, `sitemap.xml` dinamis, `robots.txt`, URL slug, gambar `loading="lazy"` + atribut `alt`.
- Form ajuan: validasi server, **honeypot + throttle** (`throttle:5,1`), CSRF, simpan ke `booking_requests`, notifikasi in-app untuk admin. Email notifikasi opsional.
- Halaman landing **jangan** menampilkan data pelanggan/sewa orang lain; kalender hanya status ketersediaan.
- Performa: gambar produk di-*resize* saat upload (thumb 400px, medium 900px, WebP bila GD mendukung), cache query katalog.

---

## 8. Modul Internal (Spesifikasi Halaman)

Prefix `/admin`, middleware `auth`, `verified` tidak wajib, plus permission per route.

### 8.1 Dashboard
- **Operasional:** sewa aktif (`booked`/`picked_up`), **Kirim ≤ 7 hari** (status `booked`, `start_date ≤ hari_ini + 7`), **Kembali ≤ 7 hari** (status `booked`/`picked_up`, `end_date ≤ hari_ini + 7`), ajuan baru, stok menipis.
- Role `pengurus` default diarahkan ke **Jadwal Sewa** + **Dashboard Keuangan** + **V Saya**.

### 8.2 Jadwal Sewa (read-only untuk pengurus)
Tampilan kalender bulanan (JS ringan) + tampilan daftar. Filter status, kategori, periode. Warna per status. Kalender menampilkan 3 penanda per sewa: **Kirim**, **Acara** (tebal), **Batas kembali**; masa sewa (`start_date`–`end_date`) diberi warna pucat. Tersedia daftar **Tugas minggu ini** (kirim dan kembali dalam 7 hari) untuk penyiap. Klik → detail ringkas (sesuai aturan privasi 3.4). Data jadwal memakai query/DTO khusus tanpa kolom pelanggan dan nominal.

### 8.3 Katalog
CRUD kategori, produk (multi-gambar, drag urutan opsional), varian (ukuran/warna/SKU/stok), publish/unpublish. Validasi: slug unik, harga ≥ 0.

### 8.4 Penyewaan
- Daftar sewa: filter status/tanggal/pelanggan; pencarian kode.
- Form sewa: pilih/buat pelanggan; isi **tanggal acara** (`event_start_date`, `event_end_date`); **tanggal kirim** (`start_date`) dan **batas kembali** (`end_date`) terisi otomatis dari `rental.default_lead_days`/`rental.default_return_days` dan boleh diedit dengan validasi `start_date ≤ event_start_date ≤ event_end_date ≤ end_date` serta `rental.max_days`; item (varian + qty; **sisa stok real-time** untuk masa sewa); harga snapshot sesuai `rental.pricing_mode`; diskon; deposit default = jumlah (deposit produk × qty) yang bisa diubah; **referrer** (1 opsional) dan **penyiap** (0..n dengan weight ≥ 1). `grand_total = subtotal − diskon + penalty_total` tanpa deposit.
- Mesin status hanya lewat `RentalService`: `draft → booked → picked_up → returned → completed`, `draft/booked → cancelled` (wajib alasan). `picked_up → returned` hanya lewat form pengembalian. Edit item/tanggal/diskon/deposit hanya saat `draft`/`booked`; referrer/penyiap masih bisa diubah sampai `completed`. Hapus fisik hanya draft; selain itu cancel. Semua transisi dicatat di activity log. Anti-oversell memakai `lockForUpdate` baris varian urut `id` di dalam transaksi + `assertAvailable` mengecualikan sewa sendiri saat edit.
- Detail sewa: timeline status, tombol transisi sah, referrer & penyiap, ringkasan item & biaya, data pengembalian, log aktivitas; panel Invoice/Pembayaran aktif (Fase 4), ringkasan refund/DP hangus untuk sewa cancelled, dan placeholder kosong Bagi Hasil (V) (Fase 6).
- **Pembatalan sewa berpembayaran:** bila sewa memiliki pembayaran aktif, form pembatalan menampilkan total dibayar dan input `refund_amount` (0..total dibayar aktif), akun kas, metode (`cash|transfer|qris|other`), tanggal `refunded_at`, bukti opsional, catatan, serta alasan wajib; `forfeited_amount = total dibayar aktif − refund_amount` (DP hangus tetap menjadi pendapatan). Bila refund > 0, dalam satu `DB::transaction` (lock rental + invoice) dibuat `rental_refunds` dan transaksi expense sistem kategori `Pengembalian Pembayaran Sewa`; invoice di-void tanpa men-void pembayaran lama; status `cancelled`; stok dibebaskan; activity log. Pembatalan berpembayaran membutuhkan `rental.manage` DAN `payment.manage`; deposit yang masih ditahan tetap memblokir ("kembalikan deposit terlebih dahulu"). Pembatalan hanya untuk `draft|booked` — pembatalan setelah `picked_up` ditangani lewat pengembalian + diskon/denda (batasan yang diketahui). Refund tidak dapat di-void setelah sewa cancelled; koreksi dilakukan owner lewat transaksi manual berkategori relevan dengan deskripsi minimal 10 karakter yang menyebut kode sewa terkait.
- Pelanggan: CRUD + riwayat sewa; cari nama/institusi/telepon; peringatan non-blokir telepon ganda; tolak hapus bila ada sewa; `id_card_no` termasking hanya untuk `customer.manage`.
- Ajuan Sewa (dari landing): daftar, ubah status (`new`/`contacted`/`rejected`), **Konversi ke Sewa** (hanya `new`/`contacted`, idempoten, pelanggan dicocokkan berdasarkan telepon).
- Pengembalian (`return.manage`): form untuk status `picked_up`, input `returned_at`, kondisi, `late_days = max(0, tanggal kembali − end_date)`, denda otomatis `Σ(late_days × late_fee_per_day × qty)` yang bisa diedit manual; update `penalty_total` + `grand_total`, status → `returned`, bebas stok.

### 8.5 Invoice, Pembayaran, Kwitansi
- **Invoice** terbit otomatis saat `draft → booked` (`InvoiceService::issueFor`, `lockForUpdate` baris rental, idempoten, satu invoice per sewa — unique `rental_id`). Nomor `INV/...`, `issue_date` = tanggal terbit, `due_date` = `issue_date + invoice.due_days`. `total` selalu = `rentals.grand_total` (subtotal − diskon + denda; deposit tidak termasuk); `InvoiceService::sync()` dipanggil saat item/diskon/tanggal sewa `booked` diubah dan saat denda pengembalian tersimpan, lalu menghitung ulang `paid` (jumlah pembayaran non-void), status (`unpaid`/`partial`/`paid`/`void`), dan `rentals.paid_total`. Edit sewa yang membuat total < jumlah sudah dibayar ditolak. Sewa dibatalkan: invoice di-void hanya bila tidak ada pembayaran aktif; bila ada pembayaran aktif pembatalan ditolak dengan pesan "void pembayaran terlebih dahulu"; bila saldo deposit ditahan > 0 ditolak dengan pesan "kembalikan deposit terlebih dahulu". Sewa lama berstatus `booked` ke atas tanpa invoice dapat dibuatkan lewat `php artisan invoices:backfill` (`issue_date` = tanggal sewa dibuat, `due_date` = issue_date + `invoice.due_days`).
- **Invoice PDF** (DomPDF, A4, DejaVu Sans, tanpa gambar/aset remote): kop dari Pengaturan (logo, nama, alamat, telepon), nomor/tanggal/jatuh tempo, data pelanggan, tanggal acara/kirim/batas kembali, tabel item sesuai `rentals.pricing_mode` ("Paket" atau per hari × N hari), diskon, denda (baris tersendiri bila ada), total, sudah dibayar, sisa, informasi DP minimum, rekening pembayaran, tanda tangan, stempel LUNAS/BELUM LUNAS/BATAL, serta informasi deposit terpisah ("dikembalikan setelah barang kembali", bukan bagian total). Tersedia tampil inline dan unduh.
- **Pembayaran** (`payment.manage`): input nominal 1..sisa tagihan, metode `cash|transfer|qris|other` (opsi `deposit` tidak tampil di form biasa), tanggal tidak di masa depan, akun kas aktif, catatan, unggah bukti opsional (JPG/PNG/PDF ≤ 2 MB, disk private, nama acak, ekstensi dari deteksi MIME) yang dapat diakses lewat controller ber-permission (`payment.manage` atau `transaction.view`). Mendukung **cicilan** (banyak pembayaran per invoice). Satu `DB::transaction` dengan `lockForUpdate` invoice: buat payment → receipt `KWT/...` → transaksi income otomatis `TRX/...` (kategori `Pendapatan Sewa`, `is_system=true`, referensi Payment, bukti di-link ke `transaction_attachments`) → sync invoice/rental → activity log. `payments.client_token` unik mencegah klik ganda (submit ulang token sama mengembalikan payment yang sama).
- **Kwitansi PDF** otomatis per pembayaran: nomor unik, diterima dari, jumlah angka + terbilang Bahasa Indonesia (`terbilang()`), untuk pembayaran apa (kode sewa/invoice), metode, tanggal, sisa tagihan setelah pembayaran itu, tanda tangan, watermark/stempel BATAL bila void; tombol cetak ulang; inline/unduh.
- **Pembatalan pembayaran = void** (tanpa hapus fisik) dengan alasan wajib & activity log: menandai payment, receipt (watermark BATAL), dan transaksi income terkait; untuk pembayaran bermetode `deposit` sekaligus menandai void `deposit_movements` (`applied`) dan transaksi expense non-laba terkait dalam satu transaksi DB. Setelah itu invoice/rental dan saldo kas dihitung ulang tanpa baris void. Halaman `/admin/invoices` menampilkan daftar dengan filter status/periode/pelanggan/cari nomor, penanda jatuh tempo dari `due_date`, dan total piutang.

### 8.6 Keuangan
- **Akun Kas** (`cashaccount.manage`; lihat saldo: `finance.dashboard.view` / `transaction.view`): CRUD nama, tipe (`cash|bank|ewallet`), nomor rekening, `opening_balance`, `is_active`; saldo selalu dihitung (`FinanceService::accountBalance`), tidak disimpan. Akun yang sudah dipakai transaksi/dokumen tidak dihapus fisik — cukup nonaktifkan; menonaktifkan akun ditolak bila saldonya tidak nol (pesan Indonesia). Akun nonaktif tetap muncul di laporan/riwayat dan filter. Ubah `opening_balance` hanya owner dengan konfirmasi + activity log (nilai lama/baru). Nomor rekening disamarkan bagi yang tidak memegang `cashaccount.manage`.
- **Kategori Keuangan** (`transaction.view`/`transaction.manage`): CRUD nama, tipe (`income|expense`), `affects_profit`, `is_active`. Kategori sistem terkunci (tidak bisa diubah/dihapus). Tolak hapus jika sudah dipakai transaksi; non-sistem boleh dinonaktifkan. Form transaksi manual hanya menampilkan kategori `allow_manual=true` dan aktif.
- **Transaksi manual** (`transaction.view` / `transaction.manage`): tambah pemasukan/pengeluaran manual (tanggal tidak boleh di masa depan, kategori `allow_manual=true` aktif sesuai tipe, akun kas aktif, nominal > 0, deskripsi wajib minimal 10 karakter — transaksi koreksi refund wajib menyebut kode sewa terkait — lampiran bukti). Kode `TRX/{YYYY}/{MM}/{0001}` via `NumberSequenceService`, `is_system=false`. Edit manual boleh dengan activity log nilai lama/baru; tidak ada hapus fisik — pembatalan hanya **void** wajib alasan (`voided_at/by/reason`; semua agregat memakai scope `notVoided()`). Transaksi `is_system` hanya bisa dilihat; koreksi lewat modul sumbernya (service menolak edit/void dan policy 403).
- **Bukti & lampiran:** multi-file JPG/PNG/PDF ≤ 2 MB per file, maksimal 5 file per transaksi, nama di-randomize, ekstensi dari deteksi MIME `finfo`, disimpan di disk **private** (`storage/app/private`). Tambah/hapus lampiran hanya pada transaksi manual yang belum void; hapus lampiran dicatat di activity log. Akses file lewat controller berizin (`transaction.view` atau `payment.manage`), bukan URL publik; pengurus/admin/gudang → 403. Gambar tampil sebagai thumbnail inline, PDF dibuka di tab baru, tersedia unduh. Transaksi otomatis pembayaran/deposit/refund menampilkan bukti terkait dengan path yang sama tanpa menggandakan berkas. Bila `finance.require_proof_expense=1`, pengeluaran manual wajib memiliki minimal satu lampiran (form membuat/mengubah maupun tidak boleh menghapus lampiran terakhir); default 0, dan daftar transaksi menampilkan badge "Tanpa bukti" untuk pengeluaran manual non-void tanpa lampiran.
- **Daftar transaksi:** filter periode, akun, kategori, tipe, sumber (manual/sistem), cari kode/deskripsi, paginasi, eager loading tanpa N+1; total footer (pemasukan, pengeluaran, selisih) untuk hasil filter (di SQL, non-void, tanpa transfer).
- **Transfer antar akun:** satu baris `transactions` `type=transfer` dengan `cash_account_id` (asal) dan `transfer_account_id` (tujuan); asal ≠ tujuan, nominal > 0, `finance_category_id` nullable; mengurangi saldo asal dan menambah saldo tujuan; tidak dihitung sebagai pemasukan/pengeluaran di kartu, grafik, maupun laba; void dengan alasan.
- **Saldo negatif:** kecuali `finance.allow_negative_balance=1`, pengeluaran manual, transfer (akun asal), refund pembatalan sewa, deposit `refunded`, void transaksi/pembayaran bertipe income, dan void transfer (akun tujuan) ditolak bila membuat saldo akun < 0. Pengecekan dilakukan di dalam `DB::transaction` dengan `lockForUpdate()` pada baris `cash_accounts` yang terlibat urut `id` naik sebelum menghitung saldo.
- **Penguncian periode:** bila `finance.locked_until` terisi, semua aksi finansial bertanggal pada/sebelum tanggal itu ditolak (tambah/edit/void transaksi manual, pembayaran baru, void pembayaran, refund pembatalan, deposit). Edit transaksi manual mengecek tanggal LAMA dan tanggal BARU; void dicek terhadap tanggal asli transaksi/pembayaran; refund dicek terhadap `refunded_at`; deposit dicek terhadap `moved_at`. Halaman **Pengaturan Keuangan** (`finance.locked_until`, `finance.allow_negative_balance`, `finance.require_proof_expense`) hanya untuk owner dengan `settings.manage`.
- **Dashboard Keuangan** (`finance.dashboard.view`; bisa dilihat `pengurus`):
  - Kartu (definisi angka di Bagian 5.5): **Saldo Kas** total + rincian per akun aktif (nama dan saldo), **Pemasukan**, **Pengeluaran**, **Laba Bersih**, **Piutang** (+ jumlah/total invoice jatuh tempo), **Deposit Ditahan**, **Kewajiban V** (0 pada Fase 5, via `ShareLiabilityProvider`, keterangan "aktif di Fase 6"), **Saldo Bersih Kas Umum** = Saldo Kas − Kewajiban V − Deposit Ditahan.
  - Filter periode: bulan ini (default), bulan lalu, tahun ini, rentang kustom. Kartu Pemasukan/Pengeluaran/Laba dan donut mengikuti periode; Saldo Kas dan Piutang adalah posisi saat ini.
  - Grafik garis pemasukan vs pengeluaran 12 bulan terakhir; grafik donat pengeluaran per kategori (periode terpilih). Chart.js versi 4.6.3 dipasang lewat npm, di-bundle Vite tanpa CDN, dan dimuat dinamis hanya di halaman dashboard keuangan; tersedia tabel ringkas sebagai alternatif teks/aksesibilitas bila JS gagal.
  - Tabel: transaksi terbaru (10, hanya bila punya `transaction.view`), invoice jatuh tempo (hanya bila `invoice.view`; `due_date < hari ini`, sewa non-cancelled), sewa yang harus kembali (`picked_up`, `end_date <= hari ini + 7`, hanya bila `rental.view`).
  - Privasi `pengurus`: hanya agregat (kartu, grafik, jumlah invoice jatuh tempo dan totalnya). Dilarang tampil tabel transaksi, nama pelanggan, nomor rekening, lampiran, deskripsi transaksi, kode sewa, kode TRX, atau nomor invoice; query/DTO khusus dan tes memastikan HTML/JSON bersih.
  - Seluruh query agregat memakai SQL (`SUM`/`GROUP BY`, kompatibel MySQL 5.7 dan MariaDB 10.4) tanpa memuat ribuan model dan tanpa N+1.
  - Contoh data demo/tes: pembayaran `applied` dari deposit menambah Pemasukan tanpa mengubah Saldo Kas; sewa cancelled tidak dihitung Piutang; Saldo Bersih = Saldo Kas − Kewajiban V − Deposit Ditahan.
- **Laporan:** arus kas, laba rugi sederhana, rekap per kategori, rekap pembayaran, **rekap V per pengurus**. Export PDF & Excel/CSV (Fase 7).
- **Hak akses:** `finance.dashboard.view` (owner, keuangan, pengurus); `transaction.view/manage` (owner, keuangan); `cashaccount.manage` (owner, keuangan); pengaturan keuangan owner; `admin_operasional` dan `staf_gudang` tidak memiliki akses keuangan. Policy `TransactionPolicy` dan `CashAccountPolicy` dipakai; route memakai permission; sidebar Keuangan mengaktifkan menu sesuai izin.

### 8.7 Perhitungan V (Bagi Hasil Pengurus)
| Halaman | Akses | Isi |
|---|---|---|
| **V Saya** | `share.view.own` | Ringkasan: Total estimasi, Total confirmed (siap cair), Total sudah dibayar; tabel rincian per sewa (kode, tanggal, peran, dasar, persen, nominal, status); riwayat pencairan; filter periode; export PDF slip |
| **Rekap V Semua Pengurus** | `share.view.all` | Matriks pengurus × periode, drill-down per pengurus & per sewa |
| **Pencairan (Payout)** | `payout.manage` | Buat payout, pilih earning, pilih akun kas, unggah bukti, cetak **slip/bukti pembayaran V** |
| **Pengaturan Persentase** | `share.settings.manage` | Ubah 30/20/50 + kebijakan 5.6; riwayat perubahan di log |
| **Data Pengurus** | `member.manage` | CRUD pengurus + hubungkan ke akun user + data rekening |

Detail sewa menampilkan breakdown: Dasar → Referrer (nama, Rp) → Penyiap (nama, Rp) → Kas Umum (Rp).

### 8.8 Pengaturan
Profil usaha, logo, tanda tangan, rekening, nomor WhatsApp, user, role & permission, pengaturan sewa/bagi hasil (5.6), konten landing (testimoni, FAQ, galeri).

---

## 9. Routing (Garis Besar)

```
routes/web.php        -> publik (/, /penyewaan, /penyewaan/{slug}, POST /ajuan-sewa, /sitemap.xml)
routes/api.php        -> GET /api/products/{slug}/availability  (throttle:60,1, hanya data agregat)
routes/admin.php      -> prefix admin, name admin., middleware [auth, active.user]
   (dimuat dari bootstrap/app.php)
routes/auth.php       -> Breeze (registrasi publik DIMATIKAN; user dibuat oleh owner)
```
Semua route admin dibungkus `->middleware('permission:...')` sesuai 3.2. Gunakan **Policy** untuk akses per-record (mis. `MemberEarningPolicy`).

---

## 10. Struktur Kode

```
app/
 ├─ Enums/               RentalStatus, InvoiceStatus, ShareStatus, TransactionType, ...
 ├─ Models/
 ├─ Services/            (SEMUA logika bisnis di sini; controller tipis)
 │   ├─ AvailabilityService.php
 │   ├─ RentalService.php          buat/ubah sewa, hitung total, transisi status (transaksional)
 │   ├─ InvoiceService.php         nomor, PDF
 │   ├─ PaymentService.php         bayar -> kwitansi -> transaksi income
 │   ├─ FinanceService.php         saldo, dashboard, laporan
 │   ├─ ProfitShareService.php     hitung/konfirmasi/void V
 │   ├─ PayoutService.php          pencairan V -> transaksi expense
 │   └─ NumberSequenceService.php
 ├─ Http/Controllers/{Web,Admin,Api}
 ├─ Http/Requests/       FormRequest untuk semua input
 ├─ Policies/
 ├─ Helpers/             terbilang.php, rupiah.php
database/{migrations,seeders,factories}
resources/views/{landing,admin,pdf,components}
tests/{Unit,Feature}
```

**Aturan kode:** controller ≤ ~30 baris per method; validasi lewat FormRequest; operasi multi-tabel wajib `DB::transaction`; hindari N+1 (`with()`); gunakan `Enum`; tidak ada logika bisnis di Blade.

---

## 11. Keamanan & Kualitas

- `APP_DEBUG=false`, `APP_ENV=production` di server; `.env`, `storage/`, `vendor/`, dan folder inti lain **tidak boleh bisa diakses via URL** (diblok lewat `.htaccess` root, lihat 12.1).
- Berkas bukti (transaksi, pembayaran, payout) di disk **private** (`storage/app/private`), tidak bisa diakses langsung via URL.
- Validasi upload: mime & ekstensi whitelist, ukuran ≤ 2 MB, nama file di-*randomize*.
- Rate limit login (Breeze) dan form publik. Password min. 10 karakter. Registrasi publik off.
- Audit log untuk aksi sensitif (5 aksi di 4.6).
- Enkripsi `id_card_no`. Backup: sediakan artisan command `backup:db` (mysqldump via PHP/`mysqli` fallback) yang dijadwalkan harian lewat cron, simpan di `storage/app/backups` (tidak publik), simpan 14 hari. Ingatkan juga backup via cPanel.
- Header keamanan dasar lewat `.htaccess` (X-Frame-Options, X-Content-Type-Options), paksa HTTPS.

---

## 12. Panduan Deployment Rumahweb (cPanel)

### 12.1 Struktur di server (1 project Laravel standar)
Project di-upload **utuh seperti struktur Laravel biasa** (app/, bootstrap/, config/, public/, resources/, routes/, storage/, vendor/, .env, artisan). **Dilarang** memindah isi `public/` atau mengubah `public/index.php`.

**Opsi A (disarankan): ubah Document Root lewat cPanel**
Di cPanel → *Domains* / *Subdomains*, set Document Root domain ke folder `.../public`. Tidak perlu trik tambahan.

**Opsi B (jika Document Root tidak bisa diubah):** project ditaruh di `public_html/`, dan sediakan 2 file `.htaccess`.

`/.htaccess` (root project) — arahkan semua request ke `public/` dan blokir berkas sensitif:
```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{HTTPS} !=on
    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]

    # Blokir berkas/folder sensitif
    RewriteRule ^(\.env|\.git|composer\.(json|lock)|artisan|package(-lock)?\.json|vite\.config\.js)$ - [F,L]
    RewriteRule ^(app|bootstrap|config|database|resources|routes|storage|tests|vendor)(/|$) - [F,L]

    # Teruskan ke public/
    RewriteCond %{REQUEST_URI} !^/public/
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
```
`public/.htaccess` tetap bawaan Laravel.

Catatan: `APP_URL` diisi domain utama; `public_path()` otomatis benar karena struktur tidak diubah.

### 12.2 Penyimpanan file (tanpa symlink)
Di `config/filesystems.php`:
```php
'public_uploads' => ['driver'=>'local','root'=>public_path('uploads'),'url'=>env('APP_URL').'/uploads','visibility'=>'public'],
'private'        => ['driver'=>'local','root'=>storage_path('app/private')],
```
Gambar katalog → `public_uploads`; bukti transaksi/pembayaran → `private`.

### 12.3 Database
Buat DB & user lewat cPanel "MySQL® Databases", impor/migrasi. Set kredensial di `.env`. Charset `utf8mb4`, collation `utf8mb4_unicode_ci`. **Perhatikan batas panjang index**: set `Schema::defaultStringLength(191)` di `AppServiceProvider` bila MariaDB lama.

### 12.4 Cron
- `schedule:run` setiap menit (lihat Bagian 2). Jadwal: update invoice jatuh tempo, pengingat sewa H-1/terlambat (in-app), backup harian, bersihkan cache kalender.

### 12.5 Tanpa SSH
Sediakan **fallback setup** ketika `php artisan` tidak bisa dijalankan:
- Jalankan `php artisan migrate --seed`, `config:cache`, `route:cache`, `view:cache` **di lokal** terhadap DB produksi (jika remote MySQL diizinkan), **atau** impor file `.sql` hasil ekspor lokal lewat phpMyAdmin.
- Opsi lain: route setup sekali pakai `/setup/{token}` (token dari `.env`, otomatis nonaktif setelah dipakai/dihapus) untuk migrate & seed. **Hapus setelah selesai.**

### 12.6 Checklist rilis
1. `composer install --no-dev -o` & `npm run build` di lokal.
2. Zip & upload (File Manager/FTP), ekstrak sesuai 12.1.
3. Set `.env` produksi, `APP_KEY`, kredensial DB, `APP_URL`, `FILESYSTEM_DISK`.
4. Set PHP version & aktifkan ekstensi di cPanel.
5. Permission: `storage/` & `bootstrap/cache/` writable (755/775).
6. Migrasi + seed (role, permission, kategori keuangan, akun owner awal, settings default).
7. Pasang cron, uji PDF (font DomPDF), uji upload, uji kalender.
8. Ganti password akun owner awal, matikan `/setup`.

---

## 13. Seeder Wajib

- Role & permission (3.1–3.3), akun `owner` awal (email & password dari `.env`, **wajib diganti**).
- `finance_categories` sistem, `cash_accounts` contoh (Kas Tunai, Bank).
- `settings` default (5.6).
- Data demo (opsional, hanya di lokal via `DemoSeeder`): 3 kategori, 10 produk, 5 pengurus, 6 sewa berbagai status.

---

## 14. Pengujian (Wajib Lulus Sebelum Rilis)

**Unit/Feature test minimal:**
1. `ProfitShareService`: contoh 5.7, pembulatan, banyak penyiap, merangkap peran, tanpa referrer, denda ke kas, snapshot persen tidak berubah setelah `confirmed`, `void` saat batal.
2. `AvailabilityService`: irisan tanggal, buffer, status `returned` tak mengunci, stok per varian, tidak oversell saat 2 request bersamaan.
3. Pembayaran: tidak boleh melebihi sisa tagihan; cicilan; kwitansi & transaksi income terbentuk; void pembayaran.
4. Payout: earning `paid` terkait transaksi expense; saldo kas berkurang; tidak bisa mencairkan earning milik orang lain / yang belum `confirmed`.
5. **Otorisasi:** `pengurus` tidak bisa membuka `/admin/rentals/create`, tidak melihat data sensitif pelanggan, tidak bisa membuka V pengurus lain (harus 403); landing hanya mengeluarkan data agregat.
6. Penomoran unik (tidak duplikat saat paralel).
7. Dashboard: angka kewajiban V & saldo bersih cocok dengan data uji.

---

## 15. Fase Pengerjaan & Kriteria Selesai (Definition of Done)

| Fase | Pekerjaan | Selesai bila |
|---|---|---|
| 1 | Setup Laravel, Breeze, Spatie, migrasi **seluruh** tabel, seeder, layout admin & landing | `migrate --seed` sukses di MySQL **dan MariaDB**; login & RBAC berjalan |
| 2 | Katalog (admin) + landing page lengkap + endpoint & kalender ketersediaan + form ajuan | Pengunjung bisa lihat katalog, kalender akurat, ajuan tersimpan |
| 3 | Pelanggan, penyewaan, pengembalian, denda, konversi ajuan, **penentuan referrer/penyiap** | Alur status penuh berjalan, tanpa oversell |
| 4 | Invoice, pembayaran, kwitansi PDF, terbilang, transaksi otomatis | PDF benar; pembayaran masuk keuangan otomatis |
| 5 | Keuangan: akun kas, transaksi + bukti, kategori, **dashboard keuangan** | Angka dashboard cocok dengan data; pengurus dapat melihat |
| 6 | **Modul V**: hitung, V Saya, rekap, payout, slip, pengaturan persen | Semua tes 5.7 & 14 lulus |
| 7 | Laporan & export, audit log, backup command, hardening, **uji deploy ke Rumahweb** | Checklist 12.6 lengkap; semua tes lulus |

**Aturan eksekusi untuk agent:**
- Kerjakan **berurutan per fase**; commit per fitur; jangan loncat fase.
- Setiap fase akhiri dengan: menjalankan tes, ringkasan perubahan, dan daftar hal yang perlu dikonfirmasi.
- **Jangan menambah fitur di luar dokumen ini** (lihat Bagian 16) tanpa persetujuan.
- Bila ada keputusan ambigu, pilih opsi paling sederhana yang **konfigurabel lewat `settings`** dan catat di `DECISIONS.md`.
- Bahasa label, pesan validasi, dan PDF: **Bahasa Indonesia**. Format tanggal `dd MMM yyyy`, angka `Rp 1.250.000`.

---

## 16. Di Luar Cakupan (Out of Scope)

Pembayaran online/payment gateway, aplikasi mobile native, integrasi WhatsApp API otomatis (cukup tautan `wa.me`), multi-cabang, multi-bahasa, e-commerce keranjang belanja, integrasi akuntansi pihak ketiga, pelacakan GPS pengiriman.

---

## 17. Daftar Asumsi yang Perlu Dikonfirmasi Pemilik

1. **Arti "V"** = nilai bagi hasil (Rp) per pengurus. Jika berbeda, sesuaikan label/definisi.
2. Dasar bagi hasil = `subtotal − diskon` (**tanpa** deposit & denda); denda 100% ke Kas Umum.
3. V baru **cair/dikonfirmasi** setelah sewa `completed` **dan** lunas (bukan saat DP).
4. Tanpa referrer / tanpa penyiap → porsinya jatuh ke Kas Umum.
5. Beberapa penyiap dalam satu sewa → dibagi sama rata (atau sesuai bobot).
6. Minimal DP 30%; buffer default 0 hari sesudah batas kembali, dengan lead kirim H-4 dan batas kembali H+2 setelah acara.
7. Tarif denda per produk (`late_fee_per_day`) per hari per unit.
8. Pengurus boleh melihat dashboard keuangan agregat, namun **tidak** melihat detail transaksi.