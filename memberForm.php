<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Common\Version;

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
$username = $_SESSION['username'] ?? 'User';
$can_encode = in_array($user_role, ['head', 'staff', 'admin', 'superadmin'], true);

if (!$can_encode) {
    header("Location: members.php?error=read_only");
    exit();
}

$message = '';
$message_type = 'info';
$member_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$editing = $member_id > 0;

$member_primary_org = 0;
if ($editing) {
    $member_primary_org = get_member_primary_org($conn, $member_id);
}
$readonly = ($editing && $member_primary_org > 0 && !can_write_to_org($conn, $member_primary_org));

$member = [
    'first_name' => '', 'last_name' => '', 'middle_name' => '', 'nickname' => '',
    'current_address' => '', 'purok' => '', 'contact_no' => '', 'email' => '', 'religion' => 'ROMAN CATHOLIC',
    'emergency_contact_person' => '', 'emergency_contact_no' => '',
    'date_of_birth' => '', 'place_of_birth' => '',
    'company_name' => '', 'profession' => '', 'company_address' => '',
    'picture' => '', 'education_post_grad' => '0', 'education_college' => '0',
    'education_highschool' => '0'
];

$current_orgs = [];
$previous_orgs = [];

// Fetch Organization data for dynamic select
$main_orgs = [];
$sub_orgs_map = []; // main_id => [sub_orgs]

