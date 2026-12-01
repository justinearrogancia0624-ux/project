<?php 
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header("Location: main.php");
    exit();
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request token. Please refresh and try again.';
    }

    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    if ($error === '' && isset($conn) && !empty($username) && !empty($password)) {
        // Fetch user data, including 2FA and org scope fields
        $stmt = $conn->prepare("SELECT id, full_name, username, password, role, org_type, org_id, google_2fa_secret, google_2fa_enabled FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            $is_password_correct = false;
            $needs_rehash = false;

            if (password_verify($password, $row['password'])) {
                $is_password_correct = true;
            } elseif ($password === $row['password']) {
                // Legacy plain-text check
                $is_password_correct = true;
                $needs_rehash = true;
            }

            if ($is_password_correct) {
                // Rehash if necessary
                if ($needs_rehash) {
                    $new_hash = password_hash($password, PASSWORD_DEFAULT);
                    $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $update_stmt->bind_param("si", $new_hash, $row['id']);
                    $update_stmt->execute();
                }

                // Reset Data Privacy Acknowledgment for the new session
                $reset_stmt = $conn->prepare("UPDATE users SET data_privacy_acknowledged = 0 WHERE id = ?");
                $reset_stmt->bind_param("i", $row['id']);
                $reset_stmt->execute();
                
                // Set session variable to 0 immediately to ensure sidebar detects it
                $_SESSION['data_privacy_acknowledged'] = 0;

                if ($row['google_2fa_enabled']) {
                    // Redirect to 2FA verification
                    $_SESSION['2fa_user_id'] = $row['id'];
                    $_SESSION['2fa_username'] = $row['username'];
                    $_SESSION['2fa_role'] = $row['role'];
                    $_SESSION['2fa_full_name'] = $row['full_name'] ?: $row['username'];
                    $_SESSION['2fa_org_id'] = $row['org_id'];
                    $_SESSION['2fa_org_type'] = $row['org_type'];
                    
                    header("Location: 2fa_verify.php");
                    exit();
                }

                // Normal login successful
                $_SESSION['user_id'] = $row['id'];
                $_SESSION['full_name'] = $row['full_name'] ?: $row['username'];
                $_SESSION['username'] = $row['username'];
                $_SESSION['role'] = $row['role'];
                $_SESSION['org_id'] = $row['org_id'];
                $_SESSION['org_type'] = $row['org_type'];

                log_transaction($conn, $row['id'], 'SECURITY', 'LOGIN', $row['id'], "User logged in successfully");

                if ($row['role'] === 'stockman') {
                    header("Location: inventory.php");
                } else {
                    header("Location: main.php");
                }
                exit();
            } else {
                $error = 'Invalid username or password.';
                log_transaction($conn, $row['id'], 'SECURITY', 'LOGIN', null, "Failed login attempt for username: $username");
            }
        } else {
            $error = 'Invalid username or password.';
            log_transaction($conn, 0, 'SECURITY', 'LOGIN', null, "Failed login attempt for non-existent username: $username");
        }
    } else {
        $error = 'Error occurred while processing your request.';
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
    <title>Login | <?= SITE_NAME ?></title>
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
</head>
<body
    class="d-flex align-items-center"
    style="min-height: 100vh; background-image: url('img/bg_login.png'); background-size: cover; background-position: center; background-repeat: no-repeat;"
>
    <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-12 col-sm-8 col-md-6 col-lg-4">
                <div class="card shadow-lg text-center">
                    <div class="card-body p-5">
                        <img src="img/logo_optimized.png" alt="Logo" class="mb-4" style="max-height: 80px; width: auto;">
                        <h1 class="h4 fw-bold mb-1"><?= SITE_ABBREVIATION ?></h1>
                        <p class="text-muted mb-4"><?= SITE_ORGANIZATION ?></p>
                        <?php if ($error): ?>
                            <div class="alert alert-danger" role="alert">
                                <?= htmlspecialchars($error) ?>
                            </div>
                        <?php endif; ?>
                        <form method="POST" action="index.php">
                            <?= csrf_input(); ?>
                            <div class="mb-3 text-start">
                                <label for="usernameInput" class="form-label">Username</label>
                                <input type="text" class="form-control" name="username" id="usernameInput" required>
                            </div>
                            <div class="mb-3 text-start">
                                <label for="passwordInput" class="form-label">Password</label>
                                <input type="password" class="form-control" name="password" id="passwordInput" required>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 mt-4 d-flex align-items-center justify-content-center gap-2">
                                <i class="bi bi-box-arrow-in-right"></i> Log In
                            </button>
                        </form>
                        <p class="mt-4 mb-0 text-muted small">&copy; HFN IT Consultancy 2026 Development Build</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
</body>
</html>