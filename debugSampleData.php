<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
if (!in_array($user_role, ['admin', 'superadmin'], true)) {
    header("Location: main.php");
    exit();
}

$is_disabled = (!defined('DEBUG_SAMPLE_DATA_ENABLED') || !DEBUG_SAMPLE_DATA_ENABLED);

if (!$is_disabled) {
    set_time_limit(600);
}

$message = '';

if ($is_disabled) {
    $message = "<div class='alert alert-danger shadow-sm'><i class='bi bi-exclamation-octagon-fill me-2'></i> <strong>Debug Suite Disabled</strong><br>The sample data generation tool is currently disabled in the configuration. Please enable DEBUG_SAMPLE_DATA_ENABLED in config.php to use this feature.</div>";
}

// Helper to seed events
function seed_sample_events($conn, $user_id, $count = 60) {
    $event_types = ['general', 'commission', 'organization'];
    $titles = ['GATHERING', 'MEETING', 'SEMINAR', 'GENERAL ASSEMBLY', 'FESTIVAL', 'PRAYER VIGIL', 'OUTREACH', 'BIBLE STUDY'];
    $adjectives = ['MONTHLY', 'ANNUAL', 'SPECIAL', 'URGENT', 'YOUTH', 'PARISH', 'COMMUNITY'];
    
    $org_res = $conn->query("SELECT id FROM organizations WHERE is_deleted = 0 LIMIT 20");
    $org_ids = [];
    while($o = $org_res->fetch_assoc()) $org_ids[] = $o['id'];

    $mem_res = $conn->query("SELECT id FROM members WHERE is_deleted = 0 LIMIT 100");
    $mem_ids = [];
    while($m = $mem_res->fetch_assoc()) $mem_ids[] = $m['id'];

    for ($e = 1; $e <= $count; $e++) {
        $e_name = strtoupper($adjectives[array_rand($adjectives)] . " " . $titles[array_rand($titles)] . " " . str_pad($e, 3, '0', STR_PAD_LEFT));
        $type = $event_types[array_rand($event_types)];
        
        if ($e <= ($count * 0.4)) {
            $day_offset = rand(-45, -1); // DONE
        } elseif ($e <= ($count * 0.6)) {
            $day_offset = 0; // ONGOING
        } else {
            $day_offset = rand(1, 45); // UPCOMING
        }
        
        $date = date('Y-m-d', strtotime("$day_offset days"));
        
        $targets = "";
        if ($type !== 'general' && !empty($org_ids)) {
            $t_count = rand(1, 3);
            $t_keys = (array)array_rand($org_ids, $t_count);
            $t_vals = [];
            foreach($t_keys as $k) $t_vals[] = $org_ids[$k];
            $targets = implode(',', $t_vals);
        }

        $stmt = $conn->prepare("INSERT INTO events (event_name, event_date, end_date, start_time, end_time, event_type, target_organizations, created_by, is_sample) VALUES (?, ?, ?, '08:00:00', '17:00:00', ?, ?, ?, 1)");
        $stmt->bind_param("sssssi", $e_name, $date, $date, $type, $targets, $user_id);
        $stmt->execute();
        $eid = $conn->insert_id;

        if ($day_offset <= 0 && !empty($mem_ids)) {
            $num_att = rand(5, 30);
            shuffle($mem_ids);
            for ($a = 0; $a < $num_att; $a++) {
                $mid = $mem_ids[$a];
                $conn->query("INSERT IGNORE INTO attendance (event_id, member_id, checked_in_by) VALUES ($eid, $mid, $user_id)");
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$is_disabled) {
    if (isset($_POST['activate_samples'])) {
        // 0. Full System Reset (Cleanup)
        $conn->query("DELETE FROM member_trainings WHERE member_id IN (SELECT id FROM members WHERE is_sample = 1)");
        $conn->query("DELETE FROM attendance WHERE event_id IN (SELECT id FROM events WHERE is_sample = 1) OR member_id IN (SELECT id FROM members WHERE is_sample = 1)");
        $conn->query("DELETE FROM member_organizations WHERE member_id IN (SELECT id FROM members WHERE is_sample = 1)");
        $conn->query("DELETE FROM inventory_logs WHERE item_id IN (SELECT id FROM inventory_items WHERE is_sample = 1)");
        $conn->query("DELETE FROM inventory_items WHERE is_sample = 1");
        $conn->query("DELETE FROM members WHERE is_sample = 1");
        $conn->query("DELETE FROM organizations WHERE is_sample = 1");
        $conn->query("DELETE FROM events WHERE is_sample = 1");
        $conn->query("DELETE FROM officer_positions WHERE is_sample = 1");

        // 1. Officer Positions Hierarchy
        $pos_hierarchy = [
            ['name' => 'CHAIRMAN', 'rank' => 1, 'parent' => null, 'type' => 'both'],
            ['name' => 'VICE CHAIRMAN', 'rank' => 2, 'parent' => 'CHAIRMAN', 'type' => 'both'],
            ['name' => 'SECRETARY', 'rank' => 3, 'parent' => null, 'type' => 'both'],
            ['name' => 'ASSISTANT SECRETARY', 'rank' => 4, 'parent' => 'SECRETARY', 'type' => 'both'],
            ['name' => 'TREASURER', 'rank' => 3, 'parent' => null, 'type' => 'both'],
            ['name' => 'ASSISTANT TREASURER', 'rank' => 4, 'parent' => 'TREASURER', 'type' => 'both'],
            ['name' => 'AUDITOR', 'rank' => 5, 'parent' => 'TREASURER', 'type' => 'both'],
            ['name' => 'PRO', 'rank' => 6, 'parent' => null, 'type' => 'both'],
        ];

        $pos_ids = [];
        foreach ($pos_hierarchy as $p) {
            $parent_id = ($p['parent'] && isset($pos_ids[$p['parent']])) ? $pos_ids[$p['parent']] : 'NULL';
            $conn->query("INSERT INTO officer_positions (name, position_type, default_rank, parent_id, is_sample) VALUES ('{$p['name']}', '{$p['type']}', {$p['rank']}, $parent_id, 1)");
            $pos_ids[$p['name']] = $conn->insert_id;
        }

        // 2. Organizations (Commissions & Ministries)
        $subjects = ['LITURGY', 'SERVICE', 'FORMATION', 'YOUTH', 'FAMILY', 'LIFE', 'EVANGELIZATION', 'SOCIAL COMM'];
        $all_org_ids = [];
        $commission_ids = [];
        for ($c = 0; $c < count($subjects); $c++) {
            $c_name = strtoupper("COMMISSION ON " . $subjects[$c]);
            $conn->query("INSERT INTO organizations (organization_name, parent_id, membership_type, is_active, is_sample) VALUES ('$c_name', NULL, 'current', 1, 1)");
            $cid = $conn->insert_id;
            $all_org_ids[] = $cid;
            $commission_ids[] = $cid;
            for ($s = 1; $s <= 3; $s++) {
                $s_name = strtoupper($subjects[$c] . " MINISTRY GROUP $s");
                $conn->query("INSERT INTO organizations (organization_name, parent_id, membership_type, is_active, is_sample) VALUES ('$s_name', $cid, 'current', 1, 1)");
                $all_org_ids[] = $conn->insert_id;
            }
        }

        // 3. Members
        $fnames = ['JUAN', 'MARIA', 'JOSE', 'ANA', 'ANTONIO', 'CARLA', 'LEO', 'GRACE', 'MARK', 'ELENA', 'RICARDO', 'BEATRIZ', 'MANUEL', 'LIZA', 'GREG', 'MAY'];
        $lnames = ['DELA CRUZ', 'REYES', 'SANTOS', 'LOPEZ', 'GARCIA', 'MENDOZA', 'SARMIENTO', 'VILLANUEVA', 'BAUTISTA', 'TORRES', 'DIMAGIBA'];
        $kawans = ['1A', '1B', '2A', '2B', '3A', '3B', '4A', '4B', '5A', '5B', '6A', '6B', 'NONE'];
        $professions = ['TEACHER', 'ENGINEER', 'NURSE', 'DOCTOR', 'DRIVER', 'BUSINESSMAN', 'CLERK', 'FARMER', 'HOUSEWIFE'];
        
        $stmt = $conn->prepare("INSERT INTO members (
            first_name, last_name, middle_name, nickname, current_address, contact_no, sex, email, 
            religion, emergency_contact_person, emergency_contact_no, date_of_birth, place_of_birth, 
            company_name, profession, company_address, education_post_grad, education_college, 
            education_highschool, is_sample, purok, qr_token, data_privacy_ack
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, 1)");

        $member_ids_for_assignment = []; // Store IDs of all members for later assignment
        for ($m = 1; $m <= 300; $m++) {
            $fn = $fnames[array_rand($fnames)];
            $ln = $lnames[array_rand($lnames)];
            $mn = chr(rand(65, 90)) . ".";
            $nick = substr($fn, 0, 1) . substr($ln, 0, 1) . $m;
            $addr = "SAMPLE ST. BLK $m, PHC COMMUNITY";
            $contact = "09" . rand(100000000, 999999999);
            $sex = (rand(0,1) == 0) ? 'MALE' : 'FEMALE';
            $email = strtolower($fn) . $m . "@example.ph";
            $dob = rand(1970, 2005) . "-" . str_pad(rand(1,12), 2, '0', STR_PAD_LEFT) . "-" . str_pad(rand(1,28), 2, '0', STR_PAD_LEFT);
            $kawan = $kawans[array_rand($kawans)];
            $qr = hash('sha256', "MEMBER_$m" . time());
            $prof = $professions[array_rand($professions)];
            $rel = "ROMAN CATHOLIC";
            $pg = rand(0,1); $col = 1; $hs = 1;

            $stmt->bind_param("ssssssssssssssssiiiss", 
                $fn, $ln, $mn, $nick, $addr, $contact, $sex, $email, 
                $rel, $nick, $contact, $dob, $rel, 
                $rel, $prof, $addr, $pg, $col, 
                $hs, $kawan, $qr
            );
            $stmt->execute();
            $mid = $conn->insert_id;
            $member_ids_for_assignment[] = $mid;

            // Seed 1 training for some
            if ($m % 3 == 0) {
                $t_name = "LEADERSHIP TRAINING LEVEL " . rand(1, 3);
                $conn->query("INSERT INTO member_trainings (member_id, training_name, inclusive_dates, sponsored_by) VALUES ($mid, '$t_name', '2024-05', 'PHC PARISH')");
            }
        }

        // 4. Leadership Assignment and General Member Assignment
        $pos_list = array_values($pos_ids);
        $assigned_members = []; // Keep track of members already assigned as officers

        foreach ($all_org_ids as $oid) {
            shuffle($member_ids_for_assignment);
            $officers_assigned_to_org = 0;

            // Assign a Chairman (Rank 1)
            if (!empty($member_ids_for_assignment)) {
                $chairman_id = array_shift($member_ids_for_assignment); // Take one unique member
                $conn->query("INSERT INTO member_organizations (member_id, organization_id, position_id, is_primary, membership_type, is_ongoing, year_start) VALUES ($chairman_id, $oid, {$pos_ids['CHAIRMAN']}, 1, 'current', 1, 2022)");
                $assigned_members[$chairman_id] = true;
                $officers_assigned_to_org++;
            }
            
            // Assign 3 more random officers
            for ($i = 0; $i < 3 && !empty($member_ids_for_assignment); $i++) {
                $mid = array_shift($member_ids_for_assignment); // Take another unique member
                $pid = $pos_list[array_rand($pos_list)];
                if ($pid == $pos_ids['CHAIRMAN']) { // Ensure only one chairman
                    $pid = $pos_list[array_rand(array_diff($pos_list, [$pos_ids['CHAIRMAN']]))];
                }
                $conn->query("INSERT INTO member_organizations (member_id, organization_id, position_id, is_primary, membership_type, is_ongoing, year_start) VALUES ($mid, $oid, $pid, 0, 'current', 1, 2023)");
                $assigned_members[$mid] = true;
                $officers_assigned_to_org++;
            }
        }

        // Assign remaining members to a random organization as general members
        if (!empty($member_ids_for_assignment)) {
            $current_year = date('Y');
            foreach ($member_ids_for_assignment as $mid) {
                // Ensure this member hasn't been assigned an officer position yet
                if (!isset($assigned_members[$mid])) {
                    $oid = $all_org_ids[array_rand($all_org_ids)]; // Assign to a random organization
                    $conn->query("INSERT INTO member_organizations (member_id, organization_id, membership_type, is_ongoing, year_start, position_held) VALUES ($mid, $oid, 'current', 1, " . ($current_year - rand(1, 5)) . ", 'MEMBER')");
                }
            }
        }

        // 5. Inventory Items
        $inv_names = ['PLASTIC CHAIR', 'WOODEN TABLE', 'SOUND SYSTEM', 'PROJECTOR', 'AMPLIFIER', 'MICROPHONE', 'ELECTRIC FAN', 'ALTAR LINEN', 'CHALICE'];
        $categories = ['General', 'AV/IT', 'Liturgical', 'Instruments'];
        for ($i = 1; $i <= 50; $i++) {
            $name = $inv_names[array_rand($inv_names)];
            $cat = $categories[array_rand($categories)];
            $tag = "PHC-" . str_pad($i, 4, '0', STR_PAD_LEFT);
            $status = (rand(0, 5) == 0) ? 'In Repair' : 'Available';
            $archived = (rand(0, 10) == 0) ? 1 : 0;
            $reason = $archived ? 'Damaged beyond repair' : null;
            $at = $archived ? date('Y-m-d H:i:s') : null;

            $stmt_inv = $conn->prepare("INSERT INTO inventory_items (item_name, item_code, category, condition_status, availability_status, is_archived, archive_reason, archived_at, archived_by, is_sample) VALUES (?, ?, ?, 'Good', ?, ?, ?, ?, ?, 1)");
            $archived_by = $archived ? $_SESSION['user_id'] : null;
            $stmt_inv->bind_param("ssssisss", $name, $tag, $cat, $status, $archived, $reason, $at, $archived_by);
            $stmt_inv->execute();
        }

        seed_sample_events($conn, $_SESSION['user_id'], 50);
        $message = "<div class='alert alert-success shadow-sm'><i class='bi bi-check-circle-fill'></i> <strong>Professional Dataset Activated!</strong><br>Generated hierarchical positions, 300 members, 40+ organizations with leadership, 50 inventory items, and 50 events.</div>";
    }

    if (isset($_POST['deactivate_samples'])) {
        $conn->query("DELETE FROM member_trainings WHERE member_id IN (SELECT id FROM members WHERE is_sample = 1)");
        $conn->query("DELETE FROM attendance WHERE event_id IN (SELECT id FROM events WHERE is_sample = 1) OR member_id IN (SELECT id FROM members WHERE is_sample = 1)");
        $conn->query("DELETE FROM member_organizations WHERE member_id IN (SELECT id FROM members WHERE is_sample = 1)");
        $conn->query("DELETE FROM inventory_logs WHERE item_id IN (SELECT id FROM inventory_items WHERE is_sample = 1)");
        $conn->query("DELETE FROM inventory_items WHERE is_sample = 1");
        $conn->query("DELETE FROM members WHERE is_sample = 1");
        $conn->query("DELETE FROM organizations WHERE is_sample = 1");
        $conn->query("DELETE FROM events WHERE is_sample = 1");
        $conn->query("DELETE FROM officer_positions WHERE is_sample = 1");
        $message = "<div class='alert alert-success shadow-sm'><i class='bi bi-trash-fill'></i> All sample data cleared.</div>";
    }
}

$counts = $conn->query("SELECT 
    (SELECT COUNT(*) FROM members WHERE is_sample = 1) as m, 
    (SELECT COUNT(*) FROM organizations WHERE is_sample = 1) as o, 
    (SELECT COUNT(*) FROM events WHERE is_sample = 1) as e,
    (SELECT COUNT(*) FROM inventory_items WHERE is_sample = 1) as i
")->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="img/favicon-32x32.png">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <title>Debug Suite | <?= SITE_NAME ?></title>
    <style>
        body { background: #f8fafc; font-family: 'Inter', sans-serif; }
        .stat-card { border-radius: 1.25rem; border: none; transition: transform 0.2s; }
        .stat-card:hover { transform: translateY(-5px); }
    </style>
</head>
<body>
    <div class="d-flex vh-100 app-shell sidebar-hidden">
        <?php include 'sidebar.php'; ?>
        <div class="flex-grow-1 d-flex flex-column bg-white overflow-auto">
            <header class="p-3 border-bottom shadow-sm sticky-top bg-white d-flex justify-content-between align-items-center">
                <div class="d-flex gap-2">
                    <button class="btn btn-outline-secondary rounded-pill px-3" id="sidebarToggle"><i class="bi bi-list"></i> Menu</button>
                    <a href="main.php" class="btn btn-outline-primary rounded-pill px-3"><i class="bi bi-house-door-fill"></i> Back to Dashboard</a>
                </div>
                <span class="badge bg-danger rounded-pill px-3 py-2 fw-bold"><i class="bi bi-bug-fill me-1"></i> DEVELOPER DEBUG MODE</span>
            </header>
            
            <div class="p-4 container" style="max-width: 900px;">
                <div class="mb-5 text-center">
                    <h1 class="fw-black display-5">System Stress Test</h1>
                    <p class="text-muted">Generate a fully-populated parish environment with Hierarchical Positions, Inventory, and Events.</p>
                </div>

                <?= $message ?>

                <?php if (!$is_disabled): ?>
                <div class="row g-3 mb-4 text-center">
                    <div class="col-3">
                        <div class="card stat-card shadow-sm p-3 bg-primary text-white">
                            <h2 class="fw-bold mb-0"><?= $counts['m'] ?></h2>
                            <small class="text-uppercase opacity-75 fw-bold" style="font-size: 0.65rem;">Members</small>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="card stat-card shadow-sm p-3 bg-success text-white">
                            <h2 class="fw-bold mb-0"><?= $counts['o'] ?></h2>
                            <small class="text-uppercase opacity-75 fw-bold" style="font-size: 0.65rem;">Orgs</small>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="card stat-card shadow-sm p-3 bg-info text-white">
                            <h2 class="fw-bold mb-0"><?= $counts['e'] ?></h2>
                            <small class="text-uppercase opacity-75 fw-bold" style="font-size: 0.65rem;">Events</small>
                        </div>
                    </div>
                    <div class="col-3">
                        <div class="card stat-card shadow-sm p-3 bg-dark text-white">
                            <h2 class="fw-bold mb-0"><?= $counts['i'] ?></h2>
                            <small class="text-uppercase opacity-75 fw-bold" style="font-size: 0.65rem;">Inventory</small>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-lg rounded-4 overflow-hidden mb-4">
                    <div class="card-body p-5">
                        <div class="row align-items-center">
                            <div class="col-md-7">
                                <h4 class="fw-bold"><i class="bi bi-database-fill-up me-2 text-primary"></i> Comprehensive Data Generation</h4>
                                <p class="text-muted small">Generates 300 members, hierarchical officer positions, 30+ organizations, 50 inventory items, and 50 events.</p>
                                <button class="btn btn-primary rounded-pill px-4 fw-bold shadow" type="button" data-bs-toggle="modal" data-bs-target="#confirmGenModal">
                                    Start Generation
                                </button>
                            </div>
                            <div class="col-md-5 text-center d-none d-md-block">
                                <div class="display-1 text-primary opacity-25"><i class="bi bi-diagram-3-fill"></i></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow rounded-4 overflow-hidden">
                    <div class="card-body p-4 text-center">
                        <h5 class="fw-bold"><i class="bi bi-trash3-fill me-2 text-danger"></i> Cleanup</h5>
                        <p class="text-muted small">Wipe all records marked as sample data to return the system to its original state.</p>
                        <button class="btn btn-outline-danger rounded-pill px-4 btn-sm fw-bold shadow-sm" type="button" data-bs-toggle="modal" data-bs-target="#confirmClearModal">
                            Clear All Sample Data
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <div class="modal fade" id="confirmGenModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow rounded-4 p-4 text-center">
                <div class="modal-body">
                    <div class="display-2 text-primary mb-3"><i class="bi bi-lightning-charge-fill"></i></div>
                    <h3 class="fw-bold">Generate Dataset?</h3>
                    <p class="text-muted mb-4">This will clear existing samples and create a new environment. This action will be logged.</p>
                    <form method="POST">
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="activate_samples" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow">Proceed</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="confirmClearModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow rounded-4 p-4 text-center">
                <div class="modal-body">
                    <div class="display-2 text-danger mb-3"><i class="bi bi-exclamation-triangle-fill"></i></div>
                    <h3 class="fw-bold">Purge Sample Data?</h3>
                    <p class="text-muted mb-4">All test records, attendance logs, and sample orgs will be permanently removed.</p>
                    <form method="POST">
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="deactivate_samples" class="btn btn-danger w-100 rounded-pill py-2 fw-bold shadow">Wipe Data</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const shell = document.querySelector('.app-shell');
        const toggle = document.getElementById('sidebarToggle');
        if (shell && toggle) {
            toggle.addEventListener('click', () => shell.classList.toggle('sidebar-hidden'));
        }
    </script>
</body>
</html>
