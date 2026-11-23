<?php

namespace Database\Seeders;

use App\Enums\ProjectStatus;
use App\Models\Founder;
use App\Models\Page;
use App\Models\Project;
use App\Models\Testimonial;
use App\Sections\SectionRegistry;
use App\Sections\SectionSettings;
use Illuminate\Database\Seeder;

/**
 * Konten contoh (dua bahasa) agar situs langsung terlihat lengkap.
 * Aman dijalankan berulang: data yang sudah ada tidak diduplikasi.
 */
class DemoContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedProjects();
        $this->seedTestimonials();
        $this->seedFounders();
        $this->seedHomePage();
    }

    protected function seedProjects(): void
    {
        $projects = [
            [
                'slug' => 'nusa-pay',
                'title' => ['id' => 'NusaPay — Aplikasi Pembayaran UMKM', 'en' => 'NusaPay — SME Payment App'],
                'summary' => ['id' => 'Aplikasi kasir dan pembayaran digital untuk ribuan UMKM di Indonesia.', 'en' => 'A point-of-sale and digital payment app for thousands of Indonesian SMEs.'],
                'category' => ['id' => 'Mobile App', 'en' => 'Mobile App'],
                'status' => ProjectStatus::Done, 'progress' => 100, 'client' => 'NusaPay', 'year' => 2025,
                'tech_stack' => ['Flutter', 'Laravel', 'PostgreSQL'], 'is_featured' => true,
                'started_at' => '2024-08-01', 'finished_at' => '2025-03-15',
            ],
            [
                'slug' => 'arunika-living',
                'title' => ['id' => 'Arunika Living — Website Properti', 'en' => 'Arunika Living — Property Website'],
                'summary' => ['id' => 'Website katalog properti premium dengan virtual tour dan sistem booking.', 'en' => 'A premium property catalog website with virtual tours and booking.'],
                'category' => ['id' => 'Website', 'en' => 'Website'],
                'status' => ProjectStatus::Ongoing, 'progress' => 65, 'client' => 'Arunika Group', 'year' => 2026,
                'tech_stack' => ['Laravel', 'Alpine.js', 'Tailwind CSS'], 'is_featured' => true,
                'started_at' => '2026-06-01',
            ],
            [
                'slug' => 'medika-plus',
                'title' => ['id' => 'Medika+ — Sistem Antrian Klinik', 'en' => 'Medika+ — Clinic Queue System'],
                'summary' => ['id' => 'Sistem antrian & rekam medis ringan untuk klinik, sedang diuji di 3 cabang.', 'en' => 'A queue & lightweight medical record system, being tested in 3 branches.'],
                'category' => ['id' => 'Web App', 'en' => 'Web App'],
                'status' => ProjectStatus::Testing, 'progress' => 90, 'client' => 'Klinik Medika', 'year' => 2026,
                'tech_stack' => ['Vue', 'Laravel', 'MySQL'], 'is_featured' => true,
                'started_at' => '2026-02-10',
            ],
            [
                'slug' => 'kopi-senja-branding',
                'title' => ['id' => 'Kopi Senja — Brand Identity', 'en' => 'Kopi Senja — Brand Identity'],
                'summary' => ['id' => 'Identitas visual baru untuk jaringan kedai kopi lokal: logo, kemasan, dan signage.', 'en' => 'A new visual identity for a local coffee chain: logo, packaging, and signage.'],
                'category' => ['id' => 'Branding', 'en' => 'Branding'],
                'status' => ProjectStatus::Done, 'progress' => 100, 'client' => 'Kopi Senja', 'year' => 2025,
                'tech_stack' => ['Figma', 'Illustrator'],
                'started_at' => '2025-04-01', 'finished_at' => '2025-06-20',
            ],
            [
                'slug' => 'eduloka',
                'title' => ['id' => 'Eduloka — Platform Kursus Online', 'en' => 'Eduloka — Online Course Platform'],
                'summary' => ['id' => 'Platform belajar dengan video, kuis, dan sertifikat otomatis.', 'en' => 'A learning platform with videos, quizzes, and automatic certificates.'],
                'category' => ['id' => 'Web App', 'en' => 'Web App'],
                'status' => ProjectStatus::Ongoing, 'progress' => 40, 'client' => 'Eduloka', 'year' => 2026,
                'tech_stack' => ['Next.js', 'Laravel API', 'Redis'],
                'started_at' => '2026-08-15',
            ],
            [
                'slug' => 'tani-maju-dashboard',
                'title' => ['id' => 'Tani Maju — Dashboard Distribusi', 'en' => 'Tani Maju — Distribution Dashboard'],
                'summary' => ['id' => 'Dashboard pemantauan stok dan distribusi hasil panen secara real-time.', 'en' => 'A real-time dashboard for monitoring harvest stock and distribution.'],
                'category' => ['id' => 'Dashboard', 'en' => 'Dashboard'],
                'status' => ProjectStatus::Testing, 'progress' => 85, 'client' => 'Koperasi Tani Maju', 'year' => 2026,
                'tech_stack' => ['Laravel', 'Chart.js', 'MySQL'],
                'started_at' => '2026-04-01',
            ],
        ];

        foreach ($projects as $index => $data) {
            Project::query()->firstOrCreate(['slug' => $data['slug']], $data + [
                'sort_order' => $index,
                'is_published' => true,
                'description' => [
                    'id' => '<h2>Tantangan</h2><p>Klien membutuhkan solusi yang mudah digunakan oleh pengguna dengan latar belakang beragam, tanpa mengorbankan performa.</p><h2>Solusi</h2><p>Kami melakukan riset pengguna, merancang alur yang sederhana, lalu membangun produk secara iteratif dengan rilis bertahap.</p><ul><li>Riset & wawancara pengguna</li><li>Desain UI/UX dan prototipe</li><li>Pengembangan & pengujian</li></ul>',
                    'en' => '<h2>Challenge</h2><p>The client needed a solution that was easy to use for people from diverse backgrounds, without sacrificing performance.</p><h2>Solution</h2><p>We ran user research, designed a simple flow, then built the product iteratively with staged releases.</p><ul><li>User research & interviews</li><li>UI/UX design and prototyping</li><li>Development & testing</li></ul>',
                ],
            ]);
        }
    }

    protected function seedTestimonials(): void
    {
        if (Testimonial::query()->exists()) {
            return;
        }

        $nusapay = Project::query()->where('slug', 'nusa-pay')->value('id');
        $kopi = Project::query()->where('slug', 'kopi-senja-branding')->value('id');

        $items = [
            ['name' => 'Rina Kartika', 'company' => 'NusaPay', 'role' => ['id' => 'Head of Product', 'en' => 'Head of Product'], 'rating' => 5, 'project_id' => $nusapay, 'is_featured' => true,
                'quote' => ['id' => 'Tim kodesign sangat paham kebutuhan bisnis kami. Aplikasinya rapi, cepat, dan pengguna kami langsung nyaman memakainya.', 'en' => 'The kodesign team truly understood our business. The app is clean, fast, and our users felt at home right away.']],
            ['name' => 'Bagus Pratama', 'company' => 'Kopi Senja', 'role' => ['id' => 'Founder', 'en' => 'Founder'], 'rating' => 5, 'project_id' => $kopi, 'is_featured' => true,
                'quote' => ['id' => 'Identitas brand yang baru membuat kedai kami terlihat jauh lebih profesional. Prosesnya juga transparan dari awal sampai akhir.', 'en' => 'Our new brand identity makes our stores look far more professional. The process was transparent from start to finish.']],
            ['name' => 'Dewi Lestari', 'company' => 'Klinik Medika', 'role' => ['id' => 'Manajer Operasional', 'en' => 'Operations Manager'], 'rating' => 5,
                'quote' => ['id' => 'Komunikasinya enak dan responsif. Setiap masukan dari staf klinik ditindaklanjuti dengan cepat.', 'en' => 'Communication was smooth and responsive. Every piece of feedback from our clinic staff was addressed quickly.']],
            ['name' => 'Andi Wijaya', 'company' => 'Arunika Group', 'role' => ['id' => 'Direktur Marketing', 'en' => 'Marketing Director'], 'rating' => 4,
                'quote' => ['id' => 'Desainnya modern tapi tetap elegan, sesuai dengan karakter brand kami. Progres project selalu jelas setiap minggu.', 'en' => 'The design is modern yet elegant and fits our brand. Project progress was always clear every week.']],
        ];

        foreach ($items as $index => $item) {
            Testimonial::query()->create($item + ['sort_order' => $index, 'is_visible' => true]);
        }
    }

    protected function seedFounders(): void
    {
        if (Founder::query()->exists()) {
            return;
        }

        $founders = [
            [
                'name' => 'Nama Founder Pertama',
                'role' => ['id' => 'Co-Founder & Creative Director', 'en' => 'Co-Founder & Creative Director'],
                'bio' => ['id' => 'Memimpin arah desain dan pengalaman pengguna di setiap project. Ganti teks ini dari menu Founder di admin.', 'en' => 'Leads design direction and user experience across every project. Replace this text from the Founder menu in the admin.'],
                'quote' => ['id' => 'Desain yang baik terasa sederhana, padahal di baliknya ada banyak keputusan yang matang.', 'en' => 'Good design feels simple, yet behind it are many careful decisions.'],
                'socials' => ['linkedin' => 'https://linkedin.com', 'instagram' => 'https://instagram.com'],
            ],
            [
                'name' => 'Nama Founder Kedua',
                'role' => ['id' => 'Co-Founder & Lead Engineer', 'en' => 'Co-Founder & Lead Engineer'],
                'bio' => ['id' => 'Bertanggung jawab atas arsitektur teknis dan kualitas kode. Ganti teks ini dari menu Founder di admin.', 'en' => 'Responsible for technical architecture and code quality. Replace this text from the Founder menu in the admin.'],
                'quote' => ['id' => 'Teknologi terbaik adalah yang tidak terasa oleh pengguna — semuanya berjalan lancar.', 'en' => 'The best technology is the one users never notice — everything just works.'],
                'socials' => ['linkedin' => 'https://linkedin.com', 'github' => 'https://github.com'],
            ],
        ];

        foreach ($founders as $index => $founder) {
            Founder::query()->create($founder + ['sort_order' => $index, 'is_visible' => true]);
        }
    }

    protected function seedHomePage(): void
    {
        if (Page::query()->where('is_home', true)->exists()) {
            return;
        }

        $page = Page::query()->firstOrCreate(['slug' => 'home'], [
            'title' => ['id' => 'Beranda', 'en' => 'Home'],
            'status' => Page::STATUS_PUBLISHED,
            'is_home' => true,
            'show_in_sitemap' => true,
        ]);
        $page->markAsHome();

        if ($page->sections()->exists()) {
            return;
        }

        $registry = app(SectionRegistry::class);

        // [tipe, variant, override style]
        $layout = [
            ['hero', 'default', []],
            ['about', 'default', ['background' => 'muted']],
            ['services', 'default', []],
            ['projects', 'default', ['background' => 'muted']],
            ['stats', 'default', []],
            ['testimonials', 'default', ['background' => 'muted']],
            ['founders', 'default', []],
            ['cta', 'default', ['spacing_top' => 'sm']],
            ['contact', 'default', ['background' => 'muted']],
        ];

        foreach ($layout as $index => [$type, $variant, $style]) {
            $definition = $registry->get($type);

            $page->sections()->create([
                'type' => $type,
                'variant' => $variant,
                'content' => $definition->initialContent(),
                'settings' => SectionSettings::normalize($style + $definition->settingsDefaults()),
                'sort_order' => $index,
                'is_visible' => true,
            ]);
        }
    }
}
