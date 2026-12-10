<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'] ?? 'staff';
$can_manage = in_array($user_role, ['head', 'admin', 'superadmin'], true);

if (!$can_manage) {
    header("Location: main.php");
    exit();
}

$message = '';

// Handle Create/Edit Event
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_event'])) {
    $event_id = (int)($_POST['event_id'] ?? 0);
    $event_name = strtoupper(trim($_POST['event_name']));
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'] ?: $_POST['start_date'];
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    $location = strtoupper(trim($_POST['location']));
    $description = trim($_POST['description']);
    $event_type = $_POST['event_type'] ?? 'general';
    $target_org_ids = [];
    foreach (($_POST['target_orgs'] ?? []) as $target_org_id) {
        $target_org_id = (int)$target_org_id;
        if ($target_org_id > 0) {
            $target_org_ids[$target_org_id] = $target_org_id;
        }
    }
    $target_orgs = implode(',', array_values($target_org_ids));

    if ($event_name === '' || $start_date === '' || $location === '' || $description === '') {
        $message = "<div class='alert alert-warning'>Event Name, Start Date, Location, and Description are required.</div>";
    } elseif (!can_manage_event_targets($conn, $target_orgs)) {
        $message = "<div class='alert alert-danger'>You can only create or update events for your assigned commission or organization.</div>";
    } else {
        if ($event_id > 0) {
            $existing_stmt = $conn->prepare("SELECT target_organizations FROM events WHERE id = ? AND is_deleted = 0 LIMIT 1");
            $existing_stmt->bind_param("i", $event_id);
            $existing_stmt->execute();
            $existing_event = $existing_stmt->get_result()->fetch_assoc();

            if (!$existing_event || !can_manage_event_targets($conn, $existing_event['target_organizations'])) {
                $message = "<div class='alert alert-danger'>You are not authorized to update this event.</div>";
            } else {
                $stmt = $conn->prepare("UPDATE events SET event_name = ?, event_date = ?, end_date = ?, start_time = ?, end_time = ?, location = ?, description = ?, event_type = ?, target_organizations = ? WHERE id = ?");
                $stmt->bind_param("sssssssssi", $event_name, $start_date, $end_date, $start_time, $end_time, $location, $description, $event_type, $target_orgs, $event_id);
                if ($stmt->execute()) {
                    $message = "<div class='alert alert-success'>Event updated successfully.</div>";
                    log_transaction($conn, $user_id, 'UPDATE', 'EVENTS', $event_id, "Updated event: $event_name");
                }
            }
        } else {
            $stmt = $conn->prepare("INSERT INTO events (event_name, event_date, end_date, start_time, end_time, location, description, event_type, target_organizations, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssssssi", $event_name, $start_date, $end_date, $start_time, $end_time, $location, $description, $event_type, $target_orgs, $user_id);
            if ($stmt->execute()) {
                $event_id = $conn->insert_id;
                $message = "<div class='alert alert-success'>Event created successfully.</div>";
                log_transaction($conn, $user_id, 'CREATE', 'EVENTS', $event_id, "Created new event: $event_name");
            }
        }
    }
}

// Handle Delete
if (isset($_GET['delete'])) {
    if ($user_role !== 'admin' && $user_role !== 'superadmin') {
        $message = "<div class='alert alert-danger'>Only Administrators can delete events.</div>";
    } else {
        $del_id = (int)$_GET['delete'];
        $check = $conn->query("SELECT id FROM attendance WHERE event_id = $del_id LIMIT 1");
        if ($check->num_rows > 0) {
            $message = "<div class='alert alert-danger'>Cannot delete event with existing attendance records.</div>";
        } else {
            $stmt = $conn->prepare("UPDATE events SET is_deleted = 1 WHERE id = ?");
            $stmt->bind_param("i", $del_id);
            if ($stmt->execute()) {
                $message = "<div class='alert alert-success'>Event archived.</div>";
                log_transaction($conn, $user_id, 'DELETE', 'EVENTS', $del_id, "Archived event ID: $del_id");
            }
        }
    }
}

// Pagination & Filter Logic
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;
$status_filter = $_GET['status'] ?? 'all';

// Build SQL Where Clause
$where_clauses = ["e.is_deleted = 0"];
$sql_status_logic = "";

