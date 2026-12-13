<?php
$pageTitle = 'Jadwal Mata Kuliah - RIMORA';
$activePage = 'schedule';
$basePath = $basePath ?? '../';

$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

require_once __DIR__ . '/../components/header.php';
require_once __DIR__ . '/../components/navbar.php';

$schedules = $schedules ?? [];
$filterOptions = $filterOptions ?? [];
$dbError = $dbError ?? null;

$isTrue = static fn($v): bool => in_array($v, [true, 't', 'true', 1, '1'], true);

$computeStatus = static function (array $s) use ($isTrue): string {
  if (!empty($s['exception_type']))
    return 'Ada Pengecualian';
  if ($isTrue($s['is_reported'] ?? false))
    return 'Selesai';

  $now = date('H:i');
  $start = substr((string) ($s['start_time'] ?? '00:00'), 0, 5);
  $end = substr((string) ($s['end_time'] ?? '23:59'), 0, 5);

  if ($now < $start)
    return 'Belum Dimulai';
  if ($now > $end)
    return 'Selesai';
  return 'Sedang Berlangsung';
};

$statusClass = [
  'Belum Dimulai' => 'is-belum',
  'Sedang Berlangsung' => 'is-sedang',
  'Selesai' => 'is-selesai',
  'Ada Pengecualian' => 'is-ubah',
];

$fromSchedules = static function (string $key) use ($schedules): array {
  $v = array_values(array_unique(array_filter(array_column($schedules, $key))));
  natsort($v);
  return array_values($v);
};
$roomOptions = !empty($filterOptions['rooms']) ? $filterOptions['rooms'] : $fromSchedules('room');
$classOptions = !empty($filterOptions['classes']) ? $filterOptions['classes'] : $fromSchedules('classroom');

// Gabungkan jadwal kelas gabungan (hari, jam, ruang, matkul, dosen, status sama) menjadi 1 baris
$groupedSchedules = [];
foreach ($schedules as $s) {
  $status = $computeStatus($s);
  $key = implode('|', [
    (int) ($s['day_of_week'] ?? 0),
    substr((string) ($s['start_time'] ?? ''), 0, 5),
    substr((string) ($s['end_time'] ?? ''), 0, 5),
    strtolower(trim((string) ($s['room'] ?? ''))),
    strtolower(trim((string) ($s['course'] ?? ''))),
    strtolower(trim((string) ($s['lecturer'] ?? ''))),
    $status,
  ]);
  if (!isset($groupedSchedules[$key])) {
    $groupedSchedules[$key] = $s;
    $groupedSchedules[$key]['_classes'] = [];
  }
  $cls = trim((string) ($s['classroom'] ?? ''));
  if ($cls !== '' && !in_array($cls, $groupedSchedules[$key]['_classes'], true)) {
    $groupedSchedules[$key]['_classes'][] = $cls;
  }
}
foreach ($groupedSchedules as &$gs) {
  if (!empty($gs['_classes'])) {
    natsort($gs['_classes']);
    $gs['classroom'] = implode('/', $gs['_classes']);
  }
}
unset($gs);

$normalize = static fn(string $v): string => strtolower(preg_replace('/[^a-z0-9]/i', '', $v));

$initialRoom = '';
$roomNotFound = false;
$roomParam = $_GET['room'] ?? '';
$roomParam = is_string($roomParam) ? trim($roomParam) : '';

if ($roomParam !== '') {
  foreach ($roomOptions as $opt) {
    if (strcasecmp((string) $opt, $roomParam) === 0) {
      $initialRoom = (string) $opt;
      break;
    }
  }
  if ($initialRoom === '' && $normalize($roomParam) !== '') {
    foreach ($roomOptions as $opt) {
      if ($normalize((string) $opt) === $normalize($roomParam)) {
        $initialRoom = (string) $opt;
        break;
      }
    }
  }
  $roomNotFound = $initialRoom === '';
}

$hariNama = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
$namaHari = $hariNama[(int) date('N') - 1];

$emptyMsg = (int) date('N') >= 6
  ? 'Hari ini ' . $namaHari . ' (akhir pekan), tidak ada perkuliahan. Jadwal hanya tersedia Senin–Jumat.'
  : 'Tidak ada jadwal kuliah hari ini (' . $namaHari . ').';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<link rel="stylesheet"
  href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css">

