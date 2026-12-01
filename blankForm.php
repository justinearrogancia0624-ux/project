<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}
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
    <title>Blank Membership Form | <?= SITE_NAME ?></title>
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

        .value-placeholder {
            border-bottom: 1px solid #000;
            height: 14px;
            width: 100%;
            margin-top: 5px;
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
            <button class="btn btn-primary px-4 rounded-pill shadow btn-sm" onclick="window.print()">Print Blank Form</button>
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
                    <div style="width: 110px; height: 110px; display: flex; align-items: center; justify-content: center; color: #999; font-size: 9px; line-height: 1.2; background: #fafafa; margin: 0 auto; border: 1px solid #000;">PASTE PHOTO<br>HERE (2x2)</div>
                </td>
                <td colspan="2" style="vertical-align: top; padding: 5px 10px; height: 40px;">
                    <span class="label">FULL NAME (LAST, FIRST, MIDDLE)</span>
                    <div class="value-placeholder"></div>
                </td>
                <td style="vertical-align: top; padding: 5px 10px; height: 40px;">
                    <span class="label">NICKNAME</span>
                    <div class="value-placeholder"></div>
                </td>
            </tr>
            <tr>
                <td style="width: 15%;">
                    <span class="label">SEX</span>
                    <div class="value-placeholder"></div>
                </td>
                <td style="width: 30%;">
                    <span class="label">DATE OF BIRTH</span>
                    <div class="value-placeholder"></div>
                </td>
                <td style="width: 40%;">
                    <span class="label">PLACE OF BIRTH</span>
                    <div class="value-placeholder"></div>
                </td>
            </tr>
        </table>

        <table class="info-grid" style="margin-top: -1px;">
            <tr>
                <td style="width: 70%;">
                    <span class="label">CURRENT ADDRESS</span>
                    <div class="value-placeholder" style="margin-top: 0;"></div>
                </td>
                <td style="width: 30%;">
                    <span class="label">KAWAN</span>
                    <div class="value-placeholder" style="margin-top: 0;"></div>
                </td>
            </tr>
            <tr>
                <td style="width: 50%;">
                    <span class="label">EDUCATIONAL BACKGROUND</span>
                    <div class="mt-1">[ ] POST GRAD &nbsp;&nbsp; [ ] COLLEGE &nbsp;&nbsp; [ ] HIGH SCHOOL</div>
                </td>
                <td style="width: 50%;">
                    <span class="label">PROFESSION / OCCUPATION</span>
                    <div class="value-placeholder" style="margin-top: 0;"></div>
                </td>
            </tr>
            <tr>
                <td style="width: 50%;">
                    <span class="label">CONTACT NUMBER/S</span>
                    <div class="value-placeholder" style="margin-top: 0;"></div>
                </td>
                <td style="width: 50%;">
                    <span class="label">EMAIL ADDRESS</span>
                    <div class="value-placeholder" style="margin-top: 0;"></div>
                </td>
            </tr>
            <tr>
                <td style="width: 50%;">
                    <span class="label">EMERGENCY CONTACT PERSON</span>
                    <div class="value-placeholder" style="margin-top: 0;"></div>
                </td>
                <td style="width: 50%;">
                    <span class="label">EMERGENCY PERSON CONTACT NO.</span>
                    <div class="value-placeholder" style="margin-top: 0;"></div>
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
                <?php for ($i = 0; $i < 6; $i++): ?>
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
                <?php for ($i = 0; $i < 2; $i++): ?>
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
                <?php for ($i = 0; $i < 6; $i++): ?>
                    <tr>
                        <td></td>
                        <td></td>
                        <td></td>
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
