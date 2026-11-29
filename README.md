# codevas — Portfolio CMS

Website portfolio dinamis untuk brand **codevas**: bilingual (ID/EN), light/dark mode, responsive, dengan admin panel custom dan **page builder per-section**, ditambah **sistem bisnis** (CRM → project klien → portal klien → Google Sheets) dalam satu aplikasi & satu database.

Laravel 13 · PHP 8.4 · MySQL/MariaDB (atau SQLite untuk development) · Blade + Tailwind CSS v4 + Alpine.js (situs & CMS) · Inertia + Vue 3 (back-office `/app` & portal klien `/portal`) · Laravel Reverb

---

## Menjalankan di lokal

```bash
composer install
npm install
cp .env.example .env        # lalu sesuaikan DB_* dan ADMIN_*
php artisan key:generate
php artisan migrate --seed  # membuat admin, pengaturan, dan konten contoh
npm run build               # atau `npm run dev` saat mengedit tampilan
php artisan serve
```

Jalankan juga server WebSocket dan queue worker di terminal lain (atau semuanya sekaligus dengan `composer run dev`):

```bash
php artisan reverb:start      # realtime
php artisan queue:work        # email notifikasi & sinkron Google Sheets
```

- Situs: http://127.0.0.1:8000 → otomatis ke `/id` atau `/en`
- Back-office (bisnis + CMS website + live chat): http://127.0.0.1:8000/app — login di http://127.0.0.1:8000/admin/login
  CMS website ada di **/app/cms** (URL lama `/admin/...` otomatis dialihkan).
- Portal klien: http://127.0.0.1:8000/portal (klien masuk lewat link undangan di email)

Login admin memakai `ADMIN_EMAIL` dan `ADMIN_PASSWORD` dari `.env`. Jika `ADMIN_PASSWORD` kosong, password acak ditampilkan sekali saat seeding.

### Memakai MySQL / MariaDB

Di `.env`:

```env
DB_CONNECTION=mysql      # atau mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=codevas
DB_USERNAME=root
DB_PASSWORD=
```

Buat database `codevas` (utf8mb4), lalu jalankan `php artisan migrate --seed`.

### Logo

Taruh file logo di **`public/images/logo_codevas.png`**. Opsional: `public/images/logo_codevas_dark.png` untuk mode gelap.
Selama file belum ada, header menampilkan wordmark teks. Logo juga bisa di-upload dari **Admin → Pengaturan → Umum**, dan upload ini lebih diutamakan daripada file.

---

## Cara kerja section (dinamis)

Dikelola dari **/app/cms → Halaman & section**: tambah section dari katalog, seret untuk mengurutkan, sembunyikan/duplikat, lalu edit konten per bahasa dengan **pratinjau langsung** (desktop/mobile) sebelum disimpan.

Setiap halaman berisi daftar **section**. Setiap section punya:

| Bagian | Isi |
|---|---|
| `type` | hero, about, services, projects, stats, testimonials, founders, cta, contact, text |
| `variant` | gaya tata letak (mis. About: *Split* / *Tengah*; Testimonial: *Grid* / *Spotlight*) |
| `content` | isi section (multi-bahasa), divalidasi dari schema |
| `settings` | style preset: latar (default/abu/brand/gelap/gambar), jarak, lebar, perataan, animasi, anchor, perangkat |

Semua section memakai **design token** yang sama (warna, font, radius dari *Pengaturan → Tema*), sehingga variant apa pun tetap konsisten.

### Menambah tipe section baru

1. Buat class di `app/Sections/NamaSection.php` yang meng-extend `SectionType`. Isi `key()`, `name()`, `fields()`, dan opsional `variants()`, `defaults()`, `data()`.
2. Buat view `resources/views/sections/{key}/default.blade.php`, plus file per variant.
3. Daftarkan class di `config/codevas.php` → `sections`.

