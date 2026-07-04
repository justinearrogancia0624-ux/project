<?php
/**
 * Diagnostic script for Profile Photos (uploads directory)
 * Use this to verify file existence and permissions on the server.
 */
session_start();
include 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'superadmin') {
    die('Access denied. Superadmin only.');
}

$target_dir = __DIR__ . '/uploads';
echo "<h2>Uploads Directory Diagnostic</h2>";
echo "Root Path: " . __DIR__ . "<br>";
echo "Uploads Path: " . $target_dir . "<br><br>";

if (!is_dir($target_dir)) {
    echo "<span style='color:red;'>[ERROR] Uploads directory does not exist!</span> Attempting to create...<br>";
    if (mkdir($target_dir, 0755, true)) {
        echo "<span style='color:green;'>[SUCCESS] Created directory with 0755 permissions.</span><br>";
    } else {
        echo "<span style='color:red;'>[FAILED] Could not create directory. Check parent folder permissions.</span><br>";
    }
} else {
    echo "<span style='color:green;'>[OK] Uploads directory exists.</span><br>";
    $perms = substr(sprintf('%o', fileperms($target_dir)), -4);
    echo "Permissions: $perms (Recommended: 0755)<br>";
    
    if (!is_writable($target_dir)) {
        echo "<span style='color:red;'>[ERROR] Directory is NOT writable!</span><br>";
    } else {
        echo "<span style='color:green;'>[OK] Directory is writable.</span><br>";
    }
}

echo "<h3>Files in Uploads:</h3>";
$files = array_diff(scandir($target_dir), array('..', '.', '.DS_Store'));
if (empty($files)) {
    echo "No files found.<br>";
} else {
    echo "<table border='1' cellpadding='5' style='border-collapse:collapse;'>";
    echo "<tr><th>Filename</th><th>Size</th><th>Permissions</th><th>Readable?</th></tr>";
    foreach ($files as $file) {
        $path = $target_dir . '/' . $file;
        $fperms = substr(sprintf('%o', fileperms($path)), -4);
        $is_readable = is_readable($path) ? "Yes" : "No";
        $size = round(filesize($path) / 1024, 2) . ' KB';
        echo "<tr><td>$file</td><td>$size</td><td>$fperms</td><td>$is_readable</td></tr>";
    }
    echo "</table>";
}

echo "<h3>Database Check (Member #201):</h3>";
$res = $conn->query("SELECT picture FROM members WHERE id = 201");
if ($row = $res->fetch_assoc()) {
    $pic = $row['picture'];
    echo "DB Value: " . ($pic ?: 'NULL') . "<br>";
    if ($pic) {
        $path = $target_dir . '/' . $pic;
        if (file_exists($path)) {
            echo "<span style='color:green;'>[OK] File exists on disk.</span><br>";
        } else {
            echo "<span style='color:red;'>[ERROR] File missing from disk!</span><br>";
        }
    }
} else {
    echo "Member #201 not found in DB.<br>";
}

echo "<br><a href='members.php'>Back to Dashboard</a>";
?>