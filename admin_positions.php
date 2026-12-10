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

if (!in_array($user_role, ['admin', 'superadmin'], true)) {
    header("Location: main.php");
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
    <title>Manage Positions | <?= SITE_NAME ?></title>
    <style>
        .app-sidebar { width: 280px; transition: transform 0.25s ease; }
        .app-shell.sidebar-hidden .app-sidebar { transform: translateX(-280px); margin-right: -280px; }
    </style>
</head>
<body class="bg-light">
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
                <div class="mb-4">
                    <h2 class="fw-bold d-flex align-items-center gap-2">
                        <i class="bi bi-person-gear text-primary"></i>
                        Officer Positions & Leadership Hierarchy
                    </h2>
                    <p class="text-muted mb-2">Define the officer titles used across the church directory. The <strong>Hierarchy Level</strong> determines the leadership order, where level <strong>1</strong> is reserved for primary leadership roles (e.g., Chairman or Chair-couple).</p>
                    <div class="small text-muted">Ensure titles align with the parish organizational structure to maintain consistency in reports and printed directories.</div>
                </div>

                <div class="card mb-4 border-0 shadow-sm rounded-4">
                    <div class="card-header bg-light border-bottom py-3 rounded-top-4">
                        <h6 class="mb-0 fw-bold text-primary">Add / Edit Position Type</h6>
                    </div>
                    <div class="card-body p-4">
                        <form id="positionForm" class="row g-3 align-items-end">
                            <input type="hidden" name="id" id="posId" value="0">
                            <input type="hidden" name="action" value="save">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-muted text-uppercase">Position Name</label>
                                <input type="text" name="name" id="posName" class="form-control rounded-pill px-3" placeholder="e.g. Chairman, Chair Couple, Ministry of Lectors" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted text-uppercase">Type</label>
                                <select name="position_type" id="posType" class="form-select rounded-pill px-3" required>
                                    <option value="both">Both</option>
                                    <option value="commission">Commission Only</option>
                                    <option value="ministry">Ministry Only</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold text-muted text-uppercase">Hierarchy Level</label>
                                <input type="number" name="default_rank" id="posRank" class="form-control rounded-pill px-3" placeholder="e.g. 1" required min="1">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted text-uppercase">Parent Position</label>
                                <select name="parent_id" id="parentPosId" class="form-select rounded-pill px-3">
                                    <option value="">None (Top Level)</option>
                                </select>
                            </div>
                            <div class="col-12 d-flex gap-2 justify-content-end mt-3">
                                <button type="submit" class="btn btn-success flex-grow-1 rounded-pill fw-bold shadow-sm" id="positionSaveButton">
                                    <i class="bi bi-plus-circle me-1"></i> <span id="btnText">Save Position</span>
                                </button>
                                <button type="button" class="btn btn-outline-secondary rounded-pill fw-bold shadow-sm" id="clearFormBtn">
                                    <i class="bi bi-x-circle me-1"></i> Clear
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                    <div class="card-body p-0">
                        <table class="table table-hover mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th class="px-4 py-3">Level</th>
                                    <th>Position Name</th>
                                    <th>Applies To</th>
                                    <th class="text-end px-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="positionsTableBody">
                                <!-- Loaded via AJAX -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteConfirmationModal" tabindex="-1" aria-labelledby="deleteConfirmationModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="deleteConfirmationModalLabel">Confirm Deletion</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    Are you sure you want to delete the position: <strong id="positionNameToDelete"></strong>? This action cannot be undone.
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete</button>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const shell = document.querySelector('.app-shell');
        document.getElementById('sidebarToggle').addEventListener('click', () => {
            shell.classList.toggle('sidebar-hidden');
        });

        const form = document.getElementById('positionForm');
        const posId = document.getElementById('posId');
        const posName = document.getElementById('posName');
        const posType = document.getElementById('posType');
        const posRank = document.getElementById('posRank');
        const parentPosId = document.getElementById('parentPosId'); // New
        const btnText = document.getElementById('btnText');
        const positionSaveButton = document.getElementById('positionSaveButton');
        const clearFormBtn = document.getElementById('clearFormBtn');
        const tableBody = document.getElementById('positionsTableBody');

        const deleteConfirmationModal = new bootstrap.Modal(document.getElementById('deleteConfirmationModal'));
        const positionNameToDelete = document.getElementById('positionNameToDelete');
        const confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
        let currentDeleteId = null; // To store the ID of the position to be deleted

        // Store fetched positions globally for parent dropdown
        let allPositions = [];

        function formatPositionType(type) {
            switch (type) {
                case 'commission':
                    return 'Commission Only';
                case 'ministry':
                    return 'Ministry Only';
                default:
                    return 'Both';
            }
        }

        function getPositionTypeBadgeClass(type) {
            switch (type) {
                case 'commission':
                    return 'bg-info';
                case 'ministry':
                    return 'bg-warning';
                default:
                    return 'bg-secondary';
            }
        }

        function populateParentDropdown(positions, currentEditId = 0) {
            parentPosId.innerHTML = '<option value="">None (Top Level)</option>';
            positions.forEach(p => {
                if (p.id != currentEditId) { // Prevent a position from being its own parent
                    const option = document.createElement('option');
                    option.value = p.id;
                    option.innerText = p.name;
                    parentPosId.appendChild(option);
                }
            });
        }

        async function fetchPositions() {
            try {
                const response = await fetch('ajax_positions.php?action=fetch');
                const data = await response.json();
                if (data.success) {
                    allPositions = data.positions; // Store globally
                    const hierarchicalPositions = buildHierarchy(data.positions);
                    renderTable(hierarchicalPositions);
                    populateParentDropdown(data.positions);
                } else {
                    if (typeof showSystemNotice === 'function') showSystemNotice(data.message, 'Error', 'danger');
                }
            } catch (error) {
                console.error('Error fetching positions:', error);
                if (typeof showSystemNotice === 'function') showSystemNotice('Failed to fetch positions.', 'Error', 'danger');
            }
        }

        // Function to build a hierarchical structure from a flat list
        function buildHierarchy(positions) {
            const map = new Map(positions.map(p => [p.id, { ...p, children: [] }]));
            const roots = [];

            map.forEach(position => {
                if (position.parent_id === null || position.parent_id === 0) {
                    roots.push(position);
                } else {
                    const parent = map.get(parseInt(position.parent_id, 10));
                    if (parent) {
                        parent.children.push(position);
                    } else {
                        // Orphaned position, treat as root for now
                        roots.push(position);
                    }
                }
            });

            // Sort roots and their children by rank and name
            const sortPositions = (arr) => {
                arr.sort((a, b) => {
                    if (a.default_rank !== b.default_rank) {
                        return a.default_rank - b.default_rank;
                    }
                    return a.name.localeCompare(b.name);
                });
                arr.forEach(p => {
                    if (p.children.length > 0) {
                        sortPositions(p.children);
                    }
                });
            };

            sortPositions(roots);
            return roots;
        }

        function renderTable(hierarchicalPositions) {
            if (hierarchicalPositions.length === 0) {
                tableBody.innerHTML = '<tr><td colspan="4" class="text-center py-5 text-muted">No positions defined yet.</td></tr>'; // Updated colspan
                return;
            }

            let html = '';
            function renderRecursive(positions, level) {
                positions.forEach(p => {
                    const paddingLeft = level * 30; // Indent children
                    html += `
                        <tr class="${level > 0 ? 'table-light' : ''}">
                            <td class="px-4 fw-bold text-primary" style="padding-left: ${paddingLeft + 16}px;">${p.default_rank}</td>
                            <td class="fw-bold">${p.name}</td>
                            <td>
                                <span class="badge ${getPositionTypeBadgeClass(p.position_type)} text-uppercase" style="font-size: 0.65rem;">
                                    ${formatPositionType(p.position_type)}
                                </span>
                            </td>
                            <td class="text-end px-4">
                                <button class="btn btn-sm btn-outline-primary rounded-pill px-3 me-1" onclick="editPosition(${p.id}, '${p.name.replace(/'/g, "\\'")}', '${p.position_type}', ${p.default_rank}, ${p.parent_id || 'null'})">
                                    <i class="bi bi-pencil"></i> Edit
                                </button>
                                <button class="btn btn-sm btn-outline-danger rounded-pill px-3" onclick="triggerDeletePosition(${p.id}, '${p.name.replace(/'/g, "\\'")}')">
                                    <i class="bi bi-trash"></i> Delete
                                </button>
                            </td>
                        </tr>
                    `;
                    if (p.children.length > 0) {
                        renderRecursive(p.children, level + 1);
                    }
                });
            }

            renderRecursive(hierarchicalPositions, 0);
            tableBody.innerHTML = html;
        }

        function resetForm() {
            form.reset();
            posId.value = 0;
            btnText.innerText = 'Save Position';
            positionSaveButton.classList.remove('btn-warning');
            positionSaveButton.classList.add('btn-success');
            parentPosId.value = ''; // Reset parent dropdown
            populateParentDropdown(allPositions); // Repopulate to ensure all options are available
        }

        function editPosition(id, name, type, rank, parent_id) {
            posId.value = id;
            posName.value = name;
            posType.value = type;
            posRank.value = rank;
            populateParentDropdown(allPositions, id); // Repopulate excluding current item
            parentPosId.value = parent_id || ''; // Set parent dropdown value
            btnText.innerText = 'Update Position';
            positionSaveButton.classList.remove('btn-success');
            positionSaveButton.classList.add('btn-warning');
            posName.focus();
        }

        // Function to trigger the delete confirmation modal
        function triggerDeletePosition(id, name) {
            currentDeleteId = id;
            positionNameToDelete.innerText = name;
            deleteConfirmationModal.show();
        }

        // Function to perform the actual deletion after confirmation
        async function deletePositionConfirmed() {
            deleteConfirmationModal.hide(); // Hide the modal immediately
            if (currentDeleteId === null) return;

            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('id', currentDeleteId);

            try {
                const response = await fetch('ajax_positions.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                if (data.success) {
                    fetchPositions();
                    if (typeof showSystemNotice === 'function') showSystemNotice('Position deleted successfully.', 'Success', 'success');
                } else {
                    if (typeof showSystemNotice === 'function') showSystemNotice(data.message, 'Delete Error', 'danger');
                }
            } catch (error) {
                console.error('Error deleting position:', error);
                if (typeof showSystemNotice === 'function') showSystemNotice('Failed to delete position.', 'Error', 'danger');
            } finally {
                currentDeleteId = null; // Reset the ID
            }
        }

        // Event listener for the "Delete" button in the confirmation modal
        confirmDeleteBtn.addEventListener('click', deletePositionConfirmed);
        clearFormBtn.addEventListener('click', resetForm);

        form.onsubmit = async (e) => {
            e.preventDefault();
            const submitButton = form.querySelector('button[type="submit"]');
            submitButton.disabled = true;
            const originalButtonText = btnText.innerText;
            btnText.innerText = 'Saving...';

            const formData = new FormData(form);
            // Parent ID is already included in formData from the select element
            // formData.append('parent_id', parentPosId.value); // Not needed as `name="parent_id"` is set on select

            try {
                const response = await fetch('ajax_positions.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                if (data.success) {
                    resetForm();
                    fetchPositions();
                    if (typeof showSystemNotice === 'function') showSystemNotice('Position saved successfully.', 'Success', 'success');
                } else {
                    if (typeof showSystemNotice === 'function') showSystemNotice(data.message, 'Error', 'danger');
                }
            } catch (error) {
                console.error('Error saving position:', error);
                if (typeof showSystemNotice === 'function') showSystemNotice('Failed to save position.', 'Error', 'danger');
            } finally {
                submitButton.disabled = false;
                btnText.innerText = originalButtonText;
            }
        };

        fetchPositions();
    </script>
</body>
</html>