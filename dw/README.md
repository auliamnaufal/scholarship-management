# Data sumber untuk data warehouse EduFund

Satu sumber: database operasional EduFund, `bursary_db` (MySQL). Isinya data fiktif Januari sampai 7 Oktober 2026, dibuat deterministik oleh `database/seeders/DwDummyDataSeeder.php` (seed tetap, hasilnya sama di mesin mana pun). Tidak ada CSV.

## Isi paket

| Berkas | Isi |
| --- | --- |
| `oltp/edufund_oltp_dump.sql` | Dump lengkap `bursary_db`. Dibuat otomatis, tinggal dipulihkan |
| `referensi/pemetaan_fakultas.csv` | Nilai `student_profiles.faculty` di OLTP -> nama fakultas baku (acuan transformasi, opsional) |
| `referensi/pemetaan_status.csv` | `applications.status` -> `dim_status` (nama dan kategori, opsional) |
| `kunci_jawaban.md` | Angka yang seharusnya dihasilkan DW: jumlah baris, Tabel 1-4, operasi OLAP. Untuk memeriksa hasil ETL |
| `hitung_kunci_jawaban.py` | Pembuat `kunci_jawaban.md` sekaligus 18 pemeriksaan konsistensi data |

## Memulihkan database

```bash
mysql -u root -p < dw/oltp/edufund_oltp_dump.sql     # membuat dan mengisi bursary_db
```

Akun aplikasi (kata sandi `password`): `coordinator1@example.com`, `reviewer1@example.com`, `staff1@example.com` (reviewer + koordinator), `student1@example.com`.

## Isi data

| Tabel | Baris | Catatan |
| --- | ---: | --- |
| `users` | 89 | 76 mahasiswa (termasuk 1 akun QA), 13 staf (termasuk 1 reviewer QA) |
| `student_profiles` | 76 | 4 fakultas, 12 program studi, angkatan 2021-2025 |
| `programs` | 26 | 25 program nyata + 1 program QA. Batas pendaftaran Feb-Nov 2026 |
| `applications` | 256 | 5 status, tanggal daftar 5 Jan - 7 Okt 2026 |
| `reviews` | 243 | 1-2 penilaian per aplikasi yang diputuskan atau sedang direview |
| `disbursements` | 126 | pencairan bertahap (maks 3 kali per aplikasi), sekitar sebulan sekali |

| Distribusi | Nilai |
| --- | --- |
| Status aplikasi | diterima 68, ditolak 114, dibatalkan 5, diajukan 51, sedang direview 18 |
| Pendaftaran per kuartal | Q1 70, Q2 75, Q3 105, Q4 6 (data berhenti 7 Okt) |
| Sumber dana | Dana Abadi Universitas, Dana Alumni, Hibah Pemerintah, Sponsor Perusahaan |
| Jenis program | `need_based` (kebutuhan) dan `merit_based` (prestasi) |

Alur nyata yang dipatuhi data: pendaftaran masuk sebelum batas waktu, penilaian setelah batas pendaftaran dan selesai sebelum batas review, pengumuman = batas + 21 hari, pencairan setelah pengumuman. Jumlah diterima tidak melebihi kuota, pencairan tidak melebihi dana per penerima (`budget / quota`), satu mahasiswa maksimal satu beasiswa per periode dan maksimal dua pendaftaran yang masih menunggu. Reviewer tidak pernah menilai program yang dikoordinasikannya sendiri.

## Tabel OLTP yang dipakai

| Tabel | Kolom penting untuk DW |
| --- | --- |
| `users` | `id`, `name`, `deleted_at` |
| `roles`, `model_has_roles` | peran `student`, `reviewer`, `coordinator` (satu user boleh punya dua peran) |
| `student_profiles` | `user_id`, `nim`, `faculty`, `study_program`, `year_enrolled`, `gpa`, `family_income` |
| `programs` | `id`, `name`, `type`, `funding_source`, `budget`, `quota`, `application_deadline`, `review_deadline`, `announcement_date`, `coordinator_id`, `deleted_at` |
| `applications` | `id`, `student_id`, `program_id`, `semester` (semester studi), `submission_date`, `status`, `awarded_amount` |
| `reviews` | `id`, `reviewer_id`, `application_id`, `score` (0-100), `created_at` (tanggal menilai) |
| `disbursements` | `id`, `application_id`, `seq_no`, `amount`, `disbursement_date` |

`applications.student_id` dan `reviews.reviewer_id` merujuk ke `users.id`. Mahasiswa dikenali lewat `student_profiles.user_id`. Status aplikasi: `submitted`, `under_review`, `approved`, `rejected`, `cancelled`.

## Masalah kualitas data yang sengaja dimasukkan

| Masalah | Letak | Jumlah |
| --- | --- | ---: |
| Akun, program, dan reviewer uji QA: NIM `QA0001`, program `Beasiswa Uji Coba QA`, `Reviewer Uji QA`. Tanpa transaksi, harus dibuang | `student_profiles`, `programs`, `users` | 1 + 1 + 1 |
| Nama fakultas tidak baku (`FIK`, `FEB`, `Ilmu Komputer`, `Ekonomi & Bisnis`, `Fak. Kedokteran`, `Teknik`), perlu dipetakan | `student_profiles.faculty` | 10 mahasiswa |
| Penghasilan keluarga kosong (`NULL`) | `student_profiles.family_income` | 3 mahasiswa |
| Program diarsipkan (`deleted_at` terisi) tetapi punya riwayat, jangan difilter | `programs` | 2 |
| Mahasiswa diarsipkan (`deleted_at` terisi) tetapi punya riwayat, jangan difilter | `users` | 2 |
| Aplikasi masih berjalan (`submitted`, `under_review`) tanpa keputusan akhir | `applications` | 69 |
| Status dalam kode bahasa Inggris, perlu diterjemahkan | `applications.status` | semua |
| Kode jenis dan semester tidak siap analisis: `need_based`/`merit_based`, semester studi berupa angka | `programs.type`, `applications.semester` | semua |

Atribut analisis yang tidak ada di OLTP dan dibentuk saat transformasi (proposal 2.6): `kelompok_ipk`, `kelompok_penghasilan`, `kuartal`, `semester_akademik`, `peran` reviewer, `dana_dijanjikan`, `dana_per_penerima`.

Semester akademik: Agustus-Januari = Ganjil (mis. Januari 2026 = Ganjil 2025/2026), Februari-Juli = Genap. Kuartal memakai kalender (Q1 = Januari-Maret).

## Jumlah yang diharapkan di DW

Dimuat: 75 mahasiswa, 25 program, 12 reviewer, 5 status, 126 `fact_pencairan`, 256 `fact_pendaftaran`, 243 `fact_penilaian`, 236 tanggal unik. Rincian, Tabel 1-4, dan operasi OLAP ada di `kunci_jawaban.md`.

## Membuat ulang data

```bash
php artisan migrate:fresh --seeder=DwDummyDataSeeder --seed    # menimpa seluruh isi database di .env
python3 dw/hitung_kunci_jawaban.py --host 127.0.0.1 --port 3306 --user root --db bursary_db
```
