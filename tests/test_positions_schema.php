<?php
include 'config.php';

function testSchema($conn) {
    echo "Testing Officer Positions Schema...\n";
    
    // Check if officer_positions table exists
    $res = $conn->query("SHOW TABLES LIKE 'officer_positions'");
    if (!$res || $res->num_rows === 0) {
        echo "FAILED: Table 'officer_positions' does not exist.\n";
        $failed = true;
    } else {
        echo "SUCCESS: Table 'officer_positions' exists.\n";
    }

    // Check if members table has position_id column
    $res = $conn->query("SHOW COLUMNS FROM members LIKE 'position_id'");
    if (!$res || $res->num_rows === 0) {
        echo "FAILED: Column 'position_id' does not exist in 'members' table.\n";
        $failed = true;
    } else {
        echo "SUCCESS: Column 'position_id' exists in 'members' table.\n";
    }

    // Check if member_organizations table has position_id column
    $res = $conn->query("SHOW COLUMNS FROM member_organizations LIKE 'position_id'");
    if (!$res || $res->num_rows === 0) {
        echo "FAILED: Column 'position_id' does not exist in 'member_organizations' table.\n";
        $failed = true;
    } else {
        echo "SUCCESS: Column 'position_id' exists in 'member_organizations' table.\n";
    }
    
    if (isset($failed)) {
        exit(1);
    }
    echo "Schema Test PASSED.\n";
}

testSchema($conn);
?>