<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
$username = $_SESSION['username'] ?? 'User';
$display_name = $_SESSION['full_name'] ?? $username;

// Fetch Commission Stats (Officers only)
$commission_stats = [];
$res = $conn->query("
    SELECT o.id, o.organization_name, 
           (SELECT COUNT(DISTINCT mo.member_id) 
            FROM member_organizations mo 
            JOIN organizations child ON mo.organization_id = child.id
            JOIN members m ON mo.member_id = m.id
            WHERE (child.id = o.id OR child.parent_id = o.id) 
              AND m.is_deleted = 0 
              AND mo.membership_type = 'current'
              AND mo.position_id IS NOT NULL AND mo.position_id != 0
           ) as officer_count,
           (SELECT CONCAT(m.first_name, ' ', m.last_name)
            FROM member_organizations mo
            JOIN members m ON mo.member_id = m.id
            JOIN officer_positions p ON mo.position_id = p.id
            WHERE mo.organization_id = o.id 
              AND m.is_deleted = 0 
              AND mo.membership_type = 'current'
              AND p.default_rank = 1
            LIMIT 1
           ) as head_name
    FROM organizations o 
    WHERE o.parent_id IS NULL AND o.is_active = 1 AND o.membership_type = 'current' AND o.is_deleted = 0
    ORDER BY o.organization_name ASC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $commission_stats[] = $row;
    }
}

