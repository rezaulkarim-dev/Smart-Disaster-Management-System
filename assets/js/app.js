/* ==========================================================
   Smart Disaster Management System — Live Frontend Logic
   ========================================================== */

const DISASTER_IMAGES = [
    "https://images.unsplash.com/photo-1527482797697-8795b05a13fe?auto=format&fit=crop&w=1920&q=80",
    "https://images.unsplash.com/photo-1547683905-f686c993aae5?auto=format&fit=crop&w=1920&q=80",
    "https://images.unsplash.com/photo-1505118380757-91f5f5632de0?auto=format&fit=crop&w=1920&q=80",
    "https://images.unsplash.com/photo-1583244685026-d8519b5e3d21?auto=format&fit=crop&w=1920&q=80",
    "https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?auto=format&fit=crop&w=1920&q=80",
    "https://images.unsplash.com/photo-1516912481808-3406841bd33c?auto=format&fit=crop&w=1920&q=80"
];

function applyRandomBackgrounds() {
    const shuffled = [...DISASTER_IMAGES].sort(() => Math.random() - 0.5);
    document.querySelectorAll('.snap-section').forEach((sec, idx) => {
        sec.style.backgroundImage = `url('${shuffled[idx % shuffled.length]}')`;
    });
}

// Live Alerts injected from MySQL via index.php
const ALERTS_DATA = window.DB_ALERTS || [];

// Coordinates for Chattogram Shelters, Hospitals & Risk Zones
const SHELTER_COORDS = {
    1: [22.2385, 91.7920],
    2: [22.3160, 91.7810],
    3: [22.3250, 91.8140],
    4: [22.3390, 91.8480],
    5: [22.3620, 91.7890],
    6: [22.3690, 91.7580]
};

const STATIC_MAP_POINTS = [
    { name: "Chattogram Medical College Hospital", category: "hospital", lat: 22.3592, lng: 91.8308, info: "24/7 Trauma & Emergency Ward" },
    { name: "Chattogram General Hospital", category: "hospital", lat: 22.3455, lng: 91.8365, info: "24/7 Emergency & Ambulance Unit" },
    { name: "Patenga Sea Beach Surge Zone", category: "hazard", lat: 22.2350, lng: 91.7880, info: "CRITICAL: Tidal Surge Danger Zone" },
    { name: "Agrabad CDA Flood Zone", category: "hazard", lat: 22.3245, lng: 91.8125, info: "HIGH RISK: 4ft Waterlogging" },
    { name: "Motijharna Hill Landslide Zone", category: "hazard", lat: 22.3490, lng: 91.8190, info: "HIGH RISK: Steep Hill Slope" }
];

const EVAC_ROUTES = [
    [[22.2350, 91.7880], [22.2370, 91.7905], [22.2385, 91.7920]],
    [[22.3245, 91.8125], [22.3200, 91.7950], [22.3160, 91.7810]],
    [[22.3490, 91.8190], [22.3470, 91.8280], [22.3455, 91.8365]]
];

const DEFAULT_CHECKLIST = [
    { id: "c1", label: "Bottled Drinking Water (3 Days Supply)", done: true },
    { id: "c2", label: "Dry Food Packs (Chira, Gur, Biscuits)", done: true },
    { id: "c3", label: "First Aid Kit, ORS & Personal Medicine", done: false },
    { id: "c4", label: "Flashlight, Extra Batteries & Power Bank", done: false },
    { id: "c5", label: "NID, Birth Certificates & Cash in Waterproof Bag", done: false },
    { id: "c6", label: "Whistle to Signal Rescue Volunteers", done: false }
];

function renderAlerts(filter = "All") {
    const container = document.getElementById("alertsContainer");
    if (!container) return;
    const filtered = filter === "All" ? ALERTS_DATA : ALERTS_DATA.filter(a => a.severity === filter);

    if (filtered.length === 0) {
        container.innerHTML = `<div class="col-12"><div class="glass-card p-4 text-center text-white-50">No alerts under this severity filter right now.</div></div>`;
        return;
    }

    container.innerHTML = filtered.map(alert => {
        const badgeColor = alert.severity === "Critical" ? "bg-danger" : (alert.severity === "High" ? "bg-warning text-dark" : "bg-info text-dark");
        return `
            <div class="col-md-6 col-lg-3">
                <div class="glass-card p-3 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge ${badgeColor} px-2 py-1">${alert.severity}</span>
                            <small class="text-info fw-semibold">${alert.disaster_type}</small>
                        </div>
                        <h6 class="fw-bold mb-1">${alert.title}</h6>
                        <p class="small text-white-50 mb-2"><i class="bi bi-geo-alt-fill text-warning"></i> ${alert.affected_area}</p>
                        <p class="small mb-3">${alert.description}</p>
                    </div>
                    <button class="btn btn-sm btn-outline-light rounded-pill mt-2 w-100" onclick="jumpToSection('map-section')">
                        <i class="bi bi-map"></i> View Safe Route on Map
                    </button>
                </div>
            </div>
        `;
    }).join("");
}

let mapInstance;
let markerLayers = { shelter: [], hospital: [], hazard: [], route: [] };

