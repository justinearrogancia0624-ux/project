<?php
session_start();
include 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
if (!in_array($user_role, ['head', 'admin', 'superadmin'], true)) {
    echo json_encode(['success' => false, 'message' => 'Access denied.']);
    exit();
}

$user_id = $_SESSION['user_id'];
$action = $_REQUEST['action'] ?? '';

if ($action === 'checkin') {
    $event_id = (int)$_POST['event_id'];
    $member_id = (int)$_POST['member_id'];

    if ($event_id <= 0 || $member_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid data.']);
        exit();
    }

    // Check if event is active (Automatic logic)
    $ev_res = $conn->query("SELECT * FROM events WHERE id = $event_id AND is_deleted = 0");
    $ev = $ev_res->fetch_assoc();
    if (!$ev) {
        echo json_encode(['success' => false, 'message' => 'Event not found.']);
        exit();
    }
    if (!can_access_event($conn, $ev['target_organizations'])) {
        echo json_encode(['success' => false, 'message' => 'You are not authorized to record attendance for this event.']);
        exit();
    }
    
    $now = new DateTime();
    $end_dt = new DateTime(($ev['end_date'] ?: $ev['event_date']) . ' ' . ($ev['end_time'] ?: '23:59:59'));
    
    if ($now > $end_dt && !in_array($user_role, ['head', 'admin', 'superadmin'], true)) {
        echo json_encode(['success' => false, 'message' => 'This event has ended. Only Administrators can update attendance.']);
        exit();
    }

    // Target Organizations Check
    $target_ids = parse_org_id_list($ev['target_organizations']);
    if (!empty($target_ids)) {
        $targets = explode(',', $ev['target_organizations']);
        $target_sql = implode(',', array_map('intval', $target_ids));
        
        // Check if "No Specific Ministry" (0) is in targets
        $allow_none = in_array('0', $targets);
        
        // Check member's current orgs
        $org_check = $conn->query("SELECT id FROM member_organizations WHERE member_id = $member_id AND organization_id IN ($target_sql)");
        $has_target_org = ($org_check->num_rows > 0);
        
        // If member has NO orgs at all, check if 0 is allowed
        if (!$has_target_org) {
            if ($allow_none) {
                $count_res = $conn->query("SELECT COUNT(id) as cnt FROM member_organizations WHERE member_id = $member_id");
                $is_unaffiliated = ($count_res->fetch_assoc()['cnt'] == 0);
                if (!$is_unaffiliated) {
                    echo json_encode(['success' => false, 'message' => 'This member is not part of the target organization/ministry for this gathering.']);
                    exit();
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'This gathering is restricted to specific organizations/ministries.']);
                exit();
            }
        }
    }

    $accessible_org_ids = get_accessible_org_ids($conn);
    if ($accessible_org_ids !== null) {
        if (empty($accessible_org_ids)) {
            echo json_encode(['success' => false, 'message' => 'Your account has no assigned organization scope.']);
            exit();
        }

        $accessible_org_sql = implode(',', array_map('intval', $accessible_org_ids));
        $scope_check = $conn->query("SELECT id FROM member_organizations WHERE member_id = $member_id AND organization_id IN ($accessible_org_sql) LIMIT 1");
        if (!$scope_check || $scope_check->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'This member is outside your assigned organization scope.']);
            exit();
        }
    }

    // Check if already checked in
    $check = $conn->query("SELECT id FROM attendance WHERE event_id = $event_id AND member_id = $member_id");
    if ($check->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Member already checked in for this event.']);
        exit();
    }

    // Fetch member details
    $m_res = $conn->query("SELECT first_name, last_name FROM members WHERE id = $member_id AND is_deleted = 0");
    $m = $m_res->fetch_assoc();
    if (!$m) {
        echo json_encode(['success' => false, 'message' => 'Member not found or archived.']);
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO attendance (event_id, member_id, checked_in_by) VALUES (?, ?, ?)");
    $stmt->bind_param("iii", $event_id, $member_id, $user_id);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true, 
            'name' => "{$m['first_name']} {$m['last_name']}",
            'message' => 'Check-in recorded successfully.'
        ]);
        log_transaction($conn, $user_id, 'CHECK-IN', 'ATTENDANCE', $member_id, "Member checked in for event ID: $event_id");
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }

} elseif ($action === 'guest_checkin') {
    $event_id = (int)$_POST['event_id'];
    $guest_name = strtoupper(trim($_POST['guest_name']));
    $guest_contact = trim($_POST['guest_contact']);
    $guest_address = strtoupper(trim($_POST['guest_address']));

    if ($event_id <= 0 || $guest_name === '') {
        echo json_encode(['success' => false, 'message' => 'Invalid data.']);
        exit();
    }

    // Check if event is active
    $ev_res = $conn->query("SELECT * FROM events WHERE id = $event_id AND is_deleted = 0");
    $ev = $ev_res->fetch_assoc();
    if (!$ev) {
        echo json_encode(['success' => false, 'message' => 'Event not found.']);
        exit();
    }
    if (!can_access_event($conn, $ev['target_organizations'])) {
        echo json_encode(['success' => false, 'message' => 'You are not authorized to record attendance for this event.']);
        exit();
    }
    
    $now = new DateTime();
    $end_dt = new DateTime(($ev['end_date'] ?: $ev['event_date']) . ' ' . ($ev['end_time'] ?: '23:59:59'));
    
    if ($now > $end_dt && !in_array($user_role, ['head', 'admin', 'superadmin'], true)) {
        echo json_encode(['success' => false, 'message' => 'This event has ended. Only Administrators can update attendance.']);
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO attendance (event_id, guest_name, guest_contact, guest_address, checked_in_by) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("isssi", $event_id, $guest_name, $guest_contact, $guest_address, $user_id);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true, 
            'name' => $guest_name,
            'message' => 'Guest check-in recorded.'
        ]);
        log_transaction($conn, $user_id, 'CHECK-IN', 'ATTENDANCE_GUEST', $conn->insert_id, "Guest checked in for event ID: $event_id");
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }

} elseif ($action === 'end_event') {
    $event_id = (int)$_POST['event_id'];

    if ($event_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid data.']);
        exit();
    }

    $ev_res = $conn->query("SELECT target_organizations FROM events WHERE id = $event_id AND is_deleted = 0");
    $ev = $ev_res->fetch_assoc();
    if (!$ev || !can_manage_event_targets($conn, $ev['target_organizations'])) {
        echo json_encode(['success' => false, 'message' => 'You are not authorized to end this event.']);
        exit();
    }

    // Requirement says automatic status, but "End Event" button exists. 
    // We'll set end_date/time to now if forced ended.
    $now_date = date('Y-m-d');
    $now_time = date('H:i:s');
    $stmt = $conn->prepare("UPDATE events SET end_date = ?, end_time = ? WHERE id = ?");
    $stmt->bind_param("ssi", $now_date, $now_time, $event_id);
    
    if ($stmt->execute()) {
        log_transaction($conn, $user_id, 'UPDATE', 'EVENTS_STATUS', $event_id, "Event forced ENDED by setting end time to now");
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }

} elseif ($action === 'search') {
    $q = trim($_GET['q'] ?? '');
    if (strlen($q) < 2) {
        echo json_encode([]);
        exit();
    }

    $q = "%$q%";
    $accessible_search_org_ids = get_accessible_org_ids($conn);
    $search_scope_sql = '';
    if ($accessible_search_org_ids !== null) {
        $search_scope_sql = "AND mo_scope.organization_id IN (" . (empty($accessible_search_org_ids) ? "0" : implode(',', array_map('intval', $accessible_search_org_ids))) . ")";
    }

    $stmt = $conn->prepare("
        SELECT DISTINCT m.id, m.first_name, m.last_name,
               COALESCE(o.organization_name, 'NO MINISTRY/ORGANIZATION') as primary_org
        FROM members m 
        LEFT JOIN member_organizations mo ON m.id = mo.member_id AND mo.is_primary = 1
        LEFT JOIN organizations o ON mo.organization_id = o.id
        LEFT JOIN member_organizations mo_scope ON m.id = mo_scope.member_id AND mo_scope.membership_type = 'current'
        WHERE (m.first_name LIKE ? OR m.last_name LIKE ?) AND m.is_deleted = 0 
        $search_scope_sql
        LIMIT 10
    ");
    $stmt->bind_param("ss", $q, $q);
    $stmt->execute();
    $res = $stmt->get_result();
    
    $results = [];
    while ($row = $res->fetch_assoc()) {
        $results[] = $row;
    }
    echo json_encode($results);

} elseif ($action === 'recent') {
    $event_id = (int)$_GET['event_id'];
    $ev_res = $conn->query("SELECT target_organizations FROM events WHERE id = $event_id AND is_deleted = 0");
    $ev = $ev_res->fetch_assoc();
    if (!$ev || !can_access_event($conn, $ev['target_organizations'])) {
        echo json_encode([]);
        exit();
    }

    $query = "SELECT a.*, m.first_name, m.last_name, a.guest_name 
              FROM attendance a 
              LEFT JOIN members m ON a.member_id = m.id 
              WHERE a.event_id = $event_id 
              ORDER BY a.check_in_time DESC LIMIT 10";
    $res = $conn->query($query);
    
    $results = [];
    while ($row = $res->fetch_assoc()) {
        $results[] = [
            'display_name' => $row['member_id'] ? "{$row['first_name']} {$row['last_name']}" : $row['guest_name'],
            'check_in_time' => date('h:i A', strtotime($row['check_in_time'])),
            'type' => $row['member_id'] ? 'MEMBER' : 'GUEST'
        ];
    }
    echo json_encode($results);
}
?>
