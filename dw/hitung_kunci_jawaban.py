#!/usr/bin/env python3
"""Hitung "kunci jawaban" data warehouse EduFund langsung dari database OLTP (bursary_db).

Ditulis terpisah dari ETL: skrip ini menerapkan aturan transformasi proposal pada
data sumber, memeriksa konsistensi data, lalu menulis dw/kunci_jawaban.md.
Hasil ETL PDI di data warehouse seharusnya sama dengan angka di berkas itu.

Pemakaian:  python3 dw/hitung_kunci_jawaban.py [--host 127.0.0.1 --port 3306 --user root --db bursary_db]
Perlu klien `mysql` di PATH.
"""
import argparse
import csv
import subprocess
from collections import Counter, defaultdict
from datetime import date
from pathlib import Path

DW = Path(__file__).resolve().parent
QA_NIM, QA_PROGRAM, QA_REVIEWER = "QA0001", "Beasiswa Uji Coba QA", "Reviewer Uji QA"
CUTOFF = date(2026, 10, 7)

ap = argparse.ArgumentParser()
ap.add_argument("--host", default="127.0.0.1")
ap.add_argument("--port", default="3306")
ap.add_argument("--user", default="root")
ap.add_argument("--password", default="")
ap.add_argument("--db", default="bursary_db")
args = ap.parse_args()


def sql(query):
    cmd = ["mysql", f"-h{args.host}", f"-P{args.port}", f"-u{args.user}", "-B", "-N", "--raw", args.db, "-e", query]
    if args.password:
        cmd.insert(4, f"-p{args.password}")
    out = subprocess.run(cmd, capture_output=True, text=True, check=True).stdout
    return [line.split("\t") for line in out.splitlines()]


def d(text):
    return date.fromisoformat(text[:10])


def rupiah(n):
    return "Rp " + f"{int(n):,}".replace(",", ".")


def quarter(x):
    return f"Q{(x.month - 1) // 3 + 1}"


def semester_akademik(x):
    if x.month >= 8:
        return f"Ganjil {x.year}/{x.year + 1}"
    if x.month == 1:
        return f"Ganjil {x.year - 1}/{x.year}"
    return f"Genap {x.year - 1}/{x.year}"


def avg(values):
    return sum(values) / len(values) if values else None


def fmt1(x):
    return "-" if x is None else f"{x:.1f}".replace(".", ",")


def pct(a, b):
    return f"{100 * a / b:.1f}%".replace(".", ",") if b else "-"


faculty_map = {r["nilai_di_oltp"]: r["fakultas_baku"] for r in csv.DictReader(open(DW / "referensi/pemetaan_fakultas.csv", encoding="utf-8"), delimiter=";")}
FAC_SHORT = {"Fakultas Ilmu Komputer": "FIK", "Fakultas Ekonomi dan Bisnis": "FEB", "Fakultas Kedokteran": "FK", "Fakultas Teknik": "FT"}
FAC_ORDER = ["FEB", "FIK", "FK", "FT"]
STATUS = {"approved": "Diterima", "rejected": "Ditolak", "cancelled": "Dibatalkan", "submitted": "Diajukan", "under_review": "Sedang direview"}

# ------------------------------------------------------------------ master
students = {}
all_students = sql("select u.id,p.nim,u.name,p.faculty,p.study_program,p.year_enrolled,p.gpa,p.family_income,u.deleted_at from student_profiles p join users u on u.id=p.user_id")
for uid, nim, name, faculty, prodi, year, gpa, income, deleted in all_students:
    students[int(uid)] = dict(uid=int(uid), nim=nim, name=name, faculty=faculty, prodi=prodi, year=int(year), gpa=float(gpa),
                              income=None if income == "NULL" else float(income), archived=deleted != "NULL")
real_students = {k: v for k, v in students.items() if v["nim"] != QA_NIM}
unmapped = sorted({s["faculty"] for s in real_students.values() if s["faculty"] not in faculty_map})
for s in real_students.values():
    s["fak"] = faculty_map.get(s["faculty"])

