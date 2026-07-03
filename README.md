# SmartAttend — Facial Recognition Attendance System

A web-based automated attendance management system that uses real-time facial recognition to verify and record student attendance. Built as a National Diploma final year project at Federal Polytechnic Nekede, Owerri.

---

## Features

- **Facial Recognition Check-in** — Students are identified via live webcam using face-api.js (TinyFaceDetector + FaceRecognitionNet) running entirely offline in the browser.
- **Role-Based Access Control** — Three independent portals: Admin, Lecturer, and Student, each with distinct permissions.
- **Student Registration with Biometrics** — Admin registers students with passport photo and a live face capture that generates a 128-point facial descriptor.
- **Lecturer Course Management** — Admins assign courses to lecturers. Lecturers start and manage their own attendance sessions.
- **Attendance Logs** — Full attendance history viewable by session, course, or student. Lecturers can delete sessions. Individual records can be corrected with a reason.
- **PDF Report Generation** — Exportable attendance reports (daily, per-course, per-student) generated server-side using FPDF.
- **Configurable Settings** — School name, department, academic session and semester are editable through the admin settings panel.
- **Progressive Web App (PWA)** — Offline-capable, installable on mobile devices via a service worker and web manifest.

---

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8+ (no framework) |
| Database | MySQL (PDO) |
| Frontend | Bootstrap 5, Vanilla JS |
| AI / Biometrics | face-api.js (browser-side inference) |
| PDF Reports | FPDF (PHP) |
| Auth | PHP Sessions + BCrypt password hashing |
| PWA | Service Worker + Web App Manifest |

---

## Project Structure

```
smartAttend/
├── admin/              # Admin portal pages (students, lecturers, courses, settings)
├── api/                # AJAX endpoints (attendance marking, student descriptor fetch)
├── assets/
│   ├── css/            # Bootstrap, Bootstrap Icons, custom styles
│   ├── js/             # Bootstrap JS, face-api.js, camera engine, app helpers
│   └── models/         # Pre-trained face-api.js model weight files
├── includes/           # Shared PHP helpers (auth, db, header, footer, nav)
├── lecturer/           # Lecturer portal (dashboard, session scanner, attendance logs)
├── reports/            # PDF report generator
├── student/            # Student portal (dashboard, profile, attendance history)
├── uploads/            # Student passport photos and face captures
│   └── students/
│       ├── passport/
│       └── face/
├── index.php           # Login page (all roles)
├── manifest.json       # PWA manifest
└── service-worker.js   # PWA offline cache handler
```

---

## Setup Instructions

### Requirements
- PHP 8.0 or higher
- MySQL 5.7+ / MariaDB
- A modern browser with webcam access (Chrome recommended)

### Steps

1. **Clone the repository**
   ```bash
   git clone https://github.com/YOUR_USERNAME/smartAttend.git
   cd smartAttend
   ```

2. **Create a MySQL database**
   ```sql
   CREATE DATABASE smart_attend CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. **Import the database schema**
   - Import `database/schema.sql` into your MySQL database using phpMyAdmin or the CLI:
     ```bash
     mysql -u root -p smart_attend < database/schema.sql
     ```

4. **Configure the database connection**
   - Copy `includes/db.example.php` to `includes/db.php` and fill in your credentials:
     ```php
     define('DB_HOST', 'localhost');
     define('DB_NAME', 'smart_attend');
     define('DB_USER', 'root');
     define('DB_PASS', '');
     ```

5. **Download AI model weights**
   - The face recognition model weight files are too large for GitHub. Download them separately and place them in `assets/models/`:
     - `tiny_face_detector_model-weights_manifest.json` + `shard1`
     - `face_landmark_68_model-weights_manifest.json` + `shard1`
     - `face_recognition_model-weights_manifest.json` + `shard1` + `shard2`
   - Source: [https://github.com/justadudewhohacks/face-api.js/tree/master/weights](https://github.com/justadudewhohacks/face-api.js/tree/master/weights)

6. **Start the server**
   ```bash
   php -S localhost:8000
   # Or use XAMPP Apache and place the folder in htdocs/
   ```

7. **Login**
   - Open `http://localhost:8000` in your browser.
   - Default admin credentials:
     - **Username:** `admin`
     - **Password:** `admin123`
   - Change the admin password immediately after first login.

---

## Mobile Testing

To test on a mobile phone on the same Wi-Fi network:

1. Run the server bound to all interfaces:
   ```bash
   php -S 0.0.0.0:8000
   ```
2. Find your computer's local IP (`ipconfig` on Windows).
3. Open `http://YOUR_LOCAL_IP:8000` on your phone browser.

> **Note:** Camera access requires a secure context (`https`) on mobile. For local testing on Android Chrome, enable the `unsafely-treat-insecure-origin-as-secure` flag in `chrome://flags`. For cross-device testing including iPhone, use [ngrok](https://ngrok.com/) to get a free HTTPS tunnel.

---

## Default Roles

| Role | How to create |
|---|---|
| Admin | Pre-seeded in the database |
| Lecturer | Created by Admin via the Lecturers panel |
| Student | Registered by Admin via the Students panel |

---

## License

This project was developed for academic purposes (ND Final Year Project). You are free to study and adapt it for educational use.
