<?php
session_start();
include 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$org_id = (int)($_GET['org_id'] ?? 0);
$action = $_GET['action'] ?? 'fetch';

if ($action === 'update_order') {
    if (!in_array($_SESSION['role'], ['admin', 'superadmin', 'head'])) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    if ($org_id <= 0 || !can_write_to_org($conn, $org_id)) {
        echo json_encode(['success' => false, 'message' => 'You are not authorized to reorder officers for this organization.']);
        exit();
    }
    
    $order_data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($order_data)) {
        echo json_encode(['success' => false, 'message' => 'Invalid data']);
        exit();
    }
    
    foreach ($order_data as $item) {
        $mo_id = (int)$item['mo_id'];
        $new_order = (int)$item['sort_order'];

        $accessible_org_ids = get_accessible_org_ids($conn);
        if ($accessible_org_ids === null) {
            $stmt = $conn->prepare("UPDATE member_organizations SET sort_order = ? WHERE id = ?");
            $stmt->bind_param("ii", $new_order, $mo_id);
        } else {
            $scope_sql = empty($accessible_org_ids) ? "0" : implode(',', array_map('intval', $accessible_org_ids));
            $stmt = $conn->prepare("UPDATE member_organizations SET sort_order = ? WHERE id = ? AND organization_id IN ($scope_sql)");
            $stmt->bind_param("ii", $new_order, $mo_id);
        }
        $stmt->execute();
    }
    
    echo json_encode(['success' => true]);
    exit();
}

if ($org_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid Organization ID']);
    exit();
}

// Check if this is a Commission (parent_id IS NULL)
$check_stmt = $conn->prepare("SELECT organization_name, parent_id FROM organizations WHERE id = ?");
$check_stmt->bind_param("i", $org_id);
$check_stmt->execute();
$org_info = $check_stmt->get_result()->fetch_assoc();

if (!$org_info) {
    echo json_encode(['success' => false, 'message' => 'Organization not found']);
    exit();
}

$is_commission = ($org_info['parent_id'] === null);

// Query to fetch officers only. If commission, include sub-ministry officers.
$query = "
    SELECT m.id, m.first_name, m.last_name, m.picture, mo.position_held, mo.is_primary, o.organization_name as group_name, mo.id as mo_id, mo.sort_order, p.name as position_name, p.default_rank
    FROM members m
    JOIN member_organizations mo ON m.id = mo.member_id
    JOIN organizations o ON mo.organization_id = o.id
    LEFT JOIN officer_positions p ON mo.position_id = p.id
    WHERE m.is_deleted = 0 AND mo.membership_type = 'current'
    AND mo.position_id IS NOT NULL AND mo.position_id != 0
    AND (" . ($is_commission ? "o.id = ? OR o.parent_id = ?" : "o.id = ?") . ")
    ORDER BY " . ($is_commission ? "o.parent_id IS NOT NULL ASC, o.organization_name ASC, " : "") . "
    COALESCE(p.default_rank, 99) ASC,
    mo.sort_order ASC,
    m.last_name ASC
";

$stmt = $conn->prepare($query);
if ($is_commission) {
    $stmt->bind_param("ii", $org_id, $org_id);
} else {
    $stmt->bind_param("i", $org_id);
}
$stmt->execute();
$res = $stmt->get_result();

$members = [];
while ($row = $res->fetch_assoc()) {
    $members[] = [
        'id' => $row['id'],
        'mo_id' => $row['mo_id'],
        'name' => $row['first_name'] . ' ' . $row['last_name'],
        'picture' => $row['picture'] ?: 'userProfileicon.png',
        'role' => strtoupper($row['position_name'] ?: $row['position_held'] ?: 'Officer'),
        'position_name' => $row['position_name'] ?: '',
        'rank' => (int)$row['default_rank'],
        'is_primary' => (bool)$row['is_primary'],
        'group' => $row['group_name'],
        'sort_order' => (int)$row['sort_order']
    ];
}

echo json_encode([
    'success' => true,
    'org_name' => $org_info['organization_name'],
    'is_commission' => $is_commission,
    'members' => $members
]);
?>
