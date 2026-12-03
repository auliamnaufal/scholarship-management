# Kunci jawaban data warehouse EduFund

Dihitung oleh `dw/hitung_kunci_jawaban.py` langsung dari database OLTP `bursary_db`, memakai aturan transformasi proposal. Hasil ETL di data warehouse seharusnya sama dengan angka di bawah ini. Dibuat otomatis; jangan diedit manual.

## Pemeriksaan konsistensi data sumber

| Pemeriksaan | Hasil |
| --- | --- |
| Akun, program, dan reviewer QA tidak punya transaksi | LULUS |
| Semua nama fakultas di OLTP bisa dipetakan | LULUS |
| Pendaftaran dikirim sebelum batas waktu program | LULUS |
| Tanggal transaksi tidak melewati 7 Oktober 2026 | LULUS |
| Jumlah diterima per program tidak melebihi kuota | LULUS |
| Satu mahasiswa maksimal satu beasiswa per periode (Jan-Jul / Agu-Des) | LULUS |
| Satu mahasiswa maksimal dua pendaftaran yang masih menunggu | LULUS |
| Aplikasi diterima punya awarded_amount, yang lain tidak | LULUS |
| Pencairan hanya untuk aplikasi diterima | LULUS |
| Total pencairan per aplikasi tidak melebihi awarded_amount | LULUS |
| Pencairan terjadi setelah tanggal pengumuman program | LULUS |
| Total pencairan per program tidak melebihi anggaran | LULUS |
| Penilaian hanya untuk aplikasi diterima, ditolak, atau sedang direview | LULUS |
| Reviewer tidak menilai program yang dikoordinasikannya sendiri | LULUS |
| Penilaian terjadi setelah batas pendaftaran program | LULUS |
| Penilaian aplikasi yang diputuskan selesai sebelum batas review | LULUS |
| Setiap aplikasi diputuskan punya minimal satu penilaian | LULUS |
| Program dan mahasiswa yang diarsipkan masih punya riwayat | LULUS |

## Jumlah baris yang diharapkan

| Sumber | Tabel tujuan | Dibaca | Dimuat | Ditolak | Catatan |
| --- | --- | ---: | ---: | ---: | --- |
| student_profiles + users | dim_mahasiswa | 76 | 75 | 1 | buang akun uji QA; akun yang diarsipkan tetap dimuat |
| programs | dim_program | 26 | 25 | 1 | buang program uji QA; program yang diarsipkan tetap dimuat |
| daftar status | dim_status | 5 | 5 | 0 | Diterima, Ditolak, Dibatalkan, Diajukan, Sedang direview |
| users + roles | dim_reviewer | 13 | 12 | 1 | hanya reviewer & koordinator; buang akun uji QA |
| disbursements | fact_pencairan | 126 | 126 | 0 |  |
| applications | fact_pendaftaran | 256 | 256 | 0 |  |
| reviews | fact_penilaian | 243 | 243 | 0 |  |
| tanggal dari ketiga fakta | dim_waktu | - | 236 | 0 | tanggal unik yang dipakai fakta (kalender penuh Jan-Des 2026 juga boleh) |

Total: fact_pencairan **126**, fact_pendaftaran **256**, fact_penilaian **243**; 75 mahasiswa, 25 program, 12 reviewer, 5 status.

Catatan kualitas data yang harus ditangani ETL: 10 mahasiswa dengan nama fakultas tidak baku, 3 mahasiswa tanpa data penghasilan (kelompok_penghasilan = tidak diketahui), 2 program dan 2 mahasiswa yang diarsipkan (`deleted_at` terisi).

## Tabel 1. Dana dicairkan per kuartal, sumber dana, dan fakultas (2026)

