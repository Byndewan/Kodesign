<?php

use App\Models\Page;
use App\Sections\SectionRegistry;
use App\Sections\SectionSettings;
use App\Services\Settings;
use Illuminate\Database\Migrations\Migration;

/**
 * Halaman Kebijakan Privasi & Syarat Layanan (dibutuhkan antara lain untuk layar izin Google OAuth).
 * Dibuat sebagai halaman CMS biasa (section "Teks bebas", dua bahasa) sehingga isinya bisa diubah
 * tim di Halaman & section. Tidak menimpa halaman dengan slug yang sama bila sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $settings = app(Settings::class);
        $site = rescue(fn () => $settings->siteName(), 'codevas', false) ?: 'codevas';
        $email = rescue(fn () => $settings->get('contact.email'), null, false) ?: 'hello@codevas.id';
        $date = ['id' => '1 Desember 2026', 'en' => 'December 1, 2026'];

        $this->page('privacy-policy', ['id' => 'Kebijakan Privasi', 'en' => 'Privacy Policy'],
            ['id' => "Bagaimana {$site} mengumpulkan, memakai, dan melindungi data pribadi Anda.", 'en' => "How {$site} collects, uses, and protects your personal data."],
            $this->privacy($site, $email, $date));

        $this->page('terms-of-service', ['id' => 'Syarat Layanan', 'en' => 'Terms of Service'],
            ['id' => "Ketentuan penggunaan situs, portal klien, dan layanan {$site}.", 'en' => "Terms for using the {$site} website, client portal, and services."],
            $this->terms($site, $email, $date));
    }

    public function down(): void
    {
        Page::query()->whereIn('slug', ['privacy-policy', 'terms-of-service'])->each(function (Page $page) {
            $page->sections()->delete();
            $page->delete();
        });
    }

    private function page(string $slug, array $title, array $description, array $body): void
    {
        if (Page::query()->where('slug', $slug)->exists()) {
            return;
        }

        $page = Page::query()->create([
            'slug' => $slug,
            'title' => $title,
            'meta_title' => $title,
            'meta_description' => $description,
            'status' => Page::STATUS_PUBLISHED,
            'is_home' => false,
            'show_in_sitemap' => true,
        ]);

        $definition = app(SectionRegistry::class)->get('text');
        $page->sections()->create([
            'type' => 'text',
            'variant' => 'default',
            'content' => array_merge($definition->initialContent(), [
                'eyebrow' => ['id' => 'Legal', 'en' => 'Legal'],
                'title' => $title,
                'body' => $body,
            ]),
            'settings' => SectionSettings::normalize($definition->settingsDefaults()),
            'sort_order' => 0,
            'is_visible' => true,
        ]);
    }

    // ================================================================ isi

    private function privacy(string $site, string $email, array $date): array
    {
        $id = <<<HTML
<p><em>Terakhir diperbarui: {$date['id']}</em></p>
<p>Kebijakan ini menjelaskan bagaimana <strong>{$site}</strong> ("kami") mengumpulkan, memakai, menyimpan, dan melindungi data pribadi saat Anda mengunjungi situs ini, menghubungi kami, atau memakai portal klien. Kami memproses data pribadi sesuai Undang-Undang No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.</p>

<h2>1. Data yang kami kumpulkan</h2>
<ul>
<li><strong>Form kontak &amp; live chat:</strong> nama, email, nomor telepon (opsional), isi pesan, dan lampiran yang Anda kirim.</li>
<li><strong>Akun portal klien:</strong> nama, email, perusahaan, nomor telepon, bahasa pilihan, dan password (disimpan dalam bentuk hash, tidak bisa dibaca siapa pun).</li>
<li><strong>Data project &amp; tagihan:</strong> brief, file, permintaan revisi, komentar, persetujuan, penawaran, invoice, dan bukti pembayaran yang Anda unggah.</li>
<li><strong>Data teknis:</strong> alamat IP, jenis browser, waktu akses, dan catatan error untuk keamanan dan perbaikan layanan.</li>
</ul>

<h2>2. Cara kami memakai data</h2>
<ul>
<li>Menjawab pertanyaan, menyusun penawaran, dan mengerjakan project Anda.</li>
<li>Mengelola akun portal, mengirim kabar progres, tagihan, dan pengingat pembayaran.</li>
<li>Memverifikasi pembayaran serta memenuhi kewajiban pembukuan dan perpajakan.</li>
<li>Menjaga keamanan sistem (mencegah penyalahgunaan, mencatat aktivitas penting, dan memperbaiki error).</li>
</ul>
<p>Kami <strong>tidak menjual</strong> data pribadi Anda dan tidak memakainya untuk iklan pihak ketiga.</p>

<h2>3. Cookie &amp; penyimpanan browser</h2>
<p>Kami hanya memakai cookie yang diperlukan agar situs berfungsi: cookie sesi login, cookie keamanan (CSRF), pilihan bahasa, dan "Ingat saya" bila Anda memilihnya. Browser juga menyimpan pilihan tema terang/gelap dan penanda pengunjung untuk live chat. Kami tidak memakai cookie pelacak iklan.</p>

<h2>4. Layanan pihak ketiga</h2>
<ul>
<li><strong>Penyedia server &amp; email</strong> untuk menjalankan situs dan mengirim notifikasi.</li>
<li><strong>Google (Google Sheets &amp; Google Drive)</strong> untuk spreadsheet progres project yang bisa Anda buka, dan untuk menyimpan cadangan (backup) data terenkripsi. Izin yang kami minta hanya <code>drive.file</code>, yaitu akses ke file yang dibuat oleh aplikasi kami sendiri, bukan ke seluruh Google Drive.</li>
</ul>
<p>Penggunaan dan pemindahan informasi yang diterima dari Google API oleh aplikasi kami mematuhi <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank">Kebijakan Data Pengguna Layanan Google API</a>, termasuk persyaratan <em>Limited Use</em>.</p>

<h2>5. Keamanan data</h2>
<ul>
<li>Koneksi terenkripsi (HTTPS), password di-hash, dan kredensial integrasi dienkripsi.</li>
<li>File project dan bukti pembayaran disimpan privat dan hanya bisa diakses tim serta klien pemiliknya.</li>
<li>Akses tim dibatasi sesuai peran, dan perubahan data penting tercatat di audit log.</li>
<li>Backup harian dienkripsi sebelum disimpan di luar server.</li>
</ul>

<h2>6. Lama penyimpanan</h2>
<ul>
<li>Data akun, project, dan komunikasi disimpan selama hubungan kerja berlangsung dan sesudahnya selama diperlukan untuk dukungan atau garansi.</li>
<li>Data tagihan dan pembukuan disimpan sesuai kewajiban perpajakan (hingga 10 tahun).</li>
<li>Catatan error teknis disimpan 90 hari, log server 30 hari, dan backup hingga 6 bulan.</li>
<li>Data yang dihapus tim masuk tempat sampah dan terhapus permanen setelah 30 hari.</li>
</ul>

<h2>7. Hak Anda</h2>
<p>Anda berhak meminta salinan, perbaikan, atau penghapusan data pribadi Anda, serta menarik persetujuan pemrosesan, kecuali data yang wajib kami simpan menurut hukum (misalnya data tagihan). Sebagian data bisa Anda ubah sendiri di menu Profil portal. Untuk permintaan lain, hubungi kami di <a href="mailto:{$email}">{$email}</a>.</p>

<h2>8. Perubahan kebijakan</h2>
<p>Kami dapat memperbarui kebijakan ini sewaktu-waktu. Tanggal pembaruan terakhir tercantum di bagian atas halaman ini, dan perubahan penting akan kami beritahukan kepada klien aktif.</p>

<h2>9. Kontak</h2>
<p>Pertanyaan tentang privasi dapat dikirim ke <a href="mailto:{$email}">{$email}</a>.</p>
HTML;

        $en = <<<HTML
<p><em>Last updated: {$date['en']}</em></p>
<p>This policy explains how <strong>{$site}</strong> ("we") collects, uses, stores, and protects personal data when you visit this website, contact us, or use the client portal. We process personal data in accordance with Indonesia's Personal Data Protection Law (Law No. 27 of 2022).</p>

<h2>1. Data we collect</h2>
<ul>
<li><strong>Contact form &amp; live chat:</strong> name, email, phone number (optional), message, and any attachments you send.</li>
<li><strong>Client portal account:</strong> name, email, company, phone number, preferred language, and password (stored as a hash that no one can read).</li>
<li><strong>Project &amp; billing data:</strong> briefs, files, revision requests, comments, approvals, quotes, invoices, and payment proofs you upload.</li>
<li><strong>Technical data:</strong> IP address, browser type, access time, and error records for security and service improvement.</li>
</ul>

<h2>2. How we use data</h2>
<ul>
<li>To answer questions, prepare quotes, and deliver your project.</li>
<li>To manage your portal account and send progress updates, invoices, and payment reminders.</li>
<li>To verify payments and meet bookkeeping and tax obligations.</li>
<li>To keep our systems secure (preventing abuse, logging important activity, and fixing errors).</li>
</ul>
<p>We do <strong>not sell</strong> your personal data and do not use it for third-party advertising.</p>

<h2>3. Cookies &amp; browser storage</h2>
<p>We only use cookies required for the site to work: login session, security (CSRF), language preference, and "Remember me" if you choose it. Your browser also stores your light/dark theme choice and a visitor identifier for live chat. We do not use advertising trackers.</p>

<h2>4. Third-party services</h2>
<ul>
<li><strong>Hosting &amp; email providers</strong> to run the website and send notifications.</li>
<li><strong>Google (Google Sheets &amp; Google Drive)</strong> for project progress spreadsheets you can open, and to store encrypted data backups. We only request the <code>drive.file</code> permission, which gives access solely to files created by our application, not to your entire Google Drive.</li>
</ul>
<p>Our application's use and transfer of information received from Google APIs adheres to the <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank">Google API Services User Data Policy</a>, including the Limited Use requirements.</p>

<h2>5. Data security</h2>
<ul>
<li>Encrypted connections (HTTPS), hashed passwords, and encrypted integration credentials.</li>
<li>Project files and payment proofs are stored privately and are only accessible to our team and the client who owns them.</li>
<li>Team access is limited by role, and changes to important data are recorded in an audit log.</li>
<li>Daily backups are encrypted before being stored outside the server.</li>
</ul>

<h2>6. Retention</h2>
<ul>
<li>Account, project, and communication data are kept for the duration of our engagement and afterwards as long as needed for support or warranty.</li>
<li>Billing and bookkeeping records are kept as required by tax regulations (up to 10 years).</li>
<li>Technical error records are kept for 90 days, server logs for 30 days, and backups for up to 6 months.</li>
<li>Data deleted by our team goes to a trash bin and is permanently removed after 30 days.</li>
</ul>

<h2>7. Your rights</h2>
<p>You may request a copy, correction, or deletion of your personal data, or withdraw consent to processing, except for data we are legally required to keep (such as billing records). You can update some data yourself in the portal Profile menu. For other requests, contact us at <a href="mailto:{$email}">{$email}</a>.</p>

<h2>8. Changes to this policy</h2>
<p>We may update this policy from time to time. The date of the latest update is shown at the top of this page, and we will notify active clients of significant changes.</p>

<h2>9. Contact</h2>
<p>Privacy questions can be sent to <a href="mailto:{$email}">{$email}</a>.</p>
HTML;

        return ['id' => $id, 'en' => $en];
    }

    private function terms(string $site, string $email, array $date): array
    {
        $id = <<<HTML
<p><em>Terakhir diperbarui: {$date['id']}</em></p>
<p>Dengan memakai situs, portal klien, atau layanan <strong>{$site}</strong> ("kami"), Anda menyetujui syarat berikut. Ketentuan khusus untuk setiap project (lingkup, harga, jadwal, jumlah revisi, dan cara pembayaran) tercantum di <strong>penawaran</strong> yang Anda setujui. Bila ada perbedaan, isi penawaran yang berlaku.</p>

<h2>1. Layanan</h2>
<p>Kami menyediakan jasa pembuatan website/aplikasi dan desain grafis sesuai lingkup yang disepakati di penawaran. Pekerjaan di luar lingkup tersebut dapat dikenai biaya tambahan setelah disepakati bersama.</p>

<h2>2. Penawaran, invoice &amp; pembayaran</h2>
<ul>
<li>Penawaran berlaku sampai tanggal yang tercantum. Project dimulai setelah penawaran disetujui dan pembayaran awal (bila ada) diterima.</li>
<li>Pembayaran dapat dibagi beberapa termin (misalnya DP dan pelunasan) sesuai invoice. Pembayaran dilakukan ke rekening resmi yang tercantum di invoice atau portal klien.</li>
<li>Pembayaran dianggap diterima setelah diverifikasi tim kami. Invoice yang lewat jatuh tempo dapat menunda jadwal pengerjaan.</li>
</ul>

<h2>3. Revisi &amp; persetujuan</h2>
<p>Jumlah revisi yang termasuk harga mengikuti penawaran atau paket yang dipilih. Persetujuan tahapan dilakukan lewat portal klien; tahapan yang sudah disetujui dianggap selesai. Revisi di luar jatah atau perubahan lingkup dapat dikenai biaya tambahan.</p>

<h2>4. Kewajiban klien</h2>
<ul>
<li>Menyediakan materi (teks, gambar, logo, akses) tepat waktu dan memastikan Anda berhak memakainya.</li>
<li>Memberikan masukan dan persetujuan dalam waktu wajar agar jadwal tidak tertunda.</li>
<li>Menjaga kerahasiaan akun portal. Aktivitas dari akun Anda dianggap dilakukan oleh Anda.</li>
</ul>

<h2>5. Hak kekayaan intelektual</h2>
<ul>
<li>Hasil akhir pekerjaan menjadi milik klien setelah <strong>seluruh tagihan project lunas</strong>. Sebelum itu, file final dapat ditahan.</li>
<li>Komponen umum, pustaka open source, dan alat yang kami pakai tetap milik pemiliknya masing-masing dan tunduk pada lisensinya.</li>
<li>Kami dapat menampilkan hasil pekerjaan di portofolio kami, kecuali Anda meminta untuk tidak ditampilkan atau ada perjanjian kerahasiaan.</li>
</ul>

<h2>6. Layanan pihak ketiga</h2>
<p>Domain, hosting, dan layanan pihak ketiga lain mengikuti ketentuan penyedianya masing-masing. Kami tidak bertanggung jawab atas gangguan yang berasal dari layanan tersebut.</p>

<h2>7. Kerahasiaan</h2>
<p>Kami menjaga kerahasiaan informasi bisnis yang Anda bagikan dan hanya memakainya untuk mengerjakan project Anda. Pengelolaan data pribadi dijelaskan di <a href="privacy-policy">Kebijakan Privasi</a>.</p>

<h2>8. Batasan tanggung jawab</h2>
<p>Kami bekerja dengan sebaik-baiknya sesuai lingkup yang disepakati. Sejauh diizinkan hukum, tanggung jawab kami atas kerugian yang timbul dari layanan terbatas pada nilai yang telah dibayarkan untuk project terkait. Kami tidak bertanggung jawab atas kerugian tidak langsung, seperti kehilangan keuntungan.</p>

<h2>9. Pembatalan</h2>
<p>Project dapat dihentikan oleh salah satu pihak dengan pemberitahuan tertulis. Pekerjaan yang sudah dilakukan dan biaya yang sudah dikeluarkan tetap dibayar sesuai ketentuan di penawaran.</p>

<h2>10. Hukum yang berlaku</h2>
<p>Syarat ini diatur oleh hukum Republik Indonesia. Perselisihan diselesaikan secara musyawarah terlebih dahulu.</p>

<h2>11. Perubahan &amp; kontak</h2>
<p>Kami dapat memperbarui syarat ini sewaktu-waktu; versi terbaru selalu tersedia di halaman ini. Pertanyaan dapat dikirim ke <a href="mailto:{$email}">{$email}</a>.</p>
HTML;

        $en = <<<HTML
<p><em>Last updated: {$date['en']}</em></p>
<p>By using the website, client portal, or services of <strong>{$site}</strong> ("we"), you agree to the following terms. Project-specific terms (scope, price, timeline, number of revisions, and payment schedule) are stated in the <strong>quote</strong> you approve. If they differ, the quote prevails.</p>

<h2>1. Services</h2>
<p>We provide website/application development and graphic design services within the scope agreed in the quote. Work outside that scope may be charged separately once mutually agreed.</p>

<h2>2. Quotes, invoices &amp; payment</h2>
<ul>
<li>Quotes are valid until the stated date. A project starts once the quote is approved and the initial payment (if any) is received.</li>
<li>Payments may be split into installments (e.g. deposit and final payment) as stated on the invoice, and must be made to the official account shown on the invoice or client portal.</li>
<li>A payment counts as received once verified by our team. Overdue invoices may delay the project schedule.</li>
</ul>

<h2>3. Revisions &amp; approvals</h2>
<p>The number of revisions included follows the quote or chosen package. Stage approvals are given through the client portal; approved stages are considered complete. Revisions beyond the allowance or scope changes may incur extra fees.</p>

<h2>4. Client responsibilities</h2>
<ul>
<li>Provide materials (text, images, logos, access) on time and ensure you have the right to use them.</li>
<li>Give feedback and approvals within a reasonable time so the schedule is not delayed.</li>
<li>Keep your portal account secure. Activity from your account is considered to be yours.</li>
</ul>

<h2>5. Intellectual property</h2>
<ul>
<li>Final deliverables become the client's property once <strong>all project invoices are paid in full</strong>. Until then, final files may be withheld.</li>
<li>Generic components, open-source libraries, and tools we use remain the property of their owners and are subject to their licenses.</li>
<li>We may showcase the work in our portfolio unless you ask us not to or a confidentiality agreement applies.</li>
</ul>

<h2>6. Third-party services</h2>
<p>Domains, hosting, and other third-party services are subject to their providers' terms. We are not responsible for disruptions caused by those services.</p>

<h2>7. Confidentiality</h2>
<p>We keep the business information you share confidential and use it only to deliver your project. How we handle personal data is described in our <a href="privacy-policy">Privacy Policy</a>.</p>

<h2>8. Limitation of liability</h2>
<p>We perform our work diligently within the agreed scope. To the extent permitted by law, our liability for any loss arising from our services is limited to the amount paid for the related project. We are not liable for indirect losses such as lost profits.</p>

<h2>9. Cancellation</h2>
<p>Either party may end a project by written notice. Work already performed and costs already incurred remain payable according to the quote.</p>

<h2>10. Governing law</h2>
<p>These terms are governed by the laws of the Republic of Indonesia. Disputes shall first be resolved amicably.</p>

<h2>11. Changes &amp; contact</h2>
<p>We may update these terms from time to time; the latest version is always available on this page. Questions can be sent to <a href="mailto:{$email}">{$email}</a>.</p>
HTML;

        return ['id' => $id, 'en' => $en];
    }
};
