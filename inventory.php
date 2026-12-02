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
$can_delete = in_array($user_role, ['admin', 'superadmin', 'stockman'], true);

$currentPage = 'inventory.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32x32.png">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <title>Property Management | <?= SITE_NAME ?></title>
    <style>
        :root {
            --bs-body-bg: #f8f9fa;
        }
        .page-kicker { color: #64748b; font-size: 0.8rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
        .prop-tag { font-family: 'Courier New', Courier, monospace; letter-spacing: 1px; }
        
        .nav-tabs-ledger {
            border-bottom: 1px solid #dee2e6;
        }
        .nav-tabs-ledger .nav-link {
            border: none;
            border-bottom: 2px solid transparent;
            color: #6c757d;
            font-weight: 600;
            padding: 0.75rem 1rem;
            margin-bottom: -1px;
        }
        .nav-tabs-ledger .nav-link.active, .nav-tabs-ledger .nav-item.show .nav-link {
            color: #0d6efd;
            border-color: #0d6efd;
            background: none;
        }

        .table-hover-subtle tbody tr:hover {
            background-color: #f1f7ff;
        }
        .table-hover-subtle tbody tr:hover.item-row {
             cursor: pointer;
        }

        .sortable-header { cursor: pointer; transition: background 0.2s; }
        .sortable-header:hover { background-color: #e9ecef !important; }
        .sort-icon { font-size: 0.8rem; color: #adb5bd; margin-left: 5px; }
        .sort-active { color: #0d6efd !important; }

        .suggestion-box { position: absolute; z-index: 1050; width: 100%; max-height: 200px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 0.5rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); background: white; margin-top: 2px; }
        .suggestion-item { padding: 0.5rem 1rem; cursor: pointer; transition: background 0.2s; }
        .suggestion-item:hover { background-color: #f1f7ff; }

        .drop-zone { border: 2px dashed #dee2e6; cursor: pointer; transition: all 0.2s; position: relative; background: #f8f9fa; }
        .drop-zone:hover, .drop-zone.dragover { border-color: #0d6efd; background-color: #f1f7ff !important; }
        .drop-zone-icon { font-size: 3rem; color: #6c757d; transition: color 0.2s; }
        .drop-zone:hover .drop-zone-icon { color: #0d6efd; }
        .item-selected { background-color: #e7f1ff !important; border-left: 4px solid #0d6efd; }
        .empty-state i { font-size: 2rem; color: #94a3b8; }
        
        .animate-pulse { animation: pulse-red 1.5s infinite; }
        @keyframes pulse-red { 0% { opacity: 1; } 50% { opacity: 0.5; } 100% { opacity: 1; } }

        /* Completed receipt view */
        .receipt-timeline { display: flex; align-items: center; gap: 0; }
        .receipt-timeline .tl-node { text-align: center; flex: 0 0 auto; }
        .receipt-timeline .tl-line { flex: 1; border-top: 2px dashed #dee2e6; margin: 0 8px; }
        .receipt-timeline .tl-icon { width: 42px; height: 42px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; margin: 0 auto 4px; }
        .receipt-timeline .tl-label { font-size: 0.65rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #6c757d; }
        .receipt-timeline .tl-date { font-size: 0.75rem; font-weight: 600; }
        .item-receipt-card { border: 1px solid #e9ecef; border-radius: 10px; padding: 10px 14px; margin-bottom: 8px; }
        .item-receipt-card:last-child { margin-bottom: 0; }
        .cond-badge { font-size: 0.7rem; padding: 2px 8px; border-radius: 20px; font-weight: 600; }
        .cond-Good { background: #d1fae5; color: #065f46; }
        .cond-Fair { background: #dbeafe; color: #1e40af; }
        .cond-Needs-Repair { background: #fef3c7; color: #92400e; }
        .cond-Damaged { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body class="bg-light">
    <div class="d-flex vh-100 app-shell">
        <?php include 'sidebar.php'; ?>

        <div class="flex-grow-1 d-flex flex-column overflow-auto">
            <header class="p-3 border-bottom shadow-sm bg-white sticky-top d-flex align-items-center justify-content-between">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
            </header>

            <main class="p-4 container-fluid">
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-header bg-white p-4 border-0">
                        <div class="d-flex justify-content-between align-items-start gap-3 mb-3 flex-wrap">
                            <div>
                                <div class="page-kicker">Church property registry</div>
                                <h2 class="fw-bold d-flex align-items-center gap-2 mb-1">
                                    <i class="bi bi-box-seam text-primary"></i> Property Management
                                </h2>
                                <p class="text-muted mb-0">Track church assets, borrowing requests, and repair status.</p>
                            </div>
                        </div>

                        <!-- Modern Tab Navigation -->
                        <ul class="nav nav-tabs nav-tabs-ledger" id="inventoryTabs">
                            <li class="nav-item">
                                <button class="nav-link active" id="ledger-tab" data-bs-toggle="tab" data-bs-target="#ledgerContent" type="button">
                                    <i class="bi bi-journal-text me-2"></i> Property Ledger
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="nav-link" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pendingContent" type="button" onclick="loadRequests()">
                                    <i class="bi bi-clock-history me-2"></i> Pending Requests <span class="badge bg-secondary-subtle text-secondary-emphasis rounded-pill ms-1" id="pendingCountBadge">0</span>
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="nav-link" id="returning-tab" data-bs-toggle="tab" data-bs-target="#returningContent" type="button" onclick="loadRequests()">
                                    <i class="bi bi-arrow-left-right me-2"></i> Returning Items <span class="badge bg-secondary-subtle text-secondary-emphasis rounded-pill ms-1" id="returningCountBadge">0</span>
                                </button>
                            </li>
                            <li class="nav-item">
                                <button class="nav-link" id="history-tab" data-bs-toggle="tab" data-bs-target="#historyContent" type="button" onclick="loadRequests()">
                                    <i class="bi bi-archive me-2"></i> Completed History <span class="badge bg-secondary-subtle text-secondary-emphasis rounded-pill ms-1" id="historyCountBadge">0</span>
                                </button>
                            </li>
                        </ul>
                    </div>
                    
                    <div class="card-body p-4">
                        <div class="tab-content" id="inventoryTabsContent">
                            <!-- LEDGER TAB -->
                            <div class="tab-pane fade show active" id="ledgerContent">
                                <div class="mb-3 d-flex justify-content-between align-items-center">
                                    <p class="text-muted small mb-0">Registry of all individual church properties and their conditions.</p>
                                    <?php if ($can_manage): ?>
                                    <button class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#itemModal" onclick="resetItemForm()">
                                        <i class="bi bi-plus-lg me-1"></i> Add Property
                                    </button>
                                    <?php endif; ?>
                                </div>

                                <?php
                                $pending_reqs = [];
                                if (in_array($user_role, ['admin', 'superadmin'], true)) {
                                    $res_reqs = $conn->query("
                                        SELECT r.*, i.item_name, i.item_code, u.full_name as requester_name
                                        FROM inventory_requests r
                                        JOIN inventory_items i ON r.item_id = i.id
                                        JOIN users u ON r.requested_by = u.id
                                        WHERE r.status = 'pending'
                                        ORDER BY r.created_at DESC
                                    ");
                                    if ($res_reqs) {
                                        while ($row = $res_reqs->fetch_assoc()) {
                                            $pending_reqs[] = $row;
                                        }
                                    }
                                }
                                ?>
                                <?php if (in_array($user_role, ['admin', 'superadmin'], true)): ?>
                                    <div class="card border border-warning shadow-sm rounded-4 mb-4" id="pendingStatusRequestsPanel" style="display: <?= empty($pending_reqs) ? 'none' : 'block' ?>;">
                                        <div class="card-header bg-warning-subtle text-warning-emphasis border-0 py-3 px-4 d-flex justify-content-between align-items-center">
                                            <h5 class="fw-bold mb-0"><i class="bi bi-exclamation-triangle-fill text-warning me-2"></i> Pending Property Requests</h5>
                                            <span class="badge bg-warning text-dark rounded-pill fw-bold" id="pendingStatusRequestsCount"><?= count($pending_reqs) ?></span>
                                        </div>
                                        <div class="card-body p-0">
                                            <div class="table-responsive">
                                                <table class="table align-middle mb-0 text-dark">
                                                    <thead class="table-light small text-uppercase text-muted">
                                                        <tr>
                                                            <th class="px-4 py-2">Property</th>
                                                            <th class="py-2">Requested By</th>
                                                            <th class="py-2">Type</th>
                                                            <th class="py-2">Notes</th>
                                                            <th class="py-2">Date Requested</th>
                                                            <th class="text-end px-4 py-2">Actions</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="pendingStatusRequestsBody">
                                                        <?php foreach ($pending_reqs as $pr): ?>
                                                        <tr id="req-row-<?= $pr['id'] ?>">
                                                            <td class="px-4">
                                                                <strong class="prop-tag text-primary"><?= htmlspecialchars($pr['item_code']) ?></strong>
                                                                <div class="fw-bold"><?= htmlspecialchars($pr['item_name']) ?></div>
                                                            </td>
                                                            <td><?= htmlspecialchars($pr['requester_name']) ?></td>
                                                            <td>
                                                                <span class="badge bg-secondary text-uppercase"><?= htmlspecialchars($pr['request_type']) ?></span>
                                                            </td>
                                                            <td><?= htmlspecialchars($pr['request_notes'] ?? '') ?></td>
                                                            <td><?= date('M d, Y h:i A', strtotime($pr['created_at'])) ?></td>
                                                            <td class="text-end px-4">
                                                                <button class="btn btn-sm btn-success rounded-pill px-3 me-2 fw-bold" onclick="approveStatusRequest(<?= $pr['id'] ?>)">
                                                                    <i class="bi bi-check-lg me-1"></i> Approve
                                                                </button>
                                                                <button class="btn btn-sm btn-danger rounded-pill px-3 fw-bold" onclick="rejectStatusRequest(<?= $pr['id'] ?>)">
                                                                    <i class="bi bi-x-lg me-1"></i> Reject
                                                                </button>
                                                            </td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
        
                                <div class="card border">
                                    <div class="p-3 bg-light border-bottom d-flex gap-2 flex-wrap align-items-center">
                                        <div class="input-group input-group-sm rounded-pill overflow-hidden" style="max-width: 360px;">
                                            <span class="input-group-text bg-white border-end-0"><i class="bi bi-search"></i></span>
                                            <input type="text" id="ledgerSearch" class="form-control border-start-0" placeholder="Search tag, name, brand, S/N...">
                                        </div>
                                        <select id="ledgerCategory" class="form-select form-select-sm rounded-pill" style="width: 160px;">
                                            <option value="">All Categories</option>
                                            <option value="General">General</option>
                                            <option value="AV/IT">AV/IT</option>
                                            <option value="Liturgical">Liturgical</option>
                                            <option value="Library">Library</option>
                                            <option value="Instruments">Instruments</option>
                                        </select>
                                        <select id="ledgerStatus" class="form-select form-select-sm rounded-pill" style="width: 160px;">
                                            <option value="">All Statuses</option>
                                            <option value="Available">Available</option>
                                            <option value="Reserved">Reserved</option>
                                            <option value="Borrowed">Borrowed</option>
                                            <option value="In Repair">In Repair</option>
                                        </select>
                                        <button class="btn btn-sm btn-light rounded-pill border px-3 ms-auto" type="button" onclick="clearLedgerFilters()">
                                            <i class="bi bi-x-circle me-1"></i> Clear
                                        </button>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-hover-subtle align-middle mb-0">
                                            <thead class="table-light text-muted small text-uppercase">
                                                <tr>
                                                    <th class="px-4 py-3 sortable-header" onclick="changeLedgerSort('item_code')">Tag Number <i class="bi bi-arrow-down-up sort-icon" id="sort-item_code"></i></th>
                                                    <th class="py-3 sortable-header" onclick="changeLedgerSort('item_name')">Asset Description <i class="bi bi-arrow-down-up sort-icon" id="sort-item_name"></i></th>
                                                    <th class="py-3 sortable-header" onclick="changeLedgerSort('availability_status')">Status <i class="bi bi-arrow-down-up sort-icon" id="sort-availability_status"></i></th>
                                                    <th class="py-3 sortable-header" onclick="changeLedgerSort('condition_status')">Condition <i class="bi bi-arrow-down-up sort-icon" id="sort-condition_status"></i></th>
                                                    <th class="text-end px-4 py-3">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody id="ledgerBody"></tbody>
                                        </table>
                                    </div>
                                    <div class="p-3 border-top bg-light d-flex justify-content-between align-items-center">
                                        <div class="small text-muted" id="ledgerCountInfo">Showing 0 of 0 properties</div>
                                        <nav><ul class="pagination pagination-sm mb-0" id="ledgerPagination"></ul></nav>
                                    </div>
                                </div>
                            </div>
        
                            <!-- PENDING REQUESTS TAB -->
                            <div class="tab-pane fade" id="pendingContent">
                                <div class="mb-3 d-flex justify-content-between align-items-center">
                                    <p class="text-muted small mb-0">Review and approve new borrowing requests.</p>
                                    <button class="btn btn-warning rounded-pill px-4 shadow-sm fw-bold" data-bs-toggle="modal" data-bs-target="#requestModal" onclick="resetRequestForm()">
                                        <i class="bi bi-plus-circle me-2"></i> New Request
                                    </button>
                                </div>
                                <div class="card border"><div class="table-responsive"><table class="table table-hover-subtle align-middle mb-0"><thead class="table-light text-muted small text-uppercase"><tr><th class="px-4 py-3">Request ID</th><th class="py-3">Borrower</th><th class="py-3">Location / Purpose</th><th class="py-3">Dates & Time</th><th class="py-3">Items</th><th class="text-end px-4 py-3">Actions</th></tr></thead><tbody id="pendingBody"></tbody></table></div></div>
                            </div>
        
                            <!-- RETURNING ITEMS TAB -->
                            <div class="tab-pane fade" id="returningContent">
                                <div class="mb-3 d-flex justify-content-between align-items-center">
                                    <p class="text-muted small mb-0">Track assets currently out and process their return.</p>
                                </div>
                                <div class="card border"><div class="table-responsive"><table class="table table-hover-subtle align-middle mb-0"><thead class="table-light text-muted small text-uppercase"><tr><th class="px-4 py-3">Request ID</th><th class="py-3">Borrower</th><th class="py-3">Location / Purpose</th><th class="py-3">Due Dates & Time</th><th class="py-3">Items</th><th class="text-end px-4 py-3">Actions</th></tr></thead><tbody id="returningBody"></tbody></table></div></div>
                            </div>
        
                            <!-- COMPLETED HISTORY TAB -->
                            <div class="tab-pane fade" id="historyContent">
                                <div class="mb-3 d-flex justify-content-between align-items-center">
                                     <p class="text-muted small mb-0">Archive of all past borrowing transactions.</p>
                                </div>
                               <div class="card border"><div class="table-responsive"><table class="table table-hover-subtle align-middle mb-0"><thead class="table-light text-muted small text-uppercase"><tr><th class="px-4 py-3">Request ID</th><th class="py-3">Borrower</th><th class="py-3">Location / Purpose</th><th class="py-3">Timeline</th><th class="py-3">Status / Items</th><th class="text-end px-4 py-3">Actions</th></tr></thead><tbody id="historyBody"></tbody></table></div></div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- MODALS -->
    <!-- ADD/EDIT ITEM MODAL -->
    <div class="modal fade" id="itemModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <form id="itemForm" enctype="multipart/form-data">
                    <input type="hidden" name="id" id="itemId">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <div class="modal-header border-0 p-4 pb-0">
                        <h4 class="fw-bold mb-0" id="itemModalTitle">Add New Property</h4>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="alert alert-primary border-0 rounded-3 d-flex align-items-center" id="nextTagAlert">
                            <i class="bi bi-tag-fill me-2 h4 mb-0"></i>
                            <div>
                                <small class="d-block opacity-75">Next Assigned Tag:</small>
                                <strong class="h5 mb-0 prop-tag" id="nextTagPreview">PROP-XXXX</strong>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-4 position-relative">
                                <label class="form-label small fw-bold">Property Name <span class="text-danger">*</span></label>
                                <input type="text" name="item_name" id="itemName" class="form-control rounded-3" autocomplete="off" required placeholder="e.g. Wireless Mic">
                                <div id="suggestionBox" class="suggestion-box d-none"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Brand (Optional)</label>
                                <input type="text" name="brand" id="itemBrand" class="form-control rounded-3" placeholder="e.g. Sony, Shure">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Color (Optional)</label>
                                <input type="text" name="color" id="itemColor" class="form-control rounded-3" placeholder="e.g. Black, Silver">
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-12">
                                <label class="form-label small fw-bold">Serial Number (Optional)</label>
                                <input type="text" name="serial_number" id="itemSerial" class="form-control rounded-3" placeholder="S/N from manufacturer">
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Category <span class="text-danger">*</span></label>
                                <select name="category" id="itemCategory" class="form-select rounded-3">
                                    <option value="General">General</option>
                                    <option value="AV/IT">AV/IT</option>
                                    <option value="Liturgical">Liturgical</option>
                                    <option value="Library">Library</option>
                                    <option value="Instruments">Instruments</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Availability Status <span class="text-danger">*</span></label>
                                <select name="availability_status" id="itemAvailability" class="form-select rounded-3">
                                    <option value="Available">Available</option>
                                    <option value="Reserved">Reserved</option>
                                    <option value="Borrowed">Borrowed</option>
                                    <option value="In Repair">In Repair</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Physical Condition <span class="text-danger">*</span></label>
                                <select name="condition_status" id="itemCondition" class="form-select rounded-3">
                                    <option value="Good">Good</option>
                                    <option value="Fair">Fair</option>
                                    <option value="Needs Repair">Needs Repair</option>
                                    <option value="Damaged">Damaged</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold">Detailed Description</label>
                            <textarea name="description" id="itemDesc" class="form-control rounded-3" rows="2" placeholder="Model, dimensions, unique features..."></textarea>
                        </div>

                        <div class="mb-4 bg-light p-3 rounded-4" id="quantityGroup">
                            <label class="form-label small fw-bold d-block text-center mb-3">Quantity to Add</label>
                            <div class="d-flex justify-content-center">
                                <div class="input-group" style="width: 300px;">
                                    <button class="btn btn-danger rounded-start-pill px-4" type="button" onclick="stepQuantity(-1)"><i class="bi bi-dash-lg"></i></button>
                                    <input type="number" name="quantity" id="itemQuantity" class="form-control text-center fw-bold fs-4" value="1" min="1">
                                    <button class="btn btn-success rounded-end-pill px-4" type="button" onclick="stepQuantity(1)"><i class="bi bi-plus-lg"></i></button>
                                </div>
                            </div>
                            <small class="text-muted d-block text-center mt-2">Specify how many individual units of this property you want to register.</small>
                        </div>

                        <hr class="my-4">
                        <h6 class="fw-bold mb-3"><i class="bi bi-cash-stack me-2"></i> Acquisition Details</h6>
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Acquisition Type</label>
                                <select name="acquisition_type" id="itemAcqType" class="form-select rounded-3">
                                    <option value="Purchased">Purchased</option>
                                    <option value="Donated">Donated</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Date Received</label>
                                <input type="date" name="acquisition_date" id="itemAcqDate" class="form-control rounded-3">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Estimated Value</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">₱</span>
                                    <input type="number" step="0.01" name="estimated_value" id="itemValue" class="form-control border-start-0 rounded-end-3" placeholder="0.00">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Vendor / Donor Name</label>
                            <input type="text" name="vendor_donor" id="itemVendorDonor" class="form-control rounded-3" placeholder="Source of property">
                        </div>

                        <div class="mb-0">
                            <label class="form-label small fw-bold" id="invoiceLabel">Invoice / Donation Proof</label>
                            <div class="drop-zone p-4 text-center rounded-4" id="invoiceDropZone">
                                <i class="bi bi-cloud-arrow-up drop-zone-icon"></i>
                                <p class="mb-0 fw-bold small">Drag and drop file here</p>
                                <p class="text-muted x-small mb-2">or click to browse from device</p>
                                <div id="fileNameDisplay" class="badge bg-primary rounded-pill p-2 px-3 fw-bold" style="display:none;"></div>
                                <input type="file" name="invoice" id="invoiceInput" class="d-none" accept=".pdf,.jpg,.jpeg,.png">
                            </div>
                            <div id="invoiceExisting" class="mt-2 text-center" style="display:none;">
                                <a href="#" target="_blank" class="btn btn-sm btn-outline-info rounded-pill px-3" id="viewInvoiceBtn">
                                    <i class="bi bi-eye me-1"></i> View Current Proof
                                </a>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 p-4 pt-0">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 shadow fw-bold">Save Asset Details</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- CREATE REQUEST MODAL -->
    <div class="modal fade" id="requestModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <form id="requestForm">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <div class="modal-header border-0 p-4 pb-0">
                        <h4 class="fw-bold mb-0">Create Borrowing Request</h4>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row g-4">
                            <div class="col-md-5 border-end">
                                <h6 class="fw-bold mb-3"><i class="bi bi-info-circle me-2"></i> Request Details</h6>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold">Borrower Type</label>
                                    <div class="btn-group w-100" role="group">
                                        <input type="radio" class="btn-check" name="borrower_type" id="reqMember" value="Member" checked>
                                        <label class="btn btn-outline-primary" for="reqMember">Member</label>
                                        <input type="radio" class="btn-check" name="borrower_type" id="reqOrg" value="Organization">
                                        <label class="btn btn-outline-primary" for="reqOrg">Organization</label>
                                        <input type="radio" class="btn-check" name="borrower_type" id="reqStaff" value="Staff">
                                        <label class="btn btn-outline-primary" for="reqStaff">Staff</label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold">Select Borrower</label>
                                    <select name="borrower_id" id="reqBorrowerId" class="form-select rounded-3" required></select>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold">Borrow Date <span class="text-danger">*</span></label>
                                        <input type="date" name="pickup_date" class="form-control rounded-3" required>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold">Borrow Time</label>
                                        <input type="time" name="pickup_time" class="form-control rounded-3">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold">Expected Return Date</label>
                                        <input type="date" name="return_date" class="form-control rounded-3">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold">Expected Return Time</label>
                                        <input type="time" name="return_time" class="form-control rounded-3">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-bold">Campus Location <span class="text-danger">*</span></label>
                                    <input type="text" name="location" class="form-control rounded-3" placeholder="e.g. Parish Hall" required>
                                </div>
                                <div class="mb-0">
                                    <label class="form-label small fw-bold">Purpose / Event <span class="text-danger">*</span></label>
                                    <textarea name="purpose" class="form-control rounded-3" rows="2" placeholder="e.g. Youth Camp 2026" required></textarea>
                                </div>
                            </div>
                            <div class="col-md-7">
                                <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                                    <h6 class="fw-bold mb-0 text-nowrap"><i class="bi bi-box-seam me-2"></i> Select Tags</h6>
                                    <div class="d-flex gap-2 flex-grow-1">
                                        <select id="itemSelectionCategory" class="form-select form-select-sm rounded-pill" style="width: 140px;" onchange="filterItemSelection()">
                                            <option value="">All Categories</option>
                                            <option value="General">General</option>
                                            <option value="AV/IT">AV/IT</option>
                                            <option value="Liturgical">Liturgical</option>
                                            <option value="Library">Library</option>
                                            <option value="Instruments">Instruments</option>
                                        </select>
                                        <input type="text" id="itemSelectionSearch" class="form-control form-control-sm rounded-pill" placeholder="Search tags...">
                                    </div>
                                </div>
                                <div class="multi-select-box p-2 bg-light border shadow-inner">
                                    <table class="table table-sm table-borderless small mb-0">
                                        <tbody id="itemSelectionBody"></tbody>
                                    </table>
                                </div>
                                <div class="mt-3 text-end">
                                    <span class="badge bg-primary rounded-pill p-2 px-3" id="selectionCount">0 Items Selected</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 p-4 pt-0">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Discard</button>
                        <button type="submit" class="btn btn-warning rounded-pill px-4 shadow fw-bold">Confirm Reservation</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- REQUEST DETAILS / RETURN MODAL -->
    <div class="modal fade" id="requestDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-0 p-4 pb-0">
                    <div class="d-flex align-items-center gap-3">
                        <div>
                            <h4 class="fw-bold mb-0" id="detRequestCode">REQ-XXXX</h4>
                            <span class="badge rounded-pill mt-1" id="detStatusBadge">Status</span>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">

                    <!-- ===== ACTIVE / PENDING VIEW (form) ===== -->
                    <div id="activeFormView">
                        <div class="row g-3 mb-4 bg-light p-3 rounded-4">
                            <div class="col-md-6">
                                <small class="text-muted d-block">Borrower:</small>
                                <strong id="detBorrowerName" class="h5">---</strong>
                            </div>
                            <div class="col-md-6">
                                <small class="text-muted d-block">Location:</small>
                                <strong id="detLocation">---</strong>
                            </div>
                            <div class="col-md-6">
                                <small class="text-muted d-block">Purpose:</small>
                                <strong id="detPurpose">---</strong>
                            </div>
                            <div class="col-md-6">
                                <small class="text-muted d-block">Schedule:</small>
                                <strong id="detSchedule">---</strong>
                            </div>
                        </div>
                        <h6 class="fw-bold mb-3">Borrowed Items List</h6>
                        <form id="returnForm">
                            <input type="hidden" name="id" id="detRequestId">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead class="table-light small">
                                        <tr>
                                            <th>Tag Number</th>
                                            <th>Item Name</th>
                                            <th>Condition Out</th>
                                            <th id="returnConditionCol">Return Condition</th>
                                            <th id="returnRemarksCol">Item Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody id="detItemsBody"></tbody>
                                </table>
                            </div>
                            <div class="mb-3 mt-4 bg-light p-3 rounded-4" id="generalReturnRemarksGroup">
                                <div class="row g-3 mb-3" id="actualReturnTimestampGroup">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold"><i class="bi bi-calendar-event me-1"></i>Actual Return Date <span class="text-danger">*</span></label>
                                        <input type="date" id="detActualReturnDate" name="actual_return_date" class="form-control rounded-3 border-0 shadow-sm">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small fw-bold"><i class="bi bi-clock me-1"></i>Actual Return Time <span class="text-danger">*</span></label>
                                        <input type="time" id="detActualReturnTime" name="actual_return_time" class="form-control rounded-3 border-0 shadow-sm">
                                    </div>
                                </div>
                                <label class="form-label small fw-bold">General Return Remarks (Optional)</label>
                                <textarea name="return_remarks" id="detReturnRemarks" class="form-control rounded-3 border-0 shadow-sm" rows="2" placeholder="Note any issues, usage notes, or general feedback..."></textarea>
                            </div>
                            <div class="modal-footer border-0 p-0 pt-4 mt-3" id="detActions"></div>
                        </form>
                    </div>

                    <!-- ===== COMPLETED RECEIPT VIEW ===== -->
                    <div id="completedView" style="display:none;">
                        <!-- Summary strip -->
                        <div class="rounded-4 p-3 mb-4" style="background: linear-gradient(135deg,#f0fdf4,#dcfce7); border:1px solid #bbf7d0;">
                            <div class="d-flex align-items-center gap-3 mb-2">
                                <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center" style="width:44px;height:44px;flex-shrink:0;">
                                    <i class="bi bi-check-lg fs-5"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-success" style="font-size:1rem;" id="cvBorrowerName">---</div>
                                    <small class="text-muted" id="cvBorrowerType">---</small>
                                </div>
                                <div class="ms-auto text-end">
                                    <div class="text-muted x-small">Request</div>
                                    <div class="fw-bold prop-tag text-primary" id="cvRequestCode">---</div>
                                </div>
                            </div>
                            <div class="row g-2 small mt-1">
                                <div class="col-6"><span class="text-muted">Location:</span> <strong id="cvLocation">---</strong></div>
                                <div class="col-6"><span class="text-muted">Purpose:</span> <strong id="cvPurpose">---</strong></div>
                                <div class="col-6"><span class="text-muted">Logged by:</span> <strong id="cvCreatedBy">---</strong></div>
                                <div class="col-6"><span class="text-muted">Filed:</span> <strong id="cvCreatedAt">---</strong></div>
                            </div>
                        </div>

                        <!-- Timeline -->
                        <div class="receipt-timeline mb-4 px-2">
                            <div class="tl-node">
                                <div class="tl-icon bg-warning-subtle text-warning"><i class="bi bi-box-arrow-right"></i></div>
                                <div class="tl-label">Borrowed</div>
                                <div class="tl-date" id="cvPickupDate">---</div>
                                <div class="tl-date text-primary" id="cvPickupTime"></div>
                            </div>
                            <div class="tl-line"></div>
                            <div class="tl-node">
                                <div class="tl-icon bg-success-subtle text-success"><i class="bi bi-box-arrow-in-left"></i></div>
                                <div class="tl-label">Returned</div>
                                <div class="tl-date" id="cvReturnDate">---</div>
                                <div class="tl-date text-success" id="cvReturnTime"></div>
                            </div>
                        </div>

                        <!-- Items -->
                        <h6 class="fw-bold mb-3 d-flex align-items-center gap-2">
                            <i class="bi bi-box-seam text-primary"></i> Returned Items
                            <span class="badge bg-primary-subtle text-primary rounded-pill fw-normal ms-1" id="cvItemCount">0</span>
                        </h6>
                        <div id="cvItemsList"></div>

                        <!-- Remarks -->
                        <div id="cvRemarksBlock" class="mt-4 p-3 bg-light rounded-4" style="display:none;">
                            <div class="small text-muted fw-bold mb-1"><i class="bi bi-chat-left-text me-1"></i> General Remarks</div>
                            <div id="cvRemarks" class="small"></div>
                        </div>
                    </div>

                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>


    <!-- ITEM HISTORY MODAL -->
    <div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-0 p-4 pb-0">
                    <div>
                        <h4 class="fw-bold mb-0" id="histItemName">Property History</h4>
                        <span class="badge bg-primary rounded-pill prop-tag" id="histItemCode">PROP-XXXX</span>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead class="table-light small">
                                <tr>
                                    <th>Date</th>
                                    <th>Action</th>
                                    <th>User</th>
                                    <th>Details</th>
                                </tr>
                            </thead>
                            <tbody id="histBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- CUSTOM CONFIRM MODAL -->
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
                <div class="modal-body">
                    <div class="display-1 text-primary mb-3" id="confirmIcon"><i class="bi bi-question-circle-fill"></i></div>
                    <h3 class="fw-bold mb-1" id="confirmTitle">Confirm Action</h3>
                    <p class="text-muted mb-4" id="confirmMessage">Are you sure you want to proceed?</p>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" id="confirmActionBtn" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm">Confirm</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- SCRAP ITEM MODAL -->
    <div class="modal fade" id="scrapModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header border-0 p-4 pb-0">
                    <div>
                        <h4 class="fw-bold mb-0">Scrap Property?</h4>
                        <p class="text-muted small mb-0">This moves the property out of the active ledger.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" id="scrapItemId">
                    <div class="alert alert-warning border-0 rounded-3">
                        <div class="small text-muted">Property</div>
                        <strong id="scrapItemName">---</strong>
                    </div>
                    <label class="form-label small fw-bold">Reason for scrapping <span class="text-danger">*</span></label>
                    <textarea id="scrapReason" class="form-control rounded-3" rows="3" placeholder="Example: Damaged beyond repair, donated out, missing after audit..." required></textarea>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger rounded-pill px-4 shadow fw-bold" onclick="executeScrap()">Move to Scrapped</button>
                </div>
            </div>
        </div>
    </div>

    <!-- NEW REQUEST MODAL FOR HEADS / STAFF -->
    <div class="modal fade" id="newRequestModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 text-dark">
                <form id="newRequestForm">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="submit_request">
                    <input type="hidden" name="item_id" id="newReqItemId">
                    <div class="modal-header border-0 p-4 pb-0">
                        <h4 class="fw-bold mb-0">Submit Property Request</h4>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3 bg-light p-3 rounded-3">
                            <small class="text-muted d-block">Property Item:</small>
                            <strong id="newReqItemName" class="h5">---</strong>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Request Type <span class="text-danger">*</span></label>
                            <select name="request_type" class="form-select rounded-3" required>
                                <option value="borrow">Request to Borrow</option>
                                <option value="release">Request to Release / Return</option>
                                <option value="repair">Request for Repair</option>
                            </select>
                        </div>
                        <div class="mb-0">
                            <label class="form-label small fw-bold">Notes / Reason <span class="text-danger">*</span></label>
                            <textarea name="request_notes" class="form-control rounded-3" rows="3" placeholder="Explain the purpose or details of the request..." required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer border-0 p-4 pt-0">
                        <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow">Submit Request</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        let ledgerData = [];
        let requestsData = [];
        let borrowers = { members: [], organizations: [], staff: [] };
        let selectedItemIds = new Set();

        let ledgerCurrentPage = 1;
        let ledgerSortCol = 'item_code';
        let ledgerSortDir = 'ASC';

        let uniquePropertyNames = [];
        const canManageInventory = <?= json_encode($can_manage) ?>;

        const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char]));
        
        const escapeHtmlSafe = (value) => escapeHtml(value).replace(/&lt;b&gt;/g, '<b>').replace(/&lt;\/b&gt;/g, '</b>');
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

        const formatDateTimeText = (value, fallback = '---') => {
            if (!value) return fallback;
            const date = new Date(String(value).replace(' ', 'T'));
            if (Number.isNaN(date.getTime())) return formatDateText(value, fallback);
            return date.toLocaleString('en-US', {
                month: 'long',
                day: 'numeric',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
                hour12: true
            });
        };

        const formatTimeText = (value, fallback = '') => {
            if (!value) return fallback;
            const [hourPart, minutePart] = String(value).split(':');
            const hour = Number(hourPart);
            const minute = Number(minutePart);
            if (Number.isNaN(hour) || Number.isNaN(minute)) return escapeHtml(value);
            const suffix = hour >= 12 ? 'PM' : 'AM';
            const displayHour = hour % 12 || 12;
            return `${displayHour}:${String(minute).padStart(2, '0')} ${suffix}`;
        };

        document.addEventListener('DOMContentLoaded', function() {
            loadLedger();
            loadRequests();
            loadBorrowers();

            document.getElementById('ledgerSearch').addEventListener('input', applyLedgerFilters);
            document.getElementById('ledgerCategory').addEventListener('change', applyLedgerFilters);
            document.getElementById('ledgerStatus').addEventListener('change', applyLedgerFilters);
            document.getElementById('itemSelectionSearch').addEventListener('input', filterItemSelection);

            document.getElementById('itemForm').addEventListener('submit', handleItemSubmit);
            document.getElementById('requestForm').addEventListener('submit', handleRequestSubmit);
            document.getElementById('returnForm').addEventListener('submit', handleReturnSubmit);

            document.querySelectorAll('input[name="borrower_type"]').forEach(r => r.addEventListener('change', populateBorrowerSelect));

            document.getElementById('itemName').addEventListener('input', (e) => showSuggestions(e.target.value));
            document.addEventListener('click', (e) => {
                if (!e.target.closest('#itemName') && !e.target.closest('#suggestionBox')) {
                    document.getElementById('suggestionBox').classList.add('d-none');
                }
            });

            initDragAndDrop();
        });

        function stepQuantity(val) {
            const input = document.getElementById('itemQuantity');
            let curr = parseInt(input.value) || 1;
            curr = Math.max(1, curr + val);
            input.value = curr;
        }

        function initDragAndDrop() {
            const zone = document.getElementById('invoiceDropZone');
            const input = document.getElementById('invoiceInput');
            const display = document.getElementById('fileNameDisplay');

            zone.addEventListener('click', () => input.click());
            zone.addEventListener('dragover', (e) => { e.preventDefault(); zone.classList.add('dragover'); });
            ['dragleave', 'dragend'].forEach(evt => zone.addEventListener(evt, () => zone.classList.remove('dragover')));
            zone.addEventListener('drop', (e) => {
                e.preventDefault();
                zone.classList.remove('dragover');
                if (e.dataTransfer.files.length) {
                    input.files = e.dataTransfer.files;
                    updateFileLabel();
                }
            });
            input.addEventListener('change', updateFileLabel);

            function updateFileLabel() {
                if (input.files.length) {
                    display.innerText = "Selected: " + input.files[0].name;
                    display.style.display = 'inline-block';
                } else {
                    display.style.display = 'none';
                }
            }
        }

        function loadLedger() {
            const search = document.getElementById('ledgerSearch').value;
            const category = document.getElementById('ledgerCategory').value;
            const status = document.getElementById('ledgerStatus').value;
            document.getElementById('ledgerBody').innerHTML = '<tr><td colspan="5" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading properties...</td></tr>';

            document.querySelectorAll('.sort-icon').forEach(icon => icon.className = 'bi bi-arrow-down-up sort-icon');
            const activeSortIcon = document.getElementById(`sort-${ledgerSortCol}`);
            if (activeSortIcon) {
                activeSortIcon.className = `bi bi-arrow-${ledgerSortDir === 'ASC' ? 'up' : 'down'} sort-icon sort-active`;
            }

            const url = `ajax_inventory.php?action=get_items&page=${ledgerCurrentPage}&search=${encodeURIComponent(search)}&category=${encodeURIComponent(category)}&status=${encodeURIComponent(status)}&sort=${ledgerSortCol}&dir=${ledgerSortDir}`;

            fetch(url).then(r => r.json()).then(res => {
                if (res.success) {
                    ledgerData = res.data;
                    renderLedger(res);
                    renderLedgerPagination(res.current_page, res.total_pages);
                    document.getElementById('ledgerCountInfo').innerText = `Showing ${res.data.length} of ${res.total_records} properties`;
                } else {
                    document.getElementById('ledgerBody').innerHTML = `<tr><td colspan="5" class="text-center py-4 text-danger">${escapeHtml(res.message || 'Could not load properties.')}</td></tr>`;
                }
            }).catch(() => {
                document.getElementById('ledgerBody').innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Could not connect to the inventory service.</td></tr>';
            });
        }

        function applyLedgerFilters() {
            ledgerCurrentPage = 1;
            loadLedger();
        }

        function clearLedgerFilters() {
            document.getElementById('ledgerSearch').value = '';
            document.getElementById('ledgerCategory').value = '';
            document.getElementById('ledgerStatus').value = '';
            applyLedgerFilters();
        }

        function changeLedgerSort(col) {
            if (ledgerSortCol === col) {
                ledgerSortDir = ledgerSortDir === 'ASC' ? 'DESC' : 'ASC';
            } else {
                ledgerSortCol = col;
                ledgerSortDir = 'ASC';
            }
            loadLedger();
        }

        function renderLedger(res) {
            const body = document.getElementById('ledgerBody');
            body.innerHTML = '';

            if (res.data.length === 0) {
                body.innerHTML = `
                    <tr>
                        <td colspan="5" class="text-center py-5 text-muted empty-state">
                            <i class="bi bi-inboxes d-block mb-2"></i>
                            <div class="fw-bold">No properties match the current filters.</div>
                            <div class="small">Try clearing search, category, or status.</div>
                        </td>
                    </tr>
                `;
                return;
            }

            res.data.forEach(item => {
                const sBadge = item.availability_status === 'Available' ? 'bg-success' : (item.availability_status === 'Reserved' ? 'bg-info text-white' : (item.availability_status === 'Borrowed' ? 'bg-warning text-dark' : 'bg-danger text-white'));
                const cBadge = item.condition_status === 'Good' ? 'text-success' : (item.condition_status === 'Fair' ? 'text-info' : 'text-danger');
                const itemName = escapeHtml(item.item_name);
                const itemNameJs = escapeJsString(item.item_name);
                const itemCode = escapeHtml(item.item_code);
                const itemCodeJs = escapeJsString(item.item_code);
                const itemCategory = escapeHtml(item.category);
                const details = [
                    item.brand ? `<strong>${escapeHtml(item.brand)}</strong>` : '',
                    item.color ? escapeHtml(item.color) : '',
                    item.serial_number ? `S/N: ${escapeHtml(item.serial_number)}` : '',
                    itemCategory
                ].filter(Boolean).join(' | ');

                const invoiceBtn = item.invoice_path ?
                    `<a href="${safeUrl(item.invoice_path)}" target="_blank" rel="noopener" class="btn btn-sm btn-light rounded-circle me-2" title="View Proof"><i class="bi bi-eye"></i></a>` : '';
                const statusHint = item.availability_status === 'In Repair' ? '<div class="small text-danger mt-1"><i class="bi bi-tools me-1"></i>Check before lending</div>' : '';

                const editButton = canManageInventory ? `
                    <button class="btn btn-sm btn-primary rounded-pill px-3 transition-hover shadow-sm me-2" onclick="event.stopPropagation(); editItem(${item.id})">
                        <i class="bi bi-pencil-square me-1"></i> Edit
                    </button>
                ` : '';

                const isStaffOrHead = <?= json_encode(in_array($user_role, ['head', 'staff'], true)) ?>;
                const requestButton = isStaffOrHead ? `
                    <button class="btn btn-sm btn-outline-primary rounded-pill px-3 transition-hover shadow-sm me-2" onclick="event.stopPropagation(); openNewRequestModal(${item.id}, '${itemNameJs}')">
                        <i class="bi bi-file-earmark-plus me-1"></i> Request
                    </button>
                ` : '';

                body.innerHTML += `
                    <tr class="${canManageInventory ? 'item-row' : ''}" ${canManageInventory ? `onclick="editItem(${item.id})"` : ''}>
                        <td class="px-4"><strong class="prop-tag text-primary">${itemCode}</strong></td>
                        <td>
                            <div class="fw-bold">${itemName}</div>
                            <small class="text-muted">${details}</small>
                            ${statusHint}
                        </td>
                        <td><span class="badge rounded-pill ${sBadge}">${escapeHtml(item.availability_status)}</span></td>
                        <td><span class="fw-bold ${cBadge} small"><i class="bi bi-circle-fill" style="font-size: 0.5rem;"></i> ${escapeHtml(item.condition_status)}</span></td>
                        <td class="text-end px-4">
                            <div class="d-flex align-items-center justify-content-end">
                                ${invoiceBtn}
                                <button class="btn btn-sm btn-light rounded-pill px-3 transition-hover shadow-sm me-2" onclick="event.stopPropagation(); viewItemHistory(${item.id}, '${itemNameJs}', '${itemCodeJs}')">
                                    <i class="bi bi-clock-history me-1"></i> History
                                </button>
                                ${requestButton}
                                ${editButton}
                                <?php if ($can_delete): ?>
                                <button class="btn btn-sm btn-light rounded-circle text-danger transition-hover" onclick="scrapItem(event, ${item.id}, '${itemNameJs}')">
                                    <i class="bi bi-trash"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                `;
            });
        }

        function renderLedgerPagination(current, total) {
            const container = document.getElementById('ledgerPagination');
            container.innerHTML = '';
            if (total <= 1) return;

            container.innerHTML += `
                <li class="page-item ${current === 1 ? 'disabled' : ''}">
                    <a class="page-link border-0" href="#" onclick="event.preventDefault(); if(${current}>1) { ledgerCurrentPage--; loadLedger(); }">&laquo;</a>
                </li>
            `;

            for (let i = 1; i <= total; i++) {
                container.innerHTML += `
                    <li class="page-item ${current === i ? 'active' : ''}">
                        <a class="page-link border-0" href="#" onclick="event.preventDefault(); ledgerCurrentPage=${i}; loadLedger();">${i}</a>
                    </li>
                `;
            }

            container.innerHTML += `
                <li class="page-item ${current === total ? 'disabled' : ''}">
                    <a class="page-link border-0" href="#" onclick="event.preventDefault(); if(${current}<${total}) { ledgerCurrentPage++; loadLedger(); }">&raquo;</a>
                </li>
            `;
        }

        function editItem(id) {
            const item = ledgerData.find(i => i.id == id);
            if (!item) return;

            resetItemForm();
            document.getElementById('itemId').value = item.id;
            document.getElementById('itemName').value = item.item_name;
            document.getElementById('itemBrand').value = item.brand || '';
            document.getElementById('itemColor').value = item.color || '';
            document.getElementById('itemSerial').value = item.serial_number || '';
            document.getElementById('itemCategory').value = item.category;
            document.getElementById('itemCondition').value = item.condition_status;
            document.getElementById('itemAvailability').value = item.availability_status;
            document.getElementById('itemDesc').value = item.description || '';
            document.getElementById('itemAcqType').value = item.acquisition_type || 'Purchased';
            document.getElementById('itemAcqDate').value = item.acquisition_date || '';
            document.getElementById('itemVendorDonor').value = item.vendor_donor || '';
            document.getElementById('itemValue').value = item.estimated_value || '0.00';

            document.getElementById('itemModalTitle').innerText = 'Edit Property Details';
            document.getElementById('nextTagAlert').style.display = 'none';
            document.getElementById('quantityGroup').style.display = 'none';

            if (item.invoice_path) {
                document.getElementById('invoiceExisting').style.display = 'block';
                document.getElementById('viewInvoiceBtn').href = item.invoice_path;
            }

            new bootstrap.Modal(document.getElementById('itemModal')).show();
        }

        function uploadInvoiceOnly(e, id) {
            e.stopPropagation();
            editItem(id);
            const zone = document.getElementById('invoiceDropZone');
            zone.scrollIntoView({ behavior: 'smooth', block: 'center' });
            zone.classList.add('highlight-zone');
            setTimeout(() => zone.classList.remove('highlight-zone'), 3000);
        }

        function handleItemSubmit(e) {
            e.preventDefault();
            const form = this;
            if (!form.checkValidity()) {
                showSystemNotice('Please fill out all required fields marked in the form.', 'Validation Error', 'warning');
                form.reportValidity();
                return;
            }

            const fd = new FormData(form);
            const action = fd.get('id') ? 'edit_item' : 'add_item';

            fetch(`ajax_inventory.php?action=${action}`, { method: 'POST', body: fd })
                .then(r => r.json()).then(res => {
                    if (res.success) {
                        bootstrap.Modal.getInstance(document.getElementById('itemModal')).hide();
                        loadLedger();
                        showSystemNotice(res.message, 'Success', 'success');
                    } else {
                        showSystemNotice(res.message, 'Error', 'danger');
                    }
                });
        }

        function scrapItem(e, id, name) {
            e.stopPropagation();
            document.getElementById('scrapItemId').value = id;
            document.getElementById('scrapItemName').innerText = name;
            document.getElementById('scrapReason').value = '';
            new bootstrap.Modal(document.getElementById('scrapModal')).show();
        }

        function executeScrap() {
            const id = document.getElementById('scrapItemId').value;
            const reason = document.getElementById('scrapReason').value.trim();

            if (!reason) {
                showSystemNotice('Please provide a reason for scrapping.', 'Required Field', 'warning');
                return;
            }

            fetch('ajax_inventory.php?action=scrap_item', {
                method: 'POST',
                body: JSON.stringify({id: id, reason: reason, csrf_token: '<?= csrf_token() ?>'})
            }).then(r => r.json()).then(res => {
                if (res.success) {
                    bootstrap.Modal.getInstance(document.getElementById('scrapModal')).hide();
                    loadLedger();
                    showSystemNotice('Asset has been moved to scrapped inventory.', 'Scrapped', 'info');
                }
            });
        }

        function viewItemHistory(id, name, code) {
            document.getElementById('histItemName').innerText = name;
            document.getElementById('histItemCode').innerText = code;
            const body = document.getElementById('histBody');
            body.innerHTML = '<tr><td colspan="4" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary"></div></td></tr>';

            new bootstrap.Modal(document.getElementById('historyModal')).show();

            fetch(`ajax_inventory.php?action=get_item_history&id=${id}`).then(r => r.json()).then(res => {
                if (res.success) {
                    body.innerHTML = '';
                    if (res.data.length === 0) {
                        body.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">No history found for this item.</td></tr>';
                        return;
                    }
                    res.data.forEach(log => {
                        const date = formatDateTimeText(log.created_at);
                        let bClass = 'bg-light text-dark';
                        if (log.action_type === 'BORROW') bClass = 'bg-warning text-dark';
                        else if (log.action_type === 'RETURN') bClass = 'bg-success text-white';
                        else if (log.action_type === 'CREATE') bClass = 'bg-primary text-white';
                        else if (log.action_type === 'DELETE') bClass = 'bg-danger text-white';

                        body.innerHTML += `
                            <tr>
                                <td class="small text-nowrap">${date}</td>
                                <td><span class="badge ${bClass} border">${escapeHtml(log.action_type)}</span></td>
                                <td class="fw-bold small">${escapeHtml(log.actor_name)}</td>
                                <td class="small">${escapeHtmlSafe(log.description)}</td>
                            </tr>
                        `;
                    });
                }
            });
        }

        function showCustomConfirm(title, message, type, icon, callback) {
            const modalEl = document.getElementById('confirmModal');
            const btn = document.getElementById('confirmActionBtn');
            document.getElementById('confirmTitle').innerText = title;
            document.getElementById('confirmMessage').innerText = message;
            document.getElementById('confirmIcon').innerHTML = `<i class="bi ${icon}"></i>`;
            document.getElementById('confirmIcon').className = `display-1 text-${type} mb-3`;
            btn.className = `btn btn-${type} w-100 rounded-pill py-2 fw-bold shadow-sm`;

            const modal = new bootstrap.Modal(modalEl);
            btn.onclick = () => {
                modal.hide();
                callback();
            };
            modal.show();
        }

        function resetItemForm() {
            document.getElementById('itemForm').reset();
            document.getElementById('itemId').value = '';
            document.getElementById('itemModalTitle').innerText = 'Add New Property';
            document.getElementById('nextTagAlert').style.display = 'flex';
            document.getElementById('quantityGroup').style.display = 'block';
            document.getElementById('fileNameDisplay').style.display = 'none';
            document.getElementById('invoiceExisting').style.display = 'none';

            fetch('ajax_inventory.php?action=get_next_tag').then(r => r.json()).then(res => {
                document.getElementById('nextTagPreview').innerText = res.tag;
            });

            loadUniqueNames();
        }

        function loadUniqueNames() {
            fetch('ajax_inventory.php?action=get_unique_names').then(r => r.json()).then(res => {
                if (res.success) {
                    uniquePropertyNames = res.data;
                }
            });
        }

        function showSuggestions(q) {
            const box = document.getElementById('suggestionBox');
            if (!q) { box.classList.add('d-none'); return; }

            const filtered = uniquePropertyNames.filter(n => n.toLowerCase().includes(q.toLowerCase()));
            if (filtered.length === 0) { box.classList.add('d-none'); return; }

            box.innerHTML = '';
            filtered.forEach(name => {
                const div = document.createElement('div');
                div.className = 'suggestion-item';
                div.innerText = name;
                div.onclick = () => selectSuggestion(name);
                box.appendChild(div);
            });
            box.classList.remove('d-none');
        }

        function selectSuggestion(name) {
            document.getElementById('itemName').value = name;
            document.getElementById('suggestionBox').classList.add('d-none');
        }

        function loadRequests() {
            fetch('ajax_inventory.php?action=get_requests').then(r => r.json()).then(res => {
                if (res.success) {
                    requestsData = res.data;
                    renderRequests();
                }
            }).catch(() => {
                ['pendingBody', 'returningBody', 'historyBody'].forEach(id => {
                    document.getElementById(id).innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Could not connect to the inventory service.</td></tr>';
                });
            });
        }

        function renderRequests() {
            const pendingBody = document.getElementById('pendingBody');
            const returningBody = document.getElementById('returningBody');
            const historyBody = document.getElementById('historyBody');
            const counts = { Pending: 0, Active: 0, History: 0 };

            pendingBody.innerHTML = '';
            returningBody.innerHTML = '';
            historyBody.innerHTML = '';

            if (requestsData.length === 0) {
                const emptyRow = '<tr><td colspan="6" class="text-center py-5 text-muted empty-state"><i class="bi bi-journal-check d-block mb-2"></i><div class="fw-bold">No borrowing records yet.</div><div class="small">New reservations will appear here.</div></td></tr>';
                pendingBody.innerHTML = emptyRow;
                returningBody.innerHTML = emptyRow;
                historyBody.innerHTML = emptyRow;
                updateRequestBadges(counts);
                return;
            }

            requestsData.forEach(r => {
                const borrowStr = `${formatDateText(r.pickup_date)} <span class="text-primary fw-bold">${formatTimeText(r.pickup_time, '12:00 AM')}</span>`;
                const dueStr = `${formatDateText(r.return_date)} <span class="text-primary fw-bold">${formatTimeText(r.return_time)}</span>`;

                let dueColorClass = 'text-primary';
                if (r.status === 'Active' && r.return_date) {
                    const now = new Date();
                    const dueDate = new Date(r.return_date);
                    now.setHours(0,0,0,0);
                    dueDate.setHours(0,0,0,0);
                    if (dueDate < now) dueColorClass = 'text-danger animate-pulse';
                    else if (dueDate.getTime() === now.getTime()) dueColorClass = 'text-warning fw-bold';
                }

                const commonRow = `
                    <td class="px-4"><strong class="text-primary">${escapeHtml(r.request_code)}</strong></td>
                    <td><div class="fw-bold">${escapeHtml(r.borrower_name)}</div><small class="text-muted">${escapeHtml(r.borrower_type)}</small></td>
                    <td><div class="fw-bold text-truncate" style="max-width: 200px;">${escapeHtml(r.purpose)}</div><small class="text-muted">${escapeHtml(r.location)}</small></td>
                `;

                if (r.status === 'Pending') {
                    counts.Pending++;
                    pendingBody.innerHTML += `
                        <tr>
                            ${commonRow}
                            <td><div class="small">Borrow: ${borrowStr}</div><div class="small">Due: ${dueStr}</div></td>
                            <td><span class="badge bg-light text-dark border">${r.item_count} Assets</span></td>
                            <td class="text-end px-4">
                                <button class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="viewRequest(${r.id})">Review</button>
                            </td>
                        </tr>
                    `;
                } else if (r.status === 'Active') {
                    counts.Active++;
                    returningBody.innerHTML += `
                        <tr>
                            ${commonRow}
                            <td><div class="small ${dueColorClass}">Due: ${dueStr}</div><div class="x-small text-muted">Borrowed since: ${formatDateText(r.pickup_date)}</div></td>
                            <td><span class="badge bg-warning text-dark">${r.item_count} Assets Out</span></td>
                            <td class="text-end px-4">
                                <button class="btn btn-sm btn-success rounded-pill px-3 shadow-sm" onclick="confirmReturn(${r.id}, '${escapeJsString(r.borrower_name)}', ${r.item_count})">Return Items</button>
                            </td>
                        </tr>
                    `;
                } else {
                    counts.History++;
                    const statusColor = r.status === 'Completed' ? 'bg-success' : 'bg-secondary';
                    historyBody.innerHTML += `
                        <tr>
                            ${commonRow}
                            <td><div class="small">Borrowed: ${formatDateText(r.pickup_date)}</div><div class="small">Returned: ${formatDateText(r.return_date)}</div></td>
                            <td>
                                <span class="badge rounded-pill ${statusColor} mb-1">${escapeHtml(r.status)}</span>
                                <div class="x-small text-muted">${r.item_count} Assets</div>
                                ${r.return_remarks ? `<div class="x-small text-truncate" style="max-width:150px;" title="${escapeHtml(r.return_remarks)}"><i class="bi bi-chat-left-text me-1"></i>${escapeHtml(r.return_remarks)}</div>` : ''}
                            </td>
                            <td class="text-end px-4">
                                <button class="btn btn-sm btn-light rounded-pill px-3" onclick="viewRequest(${r.id})">Details</button>
                            </td>
                        </tr>
                    `;
                }
            });

            if (!pendingBody.innerHTML) pendingBody.innerHTML = '<tr><td colspan="6" class="text-center py-5 text-muted empty-state"><i class="bi bi-clock-history d-block mb-2"></i><div class="fw-bold">No pending requests.</div><div class="small">Approved reservations will move into Returning Items after release.</div></td></tr>';
            if (!returningBody.innerHTML) returningBody.innerHTML = '<tr><td colspan="6" class="text-center py-5 text-muted empty-state"><i class="bi bi-check2-circle d-block mb-2"></i><div class="fw-bold">No items currently borrowed.</div><div class="small">Active borrowings will show due dates here.</div></td></tr>';
            if (!historyBody.innerHTML) historyBody.innerHTML = '<tr><td colspan="6" class="text-center py-5 text-muted empty-state"><i class="bi bi-archive d-block mb-2"></i><div class="fw-bold">No completed history found.</div><div class="small">Returned and cancelled requests will be archived here.</div></td></tr>';
            updateRequestBadges(counts);
        }

        function updateRequestBadges(counts) {
            document.getElementById('pendingCountBadge').innerText = counts.Pending || 0;
            document.getElementById('returningCountBadge').innerText = counts.Active || 0;
            document.getElementById('historyCountBadge').innerText = counts.History || 0;
        }

        function resetRequestForm() {
            document.getElementById('requestForm').reset();
            selectedItemIds.clear();
            document.getElementById('selectionCount').innerText = '0 Items Selected';
            document.getElementById('itemSelectionSearch').value = '';
            document.getElementById('itemSelectionCategory').value = '';
            populateItemSelection();
            populateBorrowerSelect();
        }

        function populateItemSelection() {
            const body = document.getElementById('itemSelectionBody');
            body.innerHTML = '<tr><td colspan="4" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary"></div></td></tr>';

            fetch('ajax_inventory.php?action=get_items&limit=0&status=Available').then(r => r.json()).then(res => {
                if (res.success) {
                    body.innerHTML = '';
                    if (res.data.length === 0) {
                        body.innerHTML = '<tr><td colspan="4" class="text-center py-5 text-muted empty-state"><i class="bi bi-box d-block mb-2"></i><div class="fw-bold">No available items to borrow.</div><div class="small">Items in repair, reserved, or borrowed are hidden from selection.</div></td></tr>';
                        return;
                    }

                    res.data.forEach(item => {
                        const isSelected = selectedItemIds.has(item.id);
                        const detailParts = [];
                        if (item.brand) detailParts.push(`<strong>${escapeHtml(item.brand)}</strong>`);
                        if (item.color) detailParts.push(escapeHtml(item.color));
                        if (item.serial_number) detailParts.push(`SN: ${escapeHtml(item.serial_number)}`);
                        const detailsHtml = detailParts.length > 0 ? detailParts.join(' | ') : escapeHtml(item.category);

                        body.innerHTML += `
                            <tr class="item-select-row border-bottom ${isSelected ? 'item-selected' : ''}" data-id="${item.id}" data-category="${escapeHtml(item.category)}" onclick="toggleItemSelection(${item.id}, this)">
                                <td class="p-2"><strong class="prop-tag">${escapeHtml(item.item_code)}</strong></td>
                                <td class="p-2">
                                    <div class="fw-bold">${escapeHtml(item.item_name)}</div>
                                    <small class="text-muted d-block">${detailsHtml}</small>
                                </td>
                                <td class="p-2">${condBadge(item.condition_status)}</td>
                                <td class="p-2 text-end align-middle"><i class="bi bi-${isSelected ? 'check-circle-fill' : 'circle'} check-icon ${isSelected ? 'text-primary' : 'text-muted'}"></i></td>
                            </tr>
                        `;
                    });
                }
            }).catch(() => {
                body.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-danger">Could not load available properties.</td></tr>';
            });
        }

        function toggleItemSelection(id, el) {
            if (selectedItemIds.has(id)) {
                selectedItemIds.delete(id);
                el.classList.remove('item-selected');
                el.querySelector('.check-icon').classList.replace('bi-check-circle-fill', 'bi-circle');
            } else {
                selectedItemIds.add(id);
                el.classList.add('item-selected');
                el.querySelector('.check-icon').classList.replace('bi-circle', 'bi-check-circle-fill');
            }
            document.getElementById('selectionCount').innerText = `${selectedItemIds.size} Items Selected`;
        }

        function filterItemSelection() {
            const s = document.getElementById('itemSelectionSearch').value.toLowerCase();
            const c = document.getElementById('itemSelectionCategory').value;

            document.querySelectorAll('.item-select-row').forEach(row => {
                const text = row.innerText.toLowerCase();
                const category = row.dataset.category;
                const matchesSearch = text.includes(s);
                const matchesCategory = c === '' || category === c;
                row.style.display = (matchesSearch && matchesCategory) ? 'table-row' : 'none';
            });
        }

        function condBadge(cond) {
            const cls = { 'Good': 'cond-Good', 'Fair': 'cond-Fair', 'Needs Repair': 'cond-Needs-Repair', 'Damaged': 'cond-Damaged' };
            return `<span class="cond-badge ${cls[cond] || ''}">${escapeHtml(cond || '---')}</span>`;
        }

        function viewRequest(id) {
            const r = requestsData.find(req => req.id == id);
            if (!r) return;

            // Shared header
            document.getElementById('detRequestCode').innerText = r.request_code;
            const badge = document.getElementById('detStatusBadge');
            badge.innerText = r.status;
            badge.className = 'badge rounded-pill mt-1 ' + (r.status === 'Pending' ? 'bg-info' : (r.status === 'Active' ? 'bg-warning text-dark' : 'bg-success'));

            const isCompleted = (r.status === 'Completed' || r.status === 'Cancelled');
            document.getElementById('activeFormView').style.display = isCompleted ? 'none' : 'block';
            document.getElementById('completedView').style.display  = isCompleted ? 'block' : 'none';

            if (isCompleted) {
                // Fill receipt view
                document.getElementById('cvRequestCode').innerText  = r.request_code;
                document.getElementById('cvBorrowerName').innerText = r.borrower_name || '---';
                document.getElementById('cvBorrowerType').innerText = r.borrower_type || '';
                document.getElementById('cvLocation').innerText     = r.location || '---';
                document.getElementById('cvPurpose').innerText      = r.purpose  || '---';
                document.getElementById('cvCreatedBy').innerText    = r.created_by_name || '---';
                document.getElementById('cvCreatedAt').innerText    = formatDateTimeText(r.created_at);
                document.getElementById('cvPickupDate').innerText   = formatDateText(r.pickup_date);
                document.getElementById('cvPickupTime').innerText   = formatTimeText(r.pickup_time);
                document.getElementById('cvReturnDate').innerText   = formatDateText(r.return_date, '---');
                document.getElementById('cvReturnTime').innerText   = formatTimeText(r.return_time);

                const rem = (r.return_remarks || '').trim();
                const remBlock = document.getElementById('cvRemarksBlock');
                if (rem) { document.getElementById('cvRemarks').innerText = rem; remBlock.style.display = 'block'; }
                else { remBlock.style.display = 'none'; }

                const cvList = document.getElementById('cvItemsList');
                cvList.innerHTML = '<div class="text-center py-3"><div class="spinner-border spinner-border-sm text-primary"></div></div>';

                fetch(`ajax_inventory.php?action=get_request_details&id=${id}`).then(res2 => res2.json()).then(res => {
                    if (!res.success) { cvList.innerHTML = '<div class="text-danger small p-2">Could not load items.</div>'; return; }
                    document.getElementById('cvItemCount').innerText = res.data.length;
                    cvList.innerHTML = res.data.map(item => {
                        const parts = [
                            item.brand ? `<strong>${escapeHtml(item.brand)}</strong>` : '',
                            item.color ? escapeHtml(item.color) : '',
                            item.serial_number ? `SN: ${escapeHtml(item.serial_number)}` : ''
                        ].filter(Boolean).join(' &middot; ') || escapeHtml(item.category);
                        const condOut     = item.condition_out || '---';
                        const condIn      = item.condition_in  || null;
                        const condChanged = condIn && condIn !== condOut;
                        const retAt       = item.returned_at ? formatDateTimeText(item.returned_at) : '---';
                        return `<div class="item-receipt-card">
                            <div class="d-flex align-items-start justify-content-between gap-2">
                                <div class="flex-grow-1">
                                    <div class="fw-bold">${escapeHtml(item.item_name)}</div>
                                    <small class="text-muted">${parts}</small>
                                    <div class="mt-1"><span class="prop-tag text-primary small">${escapeHtml(item.item_code)}</span></div>
                                </div>
                                <div class="text-end flex-shrink-0">
                                    <div class="d-flex align-items-center gap-1 justify-content-end flex-wrap">
                                        ${condBadge(condOut)}
                                        ${condIn ? `<i class="bi bi-arrow-right text-muted" style="font-size:0.65rem;"></i>${condBadge(condIn)}` : ''}
                                    </div>
                                    ${condChanged ? '<div class="x-small text-warning mt-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Condition changed</div>' : ''}
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-3 mt-2 pt-2 border-top">
                                <small class="text-muted"><i class="bi bi-clock-history me-1"></i>${retAt}</small>
                                ${item.remarks ? `<small class="text-muted ms-auto fst-italic">"${escapeHtml(item.remarks)}"</small>` : ''}
                            </div>
                        </div>`;
                    }).join('');
                }).catch(() => { cvList.innerHTML = '<div class="text-danger small p-2">Could not connect.</div>'; });

                new bootstrap.Modal(document.getElementById('requestDetailModal')).show();
                return;
            }

            // Active / Pending form view
            document.getElementById('detRequestId').value       = id;
            document.getElementById('detBorrowerName').innerText = r.borrower_name;
            document.getElementById('detLocation').innerText    = r.location;
            document.getElementById('detPurpose').innerText     = r.purpose || '---';
            document.getElementById('detSchedule').innerText    = `${formatDateText(r.pickup_date)} ${formatTimeText(r.pickup_time)} -> ${formatDateText(r.return_date, 'No set return date')} ${formatTimeText(r.return_time)}`;

            const showActiveControls = (r.status === 'Active' && canManageInventory);

            const remarksField = document.getElementById('detReturnRemarks');
            remarksField.value    = r.return_remarks || '';
            remarksField.readOnly = !showActiveControls;
            document.getElementById('generalReturnRemarksGroup').style.display = showActiveControls ? 'block' : 'none';

            const tsGroup = document.getElementById('actualReturnTimestampGroup');
            if (showActiveControls) {
                const now = new Date(), pad = n => String(n).padStart(2,'0');
                document.getElementById('detActualReturnDate').value    = `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}`;
                document.getElementById('detActualReturnTime').value    = `${pad(now.getHours())}:${pad(now.getMinutes())}`;
                document.getElementById('detActualReturnDate').readOnly = false;
                document.getElementById('detActualReturnTime').readOnly = false;
                tsGroup.style.display = 'flex';
            } else {
                tsGroup.style.display = 'none';
            }

            document.getElementById('returnConditionCol').style.display = showActiveControls ? 'table-cell' : 'none';
            document.getElementById('returnRemarksCol').style.display   = showActiveControls ? 'table-cell' : 'none';

            fetch(`ajax_inventory.php?action=get_request_details&id=${id}`).then(r2 => r2.json()).then(res => {
                const body = document.getElementById('detItemsBody');
                body.innerHTML = '';
                if (!res.success) { body.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-danger">${escapeHtml(res.message || 'Error.')}</td></tr>`; return; }
                res.data.forEach(item => {
                    const parts = [item.brand ? `<strong>${escapeHtml(item.brand)}</strong>` : '', item.color ? escapeHtml(item.color) : '', item.serial_number ? `SN: ${escapeHtml(item.serial_number)}` : ''].filter(Boolean).join(' | ') || escapeHtml(item.category);
                    body.innerHTML += `
                        <tr>
                            <td><strong class="prop-tag">${escapeHtml(item.item_code)}</strong></td>
                            <td><div class="fw-bold">${escapeHtml(item.item_name)}</div><small class="text-muted">${parts}</small></td>
                            <td>${escapeHtml(item.condition_out)}</td>
                            <td class="ret-cond-cell" style="display:${showActiveControls ? 'table-cell':'none'}">
                                <select class="form-select form-select-sm item-ret-cond" data-id="${item.item_id}">
                                    <option value="Good" ${item.condition_out==='Good'?'selected':''}>Good</option>
                                    <option value="Fair" ${item.condition_out==='Fair'?'selected':''}>Fair</option>
                                    <option value="Needs Repair" ${item.condition_out==='Needs Repair'?'selected':''}>Needs Repair</option>
                                    <option value="Damaged" ${item.condition_out==='Damaged'?'selected':''}>Damaged</option>
                                </select>
                            </td>
                            <td style="display:${showActiveControls ? 'table-cell':'none'}">
                                <input type="text" class="form-control form-control-sm item-remarks" data-id="${item.item_id}" placeholder="Note issues...">
                            </td>
                        </tr>`;
                });
                const actions = document.getElementById('detActions');
                actions.innerHTML = '';
                if (canManageInventory) {
                    if (r.status === 'Pending') {
                        actions.innerHTML = `
                            <button type="button" class="btn btn-danger rounded-pill px-4" onclick="cancelRequest(${id})">Cancel Request</button>
                            <button type="button" class="btn btn-primary rounded-pill px-4 shadow" onclick="releaseRequest(${id})">Release Items (Start Borrow)</button>`;
                    } else if (r.status === 'Active') {
                        actions.innerHTML = `<button type="submit" class="btn btn-success rounded-pill px-4 shadow">Process Return &amp; Complete</button>`;
                    }
                }
                new bootstrap.Modal(document.getElementById('requestDetailModal')).show();
            }).catch(() => {
                document.getElementById('detItemsBody').innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Could not connect.</td></tr>';
                new bootstrap.Modal(document.getElementById('requestDetailModal')).show();
            });
        }

        function confirmReturn(id, borrowerName, itemCount) {
            showCustomConfirm(
                'Process Return?',
                `You are about to process the return of ${itemCount} item${itemCount !== 1 ? 's' : ''} from ${borrowerName}. Please confirm to proceed.`,
                'success',
                'bi-box-arrow-in-left',
                () => viewRequest(id)
            );
        }

        function releaseRequest(id) {
            fetch('ajax_inventory.php?action=release_request', {
                method: 'POST',
                body: JSON.stringify({id: id, csrf_token: '<?= csrf_token() ?>'})
            }).then(r => r.json()).then(res => {
                if (res.success) {
                    bootstrap.Modal.getInstance(document.getElementById('requestDetailModal')).hide();
                    loadRequests();
                    loadLedger();
                    showSystemNotice(res.message || 'Items released.', 'Released', 'success');
                } else {
                    showSystemNotice(res.message || 'Could not release items.', 'Release Failed', 'danger');
                }
            });
        }

        function cancelRequest(id) {
            showCustomConfirm(
                "Cancel Reservation?",
                "Are you sure you want to cancel this borrowing request? The reserved items will become available immediately.",
                "danger",
                "bi-x-circle-fill",
                () => {
                    fetch('ajax_inventory.php?action=cancel_request', {
                        method: 'POST',
                        body: JSON.stringify({id: id, csrf_token: '<?= csrf_token() ?>'})
                    }).then(r => r.json()).then(res => {
                        if (res.success) {
                            bootstrap.Modal.getInstance(document.getElementById('requestDetailModal')).hide();
                            loadRequests();
                            loadLedger();
                            showSystemNotice(res.message || 'Borrowing request has been cancelled.', 'Cancelled', 'info');
                        } else {
                            showSystemNotice(res.message || 'Could not cancel request.', 'Cancel Failed', 'danger');
                        }
                    });
                }
            );
        }

        function handleReturnSubmit(e) {
            e.preventDefault();
            const id = document.getElementById('detRequestId').value;
            const remarks = document.getElementById('detReturnRemarks').value;
            const actualReturnDate = document.getElementById('detActualReturnDate').value;
            const actualReturnTime = document.getElementById('detActualReturnTime').value;

            if (!actualReturnDate || !actualReturnTime) {
                showSystemNotice('Please provide the actual return date and time.', 'Required Fields', 'warning');
                return;
            }

            const items = [];
            document.querySelectorAll('.item-ret-cond').forEach(sel => {
                const iid = sel.dataset.id;
                const remarkInput = document.querySelector(`.item-remarks[data-id="${iid}"]`);
                items.push({
                    id: iid,
                    condition: sel.value,
                    remarks: remarkInput ? remarkInput.value : ''
                });
            });

            fetch('ajax_inventory.php?action=return_request', {
                method: 'POST',
                body: JSON.stringify({
                    id: id,
                    items: items,
                    remarks: remarks,
                    actual_return_date: actualReturnDate,
                    actual_return_time: actualReturnTime,
                    csrf_token: '<?= csrf_token() ?>'
                })
            }).then(r => r.json()).then(res => {
                if (res.success) {
                    bootstrap.Modal.getInstance(document.getElementById('requestDetailModal')).hide();
                    loadRequests();
                    loadLedger();
                    showSystemNotice(res.message || 'Return processed.', 'Returned', 'success');
                } else {
                    showSystemNotice(res.message || 'Could not process return.', 'Return Failed', 'danger');
                }
            });
        }

        function handleRequestSubmit(e) {
            e.preventDefault();
            const form = this;
            if (!form.checkValidity()) {
                showSystemNotice('Please fill out all required borrowing details.', 'Missing Info', 'warning');
                form.reportValidity();
                return;
            }
            if (selectedItemIds.size === 0) {
                showSystemNotice("Please select at least one property to borrow from the manifest list.", "Empty Selection", "warning");
                return;
            }

            const fd = new FormData(form);
            const data = Object.from_name(fd);
            data.item_ids = Array.from(selectedItemIds);

            fetch('ajax_inventory.php?action=create_request', {
                method: 'POST',
                body: JSON.stringify(data)
            }).then(r => r.json()).then(res => {
                if (res.success) {
                    bootstrap.Modal.getInstance(document.getElementById('requestModal')).hide();
                    loadRequests();
                    loadLedger();
                    showSystemNotice(res.message, 'Request Created', 'success');
                } else {
                    showSystemNotice(res.message, 'Error', 'danger');
                }
            }).catch(() => {
                showSystemNotice('Could not connect to the inventory service.', 'Request Error', 'danger');
            });
        }

        function populateBorrowerSelect() {
            const type = document.querySelector('input[name="borrower_type"]:checked').value;
            const s = document.getElementById('reqBorrowerId');
            s.innerHTML = '';
            const list = type === 'Member' ? (borrowers.members || []) : (type === 'Organization' ? (borrowers.organizations || []) : (borrowers.staff || []));
            list.forEach(b => {
                const name = type === 'Member' ? b.first_name + ' ' + b.last_name : (type === 'Organization' ? b.organization_name : b.username);
                s.innerHTML += `<option value="${b.id}">${escapeHtml(name)}</option>`;
            });
        }

        function loadBorrowers() {
            fetch('ajax_inventory.php?action=get_borrowers').then(r => r.json()).then(res => {
                borrowers = res;
                populateBorrowerSelect();
            });
        }

        function openNewRequestModal(itemId, itemName) {
            document.getElementById('newReqItemId').value = itemId;
            document.getElementById('newReqItemName').innerText = itemName;
            new bootstrap.Modal(document.getElementById('newRequestModal')).show();
        }

        document.getElementById('newRequestForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const form = this;
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            const fd = new FormData(form);
            fetch('inventory_request_handler.php', {
                method: 'POST',
                body: fd
            }).then(r => r.json()).then(res => {
                if (res.success) {
                    const mEl = document.getElementById('newRequestModal');
                    const mInstance = bootstrap.Modal.getInstance(mEl) || bootstrap.Modal.getOrCreateInstance(mEl);
                    mInstance.hide();
                    form.reset();
                    showSystemNotice(res.message, 'Request Submitted', 'success');
                    loadLedger();
                } else {
                    showSystemNotice(res.message, 'Error', 'danger');
                }
            }).catch(() => {
                showSystemNotice('Could not connect to the request handler service.', 'Error', 'danger');
            });
        });

        function approveStatusRequest(id) {
            showCustomConfirm(
                'Approve Request?',
                'Are you sure you want to approve this property request?',
                function() {
                    const fd = new FormData();
                    fd.append('action', 'approve_request');
                    fd.append('request_id', id);
                    fd.append('csrf_token', '<?= csrf_token() ?>');
                    fetch('inventory_request_handler.php', {
                        method: 'POST',
                        body: fd
                    }).then(r => r.json()).then(res => {
                        if (res.success) {
                            showSystemNotice(res.message, 'Approved', 'success');
                            const row = document.getElementById(`req-row-${id}`);
                            if (row) row.remove();
                            const body = document.getElementById('pendingStatusRequestsBody');
                            if (body && body.querySelectorAll('tr').length === 0) {
                                document.getElementById('pendingStatusRequestsPanel').style.display = 'none';
                            } else {
                                const countEl = document.getElementById('pendingStatusRequestsCount');
                                if (countEl) countEl.innerText = body.querySelectorAll('tr').length;
                            }
                            loadLedger();
                        } else {
                            showSystemNotice(res.message, 'Error', 'danger');
                        }
                    });
                }
            );
        }

        function rejectStatusRequest(id) {
            const reason = prompt('Please enter rejection reason:');
            if (reason === null) return; // cancelled
            if (reason.trim() === '') {
                showSystemNotice('A rejection reason is required.', 'Rejection Failed', 'warning');
                return;
            }
            const fd = new FormData();
            fd.append('action', 'reject_request');
            fd.append('request_id', id);
            fd.append('reason', reason);
            fd.append('csrf_token', '<?= csrf_token() ?>');
            fetch('inventory_request_handler.php', {
                method: 'POST',
                body: fd
            }).then(r => r.json()).then(res => {
                if (res.success) {
                    showSystemNotice(res.message, 'Rejected', 'warning');
                    const row = document.getElementById(`req-row-${id}`);
                    if (row) row.remove();
                    const body = document.getElementById('pendingStatusRequestsBody');
                    if (body && body.querySelectorAll('tr').length === 0) {
                        document.getElementById('pendingStatusRequestsPanel').style.display = 'none';
                    } else {
                        const countEl = document.getElementById('pendingStatusRequestsCount');
                        if (countEl) countEl.innerText = body.querySelectorAll('tr').length;
                    }
                } else {
                    showSystemNotice(res.message, 'Error', 'danger');
                }
            });
        }

        Object.from_name = (fd) => {
            const obj = {};
            fd.forEach((v, k) => obj[k] = v);
            return obj;
        };

        const shell = document.querySelector('.app-shell');
        const toggle = document.getElementById('sidebarToggle');
        if (shell && toggle) {
            toggle.addEventListener('click', () => shell.classList.toggle('sidebar-hidden'));
        }
    </script>
</body>
</html>