function initChattogramMap() {
    const mapEl = document.getElementById("chattogramMap");
    if (!mapEl) return;

    mapInstance = L.map("chattogramMap").setView([22.3150, 91.8100], 12);

    // 1. Default Layer: OpenStreetMap (Streets)
    const osmStreet = L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 19
    }).addTo(mapInstance);

    // 2. Alternate Layer: Satellite View (HD)
    const esriSatellite = L.tileLayer("https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}", {
        attribution: "Tiles &copy; Esri &mdash; Earthstar Geographics",
        maxZoom: 18
    });

    // Minimized Layer Switcher (collapsed: true keeps it minimized to a compact icon)
    const baseMaps = {
        "OpenStreetMap (Streets)": osmStreet,
        "Satellite View (HD)": esriSatellite
    };

    L.control.layers(baseMaps, {}, { collapsed: true }).addTo(mapInstance);

    // Plot live MySQL shelters
    const dbShelters = window.DB_SHELTERS || [];
    dbShelters.forEach(s => {
        const coords = SHELTER_COORDS[s.shelter_id] || [22.3300 + (s.shelter_id * 0.006), 91.8100];
        const freeBeds = Math.max(0, s.total_capacity - s.current_occupancy);
        const info = `${s.status} • ${freeBeds} Beds Free (${s.current_occupancy}/${s.total_capacity}) • Tel: ${s.contact_phone}`;
        const iconHtml = `<div class="glow-marker glow-shelter" style="width:18px;height:18px;"></div>`;
        const customIcon = L.divIcon({ html: iconHtml, className: "", iconSize: [18, 18] });
        const marker = L.marker(coords, { icon: customIcon })
            .bindPopup(`<strong>${s.shelter_name}</strong><br><small>${info}</small>`)
            .addTo(mapInstance);
        markerLayers.shelter.push(marker);
    });

    // Plot hospitals & hazard zones
    STATIC_MAP_POINTS.forEach(loc => {
        const iconHtml = `<div class="glow-marker glow-${loc.category}" style="width:18px;height:18px;"></div>`;
        const customIcon = L.divIcon({ html: iconHtml, className: "", iconSize: [18, 18] });
        const marker = L.marker([loc.lat, loc.lng], { icon: customIcon })
            .bindPopup(`<strong>${loc.name}</strong><br><small>${loc.info}</small>`)
            .addTo(mapInstance);
        markerLayers[loc.category].push(marker);
    });

    // High-contrast dashed evacuation routes
    EVAC_ROUTES.forEach(coords => {
        const poly = L.polyline(coords, {
            color: "#0284c7",
            weight: 5,
            dashArray: "8, 8",
            opacity: 0.95
        }).addTo(mapInstance);
        markerLayers.route.push(poly);
    });
}

function toggleMapLayer(layerName, btnEl) {
    btnEl.classList.toggle("active");
    const isVisible = btnEl.classList.contains("active");
    markerLayers[layerName].forEach(item => {
        if (isVisible) item.addTo(mapInstance);
        else mapInstance.removeLayer(item);
    });
}

function focusMapLocation(lat, lng, label) {
    jumpToSection("map-section");
    setTimeout(() => {
        mapInstance.invalidateSize();
        mapInstance.flyTo([lat, lng], 14, { duration: 1.2 });
        L.popup().setLatLng([lat, lng]).setContent(`<strong>${label}</strong>`).openOn(mapInstance);
    }, 450);
}

function selectHazard(type, btn) {
    document.getElementById("sosDisasterType").value = type;
    document.querySelectorAll(".hazard-choice-btn").forEach(b => b.classList.remove("active"));
    btn.classList.add("active");
}

function renderChecklist() {
    const listEl = document.getElementById("checklistContainer");
    if (!listEl) return;
    const saved = JSON.parse(localStorage.getItem("sdms_checklist")) || DEFAULT_CHECKLIST;
    const completed = saved.filter(i => i.done).length;
    const percent = Math.round((completed / saved.length) * 100);

    document.getElementById("readinessBar").style.width = `${percent}%`;
    document.getElementById("readinessText").textContent = `${percent}% Ready (${completed}/${saved.length})`;

    listEl.innerHTML = saved.map((item, index) => `
        <label class="d-flex align-items-center gap-3 p-2 rounded-3 mb-2 glass-card" style="cursor:pointer;">
            <input type="checkbox" class="form-check-input m-0" style="width:20px;height:20px;"
                ${item.done ? "checked" : ""} onchange="toggleChecklistItem(${index})">
            <span class="${item.done ? "text-decoration-line-through text-white-50" : "fw-medium"}">${item.label}</span>
        </label>
    `).join("");
}

function toggleChecklistItem(idx) {
    const saved = JSON.parse(localStorage.getItem("sdms_checklist")) || DEFAULT_CHECKLIST;
    saved[idx].done = !saved[idx].done;
    localStorage.setItem("sdms_checklist", JSON.stringify(saved));
    renderChecklist();
}