Form admin (Vue, `resources/js/inertia/components/schema`), validasi, sanitasi, dan dukungan dua bahasa dibuat otomatis dari `fields()` — skema yang sama dipakai server (`Field::rules/normalize`) dan browser (`Field::toSchema`).

### Struktur penting

```
app/Sections/            Tipe section + SectionSettings (preset style)
app/Support/Fields/      Field schema (validasi, normalisasi, render admin, resolve bahasa)
app/Services/            Settings, SectionRenderer, ImageService
app/Admin/Forms/         Schema form Projects / Testimonial / Founder / Page
resources/views/sections Tampilan tiap section & variant
resources/js/inertia     Back-office (bisnis, CMS, chat) & portal klien — Inertia + Vue
resources/views/admin    Hanya halaman login & pratinjau section
lang/{id,en}/site.php    Teks UI publik
```

---

## Realtime & Live Chat

Memakai **Laravel Reverb** (WebSocket, self-hosted).

| Fitur | Cara kerja |
|---|---|
| **Live chat** | Widget di pojok kanan bawah. Pengunjung cukup isi nama + email (tanpa login). Riwayat tersimpan di browser lewat token rahasia. Mendukung indikator mengetik, status dibaca (✓✓), lampiran gambar/PDF (maks 10 MB, disimpan privat). |
| **Inbox admin** | *Admin → Live Chat*: pesan masuk realtime, notifikasi suara & browser, tutup/buka/hapus percakapan, status pengunjung (sedang di situs atau tidak). |
| **Email** | Admin offline → email ke alamat di *Pengaturan → Kontak*. Pengunjung sudah pergi → balasan admin dikirim ke email mereka + link untuk melanjutkan chat. Maks 1 email per percakapan tiap 10 menit. |
| **Konten live** | Saat admin menyimpan halaman/section/project/testimoni/founder/pengaturan, halaman pengunjung yang sedang terbuka memperbarui bagian yang berubah saja, tanpa reload dan tanpa mengganggu form yang sedang diisi. |
| **Admin live** | Badge pesan/chat, dashboard, dan daftar data ikut terupdate. Topbar menampilkan jumlah pengunjung online. |

Pengaturan teks widget (judul, sambutan, pesan offline) dan notifikasi email ada di *Admin → Pengaturan → Live Chat*.

Jika server Reverb mati, situs **tetap berjalan normal**: menyimpan konten dan mengirim chat tetap berhasil, dan widget/inbox otomatis beralih ke pembaruan berkala (polling).

---

## Sistem bisnis: CRM, project & portal klien

| Bagian | Isi |
|---|---|
| **Pipeline (CRM)** | Lead otomatis dibuat dari live chat & form kontak (atau ditambah manual). Kanban: Lead baru → Dihubungi → Proposal → Negosiasi → Deal / Batal. Bisa digeser (drag & drop) di desktop, pakai dropdown di mobile. |
| **Deal** | Tombol *Deal* di lead membuat **klien + project** (kode `CDV-YYMM-NNN`, tahapan standar opsional) dan mengirim email undangan ke klien, termasuk saat klien sedang online. |
| **Project** | Tahapan (berbobot) & pekerjaan, progress otomatis atau manual, permintaan/revisi dengan diskusi, file (privat, link bertanda tangan), kabar ke klien, link Trello, riwayat lengkap (audit trail). |
| **Portal klien** | Klien membuat password dari link undangan (berlaku 7 hari), login dengan "Ingat saya", lalu melihat progress, tahapan, kabar, file, dan riwayat. Klien juga bisa mengajukan permintaan, mengunggah file, dan menyetujui tahapan. Bahasa portal & email mengikuti pilihan klien (ID/EN). Nilai kontrak tidak pernah tampil di portal. |
| **Email** | Klien: undangan, kabar baru, status berubah, tahapan perlu persetujuan, permintaan dibalas/selesai. Tim: permintaan, komentar, dan persetujuan dari klien. Semua email lewat queue. |
| **Realtime** | Perubahan di back-office langsung tampil di portal klien yang sedang terbuka, dan sebaliknya, tanpa reload. |
| **Tim** | *Pengaturan → Tim*: tambah founder/admin/staf, nonaktifkan akses tanpa menghapus riwayat. Hak akses per peran (dicek di server, menu menyesuaikan): **Founder** — semua, termasuk bagi hasil & kelola tim. **Admin** — semua kecuali bagi hasil & kelola tim (termasuk keuangan, pembukuan, pengaturan tagihan & integrasi). **Staf** — CRM, project, ulasan klien, CMS & live chat; tanpa data keuangan (invoice/penawaran di project & klien juga disembunyikan). Selalu tersisa minimal satu founder aktif. |

