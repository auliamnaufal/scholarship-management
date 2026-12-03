<?php

namespace Database\Seeders;

use App\Models\Application;
use App\Models\Disbursement;
use App\Models\Program;
use App\Models\RequirementType;
use App\Models\Review;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\Semester;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Data contoh berskala besar untuk tugas data warehouse EduFund.
 *
 * Seluruh data (Januari sampai 7 Oktober 2026) ada di tabel OLTP:
 * ~75 mahasiswa, 25 program, ~250 pendaftaran, ~300 penilaian, ~130 pencairan.
 * Deterministik: seed tetap, tanpa now() dan tanpa faker.
 *
 * Jalankan: php artisan migrate:fresh --seeder=DwDummyDataSeeder --seed
 */
class DwDummyDataSeeder extends Seeder
{
    private const SEED = 20261007;

    private const STUDENT_COUNT = 75;

    private const QA_NIM = 'QA0001';

    private const QA_PROGRAM = 'Beasiswa Uji Coba QA';

    private const QA_REVIEWER = 'Reviewer Uji QA';

    private const FIRST_NAMES = [
        'Ahmad', 'Budi', 'Citra', 'Dewi', 'Eka', 'Fajar', 'Gita', 'Hendra', 'Indah', 'Joko', 'Kartika', 'Lina', 'Maya', 'Nanda', 'Okta',
        'Putri', 'Rizky', 'Salsabila', 'Tania', 'Umar', 'Vina', 'Wahyu', 'Yoga', 'Zahra', 'Dimas', 'Ayu', 'Reza', 'Nurul', 'Bagas', 'Dinda',
        'Farhan', 'Intan', 'Galih', 'Mawar', 'Rangga', 'Sekar', 'Taufik', 'Wulan', 'Alif', 'Bunga',
    ];

    private const LAST_NAMES = [
        'Pratama', 'Saputra', 'Wijaya', 'Lestari', 'Rahmawati', 'Hidayat', 'Nugroho', 'Setiawan', 'Kusuma', 'Santoso', 'Permata', 'Ramadhan',
        'Wulandari', 'Firmansyah', 'Maharani', 'Anggraini', 'Susanto', 'Purnama', 'Kurniawan', 'Handayani', 'Prasetyo', 'Utami', 'Syahputra',
        'Azzahra', 'Gunawan', 'Wardani', 'Fauzi', 'Putra', 'Sari', 'Hakim', 'Aditya', 'Nabilah', 'Mahendra', 'Safitri', 'Budiman', 'Pertiwi',
    ];

    /** key => [kode fakultas, nama baku, tertulis di OLTP kalau tidak baku] */
    private const FACULTIES = [
        'FIK' => ['Fakultas Ilmu Komputer', ['FIK', 'Ilmu Komputer'], ['Teknik Informatika', 'Sistem Informasi', 'Sains Data']],
        'FEB' => ['Fakultas Ekonomi dan Bisnis', ['FEB', 'Ekonomi & Bisnis'], ['Akuntansi', 'Manajemen', 'Ekonomi Pembangunan']],
        'FK' => ['Fakultas Kedokteran', ['Fak. Kedokteran'], ['Pendidikan Dokter', 'Keperawatan', 'Farmasi']],
        'FT' => ['Fakultas Teknik', ['Teknik'], ['Teknik Sipil', 'Teknik Elektro', 'Teknik Mesin']],
    ];

    private const FACULTY_WEIGHT = ['FIK' => 28, 'FEB' => 27, 'FT' => 27, 'FK' => 18];