| Kuartal | Sumber dana | FEB | FIK | FK | FT | Total |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| Q1 | Dana Abadi Universitas | Rp 9.900.000 | - | - | Rp 6.600.000 | Rp 16.500.000 |
| Q1 | Dana Alumni | Rp 1.000.000 | Rp 2.000.000 | Rp 1.000.000 | Rp 1.000.000 | Rp 5.000.000 |
| Q1 | Sponsor Perusahaan | - | Rp 2.000.000 | - | - | Rp 2.000.000 |
| **Total Q1** | | **Rp 10.900.000** | **Rp 4.000.000** | **Rp 1.000.000** | **Rp 7.600.000** | **Rp 23.500.000** |
| Q2 | Dana Abadi Universitas | Rp 10.500.000 | Rp 3.900.000 | Rp 2.600.000 | Rp 6.600.000 | Rp 23.600.000 |
| Q2 | Dana Alumni | Rp 4.600.000 | Rp 3.500.000 | Rp 6.100.000 | Rp 4.600.000 | Rp 18.800.000 |
| Q2 | Hibah Pemerintah | Rp 6.000.000 | Rp 10.000.000 | - | Rp 16.000.000 | Rp 32.000.000 |
| Q2 | Sponsor Perusahaan | Rp 1.600.000 | Rp 5.200.000 | Rp 3.200.000 | Rp 24.400.000 | Rp 34.400.000 |
| **Total Q2** | | **Rp 22.700.000** | **Rp 22.600.000** | **Rp 11.900.000** | **Rp 51.600.000** | **Rp 108.800.000** |
| Q3 | Dana Abadi Universitas | Rp 12.500.000 | Rp 9.900.000 | - | Rp 11.900.000 | Rp 34.300.000 |
| Q3 | Dana Alumni | Rp 11.200.000 | Rp 3.300.000 | Rp 5.000.000 | Rp 3.300.000 | Rp 22.800.000 |
| Q3 | Hibah Pemerintah | Rp 7.500.000 | Rp 2.000.000 | - | Rp 14.500.000 | Rp 24.000.000 |
| Q3 | Sponsor Perusahaan | Rp 8.000.000 | Rp 12.800.000 | Rp 3.200.000 | Rp 6.400.000 | Rp 30.400.000 |
| **Total Q3** | | **Rp 39.200.000** | **Rp 28.000.000** | **Rp 8.200.000** | **Rp 36.100.000** | **Rp 111.500.000** |
| Q4 | Dana Abadi Universitas | - | - | - | Rp 4.000.000 | Rp 4.000.000 |
| Q4 | Dana Alumni | - | Rp 2.500.000 | - | Rp 3.300.000 | Rp 5.800.000 |
| **Total Q4** | | **-** | **Rp 2.500.000** | **-** | **Rp 7.300.000** | **Rp 9.800.000** |
| **Total** | | **Rp 72.800.000** | **Rp 57.100.000** | **Rp 21.100.000** | **Rp 102.600.000** | **Rp 253.600.000** |

126 transaksi, Rp 253.600.000, 49 mahasiswa penerima.

Per sumber dana: Dana Abadi Universitas Rp 78.400.000; Dana Alumni Rp 52.400.000; Hibah Pemerintah Rp 56.000.000; Sponsor Perusahaan Rp 66.800.000

## Tabel 2. Jumlah pendaftar per kuartal, jenis beasiswa, dan fakultas (2026)

| Kuartal | Jenis | FEB | FIK | FK | FT | Total | Diterima | % Diterima |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Q1 | Berbasis kebutuhan | 11 | 11 | 3 | 16 | 41 | 17 | 41,5% |
| Q1 | Berbasis prestasi | 8 | 7 | 5 | 9 | 29 | 12 | 41,4% |
| **Total Q1** | | **19** | **18** | **8** | **25** | **70** | **29** | **41,4%** |
| Q2 | Berbasis kebutuhan | 14 | 10 | 2 | 13 | 39 | 12 | 30,8% |
| Q2 | Berbasis prestasi | 9 | 6 | 7 | 14 | 36 | 12 | 33,3% |
| **Total Q2** | | **23** | **16** | **9** | **27** | **75** | **24** | **32,0%** |
| Q3 | Berbasis kebutuhan | 21 | 8 | 3 | 17 | 49 | 5 | 10,2% |
| Q3 | Berbasis prestasi | 19 | 9 | 8 | 20 | 56 | 10 | 17,9% |
| **Total Q3** | | **40** | **17** | **11** | **37** | **105** | **15** | **14,3%** |
| Q4 | Berbasis kebutuhan | 3 | 2 | - | - | 5 | 0 | 0,0% |
| Q4 | Berbasis prestasi | - | 1 | - | - | 1 | 0 | 0,0% |
| **Total Q4** | | **3** | **3** | **-** | **-** | **6** | **0** | **0,0%** |
| **Total** | | **85** | **54** | **28** | **89** | **256** | **68** | **26,6%** |

Per status akhir: Diajukan 51, Dibatalkan 5, Diterima 68, Ditolak 114, Sedang direview 18

