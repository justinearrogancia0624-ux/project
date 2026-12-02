<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
if (!in_array($user_role, ['admin', 'superadmin', 'head'], true)) {
    header("Location: main.php");
    exit();
}

log_transaction($conn, $_SESSION['user_id'], 'PRINT', 'OFFICERS', null, "Printed PPC List of Officers");

$query = "
    SELECT
        o_parent.organization_name AS commission_name,
        o.organization_name       AS ministry_name,
        m.first_name, m.last_name,
        p.name AS position_name,
        p.default_rank,
        mo.sort_order
    FROM member_organizations mo
    JOIN members m ON mo.member_id = m.id
    JOIN organizations o ON mo.organization_id = o.id
    LEFT JOIN officer_positions p ON mo.position_id = p.id
    LEFT JOIN organizations o_parent ON o.parent_id = o_parent.id
    WHERE m.is_deleted = 0
      AND mo.membership_type = 'current'
      AND mo.position_id IS NOT NULL
      AND mo.position_id != 0
    ORDER BY
        CASE
            WHEN o_parent.id IS NULL THEN CASE
                WHEN o.organization_name LIKE 'EXECOM%'                              THEN 0
                WHEN o.organization_name LIKE 'FINANCE%'
                  OR o.organization_name LIKE 'COMMISSION ON TEMPORAL GOODS%'        THEN 1
                WHEN o.organization_name LIKE 'COMMISSION ON LITURGY%'               THEN 2
                WHEN o.organization_name LIKE 'COMMISSION ON EVANGELIZATION%'        THEN 3
                WHEN o.organization_name LIKE 'COMMISSION ON SOCIAL ACTION%'         THEN 4
                WHEN o.organization_name LIKE 'COMMISSION ON FAMILY AND LIFE%'       THEN 5
                WHEN o.organization_name LIKE 'COMMISSION ON YOUTH%'                 THEN 6
                WHEN o.organization_name LIKE 'COMMISSION ON SOCIAL COMMUNICATIONS%' THEN 7
                WHEN o.organization_name LIKE 'COMMISSION ON BASIC ECCLESIAL COMMUNITIES%' THEN 8
                ELSE 50
            END
            ELSE CASE
                WHEN o_parent.organization_name LIKE 'COMMISSION ON LITURGY%'               THEN 10
                WHEN o_parent.organization_name LIKE 'COMMISSION ON EVANGELIZATION%'        THEN 20
                WHEN o_parent.organization_name LIKE 'COMMISSION ON SOCIAL ACTION%'         THEN 30
                WHEN o_parent.organization_name LIKE 'COMMISSION ON FAMILY AND LIFE%'       THEN 40
                WHEN o_parent.organization_name LIKE 'COMMISSION ON YOUTH%'                 THEN 50
                WHEN o_parent.organization_name LIKE 'COMMISSION ON SOCIAL COMMUNICATIONS%' THEN 60
                WHEN o_parent.organization_name LIKE 'COMMISSION ON BASIC ECCLESIAL COMMUNITIES%' THEN 70
                ELSE 90
            END
        END ASC,
        CASE
            WHEN o_parent.id IS NULL THEN o.organization_name
            ELSE o_parent.organization_name
        END ASC,
        o.parent_id IS NOT NULL ASC,
        o.organization_name ASC,
        p.default_rank ASC,
        mo.sort_order ASC,
        m.last_name ASC
";

