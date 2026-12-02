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

$message = '';
$message_type = 'info';

$target_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$editing = $target_id > 0;

$user_data = [
    'full_name' => '',
    'username' => '',
    'role' => '',
    'org_type' => '',
    'org_id' => '',
    'google_2fa_enabled' => 0
];

if ($editing) {
    // Fetch target user data
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $target_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $fetched = $res->fetch_assoc();

    if (!$fetched) {
        header("Location: users.php?error=not_found");
        exit();
    }

    // Check edit authorization
    $allowed = can_manage_user_account($conn, $fetched['role'], isset($fetched['org_id']) ? (int)$fetched['org_id'] : null);

    if (!$allowed) {
        header("Location: users.php?error=unauthorized");
        exit();
    }

    $user_data = array_merge($user_data, $fetched);
}

// POST handler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $message = "Invalid CSRF token.";
        $message_type = "danger";
    } else {
        $post_target_id = (int)($_POST['target_id'] ?? 0);
        $full_name = trim($_POST['full_name'] ?? '');
        $post_username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $target_role = $_POST['role'] ?? '';
        $org_type = $_POST['org_type'] ?? null;
        $org_id = $_POST['org_id'] ?? null;
        $google_2fa_enabled = isset($_POST['google_2fa_enabled']) ? 1 : 0;

        if (in_array($target_role, ['admin', 'superadmin', 'stockman'], true)) {
            $org_type = null;
            $org_id = null;
        }

        if ($org_id === '') {
            $org_id = null;
        }
        if ($org_id !== null) {
            $org_id = (int)$org_id;
        }
        if ($org_type === '') {
            $org_type = null;
        }

        // Perform scoping rules over role assignment
        $allowed_roles_by_session = [
            'superadmin' => ['superadmin', 'admin', 'head', 'staff', 'stockman'],
            'admin'      => ['head', 'staff'],
            'head'       => [],
        ];

        if ($user_role === 'head') {
            $session_org_type = $_SESSION['org_type'] ?? '';
            if ($session_org_type === 'commission') {
                $allowed_roles_by_session['head'] = ['head', 'staff'];
            } else {
                $allowed_roles_by_session['head'] = ['staff'];
            }
        }

        if (!in_array($target_role, $allowed_roles_by_session[$user_role] ?? [], true)) {
            die("Unauthorized role assignment.");
        }

        // Enforce org name lockdowns for heads
        if ($user_role === 'head') {
            $session_org_type = $_SESSION['org_type'] ?? '';
            $session_org_id = (int)($_SESSION['org_id'] ?? 0);

            if ($session_org_type === 'commission') {
                // If they are commission head, org_id must either match their commission or be a child of it
                if ($target_role === 'head') {
                    // Creating an org head - org_id must be a child of commission, org_type must be organization
                    $org_type = 'organization';
                    // Verify that org_id is indeed a child of commission
                    $stmt_c = $conn->prepare("SELECT id FROM organizations WHERE id = ? AND parent_id = ? LIMIT 1");
                    $stmt_c->bind_param("ii", $org_id, $session_org_id);
                    $stmt_c->execute();
                    if ($stmt_c->get_result()->num_rows === 0) {
                        die("Unauthorized scope mapping for org head.");
                    }
                } else {
                    // Creating a staff account - org_id can be their commission or a child
                    if ((int)$org_id !== $session_org_id) {
                        $stmt_c = $conn->prepare("SELECT id FROM organizations WHERE id = ? AND parent_id = ? LIMIT 1");
                        $stmt_c->bind_param("ii", $org_id, $session_org_id);
                        $stmt_c->execute();
                        if ($stmt_c->get_result()->num_rows === 0) {
                            die("Unauthorized scope mapping for staff.");
                        }
                    }
                }
            } else {
                // Scoped to specific org/ministry - lock org_id and org_type to their own
                $org_type = 'organization';
                $org_id = $session_org_id;
            }
        }

        if ($post_target_id > 0) {
            $target_stmt = $conn->prepare("SELECT role, org_id FROM users WHERE id = ? LIMIT 1");
            $target_stmt->bind_param("i", $post_target_id);
            $target_stmt->execute();
            $target_user = $target_stmt->get_result()->fetch_assoc();

            if (!$target_user) {
                die("User account not found.");
            }

            $post_allowed = can_manage_user_account($conn, $target_user['role'], isset($target_user['org_id']) ? (int)$target_user['org_id'] : null);

            if (!$post_allowed) {
                die("Unauthorized user update.");
            }
        }

        $scope_error = '';
        if (in_array($target_role, ['head', 'staff'], true)) {
            if (!in_array($org_type, ['commission', 'organization'], true) || $org_id === null || $org_id <= 0) {
                $scope_error = "A valid scope type and location are required for head and staff accounts.";
            } else {
                if ($org_type === 'commission') {
                    $scope_stmt = $conn->prepare("SELECT id FROM organizations WHERE id = ? AND parent_id IS NULL AND is_deleted = 0 AND is_active = 1 LIMIT 1");
                } else {
                    $scope_stmt = $conn->prepare("SELECT id FROM organizations WHERE id = ? AND parent_id IS NOT NULL AND is_deleted = 0 AND is_active = 1 LIMIT 1");
                }
                $scope_stmt->bind_param("i", $org_id);
                $scope_stmt->execute();

                if ($scope_stmt->get_result()->num_rows === 0) {
                    $scope_error = "Selected scope location is invalid.";
                }
            }
        }

        // Unique username validation
        $unique_stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1");
        $unique_stmt->bind_param("si", $post_username, $post_target_id);
        $unique_stmt->execute();
        
        if ($scope_error === '' && !can_manage_user_account($conn, $target_role, $org_id)) {
            $scope_error = "You are not authorized to assign that role or scope.";
        }

        if ($scope_error !== '') {
            $message = $scope_error;
            $message_type = "warning";
        } elseif ($unique_stmt->get_result()->num_rows > 0) {
            $message = "Username already taken. Please choose another.";
            $message_type = "danger";
        } elseif (empty($full_name) || empty($post_username)) {
            $message = "Full name and username are required.";
            $message_type = "warning";
        } else {
            if ($post_target_id > 0) {
                // Update
                if (!empty($password)) {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $upd_stmt = $conn->prepare("UPDATE users SET full_name = ?, username = ?, password = ?, role = ?, org_type = ?, org_id = ?, google_2fa_enabled = ? WHERE id = ?");
                    $upd_stmt->bind_param("sssssiii", $full_name, $post_username, $hashed, $target_role, $org_type, $org_id, $google_2fa_enabled, $post_target_id);
                } else {
                    $upd_stmt = $conn->prepare("UPDATE users SET full_name = ?, username = ?, role = ?, org_type = ?, org_id = ?, google_2fa_enabled = ? WHERE id = ?");
                    $upd_stmt->bind_param("ssssiii", $full_name, $post_username, $target_role, $org_type, $org_id, $google_2fa_enabled, $post_target_id);
                }
                
                if ($upd_stmt->execute()) {
                    log_transaction($conn, $_SESSION['user_id'], 'UPDATE', 'users', $post_target_id, "Updated {$target_role} account for {$full_name} under org ID " . ($org_id ?? 'NULL'));
                    header("Location: users.php?success=updated");
                    exit();
                } else {
                    $message = "Failed to update user.";
                    $message_type = "danger";
                }
            } else {
                // Create
                if (empty($password)) {
                    $message = "Password is required for new accounts.";
                    $message_type = "warning";
                } else {
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $ins_stmt = $conn->prepare("INSERT INTO users (full_name, username, password, role, org_type, org_id, google_2fa_enabled) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $ins_stmt->bind_param("sssssii", $full_name, $post_username, $hashed, $target_role, $org_type, $org_id, $google_2fa_enabled);
                    
                    if ($ins_stmt->execute()) {
                        $new_user_id = $conn->insert_id;
                        log_transaction($conn, $_SESSION['user_id'], 'CREATE', 'users', $new_user_id, "Created {$target_role} account for {$full_name} under org ID " . ($org_id ?? 'NULL'));
                        header("Location: users.php?success=created");
                        exit();
                    } else {
                        $message = "Failed to create user.";
                        $message_type = "danger";
                    }
                }
            }
        }
    }
}

