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

$message = '';

// Handle Create/Update/Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $message = "<div class='alert alert-danger'>Security token mismatch. Please try again.</div>";
    } else {
        if (isset($_POST['save_organization'])) {
        $org_id = (int) ($_POST['org_id'] ?? 0);
        $name = strtoupper(trim($_POST['organization_name'] ?? ''));
        $parent_id = ($_POST['parent_id'] !== '') ? (int) $_POST['parent_id'] : null;

        if ($name !== '') {
            if ($org_id > 0) {
                $stmt = $conn->prepare("UPDATE organizations SET organization_name = ?, parent_id = ? WHERE id = ?");
                $stmt->bind_param("sii", $name, $parent_id, $org_id);
                if ($stmt->execute()) {
                    log_transaction($conn, $_SESSION['user_id'], 'UPDATE', 'ORGANIZATIONS', $org_id, "Updated organization $name");
                    $message = "<div class='alert alert-success'>Organization updated.</div>";
                }
            } else {
                $stmt = $conn->prepare("INSERT INTO organizations (organization_name, parent_id, membership_type) VALUES (?, ?, 'current')");
                $stmt->bind_param("si", $name, $parent_id);
                if ($stmt->execute()) {
                    log_transaction($conn, $_SESSION['user_id'], 'CREATE', 'ORGANIZATIONS', $conn->insert_id, "Created organization $name");
                    $message = "<div class='alert alert-success'>Organization added.</div>";
                }
            }
        }
    }
    
    if (isset($_POST['delete_org'])) {
        $org_id = (int) ($_POST['org_id'] ?? 0);
        if ($org_id > 0) {
            $check_sample = $conn->query("SELECT is_sample FROM organizations WHERE id = $org_id");
            $org_data = $check_sample->fetch_assoc();
            
            if ($org_data && (int)$org_data['is_sample'] === 1) {
                $message = "<div class='alert alert-warning fw-bold'><i class='bi bi-exclamation-triangle-fill me-2'></i> Cannot archive this organization. Sample data cannot be deleted as it is needed for demonstration purposes.</div>";
            } else {
                $conn->query("UPDATE organizations SET is_deleted = 1, deleted_at = NOW() WHERE id = $org_id");
                log_transaction($conn, $_SESSION['user_id'], 'DELETE', 'ORGANIZATIONS', $org_id, "Deleted organization ID $org_id");
                $message = "<div class='alert alert-danger'>Organization moved to archive.</div>";
            }
        }
    }
}
}

// Fetch Commissions globally for modal selects (unfiltered)
$all_mains = [];
$res_mains = $conn->query("SELECT * FROM organizations WHERE is_deleted = 0 AND parent_id IS NULL AND membership_type = 'current' ORDER BY organization_name ASC");
while ($row = $res_mains->fetch_assoc()) {
    $all_mains[] = $row;
}

$view_id = (int)($_GET['id'] ?? 0);
$view_mode = ($view_id > 0) ? 'detail' : 'home';

// Home View Parameters
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 12;
$offset = ($page - 1) * $limit;

