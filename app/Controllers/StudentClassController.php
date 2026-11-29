<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../Models/StudentClass.php";

class StudentClassController
{
    private $classModel;

    public function __construct()
    {
        Auth::requireRole(['Admin']);
        $db = (new Database())->getConnection();
        $this->classModel = new StudentClass($db);
    }

    private function redirect($type = null, $message = null)
    {
        if ($type && $message) {
            $_SESSION['flash'] = ['type' => $type, 'message' => $message];
        }
        header("Location: index.php?controller=student_class&action=index");
        exit;
    }

    // Gagal: kembali ke index, modal dibuka lagi dengan isian lama
    private function fail($message, array $data, $modal)
    {
        $_SESSION['flash'] = ['type' => 'error', 'message' => $message];
        $_SESSION['old'] = ['modal' => $modal, 'data' => $data];
        header("Location: index.php?controller=student_class&action=index");
        exit;
    }

    private function isUuid($id)
    {
        return is_string($id) && preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $id
        ) === 1;
    }

    private function collect()
    {
        return [
            'academic_year_id' => $_POST['academic_year_id'] ?? '',
            'name' => trim($_POST['name'] ?? ''),
        ];
    }

    private function validate(array $d)
    {
        if (!$this->isUuid($d['academic_year_id'])) {
            return "Tahun ajaran wajib dipilih.";
        }
        if ($d['name'] === '' || mb_strlen($d['name']) > 50) {
            return "Nama kelas wajib diisi (maksimal 50 karakter).";
        }
        return null;
    }

    private function dbErrorMessage(PDOException $e)
    {
        $messages = [
            '23505' => 'Kelas dengan nama itu sudah ada pada tahun ajaran tersebut.',
            '23503' => 'Tahun ajaran yang dipilih tidak ditemukan.',
            '23502' => 'Ada kolom wajib yang belum diisi.',
            '22P02' => 'Format data tidak valid.',
        ];
        return $messages[$e->getCode()] ?? null;
    }

    public function index()
    {
        $classes = $this->classModel->getAll();
        $academicYears = $this->classModel->getAcademicYears();
        $canAdd = !empty($academicYears);
        require_once __DIR__ . "/../Views/admin/student_class/index.php";
    }

    public function store()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }

        $data = $this->collect();
        if ($error = $this->validate($data)) {
            $this->fail($error, $data, 'add');
        }

        try {
            $this->classModel->create($data['academic_year_id'], $data['name']);
            $this->redirect('success', 'Kelas berhasil ditambahkan.');
        } catch (PDOException $e) {
            if ($message = $this->dbErrorMessage($e)) {
                $this->fail($message, $data, 'add');
            }
            throw $e;
        }
    }

    public function update()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }

        $id = $_POST['id'] ?? '';
        if (!$this->isUuid($id)) {
            $this->redirect('error', 'ID tidak valid.');
        }

        $data = $this->collect();
        $old = ['id' => $id] + $data;

        if ($error = $this->validate($data)) {
            $this->fail($error, $old, 'edit');
        }

        try {
            if (!$this->classModel->update($id, $data['academic_year_id'], $data['name'])) {
                $this->redirect('error', 'Data tidak ditemukan.');
            }
            $this->redirect('success', 'Kelas berhasil diperbarui.');
        } catch (DomainException $e) {
            $this->fail($e->getMessage(), $old, 'edit');
        } catch (PDOException $e) {
            if ($message = $this->dbErrorMessage($e)) {
                $this->fail($message, $old, 'edit');
            }
            throw $e;
        }
    }

    public function delete($id = null)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('error', 'Permintaan tidak valid.');
        }

        $id = $_POST['id'] ?? $id;
        if (!$this->isUuid($id)) {
            $this->redirect('error', 'ID tidak valid.');
        }

        try {
            if (!$this->classModel->delete($id)) {
                $this->redirect('error', 'Data tidak ditemukan.');
            }
            $this->redirect('success', 'Kelas berhasil dihapus.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23503') {
                $this->redirect('error', 'Kelas tidak bisa dihapus karena masih dipakai oleh user atau jadwal.');
            }
            throw $e;
        }
    }
    public function import()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }

        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? '')) {
            $this->redirect('error', 'Token keamanan tidak valid. Coba muat ulang halaman.');
        }

        $file = $_FILES['file'] ?? [];
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE || empty($file['tmp_name'])) {
            $this->redirect('error', 'Tidak ada file yang dipilih.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            $this->redirect('error', 'Gagal mengunggah file (kode ' . $error . ').');
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            $this->redirect('error', 'Ukuran file terlalu besar (maksimal 5 MB).');
        }

        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'xlsx', 'xls'], true)) {
            $this->redirect('error', 'Format file tidak didukung. Gunakan .csv atau .xlsx.');
        }

        try {
            $rows = ($ext === 'csv')
                ? $this->parseCsv($file['tmp_name'])
                : $this->parseXlsx($file['tmp_name']);
        } catch (RuntimeException $e) {
            $this->redirect('error', $e->getMessage());
        }

        if (empty($rows)) {
            $this->redirect('error', 'File tidak memiliki data (hanya header atau kosong).');
        }

        // ── Validasi & mapping kolom khusus student_class ──
        $validRows = [];
        $parseErrors = [];

        foreach ($rows as $i => $row) {
            $lineNo = $i + 2;
            $name = trim($row['name'] ?? $row['nama_kelas'] ?? '');
            $academicYear = trim($row['academic_year'] ?? $row['tahun_ajaran'] ?? '');

            if ($name === '') {
                $parseErrors[] = "Baris {$lineNo}: Kolom 'name' (nama_kelas) wajib diisi.";
                continue;
            }
            if (mb_strlen($name) > 50) {
                $parseErrors[] = "Baris {$lineNo}: Nama kelas maksimal 50 karakter.";
                continue;
            }
            if ($academicYear === '') {
                $parseErrors[] = "Baris {$lineNo}: Kolom 'academic_year' (tahun_ajaran) wajib diisi.";
                continue;
            }

            $validRows[] = [
                'name' => $name,
                'academic_year' => $academicYear,
            ];
        }

        $result = $this->classModel->bulkImport($validRows);
        $allErrors = array_merge($parseErrors, $result['errors']);
        $inserted = $result['inserted'];
        $skipped = $result['skipped'];

        if ($inserted === 0 && $skipped === 0 && !empty($allErrors)) {
            $msg = 'Impor gagal: ' . implode(' | ', array_slice($allErrors, 0, 3));
            $this->redirect('error', $msg);
        }

        $parts = [];
        if ($inserted > 0)
            $parts[] = "{$inserted} kelas berhasil ditambahkan";
        if ($skipped > 0)
            $parts[] = "{$skipped} dilewati (sudah ada)";
        if (!empty($allErrors))
            $parts[] = count($allErrors) . " baris bermasalah";

        $type = ($inserted > 0) ? 'success' : 'warning';
        $this->redirect($type, 'Impor selesai: ' . implode(', ', $parts) . '.');
    }
    private function parseCsv(string $tmpPath): array
    {
        $raw = file_get_contents($tmpPath);
        if ($raw === false) {
            throw new RuntimeException('Gagal membaca file CSV.');
        }

        // Deteksi dan konversi encoding ke UTF-8
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        // Hapus BOM UTF-8 jika ada
        $raw = ltrim($raw, "\xEF\xBB\xBF");

        // Simpan sementara versi UTF-8 ke file tmp agar fgetcsv bisa baca
        $tmpUtf8 = tempnam(sys_get_temp_dir(), 'room_import_');
        file_put_contents($tmpUtf8, $raw);

        $handle = fopen($tmpUtf8, 'r');
        if (!$handle) {
            @unlink($tmpUtf8);
            throw new RuntimeException('Gagal membuka file CSV.');
        }

        // Baca baris pertama untuk deteksi delimiter
        $firstLine = fgets($handle);
        rewind($handle);
        $delimiter = (substr_count($firstLine, ';') >= substr_count($firstLine, ',')) ? ';' : ',';

        // Baca header
        $header = fgetcsv($handle, 0, $delimiter);
        if (!$header) {
            fclose($handle);
            @unlink($tmpUtf8);
            throw new RuntimeException('File CSV tidak memiliki baris header.');
        }
        // Bersihkan nama kolom: lowercase, trim, hapus BOM sisa
        $header = array_map(fn($h) => strtolower(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $h))), $header);

        $rows = [];
        while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
            // Lewati baris kosong
            if (count(array_filter($cols, fn($c) => trim($c) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($header as $idx => $col) {
                $row[$col] = isset($cols[$idx]) ? trim($cols[$idx]) : '';
            }
            $rows[] = $row;
        }

        fclose($handle);
        @unlink($tmpUtf8);
        return $rows;
    }

    /**
     * Parse file XLSX → array of assoc menggunakan nama kolom dari baris header.
     * 
     *
     * @throws RuntimeException
     */
    private function parseXlsx(string $tmpPath): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException(
                'Server belum mendukung pembacaan file .xlsx. Gunakan format .csv, '
                . 'atau aktifkan extension=zip pada php.ini Laragon.'
            );
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpPath) !== true) {
            throw new RuntimeException('File .xlsx tidak dapat dibuka atau rusak.');
        }

        // Baca shared strings (kamus teks)
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $ss = simplexml_load_string($ssXml);
            if ($ss) {
                foreach ($ss->si as $si) {
                    // Gabungkan semua <t> dalam satu <si> (rich text)
                    $text = '';
                    foreach ($si->r as $r) {
                        $text .= (string) $r->t;
                    }
                    if ($text === '') {
                        $text = (string) $si->t;
                    }
                    $sharedStrings[] = $text;
                }
            }
        }

        // Baca sheet pertama
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('File .xlsx tidak memiliki sheet (sheet1.xml tidak ditemukan).');
        }

        $sheet = simplexml_load_string($sheetXml);
        if (!$sheet) {
            throw new RuntimeException('File .xlsx tidak dapat di-parse (XML tidak valid).');
        }

        // Konversi cell reference (A1, B2, ...) ke indeks kolom 0-based
        $colIndex = function (string $ref): int {
            preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
            $col = $m[1] ?? 'A';
            $n = 0;
            foreach (str_split($col) as $c) {
                $n = $n * 26 + (ord($c) - ord('A') + 1);
            }
            return $n - 1;
        };

        $allRows = [];
        foreach ($sheet->sheetData->row as $row) {
            $rowData = [];
            $maxCol = 0;
            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                $type = (string) $cell['t'];
                $val = (string) $cell->v;
                $idx = $colIndex($ref);
                $maxCol = max($maxCol, $idx);

                if ($type === 's') {
                    // shared string
                    $rowData[$idx] = $sharedStrings[(int) $val] ?? '';
                } elseif ($type === 'b') {
                    $rowData[$idx] = $val ? '1' : '0';
                } else {
                    $rowData[$idx] = $val;
                }
            }
            // Pastikan semua kolom sampai maxCol terisi
            for ($c = 0; $c <= $maxCol; $c++) {
                $rowData[$c] = $rowData[$c] ?? '';
            }
            ksort($rowData);
            $allRows[] = array_values($rowData);
        }

        if (empty($allRows)) {
            return [];
        }

        // Baris pertama = header
        $header = array_map(fn($h) => strtolower(trim($h)), $allRows[0]);
        $rows = [];
        for ($i = 1; $i < count($allRows); $i++) {
            $cols = $allRows[$i];
            if (count(array_filter($cols, fn($c) => trim($c) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($header as $idx => $col) {
                $row[$col] = isset($cols[$idx]) ? trim($cols[$idx]) : '';
            }
            $rows[] = $row;
        }
        return $rows;
    }
}