    /** key => [nama, email, role Spatie] */
    private const STAFF = [
        'budis' => ['Budi Santoso', 'coordinator1@example.com', ['coordinator']],
        'dewi' => ['Dewi Lestari', 'reviewer1@example.com', ['reviewer']],
        'agus' => ['Agus Wijaya', 'staff1@example.com', ['reviewer', 'coordinator']],
        'siska' => ['Siska Halima Purwanti', 'siska.purwanti@example.com', ['reviewer', 'coordinator']],
        'nabila' => ['Nabila Mayasari', 'nabila.mayasari@example.com', ['coordinator']],
        'budid' => ['Budi Drajat Sitompul', 'budi.sitompul@example.com', ['coordinator']],
        'rina' => ['Rina Kusumawati', 'rina.kusumawati@example.com', ['reviewer']],
        'hadi' => ['Hadi Wibowo', 'hadi.wibowo@example.com', ['reviewer']],
        'lestari' => ['Lestari Handayani', 'lestari.handayani@example.com', ['reviewer', 'coordinator']],
        'yusuf' => ['Yusuf Maulana', 'yusuf.maulana@example.com', ['coordinator']],
        'ratna' => ['Ratna Sari Dewi', 'ratna.dewi@example.com', ['reviewer']],
        'eko' => ['Eko Prasetyo', 'eko.prasetyo@example.com', ['reviewer', 'coordinator']],
    ];

    private const COORDINATORS = ['budis', 'agus', 'siska', 'nabila', 'budid', 'lestari', 'yusuf', 'eko'];

    private const REVIEWER_WEIGHT = [
        'dewi' => 6, 'nabila' => 5, 'agus' => 4, 'rina' => 4, 'hadi' => 4, 'ratna' => 4,
        'siska' => 3, 'budis' => 3, 'lestari' => 3, 'budid' => 2, 'yusuf' => 2, 'eko' => 2,
    ];

    private const REVIEWER_BIAS = [
        'dewi' => 6, 'nabila' => -8, 'agus' => 0, 'rina' => 0, 'hadi' => -3, 'ratna' => 1,
        'siska' => 2, 'budis' => 5, 'lestari' => 3, 'budid' => 4, 'yusuf' => -5, 'eko' => 0,
    ];

    private const NEED_NAMES = [
        'Beasiswa Peduli Pendidikan', 'Beasiswa Harapan Bangsa', 'Beasiswa Pelita Ilmu', 'Beasiswa Bakti Negeri',
        'Beasiswa Kemandirian Belajar', 'Beasiswa Cita Bangsa', 'Beasiswa Sinar Pendidikan', 'Beasiswa Alumni Peduli',
        'Beasiswa Talenta Daerah', 'Beasiswa Pendidikan Tinggi Mandiri', 'Beasiswa Bangun Negeri', 'Beasiswa Mitra Pendidikan',
        'Beasiswa Cahaya Ilmu', 'Beasiswa Langkah Awal',
    ];

    private const MERIT_NAMES = [
        'Beasiswa Prestasi Akademik', 'Beasiswa Unggulan Mahasiswa', 'Beasiswa Garuda Muda', 'Beasiswa Generasi Emas',
        'Beasiswa Mahasiswa Berprestasi', 'Beasiswa Pemimpin Muda', 'Beasiswa Cendekia Nusantara', 'Beasiswa Inovasi dan Riset',
        'Beasiswa Studi Lanjut', 'Beasiswa Prestasi Olahraga dan Seni', 'Beasiswa Bintang Akademik', 'Beasiswa Duta Kampus',
        'Beasiswa Juara Nusantara', 'Beasiswa Puncak Prestasi',
    ];

    private const FUNDING = ['Dana Abadi Universitas', 'Dana Alumni', 'Hibah Pemerintah', 'Sponsor Perusahaan'];

    /** Batas pendaftaran 25 program. Pengumuman = batas + 21 hari. */
    private const DEADLINES = [
        '2026-02-13', '2026-02-27', '2026-03-06', '2026-03-13', '2026-03-27',
        '2026-04-17', '2026-05-01', '2026-05-15', '2026-05-29', '2026-06-05', '2026-06-12', '2026-06-26',
        '2026-07-17', '2026-07-31', '2026-08-07', '2026-08-21', '2026-09-04', '2026-09-11', '2026-09-18', '2026-09-25', '2026-09-30',
        '2026-10-02', '2026-10-16', '2026-10-30', '2026-11-13',
    ];

    /** indeks (urutan batas waktu) program yang diarsipkan */
    private const ARCHIVED_PROGRAMS = [3, 14];

