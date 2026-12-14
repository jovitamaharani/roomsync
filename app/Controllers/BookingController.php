<?php
require_once "Config/database.php";
require_once "Config/Whatsapp.php";
require_once "app/Models/Booking.php";

date_default_timezone_set('Asia/Jakarta');

class BookingController
{
    private $bookingModel;
    private $user;

    public function __construct()
    {
        $action = $_GET['action'] ?? 'index';
        if (in_array($action, ['slots', 'availableRooms'], true)) {
            if (!Auth::check()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Silakan login terlebih dahulu.']);
                exit;
            }
            $role = strtolower((string) ($_SESSION['user']['role'] ?? ''));
            if (!in_array($role, ['organisasi', 'admin', 'ketua kelas'], true)) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Anda tidak memiliki akses ke endpoint ini.']);
                exit;
            }
        } else {
            Auth::requireRole(['Organisasi', 'Admin', 'Ketua Kelas']);
        }
        $this->user = Auth::user();

        $database = new Database();
        $db = $database->getConnection();
        $this->bookingModel = new Booking($db);
    }

    private function redirect($type = null, $message = null, $action = 'index', $oldData = [], $id = null)
    {
        if ($type && $message) {
            $_SESSION['flash'] = ['type' => $type, 'message' => $message, 'old' => $oldData];
        }

        $returnTo = trim($_POST['return_to'] ?? $_GET['return_to'] ?? '');

        if ($returnTo !== '' && str_starts_with($returnTo, 'index.php?')) {
            $url = $returnTo;
        } else {
            $url = 'index.php?controller=booking&action=' . $action;
            if ($id) {
                $url .= '&id=' . urlencode((string) $id);
            }
        }

        header('Location: ' . $url);
        exit;
    }

    private function requirePost()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }
        if (!Auth::verifyCsrf($_POST['csrf_token'] ?? '')) {
            $this->redirect('error', 'Sesi form tidak valid, silakan muat ulang halaman.');
        }
    }

    private function readInput()
    {
        return [
            'room_id' => trim($_POST['room_id'] ?? ''),
            'date' => trim($_POST['date'] ?? ''),
            'start_time' => trim($_POST['start_time'] ?? ''),
            'end_time' => trim($_POST['end_time'] ?? ''),
            'purpose' => trim($_POST['purpose'] ?? ''),
        ];
    }

    private function validateInput($in)
    {
        foreach (['room_id', 'date', 'start_time', 'end_time', 'purpose'] as $field) {
            if ($in[$field] === '') {
                return 'Semua kolom wajib diisi.';
            }
        }
        $start = strtotime($in['date'] . ' ' . $in['start_time']);
        $end = strtotime($in['date'] . ' ' . $in['end_time']);
        if ($start === false || $end === false) {
            return 'Format tanggal atau jam tidak valid.';
        }
        if ($end <= $start) {
            return 'Jam selesai harus lebih besar dari jam mulai.';
        }
        if ($start + 600 < time()) {
            return 'Waktu booking yang dipilih sudah lewat.';
        }
        return null;
    }

    private function dbError(PDOException $e)
    {
        $message = match ($e->getCode()) {
            'RB001' => 'Ruangan tidak ditemukan atau sedang nonaktif.',
            'RB002' => 'Ruangan sudah dibooking pengguna lain pada jam tersebut.',
            'RB003' => 'Ruangan sedang dipakai jadwal perkuliahan pada jam tersebut.',
            'RB004' => 'Waktu booking yang dipilih sudah lewat.',
            'RB005' => 'Keperluan peminjaman ruangan wajib diisi.',
            'RB010' => 'Data booking tidak ditemukan.',
            'RB011' => 'Anda tidak berhak membatalkan booking ini.',
            'RB012' => 'Booking ini sudah dibatalkan sebelumnya.',
            'RB013' => 'Booking sudah selesai atau terlewat sehingga tidak bisa dibatalkan.',
            'RO001' => 'Ruangan tidak ditemukan atau sedang nonaktif.',
            'RO002' => 'Ruangan masih dipakai oleh sesi sebelumnya yang belum selesai.',
            'RO003' => 'Sesi pemakaian tidak ditemukan atau sudah diakhiri.',
            '22P02' => 'Data tidak valid. Pilih ruangan dari daftar yang tersedia.',
            '23503' => 'Jam booking harus sesuai jam kuliah (jam ke-1 sampai ke-12).',
            '23505' => 'Ruangan masih memiliki sesi penggunaan yang aktif.',
            default => null,
        };
        if ($message === null) {
            error_log('[BookingController] ' . $e->getMessage());
            $message = 'Terjadi kesalahan pada server. Silakan coba lagi.';
        }
        return $message;
    }

    private function findOwnConfirmed($id)
    {
        $booking = false;
        if ($id !== '') {
            try {
                $booking = $this->bookingModel->getById($id);
            } catch (PDOException $e) {
                $booking = false;
            }
        }
        if (!$booking) {
            $this->redirect('error', 'Data booking tidak ditemukan.');
        }
        if ((string) $booking['user_id'] !== (string) $this->user['id']) {
            $this->redirect('error', 'Anda tidak berhak mengubah booking ini.');
        }
        if (($booking['status'] ?? '') !== 'confirmed') {
            $this->redirect('error', 'Booking ini sudah tidak dapat diubah.');
        }
        return $booking;
    }

    private function isAdmin(): bool
    {
        return strtolower(trim((string) ($this->user['role'] ?? ''))) === 'admin';
    }

    private function findManageableBooking(string $id, string $actionLabel): array
    {
        $booking = null;
        if ($id !== '') {
            try {
                $booking = $this->bookingModel->getById($id);
            } catch (PDOException $e) {
                $booking = null;
            }
        }
        if (!$booking) {
            $this->redirect('error', 'Data booking tidak ditemukan.', 'riwayat');
        }
        if ((string) $booking['user_id'] !== (string) $this->user['id'] && !$this->isAdmin()) {
            $this->redirect('error', "Anda tidak berhak melakukan {$actionLabel} pada booking ini.", 'riwayat');
        }
        return $booking;
    }

    private function resolveRoomName($roomId)
    {
        try {
            $rooms = $this->bookingModel->getActiveRooms();
            foreach ($rooms as $room) {
                if ((string) ($room['id'] ?? '') === (string) $roomId) {
                    $name = (string) ($room['name'] ?? '');
                    $building = (string) ($room['building'] ?? '');
                    return $building !== '' ? "{$name} ({$building})" : ($name !== '' ? $name : "Ruang #{$roomId}");
                }
            }
        } catch (PDOException $e) {
            error_log('[BookingController] Gagal mengambil nama ruangan: ' . $e->getMessage());
        }

        return "Ruang #{$roomId}";
    }

    private function sendOrganizationBookingNotification($bookingData)
    {
        $role = strtolower(trim((string) ($this->user['role'] ?? $this->user['role_name'] ?? '')));

        if ($role !== 'organisasi') {
            return;
        }

        $orgName = (string) ($this->user['organization_name'] ?? $this->user['name'] ?? 'Organisasi');

        $wa = new WhatsApp();
        $message = $wa->buildOrganizationBookingMessage([
            'organization_name' => $orgName,
            'room_name' => $this->resolveRoomName($bookingData['room_id']),
            'date' => $bookingData['date'],
            'start_time' => $bookingData['start_time'],
            'end_time' => $bookingData['end_time'],
            'purpose' => $bookingData['purpose'],
        ]);

        $result = $wa->sendToTestGroup($message, '2-5');
        if (!$result['success']) {
            error_log('[BookingController] Notif WA gagal: ' . ($result['error'] ?? 'Unknown error'));
        }
    }

    public function index()
    {
        // Halaman daftar booking terpisah sudah tidak dipakai; form peminjaman
        // diakses dari modal di halaman ruangan. Arahkan ke sana agar tidak 500.
        header('Location: index.php?controller=user&view=rooms');
        exit;
    }

    public function availableRooms()
    {
        header('Content-Type: application/json; charset=utf-8');

        $date = trim($_GET['date'] ?? '');
        $startTime = trim($_GET['start_time'] ?? '');
        $endTime = trim($_GET['end_time'] ?? '');
        $excludeId = trim($_GET['exclude_id'] ?? '') ?: null;

        if ($date === '' || $startTime === '' || $endTime === '' || strtotime($startTime) >= strtotime($endTime)) {
            echo json_encode([]);
            exit;
        }

        try {
            $rooms = $this->bookingModel->getAvailableRooms($date, $startTime, $endTime, $excludeId);
            echo json_encode($rooms);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Gagal memuat ketersediaan ruangan']);
        }
        exit;
    }

    public function store()
    {
        $this->requirePost();

        $in = $this->readInput();

        $error = $this->validateInput($in);
        if ($error) {
            $this->redirect('error', $error, 'index', $in);
        }

        try {
            $this->bookingModel->create(
                $in['room_id'],
                $this->user['id'],
                $in['date'],
                $in['start_time'],
                $in['end_time'],
                $in['purpose']
            );

            $this->sendOrganizationBookingNotification($in);

            $this->redirect('success', 'Ruangan berhasil dibooking.');
        } catch (PDOException $e) {
            $this->redirect('error', $this->dbError($e), 'index', $in);
        }
    }

    public function update()
    {
        $this->requirePost();

        $id = trim($_POST['id'] ?? '');
        $in = $this->readInput();

        $this->findOwnConfirmed($id);
        if ($this->bookingModel->hasOccupancyLog($id)) {
            $this->redirect('error', 'Booking yang sudah check-in tidak dapat diubah.', 'riwayat');
        }

        $error = $this->validateInput($in);
        if ($error) {
            $this->redirect('error', $error, 'riwayat', $in);
        }

        try {
            if (!$this->bookingModel->isRoomAvailable($in['room_id'], $in['date'], $in['start_time'], $in['end_time'], $id)) {
                $this->redirect('error', 'Ruangan sudah dibooking atau sedang dipakai jadwal perkuliahan pada jam tersebut.', 'riwayat', $in);
            }

            $updated = $this->bookingModel->updateByUser(
                $id,
                $this->user['id'],
                $in['room_id'],
                $in['date'],
                $in['start_time'],
                $in['end_time'],
                $in['purpose']
            );
            if (!$updated) {
                $this->redirect('error', 'Booking tidak dapat diubah.', 'riwayat', $in);
            }

            $this->redirect('success', 'Booking berhasil diperbarui.', 'riwayat');
        } catch (PDOException $e) {
            $this->redirect('error', $this->dbError($e), 'riwayat', $in);
        }
    }

    public function cancel()
    {
        $this->requirePost();

        $bookingId = trim($_POST['booking_id'] ?? '');

        if ($bookingId === '') {
            $this->redirect('error', 'Data booking tidak ditemukan.');
        }

        try {
            if ($this->bookingModel->hasOccupancyLog($bookingId)) {
                $this->redirect('error', 'Booking yang sudah check-in tidak dapat dibatalkan. Gunakan tombol Selesai Pakai.', 'riwayat');
            }
            $this->bookingModel->cancel($bookingId, $this->user['id'], $this->isAdmin());
            $this->redirect('success', 'Booking berhasil dibatalkan.');
        } catch (PDOException $e) {
            $this->redirect('error', $this->dbError($e));
        }
    }

    public function checkIn()
    {
        $this->requirePost();

        $bookingId = trim($_POST['booking_id'] ?? '');
        $booking = $this->findManageableBooking($bookingId, 'check-in');

        if (($booking['status'] ?? '') !== 'confirmed') {
            $this->redirect('error', 'Hanya booking berstatus terkonfirmasi yang dapat check-in.', 'riwayat');
        }

        try {
            if ($this->bookingModel->hasOccupancyLog($bookingId)) {
                $this->redirect('error', 'Booking ini sudah melakukan check-in sebelumnya.', 'riwayat');
            }

            $nowTs = time();
            $startTs = strtotime($booking['date'] . ' ' . $booking['start_time']);
            $endTs = strtotime($booking['date'] . ' ' . $booking['end_time']);
            if ($startTs === false || $endTs === false) {
                $this->redirect('error', 'Jadwal peminjaman tidak valid.', 'riwayat');
            }
            if ($nowTs < ($startTs - 600)) {
                $this->redirect('error', 'Konfirmasi hadir baru tersedia 10 menit sebelum jam mulai.', 'riwayat');
            }
            if ($nowTs >= $endTs) {
                $this->redirect('error', 'Waktu peminjaman sudah berakhir.', 'riwayat');
            }

            $this->bookingModel->syncExpired();
            $this->bookingModel->startOccupancy($booking['room_id'], $booking['user_id'], $bookingId);
            $this->redirect('success', 'Konfirmasi hadir berhasil. Ruangan sekarang berstatus Sedang Digunakan.', 'riwayat');
        } catch (PDOException $e) {
            $this->redirect('error', $this->dbError($e), 'riwayat');
        }
    }

    public function checkOut()
    {
        $this->requirePost();

        $bookingId = trim($_POST['booking_id'] ?? '');
        $this->findManageableBooking($bookingId, 'selesai pakai');

        try {
            $logId = $this->bookingModel->findActiveOccupancyLogId($bookingId);
            if (!$logId) {
                $this->redirect('error', 'Sesi pemakaian aktif tidak ditemukan atau sudah diakhiri.', 'riwayat');
            }

            $this->bookingModel->endOccupancy($logId);
            $this->redirect('success', 'Peminjaman selesai. Ruangan kini tersedia kembali.', 'riwayat');
        } catch (PDOException $e) {
            $this->redirect('error', $this->dbError($e), 'riwayat');
        }
    }

    public function slots()
    {
        header('Content-Type: application/json; charset=utf-8');

        $roomId = trim($_GET['room_id'] ?? '');
        $date = trim($_GET['date'] ?? '');

        if ($roomId === '' || $date === '' || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $roomId)) {
            echo json_encode([]);
            exit;
        }

        try {
            $slots = $this->bookingModel->getRoomSlots($roomId, $date);
            echo json_encode($slots);
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Gagal memuat slot jam']);
        }
        exit;
    }
}