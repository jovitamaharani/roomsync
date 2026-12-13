<?php
$pageTitle = 'Ruang Kelas - RIMORA';
$activePage = 'rooms';
$basePath = $basePath ?? '../';

// ---------- Data dari hub ----------
$rooms = $rooms ?? [];
$stats = $stats ?? ['total' => 0, 'kosong' => 0, 'terpakai' => 0];
$filterDate = $filterDate ?? '';
$keyword = $keyword ?? trim($_GET['keyword'] ?? '');

// ---------- Jadwal mingguan untuk modal "Cek Jadwal" ----------
// Diambil lewat model Room. Sengaja tidak memakai model/controller/view Jadwal.
// Jika gagal, halaman ruangan tetap terbuka dan modal menampilkan peringatan.
$roomSchedules = [];
$scheduleError = null;
if (isset($roomModel) && method_exists($roomModel, 'getWeeklySchedules')) {
  try {
    $roomSchedules = $roomModel->getWeeklySchedules();
  } catch (Throwable $e) {
    error_log('[user/rooms] getWeeklySchedules gagal: ' . $e->getMessage());
    $scheduleError = 'Data jadwal tidak dapat dimuat saat ini.';
  }
} else {
  $scheduleError = 'Data jadwal belum tersedia';
}

// ---------- Pilihan lantai & kelas diambil dari data ----------
$floors = array_values(array_unique(array_map('intval', array_column($rooms, 'floor'))));
sort($floors);

$classes = [];
if (isset($roomModel) && method_exists($roomModel, 'getActiveClasses')) {
  try {
    $classes = $roomModel->getActiveClasses();
  } catch (Throwable $e) {
    error_log('[user/rooms] getActiveClasses gagal: ' . $e->getMessage());
  }
}
if (empty($classes)) {
  foreach ($roomSchedules as $list) {
    foreach ($list as $s) {
      if (!empty($s['classroom'])) {
        $classes[] = $s['classroom'];
      }
    }
  }
  foreach ($rooms as $r) {
    if (!empty($r['current_class'])) {
      $classes[] = $r['current_class'];
    }
    if (!empty($r['booking_class'])) {
      $classes[] = $r['booking_class'];
    }
  }
  $classes = array_values(array_unique($classes));
  natsort($classes);
  $classes = array_values($classes);
}

$modeBadgeText = 'Status Saat Ini';
if ($filterDate !== '') {
  $dtBadge = DateTime::createFromFormat('Y-m-d', $filterDate);
  if ($dtBadge) {
    $hariPendek = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
    $bulanPendek = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
    $dow = (int) $dtBadge->format('N');
    $mon = (int) $dtBadge->format('n');
    $modeBadgeText = 'Tanggal: ' . ($hariPendek[$dow] ?? '') . ', ' . $dtBadge->format('j') . ' ' . ($bulanPendek[$mon] ?? '') . ' ' . $dtBadge->format('Y');
  }
}

// ---------- Fungsi bantu ----------
$esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$nowWib = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
$todayDow = (int) $nowWib->format('N');
$nowWibHm = $nowWib->format('H:i');

$formatRealTimeFree = static function (?string $freeFrom, ?string $freeUntil, ?string $nextEventType = null) use ($nowWibHm): string {
  $dot = static fn(string $t): string => str_replace(':', '.', substr($t, 0, 5));
  $fromRaw = $freeFrom ? substr($freeFrom, 0, 5) : '';
  $untilRaw = $freeUntil ? substr($freeUntil, 0, 5) : '';
  $suffix = ($untilRaw !== '' && $nextEventType === 'booking') ? ' · Akan dipinjam' : '';

  if ($nowWibHm >= '18:00') {
    return 'Jam operasional hari ini selesai (07.00 - 18.00 WIB)';
  }
  if ($nowWibHm < '07:00') {
    if ($untilRaw !== '' && $untilRaw <= '07:00') {
      return $nextEventType === 'booking'
        ? 'Di luar jam operasional · Akan dipinjam mulai 07.00 WIB'
        : 'Di luar jam operasional · Terjadwal mulai 07.00 WIB';
    }
    $until = $untilRaw !== '' ? $untilRaw : '18:00';
    return 'Tersedia mulai 07.00 - ' . $dot($until) . ' WIB' . $suffix;
  }
  $from = ($fromRaw !== '' && $fromRaw > '07:00') ? $fromRaw : '07:00';
  $until = $untilRaw !== '' ? $untilRaw : '18:00';
  if ($from >= $until) {
    return 'Tidak ada sisa sesi kosong hari ini';
  }
  return $dot($from) . ' - ' . $dot($until) . ' WIB' . $suffix;
};