### Penawaran, invoice & pembayaran

| Bagian | Isi |
|---|---|
| **Penawaran** | Dibuat untuk lead atau klien (item, diskon, PPN opsional), dikirim ke email dengan PDF terlampir. Penerima membuka link (tanpa login) lalu **menerima** (dengan nama sebagai persetujuan) atau **menolak**. Tim melihat status "dibuka" & tanggapan secara realtime. Penawaran yang lewat masa berlaku otomatis kedaluwarsa. Saat lead di-*Deal*, penawarannya ikut pindah ke klien & project, dan nilai kontrak diisi dari penawaran yang diterima. |
| **Invoice** | Draf → **Terbitkan** (nomor `INV-YYMM-NNN` tanpa celah, email + PDF ke klien, muncul di portal). Bisa dibuat dari penawaran, manual, atau **termin** dari tab *Keuangan* project (mis. DP 50% + pelunasan 50%; pembulatan masuk ke termin terakhir). Invoice yang sudah ada pembayaran dikunci (hanya jatuh tempo & catatan yang bisa diubah); invoice terbit tidak dihapus, tetapi **dibatalkan (void)**. |
| **Pembayaran manual** | Rekening bank, e-wallet & QRIS diatur di *Pengaturan → Tagihan & pajak* dan tampil di invoice. Klien menekan **"Saya sudah bayar"** di portal lalu mengunggah bukti transfer (privat). Tim memverifikasi (bisa mencatat **PPh 23** yang dipotong klien) atau menolak dengan alasan. Setelah verifikasi, **kwitansi** (`KW-…`, lengkap dengan terbilang) dikirim otomatis. Tim juga bisa langsung mencatat pembayaran yang sudah dicek di mutasi. |
| **Pengingat** | Setiap pagi (`codevas:billing-daily`): penawaran kedaluwarsa ditandai, email pengingat H-3 sebelum jatuh tempo, lalu setiap 7 hari setelah lewat jatuh tempo (bisa dimatikan). |
| **Pajak** | PPh Final UMKM (default 0,5%) dicatat di pembukuan (fase berikutnya). PPh 23 dipilih per pembayaran. PPN nonaktif sampai usaha menjadi PKP. |

Semua dokumen (PDF, email, portal) mengikuti bahasa klien/penerima (ID/EN). Zona waktu aplikasi `Asia/Jakarta` (atur lewat `APP_TIMEZONE`).

### Pembukuan (double-entry) & pajak

