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

// Fetch ongoing and upcoming events
$now = date('Y-m-d H:i:s');
$active_events = [];
$res = $conn->query("SELECT id, event_name, event_date, start_time, end_date, end_time, event_type, location, target_organizations FROM events
                    WHERE is_deleted = 0 
                    ORDER BY event_date ASC, start_time ASC");
while ($row = $res->fetch_assoc()) {
    if (!can_access_event($conn, $row['target_organizations'])) {
        continue;
    }

    $end = ($row['end_date'] ?: $row['event_date']) . ' ' . ($row['end_time'] ?: '23:59:59');
    $start = $row['event_date'] . ' ' . ($row['start_time'] ?: '00:00:00');
    
    if ($now <= $end) {
        $row['is_ongoing'] = ($now >= $start);
        $active_events[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance & Events | <?= SITE_NAME ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="img/favicon-16x16.png">
    <link rel="stylesheet" href="css/bootstrap.min.css">
    <link rel="stylesheet" href="css/bootstrap-icons.min.css">
    <style>
        :root { --phc-primary: #0d6efd; --phc-secondary: #6c757d; }
        body { background-color: #f8fafc; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        .app-shell { display: flex; min-height: 100vh; }
        .app-main { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .choice-card { 
            border: none; 
            border-radius: 24px; 
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); 
            cursor: pointer;
            overflow: hidden;
            height: 100%;
            background: white;
        }
        .choice-card:hover { 
            transform: translateY(-12px); 
            box-shadow: 0 20px 40px rgba(0,0,0,0.1) !important;
        }
        .icon-circle {
            width: 80px;
            height: 80px;
            border-radius: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
        }
        .choice-card:hover .icon-circle {
            transform: scale(1.1) rotate(5deg);
        }
        .step-container { display: none; }
        .step-active { display: block; animation: fadeIn 0.4s ease-out; }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .event-item {
            transition: all 0.2s;
            border-radius: 15px;
            border: 1px solid transparent;
        }
        .event-item:hover {
            background-color: #f1f5f9;
            border-color: #cbd5e1;
            transform: translateX(5px);
        }
    </style>
</head>
<body>
    <div class="app-shell">
        <?php include 'sidebar.php'; ?>
        
        <main class="app-main">
            <header class="p-3 border-bottom shadow-sm bg-white sticky-top d-flex justify-content-between align-items-center">
                <button class="btn btn-outline-secondary d-flex align-items-center gap-2" id="sidebarToggle" type="button">
                    <i class="bi bi-list"></i> Menu
                </button>
                <div id="headerActions"></div>
            </header>

            <div class="p-4 container flex-grow-1 d-flex flex-column justify-content-center">
                
                <!-- Step 1: Manage vs Record -->
                <div id="step1" class="step-container step-active">
                    <div class="text-center mb-5">
                        <h1 class="fw-bold display-5">What would you like to do?</h1>
                        <p class="text-muted fs-5">Select an action to manage church events or start checking in members.</p>
                    </div>

                    <div class="row g-4 justify-content-center">
                        <div class="col-md-5">
                            <div class="card choice-card shadow-sm text-center p-5" onclick="window.location.href='events.php'">
                                <div class="d-flex justify-content-center">
                                    <div class="icon-circle bg-primary bg-opacity-10 text-primary">
                                        <i class="bi bi-calendar-check-fill"></i>
                                    </div>
                                </div>
                                <h2 class="fw-bold">Manage Events</h2>
                                <p class="text-muted">Create new gatherings, update schedules, and view attendance reports.</p>
                                <div class="mt-4">
                                    <span class="btn btn-primary rounded-pill px-5 py-2 fw-bold shadow-sm">Manage <i class="bi bi-gear-fill ms-2"></i></span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="card choice-card shadow-sm text-center p-5" onclick="showStep(2)">
                                <div class="d-flex justify-content-center">
                                    <div class="icon-circle bg-success bg-opacity-10 text-success">
                                        <i class="bi bi-qr-code-scan"></i>
                                    </div>
                                </div>
                                <h2 class="fw-bold">Record Attendance</h2>
                                <p class="text-muted">Open the scanner to record member attendance for ongoing gatherings.</p>
                                <div class="mt-4">
                                    <span class="btn btn-success rounded-pill px-5 py-2 fw-bold shadow-sm">Record <i class="bi bi-arrow-right ms-2"></i></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Choose Event -->
                <div id="step2" class="step-container">
                    <div class="text-center mb-5">
                        <button class="btn btn-link text-decoration-none text-muted mb-3" onclick="showStep(1)">
                            <i class="bi bi-arrow-left"></i> Go Back
                        </button>
                        <h1 class="fw-bold display-5">Select Event</h1>
                        <p class="text-muted fs-5">Showing all ongoing and upcoming gatherings.</p>
                    </div>

                    <div class="row justify-content-center">
                        <div class="col-lg-6">
                            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                                <div class="list-group list-group-flush">
                                    <?php if (empty($active_events)): ?>
                                        <div class="text-center py-5">
                                            <i class="bi bi-calendar-x display-4 text-muted opacity-25"></i>
                                            <p class="mt-3 text-muted">No active or upcoming events found.</p>
                                            <a href="events.php" class="btn btn-primary rounded-pill px-4">Create One Now</a>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($active_events as $ev): ?>
                                            <a href="attendance_scan.php?event_id=<?= $ev['id'] ?>" class="list-group-item list-group-item-action p-3 event-item">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <div class="fw-bold text-uppercase text-dark"><?= htmlspecialchars($ev['event_name']) ?></div>
                                                        <div class="small text-muted">
                                                            <i class="bi bi-calendar3 me-1"></i> <?= date('M d, Y', strtotime($ev['event_date'])) ?>
                                                            <?php if($ev['location']): ?> | <i class="bi bi-geo-alt me-1"></i> <?= htmlspecialchars($ev['location']) ?><?php endif; ?>
                                                        </div>
                                                        <div class="mt-1">
                                                            <span class="badge bg-light text-dark border small text-uppercase" style="font-size: 0.65rem;"><?= $ev['event_type'] ?></span>
                                                        </div>
                                                    </div>
                                                    <div class="text-end">
                                                        <?php if ($ev['is_ongoing']): ?>
                                                            <span class="badge bg-success rounded-pill px-3 shadow-sm">ONGOING</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-info text-dark rounded-pill px-3 shadow-sm">UPCOMING</span>
                                                        <?php endif; ?>
                                                        <div class="mt-2 text-primary small fw-bold">Select <i class="bi bi-chevron-right"></i></div>
                                                    </div>
                                                </div>
                                            </a>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <script src="js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.querySelector('.app-shell').classList.toggle('sidebar-hidden');
        });

        function showStep(step) {
            document.querySelectorAll('.step-container').forEach(el => el.classList.remove('step-active'));
            document.getElementById('step' + step).classList.add('step-active');
            
            const headerActions = document.getElementById('headerActions');
            if (step === 2) {
                headerActions.innerHTML = `<button class="btn btn-outline-secondary rounded-pill px-4" onclick="showStep(1)"><i class="bi bi-arrow-left me-2"></i> Back</button>`;
            } else {
                headerActions.innerHTML = '';
            }
        }
    </script>
</body>
</html>