$res  = $conn->query($query);
$data = [];
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $group_key = $row['commission_name'] ?: $row['ministry_name'];
        $sub_key   = $row['commission_name'] ? $row['ministry_name'] : 'GENERAL';
        $data[$group_key][$sub_key][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="img/favicon-16x16.png">
    <title>PPC List of Officers | <?= SITE_NAME ?></title>
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <style>
        /* ── Print page setup ────────────────────────────────── */
        @page {
            size: letter portrait;
            margin: 0.55in 0.6in;
        }

        /* ── Screen body ─────────────────────────────────────── */
        body {
            background: #525659;
            font-family: 'Segoe UI', Arial, sans-serif;
            font-size: 11px;
            margin: 0;
            padding: 20px 0;
            color: #000;
        }

        /* ── Paper container (screen only look) ──────────────── */
        .paper {
            font-family: 'Times New Roman', Times, serif;
            width: 8.5in;
            padding: 0.55in 0.6in;
            margin: 0 auto;
            background: #fff;
            box-shadow: 0 2px 20px rgba(0,0,0,.45);
            box-sizing: border-box;
        }

        /* ── Document header ─────────────────────────────────── */
        .doc-header {
            text-align: center;
            margin-bottom: 20px;
        }
        .doc-header img        { max-height: 70px; margin-bottom: 5px; display: block; margin-left: auto; margin-right: auto; }
        .doc-header .name      { font-weight: bold; text-transform: uppercase; font-size: 14pt; line-height: 1.2; }
        .doc-header .address   { font-size: 11pt; margin-bottom: 10px; }
        .doc-header .title     { font-weight: bold; text-transform: uppercase; font-size: 12pt; margin-bottom: 1px; }
        .doc-header .doc-date  { font-weight: bold; text-transform: uppercase; font-size: 11pt; }

        /* ── Section headers ─────────────────────────────────── */
        .group-header {
            font-weight: bold;
            text-transform: uppercase;
            font-size: 11pt;
            border-bottom: 1.5px solid #000;
            padding-bottom: 2px;
            margin-top: 18px;
            margin-bottom: 6px;
            /* Keep header with at least 2 rows below it */
            page-break-after: avoid;
            break-after: avoid;
        }
        .sub-group-header {
            font-weight: bold;
            text-transform: uppercase;
            font-size: 9.5pt;
            padding-left: 12px;
            margin-top: 8px;
            margin-bottom: 4px;
            page-break-after: avoid;
            break-after: avoid;
        }

        /* ── Officer rows ────────────────────────────────────── */
        .officer-row {
            display: flex;
            align-items: flex-end;
            padding: 2.5px 0;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .col-pos {
            flex: 0 0 42%;
            text-transform: uppercase;
            font-size: 9pt;
            padding-right: 10px;
            line-height: 1.15;
        }
        .col-name {
            flex: 0 0 33%;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
            font-size: 9.5pt;
        }
        .col-sig {
            flex: 1;
            border-bottom: 1px solid #000;
            height: 14px;
            margin-left: 8px;
        }
        .indent-1 { padding-left: 16px; }
        .shrink   { font-size: 7.5pt !important; }

        /* ── Print overrides ─────────────────────────────────── */
        @media print {
            body   { background: none; padding: 0; margin: 0; }
            .paper { width: 100%; padding: 0; margin: 0; box-shadow: none; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>

<!-- Toolbar (screen only) -->
<div class="no-print py-2 text-center">
    <div class="d-inline-flex align-items-center gap-2 alert alert-info border-0 rounded-pill py-1 px-3 mb-2 small shadow-sm">
        <i class="bi bi-info-circle-fill"></i>
        <span><strong>Printer Tip:</strong> Use <strong>Letter</strong> paper, set margins to <strong>None</strong> in the print dialog.</span>
    </div>
    <div class="d-flex justify-content-center gap-2 mt-1">
        <button onclick="window.close()" class="btn btn-secondary btn-sm px-4 rounded-pill">
            <i class="bi bi-x-lg me-1"></i>Close
        </button>
        <button onclick="window.print()" class="btn btn-primary btn-sm px-4 rounded-pill shadow">
            <i class="bi bi-printer-fill me-1"></i>Print Document
        </button>
    </div>
</div>

<div class="paper">

    <!-- Document header -->
    <div class="doc-header">
        <img src="img/logo_optimized.png" alt="Parish Logo">
        <div class="name">San Isidro Labrador Parish Church</div>
        <div class="address">Gen. T. De Leon, Valenzuela City</div>
        <div class="title">PPC List of Officers</div>
        <div class="doc-date"><?= strtoupper(date('F d, Y')) ?></div>
    </div>

    <?php if (empty($data)): ?>
        <p class="text-center text-muted mt-5">No active officers found to display.</p>
    <?php else: ?>
        <?php foreach ($data as $group => $subs): ?>
            <div class="group-header"><?= htmlspecialchars($group) ?></div>

            <?php foreach ($subs as $sub => $officers): ?>
                <?php if ($sub !== 'GENERAL'): ?>
                    <div class="sub-group-header"><?= htmlspecialchars($sub) ?></div>
                <?php endif; ?>

                <?php foreach ($officers as $off):
                    $fullname = trim($off['first_name'] . ' ' . $off['last_name']);
                    $pos      = $off['position_name'] ?? '';
                    $indent   = ($sub !== 'GENERAL') ? ' indent-1' : '';
                    $shrink_p = strlen($pos)      > 34 ? ' shrink' : '';
                    $shrink_n = strlen($fullname) > 28 ? ' shrink' : '';
                ?>
                    <div class="officer-row<?= $indent ?>">
                        <div class="col-pos<?= $shrink_p ?>"><?= htmlspecialchars($pos) ?></div>
                        <div class="col-name<?= $shrink_n ?>"><?= htmlspecialchars($fullname) ?></div>
                        <div class="col-sig"></div>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
    <?php endif; ?>

</div><!-- .paper -->
</body>
</html>