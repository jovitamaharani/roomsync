<?php
$pageTitle = 'Riwayat Okupansi - RIMORA';
$activePage = 'riwayat';
$basePath = $basePath ?? '../';

require_once __DIR__ . '/../components/header.php';
require_once __DIR__ . '/../components/navbar.php';

$e = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$formatDate = static fn($v): string => $v ? date('d/m/Y', strtotime((string) $v)) : '-';
$formatTime = static fn($v): string => $v ? date('H:i', strtotime((string) $v)) : '-';
$isTrue = static fn($v): bool => in_array($v, [true, 't', 'true', 1, '1'], true);

$logs = $logs ?? [];
$rooms = $rooms ?? [];

$sourceBadge = [
  'schedule' => ['class' => 'bg-primary-subtle text-primary', 'label' => 'Jadwal Kuliah'],
  'booking' => ['class' => 'bg-success-subtle text-success', 'label' => 'Peminjaman'],
  'report' => ['class' => 'bg-warning-subtle text-warning', 'label' => 'Laporan Kelas'],
  'other' => ['class' => 'bg-secondary-subtle text-secondary', 'label' => 'Lainnya']
];
$statusBadge = [
  'Berlangsung' => ['class' => 'bg-warning-subtle text-warning', 'label' => 'Berlangsung'],
  'Selesai' => ['class' => 'bg-secondary-subtle text-secondary', 'label' => 'Selesai'],
  'Terkonfirmasi' => ['class' => 'bg-info-subtle text-info', 'label' => 'Terkonfirmasi'],
  'Dibatalkan' => ['class' => 'bg-danger-subtle text-danger', 'label' => 'Dibatalkan'],
  'Tidak Hadir' => ['class' => 'bg-dark-subtle text-dark', 'label' => 'Tidak Hadir']
];
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<link rel="stylesheet"
  href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css">

