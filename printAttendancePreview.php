<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    exit('Unauthorized');
}

$event_id = (int)($_GET['event_id'] ?? 0);
if ($event_id <= 0) exit('Invalid Event');

// Fetch event details
$stmt = $conn->prepare("SELECT * FROM events WHERE id = ? AND is_deleted = 0");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();

if (!$event) exit('Event not found');

// Fetch Attendance List
$query = "SELECT a.*, m.first_name, m.last_name, m.nickname, m.purok,
                 (SELECT o.organization_name 
                  FROM member_organizations mo2 
                  JOIN organizations o ON mo2.organization_id = o.id 
                  WHERE mo2.member_id = a.member_id AND mo2.is_primary = 1 LIMIT 1) as primary_org
          FROM attendance a 
          LEFT JOIN members m ON a.member_id = m.id 
          WHERE a.event_id = $event_id 
          ORDER BY a.check_in_time ASC";
$result = $conn->query($query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Report | <?= htmlspecialchars($event['event_name']) ?> | <?= SITE_NAME ?></title>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <style>
        @page {
            size: 215.9mm 330.2mm;
            margin: 0;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background-color: #525659;
            font-size: 11px;
            padding: 20px 0;
        }

        .page {
            width: 215.9mm;
            min-height: 330.2mm;
            padding: 15mm;
            margin: 0 auto;
            background: white;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.5);
            position: relative;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
        }

        .header-title {
            text-align: center;
            font-size: 18px;
            font-weight: 800;
            text-transform: uppercase;
            margin: 0;
        }

        .table-attendance {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        .table-attendance th, .table-attendance td {
            border: 1px solid #000;
            padding: 6px 10px;
            vertical-align: middle;
        }

        .table-attendance th {
            background-color: #f2f2f2;
            font-weight: 800;
            text-transform: uppercase;
            font-size: 10px;
            text-align: center;
        }

        .val-name { font-weight: 800; text-transform: uppercase; }
        .val-org { font-weight: 600; font-size: 10px; text-transform: uppercase; color: #444; }

        .signature-section {
            margin-top: auto;
            padding-top: 50px;
            display: flex;
            justify-content: flex-end;
        }

        .sig-box {
            width: 250px;
            text-align: center;
        }

        .sig-line {
            border-top: 2px solid #000;
            margin-bottom: 5px;
        }

        @media print {
            body { background: none; padding: 0; margin: 0; }
            .page { margin: 0; box-shadow: none; width: 215.9mm; height: 330.2mm; page-break-after: avoid; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="container py-2 no-print text-center">
        <div class="alert alert-info d-inline-block py-1 px-3 mb-2 small shadow-sm border-0 rounded-pill">
            <i class="bi bi-info-circle-fill me-2"></i> <strong>Printer Tip:</strong> For best results, set paper size to <strong>Legal (8.5 x 13)</strong>.
        </div>
        <div class="d-block mt-1">
            <button class="btn btn-secondary px-4 rounded-pill btn-sm" onclick="window.close()">Close Preview</button>
            <button class="btn btn-primary px-4 rounded-pill shadow btn-sm" onclick="window.print()">
                <i class="bi bi-printer-fill me-1"></i> Print Attendance
            </button>
        </div>
    </div>

    <div class="page">
        <div class="d-flex justify-content-between align-items-center mb-3 pb-3" style="border-bottom: 3px solid #000;">
            <img src="img/logo_optimized.png" style="height: 60px;" alt="Logo">
            <div class="flex-grow-1 text-center mx-3">
                <div class="header-title">San Isidro Labrador Parish Church</div>
                <div class="fw-bold text-uppercase" style="font-size: 14px;">Official Attendance Report</div>
                <div class="small text-muted mt-1">Generated on <?= date('F d, Y h:i A') ?></div>
            </div>
            <div style="width: 60px;"></div>
        </div>

        <div class="mb-4">
            <h4 class="fw-bold text-uppercase mb-1 text-center"><?= htmlspecialchars($event['event_name']) ?></h4>
            <div class="text-center text-muted small">
                <i class="bi bi-calendar-event"></i> <?= date('F d, Y', strtotime($event['event_date'])) ?>
                <?php if($event['location']): ?> | <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($event['location']) ?><?php endif; ?>
            </div>
        </div>

        <table class="table-attendance">
            <thead>
                <tr>
                    <th style="width: 40px;">#</th>
                    <th>MEMBER / GUEST NAME</th>
                    <th style="width: 220px;">PRIMARY ORGANIZATION</th>
                    <th style="width: 120px;">PUROK / ADDRESS</th>
                    <th style="width: 100px;">TIME</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): $i=1; ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td class="text-center fw-bold"><?= $i++ ?></td>
                            <td class="val-name">
                                <?= $row['member_id'] ? htmlspecialchars($row['last_name'] . ', ' . $row['first_name']) : htmlspecialchars($row['guest_name']) ?>
                            </td>
                            <td class="val-org">
                                <?= $row['member_id'] ? htmlspecialchars($row['primary_org'] ?: 'N/A') : 'GUEST' ?>
                            </td>
                            <td class="text-center small">
                                <?= $row['member_id'] ? htmlspecialchars($row['purok'] ?: 'N/A') : htmlspecialchars($row['guest_address'] ?: 'N/A') ?>
                            </td>
                            <td class="text-center">
                                <?= date('h:i A', strtotime($row['check_in_time'])) ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center py-5 text-muted italic">No attendance records found for this event.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="signature-section">
            <div class="sig-box">
                <div class="sig-line"></div>
                <div class="fw-bold text-uppercase" style="font-size: 10px;">Certified Correct By</div>
                <div class="small text-muted">(Signature over Printed Name)</div>
            </div>
        </div>
    </div>
</body>
</html>
