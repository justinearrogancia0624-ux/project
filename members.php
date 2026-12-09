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

$can_create_edit = in_array($user_role, ['head', 'staff', 'admin', 'superadmin'], true);
$can_delete_restore = in_array($user_role, ['admin', 'superadmin'], true);

$message = '';
if (isset($_GET['error'])) {
    if ($_GET['error'] === 'read_only') {
        $message = "<div class='alert alert-warning'>Your account is view-only.</div>";
    } elseif ($_GET['error'] === 'unauthorized') {
        $message = "<div class='alert alert-danger'>You are not authorized to perform this action or access this member's profile.</div>";
    }
}

$q = trim($_GET['q'] ?? '');
$main_org_id = (int) ($_GET['main_org_id'] ?? 0);
$org_id = (int) ($_GET['org_id'] ?? 0); // This can be main or sub
$primary_only = isset($_GET['primary_only']) && $_GET['primary_only'] === '1';

// Actions (Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_member'])) {
    $member_id = (int) ($_POST['member_id'] ?? 0);
    if ($member_id > 0 && $can_delete_restore) {
        $conn->query("UPDATE members SET is_deleted = 1, deleted_at = NOW() WHERE id = $member_id");
        log_transaction($conn, $_SESSION['user_id'], 'DELETE', 'MEMBERS', $member_id, "Moved member profile to trash");
        $message = "<div class='alert alert-success'>Member moved to trash.</div>";
    }
}

// Fetch Commissions for filter
$main_orgs = [];
$res = $conn->query("SELECT id, organization_name FROM organizations WHERE parent_id IS NULL AND is_deleted = 0 AND membership_type = 'current' ORDER BY organization_name ASC");
while($o = $res->fetch_assoc()) $main_orgs[] = $o;

// Fetch Ministries/Organizations for filter if commission is selected
$sub_orgs = [];
if ($main_org_id > 0) {
    $res = $conn->query("SELECT id, organization_name FROM organizations WHERE parent_id = $main_org_id AND is_deleted = 0 ORDER BY organization_name ASC");
    while($o = $res->fetch_assoc()) $sub_orgs[] = $o;
}

// Build SQL
$sql = "SELECT DISTINCT m.*, 
        COALESCE(curr_orgs.list, '') AS current_orgs,
        COALESCE(prim_org.name, 'N/A') AS primary_org_name,
        prim_org.org_id AS primary_org_id
        FROM members m
        LEFT JOIN (
            SELECT mo.member_id, GROUP_CONCAT(CONCAT(o.organization_name, IF(mo.is_primary=1, ' [PRIMARY]', '')) SEPARATOR '| ') AS list
            FROM member_organizations mo
            JOIN organizations o ON mo.organization_id = o.id
            WHERE mo.membership_type = 'current' GROUP BY mo.member_id
        ) curr_orgs ON curr_orgs.member_id = m.id
        LEFT JOIN (
            SELECT mo.member_id,
                   mo.organization_id AS org_id,
                   CONCAT(o.organization_name, IF(o.parent_id IS NULL, ' (NO MINISTRY/ORGANIZATION)', '')) AS name
            FROM member_organizations mo
            JOIN organizations o ON mo.organization_id = o.id
            WHERE mo.is_primary = 1
        ) prim_org ON prim_org.member_id = m.id
        LEFT JOIN member_organizations mo_filt ON mo_filt.member_id = m.id
        LEFT JOIN organizations o_filt ON mo_filt.organization_id = o_filt.id";

$where = [];
$params = [];
$types = '';

$where[] = "m.is_deleted = 0";

if ($q !== '') {
    $where[] = "(m.first_name LIKE ? OR m.last_name LIKE ? OR m.nickname LIKE ? OR m.email LIKE ? OR m.contact_no LIKE ? OR m.purok LIKE ?)";
    $like = '%' . $q . '%';
    $params = array_fill(0, 6, $like);
    $types = 'ssssss';
}

if ($org_id > 0) {
    $where[] = "mo_filt.organization_id = ?";
    $params[] = $org_id;
    $types .= 'i';
} elseif ($main_org_id > 0) {
    // Show members of the commission itself OR any of its ministries/organizations
    $where[] = "(mo_filt.organization_id = ? OR o_filt.parent_id = ?)";
    $params[] = $main_org_id;
    $params[] = $main_org_id;
    $types .= 'ii';
}

