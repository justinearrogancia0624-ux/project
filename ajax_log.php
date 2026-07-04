<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit();
}

$action = $_POST['action'] ?? '';
$details = $_POST['details'] ?? '';

if ($action === 'PRINT_LIST') {
    log_transaction($conn, $_SESSION['user_id'], 'PRINT', 'MEMBERS', null, "Printed membership directory list" . ($details ? ": $details" : ""));
    echo json_encode(['status' => 'success']);
} else {
    http_response_code(400);
}
?>