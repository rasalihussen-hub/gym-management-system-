<<<<<<< HEAD
# Gym Management System – Adama, Ethiopia

A complete, full-stack Gym Management System built with **HTML5, CSS3, Vanilla JavaScript, PHP (PDO), and MySQL** for XAMPP.

## Features
- **Admin Dashboard**: Live MySQL KPIs (total/active/expired members, expiring soon, today's attendance, daily/monthly/annual revenue) + Chart.js analytics.
- **Member Management**: Register, edit, search, filter, suspend/reactivate, profile photos, emergency contacts, and auto-generated QR passes.
- **Subscription Management**: Daily (1 day), Monthly (30 days), and Annual (365 days) plans in **ETB**, automatic expiration calculation, renewals, and history.
- **Automatic Expiration & Notifications**: Stored procedure `update_expired_subscriptions()` + deduplicated alerts for 7 days, 3 days, today, and expired memberships.
- **Payments & Printable Receipts**: Cash, Telebirr, CBE Birr, Bank Transfer; confirmation workflow; unique transaction IDs & printable/PDF receipt numbers.
- **QR Code Check-In & Attendance**: Camera QR scanner (`html5-qrcode`) + manual check-in, backend validation, duplicate check-in prevention with admin override, and check-out tracking.
- **Member Portal**: Separate login (`Member ID` or `Phone` + registered phone number), personal QR pass, subscription status, payment history, attendance history, and announcements.
- **Analytics & Reports**: Date-filtered business analytics, CSV exports, and print-ready reports.

## XAMPP Setup Instructions
1. Copy the `gym-management` folder to `C:\xampp\htdocs\gym-management`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`), create or import `database/gym_management.sql`.
4. Open `http://localhost/gym-management/` in your browser.

## Default Admin Login
- **URL**: `http://localhost/gym-management/login.php`
- **Username**: `admin`
- **Password**: `Admin@1234`
*(Change your password immediately after logging in via **Settings → Change My Password**.)*

## External CDN Libraries Used
- **Chart.js v4.4.0** (interactive dashboard & analytics charts)
- **QRCode.js v1.0.0** (member QR code generation)
- **html5-qrcode v2.3.8** (camera QR code scanning)
=======
# gym-management-system-
A gym management website is a web-based system that helps gym owners run daily operations in one place. It handles member registration, subscription plans, payments, attendance tracking, trainer assignment and class scheduling. Members can view their plans, book sessions and pay online, while administrators monitor memberships and generate reports.
>>>>>>> 7124e950dafc0e5e28b5075bc905fded21342071