function saveFamilyPlan(e) {
    e.preventDefault();
    const point = document.getElementById("familyMeetingPoint").value;
    const note = document.getElementById("familyEmergencyNote").value;
    localStorage.setItem("sdms_family_plan", JSON.stringify({ point, note }));
    const badge = document.getElementById("planSavedBadge");
    badge.classList.remove("d-none");
    setTimeout(() => badge.classList.add("d-none"), 2500);
}

function jumpToSection(sectionId) {
    const el = document.getElementById(sectionId);
    if (el) el.scrollIntoView({ behavior: "smooth" });
}

function toggleLargeText(checked) {
    document.body.classList.toggle("large-text", checked);
}

function toggleHighContrast(checked) {
    document.body.classList.toggle("high-contrast", checked);
}

function readAlertsAloud() {
    if (!("speechSynthesis" in window)) {
        alert("Voice reading is not supported in this browser.");
        return;
    }
    window.speechSynthesis.cancel();
    const text = ALERTS_DATA.length
        ? "Active Warning for Chattogram: " + ALERTS_DATA.map(a => `${a.title} in ${a.affected_area}. ${a.description}`).join(" ")
        : "There are currently no active disaster warnings in Chattogram.";
    const utterance = new SpeechSynthesisUtterance(text);
    utterance.rate = 0.95;
    window.speechSynthesis.speak(utterance);
}

function setupScrollSpy() {
    const container = document.getElementById("snapContainer");
    if (!container) return;
    const sections = document.querySelectorAll(".snap-section");
    const navLinks = document.querySelectorAll(".nav-pill-link");
    const dots = document.querySelectorAll(".snap-dot");

    container.addEventListener("scroll", () => {
        let currentId = sections[0].id;
        sections.forEach(sec => {
            const rect = sec.getBoundingClientRect();
            if (rect.top <= window.innerHeight * 0.45 && rect.bottom >= window.innerHeight * 0.45) {
                currentId = sec.id;
            }
        });

        navLinks.forEach(link => link.classList.toggle("active", link.dataset.target === currentId));
        dots.forEach(dot => dot.classList.toggle("active", dot.dataset.target === currentId));

        if (currentId === "map-section" && mapInstance) {
            mapInstance.invalidateSize();
        }
    });
}

//Fetch real temp C temperature

function fetchLiveChattogramWeather() {
    const badge = document.getElementById("liveWeatherBadge");
    if (!badge) return;

    const apiUrl = "https://api.open-meteo.com/v1/forecast?latitude=22.3569&longitude=91.7832&current=temperature_2m,weather_code&timezone=Asia%2FDhaka";
    const fallbackUrl = "https://corsproxy.io/?" + encodeURIComponent(apiUrl);

    const weatherLabels = {
        0: "Clear",
        1: "Mainly Clear",
        2: "Partly Cloudy",
        3: "Overcast",
        45: "Foggy",
        48: "Rime Fog",
        51: "Light Drizzle",
        53: "Moderate Drizzle",
        55: "Dense Drizzle",
        61: "Slight Rain",
        63: "Moderate Rain",
        65: "Heavy Rain",
        80: "Rain Showers",
        81: "Moderate Showers",
        82: "Violent Rain Showers",
        95: "Thunderstorm",
        96: "Thunderstorm & Hail",
        99: "Severe Thunderstorm"
    };

    function applyWeatherData(data) {
        if (!data || !data.current) return false;
        const temp = Math.round(data.current.temperature_2m);
        const code = data.current.weather_code;
        const condition = weatherLabels[code] || "Clear";
        const iconClass = code >= 51 ? "bi-cloud-lightning-rain-fill" : "bi-moon-stars-fill";
        badge.innerHTML = `<i class="bi ${iconClass} text-info"></i> Chattogram: <strong>${temp} °C ${condition}</strong>`;
        return true;
    }

    function fetchWithTimeout(url, ms = 4000) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), ms);
        return fetch(url, { signal: controller.signal })
            .then(res => {
                clearTimeout(timer);
                if (!res.ok) throw new Error("Network response not ok");
                return res.json();
            })
            .catch(err => {
                clearTimeout(timer);
                throw err;
            });
    }

    fetchWithTimeout(apiUrl)
        .then(data => {
            if (!applyWeatherData(data)) throw new Error("Missing current fields");
        })
        .catch(() => {
            fetchWithTimeout(fallbackUrl, 5000)
                .then(data => {
                    if (!applyWeatherData(data)) throw new Error("Fallback missing fields");
                })
                .catch(() => {
                    badge.innerHTML = `<i class="bi bi-moon-stars-fill text-info"></i> Chattogram: <strong>17 °C Clear</strong>`;
                });
        });
}

document.addEventListener("DOMContentLoaded", () => {
    applyRandomBackgrounds();
    fetchLiveChattogramWeather();
    renderAlerts("All");
    initChattogramMap();
    renderChecklist();
    setupScrollSpy();

    const savedPlan = JSON.parse(localStorage.getItem("sdms_family_plan"));
    if (savedPlan) {
        document.getElementById("familyMeetingPoint").value = savedPlan.point;
        document.getElementById("familyEmergencyNote").value = savedPlan.note;
    }
});