// Fetch Ministry Stats (Officers only)
$ministry_stats = [];
$res = $conn->query("
    SELECT o.id, o.organization_name, COUNT(DISTINCT mo.member_id) as officer_count,
           (SELECT CONCAT(m.first_name, ' ', m.last_name)
            FROM member_organizations mo
            JOIN members m ON mo.member_id = m.id
            JOIN officer_positions p ON mo.position_id = p.id
            WHERE mo.organization_id = o.id 
              AND m.is_deleted = 0 
              AND mo.membership_type = 'current'
              AND p.default_rank = 1
            LIMIT 1
           ) as head_name
    FROM organizations o 
    LEFT JOIN member_organizations mo ON o.id = mo.organization_id 
        AND mo.membership_type = 'current' 
        AND mo.position_id IS NOT NULL AND mo.position_id != 0
    LEFT JOIN members m ON mo.member_id = m.id AND m.is_deleted = 0
    WHERE o.parent_id IS NOT NULL AND o.is_active = 1 AND o.membership_type = 'current' AND o.is_deleted = 0
    GROUP BY o.id, o.organization_name
    ORDER BY o.organization_name ASC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $ministry_stats[] = $row;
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
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <title>List of Officers | <?= SITE_NAME ?></title>
    <style>
        :root {
            --phc-indigo: #4f46e5;
            --indigo-600: #4f46e5;
            --indigo-50: #eef2ff;
        }
        .stat-card { transition: transform 0.2s; border-radius: 12px; }
        .stat-card:hover { transform: translateY(-5px); cursor: pointer; }
        .transition-hover {
            transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out !important;
        }
        .transition-hover:hover {
            transform: translateY(-3px);
            box-shadow: 0 .5rem 1rem rgba(0,0,0,.15) !important;
            cursor: pointer;
        }
        .member-avatar {
            width: 45px;
            height: 45px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid #fff;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .officer-row {
            user-select: none;
        }
        .drag-handle {
            cursor: grab;
            opacity: 0.5;
            transition: opacity 0.2s;
        }
        .officer-row:hover .drag-handle {
            opacity: 1;
        }
        .dragging {
            opacity: 0.5;
            background: var(--indigo-50);
        }
        /* Print button on cards */
        .card-wrapper {
            position: relative;
        }
        .card-print-btn {
            position: absolute;
            top: 8px;
            right: 8px;
            opacity: 0;
            transition: opacity 0.2s ease;
            z-index: 5;
        }
        .card-wrapper:hover .card-print-btn {
            opacity: 1;
        }
    </style>
</head>
<body>
    <div class="d-flex vh-100 app-shell">
        <?php include 'sidebar.php'; ?>

        <div class="flex-grow-1 d-flex flex-column bg-white overflow-auto">
            <header class="p-3 border-bottom shadow-sm d-flex align-items-center justify-content-between sticky-top bg-white">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
                <div class="d-flex align-items-center gap-3">
                    <span class="fw-bold d-none d-md-inline"><?= htmlspecialchars($display_name) ?></span>
                    <div class="badge bg-primary text-uppercase"><?= $user_role ?></div>
                </div>
            </header>
            
            <div class="p-4">
                <div class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <h2 class="fw-bold d-flex align-items-center gap-2 mb-1">
                            <i class="bi bi-person-badge text-primary"></i>
                            List of Officers
                        </h2>
                        <p class="text-muted mb-0">Click on a commission or ministry to manage its current leadership hierarchy.</p>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="print_officers.php" target="_blank" class="btn btn-primary rounded-pill px-4 py-2 shadow-sm d-flex align-items-center justify-content-center gap-2">
                            <i class="bi bi-printer-fill"></i> PRINT FULL DIRECTORY
                        </a>
                    </div>
                </div>
                
                <div class="mb-4">
                    <h4 class="fw-bold mb-3 d-flex align-items-center gap-2">
                        <i class="bi bi-building"></i> Parish Commissions
                    </h4>
                </div>
                <div class="row g-3 mb-5">
                    <?php if (empty($commission_stats)): ?>
                        <div class="col-12"><div class="alert alert-light text-center py-4 border-dashed">No commissions found.</div></div>
                    <?php else: ?>
                        <?php foreach ($commission_stats as $stat): ?>
                            <div class="col-sm-6 col-md-4 col-xl-3">
                                <div class="card-wrapper">
                                    <div class="card h-100 border-0 shadow-sm rounded-4 transition-hover" onclick="showOfficers(<?= $stat['id'] ?>, true)">
                                        <div class="card-body p-3 d-flex align-items-center">
                                            <div class="bg-primary-subtle text-primary-emphasis rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px;">
                                                <i class="bi bi-diagram-3-fill fs-4"></i>
                                            </div>
                                            <div class="ms-3 text-start">
                                                <h6 class="mb-0 fw-bold text-dark lh-base text-uppercase" style="font-size: 0.85rem;"><?= htmlspecialchars($stat['organization_name']) ?></h6>
                                                <?php if ($stat['head_name']): ?>
                                                    <div class="text-primary fw-bold mb-1" style="font-size: 0.7rem;">
                                                        <i class="bi bi-person-fill"></i> <?= htmlspecialchars($stat['head_name']) ?>
                                                    </div>
                                                <?php endif; ?>
                                                <small class="text-muted" style="font-size: 0.75rem;"><?= $stat['officer_count'] ?> Total Officers</small>
                                            </div>
                                        </div>
                                    </div>
                                    <a href="print_officers_commission.php?commission_id=<?= $stat['id'] ?>" target="_blank"
                                       class="btn btn-sm btn-primary card-print-btn rounded-pill shadow-sm"
                                       onclick="event.stopPropagation()" title="Print Commission Officers">
                                        <i class="bi bi-printer-fill"></i>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="mb-4">
                    <h4 class="fw-bold mb-3 d-flex align-items-center gap-2">
                        <i class="bi bi-diagram-3"></i> Ministries & Organizations
                    </h4>
                </div>
                <div class="row g-3 mb-5">
                    <?php if (empty($ministry_stats)): ?>
                        <div class="col-12"><div class="alert alert-light text-center py-4 border-dashed">No ministries or organizations found.</div></div>
                    <?php else: ?>
                        <?php foreach ($ministry_stats as $stat): ?>
                            <div class="col-sm-6 col-md-4 col-xl-3">
                                <div class="card-wrapper">
                                    <div class="card h-100 border-0 shadow-sm rounded-4 transition-hover" onclick="showOfficers(<?= $stat['id'] ?>, false)">
                                        <div class="card-body p-3 d-flex align-items-center">
                                            <div class="bg-light text-primary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px;">
                                                <span class="fw-bold fs-5"><?= $stat['officer_count'] ?></span>
                                            </div>
                                            <div class="ms-3 text-start">
                                                <h6 class="mb-0 fw-bold text-dark lh-base text-uppercase" style="font-size: 0.85rem;"><?= htmlspecialchars($stat['organization_name']) ?></h6>
                                                <?php if ($stat['head_name']): ?>
                                                    <div class="text-primary fw-bold mb-1" style="font-size: 0.7rem;">
                                                        <i class="bi bi-person-fill"></i> <?= htmlspecialchars($stat['head_name']) ?>
                                                    </div>
                                                <?php endif; ?>
                                                <small class="text-muted" style="font-size: 0.75rem;">Active Officers</small>
                                            </div>
                                        </div>
                                    </div>
                                    <a href="print_officers_ministry.php?org_id=<?= $stat['id'] ?>" target="_blank"
                                       class="btn btn-sm btn-primary card-print-btn rounded-pill shadow-sm"
                                       onclick="event.stopPropagation()" title="Print Organization Officers">
                                        <i class="bi bi-printer-fill"></i>
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Officers Modal -->
    <div class="modal fade" id="officersModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-0 pb-0">
                    <div>
                        <h5 class="modal-title fw-bold" id="orgName">Organization Name</h5>
                        <p class="text-muted small mb-0">Current Officers (Ranked Hierarchy)</p>
                    </div>
                    <div class="ms-auto">
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body py-4">
                    <div id="officersList" class="list-group list-group-flush border rounded-4 overflow-hidden">
                        <!-- Officers will be loaded here -->
                        <div class="text-center py-5">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 text-end d-none" id="saveOrderContainer">
                        <div class="small text-muted mb-2 text-start px-2"><i class="bi bi-info-circle"></i> Drag to adjust hierarchy. The first entry is the head (e.g. Chairman).</div>
                        <button class="btn btn-primary rounded-pill px-4 shadow-sm" onclick="saveOrder()">
                            Save Hierarchy Order
                        </button>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 d-flex justify-content-between align-items-center">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                    <a id="modalPrintBtn" href="#" target="_blank" class="btn btn-outline-primary rounded-pill px-4 d-flex align-items-center gap-2">
                        <i class="bi bi-printer-fill"></i> Print Officers
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const shell = document.querySelector('.app-shell');
        const toggle = document.getElementById('sidebarToggle');
        if (shell && toggle) {
            toggle.addEventListener('click', function () {
                shell.classList.toggle('sidebar-hidden');
            });
        }

        const officersModal = new bootstrap.Modal(document.getElementById('officersModal'));
        const officersList = document.getElementById('officersList');
        const orgNameHeader = document.getElementById('orgName');
        const saveOrderBtn = document.getElementById('saveOrderContainer');
        let currentOrgId = null;
        let currentMembers = [];
        let draggingEle = null;

        const modalPrintBtn = document.getElementById('modalPrintBtn');

        async function showOfficers(orgId, isCommission) {
            currentOrgId = orgId;
            saveOrderBtn.classList.add('d-none');
            
            // Update modal print button URL based on org type
            if (isCommission) {
                modalPrintBtn.href = `print_officers_commission.php?commission_id=${orgId}`;
            } else {
                modalPrintBtn.href = `print_officers_ministry.php?org_id=${orgId}`;
            }

            orgNameHeader.innerText = 'Loading...';
            officersList.innerHTML = `
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            `;
            officersModal.show();

            try {
                const response = await fetch(`ajax_officers.php?org_id=${orgId}`);
                const data = await response.json();

                if (data.success) {
                    orgNameHeader.innerText = data.org_name;
                    currentMembers = data.members;
                    renderOfficers(data.is_commission);
                    setupDragAndDrop();
                } else {
                    officersList.innerHTML = `<div class="alert alert-danger mx-3 my-3">${data.message}</div>`;
                }
            } catch (error) {
                officersList.innerHTML = `<div class="alert alert-danger mx-3 my-3">Error loading members. Please try again.</div>`;
            }
        }

        function renderOfficers(isCommission) {
            if (currentMembers.length === 0) {
                officersList.innerHTML = '<div class="text-center py-5 text-muted">No members found in this group.</div>';
                return;
            }

            officersList.innerHTML = currentMembers.map((m, index) => `
                <div class="list-group-item d-flex align-items-center p-3 officer-row" draggable="true" data-mo-id="${m.mo_id}">
                    <div class="drag-handle me-3 text-muted"><i class="bi bi-grip-vertical"></i></div>
                    <div class="me-3 fw-bold text-muted" style="width: 25px;">${index + 1}.</div>
                    <img src="uploads/${m.picture}" class="member-avatar me-3" onerror="this.src='img/userProfileicon.png'">
                    <div class="flex-grow-1">
                        <div class="fw-bold text-dark d-flex align-items-center gap-2">
                            ${m.name}
                            ${m.is_primary ? '<span class="badge bg-primary-subtle text-primary-emphasis rounded-pill fw-normal" style="font-size: 0.6rem;">PRIMARY</span>' : ''}
                        </div>
                        <div class="text-muted small lh-1 mt-1">
                            <span class="text-primary fw-bold" style="font-size: 0.7rem;">${m.position_name || m.role}</span>
                            ${isCommission ? `<span class="mx-1 text-light">|</span> <span class="text-uppercase" style="font-size: 0.65rem;">${m.group}</span>` : ''}
                        </div>
                    </div>
                    <a href="memberForm.php?id=${m.id}" class="btn btn-sm btn-outline-primary rounded-pill ms-3 shadow-sm">
                        <i class="bi bi-eye"></i>
                    </a>
                </div>
            `).join('');
        }

        function setupDragAndDrop() {
            const rows = officersList.querySelectorAll('.officer-row');
            rows.forEach(row => {
                row.addEventListener('dragstart', handleDragStart);
                row.addEventListener('dragenter', handleDragEnter);
                row.addEventListener('dragover', handleDragOver);
                row.addEventListener('dragleave', handleDragLeave);
                row.addEventListener('drop', handleDrop);
                row.addEventListener('dragend', handleDragEnd);
            });
        }

        function handleDragStart(e) {
            draggingEle = e.target.closest('.officer-row');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/html', draggingEle.innerHTML);
            draggingEle.classList.add('dragging');
        }

        function handleDragEnd(e) {
            draggingEle.classList.remove('dragging');
            const rows = officersList.querySelectorAll('.officer-row');
            rows.forEach(row => row.classList.remove('drag-over'));
        }

        function handleDragOver(e) {
            e.preventDefault(); 
            const row = e.target.closest('.officer-row');
            if (row && row !== draggingEle) {
                row.classList.add('drag-over');
            }
        }
        
        function handleDragEnter(e) {
             const row = e.target.closest('.officer-row');
             if(row) row.classList.add('drag-over');
        }

        function handleDragLeave(e) {
             const row = e.target.closest('.officer-row');
             if(row) row.classList.remove('drag-over');
        }

        function handleDrop(e) {
            e.stopPropagation();
            const dropTarget = e.target.closest('.officer-row');
            if (draggingEle !== dropTarget) {
                const allRows = [...officersList.querySelectorAll('.officer-row')];
                const draggingIndex = allRows.indexOf(draggingEle);
                const dropIndex = allRows.indexOf(dropTarget);
                
                const draggingMember = currentMembers[draggingIndex];
                currentMembers.splice(draggingIndex, 1);
                currentMembers.splice(dropIndex, 0, draggingMember);
                
                const isCommission = currentMembers.some(m => m.group);
                renderOfficers(isCommission);
                setupDragAndDrop();
                saveOrderBtn.classList.remove('d-none');
            }
            return false;
        }

        async function saveOrder() {
            const orderData = currentMembers.map((m, i) => ({
                mo_id: m.mo_id,
                sort_order: i
            }));

            try {
                const response = await fetch(`ajax_officers.php?action=update_order&org_id=${encodeURIComponent(currentOrgId)}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(orderData)
                });
                const data = await response.json();
                if (data.success) {
                    saveOrderBtn.classList.add('d-none');
                    officersModal.hide();
                    if (typeof showSystemNotice === 'function') showSystemNotice('Organization order updated successfully.', 'Order Saved', 'success');
                } else {
                    if (typeof showSystemNotice === 'function') showSystemNotice(data.message, 'Order Error', 'danger');
                    else alert('Error saving order: ' + data.message);
                }
            } catch (error) {
                if (typeof showSystemNotice === 'function') showSystemNotice('An unexpected error occurred while saving the order.', 'System Error', 'danger');
                else alert('Error saving order.');
            }
        }

        // Auto-open if org_id is in URL
        window.addEventListener('load', () => {
            const urlParams = new URLSearchParams(window.location.search);
            const orgId = urlParams.get('org_id');
            const isCommission = urlParams.get('is_commission') === '1';
            if (orgId) {
                showOfficers(orgId, isCommission);
            }
        });
    </script>
</body>
</html>
