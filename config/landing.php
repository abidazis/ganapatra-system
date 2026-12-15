<?php

/*
|--------------------------------------------------------------------------
| Konten Landing Page
|--------------------------------------------------------------------------
|
| Nilai default di sini dapat ditimpa lewat tabel settings dengan key
| berawalan `landing.` (mis. landing.hero_title, landing.testimonials,
| landing.faq, landing.gallery, landing.map_embed_url).
| Editor konten landing dari panel admin baru tersedia setelah halaman
| Pengaturan (Fase 7). Lihat DECISIONS.md.
|
*/

return [
    'meta' => [
        'home_title' => 'Ganapatra — Sewa Kostum, Seragam & Atribut Paskibra',
        'home_description' => 'Ganapatra menyewakan kostum, seragam, dan atribut paskibra untuk sekolah, instansi, dan komunitas. Cek ketersediaan dan ajukan sewa dengan mudah.',
    ],

    'hero' => [
        'badge' => 'Penyewaan Atribut Paskibra',
        'title' => 'Tampil rapi, siap upacara, tanpa repot menyiapkan sendiri.',
        'subtitle' => 'Ganapatra menyediakan kostum, seragam, dan atribut paskibra lengkap untuk sekolah, instansi, dan komunitas. Ajukan sewa, cek ketersediaan, dan konfirmasi langsung dengan tim kami.',
        'highlights' => [
            'Harga harian jelas',
            'Stok terawat',
            'Konfirmasi cepat',
        ],
    ],

    'services' => [
        [
            'type' => 'kostum',
            'category_slug' => 'kostum',
            'title' => 'Kostum',
            'description' => 'Kostum paskibra, tari, dan drumband dengan aksesori pendukung.',
            'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
        ],
        [
            'type' => 'seragam',
            'category_slug' => 'seragam',
            'title' => 'Seragam',
            'description' => 'Seragam sekolah, pramuka, PDH, dan batik untuk berbagai kegiatan.',
            'icon' => 'M9 3v18m6-18v18M3 8h18M3 16h18',
        ],
        [
            'type' => 'atribut_paskibra',
            'category_slug' => 'atribut-paskibra',
            'title' => 'Atribut Paskibra',
            'description' => 'Paket atribut, topi, tali, dan kelengkapan upacara lainnya.',
            'icon' => 'M12 15a6 6 0 100-12 6 6 0 000 12zM8.21 13.89L7 23l5-3 5 3-1.21-9.12',
        ],
    ],

    'about' => [
        'eyebrow' => 'Tentang Ganapatra',
        'title' => 'Mitra penyewaan atribut untuk sekolah, instansi, dan komunitas.',
        'body' => 'Ganapatra adalah organisasi manajemen yang fokus menyewakan kostum, seragam, dan atribut paskibra. Kami menjaga kualitas setiap atribut melalui pengecekan dan perawatan rutin, sehingga Anda bisa tampil percaya diri di hari acara.',
        'points' => [
            [
                'title' => 'Stok lengkap & terawat',
                'description' => 'Setiap atribut diperiksa sebelum diserahkan dan setelah dikembalikan.',
            ],
            [
                'title' => 'Harga transparan',
                'description' => 'Tarif harian, deposit, dan ketentuan denda disampaikan sejak awal.',
            ],
            [
                'title' => 'Konfirmasi cepat',
                'description' => 'Ajukan sewa lewat situs atau WhatsApp, tim kami segera menindaklanjuti.',
            ],
        ],
    ],

    'steps' => [
        ['step' => '01', 'title' => 'Pilih layanan', 'description' => 'Tentukan kategori dan item yang dibutuhkan.'],
        ['step' => '02', 'title' => 'Cek jadwal', 'description' => 'Konfirmasi ketersediaan untuk tanggal acara di kalender.'],
        ['step' => '03', 'title' => 'Ajukan sewa', 'description' => 'Isi data penyewa dan tunggu konfirmasi tim.'],
        ['step' => '04', 'title' => 'Ambil & kembali', 'description' => 'Ambil sesuai jadwal, kembalikan dalam kondisi baik.'],
    ],

    'testimonials' => [
        [
            'name' => 'Ibu Ratna',
            'role' => 'Pembina Paskibra SMA',
            'quote' => 'Atribut lengkap dan rapi. Tim Ganapatra membantu pengecekan ukuran untuk seluruh anggota tim.',
        ],
        [
            'name' => 'Pak Hendra',
            'role' => 'Panitia Upacara Kecamatan',
            'quote' => 'Proses sewa jelas, dari pengecekan jadwal sampai pengembalian. Sangat membantu.',
        ],
        [
            'name' => 'Dinas Pendidikan',
            'role' => 'Penyelenggara Kegiatan',
            'quote' => 'Seragam dan kostum selalu dalam kondisi bersih dan siap pakai.',
        ],
    ],

    'faq' => [
        [
            'question' => 'Bagaimana cara mengajukan sewa?',
            'answer' => 'Pilih produk di halaman katalog, cek ketersediaan tanggal, lalu isi formulir ajuan sewa. Tim kami akan menghubungi Anda untuk konfirmasi.',
        ],
        [
            'question' => 'Apakah bisa menyewa untuk banyak orang?',
            'answer' => 'Bisa. Tuliskan kebutuhan jumlah dan ukuran pada catatan formulir ajuan atau hubungi kami via WhatsApp.',
        ],
        [
            'question' => 'Berapa lama masa sewa dihitung?',
            'answer' => 'Masa sewa dihitung per hari berdasarkan tanggal mulai dan tanggal selesai yang dipilih.',
        ],
        [
            'question' => 'Apakah ada deposit?',
            'answer' => 'Ya, deposit uang jaminan tercantum pada halaman produk dan dikembalikan setelah atribut dikembalikan dalam kondisi baik.',
        ],
    ],

    'gallery' => [
        ['title' => 'Kostum Paskibra', 'subtitle' => 'Kostum upacara lengkap dengan aksesori.'],
        ['title' => 'Seragam Sekolah', 'subtitle' => 'Seragam pramuka, PDH, dan batik.'],
        ['title' => 'Atribut Paskibra', 'subtitle' => 'Topi, tali, lencana, dan kelengkapan upacara.'],
    ],

    'map_embed_url' => null,
];
