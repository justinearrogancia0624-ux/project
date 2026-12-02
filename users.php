<?php
session_start();
require_once __DIR__ . '/site_brand.php';
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
$username = $_SESSION['username'] ?? 'User';
$display_name = $_SESSION['full_name'] ?? $username;

if (!in_array($user_role, ['superadmin', 'admin', 'head'], true)) {
    header("Location: main.php");
    exit();
}

$currentPage = 'users.php';
$message = '';

// Handle Deletion / Deactivation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $message = "<div class='alert alert-danger rounded-4 shadow-sm'><i class='bi bi-exclamation-triangle me-2'></i>Invalid CSRF token.</div>";
    } else {
        $admin_pass = $_POST['admin_password_confirm'] ?? '';
        $target_id = (int)($_POST['target_user_id'] ?? 0);

        // Fetch target user to check permissions
        $target_stmt = $conn->prepare("SELECT role, org_id, username, full_name FROM users WHERE id = ? LIMIT 1");
        $target_stmt->bind_param("i", $target_id);
        $target_stmt->execute();
        $target_user = $target_stmt->get_result()->fetch_assoc();

        if ($target_user) {
            $allowed = can_manage_user_account($conn, $target_user['role'], isset($target_user['org_id']) ? (int)$target_user['org_id'] : null);

            if ($allowed && $target_id !== (int)$_SESSION['user_id']) {
                // Verify caller's password
                $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
                $stmt->bind_param("i", $_SESSION['user_id']);
                $stmt->execute();
                $admin_row = $stmt->get_result()->fetch_assoc();
                
                $admin_verified = false;
                if ($admin_row) {
                    if (password_verify($admin_pass, $admin_row['password']) || $admin_pass === $admin_row['password']) {
                        $admin_verified = true;
                    }
                }

                if ($admin_verified) {
                    $del_stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
                    $del_stmt->bind_param("i", $target_id);
                    if ($del_stmt->execute()) {
                        log_transaction($conn, $_SESSION['user_id'], 'Delete', 'users', $target_id, "Deleted {$target_user['role']} account for {$target_user['full_name']} ({$target_user['username']})");
                        $message = "<div class='alert alert-success rounded-4 shadow-sm'><i class='bi bi-check-circle me-2'></i>Account deleted successfully.</div>";
                    } else {
                        $message = "<div class='alert alert-danger rounded-4 shadow-sm'><i class='bi bi-exclamation-octagon-fill me-2'></i>Failed to delete account.</div>";
                    }
                } else {
                    $message = "<div class='alert alert-danger rounded-4 shadow-sm'><i class='bi bi-shield-slash me-2'></i>Incorrect verification password. Action denied.</div>";
                    log_transaction($conn, $_SESSION['user_id'], 'Security', 'failed_verify', $target_id, "Failed password verification for deletion of user ID $target_id");
                }
            } else {
                $message = "<div class='alert alert-danger rounded-4 shadow-sm'><i class='bi bi-lock me-2'></i>You are not authorized to delete this account.</div>";
            }
        } else {
            $message = "<div class='alert alert-danger rounded-4 shadow-sm'><i class='bi bi-question-circle me-2'></i>Account not found.</div>";
        }
    }
}

// Fetch users based on scoping rules
$query = "
    SELECT u.id, u.full_name, u.username, u.role, u.org_type, u.org_id,
           o.organization_name AS org_name
    FROM users u
    LEFT JOIN organizations o ON u.org_id = o.id
    WHERE 1=1
";

if ($user_role !== 'superadmin') {
    $query .= " AND u.role != 'superadmin'";
}

if ($user_role === 'head') {
    $accessible_org_ids = get_accessible_org_ids($conn);
    if (empty($accessible_org_ids)) {
        $query .= " AND 1 = 0";
    } else {
        $query .= " AND u.org_id IN (" . implode(',', array_map('intval', $accessible_org_ids)) . ")";
    }
}

$query .= " ORDER BY FIELD(u.role, 'admin', 'head', 'staff', 'stockman', 'superadmin'), u.full_name ASC";
$res_users = $conn->query($query);

