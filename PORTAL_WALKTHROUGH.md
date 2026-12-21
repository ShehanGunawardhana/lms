# EduPortal LMS — Complete From-Scratch Walkthrough & Manual Testing Guide

This guide explains everything from zero: how to install and start the site locally, how every subsystem in the portal works end-to-end, what demo accounts and sample data are seeded, which URLs belong to each user role, and how to test every workflow manually to check business logic and uncover bugs.

---

## 1. Current Implementation Status

All **core application phases (`Phase 0` through `Phase 16`)** are implemented in this repository. Only two non-blocking items remain unchecked in `README.md`:

- **Deferred (`*(Later)*`):** `T-8.6` — Offline scan queue that syncs when the connection returns.
- **Future (`Phase 17`):** `T-17.1` to `T-17.5` — Post-MVP enhancements (advanced analytics, automated payment gateway integration, native mobile wrapper, etc.).

Everything else — authentication, 2FA, parent registration & approval, public inquiry/application, nursery + institute classes, academic calendar & rollover, QR ID cards & reprints, attendance scanning, cashier fee desk & receipts, printing station & quotas, nursery daily activities, learning materials, homework submissions & teacher grading, question bank, scheduled & live quizzes, 1:1 chat & chat audit, announcements & notifications, audit logs, backups, and privacy export/erasure — is ready for manual testing.

---

## 2. How to Set Up & Visit the Site (From Scratch)

### Option A — Quickest Local Setup (SQLite, already configured in `.env`)

Your local `.env` is configured to run out-of-the-box with SQLite (`DB_CONNECTION=sqlite`), `APP_ENV=local`, and database-backed sessions (`SESSION_DRIVER=database`).

If starting completely from scratch on a fresh machine (or resetting everything):

```powershell
# 1. Install PHP & Node dependencies, create .env, generate key, migrate, and build assets
composer setup

# 2. (Optional) Wipe and re-create all tables cleanly + seed base roles/settings + demo data
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoDataSeeder
```

If your database is already migrated and you only want to load or refresh the demo dataset cleanly (idempotent — safe to run repeatedly):

```powershell
php artisan db:seed --class=DemoDataSeeder
```

### Starting the Site

Run the built-in asset build once (or run Vite in watch mode during development), then start the Laravel web server:

```powershell
# Build frontend assets once (CSS/JS via Vite)
npm run build

# Start the web server
php artisan serve --host=127.0.0.1 --port=8000
```

Then open your browser and visit:

> **http://127.0.0.1:8000**

### Optional Background Processes (Needed for Queued Emails / Live Real-Time Events)

`composer dev` starts Vite, the queue listener, logs (`pail`), and `php artisan serve` together. Or run them individually in separate terminals when testing background features:

```powershell
# Processes queued jobs (notifications, antivirus scan jobs, bulk imports/exports, live events)
php artisan queue:listen --tries=1 --timeout=0

# Optional: WebSocket server for real-time Chat / Live Quiz broadcasts (Laravel Reverb)
php artisan reverb:start
```

---

## 3. Demo Accounts & How Login + 2FA Works

Every seeded demo account uses the default password from `config/portal.php`:

- **Default Password for ALL seeded users:** `password`

### Special Local 2FA Behavior

Staff accounts with 2FA enabled (`admin`, `cashier`, `printing`, `marshal`) normally require a 6-digit TOTP authenticator code. Because `.env` sets `APP_ENV=local`, the `/two-factor-challenge` screen automatically displays a **Dev bypass code: `000000`** helper banner with a **`Fill 000000`** button:

- Click **`Fill 000000`** (or type `000000`) and submit to bypass 2FA cleanly while testing locally.
- **`superadmin@portal.local`** intentionally starts without 2FA configured so you can test the forced first-login 2FA enrollment screen (`/user/two-factor-setup`).

### Complete Table of Seeded Demo Accounts

