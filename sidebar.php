<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$user_role = $user_role ?? $_SESSION['role'] ?? 'staff';
$username = $username ?? $_SESSION['username'] ?? 'User';

// Stockman Restriction: Redirect if trying to access non-inventory pages
if ($user_role === 'stockman' && !in_array($currentPage, ['inventory.php', 'logout.php', '2fa_setup.php', 'scrapped_properties.php'], true)) {
    echo "<script>window.location.href='inventory.php';</script>";
    exit();
}

// Check for Data Privacy Acknowledgment
$show_privacy_modal = false;
if (isset($_SESSION['user_id'])) {
    global $conn;
    if (isset($conn) && !isset($_SESSION['data_privacy_acknowledged'])) {
        $stmt = $conn->prepare("SELECT data_privacy_acknowledged FROM users WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($user_data = $res->fetch_assoc()) {
            $_SESSION['data_privacy_acknowledged'] = $user_data['data_privacy_acknowledged'];
        }
    }
    
    if ($_SESSION['data_privacy_acknowledged'] == 0) {
        $show_privacy_modal = true;
    }
}
?>
<link rel="stylesheet" href="css/bootstrap-icons.min.css">
<style>
    .app-shell { overflow-x: hidden; }
    .app-sidebar {
        width: 280px;
        min-width: 280px;
        flex: 0 0 280px;
        height: 100vh;
        overflow-y: auto;
        position: sticky;
        top: 0;
        transition: transform 0.25s ease, margin-right 0.25s ease, opacity 0.2s ease;
    }
    .app-shell.sidebar-hidden .app-sidebar {
        transform: translateX(-280px);
        margin-right: -280px;
        opacity: 0;
        pointer-events: none;
    }
    .nav-link { display: flex; align-items: center; gap: 10px; padding: 10px 15px; }

    .transition-hover {
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out !important;
    }
    .transition-hover:hover {
        transform: translateY(-3px);
        box-shadow: 0 .5rem 1rem rgba(0,0,0,.15) !important;
        cursor: pointer;
    }

    /* Choices.js Light Mode Enhancements (Optional) */
    .profile-btn:hover { background-color: #f1f5f9; }
</style>

<!-- Data Privacy Modal -->
<div class="modal fade" id="privacyNoticeModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="privacyNoticeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0 rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2" id="privacyNoticeModalLabel">
                    <i class="bi bi-shield-check text-primary"></i> Data Privacy Notice
                </h5>
            </div>
            <div class="modal-body py-4">
                <div class="p-3 bg-light rounded-3 mb-3" style="font-size: 0.9rem; line-height: 1.6;">
                    In compliance with the requirements of Data Privacy Act of 2012, the San Isidro Labrador Parish Church PPC commits to ensure that all personal information obtained will be secured and remain confidential. Collected personal information will only be utilized for purposes of documentation, research, and facilitation of future membership. The personal information shall not be shared or disclosed with other parties without consent unless required by law.
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="privacyConsent">
                    <label class="form-check-label small fw-bold" for="privacyConsent">
                        I acknowledge that I have read and understood this notice, and consent to the use of my personal information.
                    </label>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" id="btnAcknowledgePrivacy" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm" disabled>
                    Acknowledge & Continue
                </button>
            </div>
        </div>
    </div>
</div>

<div class="app-sidebar border-end bg-light">
    <div class="d-flex flex-column flex-shrink-0 p-3 h-100">
        <div class="d-flex align-items-center mb-3 mb-md-0 me-md-auto">
            <a href="<?= ($user_role === 'stockman') ? 'inventory.php' : 'main.php' ?>" class="link-dark text-decoration-none d-flex align-items-center">
                <img src="img/logo_optimized.png" alt="Logo" class="me-2" style="max-height: 45px; width: auto;">
                <div class="lh-1">
                    <div class="fw-bold text-uppercase" style="font-size: 0.8rem; letter-spacing: -0.01em;">San Isidro Labrador Parish Church</div>
                    <div class="text-muted" style="font-size: 0.65rem;">Gen. T. De Leon, Valenzuela City</div>
                </div>
            </a>
        </div>
        <hr>
        
        <ul class="nav nav-pills flex-column mt-3">
            <?php if ($user_role !== 'stockman'): ?>
            <li class="nav-item">
                <a href="main.php" class="nav-link <?= ($currentPage === 'main.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-speedometer2"></i> Home
                </a>
            </li>
            <li>
                <a href="members.php" class="nav-link <?= ($currentPage === 'members.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-people"></i> Membership
                </a>
            </li>
            <?php if (in_array($user_role, ['superadmin', 'admin', 'head', 'staff'], true)): ?>
            <li class="ps-3">
                <a href="memberForm.php?action=create" class="nav-link <?= ($currentPage === 'memberForm.php' && ($_GET['action'] ?? '') === 'create') ? 'active' : 'link-dark' ?>" style="font-size: 0.95rem;">
                    <i class="bi bi-person-plus"></i> Add New Member
                </a>
            </li>
            <?php endif; ?>
            <li>
                <a href="officers.php" class="nav-link <?= ($currentPage === 'officers.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-person-badge"></i> List of Officers
                </a>
            </li>
            <li>
                <a href="attendance_choice.php" class="nav-link <?= ($currentPage === 'attendance_choice.php' || $currentPage === 'events.php' || $currentPage === 'attendance_scan.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-calendar-event"></i> Attendance & Events
                </a>
            </li>
            <?php endif; ?>
            <?php if (in_array($user_role, ['superadmin', 'admin', 'head', 'stockman'], true)): ?>
            <li>
                <a href="inventory.php" class="nav-link <?= ($currentPage === 'inventory.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-box-seam"></i> Property Management
                </a>
            </li>
            <?php endif; ?>
            <?php if ($user_role !== 'stockman'): ?>
            <li>
                <a href="quickguide.php" class="nav-link <?= ($currentPage === 'quickguide.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-info-circle"></i> Quick Guide
                </a>
            </li>
            <?php endif; ?>
        </ul>

        <?php if (isset($user_role) && in_array($user_role, ['admin', 'superadmin', 'stockman', 'head'], true)): ?>
        <hr>
        <div class="small text-muted px-3 text-uppercase fw-bold mb-2">Administration</div>
        <ul class="nav nav-pills flex-column mb-2">
            <?php if (in_array($user_role, ['admin', 'superadmin'], true)): ?>
            <li>
                <a href="organizations.php" class="nav-link <?= ($currentPage === 'organizations.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-building"></i> Manage Commissions
                </a>
            </li>
            <?php endif; ?>
            <?php if (in_array($user_role, ['admin', 'superadmin', 'head'], true)): ?>
            <li>
                <a href="users.php" class="nav-link <?= ($currentPage === 'users.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-person-gear"></i> User Management
                </a>
            </li>
            <?php endif; ?>
            <?php if (in_array($user_role, ['admin', 'superadmin'], true)): ?>
            <li>
                <a href="transaction_logs.php" class="nav-link <?= ($currentPage === 'transaction_logs.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-list-columns"></i> Transaction Logs
                </a>
            </li>
            <?php endif; ?>
            <?php if (in_array($user_role, ['admin', 'superadmin', 'stockman'], true)): ?>
            <li>
                <a href="scrapped_properties.php" class="nav-link <?= ($currentPage === 'scrapped_properties.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-trash"></i> Scrapped Properties
                </a>
            </li>
            <?php endif; ?>
            <?php if (in_array($user_role, ['admin', 'superadmin'], true)): ?>
            <li>
                <a href="trash.php" class="nav-link <?= ($currentPage === 'trash.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-archive"></i> Archived Records
                </a>
            </li>
            <?php endif; ?>
        </ul>
        <?php endif; ?>

        <?php if (isset($user_role) && $user_role === 'superadmin' && defined('DEBUG_ENABLED') && DEBUG_ENABLED): ?>
        <hr>
        <div class="small text-muted px-3 text-uppercase fw-bold mb-2">Developer Tools</div>
        <ul class="nav nav-pills flex-column mb-auto">
            <?php if (defined('DEBUG_SAMPLE_DATA_ENABLED') && DEBUG_SAMPLE_DATA_ENABLED): ?>
            <li>
                <a href="debugSampleData.php" class="nav-link <?= ($currentPage === 'debugSampleData.php') ? 'active' : 'link-dark' ?>">
                    <i class="bi bi-bug"></i> Debug Sample Data
                </a>
            </li>
            <?php endif; ?>
        </ul>
        <?php else: ?>
        <div class="mb-auto"></div>
        <?php endif; ?>
        
        <hr>
        <div class="dropdown">
            <button type="button" class="btn btn-light profile-btn w-100 d-flex align-items-center text-start dropdown-toggle shadow-sm" id="profileMenuButton" data-bs-toggle="dropdown" aria-expanded="false">
                <img src="img/userProfileicon.png" alt="User" width="32" height="32" class="rounded-circle me-2 bg-secondary">
                <div class="overflow-hidden">
                    <div class="text-truncate fw-bold" style="max-width: 150px;"><?= htmlspecialchars($_SESSION['full_name'] ?? $username ?? 'User') ?></div>
                    <div class="x-small text-muted" style="font-size: 0.7rem;"><?= strtoupper($user_role) ?></div>
                </div>
            </button>
            <ul class="dropdown-menu dropdown-menu-end w-100 shadow" aria-labelledby="profileMenuButton">
                <li><a class="dropdown-item d-flex align-items-center gap-2 py-2" href="2fa_setup.php"><i class="bi bi-shield-lock"></i> Security Settings</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger d-flex align-items-center gap-2" href="logout.php"><i class="bi bi-box-arrow-right"></i> Sign out</a></li>
            </ul>
        </div>
    </div>
</div>

<script>
    (function() {
        const htmlElement = document.documentElement;
        htmlElement.setAttribute('data-bs-theme', 'light');

        // Privacy Modal Logic
        document.addEventListener('DOMContentLoaded', function() {
            const showPrivacyModal = <?= json_encode($show_privacy_modal) ?>;
            if (showPrivacyModal) {
                // Ensure bootstrap is loaded
                if (typeof bootstrap !== 'undefined') {
                    initPrivacyModal();
                } else {
                    // Fallback if bootstrap is loaded later
                    let checkCount = 0;
                    const checkBootstrap = setInterval(() => {
                        checkCount++;
                        if (typeof bootstrap !== 'undefined') {
                            clearInterval(checkBootstrap);
                            initPrivacyModal();
                        } else if (checkCount > 100) { // Timeout after 5 seconds
                            clearInterval(checkBootstrap);
                            console.error('Bootstrap failed to load for Privacy Modal');
                        }
                    }, 50);
                }
            }

            function initPrivacyModal() {
                const modalEl = document.getElementById('privacyNoticeModal');
                if (!modalEl) return;
                
                const privacyModal = new bootstrap.Modal(modalEl);
                privacyModal.show();

                const consentCheckbox = document.getElementById('privacyConsent');
                const acknowledgeBtn = document.getElementById('btnAcknowledgePrivacy');

                consentCheckbox.addEventListener('change', function() {
                    acknowledgeBtn.disabled = !this.checked;
                });

                acknowledgeBtn.addEventListener('click', function() {
                    this.disabled = true;
                    this.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Processing...';
                    
                    fetch('ajax_data_privacy.php')
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                privacyModal.hide();
                            } else {
                                showSystemNotice(data.message, 'Update Failed', 'danger');
                                this.disabled = false;
                                this.innerHTML = 'Acknowledge & Continue';
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            showSystemNotice('An error occurred. Please try again.', 'System Error', 'danger');
                            this.disabled = false;
                            this.innerHTML = 'Acknowledge & Continue';
                        });
                });
            }
        });
    })();