| Bagian | Isi |
|---|---|
| **Jurnal otomatis** | Invoice terbit → Dr Piutang / Cr Pendapatan (+ Cr Utang PPN). Pembayaran terverifikasi → Dr Kas-Bank (+ Dr PPh dipotong klien) / Cr Piutang. Pengeluaran → Dr Beban / Cr Kas-Bank. Revisi, void, atau batal verifikasi dikoreksi dengan **jurnal pembalik**; jurnal tidak pernah diubah/dihapus (jejak audit lengkap). |
| **Bagan akun** | Akun standar usaha jasa dibuat otomatis oleh migrasi (kas, bank, e-wallet, piutang, PPh, utang pajak, modal, prive, pendapatan, beban). Setiap rekening di *Tagihan & pajak* otomatis punya akun kas sendiri (mis. "Bank BCA 7890"). |
| **Pengeluaran** | Kategori (akun beban), sumber dana (kas/bank), vendor, nota (privat), dan opsional ditandai ke project → laba per project. |
| **Jurnal manual** | Untuk modal awal, prive, saldo awal, dan penyesuaian. Wajib seimbang; bisa dibalik. |
| **Laporan** | Laba rugi (bisa per project), neraca, neraca saldo, buku besar per akun (saldo berjalan), laba per project; ekspor CSV untuk Excel/Google Sheets. |
| **PPh Final UMKM** | Per bulan: omzet (dasar kas — default — atau akrual), tarif 0,5%, opsi batas bebas Rp 500 juta/tahun untuk WP orang pribadi, potongan PPh Final oleh klien (Suket PP 55) mengurangi setoran. Tombol *Catat* (jurnal akhir bulan) dan *Setor* (tanggal, akun, NTPN). |
| **Kunci periode** | Setelah laporan bulanan final, kunci sampai tanggal tertentu. Jurnal manual ke periode terkunci ditolak; jurnal otomatis yang terlambat masuk ke hari pertama periode terbuka. |

Data lama (invoice/pembayaran sebelum modul pembukuan) bisa dijurnal ulang kapan saja dengan `php artisan codevas:ledger-sync` (aman dijalankan berulang).

### Bagi hasil founder

| Bagian | Isi |
|---|---|
| **Skema** | Siapa mendapat berapa persen (total wajib 100%). Bisa ada porsi "Kas perusahaan" (dana cadangan) yang tidak dicairkan. Skema bisa khusus per project, per bulan, atau keduanya; satu skema bisa dijadikan default. Mengubah skema tidak mengubah pembagian lama. |
| **Per project** | Usulan = uang yang sudah diterima untuk project (tanpa PPN) − beban project − estimasi PPh Final − yang sudah dibagi sebelumnya. Bisa dilakukan tiap kali termin cair tanpa dobel. |
| **Per bulan** | Usulan = laba bersih bulan itu − PPh Final yang belum dicatat − pembagian lain yang disetujui di bulan itu (termasuk per project, agar laba yang sama tidak dibagi dua kali). |
| **Alur** | Draf → **Setujui** (jurnal Dr Pembagian Laba / Cr Utang Bagi Hasil; tiap founder menerima email berisi bagiannya) → **Cairkan** per founder (Dr Utang Bagi Hasil / Cr Kas-Bank; email konfirmasi). Nominal boleh disesuaikan dengan alasan tertulis; ada peringatan bila melebihi kas tersedia. Pembatalan & pembatalan pencairan memakai jurnal pembalik. |

### Invoice berulang & ulasan klien

| Bagian | Isi |
|---|---|
| **Invoice berulang** | *Keuangan → Invoice berulang*: maintenance/retainer bulanan, per 3/6 bulan, atau tahunan. Setiap pagi invoice periode berikutnya terbit & terkirim otomatis (judul diberi periode, mis. "Maintenance website — Desember 2026"), atau dibuat sebagai draf untuk dicek dulu. Bila server sempat mati, periode yang terlewat diterbitkan susulan (maks. 12). Bisa dijeda, diberi tanggal akhir, atau diterbitkan sekarang. |
| **Ulasan klien → testimoni** | Saat status project menjadi *Selesai*, klien otomatis diminta memberi rating & ulasan di portal (email + pengingat sekali setelah 7 hari). Ulasan yang diizinkan klien bisa ditampilkan di website dengan satu klik (*Pengerjaan → Ulasan klien*) — langsung menjadi testimoni di CMS dalam kedua bahasa. |

### Google Sheets (opsional)

Setiap project bisa punya spreadsheet sendiri yang otomatis diperbarui (tab Ringkasan, Progress, Permintaan, Kabar, Riwayat, dalam bahasa klien) dan dibagikan ke klien via link (hanya-baca).

