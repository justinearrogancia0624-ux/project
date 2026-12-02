<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
$can_manage = in_array($user_role, ['admin', 'superadmin', 'stockman'], true);

$currentPage = 'scrapped_properties.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32x32.png">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <title>Scrapped Properties | <?= SITE_NAME ?></title>
    <style>
        body { background: #f8fafc; color: #1f2937; }
        .page-kicker { color: #64748b; font-size: 0.82rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
        .toolbar { background: #f8fafc; border-bottom: 1px solid #e5e7eb; }
        .prop-tag { font-family: 'Courier New', Courier, monospace; letter-spacing: 1px; }
        .empty-state i { font-size: 2.5rem; color: #cbd5e1; }
        .scrap-reason { font-style: italic; border-left: 3px solid #dee2e6; padding-left: 10px; margin-top: 4px; }
        .transition-hover { transition: all 0.2s; }
        .transition-hover:hover { transform: translateY(-1px); }
    </style>
</head>
<body>
    <div class="d-flex vh-100 app-shell">
        <?php include 'sidebar.php'; ?>

        <div class="flex-grow-1 d-flex flex-column bg-white overflow-auto">
            <header class="p-3 border-bottom shadow-sm bg-white sticky-top d-flex align-items-center justify-content-between">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
            </header>

            <div class="p-4 container-fluid">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-4 flex-wrap">
                    <div>
                        <div class="page-kicker">Property Archive</div>
                        <h2 class="fw-bold d-flex align-items-center gap-2 mb-1">
                            <i class="bi bi-trash3 text-danger"></i> Scrapped Inventory
                        </h2>
                        <p class="text-muted mb-0">Registry of decommissioned or scrapped church properties.</p>
                    </div>
                </div>

                <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                    <div class="p-3 toolbar d-flex gap-3 flex-wrap align-items-center bg-light">
                        <div class="input-group input-group-sm rounded-pill overflow-hidden shadow-sm" style="max-width: 400px;">
                            <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" id="archiveSearch" class="form-control border-start-0 py-2" placeholder="Search by name, tag, or reason...">
                        </div>
                        
                        <select id="archiveCategory" class="form-select form-select-sm rounded-pill shadow-sm border-0 px-3" style="width: 180px;">
                            <option value="">All Categories</option>
                            <option value="General">General</option>
                            <option value="AV/IT">AV/IT</option>
                            <option value="Liturgical">Liturgical</option>
                            <option value="Library">Library</option>
                            <option value="Instruments">Instruments</option>
                        </select>

                        <div class="ms-auto d-flex align-items-center gap-3">
                            <span class="badge bg-danger rounded-pill px-3 py-2" id="scrapCountBadge">0 Scrapped</span>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light text-muted small text-uppercase">
                                <tr>
                                    <th class="px-4 py-3">Property Details</th>
                                    <th class="py-3">Scrap Information</th>
                                    <th class="py-3 text-end px-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="archiveBody">
                                <!-- Loaded via JS -->
                            </tbody>
                        </table>
                    </div>
                    <div class="p-3 border-top bg-light text-center small text-muted" id="archiveCountInfo">
                        Showing 0 archived properties
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
                <div class="modal-body">
                    <div class="display-4 mb-3" id="confirmIcon"></div>
                    <h3 class="fw-bold mb-2" id="confirmTitle">Confirm Action</h3>
                    <p class="text-muted mb-4" id="confirmMsg"></p>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm" id="confirmBtn">Confirm</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        let archiveData = [];
        let pendingAction = null;

        const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char]));
        
        const escapeJsString = (value) => String(value ?? '').replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/\r?\n/g, ' ');
        
        const safeUrl = (value) => {
            const url = String(value ?? '');
            return /^(uploads\/|img\/|https?:\/\/)/i.test(url) ? escapeHtml(url) : '#';
        };

        const formatDateText = (value, fallback = '---') => {
            if (!value) return fallback;
            const [datePart] = String(value).split(' ');
            const parts = datePart.split('-').map(Number);
            if (parts.length !== 3 || parts.some(Number.isNaN)) return escapeHtml(value);
            const date = new Date(parts[0], parts[1] - 1, parts[2]);
            return date.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
        };

        document.addEventListener('DOMContentLoaded', () => {
            loadArchive();
            document.getElementById('archiveSearch').addEventListener('input', renderTable);
            document.getElementById('archiveCategory').addEventListener('change', renderTable);
        });

        function loadArchive() {
            const body = document.getElementById('archiveBody');
            body.innerHTML = '<tr><td colspan="3" class="text-center py-5"><div class="spinner-border text-danger mb-2"></div><div class="text-muted small">Loading archive...</div></td></tr>';

            fetch('ajax_inventory.php?action=get_archived')
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        archiveData = res.data;
                        renderTable();
                    } else {
                        body.innerHTML = `<tr><td colspan="3" class="text-center py-5 text-danger">${escapeHtml(res.message || 'Could not load archive.')}</td></tr>`;
                    }
                })
                .catch(() => {
                    body.innerHTML = '<tr><td colspan="3" class="text-center py-5 text-danger">Connection error.</td></tr>';
                });
        }

        function renderTable() {
            const search = document.getElementById('archiveSearch').value.toLowerCase();
            const category = document.getElementById('archiveCategory').value;
            const body = document.getElementById('archiveBody');
            body.innerHTML = '';

            const filtered = archiveData.filter(item => {
                const matchesSearch =
                (item.item_name && item.item_name.toLowerCase().includes(search)) ||
                (item.item_code && item.item_code.toLowerCase().includes(search)) ||
                (item.archive_reason && item.archive_reason.toLowerCase().includes(search)) ||
                (item.archived_by_name && item.archived_by_name.toLowerCase().includes(search));

                const matchesCategory = category === '' || item.category === category;
                return matchesSearch && matchesCategory;
            });

            document.getElementById('scrapCountBadge').innerText = `${filtered.length} Scrapped`;
            document.getElementById('archiveCountInfo').innerText = `Showing ${filtered.length} of ${archiveData.length} scrapped properties`;

            if (filtered.length === 0) {
                body.innerHTML = `
                    <tr>
                        <td colspan="3" class="text-center py-5 text-muted empty-state">
                            <i class="bi bi-inboxes d-block mb-3"></i>
                            <div class="fw-bold h5">No matching records</div>
                            <div class="small">Try a different search term or category filter.</div>
                        </td>
                    </tr>
                `;
                return;
            }

            filtered.forEach(item => {
                const date = formatDateText(item.archived_at);
                const itemName = escapeHtml(item.item_name);
                const itemNameJs = escapeJsString(item.item_name);
                const proofBtn = item.invoice_path ? `<a href="${safeUrl(item.invoice_path)}" target="_blank" rel="noopener" class="btn btn-sm btn-light rounded-circle shadow-sm" title="View Proof"><i class="bi bi-eye"></i></a>` : '';

                body.innerHTML += `
                    <tr>
                        <td class="px-4">
                            <div class="d-flex align-items-center gap-3">
                                <div>
                                    <div class="fw-bold text-dark h6 mb-1">${itemName}</div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge bg-light text-dark border prop-tag x-small">${escapeHtml(item.item_code || 'N/A')}</span>
                                        <span class="badge bg-secondary-subtle text-secondary x-small">${escapeHtml(item.category || 'General')}</span>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="small text-muted mb-1">
                                <i class="bi bi-calendar-check me-1"></i> ${date} 
                                <span class="mx-1">·</span> 
                                <i class="bi bi-person me-1"></i> ${escapeHtml(item.archived_by_name || 'System')}
                            </div>
                            <div class="small scrap-reason text-wrap text-break">
                                ${escapeHtml(item.archive_reason || 'No reason provided')}
                            </div>
                        </td>
                        <td class="text-end px-4">
                            <div class="d-flex justify-content-end gap-2">
                                ${proofBtn}
                                <?php if ($can_manage): ?>
                                <button class="btn btn-sm btn-outline-primary rounded-pill px-3 transition-hover shadow-sm" onclick="openRestoreModal(${item.id}, '${itemNameJs}')">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Restore
                                </button>
                                <button class="btn btn-sm btn-outline-danger rounded-circle transition-hover" onclick="openPermanentDeleteModal(${item.id}, '${itemNameJs}')" title="Delete Permanently">
                                    <i class="bi bi-trash"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                `;
            });
        }

        function clearArchiveFilters() {
            document.getElementById('archiveSearch').value = '';
            document.getElementById('archiveCategory').value = '';
            renderTable();
        }

        function openRestoreModal(id, name) {
            const modal = new bootstrap.Modal(document.getElementById('confirmModal'));
            document.getElementById('confirmTitle').innerText = 'Restore Asset?';
            document.getElementById('confirmMsg').innerText = `Do you want to restore "${name}" to the active property ledger?`;
            
            const icon = document.getElementById('confirmIcon');
            icon.className = 'display-4 text-primary mb-3';
            icon.innerHTML = '<i class="bi bi-arrow-counterclockwise"></i>';
            
            const btn = document.getElementById('confirmBtn');
            btn.className = 'btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm';
            
            pendingAction = () => {
                fetch('ajax_inventory.php?action=restore_item', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: id, csrf_token: '<?= csrf_token() ?>' })
                })
                .then(r => r.json())
                .then(res => {
                    modal.hide();
                    if (res.success) {
                        loadArchive();
                        if (typeof showSystemNotice === 'function') showSystemNotice(res.message, 'Success', 'success');
                    } else {
                        if (typeof showSystemNotice === 'function') showSystemNotice(res.message, 'Error', 'danger');
                    }
                });
            };

            btn.onclick = pendingAction;
            modal.show();
        }

        function openPermanentDeleteModal(id, name) {
            const modal = new bootstrap.Modal(document.getElementById('confirmModal'));
            document.getElementById('confirmTitle').innerText = 'Permanent Delete';
            document.getElementById('confirmMsg').innerText = `This will permanently erase "${name}" from all records. This action cannot be undone.`;
            
            const icon = document.getElementById('confirmIcon');
            icon.className = 'display-4 text-danger mb-3';
            icon.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i>';
            
            const btn = document.getElementById('confirmBtn');
            btn.className = 'btn btn-danger w-100 rounded-pill py-2 fw-bold shadow-sm';
            
            pendingAction = () => {
                fetch('ajax_inventory.php?action=permanent_delete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: id, csrf_token: '<?= csrf_token() ?>' })
                })
                .then(r => r.json())
                .then(res => {
                    modal.hide();
                    if (res.success) {
                        loadArchive();
                        if (typeof showSystemNotice === 'function') showSystemNotice(res.message, 'Deleted', 'danger');
                    } else {
                        if (typeof showSystemNotice === 'function') showSystemNotice(res.message, 'Error', 'danger');
                    }
                });
            };

            btn.onclick = pendingAction;
            modal.show();
        }

        const shell = document.querySelector('.app-shell');
        const toggle = document.getElementById('sidebarToggle');
        if (shell && toggle) {
            toggle.addEventListener('click', () => shell.classList.toggle('sidebar-hidden'));
        }
    </script>
</body>
</html>
