<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

use chillerlan\QRCode\QRCodeException;
use RobThree\Auth\TwoFactorAuth;

require_once __DIR__ . '/LocalTwoFactorQrProvider.php';
$tfa = new TwoFactorAuth(new LocalTwoFactorQrProvider(), SITE_ABBREVIATION);

$user_id = (int)$_SESSION['user_id'];
$res = $conn->query("SELECT google_2fa_secret, google_2fa_enabled FROM users WHERE id = $user_id");
$user = $res->fetch_assoc();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? null;
    if (!is_string($csrf_token) || !csrf_validate($csrf_token)) {
        $error = 'Invalid request token. Please refresh and try again.';
    } elseif (isset($_POST['enable_2fa'])) {
        $secret = $_POST['secret'];
        $code = $_POST['code'];
        
        if ($tfa->verifyCode($secret, $code)) {
            $stmt = $conn->prepare("UPDATE users SET google_2fa_secret = ?, google_2fa_enabled = 1 WHERE id = ?");
            $stmt->bind_param("si", $secret, $user_id);
            if ($stmt->execute()) {
                log_transaction($conn, $user_id, 'SECURITY', 'USERS', $user_id, "Enabled Google Authenticator 2FA");
                $success = "Google Authenticator has been enabled successfully!";
                $user['google_2fa_enabled'] = 1;
                $user['google_2fa_secret'] = $secret;
            } else {
                $error = "Failed to update database.";
            }
        } else {
            $error = "Invalid verification code. Please try again.";
        }
    } elseif (isset($_POST['disable_2fa'])) {
        $stmt = $conn->prepare("UPDATE users SET google_2fa_secret = NULL, google_2fa_enabled = 0 WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        if ($stmt->execute()) {
            log_transaction($conn, $user_id, 'SECURITY', 'USERS', $user_id, "Disabled Google Authenticator 2FA");
            $success = "2FA has been disabled.";
            $user['google_2fa_enabled'] = 0;
            $user['google_2fa_secret'] = null;
        }
    }
}

$qrCodeUrl = null;
if (!$user['google_2fa_enabled']) {
    $new_secret = $user['google_2fa_secret'] ?? $tfa->createSecret();
    try {
        $qrCodeUrl = $tfa->getQRCodeImageAsDataUri($_SESSION['username'], $new_secret);
    } catch (QRCodeException $exception) {
        error_log('Unable to render the local 2FA enrollment QR code.');
        if (function_exists('report_application_exception')) {
            report_application_exception($exception);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="img/favicon-16x16.png">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <title>Security Settings | <?= SITE_NAME ?></title>
    <style>
        .tfa-card { border-radius: 24px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.05); max-width: 600px; margin: 0 auto; }
        .qr-code { background: #fff; padding: 20px; border-radius: 20px; display: inline-block; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
    </style>
</head>
<body>
    <div class="d-flex vh-100 app-shell">
        <?php include 'sidebar.php'; ?>

        <div class="flex-grow-1 d-flex flex-column bg-white overflow-auto">
            <header class="p-3 border-bottom shadow-sm d-flex align-items-center justify-content-between sticky-top bg-white">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
                <div class="d-flex align-items-center gap-3">
                    <span class="fw-bold d-none d-md-inline">Security Settings</span>
                    <div class="badge bg-secondary"><?= strtoupper($_SESSION['role']) ?></div>
                </div>
            </header>

            <div class="p-4">
                <div class="tfa-card card p-5 text-center mt-3">
                    <h2 class="mb-4 fw-bold">Google Authenticator</h2>
                    
                    <?php if ($error): ?>
                        <div class="alert alert-danger rounded-4"><?= $error ?></div>
                    <?php endif; ?>
                    
                    <?php if ($success): ?>
                        <div class="alert alert-success rounded-4"><?= $success ?></div>
                    <?php endif; ?>

                    <?php if ($user['google_2fa_enabled']): ?>
                        <div class="text-success mb-5">
                            <i class="bi bi-shield-check" style="font-size: 4rem;"></i>
                            <p class="mt-3 fs-5 fw-bold">2FA is currently ENABLED</p>
                            <p class="text-muted small">Your account is protected by an additional layer of security.</p>
                        </div>
                        <button type="button" class="btn btn-danger w-100 py-3 rounded-4 fw-bold" data-bs-toggle="modal" data-bs-target="#disable2faModal">
                            Disable 2FA
                        </button>
                    <?php else: ?>
                        <p class="text-muted mb-5">Enhance your account security by requiring a code from the Google Authenticator app on your smartphone.</p>
                        
                        <?php if ($qrCodeUrl !== null): ?>
                            <div class="qr-code mb-5">
                                <img src="<?= htmlspecialchars($qrCodeUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Google Authenticator setup QR code" style="width: 180px; height: 180px;">
                            </div>
                        <?php endif; ?>
                        
                        <div class="alert alert-info text-start small rounded-4 p-4 mb-4">
                            <h6 class="fw-bold mb-3"><i class="bi bi-info-circle me-2"></i>Setup Steps:</h6>
                            <ol class="mb-0">
                                <li class="mb-2">Install <strong>Google Authenticator</strong> from the Play Store or App Store.</li>
                                <?php if ($qrCodeUrl !== null): ?>
                                    <li class="mb-2">Scan the QR code above using the app, or enter the setup key below.</li>
                                <?php endif; ?>
                                <li class="mb-2">
                                    Select <strong>"Enter a setup key"</strong> in the app and use:<br>
                                    <code class="bg-white px-2 py-1 rounded border mt-1 d-inline-block fw-bold text-dark fs-6" style="letter-spacing: 0.1em;"><?= chunk_split($new_secret, 4, ' ') ?></code>
                                </li>
                                <li>Enter the 6-digit verification code below.</li>
                            </ol>
                        </div>

                        <form method="POST">
                            <?= csrf_input() ?>
                            <input type="hidden" name="secret" value="<?= $new_secret ?>">
                            <div class="mb-4">
                                <label class="form-label fw-bold small text-uppercase">Verification Code</label>
                                <input type="text" name="code" class="form-control form-control-lg text-center rounded-4 fs-3 fw-bold" placeholder="000 000" maxlength="6" required autocomplete="off">
                            </div>
                            <button type="submit" name="enable_2fa" class="btn btn-primary w-100 py-3 rounded-4 fw-bold shadow-sm">Verify & Enable</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Disable 2FA Modal -->
    <div class="modal fade" id="disable2faModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
                <?= csrf_input() ?>
                <div class="modal-header border-0 pb-0">
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center py-4">
                    <div class="text-danger mb-3">
                        <i class="bi bi-exclamation-triangle-fill" style="font-size: 3rem;"></i>
                    </div>
                    <h4 class="fw-bold">Disable 2FA?</h4>
                    <p class="text-muted">Are you sure you want to disable Two-Factor Authentication? Your account will be less secure.</p>
                </div>
                <div class="modal-footer border-0 pt-0 flex-column gap-2">
                    <button type="submit" name="disable_2fa" class="btn btn-danger w-100 py-2 rounded-3 fw-bold">Yes, Disable 2FA</button>
                    <button type="button" class="btn btn-light w-100 py-2 rounded-3 fw-bold" data-bs-toggle="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const shell = document.querySelector('.app-shell');
        const toggle = document.getElementById('sidebarToggle');

        if (shell && toggle) {
            toggle.addEventListener('click', function () {
                shell.classList.toggle('sidebar-hidden');
            });
        }
    </script>
</body>
</html>
