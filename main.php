<?php 
session_start();
include 'config.php';

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
$username = $_SESSION['username'] ?? 'User';
$display_name = $_SESSION['full_name'] ?? $username;

// Temporary Sentry verification control for administrators.
$can_test_sentry = in_array($user_role, ['admin', 'superadmin'], true);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['send_sentry_test'])) {
    $token = $_POST['csrf_token'] ?? null;
    if (!$can_test_sentry || !is_string($token) || !csrf_validate($token)) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (time() - ($_SESSION['sentry_test_last_sent'] ?? 0) < 60) {
        $result = ['warning', 'Wait a minute before sending another Sentry test.'];
    } elseif (\Sentry\SentrySdk::getCurrentHub()->getClient() === null) {
        $result = ['warning', 'Sentry is inactive. Check SENTRY_DSN in the production PHP configuration.'];
    } else {
        $_SESSION['sentry_test_last_sent'] = time();
        $event_id = \Sentry\captureException(new MdappsDashboardSentryCheck('Synthetic dashboard test'));
        $result = $event_id === null
            ? ['warning', 'Sentry did not return an event ID. Check the production PHP error log.']
            : ['success', 'Sentry test submitted. Look for event ' . $event_id . ' in mdapps Issues.'];
    }

    $_SESSION['sentry_test_result'] = $result;
    header('Location: main.php', true, 303);
    exit();
}
$sentry_test_result = $_SESSION['sentry_test_result'] ?? null;
unset($_SESSION['sentry_test_result']);

final class MdappsDashboardSentryCheck extends RuntimeException {}

// Fetch Summary Stats
$total_members = 0;
$res = $conn->query("SELECT COUNT(*) as count FROM members WHERE is_deleted = 0");
if ($res) {
    $row = $res->fetch_assoc();
    $total_members = $row['count'];
}

// Fetch Commission Count (Parent Orgs)
$total_commissions = 0;
$res = $conn->query("SELECT COUNT(*) as count FROM organizations WHERE parent_id IS NULL AND is_deleted = 0 AND membership_type = 'current'");
if ($res) {
    $row = $res->fetch_assoc();
    $total_commissions = $row['count'];
}

// Fetch Ministry/Organization Count (Sub Orgs)
$total_ministries = 0;
$res = $conn->query("SELECT COUNT(*) as count FROM organizations WHERE parent_id IS NOT NULL AND is_deleted = 0 AND membership_type = 'current'");
if ($res) {
    $row = $res->fetch_assoc();
    $total_ministries = $row['count'];
}

// Fetch Commission Stats
$commission_stats = [];
$res = $conn->query("
    SELECT o.id, o.organization_name, 
           (SELECT COUNT(DISTINCT mo.member_id) 
            FROM member_organizations mo 
            JOIN organizations child ON mo.organization_id = child.id
            JOIN members m ON mo.member_id = m.id
            WHERE (child.id = o.id OR child.parent_id = o.id) 
              AND m.is_deleted = 0 
              AND mo.membership_type = 'current'
           ) as member_count
    FROM organizations o 
    WHERE o.parent_id IS NULL AND o.is_active = 1 AND o.membership_type = 'current' AND o.is_deleted = 0
    ORDER BY o.organization_name ASC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $commission_stats[] = $row;
    }
}

// Fetch Ministry/Organization Stats
$ministry_stats = [];
$res = $conn->query("
    SELECT o.id, o.organization_name, COUNT(DISTINCT mo.member_id) as member_count 
    FROM organizations o 
    LEFT JOIN member_organizations mo ON o.id = mo.organization_id AND mo.membership_type = 'current' AND mo.is_primary = 1
    LEFT JOIN members m ON mo.member_id = m.id AND m.is_deleted = 0
    WHERE o.parent_id IS NOT NULL AND o.is_active = 1 AND o.membership_type = 'current' AND o.is_deleted = 0
    GROUP BY o.id, o.organization_name
    ORDER BY o.organization_name ASC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $ministry_stats[] = $row;
    }
}