Dana dijanjikan (pendaftaran diterima x dana_per_penerima): **Rp 429.500.000**

Per kelompok penghasilan: < Rp 5 jt: 50 dari 202 diterima; Rp 5 - 10 jt: 12 dari 36 diterima; > Rp 10 jt: 4 dari 14 diterima; Tidak diketahui: 2 dari 4 diterima

## Tabel 3. Rata-rata skor reviewer per kuartal, jenis beasiswa, dan fakultas pendaftar (2026)

| Kuartal | Jenis | FEB | FIK | FK | FT | Rata-rata | Jumlah |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Q1 | Berbasis kebutuhan | 60,1 | 66,6 | 24,0 | 77,6 | 66,0 | 29 |
| Q1 | Berbasis prestasi | 59,8 | 60,7 | 50,0 | 50,5 | 54,6 | 23 |
| **Total Q1** | | **60,0** | **63,4** | **46,8** | **67,4** | **61,0** | **52** |
| Q2 | Berbasis kebutuhan | 51,4 | 56,1 | 45,8 | 40,6 | 48,0 | 58 |
| Q2 | Berbasis prestasi | 54,2 | 60,6 | 65,2 | 59,2 | 59,0 | 39 |
| **Total Q2** | | **52,5** | **57,8** | **56,4** | **47,5** | **52,4** | **97** |
| Q3 | Berbasis kebutuhan | 50,0 | 50,9 | 24,0 | 56,9 | 51,6 | 34 |
| Q3 | Berbasis prestasi | 59,5 | 65,6 | 62,9 | 52,2 | 58,3 | 44 |
| **Total Q3** | | **54,2** | **58,7** | **58,0** | **54,1** | **55,4** | **78** |
| Q4 | Berbasis kebutuhan | 79,0 | - | - | 48,0 | 63,5 | 2 |
| Q4 | Berbasis prestasi | 57,3 | 68,2 | 62,7 | 78,8 | 67,7 | 14 |
| **Total Q4** | | **62,8** | **68,2** | **62,7** | **72,6** | **67,2** | **16** |
| **Total** | | **55,3** | **60,0** | **54,9** | **55,0** | **56,2** | **243** |

Rata-rata skor per keputusan akhir: Diterima 84,0 (78 nilai); Ditolak 38,9 (142 nilai); Sedang direview 68,7 (23 nilai)

## Tabel 4. Drill-down per reviewer

| Reviewer | Peran | Jumlah | Rata-rata | Terendah | Tertinggi |
| --- | --- | ---: | ---: | ---: | ---: |
| Dewi Lestari | Reviewer | 42 | 63,8 | 19 | 100 |
| Agus Wijaya | Reviewer & Koordinator | 32 | 52,1 | 16 | 96 |
| Hadi Wibowo | Reviewer | 30 | 43,0 | 11 | 79 |
| Nabila Mayasari | Koordinator | 28 | 46,1 | 5 | 90 |
| Ratna Sari Dewi | Reviewer | 24 | 56,2 | 13 | 93 |
| Rina Kusumawati | Reviewer | 23 | 54,1 | 14 | 93 |
| Siska Halima Purwanti | Reviewer & Koordinator | 18 | 73,7 | 16 | 99 |
| Budi Santoso | Koordinator | 14 | 61,0 | 24 | 100 |
| Eko Prasetyo | Reviewer & Koordinator | 11 | 63,9 | 15 | 94 |
| Budi Drajat Sitompul | Koordinator | 7 | 84,1 | 57 | 97 |
| Lestari Handayani | Reviewer & Koordinator | 7 | 53,9 | 17 | 87 |
| Yusuf Maulana | Koordinator | 7 | 40,1 | 8 | 88 |

## Operasi OLAP

**Roll-up (pencairan per semester akademik):** Ganjil 2026/2027: Rp 96.200.000; Genap 2025/2026: Rp 157.400.000

**Drill-down (Fakultas Teknik ke program studi):** Teknik Elektro: Rp 24.400.000; Teknik Mesin: Rp 26.500.000; Teknik Sipil: Rp 51.700.000

**Slice (sumber dana = Hibah Pemerintah):** Q2: Rp 32.000.000; Q3: Rp 24.000.000

**Dice (Q1-Q2, berbasis kebutuhan, FEB & FT):** 54 pendaftar, 21 diterima

**Drill-across (dana dijanjikan vs dicairkan):** dijanjikan Rp 429.500.000, dicairkan Rp 253.600.000

