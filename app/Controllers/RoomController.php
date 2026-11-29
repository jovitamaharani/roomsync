<?php
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../Models/Room.php";
require_once __DIR__ . "/../../config/SupabaseStorage.php";

class RoomController
{
    private $roomModel;
    private $storage;
    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const MAX_IMAGE_BYTES = 2 * 1024 * 1024;

    public function __construct()
    {
        Auth::requireRole(['Admin']);
        $db = (new Database())->getConnection();
        $this->roomModel = new Room($db);
        $this->storage = new SupabaseStorage();
    }

    private function redirect($type = null, $message = null)
    {
        if ($type && $message) {
            $_SESSION['flash'] = ['type' => $type, 'message' => $message];
        }
        header("Location: index.php?controller=room&action=index");
        exit;
    }
    private function backToForm($action, $message, $id = null)
    {
        $_SESSION['flash'] = ['type' => 'error', 'message' => $message];
        $url = "index.php?controller=room&action=" . $action;
        if ($id) {
            $url .= "&id=" . urlencode($id);
        }
        header("Location: " . $url);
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
            'name' => trim($_POST['name'] ?? ''),
            'building' => trim($_POST['building'] ?? ''),
            'floor' => trim($_POST['floor'] ?? ''),
            'capacity' => trim($_POST['capacity'] ?? ''),
            'chairs' => trim($_POST['chairs'] ?? '0'),
            'tables' => trim($_POST['tables'] ?? '0'),
            'facilities' => trim($_POST['facilities'] ?? ''),
            'is_active' => isset($_POST['is_active']),
        ];
    }

    private function validate(array $d)
    {
        if ($d['name'] === '' || mb_strlen($d['name']) > 100) {
            return "Nama ruangan wajib diisi";
        }
        if ($d['building'] === '' || mb_strlen($d['building']) > 100) {
            return "Gedung wajib diisi";
        }

        $range = fn($min, $max) => ['options' => ['min_range' => $min, 'max_range' => $max]];

        if (filter_var($d['floor'], FILTER_VALIDATE_INT, $range(-5, 100)) === false) {
            return "Lantai harus angka bulat antara -5 sampai 100.";
        }
        if (filter_var($d['capacity'], FILTER_VALIDATE_INT, $range(1, 2000)) === false) {
            return "Kapasitas harus angka bulat antara 1 sampai 2000.";
        }
        if (filter_var($d['chairs'], FILTER_VALIDATE_INT, $range(0, 5000)) === false) {
            return "Jumlah kursi harus angka bulat (0 atau lebih).";
        }
        if (filter_var($d['tables'], FILTER_VALIDATE_INT, $range(0, 5000)) === false) {
            return "Jumlah meja harus angka bulat (0 atau lebih).";
        }
        return null;
    }

    private function dbErrorMessage(PDOException $e)
    {
        $messages = [
            '23505' => 'ruangan dengan nama itu sudah ada',
            '23514' => 'kapasitas, kursi, dan meja tidak boleh negatif',
            '22P02' => 'format tidak valid',
        ];
        return $messages[$e->getCode()] ?? null;
    }

    public function index()
    {
        $rooms = $this->roomModel->getAll();
        require_once __DIR__ . "/../Views/admin/rooms/index.php";
    }

    public function create()
    {
        $values = $_SESSION['old'] ?? ['is_active' => true, 'chairs' => 0, 'tables' => 0];
        unset($_SESSION['old']);

        $title = "Tambah Ruangan";
        $action = "index.php?controller=room&action=store";
        $submitLabel = "Simpan";
        $formId = null;
        require_once __DIR__ . "/../Views/admin/rooms/index.php";
    }

    public function store()
    {
        [$image, $imageError] = $this->saveImage($_FILES['image'] ?? []);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }

        $data['image_path'] = $image;
        if ($imageError) {
            $this->fail($imageError, $data, 'add');
        }

        $this->guardPostSize();

        $data = $this->collect();
        if ($error = $this->validate($data)) {
            $this->fail($error, $data, 'add');
        }

        [$image, $imageError] = $this->saveImage($_FILES['image'] ?? []);
        if ($imageError) {
            $this->fail($imageError, $data, 'add');
        }

        try {
            $this->roomModel->create($data);
            $this->redirect('success', 'Ruangan berhasil ditambahkan.');
        } catch (PDOException $e) {
            $this->storage->deleteByUrl($image);   // batalkan upload kalau insert gagal
            if ($message = $this->dbErrorMessage($e)) {
                $this->fail($message, $data, 'add');
            }
            throw $e;
        }
    }

    public function edit($id)
    {
        $room = $this->isUuid($id) ? $this->roomModel->getById($id) : false;
        if (!$room) {
            $this->redirect('error', 'data tidak ditemukan');
        }

        $values = $_SESSION['old'] ?? $room;
        unset($_SESSION['old']);

        $title = "Edit Ruangan";
        $action = "index.php?controller=room&action=update";
        $submitLabel = "Update";
        $formId = $room['id'];
        require_once __DIR__ . "/../Views/admin/rooms/index.php";
    }

    public function update()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }

        $this->guardPostSize();

        $id = $_POST['id'] ?? '';
        if (!$this->isUuid($id)) {
            $this->redirect('error', 'ID tidak valid.');
        }

        $current = $this->roomModel->getById($id);
        if (!$current) {
            $this->redirect('error', 'Data tidak ditemukan');
        }
        $currentImage = $current['image_path'] ?? null;

        $data = $this->collect();
        $old = ['id' => $id, 'image_path' => $currentImage] + $data;

        [$newImage, $imageError] = $this->saveImage($_FILES['image'] ?? []);
        if ($imageError) {
            $this->fail($imageError, $old, 'edit');
        }

        $imagePath = $currentImage;
        if ($newImage) {
            $imagePath = $newImage;
        } elseif (isset($_POST['remove_image'])) {
            $imagePath = null;
        }
        $data['image_path'] = $imagePath;   // wajib, kalau tidak gambar lama terhapus

        try {
            if (!$this->roomModel->update($id, $data)) {
                $this->storage->deleteByUrl($newImage);
                $this->redirect('error', 'Data tidak ditemukan.');
            }
            if ($imagePath !== $currentImage) {
                $this->storage->deleteByUrl($currentImage);   // buang file lama
            }
            $this->redirect('success', 'Ruangan berhasil diperbarui.');
        } catch (PDOException $e) {
            $this->storage->deleteByUrl($newImage);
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
            if (!$this->roomModel->delete($id)) {
                $this->redirect('error', 'Data tidak ditemukan.');
            }
            $this->redirect('success', 'Ruangan berhasil dihapus.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23503') {
                $this->redirect('error', 'Ruangan sudah dipakai oleh jadwal atau peminjaman dan tidak bisa dihapus. Nonaktifkan lewat menu Edit.');
            }
            throw $e;
        }
    }
    private function fail($message, array $data, $modal)
    {
        $_SESSION['flash'] = ['type' => 'error', 'message' => $message];
        $_SESSION['old'] = ['modal' => $modal, 'data' => $data];
        header("Location: index.php?controller=room&action=index");
        exit;
    }

    private function saveImage(array $file)
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($error === UPLOAD_ERR_NO_FILE) {
            return [null, null];                       // tidak ada file yang dipilih
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return [null, 'Ukuran gambar terlalu besar (maksimal 2 MB).'];
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return [null, 'Gagal mengunggah gambar.'];
        }
        if ($file['size'] > self::MAX_IMAGE_BYTES) {
            return [null, 'Ukuran gambar terlalu besar (maksimal 2 MB).'];
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::IMAGE_TYPES[$mime]) || @getimagesize($file['tmp_name']) === false) {
            return [null, 'Format gambar harus JPG, PNG, atau WebP.'];
        }

        $name = bin2hex(random_bytes(16)) . '.' . self::IMAGE_TYPES[$mime];
        $url = $this->storage->upload($file['tmp_name'], $name, $mime);
        if (!$url) {
            return [null, 'Gagal mengunggah gambar ke penyimpanan.'];
        }
        return [$url, null];
    }

    public function import()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }

        // ── 1. Validasi CSRF ────────────────────────────────────────────────
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? '')) {
            $this->redirect('error', 'Token tidak valid. Coba muat ulang halaman.');
        }

        // ── 2. Validasi file yang diunggah ───────────────────────────────────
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

        $originalName = $file['name'] ?? '';
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($ext, ['csv', 'xlsx', 'xls'], true)) {
            $this->redirect('error', 'Format file tidak didukung. Gunakan .csv atau .xlsx.');
        }

        // ── 3. Parse file -> array baris ─────────────────────────────────────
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

        // ── 4. Validasi & normalisasi setiap baris ───────────────────────────
        $validRows = [];
        $parseErrors = [];
        $range = fn($min, $max) => ['options' => ['min_range' => $min, 'max_range' => $max]];

        foreach ($rows as $i => $row) {
            $lineNo = $i + 2;
            $name = trim($row['name'] ?? $row['nama_ruang'] ?? $row['nama ruang'] ?? '');
            $building = trim($row['building'] ?? $row['gedung'] ?? '');
            $floor = trim($row['floor'] ?? $row['lantai'] ?? '0');
            $capacity = trim($row['capacity'] ?? $row['kapasitas'] ?? '');
            $chairs = trim($row['chairs'] ?? $row['kursi'] ?? '0');
            $tables = trim($row['tables'] ?? $row['meja'] ?? '0');
            $facilities = trim($row['facilities'] ?? $row['fasilitas'] ?? '');

            if ($name === '') {
                $parseErrors[] = "Baris {$lineNo}: Kolom 'name' (nama_ruang) wajib diisi.";
                continue;
            }
            if (mb_strlen($name) > 100) {
                $parseErrors[] = "Baris {$lineNo}: Nama ruang terlalu panjang (maks 100 karakter).";
                continue;
            }
            if ($building === '') {
                $parseErrors[] = "Baris {$lineNo}: Kolom 'building' (gedung) wajib diisi.";
                continue;
            }
            if (mb_strlen($building) > 100) {
                $parseErrors[] = "Baris {$lineNo}: Nama gedung terlalu panjang (maks 100 karakter).";
                continue;
            }
            if (filter_var($floor, FILTER_VALIDATE_INT, $range(-5, 100)) === false) {
                $parseErrors[] = "Baris {$lineNo}: Lantai harus angka antara -5 dan 100.";
                continue;
            }
            if (filter_var($capacity, FILTER_VALIDATE_INT, $range(1, 2000)) === false) {
                $parseErrors[] = "Baris {$lineNo}: Kapasitas harus angka antara 1 dan 2000.";
                continue;
            }
            if (filter_var($chairs, FILTER_VALIDATE_INT, $range(0, 5000)) === false) {
                $chairs = 0;
            }
            if (filter_var($tables, FILTER_VALIDATE_INT, $range(0, 5000)) === false) {
                $tables = 0;
            }

            $validRows[] = [
                'name' => $name,
                'building' => $building,
                'floor' => (int) $floor,
                'capacity' => (int) $capacity,
                'chairs' => (int) $chairs,
                'tables' => (int) $tables,
                'facilities' => $facilities,
                'is_active'  => true,
            ];
        }

        if (empty($validRows) && empty($parseErrors)) {
            $this->redirect('error', 'Tidak ada baris valid yang dapat diimpor.');
        }

        // ── 5. Simpan ke database ────────────────────────────────────────────
        $result = $this->roomModel->bulkImport($validRows);

        $allErrors = array_merge($parseErrors, $result['errors']);
        $inserted = $result['inserted'];
        $skipped = $result['skipped'];

        // ── 6. Susun flash message ringkasan ────────────────────────────────
        if ($inserted === 0 && $skipped === 0 && !empty($allErrors)) {
            $msg = 'Impor gagal: semua baris bermasalah.';
            if (!empty($allErrors)) {
                $msg .= ' ' . implode(' | ', array_slice($allErrors, 0, 3));
                if (count($allErrors) > 3) {
                    $msg .= ' (dan ' . (count($allErrors) - 3) . ' lainnya)';
                }
            }
            $this->redirect('error', $msg);
        }

        $parts = [];
        if ($inserted > 0) {
            $parts[] = "{$inserted} ruangan berhasil ditambahkan";
        }
        if ($skipped > 0) {
            $parts[] = "{$skipped} dilewati (sudah ada)";
        }
        if (!empty($allErrors)) {
            $errCount = count($allErrors);
            $parts[] = "{$errCount} baris bermasalah";
        }

        $type = ($inserted > 0) ? 'success' : 'warning';
        $this->redirect($type, 'Impor selesai: ' . implode(', ', $parts) . '.');
    }

    /**
     * Parse file CSV → array of assoc menggunakan nama kolom dari baris header.
     * Mendukung delimiter koma (,) dan titik koma (;).
     * Encoding: coba deteksi UTF-8 atau Windows-1252, konversi ke UTF-8.
     *
     * @throws RuntimeException
     */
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
     * Membutuhkan ekstensi ZipArchive (extension=zip di php.ini).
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

    private function guardPostSize()
    {
        if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->redirect('error', 'Data yang dikirim melebihi batas server. Gunakan gambar yang lebih kecil (maksimal 2 MB).');
        }
    }
}
