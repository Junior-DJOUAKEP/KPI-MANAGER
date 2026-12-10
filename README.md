# KPI Manager

**Employee performance management, from KPI design to signed evaluation sheets.**

KPI Manager is a self-hosted web application that lets a company define KPI sheets per job, run monthly / quarterly / yearly evaluation campaigns, collect employee results with supporting evidence, and route every evaluation through an electronically signed validation workflow (employee → manager → management). Scores are computed automatically, and dashboards show how teams and business units perform over time.

It is built as a **white-label product**: each client gets its own installation, with its own logo, brand colour, rating scale and validation rules, all configured from the admin panel without touching the code.

![PHP](https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952B3?logo=bootstrap&logoColor=white)
![Chart.js](https://img.shields.io/badge/Chart.js-charts-FF6384?logo=chartdotjs&logoColor=white)
![Languages](https://img.shields.io/badge/UI-French%20%7C%20English-1d4ed8)
![License](https://img.shields.io/badge/license-All%20rights%20reserved-red)

![Dashboard](screenshots/dashboard.png)

---

## Features

### KPI sheets
- One KPI sheet per job or team, with any number of indicators and weights (total checked against 100).
- Three measure types:
  - **Direct value**: the employee enters the result (revenue, number of clients, tickets closed…).
  - **Formula**: the result is computed from several inputs, e.g. `signed / sent * 100`. Formulas are parsed by a sandboxed engine (no `eval`), validated when saved, and their input fields are generated automatically.
  - **Qualitative**: a 1–5 rating (self-assessment, adjusted by the manager).
- Direction per indicator: *higher is better* or *lower is better* (delays, costs, error rates).
- Optional mandatory evidence per indicator.
- Duplicate, archive or reorder sheets and indicators.

### Campaigns
- Monthly, quarterly, half-yearly or yearly campaigns with a deadline.
- Assign a sheet to a whole business unit, a job title, selected employees or everyone.
- Each evaluation keeps a **snapshot** of the sheet, so editing a sheet never changes past results.
- One-click reminders to employees who have not submitted.

### Evaluation workflow
- Statuses: draft → submitted → returned for correction → approved by manager → validated.
- **1 or 2 validation levels** (manager only, or manager + management), set per installation.
- Live score preview while the employee types (same engine as the server).
- Supporting documents (PDF, images, Office files) with extension, size and MIME checks, downloadable only by authorised users.
- Managers can return an evaluation with a comment, add notes per indicator and adjust qualitative ratings.
- Full history of every action, plus in-app notifications.

### Electronic signature
- Drawn signature (mouse, finger or stylus) required at each step: employee submission, manager approval and final validation.
- Users can save a signature in their profile and reuse it.
- Signatures, names and timestamps appear on the **printable A4 evaluation sheet** (print or save as PDF).

### Scoring
- Achievement = result / target (or target / result for *lower is better*), capped at a configurable maximum (default 120 %).
- Points = achievement × weight; total normalised to 100.
- Configurable rating scale (default: Excellent ≥ 90, Very good ≥ 75, Satisfactory ≥ 60, Needs improvement ≥ 40, Insufficient).

### Dashboards and reports
- Role-based dashboard: campaign progress, average score, trend over campaigns, score by business unit, top performers, late evaluations.
- Statistics page: rating distribution, trend, score by unit, weakest KPIs, full ranking.
- CSV exports (Excel-compatible) for evaluations, rankings and the audit log.

### Administration
- Users with roles, managers and business units; CSV bulk import (template provided) with one-time temporary passwords.
- Business units and job titles.
- Branding: company name, logo, primary colour, default language.
- Audit log of sensitive actions (logins, validations, settings, user changes).

### Security
- PDO prepared statements everywhere, CSRF tokens on every form, output escaping.
- Bcrypt password hashing, password strength rules, forced change on first login.
- Account lockout after 5 failed logins, session timeout, session ID regeneration.
- `.htaccess` rules deny direct access to `config/`, `includes/`, `uploads/` and SQL files.
- The installer locks itself once `config/config.php` exists.

---

## Roles

| Role | What they can do |
|---|---|
| **Super administrator** | Everything, including settings, users and the audit log |
| **Administrator (HR)** | KPI sheets, campaigns, users, structure, tracking and statistics |
| **Management** | Final validation, company-wide tracking and statistics |
| **Manager** | Reviews, approves or returns the evaluations of their team; team statistics |
| **Employee** | Fills in and signs their own evaluations, sees their history |

---

## Screenshots

| | |
|---|---|
| ![Login](screenshots/login.png) | ![Evaluation form](screenshots/fill.png) |
| Login page (French / English) | Employee form with live score and signature |
| ![Evaluation](screenshots/evaluation.png) | ![Print sheet](screenshots/print-sheet.png) |
| Validated evaluation with the three signatures | Printable A4 sheet |
| ![KPI sheet](screenshots/kpi-sheet.png) | ![Campaign](screenshots/campaign.png) |
| KPI sheet editor (formulas, weights) | Campaign assignment |
| ![Tracking](screenshots/tracking.png) | ![Statistics](screenshots/statistics-en.png) |
| Evaluation tracking with filters and export | Statistics (English interface) |
| ![Review](screenshots/review.png) | ![Mobile](screenshots/mobile.png) |
| Manager review queue | Responsive layout |

---

## Requirements

- PHP 8.0 or later with `pdo_mysql`, `mbstring`, `fileinfo` and `gd` (GD is only needed for the demo data)
- MySQL 5.7+ or MariaDB 10.3+
- Apache with `mod_rewrite` / `.htaccess` support (XAMPP, WAMP, cPanel shared hosting, VPS…)

All front-end libraries (Bootstrap, Bootstrap Icons, Chart.js) are bundled in `assets/vendor`, so the app works offline on a local network.

## Installation

1. Copy the project to your web server, in any folder (the base URL is detected automatically), e.g. `htdocs/kpi-manager`.
2. Create an empty MySQL database (utf8mb4).
3. Open `http://your-server/kpi-manager/install/` and fill in:
   - database connection details,
   - company name and default language,
   - the super administrator account,
   - optionally, **demo data** (business units, users, KPI sheets and three campaigns).
4. The installer creates the tables and writes `config/config.php`, then locks itself.
5. Sign in, then go to **Settings** to upload the logo, set the colour, the validation levels and the rating scale.

> **Demo data:** demo accounts use the password `Demo2026!`. Do not install demo data on a production server, or disable those accounts before going live.

## Typical setup for a new client

1. **Settings**: logo, colour, language, 1 or 2 validation levels, rating scale.
2. **Business units & job titles**.
3. **Users**: create them or import the CSV template; each user is linked to a manager.
4. **KPI sheets**: one per job, with indicators, targets and weights.
5. **Campaign**: create it, assign the sheets, open it. Employees are notified and can start filling in.

## Project structure

```
admin/         users, structure, settings, audit log
assets/        CSS, JS (signature pad, live scoring), bundled vendor libraries
config/        config.php (generated, git-ignored) and config.example.php
evaluations/   my evaluations, form, review, view, tracking, evidence, print sheet
includes/      bootstrap, authentication & permissions, scoring engine, workflow, layout
install/       installer, database schema, demo data
kpi/           KPI sheets and campaigns
reports/       statistics
uploads/       supporting documents (protected)
```

---

## Author

Designed and developed by **Ing. DJOUAKEP DIEKEP Junior**, freelance web and mobile developer based in Douala, Cameroon.

- GitHub: [@Junior-DJOUAKEP](https://github.com/Junior-DJOUAKEP)
- LinkedIn: [Junior Djouakep Diekep](https://www.linkedin.com/in/junior-djouakep-diekep-6233591b2)
- WhatsApp: [+237 680 03 24 38](https://wa.me/237680032438)

Want KPI Manager for your company (installation, customisation, training or a custom module)? Get in touch.

## License

© 2026 Junior DJOUAKEP DIEKEP. **All rights reserved.** This repository is published as a portfolio showcase. Using, copying, modifying, redistributing or reselling this software requires the author's written permission. See [LICENSE](LICENSE).