programs = {}
all_programs = sql("select id,name,type,funding_source,budget,quota,application_deadline,review_deadline,announcement_date,coordinator_id,deleted_at from programs")
for pid, name, ptype, funding, budget, quota, dl, rd, an, coord, deleted in all_programs:
    programs[int(pid)] = dict(id=int(pid), name=name, jenis="Berbasis kebutuhan" if ptype == "need_based" else "Berbasis prestasi", funding=funding,
                              budget=float(budget), quota=int(quota), award=float(budget) // int(quota), deadline=d(dl), review_deadline=d(rd),
                              announce=d(an), coord=int(coord), archived=deleted != "NULL")
real_programs = {k: v for k, v in programs.items() if v["name"] != QA_PROGRAM}

roles = defaultdict(set)
staff_names = {}
for uid, name, role in sql("select u.id,u.name,r.name from users u join model_has_roles m on m.model_id=u.id join roles r on r.id=m.role_id"):
    roles[int(uid)].add(role)
    staff_names[int(uid)] = name
staff = {uid: ("Reviewer & Koordinator" if rs >= {"reviewer", "coordinator"} else ("Reviewer" if "reviewer" in rs else "Koordinator"))
         for uid, rs in roles.items() if rs & {"reviewer", "coordinator"}}
real_staff = {uid: p for uid, p in staff.items() if staff_names[uid] != QA_REVIEWER}

apps = {}
for aid, sid, pid, sem, sdate, status, awarded, cancelled in sql("select id,student_id,program_id,semester,submission_date,status,awarded_amount,cancelled_at from applications"):
    apps[int(aid)] = dict(id=int(aid), sid=int(sid), pid=int(pid), sem=int(sem), date=d(sdate), status=status, awarded=None if awarded == "NULL" else float(awarded))

reviews = [dict(id=int(r[0]), aid=int(r[1]), rid=int(r[2]), score=int(r[3]), date=d(r[4]), created=r[4]) for r in
           sql("select id,application_id,reviewer_id,score,created_at from reviews")]
disb = [dict(id=int(r[0]), aid=int(r[1]), seq=int(r[2]), amount=float(r[3]), date=d(r[4])) for r in
        sql("select id,application_id,seq_no,amount,disbursement_date from disbursements")]

# ------------------------------------------------------------------- checks
checks = []


def check(label, ok, detail=""):
    checks.append((label, ok, detail))


qa_ids = {s["uid"] for s in students.values() if s["nim"] == QA_NIM}
qa_pids = {p["id"] for p in programs.values() if p["name"] == QA_PROGRAM}
qa_staff = {uid for uid, n in staff_names.items() if n == QA_REVIEWER}
check("Akun, program, dan reviewer QA tidak punya transaksi",
      not any(a["sid"] in qa_ids or a["pid"] in qa_pids for a in apps.values()) and not any(r["rid"] in qa_staff for r in reviews))
check("Semua nama fakultas di OLTP bisa dipetakan", not unmapped, ", ".join(unmapped))
check("Pendaftaran dikirim sebelum batas waktu program", all(a["date"] <= programs[a["pid"]]["deadline"] for a in apps.values()))
check("Tanggal transaksi tidak melewati 7 Oktober 2026",
      all(a["date"] <= CUTOFF for a in apps.values()) and all(r["date"] <= CUTOFF for r in reviews) and all(x["date"] <= CUTOFF for x in disb))

approved_per_program = Counter(a["pid"] for a in apps.values() if a["status"] == "approved")
check("Jumlah diterima per program tidak melebihi kuota", all(n <= programs[p]["quota"] for p, n in approved_per_program.items()))

by_student_period = Counter()
for a in apps.values():
    if a["status"] == "approved":
        by_student_period[(a["sid"], 1 if programs[a["pid"]]["announce"].month <= 7 else 2)] += 1