$formatFreeRanges = static function (array $ranges): string {
  if (!$ranges) {
    return '';
  }
  $dot = static fn(string $t): string => str_replace(':', '.', substr($t, 0, 5));
  $parts = [];
  foreach (array_slice($ranges, 0, 2) as $rg) {
    $parts[] = $dot((string) ($rg['start'] ?? '')) . ' - ' . $dot((string) ($rg['end'] ?? ''));
  }
  $text = 'Tersedia: ' . implode(', ', $parts) . ' WIB';
  if (count($ranges) > 2) {
    $text .= ' (+' . (count($ranges) - 2) . ' celah)';
  }
  return $text;
};

require_once __DIR__ . '/../components/header.php';
require_once __DIR__ . '/../components/navbar.php';
$user = $user ?? (class_exists('Auth') ? Auth::user() : ($_SESSION['user'] ?? null));
$isLoggedIn = !empty($user);
$loginUrl = 'index.php?controller=auth&action=login';
?>

<style>
  .room-name a {
    color: inherit;
    text-decoration: none;
  }

  .room-name a:hover {
    text-decoration: underline;
  }

  /* Date picker pada jadwal modal detail */
  .timeline-date-picker {
    display: flex;
    align-items: center;
    gap: 8px;
  }

  #detailFilterTanggal {
    width: 160px;
    min-width: 145px;
  }

  @media (max-width: 480px) {
    .timeline-header {
      align-items: flex-start !important;
      flex-direction: column !important;
      gap: 8px !important;
    }

    #detailFilterTanggal {
      width: 100%;
    }
  }
</style>