    /** indeks mahasiswa yang akunnya diarsipkan setelah semua transaksi */
    private const ARCHIVED_STUDENTS = [17, 44];

    /** indeks mahasiswa tanpa data penghasilan keluarga */
    private const NO_INCOME_STUDENTS = [9, 31, 58];

    private const COMMENTS = [
        'Berkas lengkap dan prestasi akademik pemohon sangat baik.',
        'Motivasi pemohon kuat namun beberapa dokumen pendukung perlu dilengkapi.',
        'Kondisi ekonomi keluarga sesuai dengan kriteria beasiswa ini.',
        'Esai ditulis dengan jelas dan menunjukkan rencana studi yang matang.',
        'Pemohon layak dipertimbangkan tetapi pencapaian di luar bidang akademik masih terbatas.',
        'Nilai IPK memenuhi syarat tetapi surat pendukung kurang meyakinkan.',
    ];

    private Carbon $cutoff;

    /** @var array<string, User> */
    private array $staff = [];

    /** @var array<int, array{user: User, profile: StudentProfile}> */
    private array $students = [];

    /** @var array<int, array<string, mixed>> */
    private array $programs = [];

    public function run(): void
    {
        mt_srand(self::SEED);
        $this->cutoff = Carbon::create(2026, 10, 7, 23, 59, 59);

        $this->call(RequirementTypeSeeder::class);

        DB::transaction(function () {
            $this->createStaff();
            $this->createStudents();
            $this->createPrograms();
            $this->createTransactions();
            $this->archive();
        });

        $this->createReferenceTables();
    }

    // ----------------------------------------------------------- master data

