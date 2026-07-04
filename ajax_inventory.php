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

$can_manage = in_array($user_role, ['head', 'admin', 'superadmin', 'stockman'], true);
$can_delete = in_array($user_role, ['admin', 'superadmin', 'stockman'], true);

$action = $_GET['action'] ?? '';

function json_response(array $payload): void {
    echo json_encode($payload);
    exit();
}

function fail_response(string $message, int $status = 200): void {
    http_response_code($status);
    json_response(['success' => false, 'message' => $message]);
}

function require_manage(bool $can_manage): void {
    if (!$can_manage) {
        fail_response('You do not have permission to manage inventory.');
    }
}

function require_delete(bool $can_delete): void {
    if (!$can_delete) {
        fail_response('Only admins and stockmen can scrap properties.');
    }
}

function pick_allowed(string $value, array $allowed, string $fallback): string {
    return in_array($value, $allowed, true) ? $value : $fallback;
}

function normalize_ids($ids): array {
    if (!is_array($ids)) {
        return [];
    }

    $clean = [];
    foreach ($ids as $id) {
        $id = (int)$id;
        if ($id > 0) {
            $clean[$id] = $id;
        }
    }

    return array_values($clean);
}

function valid_date_or_null(?string $value): ?string {
    if (!$value) {
        return null;
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    return ($date && $date->format('Y-m-d') === $value) ? $value : null;
}

function valid_time_or_null(?string $value): ?string {
    if (!$value) {
        return null;
    }

    $time = DateTime::createFromFormat('H:i', $value);
    if ($time && $time->format('H:i') === $value) {
        return $value;
    }

    $time = DateTime::createFromFormat('H:i:s', $value);
    return ($time && $time->format('H:i:s') === $value) ? $value : null;
}

function execute_stmt(mysqli_stmt $stmt): void {
    if (!$stmt->execute()) {
        throw new Exception($stmt->error ?: 'Database operation failed');
    }
}

// Helper for Request Code (REQ-0001)
function generateRequestCode($conn) {
    $res = $conn->query("SELECT request_code FROM property_requests ORDER BY id DESC LIMIT 1");
    if ($row = $res->fetch_assoc()) {
        $num = (int)str_replace('REQ-', '', $row['request_code']);
        return 'REQ-' . str_pad($num + 1, 4, '0', STR_PAD_LEFT);
    }
    return 'REQ-0001';
}

// Helper for Tag Number (PROP-0001)
function generateNextTag($conn) {
    $res = $conn->query("SELECT item_code FROM inventory_items WHERE item_code LIKE 'PROP-%' ORDER BY id DESC LIMIT 1");
    if ($row = $res->fetch_assoc()) {
        $last_code = $row['item_code'];
        $num = (int)str_replace('PROP-', '', $last_code);
        return 'PROP-' . str_pad($num + 1, 4, '0', STR_PAD_LEFT);
    }
    return 'PROP-0001';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $csrf_token = $data['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!csrf_validate($csrf_token)) {
        fail_response('Invalid CSRF token');
    }

    // --- ITEM ACTIONS ---
    if ($action === 'add_item' || $action === 'edit_item') {
        require_manage($can_manage);

        $item_id = (int)($data['id'] ?? 0);
        $name = trim($data['item_name'] ?? '');
        $brand = trim($data['brand'] ?? '');
        $color = trim($data['color'] ?? '');
        $serial = trim($data['serial_number'] ?? '');
        $category = pick_allowed($data['category'] ?? 'General', ['General', 'AV/IT', 'Liturgical', 'Library', 'Instruments'], 'General');
        $description = trim($data['description'] ?? '');
        $condition = pick_allowed($data['condition_status'] ?? 'Good', ['Good', 'Fair', 'Needs Repair', 'Damaged'], 'Good');
        $quantity = min(100, max(1, (int)($data['quantity'] ?? 1)));

        $status = pick_allowed($data['availability_status'] ?? 'Available', ['Available', 'Reserved', 'Borrowed', 'In Repair'], 'Available');
        $acq_type = pick_allowed($data['acquisition_type'] ?? 'Purchased', ['Purchased', 'Donated'], 'Purchased');
        $acq_date = valid_date_or_null($data['acquisition_date'] ?? null);
        $vendor_donor = trim($data['vendor_donor'] ?? '');
        $est_value = max(0, (float)($data['estimated_value'] ?? 0.00));

        if ($name === '') {
            fail_response('Property name is required.');
        }

        if ($action === 'edit_item' && $item_id <= 0) {
            fail_response('Invalid property selected.');
        }

        $invoice_path = null;
        if (isset($_FILES['invoice']) && $_FILES['invoice']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['invoice']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true)) {
                fail_response('Invoice/proof must be a PDF, JPG, or PNG file.');
            }

            if ($_FILES['invoice']['size'] > 5 * 1024 * 1024) {
                fail_response('Invoice/proof file must be 5MB or smaller.');
            }

            $upload_dir = __DIR__ . '/uploads/invoices';
            if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true)) {
                fail_response('Could not prepare invoice upload folder.');
            }

            $invoice_path = 'uploads/invoices/inv_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (!move_uploaded_file($_FILES['invoice']['tmp_name'], __DIR__ . '/' . $invoice_path)) {
                fail_response('Could not upload invoice/proof file.');
            }
        }

        if ($action === 'add_item') {
            for ($i = 0; $i < $quantity; $i++) {
                $tag = generateNextTag($conn);
                $stmt = $conn->prepare("INSERT INTO inventory_items (item_name, brand, color, item_code, serial_number, category, description, condition_status, availability_status, invoice_path, acquisition_type, acquisition_date, vendor_donor, estimated_value) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Available', ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssssssssssd", $name, $brand, $color, $tag, $serial, $category, $description, $condition, $invoice_path, $acq_type, $acq_date, $vendor_donor, $est_value);
                execute_stmt($stmt);
                $new_id = $conn->insert_id;
                log_transaction($conn, $user_id, 'CREATE', 'INVENTORY', $new_id, "Added item: $name ($tag)");
            }
            json_response(['success' => true, 'message' => "$quantity properties added"]);
        } else {
            $sql = "UPDATE inventory_items SET item_name=?, brand=?, color=?, serial_number=?, category=?, description=?, condition_status=?, availability_status=?, acquisition_type=?, acquisition_date=?, vendor_donor=?, estimated_value=?";
            $params = [$name, $brand, $color, $serial, $category, $description, $condition, $status, $acq_type, $acq_date, $vendor_donor, $est_value];
            $types = "sssssssssssd";
            if ($invoice_path) { $sql .= ", invoice_path=?"; $params[] = $invoice_path; $types .= "s"; }
            $sql .= " WHERE id=?"; $params[] = $item_id; $types .= "i";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                log_transaction($conn, $user_id, 'UPDATE', 'INVENTORY', $item_id, "Updated item: $name");
            }
            json_response(['success' => true, 'message' => 'Property updated']);
        }
    }

    elseif ($action === 'scrap_item') {
        require_delete($can_delete);
        $item_id = (int)($data['id'] ?? 0);
        $reason = trim($data['reason'] ?? '');
        if ($item_id <= 0 || $reason === '') {
            fail_response('Property and scrap reason are required.');
        }

        $stmt = $conn->prepare("UPDATE inventory_items SET is_archived = 1, archive_reason = ?, archived_at = NOW(), archived_by = ? WHERE id = ?");
        $stmt->bind_param("sii", $reason, $user_id, $item_id);
        if ($stmt->execute()) {
            log_transaction($conn, $user_id, 'DELETE', 'INVENTORY', $item_id, "Scrapped item ID: $item_id. Reason: $reason");
        }
        json_response(['success' => true, 'message' => 'Property moved to scrapped inventory.']);
    }

    // --- REQUEST ACTIONS ---
    elseif ($action === 'create_request') {
        $type = pick_allowed($data['borrower_type'] ?? '', ['Member', 'Organization', 'Staff'], '');
        $bid = (int)($data['borrower_id'] ?? 0);
        $pickup = valid_date_or_null($data['pickup_date'] ?? null);
        $pickup_t = valid_time_or_null($data['pickup_time'] ?? null);
        $return = valid_date_or_null($data['return_date'] ?? null);
        $return_t = valid_time_or_null($data['return_time'] ?? null);
        $loc = trim($data['location'] ?? '');
        $purp = trim($data['purpose'] ?? '');
        $item_ids = normalize_ids($data['item_ids'] ?? []);

        if ($type === '' || !$bid || empty($item_ids) || empty($pickup) || empty($loc) || empty($purp)) {
            fail_response('Borrower, items, pickup date, location, and purpose are required.');
        }

        if ($return !== null && $return < $pickup) {
            fail_response('Expected return date cannot be earlier than the borrow date.');
        }

        $conn->begin_transaction();
        try {
            $req_code = generateRequestCode($conn);
            $stmt = $conn->prepare("INSERT INTO property_requests (request_code, borrower_type, borrower_id, location, purpose, pickup_date, pickup_time, return_date, return_time, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssissssssi", $req_code, $type, $bid, $loc, $purp, $pickup, $pickup_t, $return, $return_t, $user_id);
            execute_stmt($stmt);
            $req_id = $stmt->insert_id;

            foreach ($item_ids as $iid) {
                $stmt = $conn->prepare("SELECT item_code, availability_status, condition_status FROM inventory_items WHERE id = ? AND is_archived = 0 FOR UPDATE");
                $stmt->bind_param("i", $iid);
                execute_stmt($stmt);
                $item = $stmt->get_result()->fetch_assoc();
                if (!$item || $item['availability_status'] !== 'Available') {
                    throw new Exception(($item['item_code'] ?? "Item $iid") . " is no longer available");
                }

                $stmt = $conn->prepare("INSERT INTO property_request_items (request_id, item_id, condition_out) VALUES (?, ?, ?)");
                $stmt->bind_param("iis", $req_id, $iid, $item['condition_status']);
                execute_stmt($stmt);

                $stmt = $conn->prepare("UPDATE inventory_items SET availability_status = 'Reserved' WHERE id = ?");
                $stmt->bind_param("i", $iid);
                execute_stmt($stmt);
            }
            $conn->commit();
            log_transaction($conn, $user_id, 'CREATE', 'INVENTORY_REQUEST', $req_id, "Created borrow request: $req_code");
            json_response(['success' => true, 'message' => "Request $req_code created"]);
        } catch (Exception $e) {
            $conn->rollback();
            fail_response($e->getMessage());
        }
    }

    elseif ($action === 'release_request') {
        require_manage($can_manage);
        $req_id = (int)($data['id'] ?? 0);
        if ($req_id <= 0) {
            fail_response('Invalid request selected.');
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT status FROM property_requests WHERE id = ? FOR UPDATE");
            $stmt->bind_param("i", $req_id);
            execute_stmt($stmt);
            $request = $stmt->get_result()->fetch_assoc();
            if (!$request || $request['status'] !== 'Pending') {
                throw new Exception('Only pending requests can be released.');
            }

            $stmt = $conn->prepare("
                SELECT i.item_code, i.availability_status
                FROM property_request_items ri
                JOIN inventory_items i ON ri.item_id = i.id
                WHERE ri.request_id = ?
                FOR UPDATE
            ");
            $stmt->bind_param("i", $req_id);
            execute_stmt($stmt);
            $items = $stmt->get_result();
            if ($items->num_rows === 0) {
                throw new Exception('This request has no items.');
            }
            while ($item = $items->fetch_assoc()) {
                if ($item['availability_status'] !== 'Reserved') {
                    throw new Exception($item['item_code'] . ' is not reserved and cannot be released.');
                }
            }

            $stmt = $conn->prepare("UPDATE property_requests SET status = 'Active' WHERE id = ?");
            $stmt->bind_param("i", $req_id);
            execute_stmt($stmt);

            $stmt = $conn->prepare("UPDATE inventory_items SET availability_status = 'Borrowed' WHERE id IN (SELECT item_id FROM property_request_items WHERE request_id = ?)");
            $stmt->bind_param("i", $req_id);
            execute_stmt($stmt);

            $conn->commit();
            log_transaction($conn, $user_id, 'UPDATE', 'INVENTORY_REQUEST', $req_id, "Released items for request ID: $req_id");
            json_response(['success' => true, 'message' => 'Items released and marked as borrowed.']);
        } catch (Exception $e) {
            $conn->rollback();
            fail_response($e->getMessage());
        }
    }

    elseif ($action === 'return_request') {
        require_manage($can_manage);
        $req_id = (int)($data['id'] ?? 0);
        $items_data = $data['items'] ?? []; // [{id: item_id, condition: 'Good', remarks: '...'}]
        $remarks = trim($data['remarks'] ?? '');
        if ($req_id <= 0 || !is_array($items_data) || empty($items_data)) {
            fail_response('Request and returned item conditions are required.');
        }

        // Ensure columns exist (one-time check/add for safety)
        $res = $conn->query("SHOW COLUMNS FROM property_requests LIKE 'return_remarks'");
        if ($res->num_rows === 0) {
            $conn->query("ALTER TABLE property_requests ADD COLUMN return_remarks TEXT AFTER status");
        }
        $res = $conn->query("SHOW COLUMNS FROM property_request_items LIKE 'remarks'");
        if ($res->num_rows === 0) {
            $conn->query("ALTER TABLE property_request_items ADD COLUMN remarks TEXT AFTER condition_in");
        }

        $conn->begin_transaction();
        try {
            // Build actual return datetime
            $actual_date = valid_date_or_null($data['actual_return_date'] ?? null);
            $actual_time = valid_time_or_null($data['actual_return_time'] ?? null);
            if (!$actual_date || !$actual_time) {
                fail_response('Actual return date and time are required.');
            }
            $returned_at_dt = $actual_date . ' ' . $actual_time . ':00';

            $stmt = $conn->prepare("SELECT status FROM property_requests WHERE id = ? FOR UPDATE");
            $stmt->bind_param("i", $req_id);
            execute_stmt($stmt);
            $request = $stmt->get_result()->fetch_assoc();
            if (!$request || $request['status'] !== 'Active') {
                throw new Exception('Only active requests can be returned.');
            }

            foreach ($items_data as $entry) {
                $iid = (int)($entry['id'] ?? 0);
                $cond = pick_allowed($entry['condition'] ?? '', ['Good', 'Fair', 'Needs Repair', 'Damaged'], '');
                $item_remark = trim($entry['remarks'] ?? '');
                if ($iid <= 0 || $cond === '') {
                    throw new Exception('Each returned item needs a valid condition.');
                }

                $stmt = $conn->prepare("UPDATE property_request_items SET condition_in = ?, remarks = ?, returned_at = ? WHERE request_id = ? AND item_id = ?");
                $stmt->bind_param("sssii", $cond, $item_remark, $returned_at_dt, $req_id, $iid);
                execute_stmt($stmt);
                if ($stmt->affected_rows < 1) {
                    throw new Exception("Returned item $iid does not belong to this request.");
                }

                $next_status = in_array($cond, ['Needs Repair', 'Damaged'], true) ? 'In Repair' : 'Available';
                $stmt = $conn->prepare("UPDATE inventory_items SET availability_status = ?, condition_status = ? WHERE id = ?");
                $stmt->bind_param("ssi", $next_status, $cond, $iid);
                execute_stmt($stmt);
                log_transaction($conn, $user_id, 'UPDATE', 'INVENTORY', $iid, "Item returned on $returned_at_dt in $cond condition. Remarks: $item_remark. Request ID: $req_id");
            }

            $stmt = $conn->prepare("UPDATE property_requests SET status = 'Completed', return_remarks = ? WHERE id = ?");
            $stmt->bind_param("si", $remarks, $req_id);
            execute_stmt($stmt);

            $conn->commit();
            log_transaction($conn, $user_id, 'UPDATE', 'INVENTORY_REQUEST', $req_id, "Request completed. All items returned. General Remarks: $remarks");
            json_response(['success' => true, 'message' => 'Return processed successfully.']);
        } catch (Exception $e) {
            $conn->rollback();
            fail_response($e->getMessage());
        }
    }

    elseif ($action === 'cancel_request') {
        require_manage($can_manage);
        $req_id = (int)($data['id'] ?? 0);
        if ($req_id <= 0) {
            fail_response('Invalid request selected.');
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT status FROM property_requests WHERE id = ? FOR UPDATE");
            $stmt->bind_param("i", $req_id);
            execute_stmt($stmt);
            $request = $stmt->get_result()->fetch_assoc();
            if (!$request || $request['status'] !== 'Pending') {
                throw new Exception('Only pending requests can be cancelled.');
            }

            $stmt = $conn->prepare("UPDATE inventory_items SET availability_status = 'Available' WHERE id IN (SELECT item_id FROM property_request_items WHERE request_id = ?)");
            $stmt->bind_param("i", $req_id);
            execute_stmt($stmt);

            $stmt = $conn->prepare("UPDATE property_requests SET status = 'Cancelled' WHERE id = ?");
            $stmt->bind_param("i", $req_id);
            execute_stmt($stmt);

            $conn->commit();
            log_transaction($conn, $user_id, 'UPDATE', 'INVENTORY_REQUEST', $req_id, "Cancelled request ID: $req_id");
            json_response(['success' => true, 'message' => 'Borrowing request cancelled.']);
        } catch (Exception $e) {
            $conn->rollback();
            fail_response($e->getMessage());
        }
    }

    elseif ($action === 'restore_item') {
        require_delete($can_delete);
        $item_id = (int)($data['id'] ?? 0);
        if ($item_id <= 0) {
            fail_response('Invalid property selected.');
        }

        $stmt = $conn->prepare("UPDATE inventory_items SET is_archived = 0, archive_reason = NULL, archived_at = NULL, archived_by = NULL, availability_status = 'Available' WHERE id = ? AND is_archived = 1");
        $stmt->bind_param("i", $item_id);
        $stmt->execute();

        if ($stmt->affected_rows < 1) {
            fail_response('Property was not found in the scrapped archive.');
        }

        log_transaction($conn, $user_id, 'RESTORE', 'INVENTORY', $item_id, "Restored scrapped property ID: $item_id");
        json_response(['success' => true, 'message' => 'Property restored to the active ledger.']);
    }

    elseif ($action === 'permanent_delete') {
        require_delete($can_delete);
        $item_id = (int)($data['id'] ?? 0);
        if ($item_id <= 0) {
            fail_response('Invalid property selected.');
        }

        $stmt = $conn->prepare("SELECT item_name, item_code FROM inventory_items WHERE id = ? AND is_archived = 1");
        $stmt->bind_param("i", $item_id);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        if (!$item) {
            fail_response('Property was not found in the scrapped archive.');
        }

        $stmt = $conn->prepare("DELETE FROM inventory_items WHERE id = ? AND is_archived = 1");
        $stmt->bind_param("i", $item_id);
        if (!$stmt->execute()) {
            fail_response('Could not permanently delete this property. It may still be referenced by borrowing history.');
        }

        log_transaction($conn, $user_id, 'DELETE_PERMANENT', 'INVENTORY', $item_id, "Permanently deleted scrapped property: {$item['item_name']} ({$item['item_code']})");
        json_response(['success' => true, 'message' => 'Property permanently deleted.']);
    }

    else {
        fail_response('Unknown inventory action.', 404);
    }
} else {
    // GET ACTIONS
    if ($action === 'get_items') {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
        $offset = ($page - 1) * $limit;

        $search = trim($_GET['search'] ?? '');
        $category = trim($_GET['category'] ?? '');
        $status = trim($_GET['status'] ?? '');
        $sort_col = $_GET['sort'] ?? 'item_code';
        $sort_dir = strtoupper($_GET['dir'] ?? 'ASC');

        // Validation for sort columns to prevent SQL injection
        $allowed_sorts = ['item_code', 'item_name', 'availability_status', 'condition_status'];
        if (!in_array($sort_col, $allowed_sorts)) $sort_col = 'item_code';
        if ($sort_dir !== 'DESC') $sort_dir = 'ASC';

        $where = ["is_archived = 0"];
        $params = [];
        $types = "";

        if ($search !== '') {
            $where[] = "(item_name LIKE ? OR item_code LIKE ? OR serial_number LIKE ? OR brand LIKE ? OR color LIKE ?)";
            $like = "%$search%";
            $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $like;
            $types .= "sssss";
        }

        if ($category !== '') {
            $where[] = "category = ?";
            $params[] = $category;
            $types .= "s";
        }

        $summary_where = $where;
        $summary_params = $params;
        $summary_types = $types;

        if ($status !== '') {
            $where[] = "availability_status = ?";
            $params[] = $status;
            $types .= "s";
        }

        $where_clause = implode(" AND ", $where);

        // Count total
        $count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM inventory_items WHERE $where_clause");
        if ($types !== '') $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_records = $count_stmt->get_result()->fetch_assoc()['total'];
        $total_pages = $limit > 0 ? ceil($total_records / $limit) : 1;

        $summary_clause = implode(" AND ", $summary_where);
        $summary_stmt = $conn->prepare("
            SELECT availability_status, COUNT(*) as total
            FROM inventory_items
            WHERE $summary_clause
            GROUP BY availability_status
        ");
        if ($summary_types !== '') $summary_stmt->bind_param($summary_types, ...$summary_params);
        $summary_stmt->execute();
        $status_counts = ['Available' => 0, 'Reserved' => 0, 'Borrowed' => 0, 'In Repair' => 0];
        $summary_res = $summary_stmt->get_result();
        while ($row = $summary_res->fetch_assoc()) {
            $status_counts[$row['availability_status']] = (int)$row['total'];
        }

        // Fetch data
        $sql = "SELECT * FROM inventory_items WHERE $where_clause ORDER BY $sort_col $sort_dir";
        if ($limit > 0) {
            $sql .= " LIMIT ? OFFSET ?";
            $final_params = array_merge($params, [$limit, $offset]);
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types . "ii", ...$final_params);
        } else {
            $stmt = $conn->prepare($sql);
            if ($types !== '') $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $items = [];
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) $items[] = $row;

        echo json_encode([
            'success' => true,
            'data' => $items,
            'current_page' => $page,
            'total_pages' => $total_pages,
            'total_records' => $total_records,
            'status_counts' => $status_counts
        ]);
    }

    elseif ($action === 'get_requests') {
        $res = $conn->query("
            SELECT r.*,
            u.username as created_by_name,
            (SELECT COUNT(*) FROM property_request_items WHERE request_id = r.id) as item_count,
            CASE
                WHEN r.borrower_type = 'Member' THEN (SELECT CONCAT(first_name, ' ', last_name) FROM members WHERE id = r.borrower_id)
                WHEN r.borrower_type = 'Organization' THEN (SELECT organization_name FROM organizations WHERE id = r.borrower_id)
                WHEN r.borrower_type = 'Staff' THEN (SELECT full_name FROM users WHERE id = r.borrower_id)
            END as borrower_name
            FROM property_requests r
            LEFT JOIN users u ON r.created_by = u.id
            ORDER BY r.created_at DESC
        ");
        $reqs = []; while ($row = $res->fetch_assoc()) $reqs[] = $row;
        echo json_encode(['success' => true, 'data' => $reqs]);
    }

    elseif ($action === 'get_request_details') {
        $id = (int)($_GET['id'] ?? 0);
        $stmt = $conn->prepare("
            SELECT ri.*, i.item_name, i.item_code, i.serial_number, i.brand, i.color, i.category
            FROM property_request_items ri
            JOIN inventory_items i ON ri.item_id = i.id
            WHERE ri.request_id = ?
        ");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $items = []; while ($row = $res->fetch_assoc()) $items[] = $row;
        echo json_encode(['success' => true, 'data' => $items]);
    }

    elseif ($action === 'get_item_history') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) fail_response('Invalid property ID');

        $sql = "
            (SELECT 
                'BORROW' as action_type,
                CONCAT(r.pickup_date, ' ', IFNULL(r.pickup_time, '00:00:00')) as created_at,
                CASE
                    WHEN r.borrower_type = 'Member' THEN (SELECT CONCAT(first_name, ' ', last_name) FROM members WHERE id = r.borrower_id)
                    WHEN r.borrower_type = 'Organization' THEN (SELECT organization_name FROM organizations WHERE id = r.borrower_id)
                    WHEN r.borrower_type = 'Staff' THEN (SELECT full_name FROM users WHERE id = r.borrower_id)
                END as actor_name,
                CONCAT('Borrowed for <b>', r.purpose, '</b> (<b>', r.request_code, '</b>) at <b>', r.location, '</b>. Condition Out: <b>', ri.condition_out, '</b>') as description,
                r.created_at as sort_date
            FROM property_request_items ri
            JOIN property_requests r ON ri.request_id = r.id
            WHERE ri.item_id = ?)
            
            UNION ALL
            
            (SELECT 
                'RETURN' as action_type,
                ri.returned_at as created_at,
                CASE
                    WHEN r.borrower_type = 'Member' THEN (SELECT CONCAT(first_name, ' ', last_name) FROM members WHERE id = r.borrower_id)
                    WHEN r.borrower_type = 'Organization' THEN (SELECT organization_name FROM organizations WHERE id = r.borrower_id)
                    WHEN r.borrower_type = 'Staff' THEN (SELECT full_name FROM users WHERE id = r.borrower_id)
                END as actor_name,
                CONCAT('Returned from <b>', r.request_code, '</b> in <b>', ri.condition_in, '</b> condition. ', IFNULL(CONCAT('Remarks: <b>', ri.remarks, '</b>'), '')) as description,
                ri.returned_at as sort_date
            FROM property_request_items ri
            JOIN property_requests r ON ri.request_id = r.id
            WHERE ri.item_id = ? AND ri.returned_at IS NOT NULL)
            
            UNION ALL
            
            (SELECT 
                l.action_type,
                l.created_at,
                u.username as actor_name,
                l.description,
                l.created_at as sort_date
            FROM transaction_logs l
            JOIN users u ON l.user_id = u.id
            WHERE l.module = 'INVENTORY' AND l.target_id = ? 
              AND l.description NOT LIKE 'Item returned in %'
              AND l.description NOT LIKE 'Scrapped item ID: %')
              
            ORDER BY sort_date DESC
        ";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iii", $id, $id, $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $logs = []; while ($row = $res->fetch_assoc()) $logs[] = $row;
        json_response(['success' => true, 'data' => $logs]);
    }

    elseif ($action === 'get_borrowers') {
        $members = []; $res = $conn->query("SELECT id, first_name, last_name FROM members WHERE is_deleted = 0");
        while ($row = $res->fetch_assoc()) $members[] = $row;
        $orgs = []; $res = $conn->query("SELECT id, organization_name FROM organizations WHERE is_deleted = 0");
        while ($row = $res->fetch_assoc()) $orgs[] = $row;
        $staff = []; $res = $conn->query("SELECT id, full_name as username FROM users");
        while ($row = $res->fetch_assoc()) $staff[] = $row;
        echo json_encode(['success' => true, 'members' => $members, 'organizations' => $orgs, 'staff' => $staff]);
    }

    elseif ($action === 'get_unique_names') {
        $res = $conn->query("SELECT DISTINCT item_name FROM inventory_items WHERE is_archived = 0 ORDER BY item_name ASC");
        $names = []; while ($row = $res->fetch_assoc()) $names[] = $row['item_name'];
        echo json_encode(['success' => true, 'data' => $names]);
    }

    elseif ($action === 'get_next_tag') {
        echo json_encode(['success' => true, 'tag' => generateNextTag($conn)]);
    }

    elseif ($action === 'get_archived') {
        $res = $conn->query("
            SELECT i.*, u.username AS archived_by_name
            FROM inventory_items i
            LEFT JOIN users u ON i.archived_by = u.id
            WHERE i.is_archived = 1
            ORDER BY i.archived_at DESC, i.id DESC
        ");

        $items = [];
        while ($row = $res->fetch_assoc()) $items[] = $row;
        echo json_encode(['success' => true, 'data' => $items]);
    }
    else {
        fail_response('Unknown inventory action.', 404);
    }
}