<main id="mainApp">
  <section id="viewDashboard" class="page-view active">
    <!-- HERO SECTION -->
    <div class="dashboard-hero">
      <div class="hero-overlay"></div>
      <div class="hero-content">
        <h1 class="hero-title">Ruang Kelas</h1>
        <p class="hero-subtitle">Pemantauan okupansi dan alokasi ruang kelas kampus secara langsung.</p>

        <!-- Pencarian -->
        <div class="hero-search-pill d-flex align-items-center bg-white rounded-pill px-4 py-2 mx-auto shadow-sm">
          <div class="search-input-group w-100 d-flex align-items-center">
            <i class="bi bi-search text-secondary fs-5 me-3 flex-shrink-0" aria-hidden="true"></i>
            <input type="search" id="quickSearchInput"
              class="form-control border-0 shadow-none bg-transparent p-0 fs-6 text-dark"
              placeholder="Cari berdasarkan nama ruang, gedung, atau fasilitas..." value="<?= $esc($keyword) ?>"
              oninput="app.handleSearchInput(this.value)" autocomplete="off">
            <button type="button"
              class="btn btn-sm btn-light rounded-circle p-0 d-flex align-items-center justify-content-center flex-shrink-0 ms-2 btn-search-clear"
              id="btnClearSearch" onclick="app.clearSearch()"
              style="display: <?= $keyword !== '' ? 'flex' : 'none' ?>; width: 28px; height: 28px;"
              aria-label="Hapus pencarian">&times;</button>
          </div>
        </div>
      </div>
    </div>

    <!-- MAIN CONTAINER: STATISTIK, FILTER, DAFTAR RUANG -->
    <div class="dashboard-main-container">

      <!-- Statistik -->
      <div class="stats-grid">
        <div class="stat-card stat-total">
          <div class="stat-icon-wrapper blue">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
              stroke-linecap="round" stroke-linejoin="round">
              <rect x="4" y="3" width="16" height="18" rx="2"></rect>
              <path d="M9 3v18"></path>
              <circle cx="15" cy="12" r="1.5" fill="currentColor"></circle>
            </svg>
          </div>
          <div class="stat-content">
            <span class="stat-label">TOTAL RUANGAN</span>
            <div class="stat-number" id="statTotalRooms"><?= (int) ($stats['total'] ?? 0) ?></div>
            <span class="stat-sub">Terdaftar di Sistem</span>
          </div>
        </div>

        <div class="stat-card stat-terpakai">
          <div class="stat-icon-wrapper red">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
              stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="10"></circle>
              <line x1="15" y1="9" x2="9" y2="15"></line>
              <line x1="9" y1="9" x2="15" y2="15"></line>
            </svg>
          </div>
          <div class="stat-content">
            <span class="stat-label">TERPAKAI</span>
            <div class="stat-number text-red" id="statInUseRooms"><?= (int) ($stats['terpakai'] ?? 0) ?></div>
            <span class="stat-sub"
              id="statInUseSub"><?= $filterDate !== '' ? 'Penuh / Tidak Tersedia' : 'Perkuliahan Aktif' ?></span>
          </div>
        </div>

        <div class="stat-card stat-kosong">
          <div class="stat-icon-wrapper green">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
              stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="10"></circle>
              <polyline points="8 12 11 15 16 9"></polyline>
            </svg>
          </div>
          <div class="stat-content">
            <span class="stat-label">KOSONG</span>
            <div class="stat-number text-green" id="statAvailableRooms"><?= (int) ($stats['kosong'] ?? 0) ?></div>
            <span class="stat-sub" id="statAvailableSub"><?= $filterDate !== ''
              ? (int) ($stats['kosong_penuh'] ?? 0) . ' Sepanjang Hari · ' . (int) ($stats['sebagian'] ?? 0) . ' Sebagian'
              : 'Siap Digunakan' ?></span>
          </div>
        </div>

        <div class="stat-card stat-clock">
          <div class="stat-icon-wrapper purple">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
              stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="10"></circle>
              <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
          </div>
          <div class="stat-content">
            <span class="stat-label">WAKTU TERKINI (WIB)</span>
            <div class="stat-number time-display" id="currentTimeClock">--:--:--</div>
            <span class="stat-sub" id="currentDateDisplay"></span>
          </div>
        </div>
      </div>

      <!-- Filter -->
      <div class="filter-controls-panel">
        <div class="filter-header">
          <div class="filter-title-group">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
              stroke-linecap="round" stroke-linejoin="round">
              <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
            </svg>
            <h3>Filter dan Penyaringan Ruang</h3>
            <span id="filterModeBadge"
              class="badge rounded-pill fw-semibold <?= $filterDate !== '' ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-secondary border' ?>"
              style="font-size: 10.5px;"><?= $esc($modeBadgeText) ?></span>
          </div>
        </div>

        <div class="filter-inputs-grid room-reset-grid">
          <div class="filter-group">
            <label for="filterStatus">Status Ruang</label>
            <select id="filterStatus" class="form-select" onchange="app.applyFilters()">
              <option value="ALL">Semua Status</option>
              <option value="KOSONG">Kosong / Ada Slot</option>
              <option value="SEBAGIAN">Tersedia Sebagian</option>
              <option value="TERPAKAI">Terpakai</option>
            </select>
          </div>

          <div class="filter-group">
            <label for="filterLantai">Lantai</label>
            <select id="filterLantai" class="form-select" onchange="app.applyFilters()">
              <option value="ALL">Semua Lantai</option>
              <?php foreach ($floors as $fl): ?>
                <option value="<?= $fl ?>">Lantai <?= $fl ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="filter-group">
            <label for="filterKapasitas">Kapasitas Ruang</label>
            <select id="filterKapasitas" class="form-select" onchange="app.applyFilters()">
              <option value="ALL">Semua Kapasitas</option>
              <option value="LT30">&lt; 30 Mahasiswa</option>
              <option value="30-35">30 - 35 Mahasiswa</option>
              <option value="GT35">&gt; 35 Mahasiswa</option>
            </select>
          </div>

          <div class="filter-group">
            <label for="filterTanggal">Tanggal</label>
            <input type="date" id="filterTanggal" class="form-control" value="<?= $esc($filterDate) ?>"
              onchange="app.handleDateChange(this.value)"
              title="Pilih tanggal untuk melihat jadwal/penggunaan pada hari tertentu. Kosongkan untuk status saat ini.">
          </div>

          <button type="button" id="btnResetFilters" class="schedule-reset-btn" title="Reset filter"
            aria-label="Reset filter" onclick="app.resetFilters()">
            <svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="M3 12a9 9 0 1 0 3-6.7L3 8"></path>
              <path d="M3 3v5h5"></path>
            </svg>
          </button>
        </div>

        <!-- Tampilan cepat -->
        <div class="quick-status-pills">
          <span class="pills-label">Tampilan Cepat:</span>
          <button class="status-tab-btn active" data-filter="ALL"
            onclick="app.setQuickFilter('all', 'ALL', this)">Semua</button>
          <button class="status-tab-btn" data-filter="KOSONG"
            onclick="app.setQuickFilter('status', 'KOSONG', this)">Kosong</button>
          <button class="status-tab-btn" data-filter="TERPAKAI"
            onclick="app.setQuickFilter('status', 'TERPAKAI', this)">Terpakai</button>
          <?php foreach ($floors as $fl): ?>
            <button class="status-tab-btn" data-floor="<?= $fl ?>"
              onclick="app.setQuickFilter('floor', '<?= $fl ?>', this)">Lantai <?= $fl ?></button>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Daftar ruang -->
      <div class="rooms-section-header">
        <h2 class="section-title">Daftar Ruang Perkuliahan</h2>
        <span class="showing-count" id="showingCountText">
          Menampilkan <?= min(9, count($rooms)) ?> dari <?= count($rooms) ?> Ruangan
        </span>
      </div>

      <div class="room-cards-grid" id="roomCardsGrid" data-logged-in="<?= $isLoggedIn ? '1' : '0' ?>"
        data-login-url="<?= $esc($loginUrl) ?>">
        <?php foreach ($rooms as $r):
          $status = strtolower($r['status'] ?? 'kosong');
          $roomClasses = $r['classes'] ?? array_values(array_unique(array_filter([
            $r['current_class'] ?? null,
            $r['booking_class'] ?? null,
          ])));
          $detailJson = htmlspecialchars(json_encode([
            'name' => $r['name'],
            'building' => $r['building'],
            'floor' => (int) $r['floor'],
            'capacity' => (int) $r['capacity'],
            'chairs' => isset($r['chairs']) ? (int) $r['chairs'] : null,
            'tables' => isset($r['tables']) ? (int) $r['tables'] : null,
            'facilities' => $r['facilities'] ?? '',
            'is_active' => (bool) ($r['is_active'] ?? true),
            'status' => $status,
            'image_path' => $r['image_path'] ?? null,
            'room_type' => $r['room_type'] ?? 'Lain-Lain',
            'current_course' => $r['current_course'] ?? null,
            'current_lecturer' => $r['current_lecturer'] ?? null,
            'current_class' => $r['current_class'] ?? null,
            'current_start' => !empty($r['current_start']) ? substr($r['current_start'], 0, 5) : null,
            'current_end' => !empty($r['current_end']) ? substr($r['current_end'], 0, 5) : null,
            'current_purpose' => $r['current_purpose'] ?? null,
            'booking_class' => $r['booking_class'] ?? null,
            'free_from' => !empty($r['free_from']) ? substr($r['free_from'], 0, 5) : null,
            'free_until' => !empty($r['free_until']) ? substr($r['free_until'], 0, 5) : null,
            'next_event_type' => $r['next_event_type'] ?? null,
            'classes' => $roomClasses,
            'date_sessions' => $r['date_sessions'] ?? null,
            'filter_date' => $r['filter_date'] ?? null,
            'total_slots' => isset($r['total_slots']) ? (int) $r['total_slots'] : null,
            'free_slots' => isset($r['free_slots']) ? (int) $r['free_slots'] : null,
            'bookable_slots' => isset($r['bookable_slots']) ? (int) $r['bookable_slots'] : null,
            'free_ranges' => $r['free_ranges'] ?? null,
          ], JSON_UNESCAPED_UNICODE), ENT_QUOTES);
          $badgeLabel = $status === 'sebagian' ? 'ADA SLOT' : strtoupper($status);
          $isBorrowable = in_array($status, ['kosong', 'sebagian'], true);
          ?>
          <article class="room-card" data-room-id="<?= $esc($r['id']) ?>" data-room="<?= $detailJson ?>"
            data-name="<?= $esc(mb_strtolower($r['name'] . ' ' . $r['building'] . ' ' . ($r['facilities'] ?? ''))) ?>"
            data-floor="<?= (int) $r['floor'] ?>" data-capacity="<?= (int) $r['capacity'] ?>"
            data-status="<?= $esc(strtoupper($status)) ?>"
            data-classes="<?= $esc(json_encode($roomClasses, JSON_UNESCAPED_UNICODE)) ?>">
            <div class="card-image-wrap" data-bs-toggle="modal" data-bs-target="#modalRoomDetail">
              <?php if (!empty($r['image_path'])): ?>
                <img src="<?= $esc($r['image_path']) ?>" alt="<?= $esc($r['name']) ?>" loading="lazy">
              <?php else: ?>
                <div class="d-flex align-items-center justify-content-center h-100 text-muted">
                  <i class="bi bi-door-open fs-1"></i>
                </div>
              <?php endif; ?>
              <div class="card-top-bar">
                <span class="room-status-badge <?= $esc($status) ?>">
                  <span class="status-dot"></span><?= $esc($badgeLabel) ?>
                </span>
              </div>
            </div>
            <div class="card-body">
              <div class="card-title-group">
                <h3 class="room-name">
                  <a href="#" data-bs-toggle="modal" data-bs-target="#modalRoomDetail"><?= $esc($r['name']) ?></a>
                </h3>
                <div class="room-location">
                  <?= $esc($r['building']) ?> &middot; Lantai <?= (int) $r['floor'] ?> &middot; Kapasitas
                  <?= (int) $r['capacity'] ?> orang
                </div>
              </div>
              <?php
              // "08:00:00" -> "08.00"
              $fmt = function ($t) {
                return str_replace(':', '.', substr($t, 0, 5));
              };
              ?>
              <div class="card-occupancy-info <?= $esc($status) ?>">
                <?php if ($filterDate !== ''): ?>
                  <?php
                  $sessions = $r['date_sessions'] ?? [];
                  $bookableSlots = (int) ($r['bookable_slots'] ?? 0);
                  $freeRanges = $r['free_ranges'] ?? [];
                  ?>
                  <?php if ($status === 'sebagian'): ?>
                    <div class="occupancy-title">
                      <span class="card-status-dot amber"></span>
                      <span>Ada Slot Kosong (<?= $bookableSlots ?> slot) &middot; <?= count($sessions) ?> sesi</span>
                    </div>
                    <div class="occupancy-detail-sub"><?= $esc($formatFreeRanges($freeRanges)) ?></div>
                  <?php elseif ($status === 'terpakai' && !empty($sessions)):
                    $first = $sessions[0];
                    $extra = count($sessions) > 1 ? ' (+' . (count($sessions) - 1) . ' sesi lain)' : '';
                    $subParts = array_filter([
                      $first['lecturer'] ?? '',
                      $first['classroom'] ?? '',
                      $fmt($first['start'] ?? '') . ' - ' . $fmt($first['end'] ?? '') . ' WIB',
                    ]);
                    ?>
                    <div class="occupancy-title">
                      <span class="card-status-dot red"></span>
                      <span><?= $first['type'] === 'booking'
                        ? 'Dibooking : ' . $esc($first['purpose'] ?? 'Peminjaman Ruang')
                        : 'Terjadwal : ' . $esc($first['course'] ?? '-') ?></span>
                    </div>
                    <div class="occupancy-detail-sub"><?= $esc(implode(' • ', $subParts) . $extra) ?></div>
                  <?php elseif ($status === 'terpakai'): ?>
                    <div class="occupancy-title">
                      <span class="card-status-dot red"></span>
                      <span>Tidak Ada Slot Tersedia</span>
                    </div>
                    <div class="occupancy-detail-sub">Waktu peminjaman sudah lewat</div>
                  <?php else: ?>
                    <div class="occupancy-title">
                      <span class="card-status-dot green"></span>
                      <span>Tidak Ada Jadwal pada Tanggal Ini</span>
                    </div>
                    <div class="occupancy-detail-sub">07.00 - 18.00 WIB</div>
                  <?php endif; ?>
                <?php elseif ($status === 'terpakai'): ?>

                  <?php if (!empty($r['current_course'])): ?>
                    <div class="occupancy-title">
                      <span class="card-status-dot red"></span>
                      <span>Saat Aktif : <?= $esc($r['current_course']) ?></span>
                    </div>
                    <div class="occupancy-detail-sub">
                      <?= $esc($r['current_lecturer']) ?> • <?= $esc($r['current_class']) ?> •
                      <?= $esc($fmt($r['current_start'])) ?> - <?= $esc($fmt($r['current_end'])) ?> WIB
                    </div>

                  <?php elseif (!empty($r['current_purpose'])): ?>
                    <div class="occupancy-title">
                      <span class="card-status-dot red"></span>
                      <span>Saat Aktif : Dipinjam</span>
                    </div>
                    <div class="occupancy-detail-sub">
                      <?= $esc($r['current_purpose']) ?>
                      <?= !empty($r['booking_class']) ? ' • ' . $esc($r['booking_class']) : '' ?>
                    </div>

                  <?php else: ?>
                    <div class="occupancy-title">
                      <span class="card-status-dot red"></span>
                      <span>Saat Aktif : Sedang digunakan</span>
                    </div>
                  <?php endif; ?>

                <?php elseif ($status === 'kosong'): ?>
                  <div class="occupancy-title">
                    <span class="card-status-dot green"></span>
                    <span>Ruangan Kosong - Siap Digunakan</span>
                  </div>
                  <div class="occupancy-detail-sub">
                    <?= $esc($formatRealTimeFree($r['free_from'] ?? null, $r['free_until'] ?? null, $r['next_event_type'] ?? null)) ?>
                  </div>
                <?php endif; ?>
              </div>

              <div class="card-actions-row">
                <a href="#" class="btn-card-detail" data-bs-toggle="modal" data-bs-target="#modalRoomDetail">
                  <span>Lihat Detail</span><span class="btn-card-arrow">&rsaquo;</span>
                </a>
                <!-- Booking Ruangan -->
                <?php if ($isBorrowable): ?>
                  <button type="button" class="btn-card-action" <?= $isLoggedIn ? ' data-bs-toggle="modal" data-bs-target="#bookingModal"' : '' ?>>
                    <span>Pinjam Ruangan</span><span class="btn-card-arrow">&rsaquo;</span>
                  </button>
                <?php else: ?>
                  <button type="button" class="btn-card-action" data-bs-toggle="modal" data-bs-target="#modalRoomSchedule">
                    <span>Cek Jadwal</span><span class="btn-card-arrow">&rsaquo;</span>
                  </button>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <div class="schedule-pagination-wrap pt-1 pb-2" id="roomPagination">
        <nav class="room-pagination d-flex justify-content-center gap-1" id="roomPaginationNav"
          aria-label="Navigasi halaman ruangan"></nav>
      </div>

      <!-- Tampilan jika tidak ada hasil -->
      <div id="noResultsState" class="empty-state-box" style="display: none;">
        <div class="empty-state-icon">
          <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <circle cx="11" cy="11" r="8"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            <line x1="8" y1="11" x2="14" y2="11"></line>
          </svg>
        </div>
        <h3>Ruangan Tidak Ditemukan</h3>
        <p>Tidak ada ruangan yang cocok dengan kriteria pencarian atau filter yang Anda terapkan.</p>
        <button class="btn-outline-primary" onclick="app.resetFilters()">Reset Semua Filter</button>
      </div>
    </div>
  </section>