    private function createStaff(): void
    {
        foreach (['student', 'reviewer', 'coordinator'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $password = Hash::make('password');
        foreach (self::STAFF as $key => [$name, $email, $roles]) {
            $this->staff[$key] = $this->makeUser($name, $email, $roles, $password);
        }
        $this->makeUser(self::QA_REVIEWER, 'qa.reviewer@example.com', ['reviewer'], $password);
    }

    private function makeUser(string $name, string $email, array $roles, string $password): User
    {
        $user = (new User)->forceFill([
            'name' => $name,
            'email' => $email,
            'email_verified_at' => '2026-01-02 08:00:00',
            'password' => $password,
            'created_at' => '2026-01-02 08:00:00',
            'updated_at' => '2026-01-02 08:00:00',
        ]);
        $user->save();
        $user->assignRole($roles);

        return $user;
    }

    private function createStudents(): void
    {
        $password = Hash::make('password');
        $incomes = [1500000, 2000000, 2500000, 3000000, 3500000, 4000000, 4500000, 5500000, 6000000, 7000000, 8000000, 9000000, 10000000, 12000000];
        $jobs = ['Petani', 'Wiraswasta', 'Guru', 'Buruh', 'Pegawai Negeri', 'Pensiunan'];
        $banks = ['BCA', 'BNI', 'BRI', 'Mandiri', 'BSI'];
        $cities = ['Surabaya', 'Malang', 'Sidoarjo', 'Gresik', 'Jember', 'Kediri'];
        $years = [2021, 2022, 2022, 2023, 2023, 2023, 2024, 2024, 2024, 2025, 2025];
        $usedNames = [];

        for ($i = 0; $i < self::STUDENT_COUNT; $i++) {
            if ($i === 0) {
                $name = 'Siti Rahayu';
                $email = 'student1@example.com';
                $short = 'FIK';
                $prodi = 'Teknik Informatika';
                $year = 2023;
            } else {
                do {
                    $name = self::FIRST_NAMES[mt_rand(0, count(self::FIRST_NAMES) - 1)].' '.self::LAST_NAMES[mt_rand(0, count(self::LAST_NAMES) - 1)];
                } while (isset($usedNames[$name]));
                $email = strtolower(str_replace(' ', '.', $name)).$i.'@student.example.com';
                $short = $this->weightedKey(self::FACULTY_WEIGHT);
                $prodi = self::FACULTIES[$short][2][mt_rand(0, 2)];
                $year = $years[mt_rand(0, count($years) - 1)];
            }
            $usedNames[$name] = true;

            // Sebagian kecil mahasiswa diinput koordinator dengan nama fakultas tidak baku.
            $written = self::FACULTIES[$short][0];
            if ($i > 0 && mt_rand(1, 10) === 1) {
                $variants = self::FACULTIES[$short][1];
                $written = $variants[mt_rand(0, count($variants) - 1)];
            }

            $user = $this->makeUser($name, $email, ['student'], $password);
            $profile = (new StudentProfile)->forceFill([
                'user_id' => $user->id,
                'nim' => sprintf('164%02d1%03d', $year % 100, $i + 1),
                'faculty' => $written,
                'study_program' => $prodi,
                'gpa' => number_format(mt_rand(270, 395) / 100, 2, '.', ''),
                'year_enrolled' => $year,
                'phone' => '08'.mt_rand(1000000000, 9999999999),
                'address' => 'Jl. '.explode(' ', $name)[0].' No. '.mt_rand(1, 99).', '.$cities[mt_rand(0, 5)],
                'family_income' => in_array($i, self::NO_INCOME_STUDENTS, true) ? null : $incomes[mt_rand(0, count($incomes) - 1)],
                'parent_occupation' => $jobs[mt_rand(0, 5)],
                'dependents_count' => mt_rand(1, 5),
                'bank_name' => $banks[mt_rand(0, 4)],
                'bank_account_number' => (string) mt_rand(1000000000, 9999999999),
                'bank_account_holder' => $name,
                'created_at' => '2026-01-02 08:00:00',
                'updated_at' => '2026-01-02 08:00:00',
            ]);
            $profile->save();

            $this->students[] = ['user' => $user, 'profile' => $profile, 'short' => $short];
        }

        // Akun uji QA: ada di OLTP tanpa transaksi, harus dibuang saat ETL.
        $qa = $this->makeUser('Akun Uji QA', 'qa.student@example.com', ['student'], $password);
        (new StudentProfile)->forceFill([
            'user_id' => $qa->id, 'nim' => self::QA_NIM, 'faculty' => 'Fakultas Uji', 'study_program' => 'Program Uji',
            'gpa' => '3.00', 'year_enrolled' => 2024, 'phone' => '080000000000', 'address' => 'Jl. Uji No. 1',
            'family_income' => 1000000, 'parent_occupation' => 'Wiraswasta', 'dependents_count' => 1,
            'bank_name' => 'BCA', 'bank_account_number' => '0000000000', 'bank_account_holder' => 'Akun Uji QA',
            'created_at' => '2026-01-02 08:00:00', 'updated_at' => '2026-01-02 08:00:00',
        ])->save();
    }

    private function createPrograms(): void
    {
        $requirementTypes = RequirementType::whereIn('slug', ['cv', 'transcript'])->get();
        $quotas = [5, 6, 8, 10, 12, 15];
        $units = [3000000, 4000000, 5000000, 6000000, 7500000, 10000000];

        foreach (self::DEADLINES as $i => $deadlineText) {
            $need = $i % 2 === 0;
            $name = $need ? self::NEED_NAMES[intdiv($i, 2)] : self::MERIT_NAMES[intdiv($i, 2)];
            $deadline = Carbon::parse($deadlineText);
            $quota = $quotas[mt_rand(0, count($quotas) - 1)];
            $unit = $units[mt_rand(0, count($units) - 1)];
            $coordinator = self::COORDINATORS[$i % count(self::COORDINATORS)];
            $windowStart = $deadline->copy()->subDays(56)->max(Carbon::create(2026, 1, 5));
            $created = $windowStart->copy()->subDays(10)->max(Carbon::create(2026, 1, 2))->setTime(9, 0);

            $program = (new Program)->forceFill([
                'name' => $name,
                'type' => $need ? 'need_based' : 'merit_based',
                'funding_source' => self::FUNDING[($i + intdiv($i, 2)) % 4],
                'budget' => $quota * $unit,
                'quota' => $quota,
                'application_deadline' => $deadline->toDateString(),
                'review_deadline' => $deadline->copy()->addDays(14)->toDateString(),
                'announcement_date' => $deadline->copy()->addDays(21)->toDateString(),
                'max_family_income' => $need ? [3000000, 3500000, 4000000, 4500000, 5000000][mt_rand(0, 4)] : null,
                'min_gpa' => $need ? null : [3.00, 3.25, 3.50, 3.75][mt_rand(0, 3)],
                'allows_other_scholarships' => $i % 4 === 1,
                'coordinator_id' => $this->staff[$coordinator]->id,
                'description' => $need
                    ? 'Bantuan biaya pendidikan bagi mahasiswa dari keluarga dengan penghasilan terbatas. Dana dicairkan bertahap.'
                    : 'Beasiswa bagi mahasiswa aktif berprestasi akademik yang berkomitmen menyelesaikan studi tepat waktu.',
                'created_at' => $created->toDateTimeString(),
                'updated_at' => $created->toDateTimeString(),
            ]);
            $program->save();

            foreach ($requirementTypes as $requirementType) {
                $program->requirements()->create(['requirement_type_id' => $requirementType->id, 'is_required' => true, 'instructions' => null]);
            }

            $this->programs[] = [
                'model' => $program, 'need' => $need, 'deadline' => $deadline, 'coordinator' => $coordinator,
                'award' => $program->awardPerRecipient(), 'quota' => $quota, 'index' => $i,
            ];
        }

        // Program uji QA: ada di OLTP tanpa transaksi, harus dibuang saat ETL.
        (new Program)->forceFill([
            'name' => self::QA_PROGRAM, 'type' => 'need_based', 'funding_source' => 'Dana Abadi Universitas',
            'budget' => 1000000, 'quota' => 1, 'application_deadline' => '2026-12-31', 'review_deadline' => '2027-01-14',
            'announcement_date' => '2027-01-21', 'max_family_income' => 5000000, 'min_gpa' => null,
            'allows_other_scholarships' => false, 'coordinator_id' => $this->staff['budis']->id,
            'description' => 'Program uji coba QA, bukan beasiswa sebenarnya.',
            'created_at' => '2026-01-02 09:00:00', 'updated_at' => '2026-01-02 09:00:00',
        ])->save();
    }

    // ---------------------------------------------------------- transactions

    private function createTransactions(): void
    {
        $open = [];      // mahasiswa => jumlah pendaftaran yang masih menunggu (maks 2)
        $approved = [];  // mahasiswa => periode => sudah disetujui (maks 1 per periode)
        $earliest = Carbon::create(2026, 1, 5);

        foreach ($this->programs as $program) {
            $deadline = $program['deadline'];
            $announce = $deadline->copy()->addDays(21);
            $decided = $announce->lte($this->cutoff);
            $reviewing = $deadline->lte($this->cutoff);
            $period = $announce->month <= 7 ? 'H1' : 'H2';

            $start = $deadline->copy()->subDays(56)->max($earliest);
            $end = $deadline->copy()->min($this->cutoff->copy()->startOfDay());
            $span = (int) $start->diffInDays($end);

            // Pelamar: mahasiswa yang memenuhi syarat lebih diutamakan.
            $candidates = [];
            foreach ($this->students as $idx => $student) {
                $p = $student['profile'];
                $eligible = $program['need']
                    ? $p->family_income !== null && $p->family_income <= $program['model']->max_family_income
                    : (float) $p->gpa >= (float) $program['model']->min_gpa;
                $candidates[] = ['idx' => $idx, 'key' => mt_rand(0, 1000) / 1000 + ($eligible ? 0 : 0.6)];
            }
            usort($candidates, fn ($a, $b) => $a['key'] <=> $b['key']);

            $wanted = mt_rand(6, 14);
            $apps = [];
            foreach ($candidates as $candidate) {
                if (count($apps) >= $wanted) {
                    break;
                }
                if (! $decided && ($open[$candidate['idx']] ?? 0) >= 2) {
                    continue;
                }

                $student = $this->students[$candidate['idx']];
                $p = $student['profile'];
                $income = $p->family_income ?? 6000000;
                $quality = $program['need']
                    ? (12000000 - $income) / 12000000 * 50 + mt_rand(0, 50)
                    : (float) $p->gpa / 4 * 50 + mt_rand(0, 50);

                $date = $start->copy()->addDays(mt_rand(0, $span))->setTime(mt_rand(7, 21), mt_rand(0, 59), mt_rand(0, 59));
                $apps[] = ['idx' => $candidate['idx'], 'date' => $date, 'quality' => $quality, 'status' => 'submitted'];
            }

            if ($decided) {
                foreach ($apps as &$app) {
                    $app['status'] = mt_rand(1, 100) <= 4 ? 'cancelled' : 'rejected';
                }
                unset($app);

                $order = array_keys(array_filter($apps, fn ($a) => $a['status'] !== 'cancelled'));
                usort($order, fn ($a, $b) => $apps[$b]['quality'] <=> $apps[$a]['quality']);
                $slots = min($program['quota'], max(1, (int) round(count($order) * mt_rand(35, 50) / 100)));

                foreach ($order as $n) {
                    if ($slots > 0 && ! isset($approved[$apps[$n]['idx']][$period])) {
                        $apps[$n]['status'] = 'approved';
                        $approved[$apps[$n]['idx']][$period] = true;
                        $slots--;
                    }
                }
            } elseif ($reviewing) {
                foreach ($apps as &$app) {
                    $app['status'] = mt_rand(1, 100) <= 55 ? 'under_review' : 'submitted';
                }
                unset($app);
            }

            foreach ($apps as $app) {
                if (in_array($app['status'], ['submitted', 'under_review'], true)) {
                    $open[$app['idx']] = ($open[$app['idx']] ?? 0) + 1;
                }
                $this->storeApplication($program, $app, $announce, $decided);
            }
        }
    }

    private function storeApplication(array $program, array $app, Carbon $announce, bool $decided): void
    {
        $student = $this->students[$app['idx']];
        $status = $app['status'];
        $date = $app['date'];
        $deadline = $program['deadline'];
        $decidedAt = $announce->copy()->setTime(9, 0);

        $application = (new Application)->forceFill([
            'student_id' => $student['user']->id,
            'program_id' => $program['model']->id,
            'semester' => Semester::forProfile($student['profile'], $date),
            'submission_date' => $date->toDateString(),
            'status' => $status,
            'awarded_amount' => $status === 'approved' ? (string) $program['award'] : null,
            'cancelled_at' => $status === 'cancelled' ? $date->copy()->addDays(mt_rand(1, 10))->min($deadline->copy()->setTime(17, 0))->toDateTimeString() : null,
            'created_at' => $date->toDateTimeString(),
            'updated_at' => ($decided && in_array($status, ['approved', 'rejected'], true) ? $decidedAt : $date)->toDateTimeString(),
        ]);
        $application->save();

        // Penilaian: aplikasi yang diputuskan atau sedang direview punya 1-2 penilaian.
        if (in_array($status, ['approved', 'rejected', 'under_review'], true)) {
            $count = mt_rand(1, 4) === 1 ? 2 : 1;
            $lastDay = $status === 'under_review'
                ? $this->cutoff->copy()->startOfDay()
                : $deadline->copy()->addDays(14);
            $firstDay = $deadline->copy()->addDays(1);
            $days = max(0, (int) $firstDay->diffInDays($lastDay));
            $taken = [];

            for ($k = 0; $k < $count; $k++) {
                do {
                    $reviewer = $this->pickReviewer($program['coordinator']);
                } while (in_array($reviewer, $taken, true));
                $taken[] = $reviewer;

                $at = $firstDay->copy()->addDays(mt_rand(0, $days))->setTime(mt_rand(8, 16), mt_rand(0, 59), mt_rand(0, 59));
                (new Review)->forceFill([
                    'reviewer_id' => $this->staff[$reviewer]->id,
                    'application_id' => $application->id,
                    'score' => $this->score($status, $reviewer),
                    'comments' => self::COMMENTS[mt_rand(0, count(self::COMMENTS) - 1)],
                    'created_at' => $at->toDateTimeString(),
                    'updated_at' => $at->toDateTimeString(),
                ])->save();
            }
        }

        // Pencairan bertahap: sampai 3 kali, sekitar sebulan sekali, hanya yang sudah lewat.
        if ($status === 'approved') {
            $amount = floor($program['award'] / 3 / 100000) * 100000;
            $planned = mt_rand(1, 3);
            $at = $announce->copy()->addDays(mt_rand(1, 10));

            for ($seq = 1; $seq <= $planned && $at->lte($this->cutoff); $seq++) {
                (new Disbursement)->forceFill([
                    'application_id' => $application->id,
                    'seq_no' => $seq,
                    'amount' => (string) $amount,
                    'disbursement_date' => $at->toDateString(),
                    'semester' => $application->semester,
                    'created_at' => $at->copy()->setTime(10, 0)->toDateTimeString(),
                    'updated_at' => $at->copy()->setTime(10, 0)->toDateTimeString(),
                ])->save();
                $at = $at->copy()->addDays(mt_rand(28, 35));
            }
        }
    }

    /** Program dan akun yang diarsipkan tetap punya riwayat, jadi tetap harus dimuat ke DW. */
    private function archive(): void
    {
        foreach (self::ARCHIVED_PROGRAMS as $i) {
            DB::table('programs')->where('id', $this->programs[$i]['model']->id)->update(['deleted_at' => '2026-10-06 10:00:00']);
        }
        foreach (self::ARCHIVED_STUDENTS as $i) {
            DB::table('users')->where('id', $this->students[$i]['user']->id)->update(['deleted_at' => '2026-10-06 10:00:00']);
        }
    }

    private function createReferenceTables(): void
    {
        $rows = [['nilai_di_oltp', 'fakultas_baku']];
        foreach (self::FACULTIES as [$canonical, $variants]) {
            $rows[] = [$canonical, $canonical];
            foreach ($variants as $variant) {
                $rows[] = [$variant, $canonical];
            }
        }
        $this->writeCsv('referensi/pemetaan_fakultas.csv', $rows);

        $this->writeCsv('referensi/pemetaan_status.csv', [
            ['kode_oltp', 'nama_status', 'kategori'],
            ['approved', 'Diterima', 'Sudah diputuskan'],
            ['rejected', 'Ditolak', 'Sudah diputuskan'],
            ['cancelled', 'Dibatalkan', 'Dibatalkan'],
            ['submitted', 'Diajukan', 'Masih diproses'],
            ['under_review', 'Sedang direview', 'Masih diproses'],
        ]);
    }

    // --------------------------------------------------------------- helpers

    private function weightedKey(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            if (($roll -= $weight) <= 0) {
                return $key;
            }
        }

        return array_key_last($weights);
    }

    private function pickReviewer(string $excludeCoordinator): string
    {
        $weights = self::REVIEWER_WEIGHT;
        unset($weights[$excludeCoordinator]);

        return $this->weightedKey($weights);
    }

    private function score(string $status, string $reviewer): int
    {
        [$low, $high] = match ($status) {
            'approved' => [68, 98],
            'rejected' => [12, 68],
            default => [45, 90],
        };

        $score = mt_rand($low, $high) + self::REVIEWER_BIAS[$reviewer];

        // Agus kadang memberi nilai ekstrem: bahan analisis konsistensi reviewer.
        if ($reviewer === 'agus' && mt_rand(1, 4) === 1) {
            $score = $status === 'rejected' ? mt_rand(5, 20) : mt_rand(90, 100);
        }

        return max(0, min(100, $score));
    }

    private function writeCsv(string $relative, array $rows): void
    {
        $path = base_path('dw/'.$relative);
        @mkdir(dirname($path), 0777, true);

        $handle = fopen($path, 'w');
        foreach ($rows as $row) {
            fputcsv($handle, $row, ';', '"', '\\', "\n");
        }
        fclose($handle);
    }
}