// Prep options for Org dropdown
$organizations = [];
if ($editing && $user_data['org_type']) {
    $type_val = $user_data['org_type'];
    if ($type_val === 'commission') {
        $res_org = $conn->query("SELECT id, organization_name FROM organizations WHERE parent_id IS NULL AND is_deleted = 0 AND is_active = 1 ORDER BY organization_name ASC");
    } else {
        $res_org = $conn->query("SELECT id, organization_name FROM organizations WHERE parent_id IS NOT NULL AND is_deleted = 0 AND is_active = 1 ORDER BY organization_name ASC");
    }
    while ($o = $res_org->fetch_assoc()) {
        $organizations[] = $o;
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
    <title><?= $editing ? 'Edit User' : 'Create User' ?> | <?= SITE_NAME ?></title>
    <style>
        :root {
            --phc-indigo: #4f46e5;
            --indigo-50: #eef2ff;
        }
        .page-kicker { color: #64748b; font-size: 0.8rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
        .card { border-radius: 1rem; }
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
                <?php if ($message): ?>
                    <div class="alert alert-<?= $message_type ?> rounded-4 shadow-sm">
                        <i class="bi bi-info-circle me-2"></i><?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <div class="mb-4">
                    <div class="page-kicker">User Configuration</div>
                    <h2 class="fw-bold mb-0">
                        <i class="bi bi-person-gear text-primary"></i>
                        <?= $editing ? 'Modify User Profile' : 'Create New Account' ?>
                    </h2>
                </div>

                <div class="card border-0 shadow-sm rounded-4 max-width-lg" style="max-width: 800px;">
                    <div class="card-header bg-white border-bottom py-3">
                        <h6 class="mb-0 fw-bold text-primary">Account Details</h6>
                    </div>
                    <div class="card-body p-4">
                        <form method="POST" autocomplete="off" class="row g-3">
                            <?= csrf_input(); ?>
                            <input type="hidden" name="target_id" value="<?= $target_id ?>">

                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted text-uppercase">Full Name</label>
                                <input type="text" name="full_name" class="form-control rounded-pill px-3" 
                                       value="<?= htmlspecialchars($user_data['full_name']) ?>" required autocomplete="new-password">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted text-uppercase">Username</label>
                                <input type="text" name="username" class="form-control rounded-pill px-3" 
                                       value="<?= htmlspecialchars($user_data['username']) ?>" required autocomplete="new-password">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted text-uppercase">Password</label>
                                <input type="password" name="password" class="form-control rounded-pill px-3" 
                                       placeholder="<?= $editing ? 'Leave blank to keep current' : 'Enter account password' ?>" 
                                       <?= $editing ? '' : 'required' ?> autocomplete="new-password">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold text-muted text-uppercase">Role</label>
                                <select name="role" id="role" class="form-select rounded-pill px-3" required>
                                    <option value="">Select Role...</option>
                                    <?php if ($user_role === 'superadmin'): ?>
                                        <option value="admin" <?= $user_data['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                        <option value="head" <?= $user_data['role'] === 'head' ? 'selected' : '' ?>>Head</option>
                                        <option value="staff" <?= $user_data['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
                                        <option value="stockman" <?= $user_data['role'] === 'stockman' ? 'selected' : '' ?>>Stockman</option>
                                        <option value="superadmin" <?= $user_data['role'] === 'superadmin' ? 'selected' : '' ?>>Superadmin</option>
                                    <?php elseif ($user_role === 'admin'): ?>
                                        <option value="head" <?= $user_data['role'] === 'head' ? 'selected' : '' ?>>Head</option>
                                        <option value="staff" <?= $user_data['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
                                    <?php elseif ($user_role === 'head'): ?>
                                        <?php 
                                            $session_org_type = $_SESSION['org_type'] ?? '';
                                            if ($session_org_type === 'commission'): 
                                        ?>
                                            <option value="head" <?= $user_data['role'] === 'head' ? 'selected' : '' ?>>Head</option>
                                            <option value="staff" <?= $user_data['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
                                        <?php else: ?>
                                            <option value="staff" <?= $user_data['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <!-- Org scope fields -->
                            <div class="col-12" id="org-scope-section" style="display: none;">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-muted text-uppercase">Scope Type</label>
                                        <select name="org_type" id="org_type" class="form-select rounded-pill px-3">
                                            <option value="">Select scope...</option>
                                            <option value="commission" <?= $user_data['org_type'] === 'commission' ? 'selected' : '' ?>>Commission</option>
                                            <option value="organization" <?= $user_data['org_type'] === 'organization' ? 'selected' : '' ?>>Organization / Ministry</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold text-muted text-uppercase">Assigned Scope Location</label>
                                        <select name="org_id" id="org_id" class="form-select rounded-pill px-3">
                                            <option value="">Select location...</option>
                                            <?php foreach ($organizations as $org): ?>
                                                <option value="<?= $org['id'] ?>" <?= (int)$user_data['org_id'] === (int)$org['id'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($org['organization_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="form-check form-switch mt-2">
                                    <input class="form-check-input" type="checkbox" name="google_2fa_enabled" id="google_2fa_enabled" 
                                           value="1" <?= $user_data['google_2fa_enabled'] ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-bold text-muted" for="google_2fa_enabled">Require Two-Factor Auth (2FA)</label>
                                </div>
                            </div>

                            <div class="col-12 d-flex justify-content-end gap-2 mt-4">
                                <a href="users.php" class="btn btn-outline-secondary rounded-pill px-4 fw-bold">Cancel</a>
                                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">
                                    <i class="bi bi-check-circle me-1"></i>Save Account
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const roleSel = document.getElementById('role');
        const orgSection = document.getElementById('org-scope-section');
        const orgTypeSel = document.getElementById('org_type');
        const orgIdSel = document.getElementById('org_id');

        // Scoping info from session
        const sessionRole = <?= json_encode($user_role) ?>;
        const sessionOrgType = <?= json_encode($_SESSION['org_type'] ?? '') ?>;
        const sessionOrgId = <?= json_encode((string)($_SESSION['org_id'] ?? '')) ?>;

        function updateFormVisibilities() {
            const val = roleSel.value;
            const scopedRoles = ['head', 'staff'];
            orgTypeSel.disabled = false;
            orgIdSel.disabled = false;
            removeHiddenFields();
            
            if (scopedRoles.includes(val)) {
                orgSection.style.display = 'block';
                
                // Head (organization) session locks scope to their own org
                if (sessionRole === 'head' && sessionOrgType !== 'commission') {
                    orgTypeSel.value = 'organization';
                    orgTypeSel.disabled = true;
                    
                    // Pre-fill and disable orgIdSel
                    orgIdSel.replaceChildren(new Option('Scoped Organization', sessionOrgId));
                    orgIdSel.value = sessionOrgId;
                    orgIdSel.disabled = true;
                    
                    // Add hidden fields for submission
                    ensureHiddenFields();
                } else if (sessionRole === 'head' && sessionOrgType === 'commission' && val === 'head') {
                    // Commission head creating an organization head: lock org_type to organization
                    orgTypeSel.value = 'organization';
                    orgTypeSel.disabled = true;
                    orgTypeSel.dispatchEvent(new Event('change'));
                }
            } else {
                orgSection.style.display = 'none';
                orgTypeSel.value = '';
                orgIdSel.replaceChildren(new Option('Select scope...', ''));
            }
        }

        function ensureHiddenFields() {
            removeHiddenFields();
            const form = document.querySelector('form');
            const h1 = document.createElement('input');
            h1.type = 'hidden';
            h1.name = 'org_type';
            h1.id = 'hidden_org_type';
            h1.value = 'organization';
            
            const h2 = document.createElement('input');
            h2.type = 'hidden';
            h2.name = 'org_id';
            h2.id = 'hidden_org_id';
            h2.value = sessionOrgId;
            
            form.appendChild(h1);
            form.appendChild(h2);
        }

        function removeHiddenFields() {
            const h1 = document.getElementById('hidden_org_type');
            const h2 = document.getElementById('hidden_org_id');
            if (h1) h1.remove();
            if (h2) h2.remove();
        }

        roleSel.addEventListener('change', updateFormVisibilities);

        orgTypeSel.addEventListener('change', function () {
            const type = this.value;
            if (!type) {
                orgIdSel.replaceChildren(new Option('Select location...', ''));
                return;
            }

            fetch(`get_orgs.php?type=${encodeURIComponent(type)}`)
                .then(r => r.json())
                .then(data => {
                    orgIdSel.replaceChildren(new Option('Select location...', ''));
                    data.forEach(org => {
                        orgIdSel.add(new Option(org.organization_name, org.id));
                    });
                    
                    // If editing, set the selected value back
                    const targetOrgId = <?= json_encode((string)$user_data['org_id']) ?>;
                    if (targetOrgId) {
                        orgIdSel.value = targetOrgId;
                    }
                });
        });

        // Initialize state
        updateFormVisibilities();
        if (orgTypeSel.value) {
            orgTypeSel.dispatchEvent(new Event('change'));
        }

        document.getElementById('sidebarToggle').addEventListener('click', () => {
            document.querySelector('.app-shell').classList.toggle('sidebar-hidden');
        });
    </script>
</body>
</html>
