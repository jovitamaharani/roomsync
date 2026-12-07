<?php
require_once "Config/database.php";
require_once "app/Models/Schedule.php";

class ScheduleController
{
    private $scheduleModel;

    private const FIELDS = [
        'semester',
        'day_of_week',
        'start_time',
        'end_time',
        'course_id',
        'lecturer_id',
        'student_class_id',
        'room_id',
    ];

    private const REFS = [
        'course_id' => ['courses', 'Mata kuliah'],
        'lecturer_id' => ['lecturers', 'Dosen'],
        'student_class_id' => ['student_class', 'Kelas'],
        'room_id' => ['rooms', 'Ruang'],
    ];

    private const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
    private const TIME_REGEX = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

    public function __construct()
    {
        Auth::requireRole(['Admin']);
        $database = new Database();
        $db = $database->getConnection();
        $this->scheduleModel = new Schedule($db);
    }

    private function redirect($type = null, $message = null, $target = null, $oldData = [])
    {
        if ($type && $message) {
            $_SESSION['flash'] = ['type' => $type, 'message' => $message, 'target' => $target, 'old' => $oldData];
        }
        header("Location: index.php?controller=schedule&action=index");
        exit;
    }

    private function isUuid($value)
    {
        return is_string($value) && preg_match(self::UUID_REGEX, $value) === 1;
    }

    private function collect()
    {
        $data = [];
        foreach (self::FIELDS as $field) {
            $data[$field] = trim($_POST[$field] ?? '');
        }
        return $data;
    }

    private function validate(array $d, $excludeId = null)
    {
        foreach (self::FIELDS as $field) {
            if ($d[$field] === '') {
                return "Semua kolom wajib diisi.";
            }
        }

        foreach (self::REFS as $field => [$table, $label]) {
            if (!$this->isUuid($d[$field])) {
                return "$label tidak valid.";
            }
        }
        if (!in_array($d['semester'], Schedule::SEMESTERS, true)) {
            return "Semester tidak valid.";
        }
        if (!ctype_digit($d['day_of_week']) || (int) $d['day_of_week'] < 1 || (int) $d['day_of_week'] > 5) {
            return "Hari harus Senin sampai Jumat.";
        }
        if (!preg_match(self::TIME_REGEX, $d['start_time']) || !preg_match(self::TIME_REGEX, $d['end_time'])) {
            return "Format jam tidak valid.";
        }
        if (substr($d['start_time'], 0, 5) >= substr($d['end_time'], 0, 5)) {
            return "Jam selesai harus lebih besar dari jam mulai.";
        }

        foreach (self::REFS as $field => [$table, $label]) {
            if (!$this->scheduleModel->refExists($table, $d[$field])) {
                return "$label tidak ditemukan" . ($table === 'rooms' ? " atau tidak aktif." : ".");
            }
        }

        $conflicts = $this->scheduleModel->findConflicts($d, $excludeId);
        if ($conflicts) {
            return implode(' ', $conflicts);
        }

        return null;
    }

    public function index()
    {
        $schedules = $this->scheduleModel->getAll();
        $options = $this->scheduleModel->getOptions();
        require_once "app/Views/admin/schedule/index.php";
    }

