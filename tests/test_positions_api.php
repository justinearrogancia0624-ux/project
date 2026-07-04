<?php
// Quiet test for AJAX API
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

include 'config.php';

function testAPI($conn) {
    echo "Testing Positions AJAX API...\n";
    
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    $_SESSION['user_id'] = 1;
    $_SESSION['role'] = 'admin';

    $_REQUEST['action'] = 'fetch';
    
    ob_start();
    include 'ajax_positions.php';
    $output = ob_get_clean();
    
    // Find the JSON part in case of extra output
    if (preg_match('/\{.*\}/', $output, $matches)) {
        $data = json_decode($matches[0], true);
    } else {
        $data = null;
    }

    if ($data && isset($data['success']) && $data['success']) {
        echo "SUCCESS: API Fetch works.\n";
    } else {
        echo "FAILED: API Fetch failed or malformed output.\n";
        echo "Output was: $output\n";
        exit(1);
    }

    echo "API Test PASSED.\n";
}

testAPI($conn);
?>