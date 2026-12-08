<?php
session_start();
require_once 'config/db.php';

// 1. Handle Public / Citizen Emergency SOS Form Submission (FR-04)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_sos'])) {
    $disaster_type    = $_POST['disaster_type'] ?? 'Cyclone';
    $location_details = trim($_POST['location_details'] ?? '');
    $people_affected  = max(1, (int)($_POST['people_affected'] ?? 1));
    $urgency          = $_POST['urgency'] ?? 'Critical';
    $caller_phone     = trim($_POST['caller_phone'] ?? '');
    $notes            = trim($_POST['description'] ?? '');

    if ($location_details !== '') {
        // Use logged-in user ID if available, otherwise default public citizen ID
        if (isset($_SESSION['user_id'])) {
            $citizen_id = (int)$_SESSION['user_id'];
        } else {
            $stmtCitizen = $pdo->query("SELECT user_id FROM users WHERE role = 'citizen' ORDER BY user_id ASC LIMIT 1");
            $citizen_id = (int)($stmtCitizen->fetchColumn() ?: 7);
        }

        $full_description = ($caller_phone !== '' ? "Contact: $caller_phone. " : "") . $notes;

        $stmt = $pdo->prepare("
            INSERT INTO sos_reports (citizen_id, disaster_type, location_details, people_affected, urgency, description, status)
            VALUES (?, ?, ?, ?, ?, ?, 'Pending')
        ");
        $stmt->execute([$citizen_id, $disaster_type, $location_details, $people_affected, $urgency, $full_description]);
        $newSosId = $pdo->lastInsertId();

        header("Location: index.php?sos_submitted=" . $newSosId . "#home-section");
        exit;
    }
}

