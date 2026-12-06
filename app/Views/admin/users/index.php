<?php
$activeAdminPage = 'users';
$pageTitle = 'User - Admin JTI';
$pageHeading = 'Kelola Pengguna';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$oldState = $_SESSION['old'] ?? null;
unset($_SESSION['old']);

$h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$selfId = strtolower((string) (Auth::user()['id'] ?? ''));

// FORM TAMBAH DAN EDIT USER
$renderFields = function (bool $forEdit) use ($options, $h) { ?>

    <!-- NAMA -->
    <div class="mb-3">
        <label class="form-label">
            Nama <span class="text-danger">*</span>
        </label>
        <input type="text" class="form-control" name="name" maxlength="100" required>
    </div>

    <!-- EMAIL -->
    <div class="mb-3">
        <label class="form-label">
            Email <span class="text-danger">*</span>
        </label>
        <input type="email" class="form-control" name="email" maxlength="150" required>
    </div>

    <!-- NIM/NIP -->
    <div class="mb-3">
        <label class="form-label">NIM/NIP</label>
        <input type="text" class="form-control" name="nim" inputmode="numeric" maxlength="15"
            placeholder="Kosongkan jika tidak ada">
    </div>

    <!-- NOMOR HP -->
    <?php if (!$forEdit): ?>
        <div class="mb-3">
            <label class="form-label">Nomor HP</label>
            <input type="tel" class="form-control" name="telepon" inputmode="numeric" maxlength="15"
                placeholder="Masukkan nomor HP">
        </div>
    <?php endif; ?>

    <!-- ROLE DAN KELAS -->
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label">
                Role <span class="text-danger">*</span>
            </label>
            <select class="form-select" name="role_id" required>
                <option value="">-- Pilih role --</option>
                <?php foreach ($options['roles'] as $r): ?>
                    <option value="<?= $h($r['id']); ?>">
                        <?= $h($r['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-md-6">
            <label class="form-label">
                Kelas <span class="text-muted small">(opsional)</span>
            </label>
            <select class="form-select" name="student_class_id">
                <option value="">-- Tidak ada --</option>
                <?php foreach ($options['classes'] as $c): ?>
                    <option value="<?= $h($c['id']); ?>">
                        <?= $h($c['name'] . ' (' . $c['academic_year'] . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- PASSWORD DAN KONFIRMASI -->
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label">
                <?= $forEdit ? 'Password Baru' : 'Password'; ?>
                <?php if (!$forEdit): ?>
                    <span class="text-danger">*</span>
                <?php endif; ?>
            </label>

            <div class="input-group password-field">
                <input type="password" class="form-control" name="password" autocomplete="new-password" minlength="8"
                    maxlength="72" required>

                <button type="button" class="toggle-password" aria-label="Tampilkan password" aria-pressed="false">
                    <span class="password-eye-icon">
                        <svg viewBox="0 0 32 32" aria-hidden="true">
                            <path d="M3 17 Q8 26 16 26 Q24 26 29 17" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" />
                            <path d="M7 22 L5 25 M12 25 L11 29 M20 25 L21 29 M25 22 L27 25" fill="none"
                                stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                        </svg>
                    </span>
                </button>
            </div>

            <div class="form-text">
                <?= $forEdit ? 'Kosongkan jika tidak ingin mengganti password. ' : ''; ?>
                Minimal 8 karakter.
            </div>
        </div>

        <div class="col-md-6">
            <label class="form-label">
                Konfirmasi Password
            </label>

            <div class="input-group password-field">
                <input type="password" class="form-control" name="password_confirm" autocomplete="new-password"
                    maxlength="72" required>

                <button type="button" class="toggle-password" aria-label="Tampilkan password" aria-pressed="false">
                    <span class="password-eye-icon">
                        <svg viewBox="0 0 32 32" aria-hidden="true">
                            <path d="M3 17 Q8 26 16 26 Q24 26 29 17" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" />
                            <path d="M7 22 L5 25 M12 25 L11 29 M20 25 L21 29 M25 22 L27 25" fill="none"
                                stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                        </svg>
                    </span>
                </button>
            </div>
        </div>
    </div>

<?php };

include __DIR__ . '/../../admin/components/header.php';
include __DIR__ . '/../../admin/components/sidebar.php';
?>

<!-- BACKDROP SIDEBAR MOBILE -->
<div class="sidebar-scrim" id="sidebarScrim"></div>

<!-- MAIN CONTENT -->
<main class="main-area">

    <!-- NAVBAR -->
    <?php include __DIR__ . '/../../admin/components/navbar.php'; ?>

    <!-- PAGE CONTENT -->
    <section class="page-content">

        <div class="admin-page active" id="page-users">
            <div class="content-card">

                <div class="card-heading">
                    <div>
                        <h3>Kelola Pengguna</h3>
                        <p>Manajemen akun admin, ketua kelas, dan mahasiswa.</p>
                    </div>

                    <div class="d-flex gap-2 flex-wrap">
                        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal"
                            data-bs-target="#modalImportUsers">
                            <i class="bi bi-file-earmark-excel me-1"></i>
                            Impor Excel
                        </button>
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal"
                            data-bs-target="#modalTambahUser" <?= $canAdd ? '' : 'disabled'; ?>>
                            <i class="bi bi-plus-lg me-1"></i>
                            Tambah User
                        </button>
                    </div>
                </div>

                <?php if (!$canAdd): ?>
                    <div class="alert alert-warning mb-3">
                        <i class="bi bi-info-circle me-2"></i>
                        User belum bisa dibuat. Tambahkan dulu minimal satu role.
                    </div>
                <?php endif; ?>

                <!-- ALERT NOTIFIKASI -->
                <?php if (!empty($flash)): ?>
                    <div class="alert <?= ($flash['type'] ?? '') === 'error' ? 'alert-danger' : 'alert-success' ?> alert-dismissible fade show mb-3"
                        role="alert">

                        <i
                            class="bi <?= ($flash['type'] ?? '') === 'error' ? 'bi-exclamation-triangle' : 'bi-check-circle' ?> me-2"></i>

                        <?= $h($flash['message'] ?? ''); ?>

                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- FILTER KELOLA PENGGUNA -->
                <div class="user-filter-container mb-3">
                    <div class="row g-2">

                        <!-- FILTER ROLE -->
                        <div class="col-md-3">
                            <select id="filterUserRole" class="form-select">
                                <option value="">Semua Peran</option>
                                <?php
                                $rolesFilter = [];
                                foreach ($users as $u) {
                                    if (!empty($u['role_name'])) {
                                        $rolesFilter[$u['role_name']] = $u['role_name'];
                                    }
                                }
                                foreach ($rolesFilter as $role):
                                    ?>
                                    <option value="<?= $h($role); ?>">
                                        <?= $h($role); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- FILTER STATUS -->
                        <div class="col-md-3">
                            <select id="filterUserStatus" class="form-select">
                                <option value="">Semua Status</option>
                                <option value="Aktif">Aktif</option>
                                <option value="Nonaktif">Nonaktif</option>
                            </select>
                        </div>

                        <!-- FILTER TAHUN AKADEMIK -->
                        <div class="col-md-3">
                            <select id="filterUserAcademicYear" class="form-select">
                                <option value="">Semua Tahun Akademik</option>
                                <?php
                                $yearsFilter = [];
                                foreach ($users as $u) {
                                    if (!empty($u['academic_year'])) {
                                        $yearsFilter[$u['academic_year']] = $u['academic_year'];
                                    }
                                }
                                foreach ($yearsFilter as $year):
                                    ?>
                                    <option value="<?= $h($year); ?>">
                                        <?= $h($year); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- FILTER KELAS -->
                        <div class="col-md-3">
                            <select id="filterUserClass" class="form-select">
                                <option value="">Semua Kelas</option>
                                <?php
                                $classesFilter = [];
                                foreach ($users as $u) {
                                    if (!empty($u['class_name'])) {
                                        $classesFilter[$u['class_name']] = $u['class_name'];
                                    }
                                }
                                foreach ($classesFilter as $class):
                                    ?>
                                    <option value="<?= $h($class); ?>">
                                        <?= $h($class); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                    </div>
                </div>


                <!-- TABEL USER -->
                <div class="table-responsive">
                    <table id="usersTable" class="display table table-striped table-hover align-middle w-100">

                        <thead>
                            <tr>
                                <th>NIM/NIP</th>
                                <th>Nama Lengkap</th>
                                <th>Email</th>
                                <th>Nomor HP</th>
                                <th>Peran</th>
                                <th>Status</th>
                                <th class="text-center" style="width: 170px;">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($users as $item):

                                $isSelf = strtolower($item['id']) === $selfId;
                                $created = substr((string) $item['created_at'], 0, 10);

                                $payload = [
                                    'id' => $item['id'],
                                    'name' => $item['name'],
                                    'email' => $item['email'],
                                    'nim' => $item['nim'],
                                    'role_id' => $item['role_id'],
                                    'student_class_id' => $item['student_class_id'],
                                ];

                                // STATUS SEMENTARA FRONTEND
                                $statusUser = 'Aktif';

                                ?>

                                <tr data-role="<?= $h($item['role_name']); ?>" data-status="<?= $h($statusUser); ?>"
                                    data-year="<?= $h($item['academic_year'] ?? ''); ?>"
                                    data-class="<?= $h($item['class_name'] ?? ''); ?>">

                                    <!-- NIM -->
                                    <td>
                                        <?= !empty($item['nim'])
                                            ? $h($item['nim'])
                                            : '-'; ?>
                                    </td>

                                    <!-- NAMA -->
                                    <td>
                                        <span class="fw-semibold text-dark">
                                            <?= $h($item['name']); ?>
                                        </span>

                                        <?php if ($isSelf): ?>
                                            <span class="badge bg-secondary ms-1">
                                                Anda
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- EMAIL -->
                                    <td>
                                        <?= $h($item['email']); ?>
                                    </td>

                                    <!-- NOMOR HP -->
                                    <td>
                                        <?php
                                        $telRaw = (string) ($item['telepon'] ?? '');
                                        $telDisplay = strpos($telRaw, '62') === 0 ? '0' . substr($telRaw, 2) : $telRaw;
                                        echo $telDisplay !== '' ? $h($telDisplay) : '-';
                                        ?>
                                    </td>

                                    <!-- ROLE -->
                                    <td>
                                        <?= $h($item['role_name']); ?>
                                    </td>

                                    <!-- STATUS -->
                                    <td>
                                        <?php if ($statusUser === 'Aktif'): ?>
                                            <span class="user-status-badge active">
                                                Aktif
                                            </span>
                                        <?php else: ?>
                                            <span class="user-status-badge inactive">
                                                Nonaktif
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- AKSI -->
                                    <td class="text-center">

                                        <button type="button" class="btn btn-sm btn-outline-warning text-dark me-1"
                                            data-bs-toggle="modal" data-bs-target="#modalEditUser"
                                            data-user="<?= $h(json_encode($payload)); ?>">

                                            <i class="bi bi-pencil-square me-1"></i>
                                            Edit
                                        </button>

                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                            data-bs-target="#modalHapusUser" data-id="<?= $h($item['id']); ?>"
                                            data-label="<?= $h($item['name'] . ' (' . $item['email'] . ')'); ?>" <?= $isSelf
                                                        ? 'disabled title="Tidak bisa menghapus akun sendiri"'
                                                        : ''; ?>>

                                            <i class="bi bi-trash me-1"></i>
                                            Hapus
                                        </button>

                                    </td>
                                </tr>

                            <?php endforeach; ?>
                        </tbody>

                    </table>
                </div>

            </div>
        </div>

    </section>

    <!-- MODAL TAMBAH USER -->
    <div class="modal fade" id="modalTambahUser" tabindex="-1" aria-labelledby="modalTambahUserLabel"
        aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title" id="modalTambahUserLabel">
                        Tambah User
                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <form action="index.php?controller=users&action=store" method="POST" autocomplete="off">

                    <div class="modal-body">
                        <?php $renderFields(false); ?>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            Batal
                        </button>

                        <button type="submit" class="btn btn-primary">
                            Simpan
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <!-- MODAL EDIT USER -->
    <div class="modal fade" id="modalEditUser" tabindex="-1" aria-labelledby="modalEditUserLabel" aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title" id="modalEditUserLabel">
                        Edit User
                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <form action="index.php?controller=users&action=update" method="POST" autocomplete="off">

                    <input type="hidden" name="id">

                    <div class="modal-body">
                        <?php $renderFields(true); ?>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            Batal
                        </button>

                        <button type="submit" class="btn btn-primary">
                            Simpan Perubahan
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <!-- MODAL HAPUS USER -->
    <div class="modal fade" id="modalHapusUser" tabindex="-1" aria-labelledby="modalHapusUserLabel" aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title" id="modalHapusUserLabel">
                        Konfirmasi Hapus User
                    </h5>

                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <form action="index.php?controller=users&action=delete" method="POST">

                    <input type="hidden" id="hapusUserId" name="id">

                    <div class="modal-body">
                        <p class="mb-2">
                            Apakah Anda yakin ingin menghapus user
                            <strong id="hapusUserName">ini</strong>?
                        </p>

                        <p class="text-danger small mb-0">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            Tindakan ini tidak dapat dibatalkan.
                        </p>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            Batal
                        </button>

                        <button type="submit" class="btn btn-danger">
                            Hapus
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>

    <!-- MODAL IMPOR PENGGUNA -->
    <div class="modal fade" id="modalImportUsers" tabindex="-1" aria-labelledby="modalImportUsersLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="index.php?controller=users&action=import" method="POST" enctype="multipart/form-data"
                class="modal-content">
                <input type="hidden" name="csrf_token" value="<?= $h(Auth::csrfToken()); ?>">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalImportUsersLabel">Impor Data Pengguna</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info py-2">
                        Gunakan template resmi agar format kolom sesuai.
                        <a href="assets/templates/template_pengguna.xlsx" class="fw-bold alert-link" download>Unduh
                            Template</a>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="importUsersFile">Pilih Berkas (.xlsx / .csv):</label>
                        <input type="file" class="form-control" id="importUsersFile" name="file"
                            accept=".xlsx, .xls, .csv" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Unggah &amp; Impor</button>
                </div>
            </form>
        </div>
    </div>

    <!-- DATA JAVASCRIPT DARI PHP -->
    <script>
        window.adminUsersOldState = <?= json_encode(
            $oldState,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ); ?>;
    </script>

    <!-- JAVASCRIPT ADMIN USERS -->
    <script src="assets/auth/admin-users.js"></script>

    <!-- FOOTER -->
    <?php include __DIR__ . '/../../admin/components/footer.php'; ?>
</main>