// Fetch Orphaned Members (No organizations)
$orphaned_members = [];
$res = $conn->query("
    SELECT m.id, m.first_name, m.last_name 
    FROM members m 
    LEFT JOIN member_organizations mo ON m.id = mo.member_id 
    WHERE m.is_deleted = 0 AND mo.id IS NULL
    LIMIT 5
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $orphaned_members[] = $row;
    }
}

// Recent Members
$recent_members = [];
$res = $conn->query("SELECT id, first_name, last_name, created_at, is_sample FROM members WHERE is_deleted = 0 ORDER BY created_at DESC LIMIT 10");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $recent_members[] = $row;
    }
}

// Check if Sample Data is present in DB
$sample_data_present = false;
$res = $conn->query("SELECT id FROM members WHERE is_sample = 1 LIMIT 1");
if ($res && $res->num_rows > 0) {
    $sample_data_present = true;
} else {
    $res = $conn->query("SELECT id FROM organizations WHERE is_sample = 1 LIMIT 1");
    if ($res && $res->num_rows > 0) {
        $sample_data_present = true;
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
    <title>Home | San Isidro Labrador Parish</title>
    <style>
        :root {
            --phc-indigo: #4f46e5;
            --indigo-600: #4f46e5;
            --indigo-50: #eef2ff;
        }
        .stat-card { transition: transform 0.2s; border-radius: 12px; }
        .stat-card:hover { transform: translateY(-5px); }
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
                    <span class="fw-bold d-none d-md-inline">Welcome, <?= htmlspecialchars($display_name) ?></span>
                    <div class="badge bg-primary"><?= strtoupper($user_role) ?></div>
                </div>
            </header>
            
            <div class="p-4">
                <?php if ($can_test_sentry): ?>
                    <?php if ($sentry_test_result !== null): ?>
                        <div class="alert alert-<?= htmlspecialchars($sentry_test_result[0]) ?>" role="status">
                            <?= htmlspecialchars($sentry_test_result[1]) ?>
                        </div>
                    <?php endif; ?>
                    <form method="post" action="main.php" class="mb-3">
                        <?= csrf_input() ?>
                        <button type="submit" name="send_sentry_test" class="btn btn-outline-secondary btn-sm rounded-pill">
                            <i class="bi bi-bug me-1" aria-hidden="true"></i> Send Sentry test event
                        </button>
                    </form>
                <?php endif; ?>

                <?php if ($user_role === 'superadmin' && ((defined('DEBUG_SAMPLE_DATA_ENABLED') && DEBUG_SAMPLE_DATA_ENABLED) || ($sample_data_present))): ?>
                <div class="alert alert-danger d-flex align-items-center gap-3 mb-4 shadow-sm border-0 py-3">
                    <i class="bi bi-exclamation-triangle-fill fs-3"></i>
                    <div>
                        <h5 class="alert-heading fw-bold mb-1">Warning: Test Data Environment!</h5>
                        <p class="mb-0">
                            <?php if (defined('DEBUG_SAMPLE_DATA_ENABLED') && DEBUG_SAMPLE_DATA_ENABLED): ?>
                                <strong>Debug Mode is ENABLED.</strong>
                            <?php endif; ?>
                            <?php if ($sample_data_present): ?>
                                <strong>Sample test data is currently loaded in the database.</strong> All records marked with a <span class="fw-bold">*</span> are sample data.
                            <?php endif; ?>
                            Don't forget to turn off or clear. If this is not intentional, contact admin immediately.
                        </p>
                    </div>
                </div>
                <?php endif; ?>

                <div class="mb-4">
                    <?php
                    $hour = (int) date('G');
                    if ($hour < 12) {
                        $greeting = 'Good morning';
                    } elseif ($hour < 18) {
                        $greeting = 'Good afternoon';
                    } else {
                        $greeting = 'Good evening';
                    }
                    ?>
                    <h2 class="fw-bold"><?= $greeting ?>, <?= htmlspecialchars($display_name) ?></h2>
                </div>
                
                <!-- Stats Summary -->
                <div class="row g-4 mb-5">
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm bg-primary text-white p-3 h-100 stat-card">
                            <div class="d-flex align-items-center">
                                <div class="fs-1 me-3 opacity-75"><i class="bi bi-people-fill"></i></div>
                                <div>
                                    <h6 class="small fw-bold text-uppercase mb-1 opacity-75" style="letter-spacing: 0.05em;">Parish Members</h6>
                                    <p class="fs-2 fw-bold mb-0"><?= $total_members ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm text-white p-3 h-100 stat-card" style="background-color: var(--indigo-600);">
                            <div class="d-flex align-items-center">
                                <div class="fs-1 me-3 opacity-75"><i class="bi bi-building"></i></div>
                                <div>
                                    <h6 class="small fw-bold text-uppercase mb-1 opacity-75" style="letter-spacing: 0.05em;">Commissions</h6>
                                    <p class="fs-2 fw-bold mb-0"><?= $total_commissions ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm bg-success text-white p-3 h-100 stat-card">
                            <div class="d-flex align-items-center">
                                <div class="fs-1 me-3 opacity-75"><i class="bi bi-diagram-3-fill"></i></div>
                                <div>
                                    <h6 class="small fw-bold text-uppercase mb-1 opacity-75" style="letter-spacing: 0.05em;">Ministries / Orgs</h6>
                                    <p class="fs-2 fw-bold mb-0"><?= $total_ministries ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <div class="mb-4">
                    <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
                        <i class="bi bi-building"></i> Parish Commissions
                    </h4>
                    <p class="text-muted small">Overview of major parish commissions and their primary member counts.</p>
                </div>
                <div class="row g-3 mb-5">
                    <?php if (empty($commission_stats)): ?>
                        <div class="col-12"><div class="alert alert-light text-center py-4 border-dashed">No commissions found.</div></div>
                    <?php else: ?>
                        <?php foreach ($commission_stats as $stat): ?>
                            <div class="col-sm-6 col-md-4 col-xl-3 mb-2">
                                <div class="card h-100 border-0 shadow-sm rounded-4 transition-hover" onclick="window.location='organizations.php?id=<?= $stat['id'] ?>'" style="cursor:pointer;">
                                    <div class="card-body p-3 d-flex align-items-center">
                                        <div class="bg-primary-subtle text-primary-emphasis rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px;">
                                            <i class="bi bi-diagram-3-fill fs-5"></i>
                                        </div>
                                        <div class="ms-3 text-start">
                                            <h6 class="mb-0 fw-bold text-dark lh-base"><?= htmlspecialchars(ucwords(strtolower($stat['organization_name']))) ?></h6>
                                            <small class="text-muted" style="font-size: 0.7rem;"><?= $stat['member_count'] ?> Total Users</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="mb-4">
                    <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
                        <i class="bi bi-diagram-3"></i> Ministries & Organizations
                    </h4>
                    <p class="text-muted small">Specific groups categorized under commissions.</p>
                </div>
                <div class="row g-3 mb-5">
                    <?php if (empty($ministry_stats)): ?>
                        <div class="col-12"><div class="alert alert-light text-center py-4 border-dashed">No ministries or organizations found.</div></div>
                    <?php else: ?>
                        <?php foreach ($ministry_stats as $stat): ?>
                            <div class="col-sm-6 col-md-4 col-xl-3 mb-2">
                                <div class="card h-100 border-0 shadow-sm rounded-4 transition-hover" onclick="window.location='members.php?view=active&org_type=current&org_id=<?= $stat['id'] ?>'" style="cursor:pointer;">
                                    <div class="card-body p-3 d-flex align-items-center">
                                        <div class="bg-primary bg-opacity-10 text-primary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px;">
                                            <span class="fw-bold" style="font-size: 0.9rem;"><?= $stat['member_count'] ?></span> 
                                        </div>
                                        <div class="ms-3 text-start">
                                            <h6 class="mb-0 fw-bold text-dark lh-base"><?= htmlspecialchars(ucwords(strtolower($stat['organization_name']))) ?></h6>
                                            <small class="text-muted" style="font-size: 0.7rem;">Members</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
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