</main>

<!-- MODAL DETAIL RUANGAN -->
<div class="modal fade" id="modalRoomDetail" tabindex="-1" aria-labelledby="modalRoomDetailTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 580px;">
    <div class="modal-content">

      <div class="modal-header">
        <div class="d-flex align-items-center gap-2" style="min-width: 0;">
          <span class="room-code-badge" data-field="name">-</span>
          <h5 class="modal-title fs-6 fw-bold mb-0" id="modalRoomDetailTitle" data-field="title">Detail Ruangan</h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>

      <div class="modal-body p-3">

        <!-- Banner status pemakaian -->
        <div class="room-detail-status-bar kosong" data-field="status-banner">
          <div class="status-indicator-huge">
            <span class="indicator-dot"></span>
            <span class="status-text-large" data-field="status-label">-</span>
          </div>
          <div class="status-secondary-info small" data-field="status-text"></div>
        </div>

        <!-- Foto + kartu info -->
        <div class="room-meta-grid">
          <div class="room-img-container">
            <img data-field="image" alt="" class="d-none">
            <div data-field="image-placeholder"
              class="d-flex align-items-center justify-content-center h-100 text-muted" style="background: #e8edf4;">
              <i class="bi bi-door-open" style="font-size: 3rem;"></i>
            </div>
            <div class="room-location-tag" data-field="location">-</div>
          </div>

          <div class="room-quick-specs">
            <div class="spec-card">
              <span class="spec-label">Kapasitas Tempat Duduk</span>
              <span class="spec-value" data-field="capacity">-</span>
              <span class="spec-desc" data-field="seating"></span>
            </div>
            <div class="spec-card">
              <span class="spec-label">Tipe Ruangan</span>
              <span class="spec-value" data-field="room-type">-</span>
              <span class="spec-label">Jurusan Teknologi Informasi</span>
            </div>
            <div class="spec-card">
              <span class="spec-label">Jadwal Sesi Ini</span>
              <span class="spec-value" data-field="session">-</span>
              <span class="spec-desc" data-field="session-sub"></span>
            </div>
          </div>
        </div>

        <!-- Fasilitas -->
        <div class="facilities-section">
          <h4 class="subheading-modal">Fasilitas Ruang Kelas</h4>
          <div class="facility-badges" data-field="facilities"></div>
        </div>

        <!-- Jadwal hari ini -->
        <div class="schedule-timeline-section">
          <div class="timeline-header">
            <h4 class="subheading-modal mb-0" data-field="timeline-title">Jadwal Penggunaan</h4>
            <div class="timeline-date-picker">
              <input type="date" class="form-control form-control-sm" id="detailFilterTanggal"
                aria-label="Pilih tanggal jadwal ruangan">
              <span class="timeline-date d-none" data-field="today-date"></span>
            </div>
          </div>
          <div class="timeline-list" data-field="today-list"></div>
          <div class="text-end mt-2">
            <a href="#" class="small fw-semibold text-primary text-decoration-none" role="button" data-bs-toggle="modal"
              data-bs-target="#modalRoomSchedule">Lihat jadwal seminggu &rsaquo;</a>
          </div>
        </div>
      </div>

      <div class="modal-footer py-2 px-3">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Tutup</button>
        <!-- Aksinya diisi oleh anggota lain (modal peminjaman). Hanya tampil kalau ruangan kosong. -->
        <button type="button" class="btn btn-sm btn-primary" data-action="borrow-room" data-field="borrow">
          Peminjaman Ruang Sekarang
        </button>
      </div>

    </div>
  </div>
