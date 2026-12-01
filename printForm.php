<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Common\EccLevel;

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$member_id = (int) ($_GET['id'] ?? 0);
if (!isset($conn) || $member_id <= 0) {
    die('Invalid request.');
}

$stmt = $conn->prepare("SELECT * FROM members WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $member_id);
$stmt->execute();
$result = $stmt->get_result();
$member = $result ? $result->fetch_assoc() : null;

if (!$member) {
    die('Member not found.');
}

log_transaction($conn, $_SESSION['user_id'], 'PRINT', 'MEMBERS', $member_id, "Printed individual profile for member: {$member['first_name']} {$member['last_name']}");

$org_stmt = $conn->prepare("
    SELECT mo.*, o.organization_name, p.organization_name as parent_name
    FROM member_organizations mo
    LEFT JOIN organizations o ON mo.organization_id = o.id
    LEFT JOIN organizations p ON o.parent_id = p.id
    WHERE mo.member_id = ?
    ORDER BY mo.id ASC
");
$org_stmt->bind_param("i", $member_id);
$org_stmt->execute();
$org_result = $org_stmt->get_result();

$current_orgs = [];
$previous_orgs = [];
while ($org = $org_result->fetch_assoc()) {
    if ($org['membership_type'] === 'current') {
        $current_orgs[] = $org;
    } else {
        $previous_orgs[] = $org;
    }
}

// Fetch Training Data
$train_res = $conn->query("SELECT * FROM member_trainings WHERE member_id = $member_id ORDER BY id ASC");
$trainings = [];
while ($t = $train_res->fetch_assoc()) $trainings[] = $t;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="img/favicon-16x16.png">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <title>Member Profile | <?= htmlspecialchars($member['last_name']) ?> | <?= SITE_NAME ?></title>
    <style>
        @page {
            size: 215.9mm 330.2mm;
            margin: 0;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background-color: #525659;
            font-size: 10px;
            padding: 10px 0;
        }

        .page {
            width: 215.9mm;
            height: 330.2mm;
            padding: 10mm;
            margin: 10px auto;
            background: white;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.5);
            position: relative;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
        }

        .header-title {
            text-align: center;
            font-size: 16px;
            font-weight: 800;
            text-transform: uppercase;
            margin: 0;
            padding: 0;
        }

        .info-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
        }

        .info-grid td {
            border: 1px solid #000;
            padding: 4px 8px;
            vertical-align: top;
            height: 30px;
        }

        .label {
            font-size: 8px;
            font-weight: 700;
            color: #333;
            display: block;
            margin-bottom: 1px;
            text-transform: uppercase;
        }

        .value {
            font-weight: 700;
            font-size: 10px;
            text-transform: uppercase;
            margin-top: 1px;
        }

        .section-title {
            background-color: #f2f2f2;
            font-weight: 800;
            text-transform: uppercase;
            padding: 4px;
            border: 1px solid #000;
            border-bottom: none;
            font-size: 9px;
            margin-top: 2px;
        }

        .org-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
        }

        .org-table th,
        .org-table td {
            border: 1px solid #000;
            padding: 3px 6px;
            text-align: left;
            font-size: 9px;
            height: 22px;
        }

        .org-table th {
            background-color: #fafafa;
            font-weight: 800;
            text-transform: uppercase;
            font-size: 8px;
        }

        .org-table td.val {
            font-weight: 700;
            text-transform: uppercase;
            font-size: 10px;
        }

        .org-table td {
            font-weight: 700;
            text-transform: uppercase;
            font-size: 10px;
        }

        .privacy-box {
            border: 1px solid #000;
            padding: 8px;
            font-size: 10px;
            line-height: 1.2;
            margin-top: 5px;
            min-height: 60px;
        }

        .signature-section {
            display: flex;
            justify-content: space-between;
            margin-top: 15px;
        }

        .sig-block {
            width: 45%;
            text-align: center;
        }

        .sig-line {
            border-bottom: 2px solid #000;
            margin-bottom: 3px;
            height: 25px;
        }

        .sig-block .label {
            text-align: center;
            font-size: 10px;
        }

        @media print {
            body {
                background: none;
                padding: 0;
                margin: 0;
            }

            .page {
                margin: 0;
                box-shadow: none;
                width: 215.9mm;
                height: 330.2mm;
                page-break-after: avoid;
                overflow: hidden;
            }

            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body>
    <div class="container py-2 no-print text-center">
        <div class="alert alert-info d-inline-block py-1 px-3 mb-2 small shadow-sm border-0 rounded-pill">
            <i class="bi bi-info-circle-fill me-2"></i> <strong>Printer Tip:</strong> For best results, set paper size to <strong>Legal</strong> or <strong>8.5 x 13</strong>.
        </div>
        <div class="d-block mt-1">
            <a href="members.php" class="btn btn-secondary px-4 rounded-pill btn-sm">Back</a>
            <button class="btn btn-primary px-4 rounded-pill shadow btn-sm" onclick="window.print()">Print Document</button>
            <a href="printID.php?id=<?= $member['id'] ?>" target="_blank" class="btn btn-primary px-4 rounded-pill btn-sm">
                <i class="bi bi-card-heading me-1"></i> View/Print ID Card
            </a>
        </div>

    </div>

    <div class="page">
        <div class="d-flex justify-content-between align-items-center mb-2 pb-2" style="border-bottom: 3px solid #000;">
            <img src="img/logo_optimized.png" style="height: 50px;" alt="Logo">
            <div class="header-title flex-grow-1 mx-3">San Isidro Labrador Parish Church Membership Form</div>
        </div>

        <table class="info-grid" style="margin-bottom: 0;">
            <tr>
                <td rowspan="2" style="width: 120px; height: 120px; text-align: center; vertical-align: middle; padding: 0;">
                    <?php if ($member['picture']): ?>
                        <img src="uploads/<?= htmlspecialchars($member['picture']) ?>" style="width: 110px; height: 110px; object-fit: cover; display: block; margin: 0 auto; border: 1px solid #000;">
                    <?php else: ?>
                        <div style="width: 110px; height: 110px; display: flex; align-items: center; justify-content: center; color: #999; font-size: 9px; line-height: 1.2; background: #fafafa; margin: 0 auto; border: 1px solid #000;">PASTE PHOTO<br>HERE (2x2)</div>
                    <?php endif; ?>
                </td>
                <td colspan="2" style="vertical-align: top; padding: 5px 10px; height: 40px;">
                    <span class="label">FULL NAME (LAST, FIRST, MIDDLE)</span>
                    <div class="value" style="font-size: 12px; border-bottom: 1px solid #000; padding-bottom: 1px; margin-top: 5px;"><?= htmlspecialchars($member['last_name'] . ', ' . $member['first_name'] . ' ' . $member['middle_name']) ?></div>
                </td>
                <td style="vertical-align: top; padding: 5px 10px; height: 40px;">
                    <span class="label">NICKNAME</span>
                    <div class="value" style="font-size: 12px; border-bottom: 1px solid #000; padding-bottom: 1px; margin-top: 5px;"><?= htmlspecialchars($member['nickname'] ?: 'N/A') ?></div>
                </td>
            </tr>
            <tr>
                <td style="width: 15%;">
                    <span class="label">SEX</span>
                    <div class="value" style="margin-top: 5px;"><?= htmlspecialchars($member['sex'] ?: 'N/A') ?></div>
                </td>
                <td style="width: 30%;">
                    <span class="label">DATE OF BIRTH</span>
                    <div class="value" style="margin-top: 5px;"><?= date('F d, Y', strtotime($member['date_of_birth'])) ?></div>
                </td>
                <td style="width: 40%;">
                    <span class="label">PLACE OF BIRTH</span>
                    <div class="value" style="margin-top: 5px;"><?= htmlspecialchars($member['place_of_birth']) ?></div>
                </td>
            </tr>
        </table>

        <table class="info-grid" style="margin-top: -1px;">
            <tr>
                <td style="width: 70%;">
                    <span class="label">CURRENT ADDRESS</span>
                    <div class="value"><?= htmlspecialchars($member['current_address']) ?></div>
                </td>
                <td style="width: 30%;">
                    <span class="label">KAWAN</span>
                    <div class="value"><?= htmlspecialchars($member['purok'] === 'NONE' ? 'NONE' : $member['purok']) ?></div>
                </td>
            </tr>
            <tr>
                <td style="width: 50%;">
                    <span class="label">EDUCATIONAL BACKGROUND</span>
                    <div class="mt-1"><?= $member['education_post_grad'] ? '[X]' : '[ ]' ?> POST GRAD &nbsp;&nbsp; <?= $member['education_college'] ? '[X]' : '[ ]' ?> COLLEGE &nbsp;&nbsp; <?= $member['education_highschool'] ? '[X]' : '[ ]' ?> HIGH SCHOOL</div>
                </td>
                <td style="width: 50%;">
                    <span class="label">PROFESSION / OCCUPATION</span>
                    <div class="value"><?= htmlspecialchars($member['profession'] ?: 'N/A') ?></div>
                </td>
            </tr>
            <tr>
                <td style="width: 50%;">
                    <span class="label">CONTACT NUMBER/S</span>
                    <div class="value"><?= htmlspecialchars($member['contact_no']) ?></div>
                </td>
                <td style="width: 50%;">
                    <span class="label">EMAIL ADDRESS</span>
                    <div class="value" style="text-transform: none;"><?= htmlspecialchars($member['email']) ?></div>
                </td>
            </tr>
            <tr>
                <td style="width: 50%;">
                    <span class="label">EMERGENCY CONTACT PERSON</span>
                    <div class="value"><?= htmlspecialchars($member['emergency_contact_person'] ?: 'N/A') ?></div>
                </td>
                <td style="width: 50%;">
                    <span class="label">EMERGENCY PERSON CONTACT NO.</span>
                    <div class="value"><?= htmlspecialchars($member['emergency_contact_no'] ?: 'N/A') ?></div>
                </td>
            </tr>
        </table>

        <div class="section-title">PHC Organizational Membership</div>
        <table class="org-table">
            <thead>
                <tr>
                    <th style="width: 40px;" class="text-center">Prim</th>
                    <th style="width: 30%;">Commission</th>
                    <th style="width: 30%;">Ministry / Organization</th>
                    <th style="width: 15%;">Years Active</th>
                    <th style="width: 25%;">Position Held</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $displayed_current = 0;
                if (!empty($current_orgs)):
                    foreach ($current_orgs as $org): $displayed_current++;
                        if ($displayed_current > 6) break;
                ?>
                        <tr>
                            <td class="text-center"><?= (int)$org['is_primary'] === 1 ? '[X]' : '[ ]' ?></td>
                            <td class="val"><?= htmlspecialchars($org['parent_name'] ?: $org['organization_name']) ?></td>
                            <td class="val"><?= htmlspecialchars($org['parent_name'] ? $org['organization_name'] : 'NONE') ?></td>
                            <td><?= $org['year_start'] ?> - <?= (int)$org['is_ongoing'] === 1 ? 'Present' : $org['year_end'] ?></td>
                            <td class="val"><?= htmlspecialchars($org['position_held']) ?></td>
                        </tr>
                    <?php
                    endforeach;
                endif;
                for ($i = $displayed_current; $i < 6; $i++):
                    ?>
                    <tr>
                        <td class="text-center">[ ]</td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
        <div class="small fw-bold mb-1" style="font-size: 9px;">*Please check your primary organization</div>

        <div class="section-title">Organization Membership from Previous / Other Parish</div>
        <table class="org-table">
            <thead>
                <tr>
                    <th style="width: 60%;">Organization Name</th>
                    <th style="width: 15%;">Years Active</th>
                    <th style="width: 25%;">Position Held</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $displayed_prev = 0;
                if (!empty($previous_orgs)):
                    foreach ($previous_orgs as $org): $displayed_prev++;
                        if ($displayed_prev > 2) break;
                ?>
                        <tr>
                            <td class="val"><?= htmlspecialchars($org['previous_org_name']) ?></td>
                            <td><?= $org['year_start'] ?> - <?= $org['year_end'] ?></td>
                            <td class="val"><?= htmlspecialchars($org['position_held']) ?></td>
                        </tr>
                    <?php
                    endforeach;
                endif;
                for ($i = $displayed_prev; $i < 2; $i++):
                    ?>
                    <tr>
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <div class="section-title">For the Last 2 Years Relevant Seminars / Trainings</div>
        <table class="org-table">
            <thead>
                <tr>
                    <th style="width: 50%">Title of Seminars / Trainings</th>
                    <th style="width: 20%">Inclusive Dates</th>
                    <th style="width: 30%">Conducted / Sponsored By</th>
                </tr>
            </thead>
            <tbody>
                <?php
                for ($i = 0; $i < 6; $i++):
                    $t = $trainings[$i] ?? ['training_name' => '', 'inclusive_dates' => '', 'sponsored_by' => ''];
                ?>
                    <tr>
                        <td class="val"><?= htmlspecialchars($t['training_name']) ?></td>
                        <td class="val"><?= htmlspecialchars($t['inclusive_dates']) ?></td>
                        <td class="val"><?= htmlspecialchars($t['sponsored_by']) ?></td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <div class="privacy-box">
            <strong>DATA PRIVACY NOTICE:</strong> In compliance with the requirements of Data Privacy Act of 2012, the San Isidro Labrador Parish Church PPC commits to ensure that all personal information obtained will be secured and remain confidential. Collected personal information will only be utilized for purposes of documentation, research, and facilitation of future membership. The personal information shall not be shared or disclosed with other parties without consent unless required by law. I acknowledge that I have read and understood this notice, and consent to the use of my personal information.
        </div>

        <div class="signature-section">
            <div class="sig-block">
                <div class="sig-line"></div>
                <div class="label">Member's Signature over Printed Name</div>
            </div>
            <div class="sig-block">
                <div class="sig-line"></div>
                <div class="label">Date Signed</div>
            </div>
        </div>
    </div>
</body>

</html>