<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['2fa_user_id'])) {
    header("Location: index.php");
    exit();
}

use RobThree\Auth\TwoFactorAuth;
require_once __DIR__ . '/LocalTwoFactorQrProvider.php';
$tfa = new TwoFactorAuth(new LocalTwoFactorQrProvider(), SITE_ABBREVIATION);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    }

    $code = $_POST['code'] ?? '';
    $user_id = (int)$_SESSION['2fa_user_id'];

    if ($error === '') {
        $res = $conn->query("SELECT google_2fa_secret FROM users WHERE id = $user_id");
        $user = $res->fetch_assoc();

        if ($tfa->verifyCode($user['google_2fa_secret'], $code)) {
            // Login finalized
            $_SESSION['user_id'] = $_SESSION['2fa_user_id'];
            $_SESSION['role'] = $_SESSION['2fa_role'];
            $_SESSION['username'] = $_SESSION['2fa_username'];
            $_SESSION['full_name'] = $_SESSION['2fa_full_name'];
            $_SESSION['org_id'] = $_SESSION['2fa_org_id'] ?? null;
            $_SESSION['org_type'] = $_SESSION['2fa_org_type'] ?? null;

            // Clear temporary 2FA session variables
            unset($_SESSION['2fa_user_id']);
            unset($_SESSION['2fa_role']);
            unset($_SESSION['2fa_username']);
            unset($_SESSION['2fa_full_name']);
            unset($_SESSION['2fa_org_id']);
            unset($_SESSION['2fa_org_type']);

            log_transaction($conn, $user_id, 'SECURITY', 'LOGIN', $user_id, "User logged in successfully (2FA verified)");

            if ($_SESSION['role'] === 'stockman') {
                header("Location: inventory.php");
            } else {
                header("Location: main.php");
            }
            exit();
        } else {
            $error = 'Invalid verification code.';
            log_transaction($conn, $user_id, 'SECURITY', 'LOGIN', null, "Failed 2FA verification code");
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
    <title>2FA Verification | <?= SITE_NAME ?></title>
    <style>
        body { background: #f4f6f9; transition: background-color 0.3s; }
        .card { border-radius: 24px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.05); }
    </style>
</head>
<body class="d-flex align-items-center" style="min-height: 100vh;">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-4">
                <div class="card shadow">
                    <div class="card-body p-5 text-center">
                        <div class="mb-4">
                            <i class="bi bi-shield-lock text-primary" style="font-size: 3rem;"></i>
                        </div>
                        <h4 class="mb-3 fw-bold">Two-Factor Auth</h4>
                        <p class="text-muted small mb-4">Enter the 6-digit code from your Google Authenticator app to continue.</p>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger rounded-4 py-2 small"><?= htmlspecialchars($error) ?></div>
                        <?php endif; ?>

                        <form method="POST">
                            <?= csrf_input(); ?>
                            <div class="mb-4">
                                <input type="text" name="code" class="form-control form-control-lg text-center rounded-4 fs-3 fw-bold" placeholder="000 000" maxlength="6" required autocomplete="off" autofocus>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 py-3 rounded-4 fw-bold shadow-sm">Verify & Log In</button>
                            <a href="logout.php" class="btn btn-link mt-3 small text-decoration-none">Cancel & Go Back</a>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
