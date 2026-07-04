<?php
require_once 'config.php';
session_start();

$user_role = $_SESSION['role'] ?? 'staff';
if (!in_array($user_role, ['superadmin', 'admin', 'head'], true)) {
    http_response_code(403);
    echo json_encode([]);
    exit();
}

$type = $_GET['type'] ?? '';
if (!in_array($type, ['commission', 'organization'], true)) {
    echo json_encode([]);
    exit();
}

if ($type === 'commission') {
    // Commissions have no parent
    $stmt = $conn->prepare(
        "SELECT id, organization_name FROM organizations
         WHERE parent_id IS NULL AND is_deleted = 0 AND is_active = 1
         ORDER BY organization_name ASC"
    );
} else {
    // Organizations/ministries have a parent commission
    // If session is a commission head, filter to their commission's children only
    if ($user_role === 'head' && ($_SESSION['org_type'] ?? '') === 'commission') {
        $parent_id = (int)$_SESSION['org_id'];
        $stmt = $conn->prepare(
            "SELECT id, organization_name FROM organizations
             WHERE parent_id = ? AND is_deleted = 0 AND is_active = 1
             ORDER BY organization_name ASC"
        );
        $stmt->bind_param("i", $parent_id);
    } else {
        $stmt = $conn->prepare(
            "SELECT id, organization_name FROM organizations
             WHERE parent_id IS NOT NULL AND is_deleted = 0 AND is_active = 1
             ORDER BY organization_name ASC"
        );
    }
}

$stmt->execute();
$result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
header('Content-Type: application/json');
echo json_encode($result);
?>
