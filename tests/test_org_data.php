<?php
// Simple test script for Organizations
include 'config.php';

function testHierarchyData($conn) {
    echo "Testing Hierarchy Data Fetching...\n";
    
    // Test: Fetch Commissions
    $res = $conn->query("SELECT * FROM organizations WHERE is_deleted = 0 AND parent_id IS NULL");
    if (!$res) {
        die("FAILED: Could not fetch commissions.\n");
    }
    echo "Found " . $res->num_rows . " commissions.\n";

    // Test: Fetch Ministries for first commission
    $comm = $res->fetch_assoc();
    if ($comm) {
        $cid = $comm['id'];
        $res_subs = $conn->query("SELECT * FROM organizations WHERE parent_id = $cid AND is_deleted = 0");
        echo "Found " . $res_subs->num_rows . " ministries for commission " . $comm['organization_name'] . ".\n";
    }
    
    echo "Hierarchy Data Fetching Test PASSED.\n";
}

testHierarchyData($conn);
?>