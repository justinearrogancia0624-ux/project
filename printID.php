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

// Fetch member and their primary organization
$stmt = $conn->prepare("
    SELECT m.*, o.organization_name 
    FROM members m 
    LEFT JOIN member_organizations mo ON m.id = mo.member_id AND mo.is_primary = 1
    LEFT JOIN organizations o ON mo.organization_id = o.id
    WHERE m.id = ? AND m.is_deleted = 0 
    LIMIT 1
");
$stmt->bind_param("i", $member_id);
$stmt->execute();
$result = $stmt->get_result();
$member = $result ? $result->fetch_assoc() : null;

if (!$member) {
    die('Member not found.');
}

log_transaction($conn, $_SESSION['user_id'], 'PRINT', 'ID_CARD', $member_id, "Printed CR80 ID card for member: {$member['first_name']} {$member['last_name']}");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print ID Card | <?= htmlspecialchars($member['last_name']) ?> | <?= SITE_NAME ?></title>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <style>
        @page { size: portrait; margin: 0; }
        body { background-color: #525659; padding: 40px; font-family: 'Inter', -apple-system, sans-serif; }
        
        .print-container {
            width: 215.9mm;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        /* CR80 STANDARD SIZE (2.13" x 3.38") */
        .id-card {
            width: 2.125in;
            height: 3.375in;
            background: white;
            border-radius: 10px;
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 10px 30px rgba(0,0,0,0.5);
            box-sizing: border-box;
        }

        /* Header Section (25% Height) */
        .id-header {
            height: 25%;
            background: #005bc4; /* Vibrant Blue */
            color: white;
            display: flex;
            align-items: center;
            padding: 0 10px;
            gap: 8px;
        }

        .logo-circle {
            width: 11mm;
            height: 11mm;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            padding: 1.5px;
        }

        .church-logo {
            width: 90%;
            height: auto;
        }

        .header-text {
            display: flex;
            flex-direction: column;
            text-align: left;
            overflow: hidden;
        }

        .church-name {
            font-size: 6pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.2px;
            margin: 0;
            color: #ffffff;
            line-height: 1.2;
        }

        .church-address {
            font-size: 4pt;
            font-weight: 600;
            color: #cbd5e1; /* Light Grey Text */
            text-transform: uppercase;
            margin-top: 1px;
            line-height: 1.1;
        }

        /* Body Section */
        .id-body {
            flex-grow: 1;
            padding: 12px 10px;
            display: flex;
            flex-direction: column;
        }

        .profile-row {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 10px;
        }

        .member-photo {
            width: 13mm;
            height: 13mm;
            border-radius: 6px;
            object-fit: cover;
            background: #f8f9fa;
            flex-shrink: 0;
        }

        .member-name {
            font-size: 7.5pt;
            font-weight: 900;
            color: #000;
            line-height: 1.1;
            text-transform: uppercase;
            margin-bottom: 1px;
        }

        .member-org {
            font-size: 5pt;
            font-weight: 600;
            color: #888;
            text-transform: uppercase;
        }

        /* QR Section */
        .qr-container {
            flex-grow: 1;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .qr-wrapper {
            width: 38mm;
            height: 38mm;
            border: 0.5px solid #ddd;
            border-radius: 8px;
            padding: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Footer Section */
        .id-footer {
            background: #f1f1f1;
            padding: 8px 5px;
            text-align: center;
        }

        .footer-text {
            font-size: 4.5pt;
            font-weight: 700;
            color: #777;
            text-transform: uppercase;
            margin-bottom: 1px;
            line-height: 1.2;
        }

        .warning-text {
            font-size: 4.5pt;
            font-weight: 900;
            color: #d90429;
            text-transform: uppercase;
        }

        /* Printing Adjustments */
        * {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        @media print {
            body { background: none !important; padding: 0 !important; margin: 0 !important; }
            .no-print { display: none !important; }
            .id-card { 
                box-shadow: none !important; 
                border: 0.5px solid #eee !important;
                margin: 20mm auto !important;
            }
            .print-container { background: none !important; width: 100% !important; }
        }
    </style>
</head>
<body>
    <div class="container py-3 no-print text-center">
        <div class="alert alert-info d-inline-block py-2 px-4 shadow-sm border-0 rounded-pill mb-3">
            <i class="bi bi-printer-fill me-2"></i> <strong>CR80 Format:</strong> 2.13" x 3.38". Ensure Print Scale is 100%.
        </div>
        <div class="d-block">
            <button class="btn btn-secondary px-4 rounded-pill me-2" onclick="window.close()">Close</button>
            <button class="btn btn-primary px-5 rounded-pill shadow" onclick="window.print()"><i class="bi bi-printer"></i> Print ID Card</button>
        </div>
    </div>

    <div class="print-container">
        <div class="id-card">
            <!-- Header (Top 25%) -->
            <div class="id-header">
                <div class="logo-circle">
                    <img src="img/logo_optimized.png" class="church-logo">
                </div>
                <div class="header-text">
                    <div class="church-name">San Isidro Labrador Parish Church</div>
                    <div class="church-address">Gen. T. De Leon, Valenzuela City</div>
                </div>
            </div>

            <!-- Body Area -->
            <div class="id-body">
                <div class="profile-row">
                    <?php if ($member['picture']): ?>
                        <img src="uploads/<?= htmlspecialchars($member['picture']) ?>" class="member-photo">
                    <?php else: ?>
                        <div class="member-photo d-flex align-items-center justify-content-center bg-light">
                            <i class="bi bi-person-fill text-muted" style="font-size: 15pt;"></i>
                        </div>
                    <?php endif; ?>
                    
                    <div class="member-info">
                        <div class="member-name"><?= htmlspecialchars($member['first_name'] . ' ' . $member['last_name']) ?></div>
                        <div class="member-org"><?= htmlspecialchars($member['organization_name'] ?: 'PARISHIONER') ?></div>
                    </div>
                </div>

                <div class="qr-container">
                    <div class="qr-wrapper">
                        <?php
                            $qr_options = new QROptions([
                                'version'      => \chillerlan\QRCode\Common\Version::AUTO,
                                'eccLevel'     => EccLevel::M,
                                'addQuietzone' => false,
                                'outputBase64' => true,
                            ]);
                            $qrcode_data = (new QRCode($qr_options))->render((string)$member_id);
                            echo '<img src="' . $qrcode_data . '" style="width: 100%; height: auto;">';
                        ?>
                    </div>
                </div>
            </div>

            <!-- Footer Section -->
            <div class="id-footer">
                <div class="footer-text">Only for attendance check-in</div>
                <div class="warning-text">Cannot be used as valid ID</div>
            </div>
        </div>
    </div>
</body>
</html>