| Role | Name | Email | Password | 2FA Behavior on Login | Default Landing Page |
|---|---|---|---|---|---|
| **Super Admin** | Super Admin | `superadmin@portal.local` | `password` | Redirects to `/user/two-factor-setup` to enroll | `/admin/dashboard` (after 2FA) |
| **Admin** | Portal Admin | `admin@portal.local` | `password` | Enter **`000000`** (Dev bypass button) | `/admin/dashboard` |
| **Teacher (Nursery)** | Ms. Clara Fernando | `teacher@portal.local` | `password` | Direct login (no 2FA challenge) | `/teacher/dashboard` |
| **Lecturer (Institute)** | Dr. Arjuna Silva | `lecturer@portal.local` | `password` | Direct login (no 2FA challenge) | `/teacher/dashboard` |
| **Parent (Approved)** | Nadia Perera | `parent@portal.local` | `password` | Direct login | `/parent/dashboard` |
| **Parent (Pending)** | Roshan Jayawardena | `pending.parent@portal.local` | `password` | Direct login -> locked on awaiting screen | `/awaiting-approval` |
| **Student** | Maya Perera | `student@portal.local` | `password` | Direct login | `/student/dashboard` |
| **Cashier** | Kamal Jayasinghe | `cashier@portal.local` | `password` | Enter **`000000`** (Dev bypass button) | `/cashier/dashboard` |
| **Printing Staff** | Ruwan Kumara | `printing@portal.local` | `password` | Enter **`000000`** (Dev bypass button) | `/printing/dashboard` |
| **Attendance Marshal** | Suresh Bandara | `marshal@portal.local` | `password` | Enter **`000000`** (Dev bypass button) | `/attendance/dashboard` |

---

## 4. What Demo Data Is Pre-Seeded (`DemoDataSeeder`)

Running `php artisan db:seed --class=DemoDataSeeder` creates a connected dataset spanning both the Nursery and Institute modules:

- **Institution Profile:** `Premier Learning Institute & Nursery` (`slug: premier-academy`)
- **Academic Structure:**
  - Academic Year: `2026 Academic Year` (`2026-AY`)
  - Term: `Term 1`
  - Cohort / Batch: `2026 Cohort A` (`BATCH-2026-A`)
- **Classes:**
  1. **Nursery Group:** `Sunshine Playgroup` — Monthly fee: `LKR 4,500`, assigned to `Ms. Clara Fernando` (`teacher@portal.local`).
  2. **Institute Class:** `A/L Physics — Theory & Practicals` — Monthly fee: `LKR 6,000`, assigned to `Dr. Arjuna Silva` (`lecturer@portal.local`), with weekly recurring schedules plus today's live session (`Kinematics & Motion Graphs`, `09:00:00–11:00:00`).
- **Students & QR Cards:**
  1. **Oliver Perera (`STU-26-1001`)** — Enrolled in `Sunshine Playgroup` (Nursery), linked to `parent@portal.local` (Nadia Perera). Includes an active QR card token, emergency contact, and authorized pickup contact.
  2. **Maya Perera (`STU-26-1002`)** — Enrolled in `A/L Physics — Theory & Practicals` (Institute), linked to both `parent@portal.local` (her mother) and her own login account `student@portal.local`. Includes an active QR card token.
- **Pending Parent Registration (for Admin Approval testing):**
  - **Roshan Jayawardena (`pending.parent@portal.local`)** — Status `'pending'`, with child registration for **Liam Jayawardena** awaiting Admin approval at `/admin/approvals/parents`.
- **Learning Content, Homework & Interactive Quiz:**
  - **Nursery Activity:** `Rainbow Color Sorting Craft` (for Oliver in `Sunshine Playgroup`).
  - **Course Materials (in `A/L Physics`):**
    - `Physics Module 01: Kinematics Handout` (`is_printable = true`, access: `paid_only`)
    - `Course Syllabus & Study Guide (Preview)` (access: `preview`)
  - **Homework Assignment:** `Kinematics Problem Set #1` (student `Maya` can upload a submission; `Dr. Arjuna Silva` can review/grade it).
  - **Quiz with Seeded Questions:** `Units & Measurements Quick Check` containing 2 Single Choice questions (`SI Unit of Force` and `Vector Quantity Example`, 5 marks each) ready for `Maya` (`student@portal.local`) to take immediately.
- **Fees, Receipts & Attendance:**
  - **Paid Fee:** Maya Perera — `A/L Physics — Theory & Practicals` (`DEMO-REF-PAID-01`, receipt `RCP-2026-DEMO-0001`). This unlocks `paid_only` handouts and printing for Maya!
  - **Pending Fee:** Oliver Perera — `Sunshine Playgroup` (`DEMO-REF-PENDING-02`). Ready for the **Cashier** (`cashier@portal.local`) to verify/collect!
  - **Attendance Record:** Maya marked `Present` in today's session.
- **Communication:**
  - **Pinned Announcement:** `Welcome to Premier Learning Institute & Nursery`
  - **Starter 1:1 Chat Threads:**
    - `Ms. Clara Fernando` <-> `Nadia Perera` (about Oliver in `Sunshine Playgroup`)
    - `Dr. Arjuna Silva` <-> `Maya Perera` (about `A/L Physics — Theory & Practicals`)

