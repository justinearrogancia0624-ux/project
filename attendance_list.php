<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
$can_edit = in_array($user_role, ['head', 'admin', 'superadmin'], true);

$event_id = (int)($_GET['event_id'] ?? 0);
if ($event_id <= 0) {
    header("Location: events.php");
    exit();
}

// Fetch event details
$stmt = $conn->prepare("SELECT * FROM events WHERE id = ? AND is_deleted = 0");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();

if (!$event) {
    header("Location: events.php");
    exit();
}

$now = new DateTime();
$start_dt = new DateTime($event['event_date'] . ' ' . ($event['start_time'] ?: '00:00:00'));
$end_dt = new DateTime(($event['end_date'] ?: $event['event_date']) . ' ' . ($event['end_time'] ?: '23:59:59'));

$current_status = '';
if ($now < $start_dt) $current_status = 'upcoming';
elseif ($now > $end_dt) $current_status = 'ended';
else $current_status = 'ongoing';

$message = '';

// Handle Delete Attendance
if (isset($_GET['delete_id']) && $can_edit) {
    $del_id = (int)$_GET['delete_id'];
    $stmt = $conn->prepare("DELETE FROM attendance WHERE id = ? AND event_id = ?");
    $stmt->bind_param("ii", $del_id, $event_id);
    if ($stmt->execute()) {
        $message = "<div class='alert alert-success'>Attendance record removed.</div>";
        log_transaction($conn, $_SESSION['user_id'], 'DELETE', 'ATTENDANCE', $del_id, "Removed attendance record from event ID: $event_id");
    }
}

// Fetch Attendance List
$query = "SELECT a.*, m.first_name, m.last_name, m.nickname, m.purok, u.full_name as recorder_name,
                 (SELECT o.organization_name 
                  FROM member_organizations mo2 
                  JOIN organizations o ON mo2.organization_id = o.id 
                  WHERE mo2.member_id = a.member_id AND mo2.is_primary = 1 LIMIT 1) as primary_org
          FROM attendance a 
          LEFT JOIN members m ON a.member_id = m.id 
          LEFT JOIN users u ON a.checked_in_by = u.id 
          WHERE a.event_id = $event_id 
          ORDER BY a.check_in_time DESC";
$result = $conn->query($query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance List | <?= htmlspecialchars($event['event_name']) ?> | <?= SITE_NAME ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="img/favicon-16x16.png">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <style>
        body { background-color: #f8fafc; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        .app-shell { display: flex; min-height: 100vh; }
        .app-main { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .card { border: none; border-radius: 12px; }
        @media print {
            .no-print { display: none !important; }
            .app-sidebar { display: none !important; }
            .app-main { margin: 0 !important; }
            .card { box-shadow: none !important; border: 1px solid #eee; }
        }
    </style>
</head>
<body>
    <div class="app-shell">
        <?php include 'sidebar.php'; ?>
        
        <main class="app-main">
            <header class="p-3 border-bottom shadow-sm bg-white sticky-top d-flex justify-content-between align-items-center no-print">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
                <div class="d-flex gap-2">
                    <a href="events.php" class="btn btn-outline-secondary d-flex align-items-center gap-2">
                        <i class="bi bi-arrow-left"></i> Back to Events
                    </a>
                </div>
            </header>

            <div class="p-4 container">
                <?= $message ?>
                
                <div class="d-flex justify-content-between align-items-end mb-4">
                    <div>
                        <h2 class="fw-bold mb-0"><?= htmlspecialchars($event['event_name']) ?></h2>
                        <p class="text-muted mb-0">
                            <i class="bi bi-calendar-event me-1"></i> <?= date('F d, Y', strtotime($event['event_date'])) ?>
                            <?php if($event['location']): ?> | <i class="bi bi-geo-alt me-1"></i> <?= htmlspecialchars($event['location']) ?><?php endif; ?>
                            | <span class="badge bg-<?php 
                                if($current_status === 'upcoming') echo 'info';
                                elseif($current_status === 'ended') echo 'secondary';
                                else echo 'success';
                            ?>"><?= strtoupper($current_status) ?></span>
                        </p>
                    </div>
                    <div class="text-end no-print">
                        <?php if ($current_status !== 'ended' || $can_edit): ?>
                            <a href="attendance_scan.php?event_id=<?= $event['id'] ?>" class="btn btn-primary rounded-pill px-4 shadow-sm">
                                <i class="bi bi-qr-code-scan me-2"></i> <?= $current_status === 'ended' ? 'Update Attendance' : 'Scan Now' ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Name</th>
                                    <th>Type</th>
                                    <th>Primary Organization</th>
                                    <th>Purok/Kawan</th>
                                    <th>Check-in Time</th>
                                    <th>Recorded By</th>
                                    <?php if ($can_edit): ?><th class="text-end px-4 no-print">Actions</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($result && $result->num_rows > 0): $i=1; ?>
                                    <?php while ($row = $result->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= $i++ ?></td>
                                            <td>
                                                <div class="fw-bold">
                                                    <?= $row['member_id'] ? htmlspecialchars($row['last_name'] . ', ' . $row['first_name']) : htmlspecialchars($row['guest_name']) ?>
                                                    <?= ($row['member_id'] && $row['nickname']) ? '('.htmlspecialchars($row['nickname']).')' : '' ?>
                                                </div>
                                                <?php if (!$row['member_id'] && $row['guest_contact']): ?>
                                                    <div class="small text-muted"><?= htmlspecialchars($row['guest_contact']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge rounded-pill bg-<?= $row['member_id'] ? 'info text-dark' : 'warning text-dark' ?>">
                                                    <?= $row['member_id'] ? 'MEMBER' : 'GUEST' ?>
                                                </span>
                                            </td>
                                            <td class="small text-uppercase fw-bold"><?= $row['member_id'] ? htmlspecialchars($row['primary_org'] ?: 'N/A') : 'GUEST' ?></td>
                                            <td><?= $row['member_id'] ? htmlspecialchars($row['purok'] ?: 'N/A') : 'N/A' ?></td>
                                            <td><?= date('h:i A', strtotime($row['check_in_time'])) ?></td>
                                            <td class="small"><?= htmlspecialchars($row['recorder_name'] ?: 'System') ?></td>
                                            <?php if ($can_edit): ?>
                                                <td class="text-end px-4 no-print">
                                                    <button type="button" 
                                                       class="btn btn-sm btn-outline-danger" 
                                                       onclick="confirmRemove(<?= $row['id'] ?>)">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-5 text-muted">No attendance recorded yet.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>

    </div>

    <!-- Remove Confirmation Modal -->
    <div class="modal fade" id="removeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
                <div class="modal-body">
                    <div class="display-1 text-danger mb-3"><i class="bi bi-person-x-fill"></i></div>
                    <h3 class="fw-bold mb-1">Remove Record?</h3>
                    <p class="text-muted mb-4">Are you sure you want to remove this attendance record? This action will be logged.</p>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Cancel</button>
                        <a href="#" id="confirmRemoveBtn" class="btn btn-danger w-100 rounded-pill py-2 fw-bold shadow-sm">Remove Now</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.querySelector('.app-shell').classList.toggle('sidebar-hidden');
        });

        function confirmRemove(id) {
            document.getElementById('confirmRemoveBtn').href = `attendance_list.php?event_id=<?= $event_id ?>&delete_id=${id}`;
            new bootstrap.Modal(document.getElementById('removeModal')).show();
        }
    </script>
</body>
</html>
