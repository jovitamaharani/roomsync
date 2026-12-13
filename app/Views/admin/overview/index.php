<?php
date_default_timezone_set('Asia/Jakarta');

$activeAdminPage = 'overview';
$pageTitle = 'Ringkasan - Admin JTI';
$pageHeading = 'Ringkasan';

$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$isTrue = static fn($v): bool => in_array($v, [true, 't', 'true', 1, '1'], true);

if (!isset($schedules)) {
    require_once __DIR__ . '/../../../../Config/database.php';
    require_once __DIR__ . '/../../../Models/Schedule.php';
    $db = (new Database())->getConnection();
    $schedules = $db ? (new Schedule($db))->getToday() : [];
}

$computeStatus = static function (array $s) use ($isTrue): string {
    if (!empty($s['exception_type'])) {
        return 'Ada Pengecualian';
    }
    if ($isTrue($s['is_reported'] ?? false)) {
        return 'Selesai';
    }

    $now = date('H:i');
    $start = substr((string) ($s['start_time'] ?? '00:00'), 0, 5);
    $end = substr((string) ($s['end_time'] ?? '23:59'), 0, 5);

    if ($now < $start) {
        return 'Belum Dimulai';
    }
    if ($now > $end) {
        return 'Selesai';
    }
    return 'Sedang Berlangsung';
};

$statusClass = [
    'Belum Dimulai' => 'bg-secondary',
    'Sedang Berlangsung' => 'bg-primary',
    'Selesai' => 'bg-success',
    'Ada Pengecualian' => 'bg-warning text-dark',
];

include __DIR__ . '/../components/header.php';
include __DIR__ . '/../components/sidebar.php';
?>

<!-- BACKDROP SIDEBAR MOBILE -->
<div class="sidebar-scrim" id="sidebarScrim"></div>

<!-- MAIN CONTENT -->
<main class="main-area">

    <!-- NAVBAR -->
    <?php include __DIR__ . '/../components/navbar.php'; ?>

    <!-- TOAST NOTIFICATION -->
    <div id="toastArea" class="toast-container position-fixed top-0 end-0 p-3"></div>

    <!-- PAGE CONTENT -->
    <section class="page-content">

        <!-- RINGKASAN OVERVIEW -->
        <div class="admin-page active" id="page-overview">

            <div class="welcome-panel">
                <div>
                    <span class="welcome-kicker">
                        SISTEM ADMINISTRASI AKADEMIK
                    </span>

                    <h2>Pengelolaan ruang dan perkuliahan JTI</h2>

                    <p>
                        Kelola data akademik, jadwal kelas, aktivitas ruang,
                        dan peminjaman dalam satu tempat.
                    </p>
                </div>

                <div class="welcome-art">
                    <svg width="150" height="150" viewBox="0 0 24 24" fill="none"
                        xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M3 9.5L12 3L21 9.5V20C21 20.5523 20.5523 21 20 21H4C3.44772 21 3 20.5523 3 20V9.5Z"
                            stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M9 15C9 13.3431 10.3431 12 12 12C13.6569 12 15 13.3431 15 15"
                            stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/>
                    </svg>
                </div>
                    
                
            </div>

            <div class="row g-3 mb-4" id="summaryCards"></div>

            <div class="row g-4">
                <div class="col-12">
                    <div class="content-card today-schedule-card">

                        <div class="card-heading">
                            <div>
                                <h3>Jadwal Hari Ini</h3>
                                <p>Aktivitas perkuliahan yang tercatat</p>
                            </div>

                            <a href="<?= adminNavUrl('schedule') ?>" class="btn btn-sm btn-outline-primary">
                                Lihat jadwal &rarr;
                            </a>
                        </div>

                        <div class="table-responsive">
                            <table id="todayTable" class="display table table-striped table-hover align-middle w-100">
                                <thead>
                                    <tr>
                                        <th>Waktu</th>
                                        <th>Mata kuliah</th>
                                        <th>Kelas</th>
                                        <th>Ruang</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($schedules as $s):
                                        $status = $computeStatus($s);
                                        $badge = $statusClass[$status] ?? 'is-belum';
                                        $jam = substr((string) ($s['start_time'] ?? ''), 0, 5) . ' - ' . substr((string) ($s['end_time'] ?? ''), 0, 5);
                                        ?>

                                        <tr>
                                            <td><?= $e($jam) ?></td>
                                            <td><?= $e($s['course'] ?? '-') ?></td>
                                            <td><?= $e($s['classroom'] ?? '-') ?></td>
                                            <td><?= $e($s['room'] ?? '-') ?></td>
                                            <td>
                                                <span class="badge <?= $badge ?>" <?php if (!empty($s['exception_type'])): ?>
                                                    title="<?= $e(ucfirst((string) $s['exception_type']) . (!empty($s['exception_reason']) ? ': ' . $s['exception_reason'] : '')) ?>"
                                                <?php endif; ?>><?= $e($status) ?></span>
                                            </td>
                                        </tr>

                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    </div>
                </div>
            </div>

        </div>

    </section>

    <!-- FOOTER & SCRIPTS -->
     <script>
        document.addEventListener('DOMContentLoaded', function () {
            function initTable() {
                if (typeof DataTable === 'undefined') {
                    setTimeout(initTable, 50);
                    return;
                }
                if (document.getElementById('todayTable') && !DataTable.isDataTable('#todayTable')) {
                    new DataTable('#todayTable', {
                        pageLength: 10,
                        lengthMenu: [[10, 25, 50, -1], [10, 25, 50, "All"]],
                        order: [[0, 'asc']], 
                        layout: {
                            topStart: "pageLength",
                            topEnd: "search",
                            bottomStart: "info",
                            bottomEnd: "paging"
                        },
                        language: {
                            search: "Search:",
                            searchPlaceholder: "Search records...",
                            lengthMenu: "Show _MENU_ entries",
                            info: "Showing _START_ to _END_ of _TOTAL_ entries",
                            infoEmpty: "Showing 0 to 0 of 0 entries",
                            zeroRecords: "No matching records found",
                            emptyTable: "Tidak ada jadwal hari ini",
                            paginate: { first: "«", last: "»", next: "›", previous: "‹" }
                        }
                    });
                }
            }
            initTable();
        });
     </script>
    <?php include __DIR__ . '/../components/footer.php'; ?>