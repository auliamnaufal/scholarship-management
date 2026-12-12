<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use PDO;
use Throwable;

/**
 * Dashboard analitik data warehouse EduFund.
 *
 * Seluruh angka dihitung dari kueri SQL yang dijalankan langsung ke basis data
 * data warehouse (MySQL, koneksi "dw"). Peramban tidak menyimpan data apa pun;
 * ia hanya mengirim kueri SELECT dan menerima baris hasilnya.
 */
class WarehouseController extends Controller
{
    /** Tabel data warehouse yang boleh dibaca dashboard. */
    private const TABLES = [
        'dim_waktu', 'dim_mahasiswa', 'dim_program', 'dim_status', 'dim_reviewer',
        'fact_pencairan', 'fact_pendaftaran', 'fact_penilaian',
        'agg_pencairan_kuartal', 'meta_etl',
    ];

    public function index(): View
    {
        return view('coordinator.warehouse', ['builtAt' => $this->builtAt()]);
    }

    /**
     * Jalankan satu kueri SELECT pada data warehouse dan kembalikan hasilnya.
     *
     * Bentuk respons meniru hasil sql.js ({columns, values}) agar kode dashboard
     * di peramban tidak perlu mengubah cara membaca baris.
     */
    public function query(Request $request): JsonResponse
    {
        $data = $request->validate(['sql' => ['required', 'string', 'max:6000']]);
        $sql = rtrim(trim($data['sql']), ';');
        $this->assertReadOnly($sql);

        try {
            $pdo = DB::connection('dw')->getPdo();
            $stmt = $pdo->query($sql);
        } catch (Throwable $e) {
            report($e);

            abort(422, 'Kueri gagal dijalankan pada data warehouse.');
        }

        $columns = [];
        $casts = [];
        for ($i = 0; $i < $stmt->columnCount(); $i++) {
            $meta = $stmt->getColumnMeta($i) ?: [];
            $columns[] = $meta['name'] ?? "c{$i}";
            $casts[] = $this->castFor($meta['native_type'] ?? '');
        }

        $values = array_map(
            fn (array $row) => array_map(fn ($v, $i) => $casts[$i]($v), $row, array_keys($row)),
            $stmt->fetchAll(PDO::FETCH_NUM)
        );

        return response()->json(['columns' => $columns, 'values' => $values]);
    }

    /**
     * PDO mengembalikan DECIMAL sebagai string; dashboard butuh angka agar
     * perhitungan persentase dan sumbu grafik benar.
     */
    private function castFor(string $nativeType): callable
    {
        return match (strtoupper($nativeType)) {
            'NEWDECIMAL', 'DECIMAL', 'FLOAT', 'DOUBLE' => fn ($v) => $v === null ? null : (float) $v,
            'LONGLONG', 'LONG', 'INT24', 'SHORT', 'TINY', 'YEAR' => fn ($v) => $v === null ? null : (int) $v,
            default => fn ($v) => $v,
        };
    }

    /**
     * Dashboard hanya untuk membaca. Tolak kueri yang menulis, memanggil fungsi
     * berbahaya, berisi lebih dari satu pernyataan, atau menyentuh tabel lain.
     */
    private function assertReadOnly(string $sql): void
    {
        if (! preg_match('/^\s*(select|with)\b/i', $sql)) {
            abort(422, 'Hanya kueri SELECT yang diizinkan.');
        }

        // Buang komentar dan literal string lebih dahulu agar isinya tidak ikut diperiksa.
        $clean = preg_replace('/\'(?:[^\']|\'\')*\'/', "''", $sql);

        if (preg_match('~(--|#|/\*)~', $clean) || str_contains($clean, ';')) {
            abort(422, 'Kueri tidak boleh berisi komentar atau lebih dari satu pernyataan.');
        }

        if (preg_match('/\b(insert|update|delete|drop|alter|create|truncate|rename|grant|revoke|call|handler|load_file|sleep|benchmark|into\s+(out|dump)file)\b/i', $clean)) {
            abort(422, 'Kueri hanya boleh membaca data.');
        }

        preg_match_all('/\b(?:from|join)\s+`?([a-z_][a-z0-9_]*)`?/i', $clean, $matches);
        $unknown = array_diff(array_unique(array_map('strtolower', $matches[1])), self::TABLES);

        if ($unknown) {
            abort(422, 'Tabel tidak diizinkan: '.implode(', ', $unknown));
        }
    }

    private function builtAt(): ?string
    {
        try {
            return DB::connection('dw')->selectOne('SELECT MAX(waktu_proses) AS w FROM meta_etl')->w ?? null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