---

## 5. How the Portal Works (End-to-End Architecture)

The LMS runs a **dual-mode institution model** controlled by feature toggles (`config/portal.php` and `/admin/settings`): **Nursery Mode** (early childhood groups, pickup safety, daily activity logs) and **Institute Mode** (tuition/academy classes, materials, homework, quizzes, paid-gated printing).

### A. Onboarding & Enrollment Flow
1. **Public Visitors (`/`, `/classes`, `/lecturers`, `/apply`)** browse public classes/lecturer portfolios and submit an inquiry or class application without logging in.
2. **Parents (`/register`)** register themselves along with one or more children. Their account enters `'pending'` status and sees `/awaiting-approval` until an **Admin** reviews it at `/admin/approvals/parents`.
3. **Upon Admin Approval:** Student numbers (`STU-26-XXXX`), active **QR Tokens** (`LP1....`), and **Student Activation Codes** (for Institute students) are generated automatically.
4. **Institute Students (`/student/activate`)** claim their student account using their student number + activation code so they can log in independently, while **Nursery children** are managed strictly through their **Parent** account (`/parent/dashboard`).

### B. Fee & Receipt Flow (Cashier & Admin)
1. Monthly class fees or manual invoices appear under `/finance/unpaid` (Cashier) and `/student/fees` (Parent / Student).
2. **Parents/Students** can upload bank-transfer payment slips or view fee statuses; **Cashiers** verify slips or record cash payments at `/finance/payments`.
3. Free cards / fee waivers / sibling discounts are managed at `/admin/free-cards` and `/finance/discounts`.
4. Confirming a payment issues a numbered **Receipt (`RCP-...`)** and immediately unlocks:
   - `paid_only` downloadable PDFs/videos in the class
   - Counter printing eligibility at the **Printing Station**

### C. QR Card & Counter Operations (Attendance & Printing Stations)
1. Each enrolled student has a digital **QR ID Card** viewable under `/student/profile` (or `/students/{student}/profile` for Admin/Parents) and printable as a PDF card.
2. Lost/damaged cards can be revoked and reissued via `/admin/reprints` (or `/students/{student}/reprint-logs`), immediately invalidating the old QR token.
3. **Attendance Station (`/station/attendance`):** The **Attendance Marshal** (or Admin) scans a student's QR code via webcam or pastes/types the QR payload for a scheduled session. The system evaluates attendance timing windows (`late_after_min`), checks optional unpaid blocks (`block_if_unpaid`), logs `Present`/`Late`, and triggers parent arrival alerts. Manual overrides live at `/admin/attendance/manual`.
4. **Printing Station (`/station/printing`):** **Printing Staff** scan the student's QR code, confirm **fee payment status** for the class, check monthly print quota (`max_per_material_per_month`), and log a handed-out physical copy of `is_printable` materials.

### D. Teaching, Nursery Activities, Homework & Quizzes
- **Nursery Teachers (`/teacher/activities`):** Log daily photos, notes, mood/meals/milestones per child (`Oliver Perera`) visible to the parent on `/parent/activities` and `/parent/progress`.
- **Institute Lecturers:**
  - Upload preview or paid-gated **Materials** (`/teacher/materials`) — including chunked video/file uploads (subject to antivirus scanning when enabled) and printable PDFs.
  - Create **Assignments** (`/teacher/assignments`) and grade student file/text submissions.
  - Build reusable questions in the **Question Bank** (`/teacher/question-bank`), assemble **Quizzes** (`/teacher/quizzes`), grade short/essay responses (`/teacher/quizzes/grading`), and host **Live Quizzes**.
- **Students (`/quizzes`, `/student/live-quiz`):** Take scheduled quizzes or join live classroom quizzes (requires active session check-in when `PORTAL_QUIZ_LIVE_REQUIRE_CHECKIN=true`).

### E. Communication, Governance & Operations
- **1:1 Chat (`/chat`):** Scoped by class context (e.g., Teacher <-> Parent, Lecturer <-> Student). Admins can inspect chat history for safeguarding/compliance at `/admin/chat-audit`.
- **Announcements (`/announcements` & `/admin/announcements`) & Notifications (`/notifications`):** Role/class-targeted notices plus configurable templates (`/admin/notification-templates`).
- **System Controls (Admin / Super Admin):** Audit logs (`/admin/audit`), backups (`/admin/backups`), CSV bulk import/export (`/admin/bulk-data`), system settings (`/admin/settings`), and GDPR/privacy export & anonymization tools (`/admin/privacy`, `/privacy/export/self`).