<main id="mainApp">
  <section id="viewSchedule" class="page-view active">
    <div class="schedule-page-header">
      <div class="schedule-page-inner">
        <h1 class="hero-title">Jadwal Mata Kuliah</h1>
        <p class="hero-subtitle">Jadwal perkuliahan hari ini untuk seluruh kelas dan ruangan.</p>
      </div>
    </div>

    <div class="subpage-container">

      <?php if ($dbError): ?>
        <div class="alert alert-warning" role="alert"><?= $e($dbError) ?></div>
      <?php endif; ?>

      <?php if ($roomNotFound): ?>
        <div class="alert alert-warning" role="alert">
          Ruang "<?= $e($roomParam) ?>" tidak ditemukan. Menampilkan semua ruang.
        </div>
      <?php endif; ?>

      <div class="filter-controls-panel schedule-filters">
        <div class="filter-header">
          <div class="filter-title-group">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
              stroke-linecap="round" stroke-linejoin="round">
              <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
            </svg>
            <h3>Filter dan Penyaringan Jadwal</h3>
          </div>
        </div>

        <div class="filter-inputs-grid schedule-grid-5col">
          <div class="filter-group">
            <label for="scheduleSearch">Cari Jadwal</label>
            <input id="scheduleSearch" class="form-control" type="search" autocomplete="off"
              placeholder="Mata kuliah, dosen, atau ruang...">
          </div>

          <div class="filter-group">
            <label for="scheduleRoomFilter">Ruang Kelas</label>
            <select id="scheduleRoomFilter" class="form-select js-searchable-select">
              <option value="">Pilih Ruang</option>
              <?php foreach ($roomOptions as $room): ?>
                <option value="<?= $e($room) ?>" <?= (string) $room === $initialRoom ? 'selected' : '' ?>>
                  <?= $e($room) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="filter-group">
            <label for="scheduleClassFilter">Kelas</label>
            <select id="scheduleClassFilter" class="form-select js-searchable-select">
              <option value="">Pilih Kelas</option>
              <?php foreach ($classOptions as $kelas): ?>
                <option value="<?= $e($kelas) ?>"><?= $e($kelas) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="filter-group">
            <label for="scheduleStatusFilter">Status</label>
            <select id="scheduleStatusFilter" class="form-select">
              <option value="">Semua Status</option>
              <option value="Belum Dimulai">Belum Dimulai</option>
              <option value="Sedang Berlangsung">Sedang Berlangsung</option>
              <option value="Selesai">Selesai</option>
              <option value="Ada Pengecualian">Ada Pengecualian</option>
            </select>
          </div>

          <div class="filter-group">
            <label for="scheduleDateFilter">Tanggal</label>
            <input type="date" id="scheduleDateFilter" class="form-control" value="<?= $e(date('Y-m-d')) ?>">
          </div>

          <button type="button" id="scheduleResetBtn" class="schedule-reset-btn" title="Reset filter"
            aria-label="Reset filter">
            <svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="M3 12a9 9 0 1 0 3-6.7L3 8"></path>
              <path d="M3 3v5h5"></path>
            </svg>
          </button>
        </div>
      </div>

      <div class="table-card schedule-table-card">
        <div class="table-responsive">
          <table id="masterScheduleTable" class="table table-hover align-middle data-table w-100 mb-0"
            data-empty-msg="<?= $e($emptyMsg) ?>">
            <thead>
              <tr>
                <th class="text-nowrap">Jam Kuliah</th>
                <th class="text-nowrap">Ruang</th>
                <th class="text-nowrap">Mata Kuliah</th>
                <th class="text-nowrap">Dosen Pengampu</th>
                <th class="text-nowrap">Kelas</th>
                <th class="text-nowrap">Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($groupedSchedules as $s):
                $status = $computeStatus($s);
                $badge = $statusClass[$status] ?? 'is-belum';
                $jam = substr((string) ($s['start_time'] ?? ''), 0, 5) . ' - ' . substr((string) ($s['end_time'] ?? ''), 0, 5);
                ?>
                <tr data-day="<?= (int) ($s['day_of_week'] ?? 0) ?>">
                  <td class="text-nowrap"><span class="fw-semibold text-body"><?= $e($jam) ?></span></td>
                  <td class="text-nowrap"><span class="room-code-badge"><?= $e($s['room'] ?? '-') ?></span></td>
                  <td class="text-body"><?= $e($s['course'] ?? '-') ?></td>
                  <td class="text-body"><?= $e($s['lecturer'] ?? '-') ?></td>
                  <td class="text-nowrap text-body"><?= $e($s['classroom'] ?? '-') ?></td>
                  <td class="text-nowrap">
                    <span class="schedule-status-badge <?= $badge ?>" <?php if (!empty($s['exception_type'])): ?>
                        title="<?= $e(ucfirst((string) $s['exception_type']) . (!empty($s['exception_reason']) ? ': ' . $s['exception_reason'] : '')) ?>"
                      <?php endif; ?>><?= $e($status) ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="schedule-pagination-wrap pt-1 pb-2" id="schedulePagination">
          <nav class="room-pagination d-flex justify-content-center gap-1" id="customPaginationNav">
            <!-- Tombol dibuat otomatis oleh JS sesuai jumlah data -->
          </nav>
        </div>
      </div>
    </div>
  </section>
</main>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="assets/js/user/schedule.js"></script>

<?php require_once __DIR__ . '/../components/footer.php'; ?>