</script>

<!-- Global System Notice Modal -->
<div class="modal fade" id="systemNoticeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 p-4 text-center">
            <div class="modal-body">
                <div class="display-1 text-primary mb-3" id="noticeIcon"><i class="bi bi-info-circle-fill"></i></div>
                <h3 class="fw-bold mb-1" id="noticeTitle">Notice</h3>
                <p class="text-muted mb-4" id="noticeMsg"></p>
                <button type="button" class="btn btn-primary w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>

<script>
    function showSystemNotice(msg, title = 'Notice', type = 'primary') {
        const modalEl = document.getElementById('systemNoticeModal');
        const titleEl = document.getElementById('noticeTitle');
        const msgEl = document.getElementById('noticeMsg');
        const iconEl = document.getElementById('noticeIcon');
        
        titleEl.innerText = title;
        msgEl.innerText = msg;
        
        // Reset and set theme color/icon
        iconEl.className = `display-1 mb-3 text-${type}`;
        if (type === 'danger') iconEl.innerHTML = '<i class="bi bi-exclamation-octagon-fill"></i>';
        else if (type === 'warning') iconEl.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i>';
        else if (type === 'success') iconEl.innerHTML = '<i class="bi bi-check-circle-fill"></i>';
        else iconEl.innerHTML = '<i class="bi bi-info-circle-fill"></i>';

        const modal = new bootstrap.Modal(modalEl);
        modal.show();
    }
</script>