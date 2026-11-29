<?php
$activeAdminPage = 'lecturers';
$pageTitle = 'Daftar Dosen - Admin JTI';
$pageHeading = 'Daftar Dosen';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

include __DIR__ . '/../components/header.php';
include __DIR__ . '/../components/sidebar.php';
?>

<!-- BACKDROP SIDEBAR MOBILE -->
<div class="sidebar-scrim" id="sidebarScrim"></div>

<!-- MAIN CONTENT -->
<main class="main-area">

    <!-- NAVBAR -->
    <?php include __DIR__ . '/../components/navbar.php'; ?>

    <!-- PAGE CONTENT -->
    <section class="page-content">

        <div class="admin-page active" id="page-lecturers">
            <div class="content-card">

                <div class="card-heading">
                    <div>
                        <h3>Daftar Dosen</h3>
                        <p>Informasi dosen Jurusan Teknologi Informasi Politeknik Negeri Malang.</p>
                    </div>

                    <div class="d-flex gap-2 flex-wrap">
                        <input type="file" id="importLecturers" accept=".xlsx,.xls,.csv" hidden>
                        <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importModal">
                            <i class="bi bi-file-earmark-excel me-1"></i>
                            Impor Excel
                        </button>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">
                            <i class="bi bi-plus-lg me-1"></i>
                            Tambah Dosen
                        </button>

                        <!-- Modal Add -->
                        <div class="modal fade" id="addModal" tabindex="-1" aria-labelledby="addModalLabel"
                            aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <form action="index.php?controller=lecturer&action=store" method="POST"
                                    class="modal-content">

                                    <!-- HEADER -->
                                    <div class="modal-header">
                                        <h2 class="modal-title fs-5" id="addModalLabel">
                                            Tambah Daftar Dosen
                                        </h2>

                                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                                            aria-label="Close"></button>
                                    </div>

                                    <!-- BODY -->
                                    <div class="modal-body">

                                        <?php if (!empty($flash) && ($flash['target'] ?? '') === 'add'): ?>
                                            <div class="alert <?= $flash['type'] === 'error' ? 'alert-danger' : 'alert-success' ?> alert-dismissible fade show"
                                                role="alert">

                                                <?= htmlspecialchars($flash['message']); ?>

                                                <button type="button" class="btn-close" data-bs-dismiss="alert"
                                                    aria-label="Close"></button>
                                            </div>
                                        <?php endif; ?>

                                        <!-- KODE DOSEN -->
                                        <div class="mb-3">
                                            <label class="form-label" for="kode">Kode Dosen:</label>
                                            <input type="text" class="form-control" id="kode" name="kode"
                                                placeholder="Masukkan kode dosen" maxlength="20"
                                                value="<?= htmlspecialchars($flash['old']['kode'] ?? ''); ?>" required>
                                        </div>

                                        <!-- NAMA DOSEN -->
                                        <div class="mb-3">
                                            <label class="form-label" for="name">Nama Dosen:</label>
                                            <input type="text" class="form-control" id="name" name="name"
                                                placeholder="Masukkan nama dosen" maxlength="100"
                                                value="<?= htmlspecialchars($flash['old']['name'] ?? ''); ?>" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label" for="telepon">Nomor Telepon:</label>
                                            <input type="text" class="form-control" id="telepon" name="telepon"
                                                placeholder="Contoh: 081234567890" maxlength="20"
                                                value="<?= htmlspecialchars($flash['old']['telepon'] ?? ''); ?>"
                                                required>
                                        </div>
                                    </div>

                                    <!-- FOOTER -->
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">
                                            Batal
                                        </button>

                                        <button type="submit" class="btn btn-primary">
                                            Simpan
                                        </button>
                                    </div>

                                </form>
                            </div>
                        </div>

                        <!-- Modal Edit -->
                        <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel"
                            aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <form action="index.php?controller=lecturer&action=update" method="POST"
                                    class="modal-content">
                                    <div class="modal-header">
                                        <h2 class="modal-title fs-5" id="editModalLabel">Edit Dosen</h2>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                                            aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <?php if (!empty($flash) && ($flash['target'] ?? '') === 'edit'): ?>
                                            <div class="alert <?= $flash['type'] === 'error' ? 'alert-danger' : 'alert-success' ?> alert-dismissible fade show"
                                                role="alert">
                                                <?= htmlspecialchars($flash['message']); ?>
                                                <button type="button" class="btn-close" data-bs-dismiss="alert"
                                                    aria-label="Close"></button>
                                            </div>
                                        <?php endif; ?>
                                        <input type="hidden" name="id" id="edit_id">

                                        <div class="mb-3">
                                            <label class="form-label" for="edit_kode">Kode Dosen:</label>
                                            <input type="text" class="form-control" id="edit_kode" maxlength="9"
                                                name="kode" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label" for="edit_name">Nama Dosen:</label>
                                            <input type="text" class="form-control" id="edit_name" maxlength="100"
                                                name="name" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label" for="edit_telepon">Nomor Telepon:</label>
                                            <input type="text" class="form-control" id="edit_telepon" maxlength="20"
                                                name="telepon" required>
                                        </div>
                                    </div>

                                    <div class=" modal-footer">
                                        <button type="button" class="btn btn-light"
                                            data-bs-dismiss="modal">Batal</button>
                                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Modal Delete -->
                        <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel"
                            aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="deleteModalLabel">Konfirmasi Hapus Data</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                                            aria-label="Tutup"></button>
                                    </div>
                                    <form id="deleteForm" action="index.php?controller=lecturer&action=delete"
                                        method="POST">
                                        <input type="hidden" id="deleteIdLecturer" name="id">
                                        <div class="modal-body">
                                            <p class="mb-2">Apakah Anda yakin ingin menghapus data dosen <strong
                                                    id="deleteItemLabel">ini</strong>?
                                            </p>
                                            <p class="text-danger small mb-0"><i
                                                    class="bi bi-exclamation-triangle me-1"></i>Tindakan ini
                                                tidak dapat dibatalkan.</p>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary"
                                                data-bs-dismiss="modal">Batal</button>
                                            <button type="submit" class="btn btn-danger">Hapus</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Modal Import -->
                        <div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel"
                            aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <form action="index.php?controller=lecturer&action=import" method="POST"
                                    enctype="multipart/form-data" class="modal-content">
                                    <div class="modal-header">
                                        <h2 class="modal-title fs-5" id="importModalLabel">Impor Data Dosen</h2>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"
                                            aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <?php if (!empty($flash) && ($flash['target'] ?? '') === 'import'): ?>
                                            <div class="alert <?= ($flash['type'] ?? '') === 'error' ? 'alert-danger' : 'alert-success' ?> alert-dismissible fade show py-2 px-3 small d-flex align-items-center justify-content-between"
                                                role="alert">
                                                <span><?= htmlspecialchars($flash['message']); ?></span>
                                                <button type="button" class="btn-close position-static ms-2 p-1"
                                                    data-bs-dismiss="alert" aria-label="Close"
                                                    style="font-size: 0.75rem;"></button>
                                            </div>
                                        <?php endif; ?>

                                        <div class="alert alert-info py-2 px-3 small">
                                            Gunakan template resmi (<code>.xlsx</code>) agar format kolom sesuai.<br>
                                            <a href="assets/templates/Lecturer_Template.xlsx"
                                                class="fw-bold alert-link text-nowrap" download>
                                                Unduh Template
                                            </a>
                                        </div>

                                        <div class="mb-2">
                                            <label class="form-label" for="excel_file">Pilih Berkas (.xlsx /
                                                .csv):</label>
                                            <input type="file" class="form-control" id="excel_file" name="file"
                                                accept=".xlsx,.csv" style="height: auto;" required>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-light"
                                            data-bs-dismiss="modal">Batal</button>
                                        <button type="submit" class="btn btn-primary">Unggah & Impor</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table id="lecturersTable" class="display table table-striped table-hover align-middle w-100">
                        <thead>
                            <tr>
                                <th>Kode Dosen</th>
                                <th>Nama Dosen</th>
                                <th class="text-start">Nomor Telepon</th>
                                <th class="text-center" style="width: 170px;">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (!empty($lecturers)): ?>
                                <?php foreach ($lecturers as $item): ?>
                                    <tr>
                                        <!-- KODE DOSEN -->
                                        <td>
                                            <?= htmlspecialchars($item['kode']); ?>
                                        </td>

                                        <!-- NAMA DOSEN -->
                                        <td>
                                            <?= htmlspecialchars($item['name']); ?>
                                        </td>
                                        <td class="text-start">
                                            <?= htmlspecialchars($item['telepon']); ?>
                                        </td>
                                        <td class="text-center">

                                            <!-- EDIT -->
                                            <button type="button" class="btn btn-sm btn-outline-warning text-dark me-1"
                                                data-bs-toggle="modal" data-bs-target="#editModal"
                                                data-id="<?= htmlspecialchars($item['id']); ?>"
                                                data-kode="<?= htmlspecialchars($item['kode']); ?>"
                                                data-name="<?= htmlspecialchars($item['name']); ?>"
                                                data-telepon="<?= htmlspecialchars($item['telepon']); ?>">
                                                <i class="bi bi-pencil-square me-1"></i>Edit
                                            </button>

                                            <button type="button" class="btn btn-sm btn-outline-danger btn-delete-lecturer"
                                                ata-bs-toggle="modal" data-bs-target="#deleteModal"
                                                data-id="<?= htmlspecialchars($item['id']); ?>"
                                                data-label="<?= htmlspecialchars($item['kode'] . ' - ' . $item['name']); ?>">
                                                <i class="bi bi-trash3 me-1"></i>Hapus
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </section>

    <!-- FOOTER & SCRIPTS -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Inisialisasi DataTables resmi dengan Buttons (Copy, Excel, PDF, Print)
            function initLecturersTable() {
                if (typeof DataTable === 'undefined') {
                    setTimeout(initLecturersTable, 50);
                    return;
                }
                if (document.getElementById('lecturersTable') && !DataTable.isDataTable('#lecturersTable')) {
                    new DataTable('#lecturersTable', {
                        pageLength: 10,
                        lengthMenu: [
                            [10, 25, 50, -1],
                            [10, 25, 50, "All"]
                        ],
                        order: [],
                        columnDefs: [
                            { orderable: false, targets: -1 }
                        ],
                        layout: {
                            topStart: {
                                buttons: [
                                    {
                                        extend: "copy",
                                        text: '<i class="bi bi-clipboard me-1"></i>Copy',
                                        exportOptions: { columns: ':not(:last-child)' }
                                    },
                                    {
                                        extend: "excel",
                                        text: '<i class="bi bi-file-earmark-excel me-1"></i>Excel',
                                        exportOptions: { columns: ':not(:last-child)' }
                                    },
                                    {
                                        extend: "pdf",
                                        text: '<i class="bi bi-file-earmark-pdf me-1"></i>PDF',
                                        exportOptions: { columns: ':not(:last-child)' }
                                    },
                                    {
                                        extend: "print",
                                        text: '<i class="bi bi-printer me-1"></i>Print',
                                        exportOptions: { columns: ':not(:last-child)' }
                                    }
                                ]
                            },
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
                            emptyTable: "No data available in table",
                            paginate: {
                                first: "«",
                                last: "»",
                                next: "›",
                                previous: "‹"
                            }
                        }
                    });
                }
            }
            initLecturersTable();

            const editModalEl = document.getElementById('editModal');
            const addModalEl = document.getElementById('addModal');
            const deleteModalEl = document.getElementById('deleteModal');
            const importModalEl = document.getElementById('importModal');

            if (deleteModalEl) {
                deleteModalEl.addEventListener('hide.bs.modal', function () {
                    if (document.activeElement && deleteModalEl.contains(document.activeElement)) {
                        document.activeElement.blur();
                    }
                });
            }

            // modal delete
            document.addEventListener('click', (ev) => {
                const delBtn = ev.target.closest('.btn-delete-lecturer');
                if (delBtn && deleteModalEl) {
                    document.getElementById('deleteIdLecturer').value = delBtn.dataset.id || '';
                    document.getElementById('deleteItemLabel').textContent = delBtn.dataset.label || 'ini';
                    bootstrap.Modal.getOrCreateInstance(deleteModalEl).show();
                }
            });

            // 1. Event klik tombol Edit di tabel (buka manual oleh user)
            if (editModalEl) {
                editModalEl.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    if (button) {
                        document.getElementById('edit_id').value = button.getAttribute('data-id') || '';
                        document.getElementById('edit_kode').value = button.getAttribute('data-kode') || '';
                        document.getElementById('edit_name').value = button.getAttribute('data-name') || '';
                        document.getElementById('edit_telepon').value = button.getAttribute('data-telepon') || '';
                    }
                });
            }

            // 2. Buka modal kembali secara otomatis JIKA ada error validasi dari server
            <?php if (!empty($flash) && !empty($flash['target']) && $flash['type'] === 'error'): ?>

                <?php if ($flash['target'] === 'add'): ?>
                    // Jika yang gagal adalah form TAMBAH:
                    if (addModalEl) {
                        new bootstrap.Modal(addModalEl).show();
                    }

                <?php elseif ($flash['target'] === 'edit'): ?>
                    // Jika yang gagal adalah form EDIT (isi kembali teks lamanya):
                    <?php if (!empty($flash['old'])): ?>
                        document.getElementById('edit_id').value = <?= json_encode($flash['old']['id'] ?? ''); ?>;
                        document.getElementById('edit_kode').value = <?= json_encode($flash['old']['kode'] ?? ''); ?>;
                        document.getElementById('edit_name').value = <?= json_encode($flash['old']['name'] ?? ''); ?>;
                        document.getElementById('edit_telepon').value = <?= json_encode($flash['old']['telepon'] ?? ''); ?>;
                    <?php endif; ?>

                    if (editModalEl) {
                        new bootstrap.Modal(editModalEl).show();
                    }

                <?php elseif ($flash['target'] === 'import'): ?>
                    if (importModalEl) {
                        new bootstrap.Modal(importModalEl).show();
                    }
                <?php endif; ?>

            <?php endif; ?>
        });
    </script>
    <?php include __DIR__ . '/../components/footer.php'; ?>