$res = $conn->query("SELECT id, organization_name, parent_id FROM organizations WHERE is_active = 1 AND is_deleted = 0 AND membership_type = 'current' ORDER BY organization_name ASC");
while ($o = $res->fetch_assoc()) {
    if ($o['parent_id'] === null) {
        $main_orgs[] = $o;
    } else {
        $sub_orgs_map[$o['parent_id']][] = $o;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        die("Invalid CSRF token.");
    }

    $member_id_post = (int) ($_POST['member_id'] ?? 0);

    // Check write scope before processing update
    if ($member_id_post > 0) {
        $existing_primary_org = get_member_primary_org($conn, $member_id_post);
        if ($existing_primary_org > 0 && !can_write_to_org($conn, $existing_primary_org)) {
            header("Location: members.php?error=unauthorized");
            exit();
        }
    }

    // Check write scope for selected primary org
    $selected_primary_org = (int)($_POST['primary_org_id'] ?? 0);
    if (in_array($user_role, ['head', 'staff'], true)) {
        if ($selected_primary_org <= 0 || !can_write_to_org($conn, $selected_primary_org)) {
            header("Location: members.php?error=unauthorized");
            exit();
        }
    } else {
        if ($selected_primary_org > 0 && !can_write_to_org($conn, $selected_primary_org)) {
            header("Location: members.php?error=unauthorized");
            exit();
        }
    }

    foreach (($_POST['org_id'] ?? []) as $posted_org_id) {
        $posted_org_id = (int)$posted_org_id;
        if ($posted_org_id > 0 && !can_write_to_org($conn, $posted_org_id)) {
            header("Location: members.php?error=unauthorized");
            exit();
        }
    }
    
    // Handle Picture Upload (unchanged logic)
    $picture_filename = $_POST['existing_picture'] ?? '';
    if (isset($_POST['cropped_image']) && !empty($_POST['cropped_image'])) {
        $data = $_POST['cropped_image'];
        if (preg_match('/^data:image\/(\w+);base64,/', $data, $type)) {
            $data = substr($data, strpos($data, ',') + 1);
            $type = strtolower($type[1]);
            if (in_array($type, ['jpg', 'jpeg', 'png', 'gif'])) {
                $data = base64_decode($data);
                $picture_filename = 'member_' . time() . '_' . uniqid() . '.' . $type;
                
                // Ensure uploads directory exists
                $target_dir = __DIR__ . '/uploads';
                if (!is_dir($target_dir)) {
                    mkdir($target_dir, 0755, true);
                }
                
                $target_file = $target_dir . '/' . $picture_filename;
                if (file_put_contents($target_file, $data)) {
                    chmod($target_file, 0644);
                }
            }
        }
    }

    $data = [
        strtoupper(trim($_POST['first_name'] ?? '')),
        strtoupper(trim($_POST['last_name'] ?? '')),
        strtoupper(trim($_POST['middle_name'] ?? '')),
        strtoupper(trim($_POST['nickname'] ?? '')),
        strtoupper(trim($_POST['current_address'] ?? '')),
        strtoupper(trim($_POST['purok'] ?? '')),
        trim($_POST['contact_no'] ?? ''),
        $_POST['sex'] ?? null,
        trim($_POST['email'] ?? ''),
        strtoupper(trim($_POST['religion'] ?? 'ROMAN CATHOLIC')),
        strtoupper(trim($_POST['emergency_contact_person'] ?? '')),
        trim($_POST['emergency_contact_no'] ?? ''),
        $_POST['date_of_birth'] ?: null,
        strtoupper(trim($_POST['place_of_birth'] ?? '')),
        strtoupper(trim($_POST['company_name'] ?? '')),
        strtoupper(trim($_POST['profession'] ?? '')),
        strtoupper(trim($_POST['company_address'] ?? '')),
        $picture_filename,
        (isset($_POST['highest_education']) && $_POST['highest_education'] === 'post_grad') ? 1 : 0,
        (isset($_POST['highest_education']) && $_POST['highest_education'] === 'college') ? 1 : 0,
        (isset($_POST['highest_education']) && $_POST['highest_education'] === 'highschool') ? 1 : 0
    ];

    if ($data[0] === '' || $data[1] === '') {
        $message = "First name and last name are required.";
        $message_type = "warning";
    } else {
        if ($member_id_post > 0) {
            $stmt = $conn->prepare("UPDATE members SET
                first_name = ?, last_name = ?, middle_name = ?, nickname = ?, current_address = ?, purok = ?, contact_no = ?, sex = ?, email = ?, religion = ?,
                emergency_contact_person = ?, emergency_contact_no = ?, date_of_birth = ?, place_of_birth = ?,
                company_name = ?, profession = ?, company_address = ?, picture = ?,
                education_post_grad = ?, education_college = ?, education_highschool = ?
                WHERE id = ?");
            $stmt->bind_param("ssssssssssssssssssiiii", ...array_merge($data, [$member_id_post]));
            $ok = $stmt->execute();
            $saved_id = $member_id_post;
            log_transaction($conn, $_SESSION['user_id'], 'UPDATE', 'MEMBERS', $saved_id, "Updated profile: $data[0] $data[1]");
        } else {
            $stmt = $conn->prepare("INSERT INTO members (first_name, last_name, middle_name, nickname, current_address, purok, contact_no, sex, email, religion, emergency_contact_person, emergency_contact_no, date_of_birth, place_of_birth, company_name, profession, company_address, picture, education_post_grad, education_college, education_highschool) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("ssssssssssssssssssiii", ...$data);
            $ok = $stmt->execute();
            $saved_id = $conn->insert_id;
            
            // Generate unique QR token
            $qr_token = hash('sha256', $saved_id . 'PHC_SALT_2026' . time());
            $conn->query("UPDATE members SET qr_token = '$qr_token' WHERE id = $saved_id");

            log_transaction($conn, $_SESSION['user_id'], 'CREATE', 'MEMBERS', $saved_id, "Registered new member: $data[0] $data[1]");
        }

        if ($ok) {
            $primary_id = (int) ($_POST['primary_org_id'] ?? 0);
            $curr_ids = $_POST['org_id'] ?? [];
            $curr_pos_ids = $_POST['position_id'] ?? [];
            
            // Conflict Check for Rank 1
            for($i=0; $i<count($curr_ids); $i++) {
                $oid = (int)$curr_ids[$i]; if($oid <= 0) continue;
                $pid = (int)($curr_pos_ids[$i] ?? 0); if($pid <= 0) continue;
                
                $res_rank = $conn->query("SELECT default_rank, name FROM officer_positions WHERE id = $pid");
                if ($res_rank && $row_rank = $res_rank->fetch_assoc()) {
                    if ($row_rank['default_rank'] == 1) {
                        $check_sql = "SELECT m.first_name, m.last_name FROM member_organizations mo JOIN members m ON mo.member_id = m.id WHERE mo.organization_id = $oid AND mo.position_id IN (SELECT id FROM officer_positions WHERE default_rank = 1) AND mo.member_id != $saved_id AND mo.membership_type = 'current' AND m.is_deleted = 0";
                        $check_res = $conn->query($check_sql);
                        if ($check_res && $check_res->num_rows > 0) {
                            $existing = $check_res->fetch_assoc();
                            $message = "Conflict: " . $row_rank['name'] . " already exists for this organization (" . $existing['first_name'] . " " . $existing['last_name'] . "). Only one is allowed.";
                            $message_type = "danger";
                            $ok = false;
                            break;
                        }
                    }
                }
            }
        }

        if ($ok) {
            $conn->query("DELETE FROM member_organizations WHERE member_id = $saved_id");
            
            $org_stmt = $conn->prepare("INSERT INTO member_organizations (member_id, membership_type, organization_id, year_start, year_end, is_ongoing, position_held, is_primary, position_id) VALUES (?, 'current', ?, ?, ?, ?, ?, ?, ?)");
            $curr_starts = $_POST['year_start'] ?? [];
            $curr_ends = $_POST['year_end'] ?? [];
            $curr_ongoings = $_POST['is_ongoing_hidden'] ?? []; // Map from checkbox state
            
            for($i=0; $i<count($curr_ids); $i++) {
                $oid = (int)$curr_ids[$i]; if($oid <= 0) continue;
                $pid = (int)($curr_pos_ids[$i] ?? 0);
                $start = (int)$curr_starts[$i]; $end = (int)$curr_ends[$i];
                $ongoing = (int)$curr_ongoings[$i];
                
                $pos_name = 'MEMBER';
                if ($pid > 0) {
                    $res_pn = $conn->query("SELECT name FROM officer_positions WHERE id = $pid");
                    if ($res_pn && $rpn = $res_pn->fetch_assoc()) $pos_name = strtoupper($rpn['name']);
                }
                
                $isp = ($oid == $primary_id) ? 1 : 0;
                $p_val = ($pid > 0) ? $pid : null;
                $org_stmt->bind_param("iiiiisii", $saved_id, $oid, $start, $end, $ongoing, $pos_name, $isp, $p_val);
                $org_stmt->execute();
            }

            // Previous Orgs (as text)
            $prev_stmt = $conn->prepare("INSERT INTO member_organizations (member_id, membership_type, previous_org_name, year_start, year_end, position_held) VALUES (?, 'previous', ?, ?, ?, ?)");
            $p_names = $_POST['prev_org_name'] ?? [];
            $p_starts = $_POST['prev_year_start'] ?? [];
            $p_ends = $_POST['prev_year_end'] ?? [];
            $p_pos = $_POST['prev_position_held'] ?? [];
            for($i=0; $i<count($p_names); $i++) {
                $pname = strtoupper(trim($p_names[$i])); if($pname === '') continue;
                $ps = (int)$p_starts[$i]; $pe = (int)$p_ends[$i];
                $pp = strtoupper(trim($p_pos[$i]));
                $prev_stmt->bind_param("isiis", $saved_id, $pname, $ps, $pe, $pp);
                $prev_stmt->execute();
            }

            // Training Data
            $conn->query("DELETE FROM member_trainings WHERE member_id = $saved_id");
            $train_stmt = $conn->prepare("INSERT INTO member_trainings (member_id, training_name, inclusive_dates, sponsored_by) VALUES (?, ?, ?, ?)");
            $t_names = $_POST['training_name'] ?? [];
            $t_dates = $_POST['inclusive_dates'] ?? [];
            $t_sponsors = $_POST['sponsored_by'] ?? [];
            
            for($i=0; $i<count($t_names); $i++) {
                $tname = strtoupper(trim($t_names[$i]));
                $tdates = strtoupper(trim($t_dates[$i]));
                $tsponsor = strtoupper(trim($t_sponsors[$i]));
                if($tname === '' && $tdates === '' && $tsponsor === '') continue;
                
                $train_stmt->bind_param("isss", $saved_id, $tname, $tdates, $tsponsor);
                $train_stmt->execute();
            }

            header("Location: memberForm.php?id=$saved_id&saved=1"); exit();
        }
    }
}

$member = [
    'first_name'=>'', 'last_name'=>'', 'middle_name'=>'', 'nickname'=>'', 'current_address'=>'', 'purok'=>'', 'contact_no'=>'', 'sex'=>'', 'email'=>'', 'religion'=>'ROMAN CATHOLIC',
    'spouse_name'=>'', 'spouse_contact_no'=>'', 'date_of_birth'=>'', 'place_of_birth'=>'', 'company_name'=>'', 'profession'=>'', 
    'company_address'=>'', 'picture'=>'', 'education_post_grad'=>0, 'education_college'=>0, 'education_highschool'=>0
];
$current_orgs = [];
$previous_orgs = [];
$trainings = [];

if ($editing) {
    $res = $conn->query("SELECT * FROM members WHERE id = $member_id");
    if($r = $res->fetch_assoc()) $member = array_merge($member, $r);
    $res = $conn->query("SELECT * FROM member_organizations WHERE member_id = $member_id");
    while($r = $res->fetch_assoc()) {
        if($r['membership_type'] === 'current') $current_orgs[] = $r; else $previous_orgs[] = $r;
    }
    $res = $conn->query("SELECT * FROM member_trainings WHERE member_id = $member_id ORDER BY id ASC");
    while($r = $res->fetch_assoc()) $trainings[] = $r;
}

// Fetch All Officer Positions
$officer_positions = [];
$res_p = $conn->query("SELECT * FROM officer_positions ORDER BY default_rank ASC, name ASC");
if ($res_p) {
    while ($rp = $res_p->fetch_assoc()) $officer_positions[] = $rp;
}

if(empty($current_orgs)) $current_orgs[] = ['organization_id'=>0, 'year_start'=>'', 'year_end'=>'', 'is_ongoing'=>0, 'position_held'=>'', 'is_primary'=>0, 'position_id' => null];
if(empty($previous_orgs)) $previous_orgs[] = ['previous_org_name'=>'', 'year_start'=>'', 'year_end'=>'', 'position_held'=>''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/cropper.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <title>Member Form | <?= SITE_NAME ?></title>
    <style>
        :root {
            --phc-indigo: #4f46e5;
            --phc-slate: #1e293b;
            --phc-border-radius-card: 2rem;
            --phc-border-radius-el: 1.25rem;
        }
        body { background-color: var(--bs-body-bg); color: var(--bs-body-color); font-family: 'Inter', system-ui, -apple-system, sans-serif; font-size: 0.85rem; }
        .text-indigo { color: var(--phc-indigo) !important; }
        .required-label::after { content: " *"; color: #ef4444; }
        
        .card { 
            border-radius: var(--phc-border-radius-card); 
            border: 1px solid var(--bs-border-color); 
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05);
            overflow: hidden;
            margin-bottom: 1.5rem;
            background: var(--bs-card-bg);
        }
        .card-header { 
            background: var(--bs-card-cap-bg) !important; 
            border-bottom: 1px solid var(--bs-border-color) !important;
            padding: 1rem 1.5rem !important;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            color: var(--bs-card-cap-color);
            display: flex;
            align-items: center;
            font-size: 0.8rem;
        }
        .card-header i { 
            margin-right: 0.5rem; 
            font-size: 1.1rem;
            color: var(--phc-indigo);
        }
        .card-body { padding: 1.5rem !important; }

        .form-control, .form-select { 
            border-radius: var(--phc-border-radius-el) !important; 
            padding: 0.4rem 0.75rem;
            background-color: var(--bs-body-bg);
            color: var(--bs-body-color);
            border: 1px solid var(--bs-border-color);
            font-size: 0.8rem;
            transition: all 0.2s;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--phc-indigo) !important;
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1) !important;
            outline: none;
            background-color: var(--bs-body-bg);
            color: var(--bs-body-color);
        }
        
        .form-label {
            font-size: 0.65rem;
            font-weight: 800;
            color: #64748b;
            margin-bottom: 0.25rem;
            padding-left: 0.5rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .profile-img-preview { 
            width: 140px; 
            height: 140px; 
            object-fit: cover; 
            border-radius: 2rem;
            border: 4px solid var(--bs-card-bg);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .btn-phc-primary {
            background-color: rgba(79, 70, 229, 0.1) !important;
            color: var(--phc-indigo) !important;
            border-radius: var(--phc-border-radius-el) !important;
            padding: 0.4rem 1rem 0.4rem 0.6rem !important;
            font-weight: 700;
            border: 1px solid rgba(79, 70, 229, 0.2) !important;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-transform: uppercase;
            font-size: 0.7rem;
            letter-spacing: 0.025em;
        }
        .btn-phc-primary i {
            background-color: var(--phc-indigo) !important;
            color: white !important;
            width: 20px !important;
            height: 20px !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
            margin-right: 0.5rem !important;
            font-size: 0.8rem !important;
            opacity: 1 !important;
        }

        .action-bar {
            position: sticky;
            bottom: 1.5rem;
            z-index: 1000;
            background: rgba(30, 41, 59, 0.95);
            backdrop-filter: blur(12px);
            margin: 0 1.5rem 1.5rem 1.5rem;
            padding: 0.75rem 1.5rem;
            border-radius: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2);
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.1);
            font-size: 0.8rem;
        }

        .table thead th {
            background-color: rgba(0,0,0,0.02);
            border-bottom: 2px solid var(--bs-border-color);
            color: #64748b;
            font-size: 0.65rem;
            text-transform: uppercase;
            font-weight: 800;
            padding: 0.75rem;
        }
        .table td { padding: 0.75rem; border-bottom: 1px solid var(--bs-border-color); font-size: 0.8rem; }
        .input-group-text { border-radius: 0 var(--phc-border-radius-el) var(--phc-border-radius-el) 0 !important; border: 1px solid var(--bs-border-color); background-color: var(--bs-tertiary-bg); font-size: 0.8rem; }
        .bg-light { background-color: var(--bs-tertiary-bg) !important; }
        .bg-white { background-color: var(--bs-card-bg) !important; }

        .form-check-label { font-size: 0.75rem; }
        
        .app-shell.sidebar-hidden .app-sidebar { display: none; }

        <?php if ($readonly): ?>
        input:disabled, select:disabled, textarea:disabled {
            border: none !important;
            background: transparent !important;
            padding-left: 0.5rem !important;
            box-shadow: none !important;
            color: var(--bs-body-color) !important;
            opacity: 1 !important;
            cursor: default !important;
        }
        .btn-phc-primary, .action-bar button[type="submit"], button.text-danger, .btn-link.text-danger, button[onclick*="Row"] {
            display: none !important;
        }
        <?php endif; ?>
    </style>
</head>
<body class="bg-light">
    <div class="d-flex vh-100 app-shell sidebar-hidden">
        <?php include 'sidebar.php'; ?>
        <div class="flex-grow-1 d-flex flex-column overflow-auto">
            <header class="p-3 border-bottom shadow-sm bg-white sticky-top d-flex justify-content-between align-items-center">
                <button class="btn btn-outline-secondary btn-sm rounded-pill px-3" id="sidebarToggle"><i class="bi bi-list"></i> Menu</button>
                <div class="d-flex gap-2">
                    <a href="members.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Discard Changes</a>
                </div>
            </header>

            <div class="p-4 container">
                <div class="d-flex justify-content-between align-items-end mb-4 px-2">
                    <div>
                        <h2 class="fw-bold mb-0" style="letter-spacing: -0.025em;">
                            <?= $editing ? 'Edit Member Profile' : 'New Member Registration' ?>
                            <?php if ($editing && isset($member['is_sample']) && $member['is_sample'] == 1): ?>
                                <span class="text-danger fw-bold ms-1" title="Sample Data" style="cursor: help;">*</span>
                            <?php endif; ?>
                        </h2>
                    </div>
                </div>

                <form method="POST" id="memberForm">
                    <?= csrf_input() ?>
                    <input type="hidden" name="member_id" value="<?= $member_id ?>">
                    <input type="hidden" name="existing_picture" value="<?= htmlspecialchars($member['picture']) ?>">
                    <input type="hidden" name="cropped_image" id="cropped_image_input">

                    <!-- Personal Info -->
                    <div class="card shadow-sm">
                        <div class="card-header"><i class="bi bi-person-badge"></i> Personal Information</div>
                        <div class="card-body">
                            <div class="row g-4">
                                <div class="col-md-3 text-center d-flex flex-column align-items-center">
                                    <div class="mb-3">
                                        <img src="<?= $member['picture'] ? 'uploads/'.$member['picture'] : 'img/userProfileicon.png' ?>" class="profile-img-preview shadow-lg" id="main-preview">
                                    </div>
                                    <input type="file" id="picture-input" class="d-none" accept="image/*">
                                    <button type="button" class="btn btn-phc-primary btn-sm px-4 mb-2" onclick="document.getElementById('picture-input').click()">
                                        <i class="bi bi-camera"></i> Update Photo
                                    </button>
                                    <div class="text-muted small fw-bold" style="font-size: 0.6rem;">SQ PHOTO (2x2)</div>

                                    <?php if ($editing): ?>
                                        <a href="printID.php?id=<?= $member_id ?>" target="_blank" class="text-decoration-none">
                                            <div class="mt-4 p-2 border rounded bg-white shadow-sm transition-hover">
                                                <?php
                                                    $qr_options = new QROptions([
                                                        'version'         => \chillerlan\QRCode\Common\Version::AUTO,
                                                        'eccLevel'        => EccLevel::L,
                                                        'addQuietzone'    => true,
                                                        'outputBase64'    => true,
                                                    ]);
                                                    $qrcode_data = (new QRCode($qr_options))->render((string)$member_id);
                                                ?>
                                                <div style="width: 120px; height: 120px;">
                                                    <img src="<?= $qrcode_data ?>" style="width: 100%; height: auto;">
                                                </div>
                                                <div class="text-muted small fw-bold mt-1" style="font-size: 0.6rem;">CLICK TO PRINT ID</div>
                                            </div>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-9">
                                    <div class="row g-3">
                                        <div class="col-md-4"><label class="form-label required-label">FIRST NAME</label><input class="form-control text-uppercase" name="first_name" value="<?= htmlspecialchars($member['first_name']) ?>" required></div>
                                        <div class="col-md-4"><label class="form-label">MIDDLE NAME</label><input class="form-control text-uppercase" name="middle_name" value="<?= htmlspecialchars($member['middle_name']) ?>"></div>
                                        <div class="col-md-4"><label class="form-label required-label">LAST NAME</label><input class="form-control text-uppercase" name="last_name" value="<?= htmlspecialchars($member['last_name']) ?>" required></div>
                                        <div class="col-md-4"><label class="form-label">NICKNAME</label><input class="form-control text-uppercase" name="nickname" value="<?= htmlspecialchars($member['nickname'] ?? '') ?>"></div>
                                        <div class="col-md-8"><label class="form-label">CURRENT ADDRESS</label><input class="form-control text-uppercase" name="current_address" value="<?= htmlspecialchars($member['current_address']) ?>"></div>
                                     <!--   <div class="col-md-4"><label class="form-label required-label">KAWAN</label>
                                            <select class="form-select" name="purok" required>
                                             <option value="" disabled <?= $member['purok']===''?'selected':'' ?>>Select Kawan</option>
                                                <?php for($i=1;$i<=6;$i++): ?>
                                                    <option value="<?= $i ?>A" <?= $member['purok']==$i.'A'?'selected':'' ?>><?= $i ?>A</option>
                                                    <option value="<?= $i ?>B" <?= $member['purok']==$i.'B'?'selected':'' ?>><?= $i ?>B</option>
                                                    <option value="<?= $i ?>C" <?= $member['purok']==$i.'C'?'selected':'' ?>><?= $i ?>C</option>
                                                <?php endfor; ?>
                                                <option value="NONE" <?= $member['purok']=='NONE'?'selected':'' ?>>NONE</option>
                                            </select>
                                        </div>-->
                                        <div class="col-md-4"><label class="form-label">CONTACT NO.</label><input class="form-control" name="contact_no" value="<?= htmlspecialchars($member['contact_no']) ?>"></div>
                                        <div class="col-md-4"><label class="form-label required-label">SEX</label>
                                            <select class="form-select" name="sex" required>
                                                <option value="" disabled <?= $member['sex']===''?'selected':'' ?>>Select Sex</option>
                                                <option value="MALE" <?= $member['sex']=='MALE'?'selected':'' ?>>MALE</option>
                                                <option value="FEMALE" <?= $member['sex']=='FEMALE'?'selected':'' ?>>FEMALE</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4"><label class="form-label">EMAIL</label><input type="email" class="form-control" name="email" value="<?= htmlspecialchars($member['email']) ?>"></div>
                                        <div class="col-md-4"><label class="form-label">RELIGION</label><input class="form-control text-uppercase" name="religion" value="<?= htmlspecialchars($member['religion'] ?: 'ROMAN CATHOLIC') ?>"></div>
                                        <div class="col-md-4"><label class="form-label required-label">DATE OF BIRTH</label><input type="date" class="form-control" name="date_of_birth" value="<?= $member['date_of_birth'] ?>" required></div>
                                        <div class="col-md-4"><label class="form-label">PLACE OF BIRTH</label><input class="form-control text-uppercase" name="place_of_birth" value="<?= htmlspecialchars($member['place_of_birth']) ?>"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- PHC Org Membership -->
                    <div class="card shadow-sm">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div><i class="bi bi-diagram-3"></i> PHC Organizational Membership</div>
                            <button type="button" class="btn btn-phc-primary btn-sm" onclick="addCurrentRow()"><i class="bi bi-plus-lg me-1"></i> Add Entry</button>
                        </div>
                      <!--  <div class="bg-light px-4 py-2 border-bottom">
                            <small class="text-muted"><i class="bi bi-info-circle me-1"></i> Please specify your current organizations and mark one as your <strong>Primary</strong> involvement.</small>
                        </div>-->
                        <div class="card-body p-0">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small fw-bold">
                                    <tr>
                                        <th>Vicariate</th>
                                     <!--   <th class="text-center">Primary</th> -->
                                        <th>Parish</th>
                                        <th style="width:120px">Start</th>
                                        <th style="width:120px">As of Year</th>
                                        <th style="width:60px">Years</th>
                                        <th>Officer Position</th>
                                        <th style="width:40px"></th>
                                    </tr>
                                </thead>
                                <tbody id="currentOrgBody">
                                    <?php foreach ($current_orgs as $idx => $co): 
                                        $coid = $co['organization_id'];
                                        $parent_id = null;
                                        foreach($main_orgs as $m) if($m['id']==$coid) $parent_id = null; // It is a main org
                                        // If not main, find its parent
                                        if($coid > 0) {
                                            $check = $conn->query("SELECT parent_id FROM organizations WHERE id = $coid");
                                            if($cr = $check->fetch_assoc()) $parent_id = $cr['parent_id'];
                                        }
                                        $active_main = $parent_id ?: $coid;
                                        $subs = $active_main ? ($sub_orgs_map[$active_main] ?? []) : [];
                                    ?>
                                    <tr>
                                       <td>
                                           <select class="form-select form-select-sm" onchange="updateSubOrgs(this)">
                                               <option value="">Select Vicariate</option>
                                               <?php foreach($main_orgs as $m): ?>
                                                   <option value="<?= $m['id'] ?>" <?= $active_main==$m['id']?'selected':'' ?>><?= $m['organization_name'] ?></option>
                                               <?php endforeach; ?>
                                           </select>
                                       </td>
                                     <!--  <td class="text-center"><input type="radio" name="primary_org_id" value="<?= $coid ?>" <?= $co['is_primary']?'checked':'' ?> required></td>
                                     -->
                                     <td>                                            <select class="form-select form-select-sm sub-org-select" name="org_id[]" onchange="updatePrimaryVal(this)">
                                                <option value="<?= $active_main ?: '' ?>"><?= $active_main ? ($conn->query("SELECT organization_name FROM organizations WHERE id=$active_main")->fetch_assoc()['organization_name'] ?? '') . ' (NO MINISTRY/ORGANIZATION)' : 'Selelct Parish' ?></option>
                                                <?php foreach($subs as $s): ?>
                                                    <option value="<?= $s['id'] ?>" <?= $coid==$s['id']?'selected':'' ?>><?= $s['organization_name'] ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td><input type="number" class="form-control form-select-sm yr-start" name="year_start[]" value="<?= $co['year_start'] ?>" oninput="calcYears(this)" min="1900"></td>
                                        <td>
                                            <input type="number" class="form-control form-select-sm yr-end" name="year_end[]" value="<?= $co['year_end'] ?>" oninput="calcYears(this)" <?= $co['is_ongoing']?'readonly':'' ?> min="1900">
                                            <div class="form-check small mt-1">
                                                <input type="checkbox" class="form-check-input ongoing-check" onchange="toggleOngoing(this)" <?= $co['is_ongoing']?'checked':'' ?>>
                                                <label class="form-check-label">Ongoing</label>
                                                <input type="hidden" name="is_ongoing_hidden[]" value="<?= $co['is_ongoing'] ?>">
                                            </div>
                                        </td>
                                        <td class="text-center fw-bold"><input type="text" class="form-control-plaintext form-control-sm yr-calc text-center" readonly value="" tabindex="-1"></td>
                                        <td>
                                            <select class="form-select form-select-sm text-uppercase" name="position_id[]">
                                                <option value="">Member</option>
                                                <?php foreach($officer_positions as $p): ?>
                                                    <option value="<?= $p['id'] ?>" <?= ($co['position_id'] == $p['id']) ? 'selected' : '' ?>><?= $p['name'] ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td><button type="button" class="btn btn-sm btn-link text-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Previous Orgs -->
                    <div class="card shadow-sm">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div><i class="bi bi-clock-history"></i> Previous Parish</div>
                            <button type="button" class="btn btn-phc-primary btn-sm" onclick="addPrevRow()"><i class="bi bi-plus-lg me-1"></i> Add Entry</button>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small fw-bold">
                                    <tr>
                                        <th>Parish Name</th>
                                        <th style="width:120px">Year Start</th>
                                        <th style="width:120px">Year End</th>
                                        <th>Officer Position</th>
                                        <th style="width:40px"></th>
                                    </tr>
                                </thead>
                                <tbody id="prevOrgBody">
                                    <?php foreach ($previous_orgs as $po): ?>
                                    <tr>
                                        <td><input class="form-control form-select-sm text-uppercase" name="prev_org_name[]" value="<?= htmlspecialchars($po['previous_org_name'] ?? '') ?>"></td>
                                        <td><input type="number" class="form-control form-select-sm" name="prev_year_start[]" value="<?= $po['year_start'] ?>" min="1900"></td>
                                        <td><input type="number" class="form-control form-select-sm" name="prev_year_end[]" value="<?= $po['year_end'] ?>" min="1900"></td>
                                        <td>
                                            <input type="text" class="form-control form-select-sm text-uppercase" name="prev_position_held[]" value="<?= htmlspecialchars($po['position_held'] ?? '') ?>" placeholder="Member">
                                        </td>
                                        <td><button type="button" class="btn btn-sm btn-link text-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Employment, Education & Spouse -->
                    <div class="card shadow-sm">
                        <div class="card-header"><i class="bi bi-briefcase"></i> Background & Family</div>
                        <div class="card-body">
                            <div class="row g-4">
                                <div class="col-md-4">
                                    <label class="form-label">PROFESSION / OCCUPATION</label>
                                    <input class="form-control text-uppercase" name="profession" value="<?= htmlspecialchars($member['profession'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">COMPANY NAME</label>
                                    <input class="form-control text-uppercase" name="company_name" value="<?= htmlspecialchars($member['company_name'] ?? '') ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">COMPANY ADDRESS</label>
                                    <input class="form-control text-uppercase" name="company_address" value="<?= htmlspecialchars($member['company_address'] ?? '') ?>">
                                </div>
                                
                                <div class="col-md-12">
                                    <label class="form-label d-block">HIGHEST EDUCATION ATTAINED</label>
                                    <div class="d-flex flex-wrap gap-3 bg-light p-3 rounded-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="highest_education" id="ed_pg" value="post_grad" <?= ($member['education_post_grad'] ?? 0) ? 'checked' : '' ?>>
                                            <label class="form-check-label fw-bold small" for="ed_pg">POST GRAD</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="highest_education" id="ed_c" value="college" <?= ($member['education_college'] ?? 0) ? 'checked' : '' ?>>
                                            <label class="form-check-label fw-bold small" for="ed_c">COLLEGE</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="highest_education" id="ed_hs" value="highschool" <?= ($member['education_highschool'] ?? 0) ? 'checked' : '' ?>>
                                            <label class="form-check-label fw-bold small" for="ed_hs">HIGH SCHOOL</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="highest_education" id="ed_none" value="none" <?= (!($member['education_post_grad'] ?? 0) && !($member['education_college'] ?? 0) && !($member['education_highschool'] ?? 0)) ? 'checked' : '' ?>>
                                            <label class="form-check-label fw-bold small text-muted" for="ed_none">UNDER HIGHSCHOOL / NONE</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">EMERGENCY CONTACT PERSON</label>
                                    <input class="form-control text-uppercase" name="emergency_contact_person" value="<?= htmlspecialchars($member['emergency_contact_person'] ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">EMERGENCY PERSON CONTACT NO.</label>
                                    <input class="form-control" name="emergency_contact_no" value="<?= htmlspecialchars($member['emergency_contact_no'] ?? '') ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Training & Seminars -->
                    <div class="card shadow-sm">
                        <div class="card-header"><i class="bi bi-journal-check"></i> For the Last 2 Years Relevant Seminars / Trainings</div>
                        <div class="card-body p-0">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light small fw-bold">
                                    <tr>
                                        <th style="width: 40%">Title of Seminars / Trainings</th>
                                        <th style="width: 20%">Inclusive Dates</th>
                                        <th style="width: 40%">Conducted / Sponsored By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    for($i=0; $i<6; $i++): 
                                        $t = $trainings[$i] ?? ['training_name'=>'', 'inclusive_dates'=>'', 'sponsored_by'=>''];
                                    ?>                                    <tr>
                                        <td><input class="form-control form-control-sm text-uppercase" name="training_name[]" value="<?= htmlspecialchars($t['training_name']) ?>"></td>
                                        <td><input class="form-control form-control-sm text-uppercase" name="inclusive_dates[]" value="<?= htmlspecialchars($t['inclusive_dates']) ?>"></td>
                                        <td><input class="form-control form-control-sm text-uppercase" name="sponsored_by[]" value="<?= htmlspecialchars($t['sponsored_by']) ?>"></td>
                                    </tr>
                                    <?php endfor; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div style="height: 120px;"></div> <!-- Spacer for action bar -->

                    <!-- Floating Action Bar -->
                    <div class="action-bar">
                        <div class="d-flex align-items-center">
                            <div class="bg-white bg-opacity-10 p-2 rounded-circle me-3 d-none d-md-block">
                                <i class="bi bi-info-circle text-white"></i>
                            </div>
                            <div>
                                <div class="fw-bold small">Profile Editor</div>
                                <div class="text-white-50" style="font-size: 0.7rem;">Review all information before saving</div>
                            </div>
                        </div>
                        <div class="d-flex gap-3 align-items-center">
                            <a href="members.php" class="text-white text-decoration-none fw-bold small px-3">Exit</a>
                            <button type="submit" name="save_member" class="btn btn-light shadow-lg px-5 py-2 text-primary fw-bold">
                                <i class="bi bi-check2-circle me-2"></i> Save Profile
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Cropping Modal -->
    <div class="modal fade" id="cropModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg">
            <div class="modal-content" style="border-radius: 2rem;">
                <div class="modal-header border-0 px-4 pt-4">
                    <h5 class="modal-title fw-bold"><i class="bi bi-crop text-primary me-2"></i> Crop Member Photo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="img-container mb-3" style="max-height: 450px; overflow: hidden; border-radius: 1rem; background: #f8fafc;">
                        <img id="image-to-crop" style="max-width: 100%; display: block;">
                    </div>
                    <div class="text-center text-muted small"><i class="bi bi-info-circle me-1"></i> Drag to adjust and use mouse wheel to zoom</div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 gap-2">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-phc-primary px-4 shadow" id="crop-button"><i class="bi bi-check2 me-2"></i> Apply Crop</button>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script src="js/cropper.min.js"></script>
    <script>
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.querySelector('.app-shell').classList.toggle('sidebar-hidden');
        });

        const subOrgsMap = <?= json_encode($sub_orgs_map) ?>;
        const officerPositions = <?= json_encode($officer_positions) ?>;

        // Photo Cropping Logic
        let cropper;
        const pictureInput = document.getElementById('picture-input');
        const cropModal = new bootstrap.Modal(document.getElementById('cropModal'));
        const imageToCrop = document.getElementById('image-to-crop');
        const cropButton = document.getElementById('crop-button');
        const croppedImageInput = document.getElementById('cropped_image_input');
        const mainPreview = document.getElementById('main-preview');

        pictureInput.addEventListener('change', function(e) {
            const files = e.target.files;
            if (files && files.length > 0) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    imageToCrop.src = event.target.result;
                    cropModal.show();
                };
                reader.readAsDataURL(files[0]);
            }
        });

        document.getElementById('cropModal').addEventListener('shown.bs.modal', function() {
            cropper = new Cropper(imageToCrop, {
                aspectRatio: 1,
                viewMode: 2,
                guides: true,
                autoCropArea: 1,
                movable: true,
                zoomable: true,
                rotatable: true,
                scalable: true
            });
        });

        document.getElementById('cropModal').addEventListener('hidden.bs.modal', function() {
            if (cropper) {
                cropper.destroy();
                cropper = null;
            }
            pictureInput.value = ''; // Reset input to allow re-selection
        });

        cropButton.addEventListener('click', function() {
            if (cropper) {
                const canvas = cropper.getCroppedCanvas({
                    width: 400,
                    height: 400
                });
                const base64Image = canvas.toDataURL('image/jpeg');
                croppedImageInput.value = base64Image;
                mainPreview.src = base64Image;
                cropModal.hide();
            }
        });
        
        function updateSubOrgs(select) {
            const row = select.closest('tr');
            const subSelect = row.querySelector('.sub-org-select');
            const mainId = select.value;
            subSelect.innerHTML = `<option value="${mainId}">${mainId ? select.options[select.selectedIndex].text + ' (NO MINISTRY/ORGANIZATION)' : 'Select Ministry/Org'}</option>`;
            if (mainId && subOrgsMap[mainId]) {
                subOrgsMap[mainId].forEach(s => {
                    subSelect.innerHTML += `<option value="${s.id}">${s.organization_name}</option>`;
                });
            }
            updatePrimaryVal(subSelect);
            filterPositions(row);
        }

        function filterPositions(row) {
            const commissionSelect = row.querySelector('select:first-of-type');
            const ministrySelect = row.querySelector('.sub-org-select');
            const positionSelect = row.querySelector('select[name="position_id[]"]');
            const currentVal = positionSelect.value;
            
            const isCommissionRole = (ministrySelect.value === commissionSelect.value && commissionSelect.value !== "");
            const isMinistryRole = (ministrySelect.value !== commissionSelect.value && ministrySelect.value !== "");
            
            let options = '<option value="">Member</option>';
            officerPositions.forEach(p => {
                let show = false;
                if (p.position_type === 'both') show = true;
                else if (p.position_type === 'commission' && isCommissionRole) show = true;
                else if (p.position_type === 'ministry' && isMinistryRole) show = true;
                else if (!isCommissionRole && !isMinistryRole) show = true; // Show all if nothing selected yet
                
                if (show) {
                    options += `<option value="${p.id}" ${currentVal == p.id ? 'selected' : ''}>${p.name}</option>`;
                }
            });
            positionSelect.innerHTML = options;
        }

        function updatePrimaryVal(select) {
            const row = select.closest('tr');
            row.querySelector('input[type="radio"]').value = select.value;
            filterPositions(row);
        }

        function toggleOngoing(cb) {
            const row = cb.closest('tr');
            const endInput = row.querySelector('.yr-end');
            const hidden = row.querySelector('input[name="is_ongoing_hidden[]"]');
            if (cb.checked) {
                endInput.value = new Date().getFullYear();
                endInput.readOnly = true;
                hidden.value = "1";
            } else {
                endInput.readOnly = false;
                hidden.value = "0";
            }
            calcYears(endInput);
        }

        function calcYears(input) {
            const row = input.closest('tr');
            const startInput = row.querySelector('.yr-start');
            const endInput = row.querySelector('.yr-end');
            const start = parseInt(startInput.value) || 0;
            const end = parseInt(endInput.value) || 0;
            const calc = row.querySelector('.yr-calc');
            
            if (start > 0 && end > 0 && start > end) {
                startInput.classList.add('is-invalid');
                calc.value = 'ERR';
                calc.classList.add('text-danger');
            } else {
                startInput.classList.remove('is-invalid');
                calc.classList.remove('text-danger');
                calc.value = (start > 0 && end >= start) ? (end - start) : '';
            }
        }

        document.getElementById('memberForm').addEventListener('submit', function(e) {
            // 1. Check Year Validation (custom logic already sets is-invalid)
            const yearErrors = this.querySelectorAll('.yr-start.is-invalid');
            if (yearErrors.length > 0) {
                e.preventDefault();
                showValidation('Fix Year Validation', 'Please correct the organizational membership dates. A <strong>Start Year</strong> cannot be after the <strong>End Year</strong>.', 'bi-calendar-x-fill');
                yearErrors[0].focus();
                return;
            }

            // 2. Check Missing Required Fields
            const requiredFields = this.querySelectorAll('[required]');
            let missing = [];
            let primaryMissing = false;

            requiredFields.forEach(f => {
                let isMissing = false;
                if (f.type === 'radio') {
                    const group = this.querySelectorAll(`input[name="${f.name}"]`);
                    const checked = this.querySelector(`input[name="${f.name}"]:checked`);
                    if (!checked) {
                        isMissing = true;
                        if (f.name === 'primary_org_id') primaryMissing = true;
                    }
                } else if (!f.value.trim()) {
                    isMissing = true;
                }

                if (isMissing) {
                    missing.push(f);
                    f.classList.add('is-invalid');
                } else {
                    f.classList.remove('is-invalid');
                }
            });

            if (primaryMissing) {
                e.preventDefault();
                showValidation('Primary Organization Required', 'You must designate one organization as your <strong>Primary</strong> involvement. Please click the radio button in the "Primary" column.', 'bi-star-fill');
                return;
            }

            if (missing.length > 0) {
                e.preventDefault();
                showValidation('Incomplete Form', 'Please fill out all required fields marked with an asterisk (<strong>*</strong>).', 'bi-file-earmark-exclamation-fill');
                missing[0].focus();
                return;
            }
        });

        function showValidation(title, msg, iconClass) {
            document.getElementById('valTitle').innerText = title;
            document.getElementById('valMsg').innerHTML = msg;
            document.getElementById('valIcon').innerHTML = `<i class="bi ${iconClass}"></i>`;
            validationModal.show();
        }

    </script>

    <!-- Validation Error Modal -->
    <div class="modal fade" id="validationModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: var(--phc-border-radius-card);">
                <div class="modal-header bg-danger text-white border-0 py-3">
                    <h5 class="modal-title fw-bold"><i class="bi bi-exclamation-circle-fill me-2"></i> Registration Error</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body py-5 px-5 text-center">
                    <div class="display-1 text-danger mb-4 opacity-25" id="valIcon"><i class="bi bi-calendar-x-fill"></i></div>
                    <h3 class="fw-bold mb-3" id="valTitle">Fix Year Validation</h3>
                    <p class="fs-5 mb-0 text-muted" id="valMsg">Please correct the organizational membership dates. A <strong>Start Year</strong> cannot be after the <strong>End Year</strong>.</p>
                </div>
                <div class="modal-footer border-0 pb-4 px-5 justify-content-center">
                    <button type="button" class="btn btn-danger rounded-pill px-5 fw-bold shadow-sm" data-bs-dismiss="modal">Go Back & Fix</button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        const validationModal = new bootstrap.Modal(document.getElementById('validationModal'));

        <?php if ($readonly): ?>
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('memberForm');
            if (form) {
                const elements = form.querySelectorAll('input, select, textarea, button');
                elements.forEach(el => {
                    if (el.id !== 'sidebarToggle') {
                        el.disabled = true;
                    }
                });
                const actionButtons = form.querySelectorAll('button, .btn');
                actionButtons.forEach(btn => {
                    if (btn.id !== 'sidebarToggle' && !btn.classList.contains('btn-outline-secondary')) {
                        btn.style.display = 'none';
                    }
                });
            }
        });
        <?php endif; ?>

        function addCurrentRow() {
            const body = document.getElementById('currentOrgBody');
            const rowCount = body.querySelectorAll('tr').length;
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td><select class="form-select form-select-sm" onchange="updateSubOrgs(this)"><option value="">Select Commission</option><?php foreach($main_orgs as $m): ?><option value="<?= $m['id'] ?>"><?= addslashes($m['organization_name']) ?></option><?php endforeach; ?></select></td>
                <td class="text-center"><input type="radio" name="primary_org_id" value="" required ${rowCount === 0 ? 'checked' : ''}></td>
                <td><select class="form-select form-select-sm sub-org-select" name="org_id[]" onchange="updatePrimaryVal(this)"><option value="">Select Ministry/Org</option></select></td>
                <td><input type="number" class="form-control form-select-sm yr-start" name="year_start[]" oninput="calcYears(this)" min="1900"></td>
                <td><input type="number" class="form-control form-select-sm yr-end" name="year_end[]" oninput="calcYears(this)" min="1900"><div class="form-check small mt-1"><input type="checkbox" class="form-check-input ongoing-check" onchange="toggleOngoing(this)"><label class="form-check-label">Ongoing</label><input type="hidden" name="is_ongoing_hidden[]" value="0"></div></td>
                <td class="text-center fw-bold"><input type="text" class="form-control-plaintext form-control-sm yr-calc text-center" readonly tabindex="-1"></td>
                <td>
                    <select class="form-select form-select-sm text-uppercase" name="position_id[]">
                        <option value="">Member</option>
                        <?php foreach($officer_positions as $p): ?>
                            <option value="<?= $p['id'] ?>"><?= addslashes($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td><button type="button" class="btn btn-sm btn-link text-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
            `;
            body.appendChild(tr);
        }

        function addPrevRow() {
            const body = document.getElementById('prevOrgBody');
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td><input class="form-control form-select-sm text-uppercase" name="prev_org_name[]"></td>
                <td><input type="number" class="form-control form-select-sm" name="prev_year_start[]" min="1900"></td>
                <td><input type="number" class="form-control form-select-sm" name="prev_year_end[]" min="1900"></td>
                <td>
                    <input type="text" class="form-control form-select-sm text-uppercase" name="prev_position_held[]" placeholder="Member">
                </td>
                <td><button type="button" class="btn btn-sm btn-link text-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
            `;
            body.appendChild(tr);
        }

        document.querySelectorAll('.yr-start, .yr-end').forEach(el => calcYears(el));
        document.querySelectorAll('#currentOrgBody tr').forEach(tr => filterPositions(tr));

        // Show Modals for Success/Error
        window.addEventListener('load', function() {
            <?php if (isset($_GET['saved'])): ?>
                showSystemNotice('Member profile has been updated successfully.', 'Changes Saved', 'success');
            <?php elseif (!empty($message)): ?>
                showSystemNotice('<?= addslashes($message) ?>', 'Registration Error', '<?= $message_type ?>');
            <?php endif; ?>
        });
    </script>
</body>
</html>
