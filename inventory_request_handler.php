<?php
session_start();
include 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
$user_id = $_SESSION['user_id'];

// CSRF check
$csrf_token = $_POST['csrf_token'] ?? null;
if (!csrf_validate($csrf_token)) {
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
    exit();
}

$action = $_POST['action'] ?? '';

if ($action === 'submit_request') {
    // Heads, staff, admins, superadmins, stockmen can submit status requests
    $allowed_roles = ['head', 'staff', 'admin', 'superadmin', 'stockman'];
    if (!in_array($user_role, $allowed_roles, true)) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized role.']);
        exit();
    }

    $item_id = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
    $request_type = $_POST['request_type'] ?? '';
    $request_notes = trim($_POST['request_notes'] ?? '');

    if ($item_id <= 0 || !in_array($request_type, ['borrow', 'release', 'repair'], true) || empty($request_notes)) {
        echo json_encode(['success' => false, 'message' => 'Property, type, and notes are required.']);
        exit();
    }

    // Verify item exists and is active
    $stmt = $conn->prepare("SELECT item_name, item_code, availability_status FROM inventory_items WHERE id = ? AND is_archived = 0");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();

    if (!$item) {
        echo json_encode(['success' => false, 'message' => 'Property item not found or is archived.']);
        exit();
    }

    // Insert request
    $stmt = $conn->prepare("INSERT INTO inventory_requests (item_id, requested_by, request_type, request_notes, status) VALUES (?, ?, ?, ?, 'pending')");
    $stmt->bind_param("iiss", $item_id, $user_id, $request_type, $request_notes);
    if ($stmt->execute()) {
        $req_id = $stmt->insert_id;
        log_transaction($conn, $user_id, 'CREATE', 'INVENTORY_REQUEST', $req_id, "Submitted {$request_type} request for: {$item['item_name']} ({$item['item_code']})");
        echo json_encode(['success' => true, 'message' => 'Your request has been submitted for admin approval.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save request.']);
    }
    exit();
}

elseif ($action === 'approve_request') {
    // Only admin and superadmin can approve
    if (!in_array($user_role, ['admin', 'superadmin'], true)) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized. Only admins can approve requests.']);
        exit();
    }

    $request_id = isset($_POST['request_id']) ? (int)$_POST['request_id'] : 0;
    if ($request_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid request ID.']);
        exit();
    }

    // Fetch request
    $stmt = $conn->prepare("SELECT r.*, i.item_name, i.item_code, i.condition_status, u.full_name as requester_name FROM inventory_requests r JOIN inventory_items i ON r.item_id = i.id JOIN users u ON r.requested_by = u.id WHERE r.id = ? FOR UPDATE");
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $req = $stmt->get_result()->fetch_assoc();

    if (!$req) {
        echo json_encode(['success' => false, 'message' => 'Request not found.']);
        exit();
    }

    if ($req['status'] !== 'pending') {
        echo json_encode(['success' => false, 'message' => 'This request has already been processed.']);
        exit();
    }

    $conn->begin_transaction();
    try {
        // Update request status
        $stmt = $conn->prepare("UPDATE inventory_requests SET status = 'approved', reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
        $stmt->bind_param("ii", $user_id, $request_id);
        $stmt->execute();

        $item_id = $req['item_id'];
        $type = $req['request_type'];

        if ($type === 'borrow') {
            // Update item to Borrowed
            $stmt = $conn->prepare("UPDATE inventory_items SET availability_status = 'Borrowed' WHERE id = ?");
            $stmt->bind_param("i", $item_id);
            $stmt->execute();

            // Insert log
            $stmt = $conn->prepare("INSERT INTO inventory_logs (item_id, borrower_type, borrower_id, borrowed_date, released_by, notes) VALUES (?, 'Staff', ?, NOW(), ?, ?)");
            $notes = "Approved Borrow Request #{$request_id}. Notes: " . $req['request_notes'];
            $stmt->bind_param("iiis", $item_id, $req['requested_by'], $user_id, $notes);
            $stmt->execute();

        } elseif ($type === 'release') {
            // Release/Return: Update item to Available
            $stmt = $conn->prepare("UPDATE inventory_items SET availability_status = 'Available' WHERE id = ?");
            $stmt->bind_param("i", $item_id);
            $stmt->execute();

            // Find matching open log
            $stmt = $conn->prepare("UPDATE inventory_logs SET returned_date = NOW(), received_by = ?, notes = CONCAT(COALESCE(notes,''), '\nReturned via Approved Release Request #', ?) WHERE item_id = ? AND returned_date IS NULL ORDER BY borrowed_date DESC LIMIT 1");
            $stmt->bind_param("iii", $user_id, $request_id, $item_id);
            $stmt->execute();

        } elseif ($type === 'repair') {
            // Repair: Update item to In Repair
            $stmt = $conn->prepare("UPDATE inventory_items SET availability_status = 'In Repair' WHERE id = ?");
            $stmt->bind_param("i", $item_id);
            $stmt->execute();
        }

        $conn->commit();
        log_transaction($conn, $user_id, 'UPDATE', 'INVENTORY_REQUEST', $request_id, "Approved {$type} request ID: {$request_id} for item: {$req['item_name']} ({$req['item_code']})");
        echo json_encode(['success' => true, 'message' => 'Request approved successfully.']);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit();
}

elseif ($action === 'reject_request') {
    // Only admin and superadmin can reject
    if (!in_array($user_role, ['admin', 'superadmin'], true)) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized. Only admins can reject requests.']);
        exit();
    }

    $request_id = isset($_POST['request_id']) ? (int)$_POST['request_id'] : 0;
    $reason = trim($_POST['reason'] ?? '');

    if ($request_id <= 0 || empty($reason)) {
        echo json_encode(['success' => false, 'message' => 'Request ID and rejection reason are required.']);
        exit();
    }

    // Fetch request
    $stmt = $conn->prepare("SELECT r.*, i.item_name, i.item_code FROM inventory_requests r JOIN inventory_items i ON r.item_id = i.id WHERE r.id = ?");
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $req = $stmt->get_result()->fetch_assoc();

    if (!$req) {
        echo json_encode(['success' => false, 'message' => 'Request not found.']);
        exit();
    }

    if ($req['status'] !== 'pending') {
        echo json_encode(['success' => false, 'message' => 'This request has already been processed.']);
        exit();
    }

    $notes = $req['request_notes'] . "\nRejection Reason: " . $reason;

    $stmt = $conn->prepare("UPDATE inventory_requests SET status = 'rejected', reviewed_by = ?, reviewed_at = NOW(), request_notes = ? WHERE id = ?");
    $stmt->bind_param("isi", $user_id, $notes, $request_id);
    if ($stmt->execute()) {
        log_transaction($conn, $user_id, 'UPDATE', 'INVENTORY_REQUEST', $request_id, "Rejected request ID: {$request_id} for item: {$req['item_name']} ({$req['item_code']}). Reason: {$reason}");
        echo json_encode(['success' => true, 'message' => 'Request rejected.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to reject request.']);
    }
    exit();
}

else {
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    exit();
}