</div>

<!-- MODAL JADWAL RUANG -->
<div class="modal fade" id="modalRoomSchedule" tabindex="-1" aria-labelledby="modalRoomScheduleTitle" aria-hidden="true"
  data-error="<?= $scheduleError ? '1' : '0' ?>" data-today="<?= (int) $todayDow ?>">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title" id="modalRoomScheduleTitle" data-field="sch-name">Jadwal Ruangan</h5>
          <div class="small text-muted" data-field="sch-location"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>

      <div class="modal-body">
        <?php if ($scheduleError): ?>
          <div class="alert alert-warning small"><?= $esc($scheduleError) ?></div>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-1 mb-3" data-field="sch-tabs"></div>
        <div class="alert alert-light border small py-2 px-3 mb-3 d-none" data-field="sch-date-banner"></div>

        <div class="table-responsive" data-field="sch-table">
          <table class="table table-sm table-striped align-middle mb-0">
            <thead>
              <tr>
                <th style="width: 120px;">Jam</th>
                <th>Mata Kuliah</th>
                <th>Dosen</th>
                <th>Kelas</th>
              </tr>
            </thead>
            <tbody data-field="sch-rows"></tbody>
          </table>
        </div>
        <div class="text-center text-muted py-4 d-none" data-field="sch-empty"></div>

        <div class="mt-3 pt-3 border-top d-none" data-field="sch-free-wrap">
          <div class="small fw-semibold mb-2">Slot Kosong Tersedia:</div>
          <div class="d-flex flex-wrap gap-2" data-field="sch-free-list"></div>
        </div>

        <div class="small text-muted mt-3" data-field="sch-footnote">
          Jadwal mingguan tetap pada tahun ajaran aktif. Pembatalan atau perubahan pada tanggal tertentu tidak
          ditampilkan di sini.
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
        <button type="button" class="btn btn-primary d-none" data-field="sch-borrow">Pinjam Ruangan</button>
      </div>
    </div>
  </div>
</div>

<!-- Data jadwal semua ruangan (JSON_HEX_* mencegah isi data menutup tag script) -->
<script type="application/json" id="roomSchedulesData"><?= json_encode(
  empty($roomSchedules) ? new stdClass : $roomSchedules,
  JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
) ?></script>

<?php
// JavaScript halaman ini ada di assets/js/user/room.js. Dicari dengan pola yang sama seperti app.js di footer.
$roomsJsHref = null;
foreach (['assets/js/user/', '../../assets/js/user/', '../assets/js/user/', $basePath . 'assets/js/user/', '../../../assets/js/user/', '../../../../assets/js/user/'] as $dir) {
  if (file_exists($dir . 'room.js')) {
    $roomsJsHref = $dir . 'room.js?v=' . filemtime($dir . 'room.js');
    break;
  }
}
?>
<?php if ($roomsJsHref): ?>
  <script src="<?= htmlspecialchars($roomsJsHref) ?>"></script>
<?php else: ?>
  <script>console.error('room.js tidak ditemukan. Letakkan di assets/js/user/room.js');</script>
<?php endif; ?>

<?php
require_once __DIR__ . '/../components/modals.php';
require_once __DIR__ . '/../components/footer.php';
?>