<?php
// Unit and Integration Tests for User Overhaul and Scoped Property Requests
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'config.php';

echo "=============================================\n";
echo "Running Scoping and Property Request Tests...\n";
echo "=============================================\n\n";

// Helper to assert condition
function assert_test($condition, $message) {
    if ($condition) {
        echo "SUCCESS: $message\n";
    } else {
        echo "FAILED: $message\n";
        exit(1);
    }
}

// ---------------------------------------------------------
// 1. Setup Test Organizations & Commission Hierarchy
// ---------------------------------------------------------
echo "Setting up temporary test organizations...\n";
$conn->query("DELETE FROM organizations WHERE organization_name LIKE 'TEST_COMM%' OR organization_name LIKE 'TEST_ORG%'");

// Insert Test Commission
$conn->query("INSERT INTO organizations (organization_name, parent_id, membership_type, is_active, is_sample) VALUES ('TEST_COMMISSION_A', NULL, 'current', 1, 1)");
$comm_a_id = $conn->insert_id;

// Insert Test Org under Commission A
$conn->query("INSERT INTO organizations (organization_name, parent_id, membership_type, is_active, is_sample) VALUES ('TEST_ORG_UNDER_A', $comm_a_id, 'current', 1, 1)");
$org_under_a_id = $conn->insert_id;

// Insert Test Commission B (independent)
$conn->query("INSERT INTO organizations (organization_name, parent_id, membership_type, is_active, is_sample) VALUES ('TEST_COMMISSION_B', NULL, 'current', 1, 1)");
$comm_b_id = $conn->insert_id;

// Insert Test Org under Commission B
$conn->query("INSERT INTO organizations (organization_name, parent_id, membership_type, is_active, is_sample) VALUES ('TEST_ORG_UNDER_B', $comm_b_id, 'current', 1, 1)");
$org_under_b_id = $conn->insert_id;

assert_test($comm_a_id > 0 && $org_under_a_id > 0 && $comm_b_id > 0 && $org_under_b_id > 0, "Created test organizations.");

// ---------------------------------------------------------
// 2. Unit Tests: can_write_to_org() Scoping Logic
// ---------------------------------------------------------
echo "\nTesting can_write_to_org() logic...\n";

// Start Session Mocking

// Case A: Superadmin session -> Should write everywhere
$_SESSION['role'] = 'superadmin';
$_SESSION['org_type'] = null;
$_SESSION['org_id'] = null;
assert_test(can_write_to_org($conn, $comm_a_id), "Superadmin can write to Test Commission A");
assert_test(can_write_to_org($conn, $org_under_b_id), "Superadmin can write to Test Org under B");

// Case B: Admin session -> Should write everywhere
$_SESSION['role'] = 'admin';
$_SESSION['org_type'] = null;
$_SESSION['org_id'] = null;
assert_test(can_write_to_org($conn, $comm_b_id), "Admin can write to Test Commission B");
assert_test(can_write_to_org($conn, $org_under_a_id), "Admin can write to Test Org under A");

// Case C: Scoped head of Commission A -> Should write to Commission A and Org under A, but NOT B
$_SESSION['role'] = 'head';
$_SESSION['org_type'] = 'commission';
$_SESSION['org_id'] = $comm_a_id;
assert_test(can_write_to_org($conn, $comm_a_id), "Head of Comm A can write to Comm A directly");
assert_test(can_write_to_org($conn, $org_under_a_id), "Head of Comm A can write to Org under A (child)");
assert_test(!can_write_to_org($conn, $comm_b_id), "Head of Comm A CANNOT write to Comm B");
assert_test(!can_write_to_org($conn, $org_under_b_id), "Head of Comm A CANNOT write to Org under B");

// Case D: Scoped staff of Org under A -> Should write to Org under A only, NOT parent Commission A, NOT B
$_SESSION['role'] = 'staff';
$_SESSION['org_type'] = 'organization';
$_SESSION['org_id'] = $org_under_a_id;
assert_test(can_write_to_org($conn, $org_under_a_id), "Staff of Org A can write to Org A");
assert_test(!can_write_to_org($conn, $comm_a_id), "Staff of Org A CANNOT write to parent Commission A");
assert_test(!can_write_to_org($conn, $org_under_b_id), "Staff of Org A CANNOT write to Org B");

