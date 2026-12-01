<?php 
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
$username = $_SESSION['username'] ?? 'User';

if (!in_array($user_role, ['admin', 'superadmin'], true)) {
    header("Location: main.php");
    exit();
}

$type = $_GET['type'] ?? 'members';
$message = '';

// Pagination setup
$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// Handle Restoration
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $message = "<div class='alert alert-danger'>Security token mismatch. Please try again.</div>";
    } else {
        if (isset($_POST['restore_member'])) {
            $id = (int) $_POST['id'];
            $conn->query("UPDATE members SET is_deleted = 0, deleted_at = NULL WHERE id = $id");
            log_transaction($conn, $_SESSION['user_id'], 'RESTORE', 'MEMBERS', $id, "Restored member profile");
            $message = "<div class='alert alert-success'>Member restored successfully.</div>";
        }
        if (isset($_POST['restore_org'])) {
            $id = (int) $_POST['id'];
            $conn->query("UPDATE organizations SET is_deleted = 0, deleted_at = NULL WHERE id = $id");
            log_transaction($conn, $_SESSION['user_id'], 'RESTORE', 'ORGANIZATIONS', $id, "Restored organization");
            $message = "<div class='alert alert-success'>Organization restored successfully.</div>";
        }
    }
}

// Fetch Count for Pagination
if ($type === 'members') {
    $count_res = $conn->query("SELECT COUNT(*) as total FROM members WHERE is_deleted = 1");
} else {
    $count_res = $conn->query("SELECT COUNT(*) as total FROM organizations WHERE is_deleted = 1");
}
$total_rows = $count_res->fetch_assoc()['total'];
$total_pages = ceil($total_rows / $limit);

// Fetch Data
$items = [];
if ($type === 'members') {
    $res = $conn->query("SELECT id, first_name, last_name, deleted_at, is_sample FROM members WHERE is_deleted = 1 ORDER BY deleted_at DESC LIMIT $limit OFFSET $offset");
} else {
    $res = $conn->query("SELECT id, organization_name, deleted_at, is_sample FROM organizations WHERE is_deleted = 1 ORDER BY deleted_at DESC LIMIT $limit OFFSET $offset");
}
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $items[] = $row;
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
    <title>Trash Bin | <?= SITE_NAME ?></title>
    <style>
        @media print {
            @page { size: A4 landscape; margin: 0.5in; }
            body { background: white !important; font-size: 11px; }
            .app-sidebar, header, .btn-group, .alert, #sidebarToggle, form, .pagination-nav {
                display: none !important;
            }
            .app-shell { display: block !important; height: auto !important; }
            .flex-grow-1 { width: 100% !important; padding: 0 !important; overflow: visible !important; height: auto !important; }
            .table { width: 100% !important; border: 1px solid #dee2e6 !important; }
            .table th { background-color: #f8f9fa !important; color: black !important; -webkit-print-color-adjust: exact; }
        }
    </style>
</head>
<body class="bg-light">
    <div class="d-flex vh-100 app-shell">
        <?php include 'sidebar.php'; ?>

        <div class="flex-grow-1 d-flex flex-column bg-white overflow-auto">
            <header class="p-3 border-bottom shadow-sm bg-white sticky-top d-flex align-items-center">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
                <h5 class="mb-0 ms-3 fw-bold">System Trash Bin</h5>
            </header>
            
            <div class="p-4 container-fluid">
                <div class="d-flex justify-content-between align-items-end mb-4">
                    <div>
                        <h2 class="fw-bold mb-1">
                            <i class="bi bi-trash-fill text-danger"></i> Trash Bin
                        </h2>
                        <p class="text-muted mb-0">Restore deleted items back to the system.</p>
                    </div>
                    
                    <div class="btn-group p-1 bg-light rounded border shadow-sm">
                        <a href="trash.php?type=members" class="btn <?= $type === 'members' ? 'btn-white shadow-sm fw-bold' : 'btn-light border-0' ?> px-4">
                            <i class="bi bi-people me-1"></i> Members
                        </a>
                        <a href="trash.php?type=organizations" class="btn <?= $type === 'organizations' ? 'btn-white shadow-sm fw-bold' : 'btn-light border-0' ?> px-4">
                            <i class="bi bi-building me-1"></i> Commissions/Ministries
                        </a>
                    </div>
                </div>

                <?= $message ?>

                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="px-4">ID</th>
                                        <th>Name / Label</th>
                                        <th>Deleted At</th>
                                        <th class="text-end px-4">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($items)): ?>
                                        <tr><td colspan="4" class="text-center py-5 text-muted">No items found in <?= $type ?> trash.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($items as $item): ?>
                                            <tr>
                                                <td class="px-4 text-muted"><code>#<?= $item['id'] ?></code></td>
                                                <td class="fw-bold">
                                                    <?= $type === 'members' 
                                                        ? htmlspecialchars($item['first_name'] . ' ' . $item['last_name']) 
                                                        : htmlspecialchars($item['organization_name']) 
                                                    ?>
                                                    <?php if (isset($item['is_sample']) && $item['is_sample'] == 1): ?>
                                                        <span class="text-danger fw-bold ms-1" title="Sample Data" style="cursor: help;">*</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="small text-muted">
                                                    <?= $item['deleted_at'] ? date('M d, Y h:i A', strtotime($item['deleted_at'])) : 'Unknown' ?>
                                                </td>
                                                <td class="text-end px-4">
                                                    <form method="POST" class="d-inline">
                                                        <?= csrf_input() ?>
                                                        <input type="hidden" name="id" value="<?= $item['id'] ?>">
                                                        <input type="hidden" name="<?= $type === 'members' ? 'restore_member' : 'restore_org' ?>" value="1">
                                                        <button type="submit" class="btn btn-sm btn-outline-success d-flex align-items-center gap-1 ms-auto">
                                                            <i class="bi bi-arrow-up-circle"></i> Restore
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <?php if ($total_pages > 1): ?>
                <nav class="pagination-nav">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?type=<?= $type ?>&page=<?= $page - 1 ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo; Previous</span>
                            </a>
                        </li>
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="?type=<?= $type ?>&page=<?= $i ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                            <a class="page-link" href="?type=<?= $type ?>&page=<?= $page + 1 ?>" aria-label="Next">
                                <span aria-hidden="true">Next &raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <style>
        .btn-white { background: white; border: 1px solid #dee2e6; }
    </style>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const shell = document.querySelector('.app-shell');
        const toggle = document.getElementById('sidebarToggle');
        if (shell && toggle) {
            toggle.addEventListener('click', () => shell.classList.toggle('sidebar-hidden'));
        }
    </script>
</body>
</html>