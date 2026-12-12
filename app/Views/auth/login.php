<?php
$flash = $_SESSION['flash'] ?? null;
$oldEmail = $_SESSION['old_email'] ?? '';
unset($_SESSION['flash'], $_SESSION['old_email']);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RIMORA - Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/login.css">
</head>

<body>
    <main class="login-page container-fluid d-flex justify-content-center align-items-center py-4 px-3">
        <div class="login-card d-grid">
            <!-- BRAND PANEL -->
            <section
                class="brand-panel position-relative d-flex flex-column justify-content-center align-items-center text-center p-4 text-white">
                <div class="brand-content w-100">
                    <div class="brand-icon mb-3" aria-hidden="true">
                        <svg width="76" height="76" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M3 9.5L12 3L21 9.5V20C21 20.5523 20.5523 21 20 21H4C3.44772 21 3 20.5523 3 20V9.5Z"
                                stroke="white" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="M9 15C9 13.3431 10.3431 12 12 12C13.6569 12 15 13.3431 15 15" stroke="white"
                                stroke-width="1.8" stroke-linecap="round" />
                        </svg>
                    </div>
                    <h1 class="mb-3">RIMORA</h1>
                    <p class="mb-0">
                        Pantau ketersediaan ruangan, cek jadwal, dan kelola penggunaan kelas dengan mudah dan cepat.
                    </p>
                </div>
                <small class="brand-footer">
                    Sistem Monitoring Ruang · PBL 2026
                </small>
            </section>
            <!-- FORM PANEL -->
            <section class="form-panel d-flex align-items-center p-4">
                <div class="w-100">
                    <h2 class="mb-1">Masuk ke Akun</h2>
                    <p class="form-description mb-4">
                        Silakan masukkan kredensial Anda untuk melanjutkan.
                    </p>

                    <!-- FLASH MESSAGE -->
                    <?php if ($flash): ?>
                        <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success'; ?> small py-2 px-3">
                            <?= htmlspecialchars($flash['message']); ?>
                        </div>
                    <?php endif; ?>

                    <!-- TOMBOL MASUK CEPAT (MUNCUL JIKA COOKIE REMEMBER VALID) -->
                    <?php if (!empty($quickAccount)): ?>
                        <form class="mb-3" action="index.php?controller=auth&action=quickLogin" method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Auth::csrfToken()); ?>">
                            <button type="submit"
                                class="btn btn-light border w-100 rounded-3 d-flex align-items-center justify-content-between text-start py-2 px-3">
                                <span class="d-flex align-items-center gap-2 overflow-hidden">
                                    <i class="bi bi-person-check-fill fs-5 text-primary flex-shrink-0"
                                        aria-hidden="true"></i>
                                    <span class="text-truncate">
                                        <strong class="d-block small text-dark">Lanjutkan sebagai
                                            <?= htmlspecialchars($quickAccount['name']); ?></strong>
                                        <small
                                            class="text-secondary"><?= htmlspecialchars($quickAccount['email']); ?></small>
                                    </span>
                                </span>
                                <i class="bi bi-arrow-right-short fs-4 text-secondary flex-shrink-0" aria-hidden="true"></i>
                            </button>
                        </form>
                        <div class="text-center text-muted small mb-3">atau masuk dengan akun lain</div>
                    <?php endif; ?>

                    <!-- FORM LOGIN UTAMA -->
                    <form id="loginForm" class="w-100" action="index.php?controller=auth&action=authenticate"
                        method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Auth::csrfToken()); ?>">

                        <!-- EMAIL -->
                        <div class="mb-3">
                            <label for="email" class="form-label">
                                Email Pengguna
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-envelope" aria-hidden="true"></i>
                                </span>
                                <input type="email" class="form-control" id="email" name="email"
                                    placeholder="Masukkan Email" value="<?= htmlspecialchars($oldEmail); ?>"
                                    autocomplete="username" required>
                            </div>
                        </div>

                        <!-- PASSWORD -->
                        <div class="mb-3">
                            <label for="password" class="form-label">
                                Kata Sandi
                            </label>
                            <div class="input-group password-login-field">
                                <span class="input-group-text">
                                    <i class="bi bi-lock" aria-hidden="true"></i>
                                </span>
                                <input type="password" class="form-control" id="password" name="password"
                                    placeholder="Masukkan Kata Sandi" autocomplete="current-password" required>
                                <!-- TOMBOL TOGGLE PASSWORD -->
                                <button type="button" class="toggle-login-password" aria-label="Tampilkan password"
                                    aria-pressed="false">
                                    <span class="password-eye-icon">
                                        <!-- SVG MATA TERTUTUP -->
                                        <svg viewBox="0 0 32 32" aria-hidden="true">
                                            <path d="M3 17 Q8 26 16 26 Q24 26 29 17" fill="none" stroke="currentColor"
                                                stroke-width="2" stroke-linecap="round" />
                                            <path d="M7 22 L5 25 M12 25 L11 29 M20 25 L21 29 M25 22 L27 25" fill="none"
                                                stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                                        </svg>
                                    </span>
                                </button>
                            </div>
                        </div>

                        <!-- FORM OPTIONS -->
                        <div class="form-options d-flex justify-content-between align-items-center gap-2 mt-4 mb-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="ingatSaya" name="remember"
                                    value="1">
                                <label class="form-check-label" for="ingatSaya">
                                    Ingat saya
                                </label>
                            </div>
                            <a href="index.php?controller=auth&action=forgotPassword" class="forgot-link">
                                Lupa Kata Sandi?
                            </a>
                        </div>

                        <!-- BUTTON LOGIN -->
                        <button type="submit" id="btnLoginSubmit"
                            class="btn btn-login w-100 rounded-3 d-inline-flex align-items-center justify-content-center gap-2">
                            <span class="login-spinner" aria-hidden="true"></span>
                            <span class="btn-login-label">Masuk</span>
                            <i class="bi bi-arrow-right-short btn-login-arrow" aria-hidden="true"></i>
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </main>
    <!-- JAVASCRIPT LOGIN -->
    <script src="assets/auth/login.js"></script>
</body>

</html>