$accessible_event_org_ids = get_accessible_org_ids($conn);
if ($accessible_event_org_ids !== null) {
    if (empty($accessible_event_org_ids)) {
        $where_clauses[] = "1 = 0";
    } else {
        $event_scope_parts = ["e.target_organizations IS NULL", "e.target_organizations = ''"];
        foreach ($accessible_event_org_ids as $accessible_org_id) {
            $event_scope_parts[] = "FIND_IN_SET(" . (int)$accessible_org_id . ", e.target_organizations)";
        }
        $where_clauses[] = "(" . implode(" OR ", $event_scope_parts) . ")";
    }
}

// Dynamic status conditions in SQL
$upcoming_cond = "(e.event_date > CURRENT_DATE OR (e.event_date = CURRENT_DATE AND e.start_time > CURRENT_TIME))";
$ended_cond = "(COALESCE(e.end_date, e.event_date) < CURRENT_DATE OR (COALESCE(e.end_date, e.event_date) = CURRENT_DATE AND e.end_time < CURRENT_TIME))";
$ongoing_cond = "(NOT $upcoming_cond AND NOT $ended_cond)";

if ($status_filter === 'upcoming') {
    $where_clauses[] = $upcoming_cond;
} elseif ($status_filter === 'ended') {
    $where_clauses[] = $ended_cond;
} elseif ($status_filter === 'ongoing') {
    $where_clauses[] = $ongoing_cond;
}

$where_sql = implode(" AND ", $where_clauses);

// Fetch Total Events for Count with Filter
$total_stmt = $conn->prepare("SELECT COUNT(*) as total FROM events e WHERE $where_sql");
$total_stmt->execute();
$total_events = $total_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_events / $limit);

// Fetch Events with Pagination and Filter
$query = "SELECT e.*, 
          (SELECT COUNT(id) FROM attendance WHERE event_id = e.id) as attendance_count,
          CASE 
            WHEN $upcoming_cond THEN 'upcoming'
            WHEN $ended_cond THEN 'ended'
            ELSE 'ongoing'
          END as calc_status
          FROM events e 
          WHERE $where_sql
          ORDER BY e.event_date DESC, e.start_time DESC
          LIMIT ? OFFSET ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();

function get_event_status_label($calc_status) {
    if ($calc_status === 'upcoming') return '<span class="badge bg-info">UPCOMING</span>';
    if ($calc_status === 'ended') return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">ENDED</span>';
    return '<span class="badge bg-success">ONGOING</span>';
}

function get_status_url($status) {
    $params = $_GET;
    $params['status'] = $status;
    $params['page'] = 1; // Reset to page 1 on filter change
    return 'events.php?' . http_build_query($params);
}

// Fetch organizations hierarchically for the modal
$org_res = $conn->query("SELECT id, organization_name, parent_id FROM organizations WHERE is_active = 1 AND is_deleted = 0 AND membership_type = 'current' ORDER BY parent_id ASC, organization_name ASC");
$org_rows = [];
$org_lookup = [];
while ($o = $org_res->fetch_assoc()) {
    $o['id'] = (int)$o['id'];
    $o['parent_id'] = $o['parent_id'] === null ? null : (int)$o['parent_id'];
    $org_rows[] = $o;
    $org_lookup[$o['id']] = $o;
}

