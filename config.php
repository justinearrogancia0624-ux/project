<?php
/* Database credentials. */
$is_localhost = (php_sapi_name() === 'cli' || ($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1' || ($_SERVER['REMOTE_ADDR'] ?? '') === '::1');

if ($is_localhost) {
    // Localhost settings
  define('DB_SERVER', 'localhost');
    define('DB_USERNAME', 'root');
    define('DB_PASSWORD', 'ServBay.dev');
    define('DB_NAME', 'mdappsdb');
} else {
    // Hosting provider settings (Replace with your actual hosting details)
    define('DB_SERVER', 'localhost');
    define('DB_USERNAME', 'root');
    define('DB_PASSWORD', 'ServBay.dev');
    define('DB_NAME', 'mdappsdb');
}

// Configure local Sentry before Composer initializes the SDK.
if ($is_localhost) {
    if (getenv('SENTRY_DSN') === false) {
        putenv('SENTRY_DSN=https://da20c91f850f76f7a314cba3ac26b37d@o4511687392952320.ingest.de.sentry.io/4512491110727760');
    }
    if (getenv('SENTRY_ENVIRONMENT') === false) {
        putenv('SENTRY_ENVIRONMENT=local');
    }
}

// Include composer autoloader
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// Set to true to enable Debug Sample Data tools in UI and routes.
define('DEBUG_SAMPLE_DATA_ENABLED', true);

/* Attempt to connect to MySQL database */
try {
    $conn = mysqli_connect(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

    // Check connection
    if ($conn === false) {
        throw new Exception(mysqli_connect_error());
    }

    // Set database timezone to +08:00 (Asia/Manila)
    mysqli_query($conn, "SET time_zone = '+08:00'");

    // Set PHP timezone
    date_default_timezone_set('Asia/Manila');
} catch (Exception $e) {
    if (function_exists('report_application_exception')) {
        report_application_exception($e);
    }
    // If "Too many connections" or other hosting limits occur, show a clean message
    header('HTTP/1.1 503 Service Unavailable');
?>
    <!DOCTYPE html>
    <html>

    <head>
        <title>Server Busy | San Isidro Labrador Parish</title>
        <link rel="stylesheet" href="css/bootstrap.min.css">
        <style>
            body {
                background: #f8fafc;
                display: flex;
                align-items: center;
                justify-content: center;
                height: 100vh;
                font-family: sans-serif;
            }

            .error-card {
                background: white;
                padding: 2rem;
                border-radius: 1rem;
                box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
                text-align: center;
                max-width: 400px;
            }
        </style>
    </head>

    <body>
        <div class="error-card">
            <h1 class="display-1 text-warning">⏳</h1>
            <h4 class="fw-bold">Server is Busy</h4>
            <p class="text-muted">The church database is receiving too many requests right now. Please wait a few seconds and <b>refresh the page</b>.</p>
            <button onclick="location.reload()" class="btn btn-primary w-100 mt-3">Try Again</button>
        </div>
    </body>

    </html>
<?php
    exit();
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || $_SESSION['csrf_token'] === '') {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_input')) {
    function csrf_input(): string
    {
        $token = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="csrf_token" value="' . $token . '">';
    }
}

if (!function_exists('csrf_validate')) {
    function csrf_validate(?string $token): bool
    {
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            return false;
        }

        if (!is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('log_transaction')) {
    function log_transaction(mysqli $conn, int $user_id, string $action_type, string $module, ?int $target_id, string $description): bool
    {
        $stmt = $conn->prepare("INSERT INTO transaction_logs (user_id, action_type, module, target_id, description) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issis", $user_id, $action_type, $module, $target_id, $description);
        return $stmt->execute();
    }
}

if (!function_exists('is_global_role')) {
    function is_global_role(?string $role = null): bool
    {
        $role = $role ?? ($_SESSION['role'] ?? 'staff');
        return in_array($role, ['admin', 'superadmin'], true);
    }
}

if (!function_exists('get_accessible_org_ids')) {
    function get_accessible_org_ids(mysqli $conn): ?array
    {
        $role = $_SESSION['role'] ?? 'staff';
        if (is_global_role($role)) {
            return null;
        }

        if (!in_array($role, ['head', 'staff'], true)) {
            return [];
        }

        $user_org_id = (int)($_SESSION['org_id'] ?? 0);
        $user_org_type = $_SESSION['org_type'] ?? '';
        if ($user_org_id <= 0) {
            return [];
        }

        if ($user_org_type === 'commission') {
            $stmt = $conn->prepare(
                "SELECT id FROM organizations
                 WHERE (id = ? OR parent_id = ?) AND is_deleted = 0 AND is_active = 1"
            );
            $stmt->bind_param("ii", $user_org_id, $user_org_id);
            $stmt->execute();
            $res = $stmt->get_result();

            $ids = [];
            while ($row = $res->fetch_assoc()) {
                $ids[] = (int)$row['id'];
            }
            return $ids;
        }

        if ($user_org_type === 'organization') {
            return [$user_org_id];
        }

        return [];
    }
}

if (!function_exists('can_write_to_org')) {
    function can_write_to_org(mysqli $conn, int $target_org_id): bool
    {
        if ($target_org_id <= 0) {
            return false;
        }

        $accessible_org_ids = get_accessible_org_ids($conn);
        if ($accessible_org_ids === null) {
            return true;
        }

        return in_array($target_org_id, $accessible_org_ids, true);
    }
}

if (!function_exists('parse_org_id_list')) {
    function parse_org_id_list(?string $org_ids): array
    {
        if ($org_ids === null || trim($org_ids) === '') {
            return [];
        }

        $ids = [];
        foreach (explode(',', $org_ids) as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }
}

if (!function_exists('can_access_event')) {
    function can_access_event(mysqli $conn, ?string $target_organizations): bool
    {
        $target_ids = parse_org_id_list($target_organizations);
        if (empty($target_ids)) {
            return true;
        }

        $accessible_org_ids = get_accessible_org_ids($conn);
        if ($accessible_org_ids === null) {
            return true;
        }

        return count(array_intersect($target_ids, $accessible_org_ids)) > 0;
    }
}

if (!function_exists('can_manage_event_targets')) {
    function can_manage_event_targets(mysqli $conn, ?string $target_organizations): bool
    {
        if (is_global_role()) {
            return true;
        }

        $target_ids = parse_org_id_list($target_organizations);
        if (empty($target_ids)) {
            return false;
        }

        foreach ($target_ids as $target_id) {
            if (!can_write_to_org($conn, $target_id)) {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('can_manage_user_account')) {
    function can_manage_user_account(mysqli $conn, string $target_role, ?int $target_org_id): bool
    {
        $role = $_SESSION['role'] ?? 'staff';

        if ($role === 'superadmin') {
            return true;
        }

        if ($role === 'admin') {
            return in_array($target_role, ['head', 'staff'], true);
        }

        if ($role !== 'head' || $target_org_id === null || $target_org_id <= 0) {
            return false;
        }

        if ($target_role === 'staff') {
            return can_write_to_org($conn, $target_org_id);
        }

        if ($target_role === 'head' && ($_SESSION['org_type'] ?? '') === 'commission') {
            $session_org_id = (int)($_SESSION['org_id'] ?? 0);
            $stmt = $conn->prepare("SELECT id FROM organizations WHERE id = ? AND parent_id = ? AND is_deleted = 0 AND is_active = 1 LIMIT 1");
            $stmt->bind_param("ii", $target_org_id, $session_org_id);
            $stmt->execute();
            return $stmt->get_result()->num_rows > 0;
        }

        return false;
    }
}

if (!function_exists('get_member_primary_org')) {
    function get_member_primary_org(mysqli $conn, int $member_id): int
    {
        $stmt = $conn->prepare(
            "SELECT organization_id
             FROM member_organizations
             WHERE member_id = ? AND is_primary = 1 AND membership_type = 'current'
             LIMIT 1"
        );
        $stmt->bind_param("i", $member_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        return $res ? (int)$res['organization_id'] : 0;
    }
}
?>