check("Satu mahasiswa maksimal satu beasiswa per periode (Jan-Jul / Agu-Des)", max(by_student_period.values(), default=0) <= 1)
open_per = Counter(a["sid"] for a in apps.values() if a["status"] in ("submitted", "under_review"))
check("Satu mahasiswa maksimal dua pendaftaran yang masih menunggu", max(open_per.values(), default=0) <= 2)
check("Aplikasi diterima punya awarded_amount, yang lain tidak", all((a["awarded"] is not None) == (a["status"] == "approved") for a in apps.values()))

paid = Counter()
for x in disb:
    paid[x["aid"]] += x["amount"]
check("Pencairan hanya untuk aplikasi diterima", all(apps[x["aid"]]["status"] == "approved" for x in disb))
check("Total pencairan per aplikasi tidak melebihi awarded_amount", all(paid[a] <= apps[a]["awarded"] for a in paid))
check("Pencairan terjadi setelah tanggal pengumuman program", all(x["date"] > programs[apps[x["aid"]]["pid"]]["announce"] for x in disb))
paid_prog = Counter()
for x in disb:
    paid_prog[apps[x["aid"]]["pid"]] += x["amount"]
check("Total pencairan per program tidak melebihi anggaran", all(v <= programs[p]["budget"] for p, v in paid_prog.items()))

check("Penilaian hanya untuk aplikasi diterima, ditolak, atau sedang direview", all(apps[r["aid"]]["status"] in ("approved", "rejected", "under_review") for r in reviews))
check("Reviewer tidak menilai program yang dikoordinasikannya sendiri", all(programs[apps[r["aid"]]["pid"]]["coord"] != r["rid"] for r in reviews))
check("Penilaian terjadi setelah batas pendaftaran program", all(r["date"] > programs[apps[r["aid"]]["pid"]]["deadline"] for r in reviews))
check("Penilaian aplikasi yang diputuskan selesai sebelum batas review", all(
    r["date"] <= programs[apps[r["aid"]]["pid"]]["review_deadline"] for r in reviews if apps[r["aid"]]["status"] in ("approved", "rejected")))
check("Setiap aplikasi diputuskan punya minimal satu penilaian", all(
    any(r["aid"] == a["id"] for r in reviews) for a in apps.values() if a["status"] in ("approved", "rejected")))
check("Program dan mahasiswa yang diarsipkan masih punya riwayat", any(programs[a["pid"]]["archived"] for a in apps.values()) and any(students[a["sid"]]["archived"] for a in apps.values()))

# --------------------------------------------------------------- fakta (DW)
f_daftar = [dict(a, status=STATUS[a["status"]], nim=students[a["sid"]]["nim"], program=a["pid"]) for a in apps.values()]
f_cair = [dict(x, nim=students[apps[x["aid"]]["sid"]]["nim"], program=apps[x["aid"]]["pid"], sid=apps[x["aid"]]["sid"]) for x in disb]
f_nilai = [dict(r, status=STATUS[apps[r["aid"]]["status"]], sid=apps[r["aid"]]["sid"], program=apps[r["aid"]]["pid"], reviewer=staff_names[r["rid"]]) for r in reviews]


def fak(sid):
    return FAC_SHORT[students[sid]["fak"]]


# ------------------------------------------------------------------ laporan
out = []
w = out.append
w("# Kunci jawaban data warehouse EduFund\n")
w("Dihitung oleh `dw/hitung_kunci_jawaban.py` langsung dari database OLTP `bursary_db`, memakai aturan transformasi proposal. "
  "Hasil ETL di data warehouse seharusnya sama dengan angka di bawah ini. Dibuat otomatis; jangan diedit manual.\n")
w("## Pemeriksaan konsistensi data sumber\n")
w("| Pemeriksaan | Hasil |\n| --- | --- |")
for label, ok, detail in checks:
    w(f"| {label} | {'LULUS' if ok else 'GAGAL ' + detail} |")