    public function store()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }

        $data = $this->collect();

        $error = $this->validate($data);
        if ($error) {
            $this->redirect('error', $error, 'add', $data);
        }

        try {
            $this->scheduleModel->create($data);
            $this->redirect('success', 'Jadwal berhasil ditambahkan.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23503' || $e->getCode() === '22P02') {
                $this->redirect('error', 'Data referensi tidak valid.', 'add', $data);
            }
            throw $e;
        }
    }

    public function update()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }

        $id = trim($_POST['id'] ?? '');
        if (!$this->isUuid($id)) {
            $this->redirect('error', 'ID tidak valid.');
        }
        if (!$this->scheduleModel->getById($id)) {
            $this->redirect('error', 'Data tidak ditemukan.');
        }

        $data = $this->collect();
        $oldData = ['id' => $id] + $data;

        $error = $this->validate($data, $id);
        if ($error) {
            $this->redirect('error', $error, 'edit', $oldData);
        }

        try {
            $this->scheduleModel->update($id, $data);
            $this->redirect('success', 'Jadwal berhasil diperbarui.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23503' || $e->getCode() === '22P02') {
                $this->redirect('error', 'Data referensi tidak valid.', 'edit', $oldData);
            }
            throw $e;
        }
    }

    public function delete()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }

        $id = trim($_POST['id'] ?? '');
        if (!$this->isUuid($id)) {
            $this->redirect('error', 'ID tidak valid.');
        }

        try {
            if (!$this->scheduleModel->delete($id)) {
                $this->redirect('error', 'Data tidak ditemukan.');
            }
            $this->redirect('success', 'Jadwal berhasil dihapus.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23503') {
                $this->redirect('error', 'Jadwal tidak bisa dihapus karena masih dipakai oleh data lain (booking, laporan, log, atau pengecualian).');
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
            $this->redirect('error', 'Token keamanan tidak valid. Coba muat ulang halaman.', 'import');
        }

        $file = $_FILES['file'] ?? [];
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE || empty($file['tmp_name'])) {
            $this->redirect('error', 'Tidak ada file yang dipilih.', 'import');
        }
        if ($error !== UPLOAD_ERR_OK) {
            $this->redirect('error', 'Gagal mengunggah file (kode ' . $error . ').', 'import');
        }
        if ($file['size'] > 5 * 1024 * 1024) {
            $this->redirect('error', 'Ukuran file terlalu besar (maksimal 5 MB).', 'import');
        }

        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'xlsx', 'xls'], true)) {
            $this->redirect('error', 'Format file tidak didukung. Gunakan .csv atau .xlsx.', 'import');
        }

        try {
            $rows = ($ext === 'csv')
                ? $this->parseCsv($file['tmp_name'])
                : $this->parseXlsx($file['tmp_name']);
        } catch (RuntimeException $e) {
            $this->redirect('error', $e->getMessage(), 'import');
        }

        if (empty($rows)) {
            $this->redirect('error', 'File tidak memiliki data (hanya header atau kosong).', 'import');
        }

        $dayMap = [
            'senin' => 1, '1' => 1,
            'selasa' => 2, '2' => 2,
            'rabu' => 3, '3' => 3,
            'kamis' => 4, '4' => 4,
            'jumat' => 5, "jum'at" => 5, '5' => 5,
        ];

        $validRows = [];
        $parseErrors = [];

        foreach ($rows as $i => $row) {
            $lineNo = $i + 2;

            $hariRaw = strtolower(trim($row['hari'] ?? $row['day'] ?? $row['day_of_week'] ?? ''));
            $startRaw = trim($row['jam mulai'] ?? $row['jam_mulai'] ?? $row['mulai'] ?? $row['start_time'] ?? '');
            $endRaw = trim($row['jam selesai'] ?? $row['jam_selesai'] ?? $row['selesai'] ?? $row['end_time'] ?? '');
            $course = trim($row['nama matkul'] ?? $row['mata kuliah'] ?? $row['matkul'] ?? $row['course'] ?? '');
            $lecturer = trim($row['dosen'] ?? $row['dosen pengampu'] ?? $row['lecturer'] ?? '');
            $kelas = trim($row['kelas'] ?? $row['class'] ?? '');
            $room = trim($row['ruang'] ?? $row['ruangan'] ?? $row['room'] ?? '');
            $semesterRaw = strtolower(trim($row['semester'] ?? ''));

            if (!isset($dayMap[$hariRaw])) {
                $parseErrors[] = "Baris {$lineNo}: Hari tidak valid (gunakan Senin–Jumat).";
                continue;
            }
            $dayOfWeek = $dayMap[$hariRaw];

            $startTime = $this->normalizeImportTime($startRaw);
            $endTime = $this->normalizeImportTime($endRaw);
            if ($startTime === null || $endTime === null) {
                $parseErrors[] = "Baris {$lineNo}: Format Jam Mulai/Jam Selesai tidak valid (gunakan HH:MM, mis. 07:30).";
                continue;
            }
            if ($startTime >= $endTime) {
                $parseErrors[] = "Baris {$lineNo}: Jam selesai harus lebih besar dari jam mulai.";
                continue;
            }

            if ($course === '' || $lecturer === '' || $kelas === '' || $room === '') {
                $parseErrors[] = "Baris {$lineNo}: Kolom Nama Matkul, Dosen, Kelas, dan Ruang wajib diisi.";
                continue;
            }

            if ($semesterRaw === 'ganjil') {
                $semester = 'Ganjil';
            } elseif ($semesterRaw === 'genap') {
                $semester = 'Genap';
            } else {
                $parseErrors[] = "Baris {$lineNo}: Semester harus 'Ganjil' atau 'Genap'.";
                continue;
            }

            $validRows[] = [
                'line_no' => $lineNo,
                'semester' => $semester,
                'day_of_week' => $dayOfWeek,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'course' => $course,
                'lecturer' => $lecturer,
                'kelas' => $kelas,
                'room' => $room,
            ];
        }

        // Mode all-or-nothing: jika ada baris gagal parse, batalkan seluruh impor
        if (!empty($parseErrors)) {
            $msg = 'Impor dibatalkan (tidak ada jadwal yang disimpan): ' . implode(' | ', array_slice($parseErrors, 0, 3));
            if (count($parseErrors) > 3) {
                $msg .= ' (dan ' . (count($parseErrors) - 3) . ' baris bermasalah lainnya)';
            }
            $this->redirect('error', $msg, 'import');
        }

        $result = $this->scheduleModel->bulkImport($validRows);
        $allErrors = $result['errors'];
        $inserted = $result['inserted'];

        if (!empty($allErrors)) {
            $msg = 'Impor dibatalkan (tidak ada jadwal yang disimpan): ' . implode(' | ', array_slice($allErrors, 0, 3));
            $this->redirect('error', $msg, 'import');
        }

        $this->redirect('success', "Impor selesai: {$inserted} jadwal berhasil ditambahkan.");
    }

    /**
     * Normalisasi nilai jam dari CSV/Excel (HH:MM, HH.MM, atau serial numerik Excel 0..1) ke format HH:MM.
     */
    private function normalizeImportTime(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }

        // Excel menyimpan waktu sebagai pecahan hari (0 <= x < 1), mis. 07:30 = 0.3125
        if (is_numeric($raw)) {
            $val = (float) $raw;
            if ($val >= 0 && $val < 1) {
                $totalMinutes = (int) round($val * 1440);
                if ($totalMinutes >= 1440) {
                    $totalMinutes = 1439;
                }
                return sprintf('%02d:%02d', intdiv($totalMinutes, 60), $totalMinutes % 60);
            }
            return null;
        }

        // Format teks: 7:30, 07:30, 07.30, 07:30:00
        $normalized = str_replace('.', ':', trim($raw));
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $normalized, $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }
        return null;
    }

    private function parseCsv(string $tmpPath): array
    {
        $raw = file_get_contents($tmpPath);
        if ($raw === false) {
            throw new RuntimeException('Gagal membaca file CSV.');
        }

        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $raw = ltrim($raw, "\xEF\xBB\xBF");

        $tmpUtf8 = tempnam(sys_get_temp_dir(), 'schedule_import_');
        file_put_contents($tmpUtf8, $raw);

        $handle = fopen($tmpUtf8, 'r');
        if (!$handle) {
            @unlink($tmpUtf8);
            throw new RuntimeException('Gagal membuka file CSV.');
        }

        $firstLine = fgets($handle);
        rewind($handle);
        $delimiter = (substr_count($firstLine, ';') >= substr_count($firstLine, ',')) ? ';' : ',';

        $header = fgetcsv($handle, 0, $delimiter);
        if (!$header) {
            fclose($handle);
            @unlink($tmpUtf8);
            throw new RuntimeException('File CSV tidak memiliki baris header.');
        }
        $header = array_map(fn($h) => strtolower(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $h))), $header);

        $rows = [];
        while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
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

        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $ss = simplexml_load_string($ssXml);
            if ($ss) {
                foreach ($ss->si as $si) {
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

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('File .xlsx tidak memiliki sheet (sheet1.xml tidak ditemukan).');
        }

        $sheet = simplexml_load_string($sheetXml);
        if (!$sheet) {
            throw new RuntimeException('File .xlsx tidak dapat di-parse (XML tidak valid).');
        }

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
                    $rowData[$idx] = $sharedStrings[(int) $val] ?? '';
                } elseif ($type === 'b') {
                    $rowData[$idx] = $val ? '1' : '0';
                } else {
                    $rowData[$idx] = $val;
                }
            }
            for ($c = 0; $c <= $maxCol; $c++) {
                $rowData[$c] = $rowData[$c] ?? '';
            }
            ksort($rowData);
            $allRows[] = array_values($rowData);
        }

        if (empty($allRows)) {
            return [];
        }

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