---

## 6. All Portal URLs by User Role

Base URL: `http://127.0.0.1:8000`

### Public & Authentication Routes (No Login Required / Entry)
- `/` — Public landing / portal home
- `/about` — About the institution & dual Nursery/Institute model
- `/classes` — Public course & class catalog
- `/lecturers` — Public lecturer & teacher portfolios
- `/apply` — Public admission / class inquiry & application form
- `/login` — Login screen (email + password)
- `/register` — Parent + child registration form
- `/student/activate` — Institute student self-activation using activation code
- `/two-factor-challenge` — 2FA prompt (`000000` dev bypass shown in `local` env)
- `/user/two-factor-setup` — 2FA enrollment screen (Super Admin starts here)
- `/awaiting-approval` — Waiting screen shown to unapproved parents (`pending.parent@portal.local`)
- `/offline` — PWA offline fallback page
- `/dashboard` — Automatic role-based redirect router

### Super Admin & Admin (`admin@portal.local` / `superadmin@portal.local`)
- `/admin/dashboard` — Admin overview & KPIs
- `/admin/approvals/parents` — Review pending parent & child registrations
- `/admin/nursery/students` — Nursery-specific student roster & parent/pickup overview
- `/admin/students` — Full student directory (`Admin`/`Cashier`/`PrintingStaff`/`AttendanceMarshal`)
- `/admin/users` — Manage staff, parents, roles, permissions, account status
- `/admin/teachers/invite` — Invite new teachers / lecturers
- `/admin/portfolios` — Approve/edit teacher public portfolios
- `/admin/academics` — Academic years, terms, and batches/cohorts
- `/admin/academics/rollover` — End-of-term / end-of-year student batch rollover
- `/admin/classes` — Create/edit Nursery groups & Institute classes + timetables
- `/admin/free-cards` — Issue or revoke fee-waiver / free cards
- `/admin/reprints` — QR ID card reprint queue & fee/audit logs
- `/admin/attendance/manual` — Manual attendance marking & corrections
- `/admin/attendance/reports` — Attendance analytics & exports
- `/admin/printing/reports` — Printing counter logs & usage reports
- `/admin/announcements` — Manage institution-wide & targeted announcements
- `/admin/reports` — Finance, enrollment, and cross-module reports
- `/admin/bulk-data` — Bulk CSV imports & exports
- `/admin/audit` — System activity & security audit log
- `/admin/chat-audit` — Read-only private chat compliance audit
- `/admin/notification-templates` — Customize email/notification templates
- `/admin/settings` — Portal configuration, modules (Nursery/Institute toggles), rules
- `/admin/backups` — Database/file backups download & creation
- `/admin/privacy` — Data retention, user data export, and erasure/anonymization tools

### Teacher & Lecturer (`teacher@portal.local` / `lecturer@portal.local`)
- `/teacher/dashboard` — Teacher/Lecturer workspace overview
- `/teacher/portfolio` — Edit own public bio/portfolio profile
- `/teacher/applications` — Review applicant inquiries for assigned classes
- `/teacher/activities` — Log Nursery daily activities & child updates
- `/teacher/materials` — Upload handouts, videos & printable class PDFs
- `/teacher/assignments` — Create homework assignments & review student submissions
- `/teacher/question-bank` — Manage reusable quiz questions & MCQ options
- `/teacher/quizzes` — Create/publish scheduled & live quizzes
- `/teacher/quizzes/grading` — Manually grade essay/short-answer quiz attempts

### Parent (`parent@portal.local`)
- `/parent/dashboard` — Children overview (Oliver in Nursery + Maya in Institute)
- `/parent/activities` — Nursery daily activity feed for children
- `/parent/progress` — Child progress, grades, and attendance summaries
- `/parent/safety` — Manage emergency contacts & authorized nursery pickup persons
- `/student/fees` — View invoices, upload payment slips, download receipts

### Student (`student@portal.local`)
- `/student/dashboard` — Student home, upcoming schedule, quick links
- `/student/profile` — Profile, enrolled classes, QR ID card & card download
- `/student/materials` — View/download preview & paid-unlocked study materials
- `/student/assignments` — View homework & upload solutions
- `/quizzes` — View & attempt published quizzes
- `/student/live-quiz` — Join active classroom live quiz sessions
- `/student/fees` — View own fees, upload payment slips, download receipts