w("\n## Jumlah baris yang diharapkan\n")
all_dates = {f["date"] for f in f_daftar + f_cair + f_nilai}
w("| Sumber | Tabel tujuan | Dibaca | Dimuat | Ditolak | Catatan |\n| --- | --- | ---: | ---: | ---: | --- |")
rows = [
    ("student_profiles + users", "dim_mahasiswa", len(students), len(real_students), len(students) - len(real_students), "buang akun uji QA; akun yang diarsipkan tetap dimuat"),
    ("programs", "dim_program", len(programs), len(real_programs), len(programs) - len(real_programs), "buang program uji QA; program yang diarsipkan tetap dimuat"),
    ("daftar status", "dim_status", 5, 5, 0, "Diterima, Ditolak, Dibatalkan, Diajukan, Sedang direview"),
    ("users + roles", "dim_reviewer", len(staff), len(real_staff), len(staff) - len(real_staff), "hanya reviewer & koordinator; buang akun uji QA"),
    ("disbursements", "fact_pencairan", len(disb), len(f_cair), 0, ""),
    ("applications", "fact_pendaftaran", len(apps), len(f_daftar), 0, ""),
    ("reviews", "fact_penilaian", len(reviews), len(f_nilai), 0, ""),
]
for row in rows:
    w("| " + " | ".join(str(c) for c in row) + " |")
w(f"| tanggal dari ketiga fakta | dim_waktu | - | {len(all_dates)} | 0 | tanggal unik yang dipakai fakta (kalender penuh Jan-Des 2026 juga boleh) |")
w(f"\nTotal: fact_pencairan **{len(f_cair)}**, fact_pendaftaran **{len(f_daftar)}**, fact_penilaian **{len(f_nilai)}**; "
  f"{len(real_students)} mahasiswa, {len(real_programs)} program, {len(real_staff)} reviewer, 5 status.\n")
w("Catatan kualitas data yang harus ditangani ETL: "
  f"{sum(1 for s in real_students.values() if s['faculty'] not in FAC_SHORT)} mahasiswa dengan nama fakultas tidak baku, "
  f"{sum(1 for s in real_students.values() if s['income'] is None)} mahasiswa tanpa data penghasilan (kelompok_penghasilan = tidak diketahui), "
  f"{sum(1 for p in real_programs.values() if p['archived'])} program dan {sum(1 for s in real_students.values() if s['archived'])} mahasiswa yang diarsipkan (`deleted_at` terisi).\n")

# --- tabel 1
w("## Tabel 1. Dana dicairkan per kuartal, sumber dana, dan fakultas (2026)\n")
cell = defaultdict(float)
for f in f_cair:
    cell[(quarter(f["date"]), programs[f["program"]]["funding"], fak(f["sid"]))] += f["amount"]
w("| Kuartal | Sumber dana | " + " | ".join(FAC_ORDER) + " | Total |\n| --- | --- | " + " | ".join(["---:"] * (len(FAC_ORDER) + 1)) + " |")
for q in ["Q1", "Q2", "Q3", "Q4"]:
    sources = sorted({k[1] for k in cell if k[0] == q})
    for s in sources:
        vals = [cell.get((q, s, fk), 0) for fk in FAC_ORDER]
        w(f"| {q} | {s} | " + " | ".join(rupiah(v) if v else "-" for v in vals) + f" | {rupiah(sum(vals))} |")
    if sources:
        vals = [sum(cell.get((q, s, fk), 0) for s in sources) for fk in FAC_ORDER]
        w(f"| **Total {q}** | | " + " | ".join(f"**{rupiah(v)}**" if v else "**-**" for v in vals) + f" | **{rupiah(sum(vals))}** |")
fac_tot = [sum(v for k, v in cell.items() if k[2] == fk) for fk in FAC_ORDER]
w("| **Total** | | " + " | ".join(f"**{rupiah(v)}**" for v in fac_tot) + f" | **{rupiah(sum(fac_tot))}** |")
w(f"\n{len(f_cair)} transaksi, {rupiah(sum(f['amount'] for f in f_cair))}, {len({f['sid'] for f in f_cair})} mahasiswa penerima.\n")
by_src = Counter()
for f in f_cair:
    by_src[programs[f["program"]]["funding"]] += f["amount"]