$commissions = [];
$ministries = [];
$allowed_event_org_map = $accessible_event_org_ids === null ? null : array_flip($accessible_event_org_ids);
foreach ($org_rows as $o) {
    $is_allowed_org = $allowed_event_org_map === null || isset($allowed_event_org_map[$o['id']]);
    if (!$is_allowed_org && $o['parent_id'] !== null) {
        continue;
    }

    if ($o['parent_id'] === null) {
        if ($is_allowed_org) {
            $commissions[$o['id']] = $o;
        }
    } else {
        if (!isset($commissions[$o['parent_id']]) && isset($org_lookup[$o['parent_id']])) {
            $commissions[$o['parent_id']] = $org_lookup[$o['parent_id']];
        }
        $ministries[$o['parent_id']][] = $o;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Events | <?= SITE_NAME ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="img/favicon-16x16.png">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <style>
        :root { --phc-primary: #0d6efd; --phc-secondary: #6c757d; }
        body { background-color: #f8fafc; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        .app-shell { display: flex; min-height: 100vh; }
        .app-main { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .card { border: none; border-radius: 12px; }
        .btn-phc-primary { background-color: var(--phc-primary); color: white; border-radius: 8px; }
        .btn-phc-primary:hover { background-color: #0b5ed7; color: white; }
        .cursor-pointer { cursor: pointer; }
    </style>
</head>
<body>
    <div class="app-shell">
        <?php include 'sidebar.php'; ?>
        
        <main class="app-main">
            <header class="p-3 border-bottom shadow-sm bg-white sticky-top d-flex justify-content-between align-items-center">
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                        <i class="bi bi-list"></i> Menu
                    </button>
                    <a href="attendance_choice.php" class="btn btn-outline-secondary d-flex align-items-center gap-2">
                        <i class="bi bi-arrow-left"></i> Back
                    </a>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-primary d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#eventModal" onclick="resetForm()">
                        <i class="bi bi-plus-lg"></i> Create New Event
                    </button>
                </div>
            </header>

            <div class="p-4 container">
                <?= $message ?>
                
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="fw-bold d-flex align-items-center gap-2">
                        <i class="bi bi-calendar-event-fill"></i>
                        Events Management
                    </h2>
                    <div class="input-group" style="max-width: 300px;">
                        <span class="input-group-text bg-white border-end-0 rounded-start-pill"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" class="form-control border-start-0 rounded-end-pill shadow-sm" id="eventSearch" placeholder="Search events...">
                    </div>
                </div>

                <ul class="nav nav-pills mb-4 gap-2" id="eventTabs">
                    <li class="nav-item">
                        <a class="nav-link <?= $status_filter === 'all' ? 'active' : '' ?> rounded-pill px-4 fw-bold shadow-sm" href="<?= get_status_url('all') ?>">ALL</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $status_filter === 'ongoing' ? 'active' : '' ?> rounded-pill px-4 fw-bold shadow-sm" href="<?= get_status_url('ongoing') ?>">ONGOING</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $status_filter === 'upcoming' ? 'active' : '' ?> rounded-pill px-4 fw-bold shadow-sm" href="<?= get_status_url('upcoming') ?>">UPCOMING</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $status_filter === 'ended' ? 'active' : '' ?> rounded-pill px-4 fw-bold shadow-sm" href="<?= get_status_url('ended') ?>">ENDED</a>
                    </li>
                </ul>

                <div class="card shadow-sm">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Event Name</th>
                                    <th>Schedule</th>
                                    <th>Type</th>
                                    <th>Location</th>
                                    <th>Status</th>
                                    <th>Attendance</th>
                                    <th class="text-end px-4 actions-column">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($result->num_rows > 0): ?>
                                    <?php while ($row = $result->fetch_assoc()): ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold text-uppercase d-flex align-items-center gap-2">
                                                    <?= htmlspecialchars($row['event_name']) ?>
                                                    <i class="bi bi-question-circle text-muted cursor-pointer" 
                                                       title="View Target Organizations"
                                                       onclick='showTargetOrgs(<?= htmlspecialchars(json_encode($row['target_organizations'])) ?>, <?= htmlspecialchars(json_encode($row['event_name'])) ?>)'></i>
                                                </div>
                                                <div class="small text-muted text-truncate" style="max-width: 400px;"><?= htmlspecialchars($row['description']) ?></div>
                                            </td>
                                            <td class="small">
                                                <div class="fw-bold text-primary">
                                                    <?= date('M d, Y', strtotime($row['event_date'])) ?>
                                                    <?php if ($row['end_date'] && $row['end_date'] !== $row['event_date']): ?>
                                                        - <?= date('M d, Y', strtotime($row['end_date'])) ?>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-muted">
                                                    <?= date('h:i A', strtotime($row['start_time'])) ?> - <?= date('h:i A', strtotime($row['end_time'])) ?>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge border text-dark bg-light"><?= strtoupper($row['event_type']) ?></span>
                                            </td>
                                            <td><?= htmlspecialchars($row['location'] ?: 'N/A') ?></td>
                                            <td><?= get_event_status_label($row['calc_status']) ?></td>
                                            <td>
                                                <span class="badge bg-info text-dark shadow-sm"><?= $row['attendance_count'] ?> checked-in</span>
                                            </td>
                                            <td class="text-end px-4 actions-column">
                                                <div class="d-flex justify-content-end gap-1">
                                                    <a href="attendance_list.php?event_id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary" title="Update Attendance">
                                                        <i class="bi bi-pencil"></i>
                                                    </a>
                                                    <a href="printAttendancePreview.php?event_id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Print List" target="_blank">
                                                        <i class="bi bi-printer"></i>
                                                    </a>
                                                    <?php if ($user_role === 'admin' || $user_role === 'superadmin'): ?>
                                                    <a href="javascript:void(0)" class="btn btn-sm btn-outline-danger" 
                                                       onclick="confirmDelete(<?= $row['id'] ?>)" title="Delete">
                                                        <i class="bi bi-trash"></i>
                                                    </a>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-5 text-muted">No events found matching the criteria.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav class="mt-4">
                    <ul class="pagination justify-content-center shadow-sm rounded-pill overflow-hidden">
                        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link border-0" href="<?= get_status_url($status_filter) ?>&page=<?= $page - 1 ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                                <a class="page-link border-0" href="<?= get_status_url($status_filter) ?>&page=<?= $i ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                            <a class="page-link border-0" href="<?= get_status_url($status_filter) ?>&page=<?= $page + 1 ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- Info Modal -->
    <div class="modal fade" id="infoModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold" id="infoModalTitle">Target Organizations</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-4" id="infoModalBody">
                    <!-- Organizations will be listed here -->
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
                <div class="modal-body">
                    <div class="display-1 text-danger mb-3"><i class="bi bi-trash3-fill"></i></div>
                    <h3 class="fw-bold mb-1">Delete Event?</h3>
                    <p class="text-muted mb-4">Are you sure you want to archive this event? This action cannot be undone if there are existing attendance records.</p>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Cancel</button>
                        <a href="#" id="confirmDeleteBtn" class="btn btn-danger w-100 rounded-pill py-2 fw-bold shadow-sm">Delete Event</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Event Modal -->
    <div class="modal fade" id="eventModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <form method="POST">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="modal-title fw-bold">Create New Event</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body py-4">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label fw-bold small text-muted">EVENT NAME <span class="text-danger">*</span></label>
                                <input type="text" class="form-control text-uppercase" name="event_name" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold small text-muted">EVENT TYPE</label>
                                <select class="form-select" name="event_type">
                                    <option value="general">GENERAL EVENT</option>
                                    <option value="commission">COMMISSION EVENT</option>
                                    <option value="organization">ORGANIZATION EVENT</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-muted">START DATE <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="start_date" required value="<?= date('Y-m-d') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-muted">END DATE</label>
                                <input type="date" class="form-control" name="end_date" value="<?= date('Y-m-d') ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-muted">START TIME</label>
                                <input type="time" class="form-control" name="start_time" value="08:00">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-muted">END TIME</label>
                                <input type="time" class="form-control" name="end_time" value="17:00">
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold small text-muted">LOCATION <span class="text-danger">*</span></label>
                                <input type="text" class="form-control text-uppercase" name="location" required>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold small text-muted">DESCRIPTION <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="description" rows="2" required></textarea>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-bold small text-muted">TARGET COMMISSION/ORGANIZATION (Optional)</label>
                                <div class="small text-muted mb-2">Selecting targets will restrict attendance to members of those specific groups. Leave blank for general parish events.</div>
                                <div class="input-group mb-2">
                                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search small text-muted"></i></span>
                                    <input type="text" class="form-control form-control-sm border-start-0" id="orgSearch" placeholder="Filter organizations or ministries...">
                                </div>
                                <div class="border rounded-4 overflow-auto p-3 bg-light" id="orgListContainer" style="max-height: 300px;">
                                    <?php foreach ($commissions as $cid => $comm): ?>
                                        <?php $can_select_commission = $allowed_event_org_map === null || isset($allowed_event_org_map[(int)$cid]); ?>
                                        <div class="org-group mb-3" data-org-name="<?= htmlspecialchars(strtolower($comm['organization_name'])) ?>">
                                            <div class="form-check mb-1">
                                                <input class="form-check-input org-check" type="checkbox" name="target_orgs[]" value="<?= $cid ?>" id="org_<?= $cid ?>" <?= $can_select_commission ? '' : 'disabled' ?>>
                                                <label class="form-check-label fw-bold" for="org_<?= $cid ?>">
                                                    <?= htmlspecialchars($comm['organization_name']) ?> (COMMISSION)
                                                </label>
                                            </div>
                                            <?php if (isset($ministries[$cid])): ?>
                                                <div class="ms-4 border-start ps-3">
                                                    <?php foreach ($ministries[$cid] as $min): ?>
                                                        <div class="form-check mb-1" data-org-name="<?= htmlspecialchars(strtolower($min['organization_name'])) ?>">
                                                            <input class="form-check-input org-check" type="checkbox" name="target_orgs[]" value="<?= $min['id'] ?>" id="org_<?= $min['id'] ?>">
                                                            <label class="form-check-label small" for="org_<?= $min['id'] ?>">
                                                                <?= htmlspecialchars($min['organization_name']) ?>
                                                            </label>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="small text-muted mt-2 px-1">
                                    <i class="bi bi-info-circle me-1"></i> If none selected, the gathering is open to <strong>all parish members</strong>.
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="save_event" class="btn btn-phc-primary rounded-pill px-4 shadow-sm">Save Event</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.querySelector('.app-shell').classList.toggle('sidebar-hidden');
        });

        function resetForm() {
            document.querySelectorAll('#eventModal input:not([type="checkbox"]), #eventModal textarea').forEach(el => el.value = '');
            document.querySelectorAll('#eventModal select').forEach(el => el.selectedIndex = 0);
            document.querySelectorAll('.org-check').forEach(cb => cb.checked = false);
            
            // Set defaults
            document.getElementsByName('start_date')[0].value = '<?= date('Y-m-d') ?>';
            document.getElementsByName('end_date')[0].value = '<?= date('Y-m-d') ?>';
            document.getElementsByName('start_time')[0].value = '08:00';
            document.getElementsByName('end_time')[0].value = '17:00';
        }

        function confirmDelete(id) {
            document.getElementById('confirmDeleteBtn').href = 'events.php?delete=' + id;
            new bootstrap.Modal(document.getElementById('deleteModal')).show();
        }

        function showTargetOrgs(targetIds, eventName) {
            const body = document.getElementById('infoModalBody');
            document.getElementById('infoModalTitle').innerText = 'Targets for: ' + eventName;
            
            if (!targetIds || targetIds === '') {
                body.innerHTML = '<div class="alert alert-info border-0 shadow-sm rounded-4 mb-0">Open to ALL parish members.</div>';
            } else {
                const ids = targetIds.split(',');
                let html = '<ul class="list-group list-group-flush border rounded-4 overflow-hidden">';
                
                // Get org names from the already loaded $commissions and $ministries
                const allOrgs = <?= json_encode(array_merge(
                    array_column($commissions, 'organization_name', 'id'),
                    ...array_map(function($m) { return array_column($m, 'organization_name', 'id'); }, $ministries)
                )) ?>;
                
                ids.forEach(id => {
                    const name = allOrgs[id] || 'Unknown Org';
                    html += `<li class="list-group-item small fw-bold text-uppercase p-3"><i class="bi bi-check-circle-fill text-success me-2"></i>${name}</li>`;
                });
                
                html += '</ul>';
                body.innerHTML = html;
            }
            
            new bootstrap.Modal(document.getElementById('infoModal')).show();
        }

        // Live Search Logic for Events Table
        document.getElementById('eventSearch').addEventListener('input', function() {
            const query = this.value.toLowerCase();
            const rows = document.querySelectorAll('.table tbody tr');
            
            rows.forEach(row => {
                const text = row.innerText.toLowerCase();
                if (text.includes(query) || row.classList.contains('no-results')) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });

        // Org Filter Logic in Modal
        document.getElementById('orgSearch').addEventListener('input', function() {
            const query = this.value.toLowerCase();
            const orgGroups = document.querySelectorAll('#orgListContainer .org-group');

            orgGroups.forEach(group => {
                const mainName = group.getAttribute('data-org-name');
                const subOrgs = group.querySelectorAll('.form-check');
                let groupHasMatch = mainName.includes(query);
                
                subOrgs.forEach(sub => {
                    const subName = sub.getAttribute('data-org-name') || '';
                    if (subName.includes(query) || mainName.includes(query)) {
                        sub.style.display = 'block';
                        groupHasMatch = true;
                    } else {
                        sub.style.display = 'none';
                    }
                });
                
                group.style.display = groupHasMatch ? 'block' : 'none';
            });
        });
    </script>
</body>
</html>