<main id="mainApp">
  <section id="viewRiwayat" class="page-view active">
    <div class="subpage-header">
      <div class="subpage-header-container">
        <div class="subpage-title-group">
          <h1 class="hero-title">Riwayat & Log Okupansi Ruang<br>(Append-Only)</h1>
          <p class="hero-subtitle">Rekapitulasi riwayat pengisian laporan ketua kelas, eksekusi bubar kelas, peminjaman
            mahasiswa, dan audit utilisasi.</p><br>
        </div>
      </div>
    </div>

    <div class="subpage-container">
      <!-- Filter Panel -->
      <div class="filter-controls-panel log-filter-card">
        <div class="filter-header d-flex justify-content-between align-items-center">
          <div class="filter-title-group">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
              stroke-linecap="round" stroke-linejoin="round">
              <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
            </svg>
            <h3 class="mb-0">Filter dan Penyaringan Jadwal</h3>
          </div>
          <button type="button" id="btnResetFilter" class="btn btn-sm btn-outline-secondary">Reset</button>
        </div>
        <div class="filter-inputs-grid log-grid-3col">
          <div class="filter-group">
            <label for="logSearchKeyword">Cari Kata Kunci</label>
            <input type="text" id="logSearchKeyword" class="form-control"
              placeholder="Nama peminjam, dosen, ruang, kegiatan...">
          </div>

          <div class="filter-group">
            <label for="logFilterType">Jenis Aktivitas</label>
            <select id="logFilterType" class="form-select">
              <option value="">Pilih Jenis Aktivitas</option>
              <option value="schedule">Jadwal Kuliah</option>
              <option value="booking">Peminjaman Mahasiswa</option>
              <option value="report">Laporan Kelas</option>
            </select>
          </div>

          <div class="filter-group">
            <label for="logFilterRoom">Ruang</label>
            <select id="logFilterRoom" class="form-select">
              <option value="">Pilih Ruang</option>
              <?php foreach ($rooms as $room): ?>
                <option value="<?= $e($room) ?>"><?= $e($room) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <!-- Tabel Data -->
      <div class="table-card log-table-card p-3">
        <div class="table-responsive">
          <table class="table table-hover align-middle data-table w-100 mb-0" id="userOccupancyTable">
            <thead>
              <tr>
                <th class="text-nowrap">Waktu (WIB)</th>
                <th class="text-nowrap">Ruang</th>
                <th class="text-nowrap">Jenis Transaksi</th>
                <th class="text-nowrap">Pihak Terkait</th>
                <th class="text-start text-nowrap">Detail</th>
                <th class="text-nowrap">Status Akhir</th>
                <th class="text-end text-nowrap w-auto">Aksi</th>
              </tr>
            </thead>
            <tbody id="auditLogTableBody">
              <?php foreach ($logs as $log):
                $source = (string) ($log['source'] ?? 'other');
                $badge = $sourceBadge[$source] ?? $sourceBadge['other'];
                $ongoing = $isTrue($log['is_ongoing'] ?? false);

                $course = trim((string) ($log['course'] ?? ''));
                $lecturer = trim((string) ($log['lecturer'] ?? ''));
                $reportNote = trim((string) ($log['purpose'] ?? ''));

                if ($course !== '' && $lecturer !== '') {
                  $classSummary = $course . ' oleh ' . $lecturer;
                } elseif ($course !== '') {
                  $classSummary = $course;
                } elseif ($lecturer !== '') {
                  $classSummary = 'Kelas oleh ' . $lecturer;
                } else {
                  $classSummary = '';
                }

                if ($source === 'report') {
                  if ($classSummary !== '' && $reportNote !== '') {
                    $detail = $classSummary . ' (' . $reportNote . ')';
                  } elseif ($classSummary !== '') {
                    $detail = $classSummary;
                  } else {
                    $detail = $reportNote !== '' ? $reportNote : '-';
                  }
                } elseif ($source === 'schedule') {
                  $detail = $classSummary !== '' ? $classSummary : '-';
                } else {
                  $detail = $reportNote !== '' ? $reportNote : '-';
                }

                $actorSub = $log['classroom'] ?? ($log['user_role'] ?? '');
                $finalStatus = $log['status_label'] ?? ($ongoing ? 'Berlangsung' : 'Selesai');
                $statusInfo = $statusBadge[$finalStatus] ?? ['class' => 'bg-secondary-subtle text-secondary', 'label' => $finalStatus];
                $isBookingConfirmed = ($source === 'booking' && $finalStatus === 'Terkonfirmasi');
                $rawTimestamp = strtotime((string) ($log['start_time'] ?? 'now'));
                $timeRange = $formatTime($log['start_time']) . ' - ' . $formatTime($log['end_time']);
                $dateFormatted = $formatDate($log['usage_date'] ?? $log['start_time']);
                ?>
                <tr data-source="<?= $e($source) ?>" data-room="<?= $e($log['room'] ?? '') ?>">
                  <td class="text-nowrap" data-order="<?= $rawTimestamp ?>">
                    <span class="fw-semibold text-body"><?= $e($dateFormatted) ?></span>
                    <small class="text-muted d-block"><?= $e($timeRange) ?></small>
                  </td>
                  <td class="text-nowrap text-muted small">
                    <?= $e($log['room'] ?? '-') ?>
                  </td>
                  <td class="text-nowrap">
                    <span class="badge text-nowrap px-2 py-1 <?= $badge['class'] ?>"><?= $badge['label'] ?></span>
                  </td>
                  <td class="text-nowrap">
                    <span class="fw-semibold text-body"><?= $e($log['user_name'] ?? '-') ?></span>
                    <?php if (!empty($actorSub)): ?>
                      <small class="text-muted d-block"><?= $e($actorSub) ?></small>
                    <?php endif; ?>
                  </td>
                  <td class="text-start text-muted small"><?= $e($detail) ?></td>
                  <td class="text-nowrap">
                    <span class="badge text-nowrap px-2 py-1 <?= $statusInfo['class'] ?>">
                      <?= $e($statusInfo['label']) ?>
                    </span>
                  </td>
                  <td class="text-end text-nowrap w-auto">
                    <?php if ($isBookingConfirmed):
                      $rawDate = (string) ($log['usage_date'] ?? $log['start_time'] ?? '');
                      $dateIso = $rawDate ? date('Y-m-d', strtotime($rawDate)) : '';
                      $startTime = !empty($log['start_time']) ? date('H:i', strtotime((string) $log['start_time'])) : '';
                      $endTime = !empty($log['end_time']) ? date('H:i', strtotime((string) $log['end_time'])) : '';
                      ?>
                      <div class="d-inline-flex align-items-center justify-content-end gap-1 flex-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 text-nowrap btn-edit-booking"
                          style="font-size: 0.75rem; line-height: 1.5;" data-bs-toggle="modal"
                          data-bs-target="#bookingModal" data-id="<?= $e($log['id']) ?>"
                          data-room-id="<?= $e($log['room_id'] ?? '') ?>" data-room-name="<?= $e($log['room'] ?? '') ?>"
                          data-date="<?= $e($dateIso) ?>" data-start="<?= $e($startTime) ?>" data-end="<?= $e($endTime) ?>"
                          data-purpose="<?= $e($log['purpose'] ?? '') ?>">
                          <i class="bi bi-pencil-square" style="font-size: 0.75rem;"></i> Edit
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 text-nowrap"
                          style="font-size: 0.75rem; line-height: 1.5;" data-bs-toggle="modal"
                          data-bs-target="#deleteBookingModal" data-id="<?= $e($log['id']) ?>"
                          data-room-name="<?= $e($log['room'] ?? '') ?>" data-date="<?= $e($dateIso) ?>"
                          data-time="<?= $e($startTime . ' - ' . $endTime) ?>">
                          <i class="bi bi-x-circle" style="font-size: 0.75rem;"></i> Batalkan
                        </button>
                      </div>
                    <?php else: ?>
                      <span class="text-muted small">-</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="schedule-pagination-wrap pt-1 pb-2" id="riwayatPagination">
          <nav class="room-pagination d-flex justify-content-center gap-1" id="riwayatPaginationNav"
            aria-label="Navigasi halaman riwayat"></nav>
        </div>
      </div>
    </div>
  </section>
</main>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="assets/js/user/riwayat.js"></script>

<?php
require_once __DIR__ . '/../components/modals.php';
require_once __DIR__ . '/../components/footer.php';
?>