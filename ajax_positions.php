<?php
session_start();
include 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
if (!in_array($user_role, ['admin', 'superadmin'], true)) {
    echo json_encode(['success' => false, 'message' => 'Access denied.']);
    exit();
}

$action = $_REQUEST['action'] ?? 'fetch';

if ($action === 'fetch') {
    $res = $conn->query("SELECT * FROM officer_positions ORDER BY default_rank ASC, name ASC");
    $positions = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $positions[] = $row;
        }
    }
    echo json_encode(['success' => true, 'positions' => $positions]);
    exit();
}

if ($action === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $type = trim($_POST['position_type'] ?? 'both');
    $rank = (int)($_POST['default_rank'] ?? 10);
    $parent_id = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;

    if ($name === '') {
        echo json_encode(['success' => false, 'message' => 'Position name is required.']);
        exit();
    }

    if ($id > 0) {
        $stmt = $conn->prepare("UPDATE officer_positions SET name = ?, position_type = ?, default_rank = ?, parent_id = ? WHERE id = ?");
        $stmt->bind_param("ssiii", $name, $type, $rank, $parent_id, $id);
    } else {
        $stmt = $conn->prepare("INSERT INTO officer_positions (name, position_type, default_rank, parent_id) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssii", $name, $type, $rank, $parent_id);
    }

    if ($stmt->execute()) {
        $new_id = $id > 0 ? $id : $conn->insert_id;
        log_transaction($conn, $_SESSION['user_id'], $id > 0 ? 'update' : 'create', 'officer_positions', $new_id, ($id > 0 ? "Updated" : "Created") . " position: $name");
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    }
    exit();
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid ID.']);
        exit();
    }

    // Check if in use
    $check = $conn->query("SELECT id FROM members WHERE position_id = $id LIMIT 1");
    if ($check && $check->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Cannot delete position: it is currently assigned to members.']);
        exit();
    }
    
    $check_mo = $conn->query("SELECT id FROM member_organizations WHERE position_id = $id LIMIT 1");
    if ($check_mo && $check_mo->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Cannot delete position: it is currently assigned in organizations.']);
        exit();
    }

    $stmt = $conn->prepare("DELETE FROM officer_positions WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        log_transaction($conn, $_SESSION['user_id'], 'delete', 'officer_positions', $id, "Deleted position ID: $id");
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }
    exit();
}

echo json_encode(['success' => false, 'message' => 'Unknown action.']);
?>