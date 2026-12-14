<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../../../Config/database.php';

$db = (new Database())->getConnection();

$roomModel = null;
$getRoom = static function () use ($db, &$roomModel): Room {
    if ($roomModel === null) {
        require_once __DIR__ . '/../../Models/Room.php';
        $roomModel = new Room($db);
    }
    return $roomModel;
};

$view = $_GET['view'] ?? $_GET['action'] ?? 'rooms';
if ($view === 'index') {
    $view = 'rooms';
}
$basePath = '';

switch ($view) {
    case 'landing':
    case 'beranda':
        $rm = $getRoom();
        $stats = $rm->getStats();
        $previewRooms = $rm->getPreview(3);
        require_once __DIR__ . '/dashboard/index.php';
        break;

    case 'schedule':
    case 'jadwal':
        require_once __DIR__ . '/../../Models/Schedule.php';
        $scheduleModel = new Schedule($db);

        $bulan = (int) date('n');
        $semester = ($bulan >= 9 || $bulan <= 2) ? 'Ganjil' : 'Genap';

        $schedules = array_values(array_filter(
            $scheduleModel->getAll(),
            fn($schedule) => $schedule['semester'] === $semester
        ));

        $filterOptions = $scheduleModel->getFilterOptions();
        require_once __DIR__ . '/schedule/index.php';
        break;

    case 'riwayat':
    case 'history':
        Auth::requireLogin();
        require_once __DIR__ . '/../../Models/OccupancyLog.php';
        $logModel = new OccupancyLog($db);

        $currentUser = Auth::user();
        $userId = $currentUser['id'] ?? ($_SESSION['user']['id'] ?? null);
        $userRole = $currentUser['role'] ?? ($_SESSION['user']['role'] ?? null);
        $userClassId = $currentUser['class_id'] ?? ($_SESSION['user']['class_id'] ?? null);

        $from = date('Y-m-d', strtotime('-30 days'));
        $to = date('Y-m-d', strtotime('+30 days'));

        $logs = $logModel->getHistory($from, $to, null, $userId, $userRole, 5000, $userClassId);
        $rooms = $logModel->getRoomNames();

        require_once __DIR__ . '/riwayat/index.php';
        break;

    case 'room_detail':
    case 'room-detail':
        // View terpisah tidak ada; halaman ruangan otomatis membuka modal detail
        // lewat parameter ?room=<id>. Redirect agar tautan lama tetap berfungsi.
        $roomId = trim((string) ($_GET['id'] ?? ''));
        $roomUrl = 'index.php?controller=user&view=rooms';
        if ($roomId !== '') {
            $roomUrl .= '&room=' . rawurlencode($roomId);
        }
        header('Location: ' . $roomUrl);
        exit;

    case 'login':
        require_once __DIR__ . '/login/index.php';
        break;

    case 'activity':
    case 'activity_control':
        Auth::requireRole(['Admin', 'Ketua Kelas']);
        require_once __DIR__ . '/activity_control/index.php';
        break;

    case 'profile':
        Auth::requireLogin();
        require_once __DIR__ . '/../../Models/User.php';
        $profile = (new User($db))->getProfile(Auth::user()['id']);
        $_SESSION['user']['photo'] = $profile['photo_path'] ?? null;
        if (!$profile) {
            Auth::logout();
            header('Location: index.php?controller=auth&action=login');
            exit;
        }
        require_once __DIR__ . '/profile/index.php';
        break;

    case 'laporan_bubar':
    case 'laporan-bubar':
        Auth::requireRole(['Admin', 'Ketua Kelas']);
        require_once __DIR__ . '/laporan_bubar/index.php';
        break;

    case 'rooms':
    case 'dashboard':
    default:
        require_once __DIR__ . '/../../Models/Room.php';
        $rm = $getRoom();

        $keyword = trim($_GET['keyword'] ?? '');
        $filterDate = trim($_GET['date'] ?? '');
        if ($filterDate !== '' && !Room::isValidDate($filterDate)) {
            $filterDate = '';
        }

        if ($filterDate !== '') {
            $rooms = $rm->getByDate($filterDate, $keyword);
            $stats = $rm->getStatsByDate($filterDate, $keyword === '' ? $rooms : null);
        } else {
            $rooms = $keyword !== '' ? $rm->search($keyword) : $rm->getAll();
            $stats = $rm->getStats();
        }

        if (isset($_GET['format']) && $_GET['format'] === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'date' => $filterDate,
                'stats' => $stats,
                'rooms' => array_map(static function (array $r): array {
                    $classes = $r['classes'] ?? array_values(array_unique(array_filter([
                        $r['current_class'] ?? null,
                        $r['booking_class'] ?? null,
                    ])));
                    return [
                        'id' => $r['id'],
                        'name' => $r['name'],
                        'building' => $r['building'],
                        'floor' => (int) $r['floor'],
                        'capacity' => (int) $r['capacity'],
                        'chairs' => isset($r['chairs']) ? (int) $r['chairs'] : null,
                        'tables' => isset($r['tables']) ? (int) $r['tables'] : null,
                        'facilities' => $r['facilities'] ?? '',
                        'is_active' => (bool) ($r['is_active'] ?? true),
                        'status' => strtolower($r['status'] ?? 'kosong'),
                        'image_path' => $r['image_path'] ?? null,
                        'room_type' => $r['room_type'] ?? 'Lain-Lain',
                        'current_course' => $r['current_course'] ?? null,
                        'current_lecturer' => $r['current_lecturer'] ?? null,
                        'current_class' => $r['current_class'] ?? null,
                        'current_start' => !empty($r['current_start']) ? substr((string) $r['current_start'], 0, 5) : null,
                        'current_end' => !empty($r['current_end']) ? substr((string) $r['current_end'], 0, 5) : null,
                        'current_purpose' => $r['current_purpose'] ?? null,
                        'booking_class' => $r['booking_class'] ?? null,
                        'free_from' => !empty($r['free_from']) ? substr((string) $r['free_from'], 0, 5) : null,
                        'free_until' => !empty($r['free_until']) ? substr((string) $r['free_until'], 0, 5) : null,
                        'next_event_type' => $r['next_event_type'] ?? null,
                        'classes' => $classes,
                        'date_sessions' => $r['date_sessions'] ?? null,
                        'filter_date' => $r['filter_date'] ?? null,
                        'total_slots' => isset($r['total_slots']) ? (int) $r['total_slots'] : null,
                        'free_slots' => isset($r['free_slots']) ? (int) $r['free_slots'] : null,
                        'bookable_slots' => isset($r['bookable_slots']) ? (int) $r['bookable_slots'] : null,
                        'free_ranges' => $r['free_ranges'] ?? null,
                    ];
                }, $rooms),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        require_once __DIR__ . '/rooms/index.php';
        break;
}