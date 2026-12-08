<?php
session_start();
require_once 'config/db.php';

$errorMsg = '';
$successMsg = '';

// 1. Handle Role-Based Login (FR-01)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_btn'])) {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($pass, $user['password_hash'])) {
        $_SESSION['user_id']   = $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role']      = $user['role'];
        $_SESSION['area']      = $user['area'];
        header("Location: staff_portal.php");
        exit;
    } else {
        $errorMsg = "Invalid email or password.";
    }
}

$role = $_SESSION['role'] ?? null;
$userId = $_SESSION['user_id'] ?? null;

// 2. Admin Actions (FR-02, FR-05, FR-07, FR-08)
if ($role === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Assign Volunteer to SOS (FR-05)
    if (isset($_POST['assign_volunteer'])) {
        $reportId    = (int)$_POST['report_id'];
        $volunteerId = (int)$_POST['volunteer_id'];
        $remarks     = trim($_POST['remarks'] ?? 'Dispatched by DRRO Control Room.');

        $stmt = $pdo->prepare("
            INSERT INTO rescue_assignments (report_id, volunteer_id, assigned_by, remarks)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE volunteer_id = VALUES(volunteer_id), assigned_by = VALUES(assigned_by), remarks = VALUES(remarks)
        ");
        $stmt->execute([$reportId, $volunteerId, $userId, $remarks]);

        $pdo->prepare("UPDATE sos_reports SET status = 'Assigned' WHERE report_id = ?")->execute([$reportId]);
        $successMsg = "Volunteer assigned to SOS #$reportId.";
    }

    // Publish New Disaster Alert (FR-02)
    if (isset($_POST['create_alert'])) {
        $stmt = $pdo->prepare("
            INSERT INTO disaster_alerts (title, disaster_type, severity, affected_area, description, status, created_by)
            VALUES (?, ?, ?, ?, ?, 'Active', ?)
        ");
        $stmt->execute([
            trim($_POST['title']),
            $_POST['disaster_type'],
            $_POST['severity'],
            trim($_POST['affected_area']),
            trim($_POST['description']),
            $userId
        ]);
        $successMsg = "New disaster alert published live to Public Portal.";
    }

    // Toggle Alert Status (FR-02)
    if (isset($_POST['toggle_alert'])) {
        $alertId = (int)$_POST['alert_id'];
        $newStatus = $_POST['new_status'];
        $pdo->prepare("UPDATE disaster_alerts SET status = ? WHERE alert_id = ?")->execute([$newStatus, $alertId]);
        $successMsg = "Alert #$alertId marked as $newStatus.";
    }

    // Update Shelter Occupancy (FR-07)
    if (isset($_POST['update_shelter'])) {
        $shelterId = (int)$_POST['shelter_id'];
        $occupancy = max(0, (int)$_POST['current_occupancy']);
        $stStatus  = $_POST['status'];
        $pdo->prepare("UPDATE shelters SET current_occupancy = ?, status = ? WHERE shelter_id = ?")
            ->execute([$occupancy, $stStatus, $shelterId]);
        $successMsg = "Shelter #$shelterId occupancy updated.";
    }

    // Update Relief Inventory Stock (FR-08)
    if (isset($_POST['update_stock'])) {
        $itemId   = (int)$_POST['item_id'];
        $quantity = max(0, (int)$_POST['quantity']);
        $pdo->prepare("UPDATE relief_inventory SET quantity = ? WHERE item_id = ?")->execute([$quantity, $itemId]);
        $successMsg = "Relief inventory item #$itemId updated.";
    }
}

// 3. Volunteer Action: Update Rescue Mission Status (FR-06)
if ($role === 'volunteer' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_mission'])) {
    $reportId = (int)$_POST['report_id'];
    $status   = $_POST['status'];
    $remarks  = trim($_POST['remarks'] ?? '');

    $pdo->prepare("UPDATE sos_reports SET status = ? WHERE report_id = ?")->execute([$status, $reportId]);
    $completedAt = ($status === 'Rescued') ? date('Y-m-d H:i:s') : null;
    $pdo->prepare("UPDATE rescue_assignments SET remarks = ?, completed_at = ? WHERE report_id = ? AND volunteer_id = ?")
        ->execute([$remarks, $completedAt, $reportId, $userId]);
    $successMsg = "Mission SOS #$reportId updated to $status.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff & Control Room Portal — DRRO Chattogram</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/glass.css">
    <style>
        html, body { overflow-y: auto; height: auto; min-height: 100vh; }
        body {
            background: linear-gradient(135deg, rgba(8,15,32,0.82), rgba(15,28,56,0.78)),
                        url('https://images.unsplash.com/photo-1527482797697-8795b05a13fe?auto=format&fit=crop&w=1920&q=80') center/cover fixed;
            padding-top: 90px;
            padding-bottom: 40px;
        }
        .nav-tabs .nav-link { color: rgba(255,255,255,0.75); border: none; border-radius: 12px; }
        .nav-tabs .nav-link.active { background: rgba(56,189,248,0.28); color: #fff; font-weight: 700; }
    </style>
</head>
<body>

    <nav class="glass-navbar d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-info text-dark rounded-pill">DRRO STAFF</span>
            <strong>Control Room & Rescue Dispatch</strong>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="index.php" class="btn btn-sm btn-outline-light rounded-pill"><i class="bi bi-arrow-left"></i> Public Portal</a>
            <?php if ($role): ?>
                <a href="logout.php" class="btn btn-sm btn-danger rounded-pill">Logout</a>
            <?php endif; ?>
        </div>
    </nav>

    <div class="container">
        <?php if ($errorMsg): ?>
            <div class="alert alert-danger rounded-4"><?= htmlspecialchars($errorMsg) ?></div>
        <?php endif; ?>
        <?php if ($successMsg): ?>
            <div class="alert alert-success rounded-4"><?= htmlspecialchars($successMsg) ?></div>
        <?php endif; ?>

        <?php if (!$role): ?>
            <!-- LOGIN SCREEN -->
            <div class="row justify-content-center mt-4">
                <div class="col-md-5">
                    <div class="glass-panel">
                        <h3 class="fw-bold mb-1 text-center"><i class="bi bi-shield-lock text-info me-2"></i>Staff Sign In</h3>
                        <p class="small text-white-50 text-center mb-4">DRRO Control Room Officers & Rescue Volunteers</p>

                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Email Address</label>
                                <input type="email" id="loginEmail" name="email" class="form-control glass-input" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Password</label>
                                <input type="password" id="loginPass" name="password" class="form-control glass-input" required>
                            </div>
                            <button type="submit" name="login_btn" class="btn btn-info w-100 fw-bold rounded-pill py-2 mb-3">Sign In</button>
                        </form>

                        <div class="border-top border-secondary pt-3 text-center">
                            <div class="small text-white-50 mb-2">Quick 1-Click Demo Credentials (Password: <code>password</code>):</div>
                            <div class="d-flex gap-2 justify-content-center">
                                <button type="button" class="btn btn-sm btn-outline-warning rounded-pill"
                                    onclick="fillLogin('admin@drro.gov.bd')">Fill Admin</button>
                                <button type="button" class="btn btn-sm btn-outline-success rounded-pill"
                                    onclick="fillLogin('tariq.vol@rescue.org')">Fill Volunteer</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <script>
                function fillLogin(email) {
                    document.getElementById('loginEmail').value = email;
                    document.getElementById('loginPass').value = 'password';
                }
            </script>

        <?php elseif ($role === 'admin'): ?>
            <?php
            $sosList = $pdo->query("
                SELECT s.*, u.full_name AS citizen_name, u.phone AS citizen_phone,
                       v.full_name AS volunteer_name, ra.volunteer_id, ra.remarks
                FROM sos_reports s
                JOIN users u ON s.citizen_id = u.user_id
                LEFT JOIN rescue_assignments ra ON s.report_id = ra.report_id
                LEFT JOIN users v ON ra.volunteer_id = v.user_id
                ORDER BY FIELD(s.status, 'Pending', 'Assigned', 'In Progress', 'Rescued'), s.report_id DESC
            ")->fetchAll();
            $volunteers = $pdo->query("SELECT user_id, full_name, area FROM users WHERE role = 'volunteer'")->fetchAll();
            $allAlerts  = $pdo->query("SELECT * FROM disaster_alerts ORDER BY alert_id DESC")->fetchAll();
            $allShelters= $pdo->query("SELECT * FROM shelters ORDER BY shelter_id ASC")->fetchAll();
            $inventory  = $pdo->query("
                SELECT ri.*, sh.shelter_name
                FROM relief_inventory ri
                JOIN shelters sh ON ri.shelter_id = sh.shelter_id
                ORDER BY ri.item_id ASC
            ")->fetchAll();

            $pendingCount = count(array_filter($sosList, fn($r) => $r['status'] === 'Pending'));
            $peopleTrapped = array_sum(array_map(fn($r) => $r['status'] !== 'Rescued' ? $r['people_affected'] : 0, $sosList));
            $freeBedsTotal = array_sum(array_map(fn($s) => max(0, $s['total_capacity'] - $s['current_occupancy']), $allShelters));
            ?>

            <!-- ADMIN CONTROL ROOM -->
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    <h2 class="fw-bold mb-0">DRRO Control Room — <?= htmlspecialchars($_SESSION['full_name']) ?></h2>
                    <small class="text-white-50">Zone: <?= htmlspecialchars($_SESSION['area']) ?></small>
                </div>
                <button class="btn btn-sm btn-outline-light rounded-pill" onclick="window.print()">
                    <i class="bi bi-printer"></i> Print Situation Report
                </button>
            </div>

            <!-- 4 KPI Cards -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3"><div class="glass-card p-3"><small class="text-white-50">Active Warnings</small><h3 class="fw-bold text-warning mb-0"><?= count(array_filter($allAlerts, fn($a) => $a['status'] === 'Active')) ?></h3></div></div>
                <div class="col-6 col-md-3"><div class="glass-card p-3"><small class="text-white-50">Pending SOS</small><h3 class="fw-bold text-danger mb-0"><?= $pendingCount ?></h3></div></div>
                <div class="col-6 col-md-3"><div class="glass-card p-3"><small class="text-white-50">People Needing Rescue</small><h3 class="fw-bold text-info mb-0"><?= $peopleTrapped ?></h3></div></div>
                <div class="col-6 col-md-3"><div class="glass-card p-3"><small class="text-white-50">Open Shelter Beds</small><h3 class="fw-bold text-success mb-0"><?= $freeBedsTotal ?></h3></div></div>
            </div>

            <div class="glass-panel">
                <ul class="nav nav-tabs mb-4 gap-2" role="tablist">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-sos">1. SOS Triage & Dispatch</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-alerts">2. Disaster Alerts</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-shelters">3. Shelter Capacity</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-stock">4. Relief Inventory</button></li>
                </ul>

                <div class="tab-content">
                    <!-- TAB 1: SOS DISPATCH -->
                    <div class="tab-pane fade show active" id="tab-sos">
                        <div class="table-responsive">
                            <table class="table table-dark table-hover align-middle mb-0" style="--bs-table-bg: transparent;">
                                <thead>
                                    <tr>
                                        <th>ID</th><th>Hazard & Location</th><th>People</th><th>Urgency</th><th>Status</th><th>Assign Volunteer</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sosList as $sos): ?>
                                    <tr>
                                        <td><strong>#<?= $sos['report_id'] ?></strong></td>
                                        <td>
                                            <span class="badge bg-info text-dark"><?= htmlspecialchars($sos['disaster_type']) ?></span>
                                            <strong><?= htmlspecialchars($sos['location_details']) ?></strong>
                                            <div class="small text-white-50"><?= htmlspecialchars($sos['description'] ?? '') ?></div>
                                        </td>
                                        <td><?= (int)$sos['people_affected'] ?></td>
                                        <td><span class="badge bg-<?= $sos['urgency'] === 'Critical' ? 'danger' : 'warning text-dark' ?>"><?= $sos['urgency'] ?></span></td>
                                        <td><span class="badge bg-secondary"><?= $sos['status'] ?></span></td>
                                        <td>
                                            <form method="POST" class="d-flex gap-1">
                                                <input type="hidden" name="report_id" value="<?= $sos['report_id'] ?>">
                                                <select name="volunteer_id" class="form-select form-select-sm glass-select" required>
                                                    <option value="">Select Volunteer...</option>
                                                    <?php foreach ($volunteers as $v): ?>
                                                        <option value="<?= $v['user_id'] ?>" <?= ($sos['volunteer_id'] == $v['user_id']) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($v['full_name']) ?> (<?= htmlspecialchars($v['area']) ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" name="assign_volunteer" class="btn btn-sm btn-info fw-bold">Assign</button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- TAB 2: DISASTER ALERTS -->
                    <div class="tab-pane fade" id="tab-alerts">
                        <form method="POST" class="row g-2 mb-4 glass-card p-3">
                            <div class="col-md-3"><input type="text" name="title" class="form-control form-control-sm glass-input" placeholder="Alert Headline" required></div>
                            <div class="col-md-2">
                                <select name="disaster_type" class="form-select form-select-sm glass-select">
                                    <option>Cyclone</option><option>Flood</option><option>Landslide</option><option>Fire</option><option>Storm Surge</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select name="severity" class="form-select form-select-sm glass-select">
                                    <option>Critical</option><option>High</option><option>Moderate</option><option>Low</option>
                                </select>
                            </div>
                            <div class="col-md-2"><input type="text" name="affected_area" class="form-control form-control-sm glass-input" placeholder="Affected Area" required></div>
                            <div class="col-md-3 d-flex gap-1">
                                <input type="text" name="description" class="form-control form-control-sm glass-input" placeholder="Safety instructions..." required>
                                <button type="submit" name="create_alert" class="btn btn-sm btn-danger fw-bold">Publish</button>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-dark align-middle mb-0" style="--bs-table-bg: transparent;">
                                <thead><tr><th>Title</th><th>Type</th><th>Severity</th><th>Area</th><th>Status</th><th>Action</th></tr></thead>
                                <tbody>
                                    <?php foreach ($allAlerts as $al): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($al['title']) ?></strong></td>
                                        <td><?= $al['disaster_type'] ?></td>
                                        <td><span class="badge bg-danger"><?= $al['severity'] ?></span></td>
                                        <td><?= htmlspecialchars($al['affected_area']) ?></td>
                                        <td><span class="badge bg-<?= $al['status'] === 'Active' ? 'success' : 'secondary' ?>"><?= $al['status'] ?></span></td>
                                        <td>
                                            <form method="POST">
                                                <input type="hidden" name="alert_id" value="<?= $al['alert_id'] ?>">
                                                <input type="hidden" name="new_status" value="<?= $al['status'] === 'Active' ? 'Resolved' : 'Active' ?>">
                                                <button type="submit" name="toggle_alert" class="btn btn-sm btn-outline-light">
                                                    Mark <?= $al['status'] === 'Active' ? 'Resolved' : 'Active' ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- TAB 3: SHELTERS -->
                    <div class="tab-pane fade" id="tab-shelters">
                        <div class="table-responsive">
                            <table class="table table-dark align-middle mb-0" style="--bs-table-bg: transparent;">
                                <thead><tr><th>Shelter Name</th><th>Location</th><th>Capacity</th><th>Current Occupancy & Status</th></tr></thead>
                                <tbody>
                                    <?php foreach ($allShelters as $sh): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($sh['shelter_name']) ?></strong></td>
                                        <td><?= htmlspecialchars($sh['location']) ?></td>
                                        <td><?= (int)$sh['total_capacity'] ?> Beds</td>
                                        <td>
                                            <form method="POST" class="d-flex gap-2 align-items-center">
                                                <input type="hidden" name="shelter_id" value="<?= $sh['shelter_id'] ?>">
                                                <input type="number" name="current_occupancy" class="form-control form-control-sm glass-input" style="width:100px;" value="<?= (int)$sh['current_occupancy'] ?>">
                                                <select name="status" class="form-select form-select-sm glass-select" style="width:110px;">
                                                    <option <?= $sh['status'] === 'Open' ? 'selected' : '' ?>>Open</option>
                                                    <option <?= $sh['status'] === 'Full' ? 'selected' : '' ?>>Full</option>
                                                    <option <?= $sh['status'] === 'Closed' ? 'selected' : '' ?>>Closed</option>
                                                </select>
                                                <button type="submit" name="update_shelter" class="btn btn-sm btn-success">Save</button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- TAB 4: RELIEF INVENTORY -->
                    <div class="tab-pane fade" id="tab-stock">
                        <div class="table-responsive">
                            <table class="table table-dark align-middle mb-0" style="--bs-table-bg: transparent;">
                                <thead><tr><th>Shelter Center</th><th>Relief Item</th><th>Unit</th><th>Available Quantity</th></tr></thead>
                                <tbody>
                                    <?php foreach ($inventory as $item): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($item['shelter_name']) ?></td>
                                        <td><strong><?= htmlspecialchars($item['item_name']) ?></strong></td>
                                        <td><?= htmlspecialchars($item['unit']) ?></td>
                                        <td>
                                            <form method="POST" class="d-flex gap-2 align-items-center">
                                                <input type="hidden" name="item_id" value="<?= $item['item_id'] ?>">
                                                <input type="number" name="quantity" class="form-control form-control-sm glass-input" style="width:110px;" value="<?= (int)$item['quantity'] ?>">
                                                <button type="submit" name="update_stock" class="btn btn-sm btn-info fw-bold">Update</button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

        <?php elseif ($role === 'volunteer'): ?>
            <?php
            $myMissions = $pdo->prepare("
                SELECT ra.*, s.disaster_type, s.location_details, s.people_affected, s.urgency, s.status, s.description,
                       u.full_name AS citizen_name, u.phone AS citizen_phone
                FROM rescue_assignments ra
                JOIN sos_reports s ON ra.report_id = s.report_id
                JOIN users u ON s.citizen_id = u.user_id
                WHERE ra.volunteer_id = ?
                ORDER BY FIELD(s.status, 'Assigned', 'In Progress', 'Rescued'), ra.assignment_id DESC
            ");
            $myMissions->execute([$userId]);
            $missions = $myMissions->fetchAll();
            ?>
            <!-- VOLUNTEER FIELD DASHBOARD -->
            <div class="glass-panel">
                <h2 class="fw-bold mb-1"><i class="bi bi-life-preserver text-success me-2"></i>Rescue Volunteer Field Missions</h2>
                <p class="text-white-50 mb-4">Logged in as <strong><?= htmlspecialchars($_SESSION['full_name']) ?></strong> (<?= htmlspecialchars($_SESSION['area']) ?>)</p>

                <?php if (empty($missions)): ?>
                    <div class="glass-card p-4 text-center">No rescue missions assigned to you yet.</div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($missions as $m): ?>
                        <div class="col-md-6">
                            <div class="glass-card p-3 h-100">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge bg-danger">SOS #<?= $m['report_id'] ?> • <?= $m['urgency'] ?></span>
                                    <span class="badge bg-info text-dark"><?= $m['status'] ?></span>
                                </div>
                                <h5 class="fw-bold mb-1"><?= htmlspecialchars($m['disaster_type']) ?> — <?= htmlspecialchars($m['location_details']) ?></h5>
                                <p class="small text-white-50 mb-2">
                                    Victim: <strong><?= htmlspecialchars($m['citizen_name']) ?></strong> (<a href="tel:<?= htmlspecialchars($m['citizen_phone']) ?>" class="text-info"><?= htmlspecialchars($m['citizen_phone']) ?></a>) • <?= (int)$m['people_affected'] ?> People
                                </p>
                                <p class="small mb-3"><?= htmlspecialchars($m['description'] ?? '') ?></p>

                                <form method="POST" class="row g-2">
                                    <input type="hidden" name="report_id" value="<?= $m['report_id'] ?>">
                                    <div class="col-5">
                                        <select name="status" class="form-select form-select-sm glass-select">
                                            <option <?= $m['status'] === 'Assigned' ? 'selected' : '' ?>>Assigned</option>
                                            <option <?= $m['status'] === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                                            <option <?= $m['status'] === 'Rescued' ? 'selected' : '' ?>>Rescued</option>
                                        </select>
                                    </div>
                                    <div class="col-7 d-flex gap-1">
                                        <input type="text" name="remarks" class="form-control form-control-sm glass-input" value="<?= htmlspecialchars($m['remarks'] ?? '') ?>" placeholder="Field remarks...">
                                        <button type="submit" name="update_mission" class="btn btn-sm btn-success fw-bold">Save</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>