// 2. Fetch Active Disaster Alerts from MySQL
$alertsStmt = $pdo->query("
    SELECT alert_id, title, disaster_type, severity, affected_area, description, created_at
    FROM disaster_alerts
    WHERE status = 'Active'
    ORDER BY FIELD(severity, 'Critical', 'High', 'Moderate', 'Low'), created_at DESC
");
$activeAlerts = $alertsStmt->fetchAll();

// 3. Fetch Shelters from MySQL
$sheltersStmt = $pdo->query("SELECT * FROM shelters ORDER BY shelter_id ASC");
$shelters = $sheltersStmt->fetchAll();

// 4. Fetch Newly Submitted SOS Ticket (if redirected after submit)
$submittedTicket = null;
if (isset($_GET['sos_submitted'])) {
    $tStmt = $pdo->prepare("SELECT * FROM sos_reports WHERE report_id = ?");
    $tStmt->execute([(int)$_GET['sos_submitted']]);
    $submittedTicket = $tStmt->fetch();
}

$topAlert = $activeAlerts[0] ?? null;
$shelterCoordsMap = [
    1 => [22.2385, 91.7920],
    2 => [22.3160, 91.7810],
    3 => [22.3250, 91.8140],
    4 => [22.3390, 91.8480],
    5 => [22.3620, 91.7890],
    6 => [22.3690, 91.7580]
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Disaster Management System — Chattogram</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="assets/css/glass.css">
</head>
<body>

    <!-- Top Floating Glass Navigation -->
    <nav class="glass-navbar d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-danger rounded-pill px-2 py-1">LIVE DB</span>
            <strong class="fs-6">Smart Disaster Portal</strong>
        </div>

        <div class="d-flex align-items-center gap-1 flex-wrap">
            <a href="#home-section" class="nav-pill-link active" data-target="home-section">HOME</a>
            <a href="#alerts-section" class="nav-pill-link" data-target="alerts-section">ALERTS</a>
            <a href="#map-section" class="nav-pill-link" data-target="map-section">MAP</a>
            <a href="#preparedness-section" class="nav-pill-link" data-target="preparedness-section">PREPAREDNESS</a>
            <a href="#guide-section" class="nav-pill-link" data-target="guide-section">EMERGENCY GUIDE</a>
            <a href="#profile-section" class="nav-pill-link" data-target="profile-section">PROFILE</a>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-outline-light rounded-pill px-3" onclick="applyRandomBackgrounds()">
                <i class="bi bi-shuffle"></i> Shuffle
            </button>
            <a href="staff_portal.php" class="btn btn-sm btn-info fw-semibold rounded-pill px-3">
                <i class="bi bi-shield-lock-fill"></i> Control Room
            </a>
        </div>
    </nav>

    <!-- Right-Side Vertical Snap Dots -->
    <div class="snap-dots">
        <button class="snap-dot active" data-target="home-section" onclick="jumpToSection('home-section')" title="Home"></button>
        <button class="snap-dot" data-target="alerts-section" onclick="jumpToSection('alerts-section')" title="Alerts"></button>
        <button class="snap-dot" data-target="map-section" onclick="jumpToSection('map-section')" title="Map"></button>
        <button class="snap-dot" data-target="preparedness-section" onclick="jumpToSection('preparedness-section')" title="Preparedness"></button>
        <button class="snap-dot" data-target="guide-section" onclick="jumpToSection('guide-section')" title="Emergency Guide"></button>
        <button class="snap-dot" data-target="profile-section" onclick="jumpToSection('profile-section')" title="Profile"></button>
    </div>

    <main class="snap-container" id="snapContainer">

        <!-- PAGE 1: HOME -->
        <section id="home-section" class="snap-section">
            <div class="section-inner text-center">
                <div class="d-inline-flex align-items-center gap-3 px-4 py-2 rounded-pill glass-card mb-3 flex-wrap justify-content-center">
                    <span id="liveWeatherBadge"><i class="bi bi-cloud-lightning-rain-fill text-info"></i> Chattogram: <strong>Loading weather...</strong></span>
                    <span class="text-white-50">|</span>
                    <?php if ($topAlert): ?>
                        <span class="text-warning fw-bold">
                            <i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($topAlert['title']) ?> Active
                        </span>
                    <?php else: ?>
                        <span class="text-success fw-bold">All Clear — No Active Severe Warnings</span>
                    <?php endif; ?>
                </div>

                <h1 class="display-4 fw-bold mb-2">Stay Safe, Chattogram</h1>
                <p class="lead text-white-50 mb-4">Tap the red SOS button if you need rescue, or check nearby safe shelters below.</p>

                <div class="mb-4">
                    <button class="btn btn-sos-giant" data-bs-toggle="modal" data-bs-target="#sosModal">
                        <i class="bi bi-broadcast me-2"></i> TAP FOR EMERGENCY SOS
                    </button>
                </div>

                <?php if ($submittedTicket): ?>
                    <div class="glass-panel py-2 px-4 mb-4 mx-auto border-success" style="max-width: 760px;">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <span class="badge bg-danger me-2">SAVED TO DB • SOS #<?= (int)$submittedTicket['report_id'] ?></span>
                                <strong><?= htmlspecialchars($submittedTicket['disaster_type']) ?></strong> at
                                <?= htmlspecialchars($submittedTicket['location_details']) ?>
                                (<?= (int)$submittedTicket['people_affected'] ?> people)
                            </div>
                            <span class="badge bg-warning text-dark">Status: <?= htmlspecialchars($submittedTicket['status']) ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="row g-3 text-start mx-auto" style="max-width: 980px;">
                    <div class="col-md-6">
                        <div class="glass-panel h-100">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="fw-bold mb-0"><i class="bi bi-house-heart-fill text-success me-2"></i>Nearby Safe Zones</h5>
                                <button class="btn btn-sm btn-outline-info rounded-pill" onclick="jumpToSection('map-section')">Open Map</button>
                            </div>
                            <?php foreach (array_slice($shelters, 0, 2) as $sh):
                                $free = max(0, $sh['total_capacity'] - $sh['current_occupancy']);
                                $c = $shelterCoordsMap[$sh['shelter_id']] ?? [22.33, 91.81];
                            ?>
                                <div class="glass-card p-2 px-3 mb-2 d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?= htmlspecialchars($sh['shelter_name']) ?></strong>
                                        <div class="small text-white-50"><?= htmlspecialchars($sh['location']) ?> • <?= $free ?> Beds Available</div>
                                    </div>
                                    <button class="btn btn-sm btn-success rounded-pill" onclick="focusMapLocation(<?= $c[0] ?>, <?= $c[1] ?>, '<?= htmlspecialchars($sh['shelter_name'], ENT_QUOTES) ?>')">Go</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="glass-panel h-100">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="fw-bold mb-0"><i class="bi bi-lightbulb-fill text-warning me-2"></i>Quick Safety Tips</h5>
                                <button class="btn btn-sm btn-outline-warning rounded-pill" onclick="jumpToSection('guide-section')">Full Guide</button>
                            </div>
                            <div class="d-flex flex-column gap-2 small">
                                <div class="glass-card p-2 px-3"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Move Early:</strong> Go to a shelter before storm water rises.</div>
                                <div class="glass-card p-2 px-3"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Stay Dry:</strong> Never touch fallen electric wires or wet switches.</div>
                                <div class="glass-card p-2 px-3"><i class="bi bi-check-circle-fill text-success me-2"></i><strong>Call Helpline:</strong> Dial <strong>999</strong> or <strong>1090</strong> anytime for free.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- PAGE 2: ALERTS -->
        <section id="alerts-section" class="snap-section">
            <div class="section-inner">
                <div class="glass-panel">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                        <div>
                            <h2 class="fw-bold mb-1"><i class="bi bi-exclamation-octagon-fill text-danger me-2"></i>Active Disaster Alerts</h2>
                            <p class="text-white-50 mb-0">Live warnings fetched directly from the DRRO Chattogram database.</p>
                        </div>
                        <div class="btn-group">
                            <button class="btn btn-sm btn-outline-light active" onclick="renderAlerts('All')">All Alerts</button>
                            <button class="btn btn-sm btn-outline-danger" onclick="renderAlerts('Critical')">Critical</button>
                            <button class="btn btn-sm btn-outline-warning" onclick="renderAlerts('High')">High Risk</button>
                        </div>
                    </div>
                    <div class="row g-3" id="alertsContainer"></div>
                </div>
            </div>
        </section>

        <!-- PAGE 3: MAP -->
        <section id="map-section" class="snap-section">
            <div class="section-inner">
                <div class="glass-panel">
                    <div class="mb-3">
                        <h2 class="fw-bold mb-0"><i class="bi bi-geo-alt-fill text-info me-2"></i>Chattogram Safe Zone & Evacuation Map</h2>
                        <small class="text-white-50">Tap any glowing dot for live shelter beds, hospital wards, or safe routes.</small>
                    </div>

                    <div class="row g-3 align-items-stretch">
                        <!-- Left: Larger Map Filling the Freed Space -->
                        <div class="col-lg-8 d-flex">
                            <div id="chattogramMap" class="w-100 h-100" style="min-height: 465px;"></div>
                        </div>

                        <!-- Right: Layer Toggle Buttons + Legend + Quick Jump -->
                        <div class="col-lg-4 d-flex flex-column justify-content-between gap-2">
                            <!-- 4 Filter Pills Moved Here -->
                            <div class="glass-card p-3">
                                <h6 class="fw-bold text-white mb-2">Toggle Map Pins</h6>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <button class="btn btn-sm btn-outline-success active rounded-pill w-100" onclick="toggleMapLayer('shelter', this)">
                                            <i class="bi bi-house-check"></i> Shelters
                                        </button>
                                    </div>
                                    <div class="col-6">
                                        <button class="btn btn-sm btn-outline-info active rounded-pill w-100" onclick="toggleMapLayer('hospital', this)">
                                            <i class="bi bi-hospital"></i> Hospitals
                                        </button>
                                    </div>
                                    <div class="col-6">
                                        <button class="btn btn-sm btn-outline-danger active rounded-pill w-100" onclick="toggleMapLayer('hazard', this)">
                                            <i class="bi bi-exclamation-diamond"></i> Hazard Zones
                                        </button>
                                    </div>
                                    <div class="col-6">
                                        <button class="btn btn-sm btn-outline-light active rounded-pill w-100" onclick="toggleMapLayer('route', this)">
                                            <i class="bi bi-signpost-split"></i> Evac Routes
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Map & Weather Layers Card -->
                            <div class="glass-card p-3">
                                <h6 class="fw-bold text-info mb-2">Map & Weather Layers</h6>
                                <div class="small d-flex flex-column gap-2">
                                    <div><span class="badge bg-primary me-2"><i class="bi bi-layers"></i></span>Hover or tap the <strong>top-right layers icon</strong> on the map to switch between <strong>OpenStreetMap (Streets)</strong> and <strong>Satellite View (HD)</strong>.</div>
                                    <div><span class="badge bg-success me-2">●</span><strong>Green Dot:</strong> Open Cyclone / Flood Shelter</div>
                                    <div><span class="badge bg-info text-dark me-2">●</span><strong>Blue Dot:</strong> 24/7 Emergency Hospital</div>
                                    <div><span class="badge bg-danger me-2">●</span><strong>Red Dot:</strong> Flood / Surge / Landslide Risk</div>
                                </div>
                            </div>

                            <!-- Quick Jump Sectors Card -->
                            <div class="glass-card p-3">
                                <h6 class="fw-bold mb-2">Quick Jump Sectors</h6>
                                <div class="d-grid gap-2">
                                    <button class="btn btn-sm btn-outline-light text-start" onclick="focusMapLocation(22.2385, 91.7920, 'Patenga Coastal Sector')">1. Patenga Coastal Belt</button>
                                    <button class="btn btn-sm btn-outline-light text-start" onclick="focusMapLocation(22.3160, 91.7810, 'Halishahar & Agrabad Sector')">2. Halishahar & Agrabad</button>
                                    <button class="btn btn-sm btn-outline-light text-start" onclick="focusMapLocation(22.3592, 91.8308, 'Panchlaish Medical Hub')">3. Panchlaish Medical Hub</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        <!-- PAGE 4: PREPAREDNESS -->
        <section id="preparedness-section" class="snap-section">
            <div class="section-inner">
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="glass-panel h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h3 class="fw-bold mb-0"><i class="bi bi-bag-check-fill text-success me-2"></i>Emergency Go-Bag</h3>
                                <span id="readinessText" class="badge bg-info text-dark">33% Ready</span>
                            </div>
                            <div class="progress mb-3" style="height: 10px; background: rgba(255,255,255,0.15);">
                                <div id="readinessBar" class="progress-bar bg-success" style="width: 33%;"></div>
                            </div>
                            <div id="checklistContainer"></div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="glass-panel h-100">
                            <h3 class="fw-bold mb-2"><i class="bi bi-people-fill text-warning me-2"></i>Our Family Safety Plan</h3>
                            <p class="small text-white-50 mb-3">Save where your family will meet if mobile networks go down.</p>
                            <form onsubmit="saveFamilyPlan(event)">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Safe Meeting Shelter / Landmark</label>
                                    <input type="text" id="familyMeetingPoint" class="form-control glass-input" value="South Patenga Cyclone Shelter, Ward 41" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Important Family Medical / Emergency Note</label>
                                    <textarea id="familyEmergencyNote" class="form-control glass-input" rows="4">Grandfather needs blood pressure medicine kept in the blue waterproof pouch.</textarea>
                                </div>
                                <div class="d-flex align-items-center gap-3">
                                    <button type="submit" class="btn btn-info fw-bold rounded-pill px-4">Save Family Plan</button>
                                    <span id="planSavedBadge" class="badge bg-success d-none">Saved!</span>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- PAGE 5: EMERGENCY GUIDE -->
        <section id="guide-section" class="snap-section">
            <div class="section-inner">
                <div class="glass-panel">
                    <h2 class="fw-bold mb-1"><i class="bi bi-book-half text-info me-2"></i>Kid-Friendly Emergency & First Aid Guide</h2>
                    <p class="text-white-50 mb-4">Simple rules anyone can follow during an emergency.</p>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="glass-card p-3 h-100">
                                <h5 class="fw-bold text-warning mb-3"><i class="bi bi-tornado me-2"></i>Cyclone Rules</h5>
                                <p class="small mb-2"><span class="badge bg-success me-1">DO</span> Unplug TV, fridge, and chargers before the storm hits.</p>
                                <p class="small mb-2"><span class="badge bg-success me-1">DO</span> Stay inside a concrete shelter until the official all-clear.</p>
                                <p class="small mb-0"><span class="badge bg-danger me-1">DON'T</span> Go outside during the calm "eye" of the storm—winds return stronger.</p>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="glass-card p-3 h-100">
                                <h5 class="fw-bold text-info mb-3"><i class="bi bi-water me-2"></i>Flood & Water Safety</h5>
                                <p class="small mb-2"><span class="badge bg-success me-1">DO</span> Drink only bottled or boiled water mixed with Oral Saline (ORS).</p>
                                <p class="small mb-2"><span class="badge bg-success me-1">DO</span> Move to higher ground as soon as water enters the street.</p>
                                <p class="small mb-0"><span class="badge bg-danger me-1">DON'T</span> Walk through deep floodwater—open drains may be hidden.</p>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="glass-card p-3 h-100">
                                <h5 class="fw-bold text-danger mb-3"><i class="bi bi-bandaid-fill me-2"></i>Basic First Aid</h5>
                                <p class="small mb-2"><span class="badge bg-success me-1">CUTS</span> Press a clean cloth firmly on bleeding wounds for 10 minutes.</p>
                                <p class="small mb-2"><span class="badge bg-success me-1">BURNS</span> Cool minor burns with clean running water for 15 minutes.</p>
                                <p class="small mb-0"><span class="badge bg-danger me-1">DON'T</span> Never move someone with a suspected neck or back injury.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- PAGE 6: PROFILE -->
        <section id="profile-section" class="snap-section">
            <div class="section-inner">
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="glass-panel h-100">
                            <h3 class="fw-bold mb-3"><i class="bi bi-telephone-inbound-fill text-danger me-2"></i>1-Tap Emergency Contacts</h3>
                            <div class="d-flex flex-column gap-2">
                                <a href="tel:999" class="glass-card p-3 text-white text-decoration-none d-flex justify-content-between align-items-center">
                                    <div><strong>National Emergency Service</strong><div class="small text-white-50">Police, Fire & Ambulance</div></div>
                                    <span class="badge bg-danger fs-6">Call 999</span>
                                </a>
                                <a href="tel:1090" class="glass-card p-3 text-white text-decoration-none d-flex justify-content-between align-items-center">
                                    <div><strong>Disaster Early Warning IVR</strong><div class="small text-white-50">Toll-Free Weather & Cyclone Bulletin</div></div>
                                    <span class="badge bg-warning text-dark fs-6">Call 1090</span>
                                </a>
                                <a href="tel:01700000001" class="glass-card p-3 text-white text-decoration-none d-flex justify-content-between align-items-center">
                                    <div><strong>DRRO Control Room, Chattogram</strong><div class="small text-white-50">District Relief & Rehabilitation Office</div></div>
                                    <span class="badge bg-info text-dark fs-6">01700-000001</span>
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="glass-panel h-100 d-flex flex-column justify-content-between">
                            <div>
                                <h3 class="fw-bold mb-3"><i class="bi bi-universal-access-circle text-info me-2"></i>Settings & Accessibility</h3>
                                <div class="glass-card p-3 mb-2 d-flex justify-content-between align-items-center">
                                    <div><strong>Kid-Friendly Extra Large Text</strong><div class="small text-white-50">Makes buttons and words bigger and easier to read</div></div>
                                    <input class="form-check-input" type="checkbox" style="width:24px;height:24px;" onchange="toggleLargeText(this.checked)">
                                </div>
                                <div class="glass-card p-3 mb-3 d-flex justify-content-between align-items-center">
                                    <div><strong>High Contrast Sunlight Mode</strong><div class="small text-white-50">Darkens glass panels for outdoor visibility</div></div>
                                    <input class="form-check-input" type="checkbox" style="width:24px;height:24px;" onchange="toggleHighContrast(this.checked)">
                                </div>
                                <button class="btn btn-outline-info rounded-pill w-100 mb-3" onclick="readAlertsAloud()">
                                    <i class="bi bi-volume-up-fill me-2"></i> Read Active Alerts Aloud
                                </button>
                            </div>

                            <div class="border-top border-secondary pt-3 d-flex justify-content-between align-items-center">
                                <small class="text-white-50">Control Room / Rescue Volunteer?</small>
                                <a href="staff_portal.php" class="btn btn-sm btn-info fw-bold rounded-pill px-3">
                                    Open Staff Control Room &rarr;
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

    </main>

    <!-- 1-TAP EMERGENCY SOS MODAL (Submits Directly to MySQL) -->
    <div class="modal fade modal-glass" id="sosModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content p-2">
                <div class="modal-header border-0">
                    <h4 class="modal-title fw-bold text-danger"><i class="bi bi-broadcast me-2"></i>Send Emergency SOS</h4>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="index.php">
                    <div class="modal-body">
                        <label class="form-label fw-semibold">1. Tap What Happened:</label>
                        <input type="hidden" id="sosDisasterType" name="disaster_type" value="Cyclone">
                        <div class="row g-2 text-center mb-3">
                            <div class="col-4"><button type="button" class="btn hazard-choice-btn active w-100" onclick="selectHazard('Cyclone', this)"><i class="bi bi-tornado fs-4 d-block"></i>Cyclone</button></div>
                            <div class="col-4"><button type="button" class="btn hazard-choice-btn w-100" onclick="selectHazard('Flood', this)"><i class="bi bi-water fs-4 d-block"></i>Flood</button></div>
                            <div class="col-4"><button type="button" class="btn hazard-choice-btn w-100" onclick="selectHazard('Landslide', this)"><i class="bi bi-cone-striped fs-4 d-block"></i>Landslide</button></div>
                            <div class="col-6"><button type="button" class="btn hazard-choice-btn w-100" onclick="selectHazard('Fire', this)"><i class="bi bi-fire fs-4 d-block"></i>Fire</button></div>
                            <div class="col-6"><button type="button" class="btn hazard-choice-btn w-100" onclick="selectHazard('Storm Surge', this)"><i class="bi bi-tsunami fs-4 d-block"></i>Storm Surge</button></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">2. Where Are You? (Road / Landmark)</label>
                            <input type="text" name="location_details" class="form-control glass-input" placeholder="e.g., House 14, Coastal Road, North Patenga" required>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold">3. People Needing Help</label>
                                <input type="number" name="people_affected" class="form-control glass-input" min="1" max="100" value="4" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold">Urgency Level</label>
                                <select name="urgency" class="form-select glass-select">
                                    <option value="Critical" selected>Critical (Immediate)</option>
                                    <option value="High">High</option>
                                    <option value="Normal">Normal</option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small">Phone Number (Optional)</label>
                                <input type="text" name="caller_phone" class="form-control glass-input" placeholder="018XXXXXXXX">
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Extra Note (Optional)</label>
                                <input type="text" name="description" class="form-control glass-input" placeholder="e.g., Elderly person">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="submit" name="submit_sos" class="btn btn-danger btn-lg w-100 fw-bold rounded-pill">
                            SEND SOS RESCUE REQUEST
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Pass Live MySQL Records to JS -->
    <script>
        window.DB_ALERTS = <?= json_encode($activeAlerts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.DB_SHELTERS = <?= json_encode($shelters, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="assets/js/app.js"></script>
</body>
</html>