$role_labels = [
    'superadmin' => 'Superadmin',
    'admin'      => 'Admin',
    'head'       => 'Head',
    'staff'      => 'Staff',
    'stockman'   => 'Stockman',
];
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
    <title>User Management | <?= SITE_NAME ?></title>
    <style>
        :root {
            --phc-indigo: #4f46e5;
            --indigo-50: #eef2ff;
        }
        .page-kicker { color: #64748b; font-size: 0.8rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
        .table-hover tbody tr:hover { background-color: #f8fafc; }
        .badge-role { font-size: 0.75rem; font-weight: 600; padding: 4px 10px; border-radius: 50rem; }
        .role-superadmin { background-color: #fee2e2; color: #991b1b; }
        .role-admin { background-color: #dbeafe; color: #1e40af; }
        .role-head { background-color: #e0f2fe; color: #0369a1; }
        .role-staff { background-color: #d1fae5; color: #065f46; }
        .role-stockman { background-color: #fef3c7; color: #92400e; }
        
        .transition-hover {
            transition: transform 0.2s ease, box-shadow 0.2s ease !important;
        }
        .transition-hover:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.08) !important;
        }
    </style>
</head>
<body class="bg-light">
    <div class="d-flex vh-100 app-shell">
        <?php include 'sidebar.php'; ?>

        <div class="flex-grow-1 d-flex flex-column overflow-auto">
            <header class="p-3 border-bottom shadow-sm bg-white sticky-top d-flex align-items-center justify-content-between">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
                <div class="d-flex align-items-center gap-3">
                    <span class="fw-bold d-none d-md-inline"><?= htmlspecialchars($display_name) ?></span>
                    <div class="badge bg-primary text-uppercase"><?= $user_role ?></div>
                </div>
            </header>

            <div class="p-4">
                <?= $message ?>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <div class="page-kicker">Administration</div>
                        <h2 class="fw-bold mb-0 d-flex align-items-center gap-2">
                            <i class="bi bi-people text-primary"></i>
                            User Management
                        </h2>
                    </div>
                    <div>
                        <a href="userForm.php?action=create" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm d-flex align-items-center gap-2">
                            <i class="bi bi-plus-circle"></i> Create New User
                        </a>
                    </div>
                </div>

                <div class="card border-0 shadow-sm rounded-4 overflow-hidden transition-hover">
                    <div class="card-header bg-white border-bottom py-3">
                        <h6 class="mb-0 fw-bold text-primary">Registered Accounts</h6>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th class="px-4 py-3">Name</th>
                                    <th class="py-3">Username</th>
                                    <th class="py-3">Role</th>
                                    <th class="py-3">Assigned Scope</th>
                                    <th class="text-end px-4 py-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($res_users && $res_users->num_rows > 0): ?>
                                    <?php while ($row = $res_users->fetch_assoc()): 
                                        $is_me = ((int)$row['id'] === (int)$_SESSION['user_id']);
                                        
                                        // Scoping actions visibility
                                        $can_edit = can_manage_user_account($conn, $row['role'], isset($row['org_id']) ? (int)$row['org_id'] : null);
                                    ?>
                                    <tr>
                                        <td class="px-4 fw-medium"><?= htmlspecialchars($row['full_name'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($row['username']) ?></td>
                                        <td>
                                            <span class="badge-role role-<?= $row['role'] ?>">
                                                <?= $role_labels[$row['role']] ?? ucfirst($row['role']) ?>
                                            </span>
                                        </td>
                                        <td class="text-secondary small">
                                            <?php if ($row['org_name']): ?>
                                                <?= htmlspecialchars($row['org_name']) ?> 
                                                <span class="text-muted">(<?= ucfirst($row['org_type']) ?>)</span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end px-4">
                                            <div class="d-inline-flex gap-2">
                                                <?php if ($can_edit): ?>
                                                    <a href="userForm.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                                        <i class="bi bi-pencil me-1"></i>Edit
                                                    </a>
                                                    <button class="btn btn-sm btn-outline-danger rounded-pill px-3" type="button" 
                                                            onclick="promptDelete(<?= $row['id'] ?>, '<?= htmlspecialchars(addslashes($row['username'])) ?>')"
                                                            <?= $is_me ? 'disabled' : '' ?>>
                                                        <i class="bi bi-trash me-1"></i>Delete
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted small">Locked</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted">No accounts registered.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Security Prompt Modal for Deletion -->
    <div class="modal fade" id="securityModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 shadow-lg rounded-4" autocomplete="off">
                <?= csrf_input(); ?>
                <div class="modal-header border-bottom-0 pb-0">
                    <h5 class="fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i>Delete User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="target_user_id" id="secTargetId">
                    <input type="hidden" name="delete_user" value="1">
                    
                    <p class="text-secondary small">Are you sure you want to permanently delete the user <strong class="text-dark" id="delUser"></strong>? This action will immediately remove system access and cannot be undone.</p>
                    
                    <div class="mt-4">
                        <label class="form-label small fw-bold text-muted text-uppercase">Your Password to Confirm</label>
                        <input type="password" name="admin_password_confirm" id="adminConfirmPass" class="form-control rounded-pill px-3" required autocomplete="new-password">
                    </div>
                </div>
                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-secondary rounded-pill fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger rounded-pill fw-bold px-4">Confirm Delete</button>
                </div>
            </form>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const secModal = new bootstrap.Modal(document.getElementById('securityModal'));

        function promptDelete(id, username) {
            document.getElementById('secTargetId').value = id;
            document.getElementById('delUser').innerText = username;
            document.getElementById('adminConfirmPass').value = '';
            secModal.show();
        }

        document.getElementById('sidebarToggle').addEventListener('click', () => {
            document.querySelector('.app-shell').classList.toggle('sidebar-hidden');
        });
    </script>
</body>
</html>
