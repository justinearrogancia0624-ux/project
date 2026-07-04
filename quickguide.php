<?php 
session_start();
include 'config.php';

$username = $_SESSION['username'] ?? 'User';
$user_role = $_SESSION['role'] ?? 'staff';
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
    <title>Quick Guide | San Isidro Labrador Parish</title>
    <style>
        :root { --phc-indigo: #4f46e5; --phc-blue: #0d6efd; }
        body { background-color: #f8fafc; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        .app-shell { display: flex; min-height: 100vh; }
        .app-main { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .guide-section-title { font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: #64748b; font-size: 0.85rem; margin-top: 2.5rem; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 10px; }
        .guide-section-title::after { content: ""; flex-grow: 1; height: 1px; background: #e2e8f0; }
        .accordion-item { border: 1px solid #e2e8f0; border-radius: 12px !important; overflow: hidden; margin-bottom: 0.75rem; box-shadow: 0 2px 4px rgba(0,0,0,0.02); }
        .accordion-button { font-weight: 700; padding: 1.25rem; font-size: 1rem; color: #1e293b; }
        .accordion-button:not(.collapsed) { background-color: #f8fafc; color: var(--phc-indigo); box-shadow: none; }
        .accordion-button::after { background-size: 1rem; }
        .guide-icon { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; margin-right: 15px; font-size: 1.1rem; flex-shrink: 0; }
        .lh-relaxed { line-height: 1.7; }
        .badge-role { font-size: 0.65rem; padding: 4px 10px; }
    </style>
</head>
<body>
    <div class="d-flex vh-100 app-shell">
        <?php include 'sidebar.php'; ?>

        <main class="app-main overflow-auto">
            <header class="p-3 border-bottom shadow-sm bg-white sticky-top d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center">
                    <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                        <i class="bi bi-list"></i> Menu
                    </button>
                    <h5 class="mb-0 ms-3 fw-bold">User Documentation</h5>
                </div>
                <div class="badge bg-primary-subtle text-primary text-uppercase px-3 py-2 rounded-pill">
                    <i class="bi bi-person-badge-fill me-1"></i> <?= $user_role ?> Level
                </div>
            </header>
            
            <div class="p-4 p-lg-5 container" style="max-width: 900px;">
                <div class="mb-4">
                    <h1 class="fw-black display-5 mb-2">Quick Start Guide</h1>
                    <p class="text-muted fs-5">Common questions and operational rules for the San Isidro Labrador Parish Information System.</p>
                </div>

                <div class="accordion" id="mainGuideAccordion">
                    
                    <!-- Section 1: Membership -->
                    <div class="guide-section-title"><i class="bi bi-person-vcard-fill"></i> Membership Management</div>
                    
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#q_reg">
                                <div class="guide-icon bg-primary text-white"><i class="bi bi-person-plus"></i></div>
                                How do I register a new parishioner?
                            </button>
                        </h2>
                        <div id="q_reg" class="accordion-collapse collapse show" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                Register parishioners via the <strong>Membership Directory</strong> in the sidebar. 
                                <ul class="mt-2 mb-0">
                                    <li>Use 1:1 square photos for the best ID card print quality.</li>
                                    <li>Every member <strong>must</strong> have one Primary Ministry assigned for clear organization.</li>
                                    <li>Fill in all required fields (Name, Purok, Birthdate) before saving.</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q_find">
                                <div class="guide-icon bg-info text-white"><i class="bi bi-search"></i></div>
                                How do I search and filter for specific members?
                            </button>
                        </h2>
                        <div id="q_find" class="accordion-collapse collapse" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                You can find members by searching for their <strong>First Name, Last Name, Purok, or Nickname</strong> in the search bar. 
                                <br><br>
                                Additionally, use the dropdown filters to narrow down lists by <strong>Commission</strong> or <strong>Ministry</strong>. This is useful for generating targeted reports or viewing specific groups.
                            </div>
                        </div>
                    </div>

                    <?php if (in_array($user_role, ['admin', 'superadmin'])): ?>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q_del">
                                <div class="guide-icon bg-danger text-white"><i class="bi bi-trash3"></i></div>
                                What happens when I delete a member?
                            </button>
                        </h2>
                        <div id="q_del" class="accordion-collapse collapse" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                The system uses <strong>"Soft Deletion"</strong>. When you delete a member, they are moved to the <strong>Archived Records (Trash)</strong> section. 
                                <br><br>
                                They are never permanently removed unless manually purged by a System Administrator. This allows you to <strong>Restore</strong> records if they were deleted accidentally.
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Section 2: Attendance & Events -->
                    <div class="guide-section-title"><i class="bi bi-calendar-check-fill"></i> Attendance & Gatherings</div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q_scan">
                                <div class="guide-icon bg-success text-white"><i class="bi bi-qr-code-scan"></i></div>
                                How does real-time attendance recording work?
                            </button>
                        </h2>
                        <div id="q_scan" class="accordion-collapse collapse" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                Ongoing events appear automatically in the scanner module. 
                                <ul class="mt-2 mb-0">
                                    <li><strong>QR Scanning:</strong> Point your device camera at a member's QR ID. The system validates their organization access instantly.</li>
                                    <li><strong>Manual Entry:</strong> Search for a name manually. To prevent errors, you must confirm the check-in via a popup.</li>
                                    <li><strong>Guest Entry:</strong> Record visitors by entering their name and contact information.</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <?php if (in_array($user_role, ['admin', 'superadmin'])): ?>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q_evrules">
                                <div class="guide-icon bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i></div>
                                What are the rules for managing event details and deletion?
                            </button>
                        </h2>
                        <div id="q_evrules" class="accordion-collapse collapse" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                To ensure data integrity, events follow strict operational rules:
                                <ul class="mt-2 mb-0">
                                    <li><strong>No Edits:</strong> Event details (name, date) cannot be edited once created. If you made a mistake, delete the event and create a new one.</li>
                                    <li><strong>Deletion:</strong> You can only delete an event if it has <strong>zero</strong> attendance records. If records exist, you must clear the attendance list first.</li>
                                    <li><strong>Update Attendance:</strong> Only <strong>Heads</strong> and <strong>Administrators</strong> can record attendance for events that have already ended.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Section 3: Organization & Leadership -->
                    <div class="guide-section-title"><i class="bi bi-diagram-3-fill"></i> Organization & Leadership</div>

                    <?php if (in_array($user_role, ['admin', 'superadmin'])): ?>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q_sort">
                                <div class="guide-icon bg-dark text-white"><i class="bi bi-arrows-vertical"></i></div>
                                How can I change the display order of officers?
                            </button>
                        </h2>
                        <div id="q_sort" class="accordion-collapse collapse" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                Open the <strong>List of Officers</strong> and click on a group. You will see <strong>Up/Down Arrows</strong> next to each member. 
                                <br><br>
                                Use these to adjust the sequence of officers for your reports. Once satisfied, click <strong>"Save New Order"</strong> to finalize the placement. This order is reflected in both the digital view and PDF printouts.
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q_print">
                                <div class="guide-icon bg-secondary text-white"><i class="bi bi-printer"></i></div>
                                How do I generate and print professional directories?
                            </button>
                        </h2>
                        <div id="q_print" class="accordion-collapse collapse" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                In the <strong>Officers List</strong>, click the <strong>"Print Preview"</strong> button. 
                                <br><br>
                                The system will generate a professional PDF-ready layout including member pictures, names, and roles. If you are printing a <strong>Commission</strong> report, the system will automatically separate and group members by their specific sub-ministries.
                            </div>
                        </div>
                    </div>

                    <!-- Section 4: Inventory Management -->
                    <?php if (in_array($user_role, ['admin', 'superadmin', 'stockman'])): ?>
                    <div class="guide-section-title"><i class="bi bi-box-seam-fill"></i> Inventory Management</div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q_inv">
                                <div class="guide-icon bg-warning text-dark"><i class="bi bi-tag-fill"></i></div>
                                How do I track and manage church property?
                            </button>
                        </h2>
                        <div id="q_inv" class="accordion-collapse collapse" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                Use the <strong>Property Inventory</strong> module to record and track all physical assets of the parish.
                                <ul class="mt-2 mb-0">
                                    <li><strong>Property tracking:</strong> Log item names, descriptions, acquisition dates, and current condition.</li>
                                    <li><strong>Maintenance:</strong> Keep track of repairs and scheduled service for critical equipment.</li>
                                    <li><strong>Scrapped properties:</strong> When an item is no longer usable or has been disposed of, move it to the "Scrapped" list to maintain historical records without cluttering the active inventory.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Section 5: Security & Privacy -->
                    <div class="guide-section-title"><i class="bi bi-shield-lock-fill"></i> Security & System Rules</div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q_sec">
                                <div class="guide-icon bg-primary text-white"><i class="bi bi-fingerprint"></i></div>
                                What are the security and role access policies?
                            </button>
                        </h2>
                        <div id="q_sec" class="accordion-collapse collapse" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                <div class="mb-3">
                                    <strong>Privacy:</strong> All users must acknowledge the digital privacy notice. Data is restricted for official church use only.
                                </div>
                                <div>
                                    <strong>Role Access:</strong>
                                    <ul class="mt-2 mb-0">
                                        <li><span class="badge bg-danger rounded-pill badge-role">SUPERADMIN</span> Full Control & System Configuration.</li>
                                        <li><span class="badge bg-primary rounded-pill badge-role">ADMIN</span> Management, Archiving, and Deletion.</li>
                                        <li><span class="badge bg-success rounded-pill badge-role">HEAD</span> Event Logs, Scanner Access, and Attendance Updates.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (in_array($user_role, ['admin', 'superadmin'])): ?>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#q_audit">
                                <div class="guide-icon bg-light text-dark border"><i class="bi bi-journal-text"></i></div>
                                How do I track system activities and user actions?
                            </button>
                        </h2>
                        <div id="q_audit" class="accordion-collapse collapse" data-bs-parent="#mainGuideAccordion">
                            <div class="accordion-body p-4 text-muted lh-relaxed">
                                Every sensitive action (creation, update, check-in, deletion) is recorded in the <strong>Transaction Logs</strong>. 
                                <br><br>
                                These logs include the **timestamp, user responsible, and the specific record affected**, ensuring a transparent audit trail for all parish information changes.
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!in_array($user_role, ['admin', 'superadmin'])): ?>
                    <div class="alert alert-info border-0 bg-primary-subtle text-primary mt-4 d-flex align-items-center gap-3 p-4 rounded-4 shadow-sm">
                        <div class="fs-2"><i class="bi bi-shield-lock-fill"></i></div>
                        <div>
                            <h6 class="fw-bold mb-1">Restricted Access</h6>
                            <p class="mb-0 small">Certain features and documentation are restricted to Administrators. Please contact the lead administrator for assistance.</p>
                        </div>
                    </div>
                    <?php endif; ?>

                </div>

                <div class="mt-5 p-4 rounded-4 bg-light border text-center shadow-sm">
                    <div class="text-primary fs-3 mb-2"><i class="bi bi-envelope-heart"></i></div>
                    <h6 class="fw-bold mb-2">Technical Issues?</h6>
                    <p class="text-muted small mb-0">Contact the lead administrator for account recovery or permission changes.</p>
                    <p class="mt-2 mb-0 fw-bold small"><i class="bi bi-envelope-at"></i> <a href="mailto:lnarida@gmail.com" class="text-decoration-none">lnarida@gmail.com</a></p>
                </div>
            </div>
        </main>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        const shell = document.querySelector('.app-shell');
        const toggle = document.getElementById('sidebarToggle');
        if (shell && toggle) {
            toggle.addEventListener('click', () => shell.classList.toggle('sidebar-hidden'));
        }
    </script>
</body>
</html>

    </script>
</body>
</html>
