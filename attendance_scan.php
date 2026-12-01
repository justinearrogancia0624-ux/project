<?php
session_start();
require_once __DIR__ . '/site_brand.php';
include 'config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$user_role = $_SESSION['role'] ?? 'staff';
if (!in_array($user_role, ['head', 'admin', 'superadmin'], true)) {
    header("Location: main.php");
    exit();
}

$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
$active_event = null;

if ($event_id > 0) {
    $res = $conn->query("SELECT * FROM events WHERE id = $event_id AND is_deleted = 0");
    $active_event = $res->fetch_assoc();
    if ($active_event && !can_access_event($conn, $active_event['target_organizations'])) {
        $active_event = null;
    }

    // Resolve target org names
    $target_names = [];
    if ($active_event && !empty($active_event['target_organizations'])) {
        $t_ids = $active_event['target_organizations'];
        $org_res = $conn->query("SELECT organization_name FROM organizations WHERE id IN ($t_ids)");
        while($o = $org_res->fetch_assoc()) $target_names[] = $o['organization_name'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scanner | <?= $active_event ? htmlspecialchars($active_event['event_name']) . ' | ' : '' ?><?= SITE_NAME ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="img/favicon-16x16.png">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <style>
        :root { 
            --phc-primary: #0d6efd; 
            --phc-bg: #f8fafc;
            --phc-card-bg: #ffffff;
            --phc-text: #1e293b;
        }
        body { background-color: var(--phc-bg); font-family: 'Inter', system-ui, -apple-system, sans-serif; color: var(--phc-text); }
        .scanner-ui { min-height: 100vh; display: flex; flex-direction: column; }
        
        .top-nav {
            background: #ffffff;
            border-bottom: 2px solid #e2e8f0;
            padding: 1.25rem 2rem;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }

        #reader { 
            width: 100%; 
            max-width: 500px;
            margin: 0 auto;
            border-radius: 28px; 
            overflow: hidden; 
            border: 8px solid white;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        
        #reader__scan_region { background: #000; }

        .card-custom {
            background: var(--phc-card-bg);
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }

        .nav-pills-custom .nav-link {
            color: #64748b;
            font-weight: 700;
            border-radius: 15px;
            padding: 1rem 1.5rem;
            transition: all 0.2s;
            border: 1px solid transparent;
            text-align: left;
            margin-bottom: 0.5rem;
        }
        .nav-pills-custom .nav-link:hover { background-color: #f1f5f9; }
        .nav-pills-custom .nav-link.active {
            background-color: var(--phc-primary);
            color: white;
            box-shadow: 0 10px 15px -3px rgba(13, 110, 253, 0.2);
        }

        .recent-item {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            margin-bottom: 0.75rem;
            transition: all 0.2s;
        }
        .recent-item:hover { border-color: var(--phc-primary); background: #f0f7ff; }

        .result-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(255, 255, 255, 0.98);
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 2000;
            animation: fadeIn 0.2s ease;
        }

        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        
        .status-icon { font-size: 6rem; margin-bottom: 1.5rem; }
        .text-success-custom { color: #10b981; }
        .text-warning-custom { color: #f59e0b; }

        .back-btn {
            font-weight: 700;
            border-radius: 50px;
            padding: 0.5rem 1.25rem;
            transition: all 0.2s;
        }

        /* Pulsating Scanner Badge */
        @keyframes pulse-blue {
            0% { box-shadow: 0 0 0 0 rgba(13, 110, 253, 0.4); }
            70% { box-shadow: 0 0 0 12px rgba(13, 110, 253, 0); }
            100% { box-shadow: 0 0 0 0 rgba(13, 110, 253, 0); }
        }
        .pulse-camera {
            animation: pulse-blue 2s infinite;
            background-color: var(--phc-primary) !important;
            color: white !important;
        }
        .cursor-pointer { cursor: pointer; }
    </style>
</head>
<body>
    <div class="scanner-ui">
        <nav class="top-nav d-flex align-items-center">
            <div class="d-flex align-items-center" style="width: 200px;">
                <a href="attendance_choice.php" class="btn btn-outline-secondary back-btn d-flex align-items-center gap-2">
                    <i class="bi bi-arrow-left"></i> <span>BACK</span>
                </a>
            </div>
            
            <div class="flex-grow-1 text-center">
                <?php if($active_event): ?>
                    <h3 class="mb-0 fw-black text-uppercase letter-spacing-1 d-flex align-items-center justify-content-center gap-2">
                        <?= htmlspecialchars($active_event['event_name']) ?>
                        <i class="bi bi-question-circle text-muted fs-6 cursor-pointer" data-bs-toggle="modal" data-bs-target="#eventInfoModal"></i>
                    </h3>
                    <div class="d-flex justify-content-center gap-2 mt-1">
                        <div class="badge bg-primary-subtle text-primary rounded-pill px-3">
                            <i class="bi bi-calendar3 me-1"></i> <?= date('F d, Y', strtotime($active_event['event_date'])) ?>
                        </div>
                        <div class="badge bg-light text-dark border rounded-pill px-3 text-uppercase">
                            <?= strtoupper($active_event['event_type']) ?>
                        </div>
                    </div>
                <?php else: ?>
                    <h3 class="mb-0 fw-bold">Attendance Recording</h3>
                <?php endif; ?>
            </div>

            <div style="width: 200px;" class="text-end">
            </div>
        </nav>

        <div class="container py-5 flex-grow-1">
            <?php if (!$active_event): ?>
                <div class="text-center py-5">
                    <div class="display-1 text-muted mb-4 opacity-25"><i class="bi bi-calendar-x"></i></div>
                    <h2 class="fw-bold">No Event Selected</h2>
                    <p class="text-muted fs-5">Please select an ongoing gathering from the menu to start.</p>
                    <a href="attendance_choice.php" class="btn btn-primary rounded-pill px-5 py-3 mt-4 fw-bold shadow">Go to Selection</a>
                </div>
            <?php else: ?>
                <div class="row justify-content-center g-4">
                    <!-- Left: Control Panel -->
                    <div class="col-lg-4">
                        <div class="card-custom p-4 h-100">
                            <h6 class="text-uppercase small fw-black text-muted mb-4 letter-spacing-1">Menu Options</h6>
                            <ul class="nav nav-pills nav-pills-custom flex-column" id="scanTabs" role="tablist">
                                <li class="nav-item">
                                    <button class="nav-link active w-100 d-flex align-items-center gap-3" id="scan-tab" data-bs-toggle="pill" data-bs-target="#scan-pane" type="button">
                                        <i class="bi bi-qr-code-scan fs-5"></i>
                                        <span>QR SCANNER</span>
                                    </button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link w-100 d-flex align-items-center gap-3" id="manual-tab" data-bs-toggle="pill" data-bs-target="#manual-pane" type="button">
                                        <i class="bi bi-search fs-5"></i>
                                        <span>MANUAL SEARCH</span>
                                    </button>
                                </li>
                                <li class="nav-item">
                                    <button class="nav-link w-100 d-flex align-items-center gap-3" id="guest-tab" data-bs-toggle="pill" data-bs-target="#guest-pane" type="button">
                                        <i class="bi bi-person-plus fs-5"></i>
                                        <span>GUEST ENTRY</span>
                                    </button>
                                </li>
                            </ul>

                            <hr class="my-4 opacity-10">

                            <div>
                                <h6 class="text-uppercase small fw-black text-muted mb-3 letter-spacing-1">Recent Check-ins</h6>
                                <div id="recentCheckins">
                                    <!-- Dynamic content -->
                                </div>
                                <a href="attendance_list.php?event_id=<?= $event_id ?>" class="btn btn-link text-primary text-decoration-none fw-bold small mt-3 w-100 text-center">
                                    View Full Attendance List <i class="bi bi-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Dynamic Area -->
                    <div class="col-lg-7">
                        <div class="tab-content" id="scanTabsContent">
                            <!-- Scanner Tab -->
                            <div class="tab-pane fade show active" id="scan-pane" role="tabpanel">
                                <div class="text-center">
                                    <div id="reader"></div>
                                    <div class="mt-4 p-3 bg-white rounded-4 border shadow-sm d-inline-block">
                                        <div class="d-flex align-items-center gap-3 text-start">
                                            <div class="pulse-camera rounded-circle d-flex align-items-center justify-content-center shadow-sm" style="width: 48px; height: 48px;">
                                                <i class="bi bi-camera-fill fs-4"></i>
                                            </div>
                                            <div>
                                                <div class="fw-black lh-1 text-uppercase small" style="letter-spacing: 0.5px;">Scanner Active</div>
                                                <small class="text-muted">Align Member QR ID inside the frame</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Manual Tab -->
                            <div class="tab-pane fade" id="manual-pane" role="tabpanel">
                                <div class="card-custom p-4">
                                    <h4 class="fw-bold mb-4">Manual Member Lookup</h4>
                                    <div class="input-group mb-4 bg-light rounded-pill overflow-hidden border p-1">
                                        <span class="input-group-text bg-transparent border-0 ps-3 text-muted"><i class="bi bi-search"></i></span>
                                        <input type="text" class="form-control bg-transparent border-0 py-2 fw-bold" id="memberSearch" placeholder="Enter member name to find...">
                                    </div>
                                    <div id="searchResults" class="list-group list-group-flush rounded-4 overflow-hidden">
                                        <!-- Search Results -->
                                    </div>
                                </div>
                            </div>

                            <!-- Guest Tab -->
                            <div class="tab-pane fade" id="guest-pane" role="tabpanel">
                                <div class="card-custom p-4">
                                    <h4 class="fw-bold mb-4">New Guest Registration</h4>
                                    <form id="guestForm" class="row g-3">
                                        <input type="hidden" name="event_id" value="<?= $event_id ?>">
                                        <div class="col-12">
                                            <label class="form-label text-muted small fw-bold">FULL NAME</label>
                                            <input type="text" class="form-control bg-light border-0 rounded-3 py-3 fw-bold text-uppercase" name="guest_name" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label text-muted small fw-bold">CONTACT NUMBER</label>
                                            <input type="text" class="form-control bg-light border-0 rounded-3 py-3 fw-bold" name="guest_contact">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label text-muted small fw-bold">PUROK / ADDRESS</label>
                                            <input type="text" class="form-control bg-light border-0 rounded-3 py-3 fw-bold text-uppercase" name="guest_address">
                                        </div>
                                        <div class="col-12 pt-3">
                                            <button type="submit" class="btn btn-primary w-100 py-3 rounded-pill fw-bold shadow-lg">
                                                Record Guest Attendance <i class="bi bi-check2-circle ms-2"></i>
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Event Info Modal -->
    <div class="modal fade" id="eventInfoModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header bg-light border-0 py-3">
                    <h5 class="modal-title fw-black text-uppercase small"><i class="bi bi-info-circle-fill me-2 text-primary"></i> Event Details & Targets</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <?php if($active_event): ?>
                <div class="modal-body p-4">
                    <div class="mb-4">
                        <label class="small fw-black text-muted text-uppercase mb-1" style="letter-spacing: 1px;">Gathering Title</label>
                        <h4 class="fw-bold"><?= htmlspecialchars($active_event['event_name']) ?></h4>
                    </div>

                    <div class="mb-4">
                        <label class="small fw-black text-muted text-uppercase mb-1" style="letter-spacing: 1px;">Target Groups</label>
                        <?php if (empty($target_names)): ?>
                            <div class="alert alert-info border-0 rounded-4 shadow-sm mb-0">
                                <i class="bi bi-globe me-2"></i> This is a <strong>General Parish Gathering</strong>. Open to all members.
                            </div>
                        <?php else: ?>
                            <ul class="list-group list-group-flush border rounded-4 overflow-hidden shadow-sm">
                                <?php foreach ($target_names as $name): ?>
                                    <li class="list-group-item py-3 fw-bold text-uppercase small">
                                        <i class="bi bi-check-circle-fill text-success me-2"></i> <?= htmlspecialchars($name) ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>

                    <div class="row g-3">
                        <div class="col-6">
                            <label class="small fw-black text-muted text-uppercase mb-1">Time</label>
                            <div class="fw-bold small"><?= date('h:i A', strtotime($active_event['start_time'])) ?> - <?= date('h:i A', strtotime($active_event['end_time'])) ?></div>
                        </div>
                        <div class="col-6">
                            <label class="small fw-black text-muted text-uppercase mb-1">Location</label>
                            <div class="fw-bold small"><?= htmlspecialchars($active_event['location'] ?: 'N/A') ?></div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-primary rounded-pill px-4 fw-bold" data-bs-dismiss="modal">Got it</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Feedback Overlay -->
    <div id="statusOverlay" class="result-overlay">
        <div class="status-icon" id="statusIcon"></div>
        <h1 class="fw-black mb-1" id="statusTitle"></h1>
        <p class="fs-4 text-muted mb-0" id="statusMsg"></p>
    </div>

    <!-- Attendance Confirmation Modal -->
    <div class="modal fade" id="attendanceConfirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
                <div class="modal-body">
                    <div class="display-1 text-primary mb-3"><i class="bi bi-question-circle-fill"></i></div>
                    <h3 class="fw-bold mb-1">Confirm Attendance?</h3>
                    <p class="text-muted mb-4" id="confirmText">Are you sure you want to record attendance for this person?</p>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light w-100 rounded-pill py-2 fw-bold" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" id="confirmAttendanceBtn" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm">Confirm</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script src="js/html5-qrcode.min.js"></script>
    <script>
        const eventId = <?= $event_id ?>;
        const overlay = document.getElementById('statusOverlay');
        const statusIcon = document.getElementById('statusIcon');
        const statusTitle = document.getElementById('statusTitle');
        const statusMsg = document.getElementById('statusMsg');
        let html5QrCode;

        function showStatus(type, title, msg) {
            overlay.style.display = 'flex';
            statusTitle.innerText = title;
            statusMsg.innerText = msg;

            if (type === 'success') {
                statusIcon.innerHTML = '<i class="bi bi-check-circle-fill text-success-custom"></i>';
                statusTitle.className = 'fw-black mb-1 text-success-custom';
            } else {
                statusIcon.innerHTML = '<i class="bi bi-exclamation-triangle-fill text-warning-custom"></i>';
                statusTitle.className = 'fw-black mb-1 text-warning-custom';
            }

            setTimeout(() => {
                overlay.style.display = 'none';
                if (html5QrCode && html5QrCode.getState() === 3) { // 3 = PAUSED
                    html5QrCode.resume();
                }
            }, 2500);
        }

        if (eventId > 0) {
            // QR Scanner
            html5QrCode = new Html5Qrcode("reader");
            const config = { 
                fps: 15, 
                qrbox: (w, h) => {
                    const size = Math.min(w, h) * 0.7;
                    return { width: size, height: size };
                },
                aspectRatio: 1.0
            };

            html5QrCode.start({ facingMode: "environment" }, config, (decodedText) => {
                html5QrCode.pause();
                processCheckIn(decodedText);
            }).catch(err => console.error("Scanner start error:", err));

            // Tab aware scanner logic
            const scanTabBtn = document.getElementById('scan-tab');
            const manualTabBtn = document.getElementById('manual-tab');
            const guestTabBtn = document.getElementById('guest-tab');

            scanTabBtn.addEventListener('shown.bs.tab', () => {
                if (html5QrCode.getState() === 3) html5QrCode.resume();
            });

            [manualTabBtn, guestTabBtn].forEach(btn => {
                btn.addEventListener('shown.bs.tab', () => {
                    if (html5QrCode.getState() === 2) html5QrCode.pause();
                });
            });

            function processCheckIn(memberId) {
                fetch('ajax_attendance.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=checkin&event_id=${eventId}&member_id=${memberId}`
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        showStatus('success', data.name, data.message);
                        loadRecentCheckins();
                    } else {
                        showStatus('error', 'NOTICE', data.message);
                    }
                });
            }

            function confirmCheckIn(memberId, name) {
                document.getElementById('confirmText').innerText = `Are you sure you want to record attendance for ${name}?`;
                const modal = new bootstrap.Modal(document.getElementById('attendanceConfirmModal'));
                const btn = document.getElementById('confirmAttendanceBtn');
                
                // Remove old listeners
                const newBtn = btn.cloneNode(true);
                btn.parentNode.replaceChild(newBtn, btn);
                
                newBtn.addEventListener('click', () => {
                    processCheckIn(memberId);
                    modal.hide();
                });
                
                modal.show();
            }

            // Manual Search
            const searchInput = document.getElementById('memberSearch');
            const resultsDiv = document.getElementById('searchResults');

            searchInput.addEventListener('input', () => {
                const q = searchInput.value;
                if (q.length < 2) {
                    resultsDiv.innerHTML = '';
                    return;
                }

                fetch(`ajax_attendance.php?action=search&q=${encodeURIComponent(q)}`)
                    .then(r => r.json())
                    .then(data => {
                        resultsDiv.innerHTML = data.map(m => `
                            <button type="button" class="list-group-item list-group-item-action d-flex align-items-center justify-content-between py-3 border-bottom" onclick="confirmCheckIn(${m.id}, '${m.first_name} ${m.last_name}')">
                                <div>
                                    <div class="fw-bold text-dark">${m.last_name}, ${m.first_name}</div>
                                    <div class="small text-muted text-uppercase" style="font-size: 0.7rem;">${m.primary_org}</div>
                                </div>
                                <i class="bi bi-plus-circle-fill text-primary fs-5"></i>
                            </button>
                        `).join('');
                    });
            });

            // Guest Entry
            document.getElementById('guestForm').addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(this);
                const guestName = formData.get('guest_name');
                
                document.getElementById('confirmText').innerText = `Are you sure you want to record attendance for Guest: ${guestName}?`;
                const modal = new bootstrap.Modal(document.getElementById('attendanceConfirmModal'));
                const btn = document.getElementById('confirmAttendanceBtn');
                
                // Remove old listeners
                const newBtn = btn.cloneNode(true);
                btn.parentNode.replaceChild(newBtn, btn);
                
                newBtn.addEventListener('click', () => {
                    formData.append('action', 'guest_checkin');
                    fetch('ajax_attendance.php', { method: 'POST', body: new URLSearchParams(formData) })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            showStatus('success', data.name, data.message);
                            document.getElementById('guestForm').reset();
                            loadRecentCheckins();
                        } else {
                            showStatus('error', 'NOTICE', data.message);
                        }
                    });
                    modal.hide();
                });
                
                modal.show();
            });

            function loadRecentCheckins() {
                fetch(`ajax_attendance.php?action=recent&event_id=${eventId}`)
                    .then(r => r.json())
                    .then(data => {
                        document.getElementById('recentCheckins').innerHTML = data.map(c => `
                            <div class="recent-item p-3 d-flex justify-content-between align-items-center shadow-sm">
                                <div>
                                    <div class="fw-bold small text-dark">${c.display_name}</div>
                                    <div class="x-small text-muted" style="font-size: 0.7rem;">${c.check_in_time}</div>
                                </div>
                                <span class="badge rounded-pill bg-primary bg-opacity-10 text-primary border border-primary border-opacity-10" style="font-size: 0.6rem;">${c.type}</span>
                            </div>
                        `).join('');
                    });
            }

            loadRecentCheckins();
            setInterval(loadRecentCheckins, 30000);
        }
    </script>
</body>
</html>