// ---------------------------------------------------------
// 3. Property Requests Flow Integration Tests
// ---------------------------------------------------------
echo "\nTesting Property Request lifecycle...\n";

// Set up a test item in inventory
$conn->query("DELETE FROM inventory_items WHERE item_name = 'TEST_ITEM_FOR_REQUEST'");
$conn->query("INSERT INTO inventory_items (item_name, item_code, category, availability_status, condition_status, is_sample) VALUES ('TEST_ITEM_FOR_REQUEST', 'TEST-REQ-01', 'AV/IT', 'Available', 'Good', 1)");
$item_id = $conn->insert_id;
assert_test($item_id > 0, "Created test property item.");

// Fetch an existing user to act as requester and reviewer
$user_res = $conn->query("SELECT id FROM users LIMIT 1");
$user_row = $user_res->fetch_assoc();
$test_user_id = $user_row ? (int)$user_row['id'] : 1;

// Step 3.1: Create Request (Status = pending)
$conn->query("INSERT INTO inventory_requests (item_id, requested_by, request_type, request_notes, status) VALUES ($item_id, $test_user_id, 'borrow', 'Test borrowing notes', 'pending')");
$request_id = $conn->insert_id;
assert_test($request_id > 0, "Created pending borrow request for test item.");

// Step 3.2: Verify Request Status
$req_res = $conn->query("SELECT status FROM inventory_requests WHERE id = $request_id");
$req_row = $req_res->fetch_assoc();
assert_test($req_row['status'] === 'pending', "Request is initially marked as 'pending'.");

// Step 3.3: Approve request (simulate approval logic)
$conn->begin_transaction();
try {
    // 1. Update Request status to approved
    $stmt = $conn->prepare("UPDATE inventory_requests SET status = 'approved', reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
    $stmt->bind_param("ii", $test_user_id, $request_id);
    $stmt->execute();

    // 2. Update item to Borrowed
    $stmt = $conn->prepare("UPDATE inventory_items SET availability_status = 'Borrowed' WHERE id = ?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();

    // 3. Log into inventory_logs
    $stmt = $conn->prepare("INSERT INTO inventory_logs (item_id, borrower_type, borrower_id, borrowed_date, released_by, notes) VALUES (?, 'Staff', ?, NOW(), ?, ?)");
    $notes = "Approved Borrow Request #$request_id";
    $stmt->bind_param("iiis", $item_id, $test_user_id, $test_user_id, $notes);
    $stmt->execute();

    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
    assert_test(false, "Failed to execute approval transaction: " . $e->getMessage());
}

// Verify Item Status and Logs
$item_check = $conn->query("SELECT availability_status FROM inventory_items WHERE id = $item_id")->fetch_assoc();
assert_test($item_check['availability_status'] === 'Borrowed', "Item status transitioned to 'Borrowed'.");

$log_check = $conn->query("SELECT id FROM inventory_logs WHERE item_id = $item_id AND borrower_id = $test_user_id")->fetch_assoc();
assert_test($log_check !== null, "Inventory log correctly created for the borrow operation.");

// ---------------------------------------------------------
// 4. Cleanup Test Data
// ---------------------------------------------------------
echo "\nCleaning up test database records...\n";
$conn->query("DELETE FROM inventory_logs WHERE item_id = $item_id");
$conn->query("DELETE FROM inventory_requests WHERE id = $request_id");
$conn->query("DELETE FROM inventory_items WHERE id = $item_id");
$conn->query("DELETE FROM organizations WHERE id IN ($comm_a_id, $org_under_a_id, $comm_b_id, $org_under_b_id)");

echo "\n=============================================\n";
echo "ALL TESTS PASSED SUCCESSFULLY!\n";
echo "=============================================\n";
?>
