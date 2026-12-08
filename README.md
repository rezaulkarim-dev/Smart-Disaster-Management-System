# 🚨 Smart Disaster Management System (SDMS)

A lightweight, real-time web-based disaster response and emergency coordination platform tailored for **Chattogram, Bangladesh**. Built for **CSE 410: System Analysis and Design Lab** at the **University of Science and Technology Chittagong (USTC)**, SDMS bridges the gap between vulnerable citizens, regional disaster control rooms, and field volunteer responders.
<br><br>
Project Members:<br>
     &emsp;&emsp; 1. *Md Rezaul Karim* <br>
     &emsp;&emsp; 2. *Farhan Uddin* <br>
     &emsp;&emsp; 3. *Md Sajjed Hossin* <br><br>

🌐 **Live Demo:** [http://smartdisastersystem.infinityfreeapp.com/](http://smartdisastersystem.infinityfreeapp.com/)

---

## ✨ Key Features

### 👤 Public Citizen Portal (`index.php`)
* **Live Chattogram Weather Telemetry:** Real-time temperature, wind speed, humidity, and weather conditions fetched asynchronously via the **Open-Meteo REST API**.
* **Active Disaster Alerts:** High-contrast emergency banners displaying active cyclone, flood, landslide, storm surge, and fire warnings.
* **Interactive Safe Shelter Map:** Powered by **Leaflet.js** and **OpenStreetMap**, displaying color-coded safe shelters, hospitals, hazard zones, evacuation routes, and live bed availability.
* **One-Tap Emergency SOS:** Captures disaster category, landmark/location details, affected headcount, urgency level (`Normal`, `High`, `Critical`), and browser geolocation coordinates.
* **Offline-Capable Family Preparedness Plan:** Interactive emergency Go-Bag checklist and family meeting plan persisted locally via `window.localStorage`.

### 🛡️ Control Room & Responder Portal (`staff_portal.php`)
* **Role-Based Access Control (RBAC):** Secure session authentication (`password_verify()`) separating **Control Room Admins** from **Field Volunteers**.
* **Admin Command Center:**
  * Triage incoming SOS distress tickets and assign field volunteers.
  * Publish, resolve, or reactivate regional disaster alerts.
  * Update real-time shelter bed occupancy and operational status (`Open`, `Full`, `Closed`).
  * Track and update relief inventory stock across shelter centers.
* **Volunteer Field Dashboard:** View assigned rescue missions and update mission status (`Assigned` $\rightarrow$ `In Progress` $\rightarrow$ `Rescued`) with field remarks.

---

## 🛠️ Tech Stack

| Layer | Technologies |
| :--- | :--- |
| **Frontend** | HTML5, Custom Glassmorphism CSS3 (`glass.css`), Vanilla JavaScript (`app.js`), `localStorage` |
| **Maps & APIs** | Leaflet.js, OpenStreetMap Tiles, Open-Meteo Weather API, W3C Geolocation API |
| **Backend** | PHP 8.x, PHP Data Objects (PDO) Prepared Statements, Session RBAC |
| **Database** | MySQL / MariaDB (3NF Normalized 6-Table Schema) |
| **Hosting** | InfinityFree Cloud Hosting |

---

## 🗄️ Database Architecture (3NF Schema)

The relational database consists of **6 normalized tables** with foreign-key referential integrity:
1. `users` — Stores `admin`, `volunteer`, and `citizen` accounts, hashed credentials, and assigned zones.
2. `disaster_alerts` — Manages active and resolved hazard warnings published by administrators.
3. `shelters` — Tracks shelter names, locations, total bed capacity, current occupancy, and status.
4. `sos_reports` — Stores citizen distress submissions, urgency levels, affected counts, and rescue states.
5. `rescue_assignments` — Links incoming SOS tickets to dispatched volunteers and tracks completion timestamps.
6. `relief_inventory` — Tracks essential supply stock (water, dry food, medical kits, ORS) per shelter.

---

## 📂 Project Structure

```text
Smart-Disaster-Management-System/
├── assets/
│   ├── css/
│   │   └── glass.css          # Dark-mode Glassmorphism styling
│   └── js/
│       └── app.js             # Open-Meteo API, Leaflet map, SOS & LocalStorage logic
├── config/
│   └── db.example.php         # Database connection template (copy to db.php)
├── index.php                  # Public Citizen Portal & SOS submission handler
├── staff_portal.php           # Admin Control Room & Volunteer Responder dashboard
├── logout.php                 # Secure session termination
└── README.md