1. Di [Google Cloud Console](https://console.cloud.google.com/): buat project, aktifkan **Google Sheets API** dan **Google Drive API**.
2. Buat *OAuth consent screen* (External, tambahkan akun Google kamu sebagai test user / publish).
3. Buat *OAuth client ID* tipe **Web application**. Isi *Authorized redirect URI* dengan URL yang ditampilkan di *Back-office → Pengaturan → Integrasi*.
4. Tempel Client ID & Client Secret di halaman Integrasi (disimpan terenkripsi), lalu klik **Hubungkan**.

Izin yang diminta hanya `drive.file`, jadi aplikasi hanya bisa mengakses file yang dibuatnya sendiri. Sinkron berjalan di queue: jika Google bermasalah, situs tetap normal dan error dicatat di project (bisa dicoba ulang dengan tombol *Sinkron*). Spreadsheet yang terhapus akan dibuat ulang otomatis.

---

## Testing

```bash
php artisan test
```

Test mencakup live chat (alur pengunjung & admin, token, lampiran privat, status dibaca, email offline + cooldown, otorisasi WebSocket), broadcast perubahan konten, render semua section × variant × latar × bahasa, filter project, form kontak (validasi, honeypot, rate limit), keamanan (XSS, URL berbahaya, path upload), CRUD admin, page builder (tambah/edit/duplikat/urutkan/preview), pengaturan, upload, dan pembersihan file. Sistem bisnis: lead otomatis, kanban, deal & undangan, aktivasi & login klien, reset password, isolasi antar klien, progress & persetujuan, permintaan, file privat, email dalam bahasa klien, publikasi ke portfolio, nonaktif tim, dan sinkron Google Sheets (OAuth terenkripsi, pembuatan ulang sheet, akses dicabut). Keamanan (`SecurityTest`): hak akses per peran, founder terakhir, kebocoran data internal ke portal, channel realtime untuk akun nonaktif, URL berbahaya, header keamanan, dan pembatasan login. Error & Mode Developer (`ErrorReportingTest`, `PortalPolishTest`): kode referensi tanpa detail teknis, penyensoran data, pengelompokan error, cadangan saat database bermasalah, akses developer, link kedaluwarsa, pesan 404/429 di portal, dan terjemahan riwayat project.

---

## Error & Mode Developer

- **Error teknis tidak pernah ditampilkan ke pengguna.** Klien/pengunjung hanya melihat pesan ramah + **kode referensi** (mis. `ERR-2611-7KQ3P`) dengan tombol *Salin kode* dan *Kirim ke WhatsApp tim* (nomor dari *Pengaturan situs → Kontak*; kosong = tombol disembunyikan). Kode tetap tercatat di file log walau database sedang bermasalah.
- Error yang bisa dijelaskan (link kedaluwarsa, halaman tidak ditemukan, file terlalu besar, terlalu banyak request, aturan bisnis seperti "nominal melebihi tagihan") tampil sebagai pesan biasa tanpa kode dan **tidak** dicatat sebagai error.
- **Mode Developer** (`/app/developer`) hanya untuk anggota yang diberi *Akses developer* oleh founder di halaman *Tim*:
  - **Cari kode** dari pengguna → detail lengkap: pesan, lokasi kode, siapa (klien/tim), halaman, data yang dikirim (password & token disensor), dan stack trace. Status *Baru / Diselidiki / Selesai / Diabaikan* + catatan; error yang sudah *Selesai* lalu muncul lagi otomatis kembali *Baru*.
  - **Kesehatan sistem**: database, queue worker, cron, Reverb, email, ruang disk, batas upload PHP, konfigurasi production, sinkron Google Sheets.
  - **Job gagal** (email, Sheets) bisa dikirim ulang/dihapus, dan **log aplikasi** bisa difilter per level atau dicari per kode.
  - **Riwayat email**: setiap email (antre / terkirim / gagal + pesan error) dengan tombol *Kirim ulang*. Email berisi link rahasia (reset password, aktivasi, lanjutkan chat) tidak disimpan untuk dikirim ulang.
  - **Filter periode** global (Hari ini / Kemarin / 7 hari / 30 hari / Semua / pilih tanggal; default 7 hari, diingat browser) untuk Ringkasan (termasuk grafik error per hari), Error, Job gagal, Email, dan Log. *Cari kode*, kesehatan sistem, dan badge menu tidak terpengaruh periode; error terbuka di luar periode tetap diingatkan.
  - **Error JavaScript di browser** (portal, panel, situs publik) ikut tercatat otomatis, ditandai "(browser)".
  - **Lihat sebagai klien** (tombol di halaman klien): membuka portal persis seperti yang dilihat klien untuk troubleshooting. Hanya-baca (semua aksi diblokir), tanpa login sungguhan sebagai klien, berakhir otomatis 30 menit, dan setiap pemakaian tercatat di riwayat klien + log.
- Setiap kejadian disimpan lengkap; hanya bila satu jenis error melebihi 1.000 kejadian per jam (loop/serangan) kejadian berikutnya cukup dihitung & ditulis ke file log. URL yang disimpan/dikirim lewat WhatsApp disensor (signature, token, link rahasia).
- Developer mendapat notifikasi di panel untuk jenis error baru, plus email bila error itu dialami klien/pengunjung, termasuk jenis error lama yang baru pertama kali mengenai klien (maks. 1 email per jenis per hari, 10 per jam). Isi email hanya kode, area, jumlah kejadian, dan link — tanpa pesan error mentah.
- **Komponen mati**: bila queue worker, cron, atau Reverb mati > 15 menit, developer dikirimi email (langsung, tidak lewat queue) + banner di panel, lalu kabar saat pulih. Aktif otomatis di production (`COMPONENT_ALERTS`).
- Data error, job gagal, dan riwayat email disimpan **90 hari** (`ERROR_RETENTION_DAYS`). Di lokal, `ERROR_DEBUG_PAGE=true` (bersama `APP_DEBUG=true`) menampilkan halaman debug Laravel alih-alih halaman berkode.

---

## Backup, Audit log & Tempat sampah

- **Backup harian ke Google Drive** (*Pengaturan → Backup*, khusus founder):
  - Isi: database + file privat (bukti transfer, lampiran, file project) + file publik (gambar CMS).
  - Jadwal: setiap hari pukul 02.00 WIB, dikemas jadi 1 ZIP **terenkripsi AES-256** (`BACKUP_PASSWORD`).
  - Tujuan: folder `codevas-backup` di **akun Google khusus backup**, terpisah dari akun Google Sheets. Client ID/Secret-nya sama dengan yang ada di *Integrasi*.
  - Simpanan: 7 harian, 4 mingguan, 6 bulanan. Backup yang lebih lama dihapus otomatis dari Drive.
  - Setiap Minggu backup terbaru diunduh dan dicek utuh (checksum, dump database lengkap, jumlah file).
  - Tombol *Backup sekarang* / *Cek backup terbaru* dijalankan cron dalam ±1 menit.
  - Kalau backup atau pengecekan gagal, developer dapat email dan status Backup di *Kesehatan sistem* jadi merah.
  - Pemulihan **hanya lewat server**: `php artisan codevas:backup-restore latest`. Bisa juga dengan path file `.zip` atau ID backup, ditambah `--only=database|files`. Perintah ini minta konfirmasi ketik `PULIHKAN`, menyalin database saat ini ke `storage/app/backup-safety/` dulu, dan menjalankan mode maintenance selama proses.
  - Di server: pasang `mysql-client` (untuk `mysqldump`). Tanpa itu, dump dibuat lewat PHP dan tetap bisa dipulihkan.
  - Simpan `BACKUP_PASSWORD` dan `APP_KEY` di password manager.
- **Audit log** (*Pengaturan → Audit log*, khusus founder): siapa mengubah apa (nilai sebelum → sesudah), dari IP mana, kapan.
  - Yang dicatat:
    - rekening bank/QRIS dan pengaturan tagihan
    - invoice, penawaran, dan pembayaran
    - pengeluaran, jurnal manual, bagan akun, dan pajak
    - bagi hasil
    - tim, peran, dan akses developer
    - login tim (berhasil, gagal, diblokir)
    - "Lihat sebagai klien"
    - hapus/pulihkan data
    - backup
  - Perubahan **rekening pembayaran** langsung dikirim lewat email ke semua founder.
  - Password dan token tidak pernah dicatat.
  - Catatan tidak bisa diubah atau dihapus dari aplikasi. Setiap catatan terkunci **rantai hash** (HMAC dengan `APP_KEY`), dicek otomatis tiap hari pukul 05.00. Kalau ada yang mengubah langsung di database, founder & developer diberi tahu.
- **Tempat sampah** (*Pengaturan → Tempat sampah*, khusus founder):
  - Klien, project, dan lead yang dihapus bisa dipulihkan selama **30 hari**, lalu dihapus permanen otomatis (`codevas:empty-trash`).
  - File project dan invoice draf baru ikut terhapus saat dihapus permanen.
  - Aturan lama tetap berlaku: klien atau project yang punya invoice terbit tidak bisa dihapus.
- Log aplikasi dipecah **per hari** dan disimpan **30 hari** (`LOG_STACK=daily`, `LOG_DAILY_DAYS=30`).
- **Halaman legal**: `/{id|en}/privacy-policy` (Kebijakan Privasi) dan `/{id|en}/terms-of-service` (Syarat Layanan).
  - Dibuat otomatis saat `migrate` sebagai halaman CMS biasa (section *Teks bebas*, dua bahasa), jadi isinya bisa diedit di *Halaman & section*.
  - Tautannya ada di footer.
  - Kebijakan Privasi sudah memuat pernyataan *Google API Services User Data Policy / Limited Use* yang dibutuhkan layar izin Google OAuth.
  - Isinya template umum, jadi tinjau bersama tim (dan konsultan hukum bila perlu) sebelum dipakai resmi.

---

## Catatan untuk server (VPS)

- PHP **8.4.1+** (8.4.0 diblok oleh patch keamanan beberapa dependensi) dengan ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd` (dengan dukungan **JPEG & WebP** agar versi gambar responsif dibuat otomatis), `zip`, `curl`.
- Upload file project hingga 50 MB: set `upload_max_filesize = 50M` dan `post_max_size = 55M` di `php.ini`, serta `client_max_body_size 55m;` di Nginx.
- Web root diarahkan ke folder `public/`.
- Folder `storage/`, `bootstrap/cache/`, dan **`public/uploads/`** harus bisa ditulis oleh web server.
- Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domain-kamu`, dan `ADMIN_PASSWORD` yang kuat **sebelum** seeding.
- Deploy: `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan optimize`. Perintah `optimize` juga menyegarkan cache HTML situs (`codevas:refresh-content`), jadi perubahan template header/footer langsung tampil.
- **Reverb** harus berjalan terus (mis. lewat Supervisor): `php artisan reverb:start --host=127.0.0.1 --port=8080`.
  Nginx perlu mem-proxy WebSocket ke port tersebut (header `Upgrade`/`Connection`). Di `.env` production:
  `REVERB_HOST=127.0.0.1`, `REVERB_PORT=8080`, `REVERB_SCHEME=http` (koneksi server → Reverb), dan
  `VITE_REVERB_HOST=domain-kamu`, `VITE_REVERB_PORT=443`, `VITE_REVERB_SCHEME=https` (koneksi browser), serta
  `REVERB_ALLOWED_ORIGINS=domain-kamu`.
- **Queue worker** harus berjalan terus (Supervisor): `php artisan queue:work --tries=3 --max-time=3600`. Tanpa worker, email dan sinkron Google Sheets tertahan di antrean. Setelah deploy, jalankan `php artisan queue:restart`.
- Cron (wajib): membersihkan upload tak terpakai tiap minggu; setiap pagi menerbitkan invoice berulang, menandai penawaran kedaluwarsa, serta mengirim pengingat invoice & ulasan; setiap malam membersihkan data error > 90 hari. Cron juga mengirim "tanda hidup" yang dipantau *Mode Developer* (cron & queue worker):
  `* * * * * cd /path/ke/app && php artisan schedule:run >> /dev/null 2>&1`
- Email notifikasi form kontak: isi `MAIL_*` di `.env` dan email tujuan di *Admin → Pengaturan → Kontak*. Jika email gagal, pesan tetap tersimpan di *Pesan Masuk*.

### Keamanan production (checklist)

- **Update dependensi Symfony** setelah PHP ≥ 8.4.1 terpasang: `composer update "symfony/*" -W` lalu `composer audit` harus bersih. (Di lokal tertahan karena PHP 8.4.0; ada advisory termasuk ReDoS di `symfony/http-foundation`.)
- `APP_DEBUG=false` (wajib — kalau `true`, halaman error menampilkan kode sumber, query, dan detail konfigurasi ke siapa pun), `APP_ENV=production`, `APP_URL=https://…`. Dengan `APP_URL` https, semua link dipaksa https dan cookie sesi otomatis `Secure` (bisa diatur manual lewat `SESSION_SECURE_COOKIE`). HSTS dikirim otomatis di production lewat HTTPS.
- Bila ada proxy di depan aplikasi (Cloudflare, load balancer, Nginx di server lain), isi `TRUSTED_PROXIES` agar IP pengunjung (untuk rate limit) & deteksi https benar. Nginx di server yang sama: biarkan kosong.
- Hanya host dari `APP_URL` (dan subdomainnya) yang diterima (anti host-header injection, mis. link reset password palsu). Arahkan `www.` ke domain utama dengan redirect 301 di Nginx.
- Nginx — jangan pernah menjalankan PHP dari folder upload, dan blok file tersembunyi:
  ```nginx
  location ^~ /uploads/ { location ~ \.php$ { deny all; } add_header X-Content-Type-Options nosniff always; try_files $uri =404; }
  location ~ /\.(?!well-known) { deny all; }
  ```
  File privat (lampiran project, bukti transfer, nota) disimpan di `storage/app/private` dan hanya bisa diakses lewat link bertanda tangan.
- Header keamanan (CSP dasar, anti-clickjacking, nosniff, Referrer-Policy, Permissions-Policy) dikirim oleh aplikasi; tidak perlu diduplikasi di Nginx.
- Sesi login: tanpa "Ingat saya", sesi berakhir setelah **2 jam tanpa aktivitas** (`SESSION_LIFETIME`, menit). Dengan "Ingat saya": **7 hari** untuk tim (`AUTH_REMEMBER_TEAM_MINUTES`) dan **30 hari** untuk klien (`AUTH_REMEMBER_CLIENT_MINUTES`). Mengganti password (profil admin, profil portal, atau lupa password) otomatis mengeluarkan **semua perangkat lain** — sesi, cookie "Ingat saya", dan koneksi realtime — sedangkan perangkat yang dipakai tetap masuk.
- Login back-office: maks. 5 gagal/menit per email+IP dan 10 gagal/15 menit per email dari IP mana pun (login sukses tidak terhitung), plus batas 20 request/menit per IP.
- Inertia SSR tidak dipakai (back-office & portal tidak perlu SEO; situs publik sudah dirender server lewat Blade). Jangan set `INERTIA_SSR_ENABLED=true` tanpa menjalankan server SSR.
- Ganti password akun seeder (`ADMIN_PASSWORD`) dan nonaktifkan akun anggota yang keluar lewat *Pengaturan → Tim* — sesi & koneksi realtime-nya langsung ditolak.