### Operations Staff (Cashier, Printing Staff, Attendance Marshal)
- **Cashier (`cashier@portal.local`):**
  - `/cashier/dashboard` — Daily fee collection & verification overview
  - `/finance/payments` — Record cash payments & verify uploaded slips
  - `/finance/unpaid` — Overdue & pending fee queue (`Oliver Perera` is pending here!)
  - `/finance/discounts` — Sibling/merit discount rules
  - `/finance/reports` — Revenue & receipt reports
- **Printing Staff (`printing@portal.local`):**
  - `/printing/dashboard` — Counter printing overview
  - `/station/printing` — QR-based handout counter verification & quota tracking
- **Attendance Marshal (`marshal@portal.local`):**
  - `/attendance/dashboard` — Today's sessions & live check-in counts
  - `/station/attendance` — Webcam/manual QR check-in scanner for class sessions

### Shared Logged-In Pages (All Verified Roles)
- `/chat` — Private 1:1 class-scoped messaging
- `/announcements` — View announcements feed
- `/notifications` — In-app notification inbox & Web Push preferences
- `/user/profile` — Password, personal info & 2FA settings
- `/privacy/export/self` — Self-service personal data archive export

---

## 7. Step-by-Step Manual Testing & Bug-Hunting Checklist

Use this walkthrough to test every major logic chain in sequence:

1. **Test Public Flow:**
   - Open `/` -> browse `/classes` and `/lecturers` -> submit a test inquiry on `/apply`.
2. **Test Parent Approval & Student ID Generation (Admin):**
   - Log in as `admin@portal.local` (`password`, click **`Fill 000000`** on 2FA).
   - Go to `/admin/approvals/parents`. You will see **Roshan Jayawardena (`pending.parent@portal.local`)** and child **Liam Jayawardena**.
   - Approve Roshan -> check `/admin/students` to verify Liam receives a `STU-26-XXXX` ID, QR card, and activation code.
3. **Test Cashier Fee Payment & Unlocks (`Oliver Perera`):**
   - Log in as `cashier@portal.local` (`password`, **`000000`**).
   - Visit `/finance/unpaid` -> locate Oliver's pending payment (`DEMO-REF-PENDING-02`, `LKR 4,500`) and record/confirm payment -> verify a receipt number is issued.
4. **Test Attendance & Printing Stations (`Maya Perera`):**
   - First log in as `student@portal.local` (`password`) -> open `/student/profile` -> view/copy Maya's QR code string (`LP1....`) from her ID Card tab.
   - Switch to `marshal@portal.local` (`password`, **`000000`**) -> open `/station/attendance` -> select today's `A/L Physics` session (`Kinematics & Motion Graphs`, `09:00:00–11:00:00`) -> scan/paste Maya's QR code to verify duplicate-scan protection (since Maya is already seeded as `Present` for this session) or test recording/correcting attendance at `/admin/attendance/manual`.
   - Switch to `printing@portal.local` (`password`, **`000000`**) -> open `/station/printing` -> paste Maya's QR code -> confirm Maya's paid status grants 1 print of `Physics Module 01: Kinematics Handout`, and trying a 2nd print hits the monthly limit (`max_per_material_per_month = 1`).
5. **Test Student Quiz, Materials & Homework (`Maya Perera`):**
   - As `student@portal.local`:
     - Check `/student/materials` -> confirm both the `preview` syllabus and `paid_only` Kinematics Handout are downloadable.
     - Check `/student/assignments` -> submit a test file/note for `Kinematics Problem Set #1`.
     - Check `/quizzes` -> open `Units & Measurements Quick Check` and submit answers to the 2 seeded physics questions (`Newton (N)` / `Velocity`).
6. **Test Teacher & Nursery Workflows:**
   - Log in as `lecturer@portal.local` (`password`) -> inspect `/teacher/applications`, grade Maya's homework under `/teacher/assignments`, inspect quiz results under `/teacher/quizzes/grading`, and reply in `/chat`.
   - Log in as `teacher@portal.local` (`password`) -> add a new daily update under `/teacher/activities` for `Oliver Perera` -> log in as `parent@portal.local` (`password`) to confirm it shows on `/parent/activities` and inspect Oliver's emergency/pickup contacts on `/parent/safety`.
7. **Test Super Admin 2FA Setup & System Tools:**
   - Log in as `superadmin@portal.local` (`password`) -> verify you are forced onto `/user/two-factor-setup` before accessing `/admin/dashboard` -> after enabling 2FA, inspect `/admin/audit`, `/admin/chat-audit`, `/admin/backups`, and `/admin/settings`.