if ($view_mode === 'detail') {
    // ... (logic remains same for detail mode)
    $main_org_res = $conn->query("SELECT * FROM organizations WHERE id = $view_id AND is_deleted = 0 AND parent_id IS NULL");
    $main_org = $main_org_res->fetch_assoc();
    if (!$main_org) { header("Location: organizations.php"); exit; }

    // Ministries/Organizations
    $subs_res = $conn->query("SELECT * FROM organizations WHERE parent_id = $view_id AND is_deleted = 0 ORDER BY organization_name ASC");
    $subs = [];
    while ($s = $subs_res->fetch_assoc()) {
        $sid = $s['id'];
        $cnt_res = $conn->query("SELECT COUNT(*) as c FROM member_organizations mo JOIN members m ON mo.member_id = m.id WHERE mo.organization_id = $sid AND mo.is_primary = 1 AND m.is_deleted = 0");
        $s['member_count'] = $cnt_res->fetch_assoc()['c'];
        
        $names_res = $conn->query("SELECT m.id, m.first_name, m.last_name, m.is_sample FROM members m JOIN member_organizations mo ON m.id = mo.member_id WHERE mo.organization_id = $sid AND mo.is_primary = 1 AND m.is_deleted = 0 ORDER BY m.last_name ASC");
        $s['members'] = [];
        while($n = $names_res->fetch_assoc()) $s['members'][] = $n;
        
        $subs[] = $s;
    }

    // Ungrouped Members
    $ungrouped_res = $conn->query("SELECT m.* FROM members m JOIN member_organizations mo ON m.id = mo.member_id WHERE mo.organization_id = $view_id AND mo.is_primary = 1 AND m.is_deleted = 0 ORDER BY m.last_name ASC");
    $ungrouped_members = [];
    while ($m = $ungrouped_res->fetch_assoc()) $ungrouped_members[] = $m;

    // Full Roster
    $roster_res = $conn->query("
        SELECT m.*, o.organization_name 
        FROM members m 
        JOIN member_organizations mo ON m.id = mo.member_id 
        JOIN organizations o ON mo.organization_id = o.id 
        WHERE (mo.organization_id = $view_id OR o.parent_id = $view_id) 
          AND mo.is_primary = 1 
          AND m.is_deleted = 0 
        ORDER BY m.last_name ASC
    ");
    $roster_members = [];
    while ($m = $roster_res->fetch_assoc()) $roster_members[] = $m;

} else {
    // HOME LEVEL: Grid of Commissions with Search and Paging
    $search_sql = "is_deleted = 0 AND parent_id IS NULL AND membership_type = 'current'";
    $params = [];
    $types = "";
    
    if ($q !== '') {
        $search_sql .= " AND organization_name LIKE ?";
        $params[] = "%$q%";
        $types .= "s";
    }

    // Total Count
    $count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM organizations WHERE $search_sql");
    if ($q !== '') $count_stmt->bind_param($types, ...$params);
    $count_stmt->execute();
    $total_commissions = $count_stmt->get_result()->fetch_assoc()['total'];
    $total_pages = ceil($total_commissions / $limit);

    // Fetch Page
    $comm_sql = "SELECT * FROM organizations WHERE $search_sql ORDER BY organization_name ASC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($comm_sql);
    if ($q !== '') {
        $p = array_merge($params, [$limit, $offset]);
        $stmt->bind_param($types . "ii", ...$p);
    } else {
        $stmt->bind_param("ii", $limit, $offset);
    }
    $stmt->execute();
    $page_mains = $stmt->get_result();

    $commissions = [];
    while ($c = $page_mains->fetch_assoc()) {
        $c_id = $c['id'];
        $cnt_res = $conn->query("
            SELECT COUNT(DISTINCT m.id) as c 
            FROM members m 
            JOIN member_organizations mo ON m.id = mo.member_id 
            JOIN organizations o ON mo.organization_id = o.id 
            WHERE (mo.organization_id = $c_id OR o.parent_id = $c_id) 
              AND mo.is_primary = 1 
              AND m.is_deleted = 0
        ");
        $c['total_members'] = $cnt_res->fetch_assoc()['c'];
        
        $sub_cnt_res = $conn->query("SELECT COUNT(*) as c FROM organizations WHERE parent_id = $c_id AND is_deleted = 0");
        $c['sub_count'] = $sub_cnt_res->fetch_assoc()['c'];

        // Fetch actual ministries for immediate display
        $c['subs'] = [];
        $subs_list_res = $conn->query("SELECT id, organization_name, is_sample FROM organizations WHERE parent_id = $c_id AND is_deleted = 0 ORDER BY organization_name ASC");
        while($s = $subs_list_res->fetch_assoc()) {
            $c['subs'][] = $s;
        }
        
        $commissions[] = $c;
    }
}

// Pagination URL helper
function get_paging_url($p) {
    $params = $_GET;
    $params['page'] = $p;
    return 'organizations.php?' . http_build_query($params);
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
    <title>Manage Commissions | <?= SITE_NAME ?></title>
    <style>
        body { background-color: var(--bs-body-bg); color: var(--bs-body-color); font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        
        :root {
            --indigo-600: #4f46e5;
            --indigo-700: #4338ca;
            --indigo-50: #eef2ff;
            --slate-50: #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-300: #cbd5e1;
            --slate-500: #64748b;
            --slate-700: #334155;
            --slate-800: #1e293b;
            --slate-900: #0f172a;
            --radius-large: 2rem; /* 32px */
            --radius-medium: 1.25rem; /* 20px */
        }

        .app-shell { background-color: var(--bs-body-bg); }

        /* Home Level Grid Cards */
        .card-commission { 
            border-radius: var(--radius-large); 
            border: 1px solid var(--bs-border-color); 
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); 
            background-color: var(--bs-card-bg); 
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            cursor: pointer;
            height: 100%;
            position: relative;
            overflow: hidden;
        }
        .card-commission:hover { 
            transform: translateY(-8px); 
            box-shadow: 0 20px 25px -5px rgba(79, 70, 229, 0.1), 0 10px 10px -5px rgba(79, 70, 229, 0.04); 
        }
        .card-commission .icon-circle { 
            width: 56px; height: 56px; 
            border-radius: 1rem; 
            background-color: var(--indigo-50); 
            color: var(--indigo-600); 
            display: flex; align-items: center; justify-content: center; 
            font-size: 24px; 
            margin-bottom: 1.5rem;
        }

        /* Detail Level Styles */
        .breadcrumb-item + .breadcrumb-item::before { content: "›"; color: var(--slate-300); font-size: 1.2rem; line-height: 1; vertical-align: middle; }
        .breadcrumb-link { text-decoration: none; color: var(--slate-500); font-weight: 500; transition: color 0.2s; }
        .breadcrumb-link:hover { color: var(--indigo-600); }

        .nav-tabs { border-bottom: 2px solid var(--slate-200); gap: 1rem; }
        .nav-tabs .nav-link { 
            border: none; 
            color: var(--slate-500); 
            font-weight: 700; 
            padding: 1rem 0.5rem; 
            margin-bottom: -2px;
            transition: all 0.2s;
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 0.025em;
        }
        .nav-tabs .nav-link.active { 
            color: var(--indigo-600); 
            border-bottom: 3px solid var(--indigo-600); 
            background: transparent; 
        }

        /* Ungrouped Members Highlight */
        .card-ungrouped { 
            border-radius: var(--radius-large); 
            background: linear-gradient(135deg, var(--slate-800) 0%, var(--slate-900) 100%); 
            color: #ffffff; 
            border: none; 
            padding: 2.5rem !important;
        }
        
        .card-ministry { 
            border-radius: var(--radius-medium); 
            border: 1px solid var(--bs-border-color); 
            background-color: var(--bs-card-bg); 
            transition: all 0.2s;
        }
        .card-ministry:hover { border-color: var(--indigo-600); background-color: var(--bs-tertiary-bg); }

        .member-link { text-decoration: none; color: inherit; font-weight: 500; transition: color 0.2s; }
        .member-link:hover { color: var(--indigo-600); }

        .x-small { font-size: 0.62rem; line-height: 1.1; display: block; overflow-wrap: break-word; }

        @media print {
            @page { size: A4 landscape; margin: 0.5in; }
            body { background: white !important; font-size: 11px; }
            .app-sidebar, header, .btn-primary, .dropdown, .nav-tabs, #sidebarToggle, .breadcrumb {
                display: none !important;
            }
            .app-shell { display: block !important; height: auto !important; }
            .flex-grow-1 { width: 100% !important; padding: 0 !important; overflow: visible !important; height: auto !important; }
            .p-4, .p-md-5 { padding: 0 !important; }
            .card { border: 1px solid #dee2e6 !important; box-shadow: none !important; break-inside: avoid; }
            .tab-content > .tab-pane { display: block !important; opacity: 1 !important; }
            .card-ungrouped { background: #f8fafc !important; color: black !important; border: 1px solid #000 !important; }
            .card-ungrouped * { color: black !important; }
        }
    </style>
</head>
<body>
    <div class="d-flex vh-100 app-shell">
        <?php include 'sidebar.php'; ?>

        <div class="flex-grow-1 d-flex flex-column overflow-auto">
            <header class="p-3 border-bottom shadow-sm bg-body sticky-top d-flex justify-content-between align-items-center">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
            </header>

            <div class="p-4 p-md-5">
                <?= $message ?>

                <?php if ($view_mode === 'home'): ?>
                <!-- HOME LEVEL: Grid of Commissions -->
                <div class="mb-4">
                    <div class="row align-items-center g-3">
                        <div class="col-md-6">
                            <h1 class="fw-bold mb-1" style="color: var(--indigo-600);">Commissions</h1>
                            <p class="text-muted mb-0 fs-5">A list of all commissions and their organizations.</p>
                        </div>
                        <div class="col-md-6">
                            <form method="GET" class="mb-3">
                                <div class="input-group shadow-sm rounded-pill overflow-hidden border-2">
                                    <span class="input-group-text bg-white border-0 ps-3 text-muted"><i class="bi bi-search"></i></span>
                                    <input type="text" name="q" class="form-control border-0 ps-2" placeholder="Search Commission..." value="<?= htmlspecialchars($q) ?>">
                                    <button type="submit" class="btn btn-dark px-4 fw-bold">Find</button>
                                </div>
                            </form>
                            <div class="text-md-end">
                                <button class="btn btn-primary rounded-pill px-4 shadow d-inline-flex align-items-center gap-2 fw-bold" type="button" onclick="openChoiceModal()">
                                    <i class="bi bi-plus-lg"></i> Add New Commission/Group
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($q !== ''): ?>
                    <div class="mb-4 d-flex align-items-center gap-2">
                        <span class="badge bg-indigo-50 text-indigo px-3 py-2 rounded-pill border">
                            <i class="bi bi-filter-circle me-1"></i> Searching for: "<?= htmlspecialchars($q) ?>"
                        </span>
                        <a href="organizations.php" class="text-muted small fw-bold text-decoration-none">Clear Results</a>
                    </div>
                <?php endif; ?>

                <div class="row g-4">
                    <?php if (empty($commissions)): ?>
                        <div class="col-12 text-center py-5">
                            <div class="display-1 text-muted opacity-10"><i class="bi bi-search"></i></div>
                            <h4 class="fw-bold text-muted mt-3">No commissions found.</h4>
                            <p class="text-muted">Try a different search term or check if it's archived.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($commissions as $c): ?>
                        <div class="col-md-6 col-lg-4">
                            <!-- (Existing card content remains same) -->
                            <div class="card-commission p-4" onclick="if(!event.target.closest('.dropdown')) { window.location='organizations.php?id=<?= $c['id'] ?>'; }">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="icon-box-wrapper position-relative">
                                        <div class="icon-circle shadow-sm"><i class="bi bi-diagram-3-fill"></i></div>
                                    </div>
                                    <div class="dropdown">
                                        <button class="btn btn-light btn-sm rounded-pill px-3 fw-bold border" type="button" data-bs-toggle="dropdown" onclick="event.stopPropagation();">
                                            Options
                                        </button>
                                        <ul class="dropdown-menu shadow-lg border-0 rounded-4">
                                            <li><button class="dropdown-item py-2" onclick='event.stopPropagation(); openOrgModal(<?= json_encode($c) ?>)'><i class="bi bi-pencil me-2"></i>Rename Commission</button></li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li><button class="dropdown-item text-danger py-2" onclick='event.stopPropagation(); confirmDelete(<?= $c['id'] ?>, "<?= addslashes($c['organization_name']) ?>", <?= $c['is_sample'] ?>)'><i class="bi bi-trash me-2"></i>Move to Archive</button></li>
                                        </ul>
                                    </div>
                                </div>
                                <h5 class="fw-bold mt-2 text-uppercase mb-4" style="font-size: 1.1rem; letter-spacing: 0.025em;">
                                    <?= htmlspecialchars($c['organization_name']) ?>
                                    <?php if (isset($c['is_sample']) && $c['is_sample'] == 1): ?>
                                        <span class="text-danger ms-1" title="Sample Data" style="cursor: help;">*</span>
                                    <?php endif; ?>
                                </h5>
                                
                                <div class="row g-0 pt-3 border-top mt-auto align-items-center">
                                    <div class="col-5 border-end text-center">
                                        <div class="fw-bold fs-4 text-primary"><?= $c['total_members'] ?></div>
                                        <div class="x-small text-muted text-uppercase fw-bold">People</div>
                                    </div>
                                    <div class="col-7 ps-3">
                                        <div class="fw-bold fs-4"><?= $c['sub_count'] ?></div>
                                        <div class="x-small text-muted text-uppercase fw-bold">Ministries / Orgs</div>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end align-items-center mt-4 pt-2">
                                    <div class="text-muted"><i class="bi bi-chevron-right fs-5"></i></div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Pagination UI -->
                <?php if ($total_pages > 1): ?>
                    <nav class="mt-5">
                        <ul class="pagination justify-content-center">
                            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                                <a class="page-link border-0 shadow-sm rounded-pill px-3 mx-1" href="<?= get_paging_url($page - 1) ?>">Previous</a>
                            </li>
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                                    <a class="page-link border-0 shadow-sm rounded-circle px-3 mx-1" href="<?= get_paging_url($i) ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                                <a class="page-link border-0 shadow-sm rounded-pill px-3 mx-1" href="<?= get_paging_url($page + 1) ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>

                <?php else: ?>
                    
                <div class="row align-items-center mb-5 pb-2">
                    <div class="col">
                        <div class="d-flex align-items-center gap-3 mb-1">
                            <h1 class="fw-bold mb-0 text-uppercase" style="color: var(--indigo-600);">
                                <?= htmlspecialchars($main_org['organization_name']) ?>
                                <?php if (isset($main_org['is_sample']) && $main_org['is_sample'] == 1): ?>
                                    <span class="text-danger ms-1" title="Sample Data" style="cursor: help; font-size: 1.5rem;">*</span>
                                <?php endif; ?>
                            </h1>
                            <button class="btn btn-outline-secondary btn-sm rounded-pill px-3 shadow-sm fw-bold border" onclick='openOrgModal(<?= json_encode($main_org) ?>)'>
                                <i class="bi bi-pencil me-1"></i> Rename
                            </button>
                        </div>
                        <p class="text-muted mb-0 fs-5">Manage the ministries/organizations and people in this group.</p>
                    </div>
                    <div class="col-auto d-flex gap-2">
                        <a href="officers.php?org_id=<?= $main_org['id'] ?>" class="btn btn-dark rounded-pill px-4 py-2 shadow d-flex align-items-center gap-2 fw-bold">
                            <i class="bi bi-sort-numeric-down"></i> Fix Hierarchy
                        </a>
                        <button class="btn btn-primary rounded-pill px-4 py-2 shadow d-flex align-items-center gap-2 fw-bold" onclick="startAddSub(<?= $main_org['id'] ?>)">
                            <i class="bi bi-plus-lg"></i> Add Ministry/Organization
                        </button>
                    </div>
                </div>

                <ul class="nav nav-tabs mb-5" id="orgTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="structure-tab" data-bs-toggle="tab" data-bs-target="#structure" type="button" role="tab">Ministries / Orgs</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="roster-tab" data-bs-toggle="tab" data-bs-target="#roster" type="button" role="tab">Roster (<?= count($roster_members) ?>)</button>
                    </li>
                </ul>

                <div class="tab-content" id="orgTabsContent">
                    <!-- STRUCTURE TAB -->
                    <div class="tab-pane fade show active" id="structure" role="tabpanel">
                        
                        <!-- UNGROUPED HIGHLIGHT CARD -->
                        <div class="card card-ungrouped mb-5 shadow-lg position-relative overflow-hidden">
                            <div class="row align-items-center position-relative z-1">
                                <div class="col-md-7">
                                    <h2 class="fw-bold text-white mb-1">Members without a specific Ministry/Organization</h2>
                                    <p class="mb-0 text-white-50">These people belong to the commission but haven't joined a specific ministry/organization yet.</p>
                                </div>
                                <div class="col-md-5 text-md-end mt-4 mt-md-0">
                                    <div class="d-flex flex-column align-items-md-end">
                                        <div class="display-3 fw-bold text-white mb-2 pe-md-4"><?= count($ungrouped_members) ?></div>
                                        <button class="btn btn-light rounded-pill px-4 py-2 fw-bold shadow-sm" type="button" data-bs-toggle="modal" data-bs-target="#ungroupedModal">
                                            View This List
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- GRID -->
                        <div class="mb-4">
                            <h4 class="fw-bold text-uppercase" style="letter-spacing: 0.05em; color: var(--indigo-600);">Underlying Ministries/Organizations</h4>
                            <hr class="w-25 border-primary border-3 opacity-100">
                        </div>

                        <?php if (empty($subs)): ?>
                            <div class="text-center py-5 text-muted bg-body rounded-4 border">
                                <i class="bi bi-diagram-3 opacity-10" style="font-size: 6rem;"></i>
                                <h4 class="mt-3 fw-bold">No ministries/organizations listed</h4>
                                <p>You haven't added any specific ministries/organizations under this commission yet.</p>
                                <button class="btn btn-primary rounded-pill mt-2 px-4" onclick="startAddSub(<?= $main_org['id'] ?>)">Add First Ministry/Organization</button>
                            </div>
                        <?php else: ?>
                            <div class="row g-4">
                                <?php foreach ($subs as $sub): ?>
                                <div class="col-md-6 col-lg-4">
                                    <div class="card-ministry p-4 h-100 d-flex flex-column shadow-sm">
                                        <div class="d-flex justify-content-between align-items-start mb-4">
                                            <h5 class="fw-bold text-uppercase mb-0 me-2" style="line-height: 1.3;">
                                                <?= htmlspecialchars($sub['organization_name']) ?>
                                                <?php if (isset($sub['is_sample']) && $sub['is_sample'] == 1): ?>
                                                    <span class="text-danger ms-1" title="Sample Data" style="cursor: help;">*</span>
                                                <?php endif; ?>
                                            </h5>
                                            <div class="dropdown">
                                                <button class="btn btn-light btn-sm rounded-circle border shadow-sm" type="button" data-bs-toggle="dropdown">
                                                    <i class="bi bi-three-dots"></i>
                                                </button>
                                                <ul class="dropdown-menu shadow-lg border-0 rounded-3">
                                                    <li><button class="dropdown-item py-2" onclick='openOrgModal(<?= json_encode($sub) ?>)'><i class="bi bi-pencil me-2"></i>Rename</button></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><button class="dropdown-item text-danger py-2" onclick='confirmDelete(<?= $sub['id'] ?>, "<?= addslashes($sub['organization_name']) ?>", <?= $sub['is_sample'] ?>)'><i class="bi bi-trash me-2"></i>Remove</button></li>
                                                </ul>
                                            </div>
                                        </div>
                                        <div class="mt-auto d-flex align-items-center justify-content-between pt-3 border-top">
                                            <div class="fw-bold text-primary">
                                                <span class="fs-4"><?= $sub['member_count'] ?></span>
                                                <span class="x-small text-muted text-uppercase">Members</span>
                                            </div>
                                            <div class="d-flex gap-1">
                                                <a href="officers.php?org_id=<?= $sub['id'] ?>" class="btn btn-outline-dark rounded-pill px-3 py-1 btn-sm fw-bold shadow-sm" title="Reorder Officers">
                                                    <i class="bi bi-sort-numeric-down"></i>
                                                </a>
                                                <button class="btn btn-outline-primary rounded-pill px-3 py-1 btn-sm fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#rosterModal<?= $sub['id'] ?>">See All Names</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                    </div>

                    <!-- ROSTER TAB -->
                    <div class="tab-pane fade" id="roster" role="tabpanel">
                        <div class="card border-0 shadow-sm" style="border-radius: var(--radius-medium);">
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th class="ps-4 py-3">Member Name</th>
                                                <th>Assigned Ministry/Organization</th>
                                                <th class="text-end pe-4">Options</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if(empty($roster_members)): ?>
                                                <tr><td colspan="3" class="text-center py-5 text-muted fs-5">No people have been added to this group yet.</td></tr>
                                            <?php else: ?>
                                                <?php foreach ($roster_members as $m): ?>
                                                <tr>
                                                    <td class="ps-4 fw-bold text-uppercase">
                                                        <?= htmlspecialchars($m['last_name'] . ', ' . $m['first_name']) ?>
                                                        <?php if (isset($m['is_sample']) && $m['is_sample'] == 1): ?>
                                                            <span class="text-danger fw-bold ms-1" title="Sample Data" style="cursor: help;">*</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($m['organization_name'] === $main_org['organization_name']): ?>
                                                            <span class="badge rounded-pill bg-dark text-white px-3">NO MINISTRY / ORG</span>
                                                        <?php else: ?>
                                                            <span class="badge rounded-pill bg-indigo text-white px-3" style="background-color: var(--indigo-600);"><?= htmlspecialchars($m['organization_name']) ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-end pe-4">
                                                        <a href="memberForm.php?id=<?= $m['id'] ?>" class="btn btn-sm btn-light border rounded-pill px-4 fw-bold shadow-sm">View Profile</a>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- UNGROUPED ROSTER MODAL -->
                <div class="modal fade" id="ungroupedModal" tabindex="-1">
                    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-medium);">
                            <div class="modal-header bg-slate-900 text-white border-0 py-3 px-4" style="background-color: var(--slate-900);">
                                <h5 class="modal-title fw-bold"><i class="bi bi-people-fill me-2 text-info"></i> People not in a specific Ministry/Organization</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body p-0">
                                <?php if(empty($ungrouped_members)): ?>
                                    <div class="p-5 text-center text-muted">Everyone here is already part of a ministry/organization.</div>
                                <?php else: ?>
                                    <ul class="list-group list-group-flush bg-transparent">
                                        <?php foreach ($ungrouped_members as $m): ?>
                                        <li class="list-group-item bg-transparent px-4 py-3 d-flex justify-content-between align-items-center">
                                            <div>
                                                <div class="fw-bold text-uppercase">
                                                    <?= htmlspecialchars($m['last_name'] . ', ' . $m['first_name']) ?>
                                                    <?php if (isset($m['is_sample']) && $m['is_sample'] == 1): ?>
                                                        <span class="text-danger fw-bold ms-1" title="Sample Data" style="cursor: help;">*</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <a href="memberForm.php?id=<?= $m['id'] ?>" class="btn btn-sm btn-outline-primary rounded-pill px-4 fw-bold">Edit Profile</a>
                                        </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                            <div class="modal-footer bg-light border-0 py-2">
                                <span class="me-auto text-muted small fw-bold text-uppercase">Total: <?= count($ungrouped_members) ?> People</span>
                                <button type="button" class="btn btn-secondary rounded-pill px-4 btn-sm" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ROSTER MODALS -->
                <?php foreach ($subs as $sub): ?>
                <div class="modal fade" id="rosterModal<?= $sub['id'] ?>" tabindex="-1">
                    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-medium);">
                            <div class="modal-header bg-primary text-white border-0 py-3 px-4">
                                <h5 class="modal-title fw-bold text-uppercase"><i class="bi bi-person-badge me-2 text-white-50"></i> Members of <?= htmlspecialchars($sub['organization_name']) ?></h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body p-0">
                                <?php if(empty($sub['members'])): ?>
                                    <div class="p-5 text-center text-muted">No names have been added to this ministry/organization yet.</div>
                                <?php else: ?>
                                    <ul class="list-group list-group-flush bg-transparent">
                                        <?php foreach ($sub['members'] as $m): ?>
                                        <li class="list-group-item bg-transparent px-4 py-3 d-flex justify-content-between align-items-center">
                                            <div class="fw-bold text-uppercase">
                                                <?= htmlspecialchars($m['last_name'] . ', ' . $m['first_name']) ?>
                                                <?php if (isset($m['is_sample']) && $m['is_sample'] == 1): ?>
                                                    <span class="text-danger fw-bold ms-1" title="Sample Data" style="cursor: help;">*</span>
                                                <?php endif; ?>
                                            </div>
                                            <a href="memberForm.php?id=<?= $m['id'] ?>" class="btn btn-sm btn-outline-primary rounded-pill px-4 fw-bold">Edit Profile</a>
                                        </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                            <div class="modal-footer bg-light border-0 py-2">
                                <span class="me-auto text-muted small fw-bold text-uppercase">Total: <?= count($sub['members']) ?> People</span>
                                <button type="button" class="btn btn-secondary rounded-pill px-4 btn-sm" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Choice Modal (Home Level Only) -->
    <div class="modal fade" id="choiceModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-large);">
                <div class="modal-header border-0 pb-0 pt-5 px-5">
                    <h2 class="fw-bold mx-auto text-center">Setup New Entry</h2>
                    <button type="button" class="btn-close ms-0 position-absolute end-0 top-0 mt-4 me-4" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4 p-md-5">
                    <p class="text-center text-muted mb-4 fs-5">What kind of organizational level would you like to create?</p>
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="card h-100 p-4 text-center border-2 shadow-sm bg-body" style="border-radius: var(--radius-medium); cursor:pointer; transition: all 0.2s;" onclick="startAdd('main')">
                                <div class="display-3 text-primary mb-3"><i class="bi bi-building"></i></div>
                                <h4 class="fw-bold">COMMISSION</h4>
                                <p class="text-muted small mb-0">A high-level parent group (e.g. Commission on Liturgy).</p>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card h-100 p-4 text-center border-2 shadow-sm bg-body" style="border-radius: var(--radius-medium); cursor:pointer; transition: all 0.2s;" onclick="startAdd('sub')">
                                <div class="display-3 text-success mb-3"><i class="bi bi-diagram-3"></i></div>
                                <h4 class="fw-bold">MINISTRY/ORGANIZATION</h4>
                                <p class="text-muted small mb-0">A specific group that belongs to a Commission.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Org Modal (Add/Edit) -->
    <div class="modal fade" id="orgModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-medium);">
                <div class="modal-header bg-primary text-white border-0 py-3">
                    <h5 class="modal-title fw-bold" id="modalTitle">Organization Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <?= csrf_input() ?>
                    <input type="hidden" name="save_organization" value="1">
                    <input type="hidden" name="org_id" id="modal_org_id" value="0">
                    <div class="mb-4">
                        <label class="form-label fw-bold small text-muted text-uppercase">Full Name / Title</label>
                        <input type="text" name="organization_name" id="modal_org_name" class="form-control form-control-lg text-uppercase fw-bold shadow-sm" placeholder="e.g. MINISTRY OF LECTORS" required>
                    </div>
                    <div class="mb-2" id="parentSelectContainer">
                        <label class="form-label fw-bold small text-primary text-uppercase">Belongs To (Commission)</label>
                        <select name="parent_id" id="modal_parent_id" class="form-select form-select-lg border-primary border-opacity-25 bg-primary bg-opacity-10 fw-bold">
                            <option value="">(This is a Commission)</option>
                            <?php foreach ($all_mains as $m): ?>
                                <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['organization_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small mt-2">Selecting a commission helps keep our church records organized.</div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0 py-3">
                    <button type="button" class="btn btn-secondary rounded-pill px-4 fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-5 shadow-sm fw-bold">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Modal (Archive) -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-medium);">
                <div class="modal-header bg-danger text-white border-0 py-3">
                    <h5 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i> Move to Archive</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body py-5 px-5 text-center">
                    <?= csrf_input() ?>
                    <div class="display-1 text-danger mb-4 opacity-25"><i class="bi bi-archive-fill"></i></div>
                    <h3 class="fw-bold mb-3">Hide this Group?</h3>
                    <p class="fs-5 mb-4">Move <strong id="deleteOrgName" class="text-danger"></strong> to the system archive?</p>
                    
                    <div class="bg-danger bg-opacity-10 text-danger p-4 rounded-4 small text-start border border-danger border-opacity-25">
                        <div class="fw-bold mb-2"><i class="bi bi-info-circle-fill me-2"></i> WHAT HAPPENS NEXT?</div>
                        <ul class="mb-0 ps-3">
                            <li>This group will be hidden from the active lists and reports.</li>
                            <li>Everyone's information is safe and won't be deleted.</li>
                            <li>You can find and restore this from the "Archived Records" section later.</li>
                        </ul>
                    </div>
                    
                    <input type="hidden" name="delete_org" value="1">
                    <input type="hidden" name="org_id" id="delete_org_id">
                </div>
                <div class="modal-footer border-0 pb-4 px-5">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-bold border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-5 fw-bold shadow-sm">Confirm Archiving</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Protected Modal (Cannot Delete Sample Data) -->
    <div class="modal fade" id="protectedModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-medium);">
                <div class="modal-header bg-warning text-dark border-0 py-3">
                    <h5 class="modal-title fw-bold"><i class="bi bi-shield-lock-fill me-2"></i> System Protected Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body py-5 px-5 text-center">
                    <div class="display-1 text-warning mb-4 opacity-25"><i class="bi bi-exclamation-octagon-fill"></i></div>
                    <h3 class="fw-bold mb-3">Action Restricted</h3>
                    <p class="fs-5 mb-0">This organization is part of the <strong>System Sample Data</strong> and cannot be archived or deleted. It is required to maintain the demonstration environment.</p>
                </div>
                <div class="modal-footer border-0 pb-4 px-5 justify-content-center">
                    <button type="button" class="btn btn-warning rounded-pill px-5 fw-bold shadow-sm" data-bs-dismiss="modal">I Understand</button>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const choiceModal = new bootstrap.Modal(document.getElementById('choiceModal'));
        const orgModal = new bootstrap.Modal(document.getElementById('orgModal'));
        const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
        const protectedModal = new bootstrap.Modal(document.getElementById('protectedModal'));

        function openChoiceModal() {
            choiceModal.show();
        }

        function startAdd(type) {
            choiceModal.hide();
            document.getElementById('modalTitle').innerText = (type === 'main') ? 'Create Commission' : 'Add Ministry/Organization';
            document.getElementById('modal_org_id').value = 0;
            document.getElementById('modal_org_name').value = '';
            
            const parentContainer = document.getElementById('parentSelectContainer');
            const parentSelect = document.getElementById('modal_parent_id');
            
            if (type === 'main') {
                parentContainer.classList.add('d-none');
                parentSelect.value = '';
            } else {
                parentContainer.classList.remove('d-none');
                parentSelect.value = '';
                parentSelect.required = true;
                parentSelect.style.pointerEvents = 'auto';
                parentSelect.classList.remove('bg-light');
            }
            orgModal.show();
        }

        function startAddSub(parentId) {
            document.getElementById('modalTitle').innerText = 'Add Ministry/Organization';
            document.getElementById('modal_org_id').value = 0;
            document.getElementById('modal_org_name').value = '';
            
            const parentContainer = document.getElementById('parentSelectContainer');
            const parentSelect = document.getElementById('modal_parent_id');
            
            parentContainer.classList.remove('col-12'); // irrelevant
            parentContainer.classList.remove('d-none');
            parentSelect.value = parentId;
            parentSelect.required = true;
            parentSelect.style.pointerEvents = 'none';
            parentSelect.classList.add('bg-light');
            
            orgModal.show();
        }

        function openOrgModal(org = null) {
            if (org) {
                document.getElementById('modalTitle').innerText = 'Edit Organization Details';
                document.getElementById('modal_org_id').value = org.id;
                document.getElementById('modal_org_name').value = org.organization_name;
                
                const parentContainer = document.getElementById('parentSelectContainer');
                const parentSelect = document.getElementById('modal_parent_id');
                
                if (org.parent_id) {
                    parentContainer.classList.remove('d-none');
                    parentSelect.value = org.parent_id;
                    parentSelect.style.pointerEvents = 'auto';
                    parentSelect.classList.remove('bg-light');
                } else {
                    parentContainer.classList.add('d-none');
                    parentSelect.value = '';
                }
                
                orgModal.show();
            }
        }

        function confirmDelete(id, name, isSample = 0) {
            if (isSample == 1) {
                protectedModal.show();
                return;
            }
            document.getElementById('delete_org_id').value = id;
            document.getElementById('deleteOrgName').innerText = name;
            deleteModal.show();
        }

        document.getElementById('sidebarToggle').addEventListener('click', () => {
            document.querySelector('.app-shell').classList.toggle('sidebar-hidden');
        });

        document.getElementById('orgModal').addEventListener('hidden.bs.modal', function () {
            document.getElementById('modal_parent_id').style.pointerEvents = 'auto';
            document.getElementById('modal_parent_id').classList.remove('bg-light');
        });
    </script>
</body>
</html>