w("Per sumber dana: " + "; ".join(f"{k} {rupiah(v)}" for k, v in sorted(by_src.items())) + "\n")

# --- tabel 2
w("## Tabel 2. Jumlah pendaftar per kuartal, jenis beasiswa, dan fakultas (2026)\n")
w("| Kuartal | Jenis | " + " | ".join(FAC_ORDER) + " | Total | Diterima | % Diterima |\n| --- | --- | " + " | ".join(["---:"] * (len(FAC_ORDER) + 3)) + " |")
for q in ["Q1", "Q2", "Q3", "Q4"]:
    rows_q = [f for f in f_daftar if quarter(f["date"]) == q]
    for jenis in ["Berbasis kebutuhan", "Berbasis prestasi"]:
        sub = [f for f in rows_q if programs[f["program"]]["jenis"] == jenis]
        per = [sum(1 for f in sub if fak(f["sid"]) == fk) for fk in FAC_ORDER]
        acc = sum(f["status"] == "Diterima" for f in sub)
        w(f"| {q} | {jenis} | " + " | ".join(str(v) if v else "-" for v in per) + f" | {len(sub)} | {acc} | {pct(acc, len(sub))} |")
    per = [sum(1 for f in rows_q if fak(f["sid"]) == fk) for fk in FAC_ORDER]
    acc = sum(f["status"] == "Diterima" for f in rows_q)
    w(f"| **Total {q}** | | " + " | ".join(f"**{v}**" if v else "**-**" for v in per) + f" | **{len(rows_q)}** | **{acc}** | **{pct(acc, len(rows_q))}** |")
per = [sum(1 for f in f_daftar if fak(f["sid"]) == fk) for fk in FAC_ORDER]
acc_all = sum(f["status"] == "Diterima" for f in f_daftar)
w("| **Total** | | " + " | ".join(f"**{v}**" for v in per) + f" | **{len(f_daftar)}** | **{acc_all}** | **{pct(acc_all, len(f_daftar))}** |")
cnt = Counter(f["status"] for f in f_daftar)
w("\nPer status akhir: " + ", ".join(f"{k} {v}" for k, v in sorted(cnt.items())))
dijanjikan = sum(programs[f["program"]]["award"] for f in f_daftar if f["status"] == "Diterima")
w(f"\nDana dijanjikan (pendaftaran diterima x dana_per_penerima): **{rupiah(dijanjikan)}**\n")
bands, bands_acc = Counter(), Counter()
for f in f_daftar:
    inc = students[f["sid"]]["income"]
    band = "Tidak diketahui" if inc is None else ("< Rp 5 jt" if inc < 5_000_000 else ("Rp 5 - 10 jt" if inc <= 10_000_000 else "> Rp 10 jt"))
    bands[band] += 1
    bands_acc[band] += f["status"] == "Diterima"
w("Per kelompok penghasilan: " + "; ".join(f"{b}: {bands_acc[b]} dari {bands[b]} diterima" for b in ["< Rp 5 jt", "Rp 5 - 10 jt", "> Rp 10 jt", "Tidak diketahui"] if bands[b]) + "\n")

# --- tabel 3
w("## Tabel 3. Rata-rata skor reviewer per kuartal, jenis beasiswa, dan fakultas pendaftar (2026)\n")
w("| Kuartal | Jenis | " + " | ".join(FAC_ORDER) + " | Rata-rata | Jumlah |\n| --- | --- | " + " | ".join(["---:"] * (len(FAC_ORDER) + 2)) + " |")
for q in ["Q1", "Q2", "Q3", "Q4"]:
    rows_q = [f for f in f_nilai if quarter(f["date"]) == q]
    for jenis in ["Berbasis kebutuhan", "Berbasis prestasi"]:
        sub = [f for f in rows_q if programs[f["program"]]["jenis"] == jenis]
        per = [avg([f["score"] for f in sub if fak(f["sid"]) == fk]) for fk in FAC_ORDER]
        w(f"| {q} | {jenis} | " + " | ".join(fmt1(v) for v in per) + f" | {fmt1(avg([f['score'] for f in sub]))} | {len(sub)} |")
    per = [avg([f["score"] for f in rows_q if fak(f["sid"]) == fk]) for fk in FAC_ORDER]
    w(f"| **Total {q}** | | " + " | ".join(f"**{fmt1(v)}**" for v in per) + f" | **{fmt1(avg([f['score'] for f in rows_q]))}** | **{len(rows_q)}** |")