if ($primary_only) {
    $where[] = "mo_filt.is_primary = 1";
}

$accessible_org_ids = get_accessible_org_ids($conn);
if ($accessible_org_ids !== null) {
    if (empty($accessible_org_ids)) {
        $where[] = "1 = 0";
    } else {
        $where[] = "mo_filt.organization_id IN (" . implode(',', array_map('intval', $accessible_org_ids)) . ")";
    }
}

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

// Pagination Logic
$limit = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Count Total matching records for pagination
$count_sql = "SELECT COUNT(DISTINCT m.id) as total 
              FROM members m
              LEFT JOIN member_organizations mo_filt ON mo_filt.member_id = m.id
              LEFT JOIN organizations o_filt ON mo_filt.organization_id = o_filt.id";
if (!empty($where)) {
    $count_sql .= ' WHERE ' . implode(' AND ', $where);
}
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_members = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_members / $limit);

$sql .= " ORDER BY m.last_name ASC, m.first_name ASC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $params_with_paging = array_merge($params, [$limit, $offset]);
    $stmt->bind_param($types . 'ii', ...$params_with_paging);
} else {
    $stmt->bind_param('ii', $limit, $offset);
}
$stmt->execute();
$result = $stmt->get_result();

// Function to build query string for pagination links
function get_paging_url($p) {
    $params = $_GET;
    $params['page'] = $p;
    return 'members.php?' . http_build_query($params);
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
    <title>Members | <?= SITE_NAME ?></title>
    <style>
        .profile-thumb { width: 40px; height: 40px; object-fit: cover; border-radius: 4px; }
        .fw-bold { font-weight: 700 !important; }
        
        @media print {
            @page { size: A4 landscape; margin: 0.5in; }
            body { background: white !important; font-size: 11px; }
            .app-sidebar, header, .bg-light.p-3, .btn-group, .alert, .actions-column, #sidebarToggle, .d-flex.gap-2, .btn-primary, .btn-outline-secondary, 
            .d-flex.justify-content-between.align-items-center.mb-3, form {
                display: none !important;
            }
            .app-shell { display: block !important; height: auto !important; }
            .flex-grow-1 { width: 100% !important; padding: 0 !important; overflow: visible !important; height: auto !important; }
            .p-4 { padding: 0 !important; }
            .table-responsive { overflow: visible !important; }
            .table { width: 100% !important; border: 1px solid #dee2e6 !important; }
            .table th { background-color: #f8f9fa !important; color: black !important; -webkit-print-color-adjust: exact; font-weight: bold !important; }
            .print-header { display: block !important; margin-bottom: 20px; text-align: center; }
        }
        .print-header { display: none; }
    </style>
</head>
<body>
    <div class="d-flex vh-100 app-shell">
        <?php include 'sidebar.php'; ?>

        <div class="flex-grow-1 d-flex flex-column bg-white overflow-auto">
            <header class="p-3 border-bottom shadow-sm d-flex justify-content-between align-items-center">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
                <div class="d-flex gap-2">
                    <a href="blankForm.php" class="btn btn-outline-secondary d-flex align-items-center gap-2">
                        <i class="bi bi-file-earmark-pdf"></i> Download Blank Form
                    </a>
                </div>
            </header>

            <div class="p-4">
                <div class="print-header text-center mb-4">
                    <img src="img/logo_optimized.png" style="height: 80px;" class="mb-2">
                    <h3 class="fw-bold text-uppercase mb-0">San Isidro Labrador Parish Church</h3>
                    <p class="mb-1 text-uppercase small fw-bold">Membership Directory List</p>
                    <p class="text-muted small mb-0">Generated on: <?= date('F d, Y') ?></p>
                    <hr>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="fw-bold d-flex align-items-center gap-2">
                        <i class="bi bi-people-fill"></i>
                        Membership Directory
                    </h2>
                    <button type="button" class="btn btn-primary d-flex align-items-center gap-2" onclick="logAndPrint()">
                        <i class="bi bi-printer"></i> Print List
                    </button>
                </div>
                <?= $message ?>

                <script>
                    function logAndPrint() {
                        fetch('ajax_log.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: 'action=PRINT_LIST&details=Directory Page'
                        }).finally(() => {
                            window.print();
                        });
                    }
                </script>

                <form class="bg-white p-4 rounded shadow-sm border mb-4 d-print-none" method="GET">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="small fw-bold text-muted mb-1 text-uppercase">Search Member</label>
                            <input class="form-control" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Name, Contact...">
                        </div>
                        <div class="col-md-3">
                            <label class="small fw-bold text-muted mb-1 text-uppercase">Vicariate</label>
                            <select class="form-select" name="main_org_id" onchange="this.form.submit()">
                                <option value="0">All Vicariates</option>
                                <?php foreach($main_orgs as $o): ?>
                                    <option value="<?= $o['id'] ?>" <?= $main_org_id == $o['id'] ? 'selected' : '' ?>><?= htmlspecialchars($o['organization_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="small fw-bold text-muted mb-1 text-uppercase">Parishes</label>
                            <select class="form-select" name="org_id" onchange="this.form.submit()" <?= $main_org_id <= 0 ? 'disabled' : '' ?>>
                                <option value="0">All Parishes</option>
                                <?php foreach($sub_orgs as $o): ?>
                                    <option value="<?= $o['id'] ?>" <?= $org_id == $o['id'] ? 'selected' : '' ?>><?= htmlspecialchars($o['organization_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="primary_only" value="1" id="primaryOnly" <?= $primary_only ? 'checked' : '' ?> onchange="this.form.submit()">
                                <!--<label class="form-check-label small fw-bold text-muted" for="primaryOnly">PRIMARY ONLY</label>
                                -->
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 d-flex gap-2">
                        <button class="btn btn-primary px-4" type="submit">Apply Filters</button>
                        <a href="members.php" class="btn btn-outline-secondary px-4">Reset</a>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Photo</th>
                                <th>Name</th>
                                <th>Contact</th>
                                <!--<th>Kawan</th>-->
                                <th>Primary PARISHES</th>
                                <th>All PARISHES</th>
                                <th class="text-end actions-column px-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($result && $result->num_rows > 0): ?>
                                <?php while ($row = $result->fetch_assoc()): ?>
                                    <?php
                                        $primary_org_id = isset($row['primary_org_id']) ? (int)$row['primary_org_id'] : 0;
                                        $can_edit_member = $can_create_edit && ($primary_org_id <= 0 ? is_global_role($user_role) : can_write_to_org($conn, $primary_org_id));
                                    ?>
                                    <tr>
                                        <td>
                                            <?php if ($row['picture']): ?>
                                                <img src="uploads/<?= htmlspecialchars($row['picture']) ?>" class="profile-thumb">
                                            <?php else: ?>
                                                <img src="img/userProfileicon.png" class="profile-thumb bg-light">
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="fw-bold">
                                                <?= htmlspecialchars($row['last_name'] . ', ' . $row['first_name']) ?><?= $row['nickname'] ? ' ('.htmlspecialchars($row['nickname']).')' : '' ?>
                                                <?php if (isset($row['is_sample']) && $row['is_sample'] == 1): ?>
                                                    <span class="text-danger fw-bold ms-1" title="Sample Data" style="cursor: help;">*</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="small text-muted d-print-none"><?= htmlspecialchars($row['email']) ?></div>
                                        </td>
                                        <td class="small"><?= htmlspecialchars($row['contact_no'] ?: 'N/A') ?></td>
                                      <!--  <td><span class="badge bg-secondary"><?= htmlspecialchars($row['purok'] === 'NONE' ? 'NONE' : ($row['purok'] ?: 'N/A')) ?></span></td-->
                                        <td><div class="fw-bold text-primary small"><?= htmlspecialchars($row['primary_org_name']) ?></div></td>
                                        <td>
                                            <ul class="list-unstyled mb-0 small">
                                                <?php 
                                                    $orgs = explode('| ', $row['current_orgs']);
                                                    foreach($orgs as $org) {
                                                        if(trim($org)) {
                                                            $display_org = htmlspecialchars($org);
                                                            if (strpos($org, '[PRIMARY]') !== false) {
                                                                $display_org = str_replace('[PRIMARY]', '<span class="badge bg-primary ms-1" style="font-size: 0.6rem;">PRIMARY</span>', $display_org);
                                                                echo "<li>• <span class='fw-bold'>$display_org</span></li>";
                                                            } else {
                                                                echo "<li>• $display_org</li>";
                                                            }
                                                        }
                                                    }
                                                ?>
                                            </ul>
                                        </td>
                                        <td class="text-end actions-column px-4">
                                            <div class="d-flex justify-content-end gap-1">
                                                <?php if ($can_edit_member): ?>
                                                    <a class="btn btn-sm btn-outline-primary" href="memberForm.php?id=<?= $row['id'] ?>" title="Edit Member">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                <?php endif; ?>
                                                <a class="btn btn-sm btn-outline-info" href="printForm.php?id=<?= $row['id'] ?>" target="_blank" title="Print Profile">
                                                    <i class="bi bi-printer"></i>
                                                </a>
                                                <?php if ($can_delete_restore): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="confirmDeleteMember(<?= $row['id'] ?>, '<?= addslashes($row['first_name'] . ' ' . $row['last_name']) ?>', <?= $row['is_sample'] ?>)" title="Delete Member">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="7" class="text-center py-5 text-muted">No members found matching the criteria.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination UI -->
                <?php if ($total_pages > 1): ?>
                    <nav class="d-print-none mt-4">
                        <ul class="pagination justify-content-center shadow-sm rounded-pill overflow-hidden">
                            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                                <a class="page-link border-0" href="<?= get_paging_url($page - 1) ?>" aria-label="Previous">
                                    <span aria-hidden="true">&laquo;</span>
                                </a>
                            </li>
                            <?php 
                                // Show a range of pages for large datasets
                                $start_loop = max(1, $page - 2);
                                $end_loop = min($total_pages, $page + 2);
                                for ($i = $start_loop; $i <= $end_loop; $i++): 
                            ?>
                                <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                                    <a class="page-link border-0" href="<?= get_paging_url($i) ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                                <a class="page-link border-0" href="<?= get_paging_url($page + 1) ?>" aria-label="Next">
                                    <span aria-hidden="true">&raquo;</span>
                                </a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
                
                <p class="text-muted small text-center d-print-none mt-2">
                    Showing <?= $result->num_rows ?> of <?= $total_members ?> members
                </p>
            </div>
        </div>
    </div>
            </div>
        </div>
    </div>

    <!-- Delete Member Modal -->
    <div class="modal fade" id="deleteMemberModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-trash-fill"></i> Delete Member</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center py-4">
                    <p class="mb-0">Are you sure you want to delete</p>
                    <h4 class="fw-bold my-2" id="deleteMemberName"></h4>
                    <p class="text-muted small">This will move the profile to the trash bin.</p>
                    <input type="hidden" name="delete_member" value="1">
                    <input type="hidden" name="member_id" id="delete_member_id">
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger px-4">Confirm Delete</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Protected Member Modal -->
    <div class="modal fade" id="protectedMemberModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 1.25rem;">
                <div class="modal-header bg-warning text-dark border-0 py-3">
                    <h5 class="modal-title fw-bold"><i class="bi bi-shield-lock-fill me-2"></i> System Protected Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body py-5 px-5 text-center">
                    <div class="display-1 text-warning mb-4 opacity-25"><i class="bi bi-person-fill-lock"></i></div>
                    <h3 class="fw-bold mb-3">Action Restricted</h3>
                    <p class="fs-5 mb-0">This member is part of the <strong>System Sample Data</strong> and cannot be archived or deleted. It is required to maintain the demonstration environment.</p>
                </div>
                <div class="modal-footer border-0 pb-4 px-5 justify-content-center">
                    <button type="button" class="btn btn-warning rounded-pill px-5 fw-bold shadow-sm" data-bs-dismiss="modal">I Understand</button>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const shell = document.querySelector('.app-shell');
        const toggle = document.getElementById('sidebarToggle');
        if (shell && toggle) {
            toggle.addEventListener('click', () => shell.classList.toggle('sidebar-hidden'));
        }

        const deleteMemberModal = new bootstrap.Modal(document.getElementById('deleteMemberModal'));
        const protectedMemberModal = new bootstrap.Modal(document.getElementById('protectedMemberModal'));

        function confirmDeleteMember(id, name, isSample = 0) {
            if (isSample == 1) {
                protectedMemberModal.show();
                return;
            }
            document.getElementById('delete_member_id').value = id;
            document.getElementById('deleteMemberName').innerText = name;
            deleteMemberModal.show();
        }
    </script>
</body>
</html>