per = [avg([f["score"] for f in f_nilai if fak(f["sid"]) == fk]) for fk in FAC_ORDER]
w("| **Total** | | " + " | ".join(f"**{fmt1(v)}**" for v in per) + f" | **{fmt1(avg([f['score'] for f in f_nilai]))}** | **{len(f_nilai)}** |")
by_status = defaultdict(list)
for f in f_nilai:
    by_status[f["status"]].append(f["score"])
w("\nRata-rata skor per keputusan akhir: " + "; ".join(f"{k} {fmt1(avg(v))} ({len(v)} nilai)" for k, v in sorted(by_status.items())) + "\n")

# --- tabel 4
w("## Tabel 4. Drill-down per reviewer\n")
w("| Reviewer | Peran | Jumlah | Rata-rata | Terendah | Tertinggi |\n| --- | --- | ---: | ---: | ---: | ---: |")
per_rev = defaultdict(list)
for f in f_nilai:
    per_rev[f["rid"]].append(f["score"])
for rid, scores in sorted(per_rev.items(), key=lambda kv: -len(kv[1])):
    w(f"| {staff_names[rid]} | {staff[rid]} | {len(scores)} | {fmt1(avg(scores))} | {min(scores)} | {max(scores)} |")
idle = [staff_names[u] for u in real_staff if u not in per_rev]
if idle:
    w(f"\nReviewer tanpa penilaian: {', '.join(idle)}")

# --- olap
w("\n## Operasi OLAP\n")
sem = defaultdict(float)
for f in f_cair:
    sem[semester_akademik(f["date"])] += f["amount"]
w("**Roll-up (pencairan per semester akademik):** " + "; ".join(f"{k}: {rupiah(v)}" for k, v in sorted(sem.items())) + "\n")
prodi = defaultdict(float)
for f in f_cair:
    s = students[f["sid"]]
    if s["fak"] == "Fakultas Teknik":
        prodi[s["prodi"]] += f["amount"]
w("**Drill-down (Fakultas Teknik ke program studi):** " + "; ".join(f"{k}: {rupiah(v)}" for k, v in sorted(prodi.items())) + "\n")
hib = defaultdict(float)
for f in f_cair:
    if programs[f["program"]]["funding"] == "Hibah Pemerintah":
        hib[quarter(f["date"])] += f["amount"]
w("**Slice (sumber dana = Hibah Pemerintah):** " + "; ".join(f"{k}: {rupiah(v)}" for k, v in sorted(hib.items())) + "\n")
dice = [f for f in f_daftar if quarter(f["date"]) in ("Q1", "Q2") and programs[f["program"]]["jenis"] == "Berbasis kebutuhan" and fak(f["sid"]) in ("FEB", "FT")]
w(f"**Dice (Q1-Q2, berbasis kebutuhan, FEB & FT):** {len(dice)} pendaftar, {sum(f['status'] == 'Diterima' for f in dice)} diterima\n")
w(f"**Drill-across (dana dijanjikan vs dicairkan):** dijanjikan {rupiah(dijanjikan)}, dicairkan {rupiah(sum(f['amount'] for f in f_cair))}\n")

(DW / "kunci_jawaban.md").write_text("\n".join(out) + "\n", encoding="utf-8")
failed = [c for c in checks if not c[1]]
print(f"kunci_jawaban.md ditulis; pemeriksaan: {len(checks) - len(failed)}/{len(checks)} lulus")
for label, _, detail in failed:
    print("GAGAL:", label, detail)
