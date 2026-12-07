# 🎓 Institute & Nursery Learning Portal

> One portal for any educational institution, from a **nursery** to a large **institute or university**. Teachers and lecturers publish activities, lectures and quizzes. Parents and students submit work and take quizzes. The institute runs **QR attendance**, **monthly fee slips** and a **controlled printing counter**.

**Status:** 🚧 Not started  ·  **Build method:** one task at a time with Antigravity  ·  **Master checklist:** [Section 20](#20-master-implementation-checklist)

---

## 📑 Table of Contents

0. [Instructions for the AI agent (read first)](#0-instructions-for-the-ai-agent-read-first)
1. [Project overview](#1-project-overview)
2. [Design principles](#2-design-principles)
3. [Tech stack](#3-tech-stack)
4. [Roles and permissions](#4-roles-and-permissions)
5. [Registration and approval workflows](#5-registration-and-approval-workflows)
6. [Nursery module](#6-nursery-module)
7. [Institute module](#7-institute-module)
8. [Assignments](#8-assignments)
9. [Quiz engine](#9-quiz-engine)
10. [File upload and media rules](#10-file-upload-and-media-rules)
11. [Private chat](#11-private-chat)
12. [Notifications](#12-notifications)
13. [Admin panel and reports](#13-admin-panel-and-reports)
14. [Security, privacy and child safety](#14-security-privacy-and-child-safety)
15. [Non-functional requirements](#15-non-functional-requirements)
16. [Data model](#16-data-model)
17. [Project structure](#17-project-structure)
18. [Local setup](#18-local-setup)
19. [Configuration (settings and defaults)](#19-configuration-settings-and-defaults)
20. [Master implementation checklist](#20-master-implementation-checklist)
21. [Testing strategy](#21-testing-strategy)
22. [Progress log and blockers](#22-progress-log-and-blockers)
23. [Assumptions and open decisions](#23-assumptions-and-open-decisions)

---

## 0. 🤖 Instructions for the AI agent (read first)

This README is the **single source of truth**. Follow it exactly.

### Working rules

1. **Read the whole README once** before writing any code.
2. **Work strictly in order** through the [Master Implementation Checklist](#20-master-implementation-checklist). Do **one task at a time**. Never start a task while an earlier task is unticked.
3. For each task, do this loop:
   1. Read the spec sections the task points to.
   2. Implement it completely: migration, model, policy, service/action, Livewire component or controller, views, routes, seeder if needed.
   3. Write tests (see [Section 21](#21-testing-strategy)).
   4. Run `./vendor/bin/sail composer qa` (Pest + Pint + Larastan). Everything must pass.
   5. Smoke-test in the browser on a phone-sized viewport.
   6. Change `- [ ]` to `- [x]` for that task in this file.
   7. Add one line to the [Progress log](#22-progress-log-and-blockers).
   8. Commit: `feat(T-3.2): short description`.
   9. Pick the next unticked task.
4. **Do not add features that are not in this file** and do not remove any. If something is unclear or missing, write it under *Blockers* and take the safest interpretation.
5. **Nothing is hard-coded.** Limits, windows, grace days and file types come from [Settings](#19-configuration-settings-and-defaults).
6. **Security rules in [Section 14](#14-security-privacy-and-child-safety) are mandatory.** Every route and Livewire action is protected by a Policy that checks the *object*, not just the role.
7. **Free and open-source tools only.** The project must run locally without any paid service or API key.
8. **Multi-institution ready.** Every business table has `institution_id` and its model uses the `BelongsToInstitution` trait (global scope). The first release runs one institution.
9. **All user-visible text uses translation keys** (`__('...')`), never raw strings in views.
10. **Mobile first.** Design every screen for a 360 px wide phone first, then enlarge.
11. **Never store uploads under `public/`.** All files go through `FileService` ([Section 10](#10-file-upload-and-media-rules)).
12. **Keep controllers and Livewire components thin.** Business logic lives in `app/Services` and `app/Actions`.
13. If a task is too large, split it into sub-tasks (`T-3.6a`, `T-3.6b`) in the checklist instead of leaving it half done.

### Definition of Done (every task)

- [ ] Feature works as specified, including the rules listed in the spec.
- [ ] Policies and permission checks in place; a user of another role or another family gets `403`.
- [ ] Validation with clear error messages (translated).
- [ ] Feature tests written and passing; edge cases covered.
- [ ] `composer qa` passes (tests, Pint, Larastan).
- [ ] No N+1 queries on list pages (use eager loading).
- [ ] Sensitive actions write to the audit log.
- [ ] Checklist ticked, progress log updated, commit made.

---

## 1. 📘 Project overview

This is **not a full LMS**. It is a focused portal in which teachers and lecturers publish content, and parents or students use it, submit work and interact with the institution.

It has two modules on one shared core. An institution switches modules on or off depending on its type.

| Module | For | What it does |
|---|---|---|
| **Core** | Everyone | Users, roles, approvals, classes, files, assignments, quizzes, notifications, admin panel |
| **Nursery** | Nurseries, kindergartens | Teachers post activities (often YouTube videos) with extra materials and deadlines. Parents do them with the child and upload results. Teacher quizzes with pictures and matching. |
| **Institute** | Tuition institutes, colleges, universities | Pre-scheduled classes, student ID with QR code, QR attendance, monthly fee payment by slip upload, fee-gated lecture materials, printing counter, in-class MCQs, online papers, private student-lecturer chat, lecturer portfolios |

### Feature summary

- **Teachers/lecturers** are registered by admins. They publish activities, lecture materials, assignments, quizzes and online papers, and keep a public portfolio.
- **Parents** (nursery) register and are approved by an admin. They open activities, follow instructions, upload, edit, delete and re-upload work before the deadline, and do quizzes with their child.
- **Students** (institute) apply for classes from lecturer portfolios. The lecturer approves, and the super admin registers the student with a unique ID and QR code.
- **Attendance** is marked at an Attendance Station by scanning the student's QR code.
- **Fees** are paid monthly per class by uploading a payment slip. An approved slip unlocks that month's lecture materials.
- **Free-card students** are registered by admins and assigned to their classes without fees.
- **Printing:** at the institute's print shop, staff scan the QR, check the student is eligible, print, and mark the item as printed so it cannot be printed twice.
- **Quizzes** support matching (join), tick-the-correct-one, picture answers and more. In-class MCQs run live during a session.
- **Private chat** exists only between a student (or parent) and their own teacher or lecturer. Students can never chat with other students.
- **File uploads** (video, PDF, JPG, PNG, ZIP) are type-verified before upload and limited to **50 MB**.

---

## 2. 🧭 Design principles

1. **One core, switchable modules.** Users, classes, materials, assignments, quizzes and files are shared. Attendance, fees and printing are optional modules.
2. **Guardian-first for minors.** In nursery the parent logs in. In institutes and universities the student logs in. A guardian is linked to one or more children, and a student login is optional.
3. **Tenancy-ready.** Every record carries `institution_id`. One installation can serve several institutions later.
4. **Mobile-first.** Responsive web app, installable as a PWA. Large touch targets, especially for nursery.
5. **Configurable rules.** Grace days, scan windows, late policies and print limits are settings, not constants.
6. **Private by default.** Files, chats and profiles are never public. Every sensitive action is permission-checked and logged.
7. **Simple for parents.** Few screens, clear status labels, big buttons, friendly language.

---

## 3. 🧰 Tech stack

A server-rendered Laravel application. It has few moving parts, suits an agent-driven build and runs entirely on free tools.

### Core stack

| Layer | Choice | Why |
|---|---|---|
| Language | **PHP 8.3+** | Required by current Laravel |
| Framework | **Laravel (latest stable)** | Auth, queues, policies, validation, files, scheduler and notifications built in |
| Frontend | **Blade + Livewire (latest) + Alpine.js** | Server-rendered, interactive without a separate SPA |
| Styling | **Tailwind CSS** (via Vite) | Fast mobile-first UI, consistent theme tokens |
| Database | **MySQL 8** | Relational, well supported |
| Cache / queue / rate limit | **Redis** | Queues for scans, notifications and reports |
| Real-time | **Laravel Reverb** + Laravel Echo | Free, self-hosted WebSockets for chat and live quizzes |
| Auth | **Laravel Fortify** | Headless login, email verification, password reset, two-factor |
| Roles and permissions | **spatie/laravel-permission** | Roles and permissions tables, editable per institution |
| Audit log | **spatie/laravel-activitylog** | Who did what and when |
| Files | Laravel Filesystem, **private local disk** (S3-compatible later) | Files are never public |
| Chunked uploads | **pion/laravel-chunk-upload** + **Resumable.js** | Resumable 50 MB uploads on weak connections |
| Real type check | PHP `fileinfo` + custom magic-byte check | Never trust extension or browser MIME |
| Virus scan | **ClamAV** (Docker) + `sunspikes/clamav-validator` | Scans every upload |
| Images | **intervention/image** | Re-encode images and strip metadata |
| QR generate | **chillerlan/php-qrcode** | Pure PHP, SVG/PNG output |
| QR scan | **html5-qrcode** (camera) and keyboard-wedge USB scanner support | Works on phone, laptop and cheap scanners |
| PDF | **barryvdh/laravel-dompdf** | Receipts, ID cards, reports |
| Import / export | **maatwebsite/excel** | CSV and XLSX import and export |
| Charts | **Chart.js** | Dashboards and reports |
| Mail | SMTP, **Mailpit** in development | Safe local mail testing |
| SMS / WhatsApp | Provider-agnostic channel interfaces, `log` driver first | Plug in a real gateway later |
| Backups | **spatie/laravel-backup** | Scheduled DB and file backups |
| Testing | **Pest**, Livewire testing helpers | Fast, readable tests |
| Code quality | **Laravel Pint**, **Larastan** | Style and static analysis |
| Dev environment | **Docker via Laravel Sail** | MySQL, Redis, Mailpit, ClamAV, Reverb in one command |
| Production (later) | VPS, Nginx, PHP-FPM, Supervisor (queue and Reverb), cron scheduler | Cheap and simple |
| CI (optional) | GitHub Actions | Runs `composer qa` on every push |

### Composer packages

```
laravel/fortify, livewire/livewire, laravel/reverb,
spatie/laravel-permission, spatie/laravel-activitylog, spatie/laravel-backup,
pion/laravel-chunk-upload, sunspikes/clamav-validator, intervention/image,
chillerlan/php-qrcode, barryvdh/laravel-dompdf, maatwebsite/excel
dev: pestphp/pest, pestphp/pest-plugin-laravel, pestphp/pest-plugin-livewire,
     laravel/pint, larastan/larastan
```

### NPM packages

```
tailwindcss, alpinejs, laravel-echo, pusher-js, resumablejs, html5-qrcode, chart.js
```

### Composer scripts

Add to `composer.json` so one command runs every check:

```json
"scripts": {
  "qa": [
    "./vendor/bin/pint --test",
    "./vendor/bin/phpstan analyse --memory-limit=1G",
    "./vendor/bin/pest"
  ]
}
```

> If a package is abandoned or incompatible with the installed Laravel version, choose the closest maintained free alternative and note the change under [Blockers](#22-progress-log-and-blockers).

---

## 4. 👥 Roles and permissions

| Role | Created by | Main abilities |
|---|---|---|
| **Super Admin** | Seeder | Everything. Registers students and issues IDs and QR codes. Manages admins, free cards, settings, audit logs, modules. |
| **Admin / Office staff** | Super Admin | Registers teachers and lecturers. Approves parent logins. Manages classes, schedules, announcements, reports. Approves payment slips if there is no cashier. |
| **Teacher / Lecturer** | Admin (invite) | Maintains portfolio. Creates activities, materials, assignments, quizzes and papers. Approves class applications. Grades. Chats with their own students or parents. |
| **Parent / Guardian** | Self-registration, approved by Admin | Views children's activities. Submits, edits, deletes and re-uploads work. Does quizzes with the child. Sees progress. Chats with the teacher. |
| **Student** | Registered by Super Admin | Own profile and QR. Classes, materials (if fees paid), assignments, quizzes, payments, chat with own lecturers. |
| **Printing Staff** | Admin | Scans QR at the printing counter, sees eligibility, marks items printed. Nothing else. |
| **Cashier** (optional) | Admin | Verifies payment slips, issues receipts, sees collection reports. |
| **Attendance Marshal** (optional) | Admin | Operates the Attendance Station. |

Roles and permissions are **stored in tables** (spatie/laravel-permission), so each institution can adjust them. Every check is also **object-level** through Policies: a parent only sees their own children's data, a lecturer only their own classes.

### Permission groups (examples of keys)

```
users.*            create, update, suspend, invite
parents.approve    approve or reject parent accounts
teachers.manage    register and edit teachers
portfolio.publish  approve lecturer portfolios
students.register  register students, issue ID and QR
students.view      view student profiles
classes.manage     classes, schedules, sessions, holidays
enrollment.manage  assign students, free cards
attendance.scan    operate the attendance station
attendance.edit    manual attendance with reason
payments.review    approve or reject payment slips
payments.view      see payment history and reports
materials.manage   create and edit lecture materials
printing.operate   use the printing counter
printing.approve   approve reprint requests
activities.manage  create activities (teacher)
assignments.manage create and grade assignments
quizzes.manage     create quizzes and papers
chat.use           use chat
chat.audit         audit chat conversations (logged)
reports.view       view reports
settings.manage    change institution settings
audit.view         view the audit log
```

---

## 5. 🔐 Registration and approval workflows

### 5.1 Teachers and lecturers

1. An admin creates the account (name, email, phone, role).
2. The teacher receives an **invite link** by email or SMS and sets their own password.
3. The teacher completes their profile and portfolio.
4. An admin reviews and **publishes** the portfolio.

### 5.2 Parents (nursery)

1. The parent registers with name, phone, email and child details.
2. Email or phone is verified.
3. The account is **Pending**. An admin approves or rejects it (a reason is required for rejection).
4. The parent is linked to the child and the correct class or group.

### 5.3 Institute students

```mermaid
stateDiagram-v2
    [*] --> Applied
    Applied --> LecturerApproved: lecturer approves
    Applied --> Rejected: lecturer rejects
    LecturerApproved --> Registered: super admin registers (ID + QR)
    Registered --> Active: fee paid or free card
    Active --> Suspended: admin
    Suspended --> Active: admin
    Active --> Left
    Rejected --> [*]
    Left --> [*]
```

1. A visitor browses lecturer portfolios and class listings on the **public pages**.
2. The visitor **applies** for a class, giving student and guardian details.
3. The **lecturer** approves or rejects the application.
4. The **Super Admin** registers the student: creates the record, generates the **unique student ID**, attaches the photo, generates the **QR code**, and links the approved classes.
5. The student pays the class fee (or holds a free card) and becomes **Active** for that class.

### 5.4 Free-card students

An admin registers free-card students directly and assigns them to their classes. Each free card records:

- Type: **full** or **half**
- Reason
- Who granted it
- Start date and a **review or expiry date**

Free-card students skip fee gating but follow every other rule, including attendance and print limits.

### 5.5 Lecturer portfolio

A public page per lecturer: photo, biography, qualifications, subjects, classes with schedules and fees, sample materials and contact details. Lecturers edit it. It goes live after admin approval. Each class on it has an **Apply** button that starts the flow in 5.3.

---

## 6. 🧸 Nursery module

### 6.1 Activities

A teacher creates an activity with:

- Title, description and **step-by-step instructions**
- One or more **video links** (usually YouTube)
- **Additional learning materials** (PDF, images, links), attached while creating the activity
- Target class or group and age group
- Publish date and **deadline**
- Status: `draft`, `published`, `closed`

**Video links.** The teacher pastes a YouTube URL. The system:

1. Validates the URL and extracts the video ID (support `watch?v=`, `youtu.be/`, `embed/`, `shorts/`).
2. Fetches the title and thumbnail through YouTube's public oEmbed endpoint (no API key).
3. Shows a preview to the teacher before saving.
4. Embeds the video on the parent's page using the privacy-enhanced domain `youtube-nocookie.com`.
5. A scheduled job re-checks links; broken, private or deleted videos are flagged and the teacher is notified.

### 6.2 Deadlines and extensions

- The teacher sets a deadline when creating the activity.
- The teacher can **extend** it for everyone or for **individual children**. Each extension is logged (who, when, old and new deadline, reason).
- Parents see a **countdown** and receive a notification when a deadline is extended.
- After the deadline, uploads are **locked** unless extended. If `submissions.allow_late` is on, late submissions are allowed and flagged as late.

### 6.3 Parent submissions

Parents upload a photo, video or PDF of the completed activity, with an optional note. While the activity is open they can **edit the note, replace the file, delete the submission and re-upload**.

- Every replacement is kept as a **version**. The teacher sees the latest one.
- Deleting is a **soft delete**; records stay available for audit.
- Once the teacher marks a submission **Reviewed**, it is locked unless the teacher reopens it.
- Statuses:

```mermaid
stateDiagram-v2
    [*] --> NotStarted
    NotStarted --> Submitted: parent uploads
    Submitted --> Late: uploaded after deadline
    Submitted --> Reviewed: teacher reviews
    Late --> Reviewed
    Reviewed --> Returned: teacher returns for correction
    Returned --> Submitted: parent re-uploads
    Reviewed --> Submitted: teacher reopens
```

### 6.4 Teacher feedback

Teachers add comments and a simple rating (stars or stickers), mark submissions reviewed, and see a class overview of who has and has not submitted.

### 6.5 Nursery-specific data

- One parent can have **several children**.
- **Emergency contacts** and **authorized pickup persons** (with optional photo).
- **Allergy and medical notes**, stored encrypted and visible only to the child's teachers and admins.
- Optional **daily or milestone reports** (later phase).

### 6.6 Parent view

A friendly feed of activities per child, due dates, status labels, and a progress view (completed activities, feedback, quiz results).

---

## 7. 🏫 Institute module

### 7.1 Classes and scheduling

A class has a subject, lecturer, monthly fee, capacity, room or online link, and a recurring schedule. From the schedule the system generates dated **sessions**. Attendance, materials and in-class MCQs attach to sessions.

- Cancellations, rescheduling and holidays are handled **per session**, and affected students are notified.
- **Academic years, terms and batches**, with a **year-end rollover** that archives old data.
- A student can enroll in **several classes**. The system warns about **schedule clashes**.
- Capacity limits and an optional waiting list.

### 7.2 Student profile

Each student has a **private profile** containing:

- Student ID, photo and QR
- Personal and guardian details
- Enrolled classes
- Attendance history
- Payment history
- Submissions and marks
- Print history
- Chat threads

Visible to the student, their guardian, their own lecturers (only for their classes) and admins.

### 7.3 Student ID and QR code

- **Student ID** format is configurable, for example `INS-26-00001` (`prefix-year-sequence`). It is unique per institution.
- The QR code contains **only an opaque, unguessable token** with a prefix, for example `LP1.<token>`. **No personal data** is encoded.
- Tokens are stored **hashed** (SHA-256) with a version. Only one token is active per student.
- **Lost card:** an admin revokes the token and issues a new one. The old QR stops working immediately.
- A printable **ID card PDF** (photo, name, ID, QR) is generated for each student.

### 7.4 Attendance

Attendance is marked at the **Attendance Station** (`/station/attendance`), the institute's main attendance page. A staff member scans each student's card with a USB scanner or a phone camera. A self-service kiosk is an optional variant.

On every scan the screen shows a large **photo**, name, today's classes and payment status, so staff can confirm the person matches the card. Show a clear green or red result with a short sound.

**Rules:**

- The student must be **enrolled** in a session happening now. If several sessions overlap, show a picker.
- The scan must fall inside the **scan window** (default 30 minutes before start to 30 minutes after start; configurable).
- Scans after the **late cutoff** (default 15 minutes after start) are marked `late`.
- **Duplicate scans** for the same session are ignored and shown as "already marked".
- Revoked or unknown tokens are rejected and logged.
- Optional setting `attendance.block_if_unpaid`: block attendance for students with unpaid fees.
- Admins can **mark attendance manually** with a required reason. Every manual change is audit-logged.
- Every scan attempt (success or failure) is written to `scan_logs`.
- Parents can be notified of absences.
- Reports per class, student and date.
- *Later:* the station queues scans offline and syncs when the connection returns.

### 7.5 Fees and payment slips

Fees are charged **monthly per class**.

1. The student selects the class and month and uploads the payment slip (image or PDF).
2. The payment is **Pending verification**.
3. A cashier or admin **approves or rejects** it (a reason is required for rejection).
4. On approval a **receipt** (PDF) is generated and the month's materials unlock.

```mermaid
stateDiagram-v2
    [*] --> Unpaid
    Unpaid --> Pending: slip uploaded
    Pending --> Paid: approved
    Pending --> Rejected: rejected (reason)
    Rejected --> Pending: new slip uploaded
    Unpaid --> FreeCard: free card active
```

| Status | Meaning |
|---|---|
| Unpaid | No payment yet for that class and month |
| Pending verification | Slip uploaded, waiting for review |
| Paid | Approved, materials unlocked |
| Rejected | Slip refused, student can upload again |
| Free card | Exempt from fees |

**Rules:**

- A configurable **grace period** (`fees.grace_days`) after the month starts.
- Unpaid months **lock** that month's materials but never delete them. Previously paid months stay accessible.
- **Duplicate slip detection** using the file hash and an optional reference number.
- **Discounts** such as sibling or half-fee.
- **Reminders** before the due date.
- Full **payment history** on the student profile.
- Monthly collection and **unpaid-student reports** for admins.
- *Later:* an online payment gateway.

### 7.6 Lecture materials

Lecturers upload materials per class and session: PDFs, videos (up to 50 MB) or external links, notes, and links to online papers. Each item has flags:

- **Visibility:** paid students only, or free preview
- **Printable:** yes or no
- **Downloadable:** yes or no

Materials are grouped by **month and session**. A student can open an item only if **all** of these are true:

1. They are enrolled in the class.
2. They have paid for that month, **or** hold an active free card, **or** the item is marked as a preview, **or** they are within the grace period.

### 7.7 Printing counter

The printing shop at the institute uses a simple staff screen (`/station/printing`):

1. Scan the student's QR.
2. The screen shows the photo, name, class, payment status per month, and the **printable materials** with their status (*Available*, or *Printed on a date*).
3. Staff verifies identity against the photo (and ID if needed), prints the material, and taps **Mark printed**.
4. The system records who printed it, when and how many copies. The material then shows as *Printed* and **cannot be printed again** for that student and month.

**Rules:**

- The limit applies **per material, per student, per month** (`printing.max_per_material_per_month`, default 1).
- Students with unpaid fees (and no free card) cannot be marked for printing.
- A **reprint** needs a request with a reason (for example a torn or lost copy), approved by an admin. It gives a single extra print.
- Full audit log and a **daily print report**.

### 7.8 In-class MCQs and online papers

- **In-class MCQ:** attached to a session. The lecturer starts and stops it, students answer on their own devices, there is a live timer, and it can be restricted to students who have checked in. Marking is automatic and results show immediately. Uses WebSockets (Reverb).
- **Online paper:** a timed paper with MCQs and optional file-upload answers, available during a set window. MCQs are auto-marked, other answers are marked manually.

Both use the quiz engine in [Section 9](#9-quiz-engine).

---

## 8. 📝 Assignments

Assignments work the same way in both modules. A teacher or lecturer creates one with:

- Title, instructions, attachments
- **Allowed file types** (video, PDF, JPG, PNG, ZIP; chosen per assignment)
- Maximum size (up to 50 MB)
- Deadline, late policy, resubmission limit, total marks

**Submitting:** the student or parent uploads a file. The type is verified and it is saved as a new **version**. They can replace or delete it until the deadline or until it is reviewed. All versions are kept.

**Reviewing:** the lecturer sees a submissions list filtered by status, downloads files, gives marks and feedback, and either accepts the work or **returns it for correction**.

**Extensions:** per student or for everyone, always logged.

**Statuses:** Not submitted, Submitted, Late, Returned, Graded.

The lecturer can ask for different file types in different assignments, for example a video in one and screenshots in another.

---

## 9. ❓ Quiz engine

| Question type | Notes |
|---|---|
| Single choice | Answers can be text or **pictures** |
| Multiple choice | More than one correct option |
| True / False | |
| **Matching (join)** | Text to text, picture to text, or picture to picture |
| **Picture answers** | Tick the correct picture |
| Fill in the blank | Auto-marked against accepted answers |
| Ordering | Put items in the correct sequence |
| Short answer | Marked manually |

**Matching on touch screens:** support both drawing a line and tapping one item then its pair.

**Quiz settings:** time limit, number of attempts, shuffle questions and options, availability window, marks per question, optional negative marking, and when answers are shown (after submitting, after closing, or never).

**Marking and results:** objective questions are auto-marked. A **manual marking queue** handles the rest. Reports show results per student, per question difficulty and the class average.

**Question bank:** questions can be tagged and reused across quizzes.

**Nursery mode:** large pictures and buttons, optional **audio read-aloud**, no time pressure, parent-assisted answering, friendly feedback.

A quiz can be attached to an **activity, a class, a session**, or stand alone. Modes: `standard`, `nursery`, `live` (in-class), `paper` (online paper).

---

## 10. 📎 File upload and media rules

### Allowed types

| Type | Allowed formats | Used for |
|---|---|---|
| Video | MP4, MOV, WebM | Assignments and submissions (50 MB max) |
| Document | PDF | Materials, assignments, slips |
| Image | JPG, PNG | Submissions, quiz answers, payment slips, photos |
| Archive | ZIP | Assignments where the lecturer allows it |

### Rules for every upload

1. **50 MB maximum per file**, enforced in the browser and on the server. Raise PHP (`upload_max_filesize`, `post_max_size`) and Nginx (`client_max_body_size`) limits to match.
2. The lecturer chooses the allowed types for each assignment.
3. The **real file type is verified from the file contents** (signature bytes), not from the extension or the browser-reported type.
4. Files are **virus-scanned** before being accepted. Flagged files are quarantined.
5. **ZIP files** have limits on number of entries and total uncompressed size, and archives containing executables or scripts are rejected.
6. **Images are re-encoded** and hidden metadata (EXIF) is removed.
7. Files are **renamed with random names** and stored in **private storage** outside the public web root. They are served only through permission-checked or expiring links, and videos are streamed with range requests.
8. Uploads are **chunked and resumable**, with a progress bar and automatic retry, because 50 MB on a weak mobile connection often fails.
9. **Storage quotas**, retention rules, cleanup of orphaned files, and regular backups.
10. Rejected uploads show a **clear reason** to the user.

### Upload pipeline (`FileService`)

```
chunk upload -> assemble -> size check -> magic-byte type check -> extension whitelist
  -> (image) re-encode + strip metadata -> (zip) inspect entries -> virus scan (queued)
  -> store on private disk with UUID name -> create file_assets row -> status: pending | clean | infected
```

A file is usable only when `scan_status = clean`. YouTube and other external video links are **not uploads**; they are validated and embedded as in [Section 6.1](#61-activities).

---

## 11. 💬 Private chat

- **One-to-one** chat between a student and their own lecturer or teacher, scoped to the class. **Students cannot chat with other students.**
- In nursery, chat is between the **parent and the teacher**.
- Text plus limited attachments that follow the file rules in Section 10.
- **Child-safety controls:** admin audit access to conversations under a documented policy (every audit view is logged), a report button, message retention rules, and optional teacher availability hours.
- Notification for each new message. Updates arrive in real time through WebSockets (Reverb), with polling as a fallback.

---

## 12. 🔔 Notifications

**Channels:** in-app, email, SMS, WhatsApp (optional) and PWA push. SMS and WhatsApp are provider-agnostic interfaces with a `log` driver first.

**Events:**

- Account approved or rejected
- New activity or material
- Deadline approaching or extended
- Submission reviewed or returned
- Payment slip approved or rejected
- Fee due reminder
- Class cancelled or rescheduled
- Absence alert
- New chat message
- Announcements

Users choose which channels they receive. Admins can send **announcements** to everyone, a class or a group.

---

## 13. 🛠️ Admin panel and reports

**Admin panel sections**

- **Users:** register teachers and lecturers, approve or reject parents, register students and free-card students, assign classes, suspend or deactivate accounts.
- **QR and ID cards:** generate, reissue and print student ID cards.
- **Academics:** classes, schedules, sessions, holidays, academic years, rollover.
- **Finance:** verification queue for payment slips, fee settings, receipts, discounts, reminders.
- **Approvals queue:** parents, portfolios, reprint requests, free cards.
- **Settings:** scan windows, grace days, print limits, file types and sizes, institution branding, enabled modules.
- **Communication:** announcements and notification templates.
- **Tools:** bulk CSV import and export, audit log viewer, backup status.
- Admin accounts use **two-factor authentication**.

**Reports**

- Attendance by class, student and date
- Monthly fee collection and unpaid students
- Print activity (daily print report)
- Assignment completion
- Quiz results and question difficulty
- Free-card list

All reports can be filtered and exported to CSV, XLSX and PDF.

---

## 14. 🔒 Security, privacy and child safety

- **Role-based access with object-level checks** (Policies) on every request, so changing an ID in a URL never exposes another person's data. Write a test for this on every resource.
- HTTPS everywhere, hashed passwords (bcrypt/argon2), **rate limiting** and login lockouts, session management, and protection against CSRF, XSS and SQL injection (use Eloquent bindings, escape output, never `{!! !!}` on user content).
- **Two-factor authentication** for admin and super admin accounts.
- **Audit log** for sensitive actions: approvals, manual attendance, extensions, reprints, payment decisions, file deletions, role changes, chat audits.
- **Parental consent** at registration, including photo consent. Collect only the data that is needed. Do not store government ID numbers.
- **Medical notes and children's data** have restricted access (encrypted at rest with Laravel's `encrypted` cast, visible only to the child's teachers and admins).
- Retention and deletion rules follow the data-protection law that applies to the institution. Provide a data export and a delete/anonymize action for a student or guardian.
- Students under 18: no student-to-student contact, and chat is monitored under a published policy.
- **Soft delete** user-generated content so evidence is not lost.
- Signed, short-lived URLs for private files. Never expose storage paths.
- Security headers (CSP, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`).
- Validate every upload as in Section 10. Reject, log and notify on failure.
- QR tokens are opaque, stored hashed, revocable, and rate-limited at the scan endpoint.

---

## 15. ⚙️ Non-functional requirements

- **Usability:** mobile-first, simple screens for parents, large touch targets for nursery.
- **Performance:** attendance and print scans respond in under one second. Paginate every list. No N+1 queries.
- **Reliability:** daily backups, a tested restore, error logging and monitoring.
- **Scalability:** a queue for background jobs (virus scans, notifications, report generation). Storage can move to S3-compatible object storage by changing config.
- **Localization:** multi-language interface (translation files), correct time zone and date handling (store UTC, show institution time zone).
- **Accessibility:** readable contrast and font sizes, alt text for images, keyboard-friendly forms.
- **PWA:** installable, with an offline fallback page.

---

## 16. 🗄️ Data model

Every business table has `institution_id` (indexed) and timestamps. Use soft deletes where noted (SD). Enums are PHP backed enums in `app/Enums`.

### Users and people

- `institutions` — name, slug, type (`nursery|institute|university|mixed`), logo_file_id, timezone, locale
- `settings` — institution_id, key, value, type
- `users` — name, email, phone, password, status (`pending|active|rejected|suspended`), locale, email_verified_at, phone_verified_at, two-factor columns, last_login_at
- roles and permissions — spatie tables
- `guardians` — user_id, address, relationship
- `students` — student_code (unique per institution), user_id (nullable), first_name, last_name, dob, photo_file_id, status (`applied|lecturer_approved|registered|active|rejected|suspended|left`), kind (`nursery|institute`), registered_by, registered_at (SD)
- `guardian_student` — guardian_id, student_id, relationship, is_primary
- `emergency_contacts` — student_id, name, phone, relationship
- `authorized_pickups` — student_id, name, phone, relationship, photo_file_id
- `medical_notes` — student_id, note (encrypted), updated_by
- `teacher_profiles` — user_id, bio, qualifications, subjects, photo_file_id, portfolio_status (`draft|pending|published`), published_at

### Academics

- `academic_years` — name, starts_on, ends_on, is_current; `terms` — academic_year_id, name, dates
- `school_classes` — academic_year_id, teacher_id, title, subject, kind (`nursery_group|institute_class`), fee_amount, capacity, room, online_url, description, status
- `class_schedules` — class_id, weekday, starts_at, ends_at, valid_from, valid_to
- `class_sessions` — class_id, date, starts_at, ends_at, status (`scheduled|cancelled|completed`), cancel_reason, rescheduled_from_id
- `holidays` — date, name
- `enrollments` — student_id, class_id, status (`active|waitlisted|dropped|completed`), source (`application|admin|free_card`), enrolled_at
- `applications` — class_id, applicant and guardian details, student_id (nullable), status (`applied|lecturer_approved|rejected|registered`), decided_by, reason
- `free_cards` — student_id, class_id (nullable = all), type (`full|half`), reason, granted_by, starts_on, review_on, expires_on, status

### QR and attendance

- `qr_tokens` — student_id, token_hash, version, status (`active|revoked`), issued_by, issued_at, revoked_at, revoke_reason
- `attendance_records` — session_id, student_id, status (`present|late|absent|excused`), scanned_at, scanned_by, method (`qr|manual`), manual_reason; unique(session_id, student_id)
- `scan_logs` — student_id (nullable), session_id (nullable), result (`ok|duplicate|outside_window|not_enrolled|revoked|unknown|blocked_unpaid`), station, scanned_by, created_at

### Money

- `discounts` — student_id, class_id (nullable), type (`percent|fixed`), value, reason, granted_by, starts_on, ends_on
- `payments` — student_id, class_id, month (first day), amount, status (`pending|approved|rejected`), slip_file_id, slip_hash, reference_no, submitted_at, reviewed_by, reviewed_at, reject_reason
- `receipts` — payment_id, number, issued_at, pdf_file_id

### Content

- `activities` — class_id, created_by, title, description, instructions, age_group, status, publish_at, deadline_at, closed_at (SD)
- `activity_videos` — activity_id, url, video_id, title, thumbnail_url, status (`ok|broken`), checked_at
- `learning_materials` — materialable (activity | session | class), title, kind (`file|link|note`), file_id, url, visibility (`paid_only|preview`), is_printable, is_downloadable, month, sort
- `deadline_extensions` — extendable (activity | assignment), student_id (nullable = everyone), old_deadline, new_deadline, extended_by, reason
- `assignments` — class_id, session_id (nullable), created_by, title, instructions, allowed_types (json), max_size_mb, deadline_at, late_policy, max_versions, total_marks, status
- `submissions` — submittable (activity | assignment), student_id, submitted_by, status, note, marks, feedback, rating, reviewed_by, reviewed_at, locked_at, is_late (SD)
- `submission_versions` — submission_id, version_no, file_id, note (SD)

### Assessment

- `quizzes` — quizzable (class | session | activity | null), title, mode (`standard|nursery|live|paper`), time_limit, max_attempts, shuffle_questions, shuffle_options, opens_at, closes_at, show_answers, negative_marking, status
- `questions` — quiz_id (nullable for bank), type, body, image_file_id, audio_file_id, marks, explanation, tags
- `question_options` — question_id, text, image_file_id, is_correct, sort
- `match_pairs` — question_id, left_text, left_image_file_id, right_text, right_image_file_id
- `quiz_attempts` — quiz_id, student_id, taken_by_user_id, started_at, submitted_at, score, status
- `attempt_answers` — attempt_id, question_id, answer (json), is_correct, marks_awarded, needs_manual
- `live_quiz_runs` — quiz_id, session_id, state (`lobby|running|closed`), started_at, ended_at, current_question

### Printing

- `print_records` — material_id, student_id, class_id, month, printed_by, printed_at, copies; unique(material_id, student_id, month) unless a reprint is approved
- `reprint_requests` — print_record_id, requested_by, reason, status (`pending|approved|rejected`), approved_by, decided_at, used_at

### Communication and system

- `chat_threads` — class_id, student_id, teacher_id, guardian_user_id (nullable), status
- `chat_messages` — thread_id, sender_id, body, file_id, read_at, flagged_at (SD)
- `chat_reports` — message_id, reported_by, reason, status
- `notifications` (Laravel standard), `notification_preferences`
- `announcements` — scope, class_id, title, body, created_by, publish_at
- `file_assets` — uuid, disk, path, original_name, extension, mime_verified, size, hash_sha256, kind, scan_status (`pending|clean|infected|error`), uploaded_by, purpose (SD)
- `activity_log` — spatie standard audit table

---

## 17. 🗂️ Project structure

```
app/
  Actions/               single-purpose business actions (RegisterStudent, ApprovePayment, ...)
  Enums/                 StudentStatus, PaymentStatus, SubmissionStatus, QuestionType, ...
  Http/Controllers/      downloads, chunk upload endpoint, station endpoints
  Jobs/                  ScanFile, GenerateSessions, CheckVideoLinks, SendFeeReminders
  Livewire/
    Admin/  Teacher/  Parent/  Student/  Station/  Public/  Shared/
  Models/                with BelongsToInstitution trait
  Notifications/         one class per event in Section 12
  Policies/              one per model
  Services/              FileService, QrService, AttendanceService, FeeService,
                         MaterialAccessService, PrintService, QuizGrader,
                         ScheduleGenerator, YoutubeService, SettingsService
  Support/               helpers, traits (BelongsToInstitution)
config/portal.php        defaults for Section 19
database/{migrations,seeders,factories}
lang/{en,...}            translation files
resources/{views,css,js}
routes/{web.php,admin.php,teacher.php,parent.php,student.php,station.php,channels.php}
tests/{Feature,Unit}
docs/{PROGRESS.md,DECISIONS.md}
docker-compose.yml       (generated by Sail, plus clamav and reverb services)
```

---

## 18. 🐳 Local setup

```bash
# 1. Create the project (use the latest stable Laravel)
composer create-project laravel/laravel learning-portal
cd learning-portal

# 2. Add Sail and start containers (MySQL, Redis, Mailpit, ClamAV)
php artisan sail:install --with=mysql,redis,mailpit
./vendor/bin/sail up -d

# 3. Install dependencies
./vendor/bin/sail composer install
./vendor/bin/sail npm install && ./vendor/bin/sail npm run dev

# 4. Configure and migrate
cp .env.example .env
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed

# 5. Run workers (separate terminals)
./vendor/bin/sail artisan queue:work
./vendor/bin/sail artisan reverb:start
./vendor/bin/sail artisan schedule:work
```

Seeded accounts (development only; passwords come from `.env`): one Super Admin, one Admin, one Teacher, one Parent, one Student, one Printing Staff, one Cashier, plus demo classes.

---

## 19. 🎛️ Configuration (settings and defaults)

Defaults live in `config/portal.php`. Each institution can override them in the `settings` table through the admin panel.

| Key | Default | Meaning |
|---|---|---|
| `modules.nursery` | `true` | Enable the nursery module |
| `modules.institute` | `true` | Enable attendance, fees, printing and related features |
| `student.id_format` | `INS-{YY}-{SEQ5}` | Student ID pattern |
| `attendance.window_before_min` | `30` | Scan allowed this long before start |
| `attendance.window_after_min` | `30` | Scan allowed this long after start |
| `attendance.late_after_min` | `15` | Marked late after this |
| `attendance.block_if_unpaid` | `false` | Block attendance for unpaid students |
| `fees.grace_days` | `7` | Access kept this long into a new month |
| `fees.reminder_days_before` | `3` | Fee reminder lead time |
| `printing.max_per_material_per_month` | `1` | Print limit per material, student and month |
| `uploads.max_size_mb` | `50` | Maximum size for every file |
| `uploads.chunk_size_mb` | `2` | Chunk size for resumable uploads |
| `uploads.allowed_types` | `mp4,mov,webm,pdf,jpg,png,zip` | Global whitelist |
| `uploads.zip_max_entries` | `200` | ZIP inspection limit |
| `uploads.zip_max_uncompressed_mb` | `200` | ZIP inspection limit |
| `submissions.allow_late` | `true` | Allow late uploads (flagged) |
| `submissions.lock_after_review` | `true` | Lock submission once reviewed |
| `quiz.live.require_checkin` | `true` | Live quiz limited to checked-in students |
| `chat.enabled` | `true` | Enable chat |
| `chat.hours` | `null` | Optional teacher availability hours |
| `chat.retention_days` | `365` | Message retention |
| `notifications.channels` | `mail,database` | Enabled channels |
| `locale.default` | `en` | Default language |
| `timezone` | institution value | Display time zone |

---

## 20. ✅ Master implementation checklist

Work **top to bottom**. Tick a box only when the task meets the [Definition of Done](#definition-of-done-every-task). The `§` marks point to the spec.

### Phase 0: Foundations

- [x] **T-0.1** Create the Laravel project with Sail (MySQL, Redis, Mailpit, ClamAV), git repo, `.env.example`, `.gitignore`, `docs/PROGRESS.md`, `docs/DECISIONS.md`. (§3, §18)
- [x] **T-0.2** Install and configure all packages, Pint, Larastan and Pest, and add the `composer qa` script. *Done when* `composer qa` passes on the empty project. (§3)
- [x] **T-0.3** Tailwind theme tokens (colors, fonts, spacing), base Blade layouts (public, app, station), responsive navigation, Livewire and Alpine working. (§2)
- [x] **T-0.4** UI component library: buttons, inputs, selects, cards, modals, tables, tabs, status pills, toasts, empty states, file-drop, countdown, pagination. All phone-friendly.
- [x] **T-0.5** Institution foundation: `institutions`, `BelongsToInstitution` trait with global scope, current-institution resolver, `SettingsService` reading `config/portal.php` defaults, module toggles with middleware. (§19)
- [x] **T-0.6** Seed roles and permissions, base Policy helpers, Super Admin seeder, permission middleware. (§4)
- [x] **T-0.7** Audit logging with `spatie/laravel-activitylog`, an `audit()` helper, audit log viewer stub. (§14)
- [x] **T-0.8** `FileService`: `file_assets`, magic-byte type check, size and type whitelist, private disk with UUID names, signed download route with policy check. *Done when* tests prove a renamed fake file is rejected, a file over 50 MB is rejected, and a direct URL to storage is not reachable. (§10)
- [x] **T-0.9** Image re-encode and metadata strip, ZIP inspection (entry and size limits, no executables), queued ClamAV scan, `scan_status`, quarantine. (§10)
- [x] **T-0.10** Chunked, resumable upload endpoint and a reusable Resumable.js component with progress bar, retry and clear error messages. (§10)
- [x] **T-0.11** Notification foundation: `NotificationService`, event-to-channel mapping, user preferences, mail and database channels, SMS and WhatsApp interfaces with `log` driver. (§12)
- [x] **T-0.12** Localization (translation files, locale switcher) and time zone helpers (store UTC, show institution time zone). (§15)
- [x] **T-0.13** PWA manifest, icons, service worker with offline fallback page. (§15)
- [x] **T-0.14** *(Optional)* GitHub Actions workflow that runs `composer qa`.

### Phase 1: Authentication, registration and approvals

- [x] **T-1.1** Fortify: login, logout, password reset, email verification, throttling, role-based redirect to each dashboard. (§5)
- [x] **T-1.2** Enforced two-factor authentication for Admin and Super Admin, with recovery codes. (§14)
- [x] **T-1.3** Admin registers a teacher or lecturer. Invite link by email or SMS, teacher sets own password. (§5.1)
- [x] **T-1.4** Parent self-registration with parent and child details, consent checkboxes (including photo consent), email or phone verification, status `pending`, "awaiting approval" page. (§5.2)
- [x] **T-1.5** Admin approvals queue for parents: approve or reject with a reason, notifications, audit. (§5.2)
- [x] **T-1.6** Nursery `students` and `guardians`: CRUD, `guardian_student` links, several children per parent, admin links parent to child and class. (§6.5)
- [x] **T-1.7** User profile, password change, notification preferences, language. 
- [x] **T-1.8** Dashboard shells for Admin, Teacher, Parent, Student, Printing Staff, Cashier and Attendance Marshal.
- [x] **T-1.9** Admin user management: list, search, filter, suspend, reactivate, deactivate.

### Phase 2: Public site and lecturer portfolios

- [x] **T-2.1** Public landing page using institution branding.
- [x] **T-2.2** Lecturer portfolio editor (photo, biography, qualifications, subjects, sample materials) with `draft → pending → published`. (§5.5)
- [x] **T-2.3** Admin portfolio review and publish.
- [x] **T-2.4** Public lecturer directory, portfolio page, and class listing with schedule, fee and an **Apply** button (wired in T-7.1).

### Phase 3: Academics core

- [x] **T-3.1** Academic years, terms and batches or groups. (§7.1)
- [x] **T-3.2** Classes CRUD for `nursery_group` and `institute_class` (fee, capacity, room or online link, lecturer). 
- [x] **T-3.3** Weekly schedules and `ScheduleGenerator` that creates dated sessions; safe regeneration that never deletes sessions with data.
- [x] **T-3.4** Holidays, per-session cancellation and rescheduling with reason and notifications.
- [x] **T-3.5** Enrollment: admin assigns students, capacity, waiting list, drop, and **schedule clash warning** for students in several classes.
- [x] **T-3.6** Teacher dashboard: my classes, upcoming sessions, my students.
- [x] **T-3.7** Year-end rollover that archives old data and copies classes.

### Phase 4: Nursery module (activities)

- [x] **T-4.1** Activities CRUD with `draft | published | closed`, target class or group, age group, publish date, instructions. (§6.1)
- [x] **T-4.2** `YoutubeService` and component: URL validation, ID extraction for all URL forms, oEmbed title and thumbnail preview, `youtube-nocookie.com` embed, several videos per activity. (§6.1)
- [x] **T-4.3** Additional learning materials on an activity (files and links), added while creating it. (§6.1)
- [x] **T-4.4** Parent feed and activity page: instructions, videos, materials, countdown, per-child status. (§6.6)
- [x] **T-4.5** Deadlines and **extensions** for everyone or per child, with log, notification and live countdown update. (§6.2)
- [x] **T-4.6** Parent submissions: upload with note, **edit, replace, soft delete, re-upload**, versions, lock after deadline or review, late flag. *Done when* tests cover every status transition. (§6.3)
- [x] **T-4.7** Teacher review screen: who submitted and who has not, latest version, comments, rating or stickers, mark reviewed, return, reopen. (§6.4)
- [x] **T-4.8** Emergency contacts, authorized pickup persons, encrypted medical notes with restricted policy. (§6.5)
- [x] **T-4.9** Parent progress view per child (activities, feedback, quiz results). (§6.6)
- [x] **T-4.10** Scheduled jobs: video link health check with teacher notification, deadline reminders. (§6.1)

### Phase 5: Assignments (shared)

- [x] **T-5.1** Assignments CRUD: allowed file types per assignment, max size up to 50 MB, deadline, late policy, resubmission limit, total marks, attachments. (§8)
- [x] **T-5.2** Student or parent submission with versions, replace, delete, type verification and per-assignment allowed types. (§8, §10)
- [x] **T-5.3** Extensions for one student or everyone, always logged. (§8)
- [x] **T-5.4** Lecturer review: list and filter by status, download, marks, feedback, **return for correction**, accept. (§8)
- [x] **T-5.5** Student view of status, marks and feedback per assignment.

### Phase 6: Quiz engine

- [x] **T-6.1** Question model and question bank with tags; all question types CRUD. (§9)
- [x] **T-6.2** Image and audio support for questions and answer options through `FileService`. (§9)
- [x] **T-6.3** Quiz builder with all settings, attachable to an activity, class, session or standalone. (§9)
- [x] **T-6.4** Attempt UI for single, multiple, true/false, picture answers, fill in the blank, ordering and short answer; timer, shuffling, attempt limit, availability window. (§9)
- [x] **T-6.5** **Matching (join)** UI for text and picture pairs, with both draw-a-line and tap-to-pair on touch screens. (§9)
- [x] **T-6.6** `QuizGrader`: auto marking, optional negative marking, manual marking queue. (§9)
- [x] **T-6.7** Nursery mode: large pictures and buttons, audio read-aloud, no timer, parent-assisted, friendly feedback. (§9)
- [x] **T-6.8** Results and analytics per student, per question difficulty, class average, and the show-answers policy. (§9)

### Phase 7: Student registration, ID and QR

- [x] **T-7.1** Public application form that creates an `application` and notifies the lecturer. (§5.3)
- [x] **T-7.2** Lecturer approves or rejects an application with a reason. (§5.3)
- [x] **T-7.3** Super Admin registers the student: record, **unique student ID** generator, photo, linked classes, status `registered`. (§5.3, §7.3)
- [x] **T-7.4** `QrService`: opaque token, hashed storage, versioning, SVG and PNG output. (§7.3)
- [x] **T-7.5** Printable **ID card PDF** with photo, name, ID and QR. (§7.3)
- [x] **T-7.6** **Lost card**: revoke the old token and issue a new one, audit-logged; the old QR stops working at once. (§7.3)
- [x] **T-7.7** Student **private profile** page with all sections and strict permissions. (§7.2)
- [x] **T-7.8** Optional student login and student dashboard.
- [x] **T-7.9** **Free-card** management: type full or half, reason, granted by, review and expiry dates, class assignment, review reminders. (§5.4)
- [x] **T-7.10** Student status machine transitions with audit (`active`, `suspended`, `left`). (§5.3)

### Phase 8: Attendance

- [x] **T-8.1** `AttendanceService`: session detection, scan window, late rule, duplicate, not enrolled, revoked token, optional unpaid block. *Done when* unit tests cover every `scan_logs.result`. (§7.4)
- [x] **T-8.2** **Attendance Station** (`/station/attendance`): camera and USB-wedge scanning, large photo, green or red result with sound, session picker. (§7.4)
- [x] **T-8.3** `scan_logs` for every attempt, with rate limiting on the scan endpoint. (§14)
- [x] **T-8.4** Manual attendance with required reason and audit. (§7.4)
- [x] **T-8.5** Attendance reports per class, student and date; parent absence notifications. (§7.4, §13)
- [ ] **T-8.6** *(Later)* Offline scan queue that syncs when the connection returns.

### Phase 9: Fees and payments

- [x] **T-9.1** Fee calculation: class fee, discounts, half-fee, month handling. (§7.5)
- [x] **T-9.2** Student uploads a payment slip for a class and month; status `pending`; **duplicate detection** by file hash and reference number. (§7.5)
- [x] **T-9.3** Cashier or admin verification queue: approve or reject with reason, notifications. (§7.5)
- [x] **T-9.4** Receipt PDF with receipt number generated on approval. (§7.5)
- [x] **T-9.5** Payment history on the profile, unpaid list, fee-reminder job. (§7.5)
- [x] **T-9.6** Discounts management (sibling, half-fee). (§7.5)
- [x] **T-9.7** Monthly collection report. (§13)

### Phase 10: Lecture materials and access gating

- [x] **T-10.1** Lecture materials CRUD per class, session and month with flags: visibility, printable, downloadable. (§7.6)
- [x] **T-10.2** `MaterialAccessService`: enrolled **and** (paid, or free card, or preview, or within grace). *Done when* tests cover each combination. (§7.6)
- [x] **T-10.3** Student materials library grouped by month and session, with a locked state and a clear "upload your slip" prompt. (§7.6)
- [x] **T-10.4** Secure download and video streaming with signed URLs and range requests. (§10)
- [x] **T-10.5** Links to online papers inside materials. (§7.6)

### Phase 11: Printing counter

- [x] **T-11.1** `PrintService`: eligibility (paid or free card) and the per material, per student, per month limit. (§7.7)
- [x] **T-11.2** **Printing counter** (`/station/printing`): scan, photo, status per material, **Mark printed**. (§7.7)
- [x] **T-11.3** Reprint request with reason, admin approval, single-use allowance. (§7.7)
- [x] **T-11.4** Print audit trail and **daily print report**. (§7.7, §13)

### Phase 12: In-class MCQs and online papers

- [x] **T-12.1** Live quiz runs: lecturer starts and stops, Reverb events, live timer. (§7.8)
- [x] **T-12.2** Student live answering UI; optional restriction to checked-in students. (§7.8)
- [x] **T-12.3** Instant auto-marked results for the lecturer. (§7.8)
- [x] **T-12.4** **Online papers**: timed window, MCQs plus file-upload answers, manual marking. (§7.8)

### Phase 13: Private chat

- [x] **T-13.1** Chat threads and policies: student↔lecturer, parent↔teacher, **never student↔student**. Tests for every forbidden pair. (§11)
- [x] **T-13.2** Real-time chat UI with polling fallback and attachments through `FileService`. (§11)
- [x] **T-13.3** Report message, flagging, retention job, optional teacher availability hours. (§11)
- [x] **T-13.4** Admin chat audit view, permission-protected and logged. (§11, §14)

### Phase 14: Notifications and announcements

- [x] **T-14.1** Wire every event in §12 (approvals, new content, deadlines, reviews, payments, reminders, class changes, absences, chat). (§12)
- [x] **T-14.2** Announcements to everyone, a class or a group. (§12)
- [x] **T-14.3** In-app notification centre and PWA web push. (§12)
- [x] **T-14.4** Admin-editable notification templates. (§13)

### Phase 15: Admin panel completion and reports

- [x] **T-15.1** Settings UI for every key in §19, with validation. (§13)
- [x] **T-15.2** All reports in §13 with filters and CSV, XLSX and PDF export. (§13)
- [x] **T-15.3** Bulk CSV import with a validation preview (students, parents, classes, enrollments) and exports. (§13)
- [x] **T-15.4** Audit log viewer with filters. (§13, §14)
- [x] **T-15.5** Dashboards with Chart.js for each role.
- [x] **T-15.6** Backup schedule with `spatie/laravel-backup` and a backup status page. (§15)

### Phase 16: Hardening and launch

- [x] **T-16.1** **Authorization audit:** automated tests that every route and Livewire action returns `403` for the wrong role and for another family or class (IDOR tests). (§14)
- [x] **T-16.2** Security headers and CSP, rate limits, session settings. (§14)
- [x] **T-16.3** Performance pass: indexes, eager loading, caching, queue tuning. Scans respond in under one second. (§15)
- [x] **T-16.4** Accessibility and phone-layout pass on every key screen. (§15)
- [x] **T-16.5** Data export and delete or anonymize for a student or guardian. (§14)
- [x] **T-16.6** Demo seeders and a short user guide per role.
- [x] **T-16.7** Production guide: Nginx, PHP-FPM, Supervisor (queue and Reverb), cron, HTTPS, 50 MB limits, and a **tested backup restore**. (§3)

### Phase 17: Later

- [ ] **T-17.1** Online payment gateway.
- [ ] **T-17.2** Nursery daily and milestone reports.
- [ ] **T-17.3** Certificates and report cards.
- [ ] **T-17.4** Real SMS and WhatsApp gateways.
- [ ] **T-17.5** Switch on multi-institution tenancy (admin to create institutions, per-institution branding and domains).

---

## 21. 🧪 Testing strategy

- **Pest** feature tests for every task; **Livewire** component tests for interactive screens.
- **Authorization tests** on every resource: the wrong role gets `403`, and a user from another family or class cannot read or change the record.
- **File tests** with `Storage::fake`: fake extension, wrong magic bytes, oversize, ZIP with executable, infected sample (ClamAV test string), direct URL access.
- **Time-dependent rules** (deadlines, extensions, scan windows, late cutoffs, grace days, monthly access) use `travelTo()`.
- **State machines** (student, payment, submission, reprint) have a test for every allowed and every forbidden transition.
- **Services** (`AttendanceService`, `MaterialAccessService`, `PrintService`, `QuizGrader`, `ScheduleGenerator`) have unit tests with data providers for each rule in this README.
- Use **model factories** for every model. Seeders create realistic demo data.
- `composer qa` must pass before every commit.

---

## 22. 📋 Progress log and blockers

### Progress log

| Date | Task | Note |
|---|---|---|
| 2026-11-18 | T-0.1 | Create Laravel project with Sail, .env.example, .gitignore, docs/PROGRESS.md, docs/DECISIONS.md |
| 2026-11-18 | T-0.2 | Install packages (Fortify, Spatie Permission/Activitylog/Backup, Livewire, Reverb, DomPDF, Excel, Pest, Larastan, Pint) and configure composer qa script |
| 2026-11-18 | T-0.3 | Tailwind theme tokens (brand colors, animations, hover effects), base layouts (public, app, station, guest), responsive navigation |
| 2026-11-18 | T-0.4 | Responsive mobile-first UI component library (button, input, select, card, modal, table, tabs, badge, toast, empty-state, file-drop, countdown, pagination) |
| 2026-11-18 | T-0.5 | Multi-institution foundation: institutions, BelongsToInstitution trait with global scope, InstitutionContext, SettingsService reading config/portal.php defaults with typed DB overrides, EnsureModuleEnabled middleware |
| 2026-11-18 | T-0.6 | Seed roles & permissions (8 roles from §4), BasePolicy with object-level checks & Super Admin bypass, SuperAdminSeeder, permission middlewares |
| 2026-11-18 | T-0.7 | Audit logging with Spatie activitylog, audit() helper with causer & institution metadata, livewire AuditLogViewer with search & event filters |
| 2026-11-18 | T-0.8 | FileService with magic-byte signature check, 50MB limit, private disk UUID storage, file_assets table & model, signed download route & FileAssetPolicy |
| 2026-11-18 | T-0.9 | Image sanitization & EXIF stripping, deep ZIP inspection (entry & size limits, executable ban), queued ClamAV scan (ScanFileAsset) & malware quarantine |
| 2026-11-18 | T-0.10 | Chunked, resumable upload endpoint with Pion receiver, Resumable.js component with progress bar, retry & clear error states, feature tests |
| 2026-11-18 | T-0.11 | NotificationService with event-to-channel mapping, user notification preferences table, SmsChannelInterface & WhatsAppChannelInterface with log driver, GenericPortalNotification |
| 2026-11-18 | T-0.12 | Localization (lang/en/portal.php, lang/si/portal.php, SetLocale middleware, locale switcher endpoint) & Timezone helpers (current_timezone, to_institution_tz, to_utc, format_portal_datetime) |
| 2026-11-18 | T-0.13 | PWA manifest (public/manifest.json), 192/512/maskable icons, service worker (public/sw.js) with cache versioning & offline fallback view (resources/views/offline.blade.php), base layout integration |
| 2026-11-18 | T-0.14 | GitHub Actions automated CI workflow (.github/workflows/qa.yml) running composer qa on push and PR |
| 2026-11-18 | T-1.1 | Laravel Fortify full auth stack (login, register, password reset, 2FA challenge, email verify, awaiting-approval views), role-based dashboard redirects, account status validation (blocks suspended/rejected) & feature tests |
| 2026-11-18 | T-1.2 | Mandatory two-factor authentication (EnsureTwoFactorEnabled middleware) for Super Admin and Admin, TwoFactorSetup Livewire component with TOTP QR and recovery codes management, feature tests |
| 2026-11-18 | T-1.3 | Admin teacher invitation suite: user_invitations & teacher_profiles tables, email/SMS invite dispatch with expiring token, Livewire TeacherInvite manager with resend/revoke, and AcceptInvitation password activation flow |
| 2026-11-18 | T-1.4 | Parent self-registration suite: parent_profiles & child_registrations tables, child details capture with encrypted medical notes, statutory & photo release consents, SMS OTP & email verification triggers, and dynamic awaiting-approval view |
| 2026-11-18 | T-1.5 | Admin parent approvals queue: Livewire ParentApprovalsQueue with pending/active/rejected filtering, one-click approve, mandatory-reason rejection modal, ParentApproval/Rejection notifications, and audit logging |
| 2026-11-18 | T-1.6 | Nursery students & guardians roster: guardians, students, guardian_student, school_classes, enrollments tables & models, Livewire NurseryStudentManager with student CRUD, multi-guardian & multi-child linking, classroom group enrollment, and approval queue integration |
| 2026-11-18 | T-1.7 | User profile & account preferences: Livewire UserProfileManager with name/email/phone updating, password changing with current password verification, multi-language switching (English/Sinhala/Tamil), multi-channel notification preference matrix (Email/In-App/SMS/WhatsApp), and audit logging |
| 2026-11-18 | T-1.8 | Role-tailored dashboard shells for all 7 roles (Admin, Teacher, Parent, Student, Cashier, Printing Staff, Attendance Marshal), central dashboard role dispatcher, station kiosk integrations, and role-based access control |
| 2026-11-18 | T-1.9 | Admin user management directory: Livewire UserManager at /admin/users with name/email/phone search, status & role filters, suspension modal with mandatory reason, one-click reactivation, deactivation, UserPolicy, UserStatus enum, audit logging & full authorization protection |
| 2026-11-19 | T-2.1 | Public landing page with dynamic institution branding, admissions/portal status pill, dual-module pillars (Nursery & Tuition), trust metrics, security highlights, and mobile-first responsive design |
| 2026-11-19 | T-2.2 | Lecturer portfolio editor suite: Livewire PortfolioEditor at /teacher/portfolio with photo upload via FileService, headline, bio, qualifications, subjects tag input, dynamic sample learning materials repeater (§5.5), draft/pending/published workflow transitions, TeacherProfilePolicy, and audit logging |
| 2026-11-19 | T-2.3 | Admin portfolio review and publish queue: Livewire PortfolioReviewQueue at /admin/portfolios with status tabs (pending/published/rejected/all), full-profile inspection modal, one-click publish, mandatory-feedback revision request, unpublish, notifications (mail/db), and audit logging |
| 2026-11-19 | T-2.4 | Public faculty directory (/lecturers), lecturer portfolio view (/lecturers/{id}), and public class catalog (/classes) with subject/day/search filters, schedules, pricing in LKR, class application modal, and audit logging |
| 2026-11-19 | T-3.1 | Academic years, terms, and batches/groups management suite (§7.1): AcademicYear, Term, and Batch models/migrations, AcademicStructureManager Livewire component at /admin/academics with tabs, status transitions, current-year/term indicators, validation, audit logging & feature tests |
| 2026-11-19 | T-3.2 | Classes management CRUD suite (§7.1): Livewire ClassManager at /admin/classes with filters, metrics, full create/edit modal for institute_class and nursery_group, capacity, pricing in LKR, room/online URL, lecturer assignment, status toggling, deletion safety rules & feature tests |
| 2026-11-19 | T-3.3 | Weekly recurring schedules & dated sessions suite (§7.1): ClassSchedule and ClassSession models/migrations, ScheduleGenerator service with safe regeneration (never deleting sessions with operational data), ClassScheduleManager Livewire component at /admin/classes/{id}/schedule, cancellation modal with audit & feature tests |
| 2026-11-19 | T-3.4 | Holidays and closures suite (§7.1): Holiday model, migration, factory, AcademicStructureManager holidays tab with filters/modal, auto-cancellation of conflicting scheduled sessions, per-session cancellation and rescheduling in ClassScheduleManager with mandatory reasons, SessionCancelledNotification & SessionRescheduledNotification (mail/db), audit logging & feature tests |
| 2026-11-19 | T-3.5 | Student enrollment & waiting list engine with schedule clash detection (§7.1): EnrollmentService, ScheduleClashDetector (overlapping day/time algorithm), ClassEnrollmentManager Livewire component at /admin/classes/{id}/enrollments, capacity enforcement, automatic waiting list queue, waitlist position tracking, one-click promotion to active, drop enrollment with reason, re-enrollment, audit logging & comprehensive feature tests |
| 2026-11-19 | T-3.6 | Teacher & faculty workspace dashboard (§4, §7.1): TeacherDashboard Livewire component at /teacher/dashboard, assigned classes cards with capacity progress meters, upcoming dated sessions list with 'Today' indicators and online link launchers, student rosters viewer with class filtering & search, portfolio status card, multi-institution isolation & comprehensive feature tests |
| 2026-11-19 | T-3.7 | Year-end academic rollover engine (§7.1): AcademicRolloverService, AcademicRolloverManager Livewire wizard at /admin/academics/rollover, multi-step workflow (source/target year selection, quick-create modal, class checklist, timetable schedule replication, student rollover toggle, archival of past cycle, completion of source enrollments, target cycle activation), atomic DB transactions, audit logging & comprehensive feature tests |
| 2026-11-19 | T-4.1 | Nursery activities CRUD suite (§6.1): activities, activity_videos, activity_materials migrations and models, ActivityStatus enum (draft, published, closed) with badges, ActivityPolicy with role/institution isolation, ActivityManager Livewire component at /teacher/activities with metrics, status/class filters, search, full create/edit modal with age group presets, step-by-step instructions, publish date, deadline, allow_late toggle, lifecycle transitions (publish, close, reopen), soft delete & comprehensive feature tests |
| 2026-11-19 | T-4.2 | YouTube integration suite (§6.1): YoutubeService (ID extraction across watch, youtu.be, embed, shorts, live, and raw ID formats, public oEmbed title & thumbnail fetching with graceful offline fallback, health checker, youtube-nocookie.com privacy-enhanced URL generator), <x-youtube-player> Blade component with lazy loading & sandbox allow permissions, multiple video attachment & live preview in ActivityManager with drag reordering, inline thumbnail gallery & video watch modal, unit & feature tests |
| 2026-11-23 | T-4.3 | Additional learning materials suite (§6.1): ActivityMaterial model enhancements (isFile, isLink, downloadUrl, formattedSize, icon helpers), FileAssetPolicy update allowing institutional material downloads, ActivityManager Livewire component with segmented File Upload (via FileService, 50MB limit, magic-byte checks, private UUID storage) and Web Link attachment tabs, reordering, deletion, activity card materials strip with signed download routes & external links, unit & feature tests |
| 2026-11-23 | T-4.4 | Parent feed and activity page suite (§6.6): activity_submissions migration and model with ActivitySubmissionStatus enum (not_started, submitted, late, reviewed, returned), ParentActivityFeed Livewire component at /parent/activities with multi-child switcher, summary metric counters (total, todo, submitted, reviewed), search and status filter tabs, responsive activity cards with live countdown timers, ParentActivityShow Livewire component at /parent/activities/{activity} with step-by-step instructions, embedded youtube-nocookie lessons, signed learning material downloads, per-child status cards, teacher feedback review boxes, and comprehensive Pest feature tests |
| 2026-11-23 | T-4.5 | Activity deadlines & extensions engine (§6.2): deadline_extensions polymorphic migration and model, DeadlineExtensionService for granting class-wide and per-child extensions with mandatory reason and activity audit trail, NotificationService deadline_extended event dispatch to affected parents across channels, Activity effectiveDeadlineForStudent and isExtendedForStudent calculation, ActivityManager Livewire component with Extend Deadline modal, student selector, and extension audit log modal, live countdown update on Parent Feed and Show pages with extended badge and teacher reason callout, and comprehensive Pest feature tests |
| 2026-11-23 | T-4.6 | Parent submissions suite (§6.3): file uploads up to 50MB via FileService (mp4, mov, webm, pdf, images), note editing, file replacement with versioning (v1 -> v2...), soft delete and re-upload with incremented versions, full status state machine (NotStarted -> Submitted / Late -> Reviewed -> Returned -> Submitted), teacher notifications on submit, locking past deadline without allow_late or after review, ActivitySubmissionPolicy, version history timeline modal, and comprehensive Pest feature test suite covering every status transition |
| 2026-11-23 | T-4.7 | Teacher review screen suite (§6.4): ActivityReviewManager Livewire component at /teacher/activities/{activity}/reviews, class roster overview with submitted vs missing students, metrics bar (total, pending, reviewed, returned, not submitted), filter tabs and search, inspection of latest work (image, video, pdf), 8 nursery sticker awards (⭐, 🌟, 🎨, 👏, 🚀, 💖, 👍, ✨), encouraging feedback comments, mark reviewed with guardian notification, return for revision with mandatory reason, reopen reviewed work, version revision history modal, ActivityPolicy & ActivitySubmissionPolicy updates, and 12 comprehensive Pest feature tests |
| 2026-11-26 | T-4.8 | Student health & safety suite (§6.5): emergency_contacts and authorized_pickups tables and models, Student encrypted attributes for medical_notes and allergies, blood_group and emergency_notes, StudentPolicy strictly restricting health and pickup records to active enrolled teachers, guardians, and admins; NurseryStudentManager Health & Safety modal (Medical & Allergies, Contacts with priority, Authorized Pickups with active status toggle), ParentChildSafetyManager Livewire component at /parent/safety with multi-child switcher and photo identification upload, ParentApprovalsQueue automatic transfer of health notes and initial contacts, and comprehensive Pest feature tests |
| 2026-11-26 | T-4.9 | Parent progress view suite per child (§6.6): ParentChildProgressView Livewire component at /parent/progress with multi-child switcher, milestone progress statistics (total assigned, reviewed, pending, needs revision, not started, completion rate percentage), tabbed interface (activities breakdown with search and status filters, nursery sticker trophy cabinet showing teacher sticker awards and encouraging feedback, interactive quizzes & assessments hub ready for Phase 6), StudentPolicy viewProgress gate, navigation links, and 8 comprehensive Pest feature tests |
| 2026-11-26 | T-4.10 | Scheduled jobs suite for nursery module (§6.1): CheckActivityVideosHealthJob and nursery:check-video-health command checking YouTube oEmbed reachability, flagging broken/unreachable videos on activity_videos with last_checked_at and dispatching BrokenVideoLinkNotification (mail/db) to teachers with audit trail; SendActivityDeadlineRemindersJob and nursery:send-deadline-reminders command scanning approaching deadlines, verifying submission statuses, respecting child-specific extensions, and dispatching ActivityDeadlineReminderNotification to unsubmitted guardians with duplicate prevention via activity_deadline_reminders table; daily and hourly schedule registration in routes/console.php, and 5 comprehensive Pest feature tests |
| 2026-11-26 | T-5.1 | Assignments CRUD suite (§8, §10): assignments and assignment_attachments migrations, Assignment and AssignmentAttachment models, AssignmentStatus enum (draft, published, closed), AssignmentPolicy with strict institution/role isolation, AssignmentManager Livewire component at /teacher/assignments with metrics, filters, modal CRUD with selectable allowed file extensions (pdf, docx, zip, images, video), max 50MB file size, deadline, allow_late toggle, resubmission limits, total marks, pass marks, segmented attachments (FileService 50MB upload & external web links), lifecycle state transitions, soft deletes, and 14 comprehensive Pest feature tests |
| 2026-11-26 | T-5.2 | Assignment submissions suite (§8, §10): assignment_submissions table, AssignmentSubmission model, AssignmentSubmissionStatus enum (not_submitted, submitted, late, returned, graded), AssignmentSubmissionPolicy with strict multi-tenant student/parent/teacher/admin authorization; AssignmentShow Livewire component at /assignments/{assignment} with responsive detail view, multi-child switcher, deadline countdown, allowed file format & size badges, teacher attachments, verified coursework file upload (FileService magic-byte verification, 50MB max limit, per-assignment whitelist), note editor, replace submission with version incrementing (v1 -> v2...), soft-delete, version history timeline modal, lock after grading, and 16 comprehensive Pest feature tests |
| 2026-11-27 | T-5.3 | Assignment deadline extensions engine (§8, §14): polymorphic deadline_extensions integration for assignments, DeadlineExtensionService extended for class-wide and per-student extensions with mandatory reasons, NotificationService dispatch to student user and parent guardians with direct link to assignment, Assignment model effectiveDeadlineForStudent / isExtendedForStudent / latestExtensionForStudent helpers, AssignmentManager Livewire modal with scope selector (everyone vs individual student), new deadline picker strictly validated in future and after current deadline, mandatory reason, extension audit history log modal with past deadlines and author, AssignmentShow student/parent views with live extended badges, callout banner with reason and teacher author, unflagged on-time submission within extended deadline, and 12 comprehensive Pest feature tests |
| 2026-11-27 | T-5.4 | Lecturer review suite (§8): AssignmentReviewManager Livewire component at /teacher/assignments/{assignment}/reviews, class roster overview with submitted vs missing students, metrics bar (total, pending, graded, returned, missing), filter tabs & debounced search, inspection and download of submitted coursework files, Grade & Accept modal with validated marks (0 to total_marks) and written feedback, notification dispatch (submission_reviewed) to student and guardians, Return for Correction modal with mandatory reason, status machine transitions (Submitted / Late -> Graded / Returned -> Reopened), Version History modal displaying past attempts (v1, v2...), AssignmentPolicy reviewSubmissions gate & AssignmentSubmissionPolicy grade/review gates, review button in AssignmentManager, and 12 comprehensive Pest feature tests |
| 2026-11-27 | T-5.5 | Student coursework view & status suite (§8, §10): Student coursework hub (AssignmentList Livewire component) at /student/assignments with multi-child switcher, metric counters, status filter tabs (all, todo, submitted, graded, returned), enrolled class filter & search; dynamic /assignments role router directing students/parents to student hub and teachers/admins to manager; AssignmentShow grading results card with marks awarded, total marks, percentage, pass/fail badge against pass_marks, reviewer info, remarks, locked status; returned for revision banner with direct 'Upload Corrected Version' action; version history modal with past iterations, marks, and feedback; and 10 comprehensive Pest feature tests |
| 2026-11-27 | T-6.1 | Question model and question bank suite (§9): Question, QuestionOption, Tag models, migrations, and factories; QuestionType (single_choice, multiple_choice, true_false, matching, picture_choice, fill_in_the_blank, ordering, short_answer) and QuestionDifficulty enums; QuestionPolicy authorization; QuestionBank Livewire component at /teacher/question-bank with metrics, advanced filters (search, type, difficulty, tag, status), dynamic question builder for all 8 types, options manager, tag taxonomy with auto-creation, student preview modal with answer toggling, duplicate/clone, soft delete, Spatie activity logging, InstitutionFactory, and 17 comprehensive Pest feature tests |
| 2026-11-28 | T-6.2 | Question and option image and audio media support suite (§9, §10): FileService extended with audio magic-byte verification (MP3 ID3/sync, WAV RIFF, OGG OggS, M4A ftyp) and whitelist extension; FileAsset isAudio() and getInlineUrl() signed URL streaming; FileAssetPolicy institutional view authorization for question_asset and quiz_asset; FileDownloadController inline streaming response for images and audio; database migration adding media file asset references (image_file_id, audio_file_id to questions; image_file_id, audio_file_id, match_image_file_id to question_options); Question and QuestionOption relationships, helpers, and duplication preservation; QuestionBank Livewire component with file uploads (WithFileUploads), dropzones, previews, removals, and student preview modal media rendering; and 9 comprehensive Pest feature tests |
| 2026-11-28 | T-6.3 | Quiz builder suite with full settings and multi-target attachments (§9): QuizMode (standard, nursery, live, paper), QuizStatus (draft, published, archived), and QuizShowAnswersPolicy (after_submission, after_closing, never) enums; quizzes and quiz_questions migrations; Quiz and QuizQuestion models with dynamic total marks recalculation, score overrides, and duplication cloning; inverse relations on SchoolClass, ClassSession, Activity, and Question; QuizFactory and QuizQuestionFactory; QuizPolicy authorization registered in AppServiceProvider; QuizBuilder Livewire component at /teacher/quizzes with metrics, multi-dimensional filters, tabbed modal builder (settings, attachment targets: standalone, class, activity, session, and question sequencing), Question Bank picker modal, preview modal, duplicate, soft delete; navigation links; and 14 comprehensive Pest feature tests |
| 2026-11-28 | T-6.4 | Quiz attempt UI and engine suite (§9): QuizAttemptStatus enum (in_progress, completed, timed_out, abandoned); quiz_attempts and quiz_attempt_answers migrations; QuizAttempt and QuizAttemptAnswer models with persistent question and options shuffling, objective auto-grading, and time calculation; QuizAttemptPolicy registered in AppServiceProvider; QuizAttemptRunner Livewire component at /quizzes/{quiz} and /quizzes/{quiz}/attempt/{attempt?} supporting single choice, multiple choice, true/false, picture choice, fill in the blank, ordering (up/down arrow reordering), and short answer written response; live Alpine.js countdown timer with auto-submit on timeout, question navigator with answered/unanswered and flagged review states, review & finish submission confirmation modal, post-submission results summary with score, percentage, and pass/fail badge respecting show_answers_policy; and 11 comprehensive Pest feature tests |
| 2026-11-28 | T-6.5 | Matching (join) question UI and scoring suite (§9): QuestionOption matching pairs schema integration (text-to-text, picture-to-text, picture-to-picture); QuizAttempt auto-marking logic for matching questions supporting 100% correct scoring, partial credit, and negative marking penalty; QuizAttemptRunner interactive matching state, persistent target shuffling relative to premises, and action methods (pairMatching, unpairMatching, selectMatchingLeft, selectMatchingRight, resetMatching); responsive Alpine.js matchingRunner component with SVG dynamic bezier connector lines, distinctive color palette, touch/pointer drag-a-line support, and tap-to-pair selection; detailed results review screen displaying matched pairs breakdown with correctness badges; and 4 comprehensive Pest feature tests |
| 2026-11-28 | T-6.6 | QuizGrader auto marking, negative marking, and manual marking queue (§9): Dedicated QuizGrader service encapsulating objective question grading, optional negative marking deduction, and subjective question flagging (ShortAnswer leaves marks_awarded null, is_fully_graded false); database migration adding manual grading timestamps, grader foreign keys, and is_fully_graded flags to quiz_attempts and quiz_attempt_answers; QuizAttempt and QuizAttemptAnswer model relationship and status helper enhancements; Teacher QuizGradingQueue Livewire component with metrics bar, tabs (pending, graded, all), quiz and class filters, search, quick scoring buttons (100%, 50%, 0%), custom marks input, teacher feedback notes, and "Save & Grade Next" workflow; route and navigation integration in Quiz Builder; student attempt runner display of pending manual grading status; multi-institution isolation; and 7 comprehensive Pest feature tests |
| 2026-11-28 | T-6.7 | Nursery mode: large pictures and buttons, audio read-aloud, no timer, parent-assisted, friendly feedback (§9): Schema migration adding student_id, is_parent_assisted, reward_sticker, and parent_notes to quiz_attempts; QuizAttempt and Quiz model support for nursery mode (no countdown timer, remaining seconds returns null, expiration disabled, per-child attempt tracking); QuizGrader automatic reward sticker assignment (superstar, star, creative, welldone) and always-passed graduation; QuizAttemptRunner nursery mode enhancements including child selector for parents, Web Speech API audio read-aloud narration, audio prompt story player, large touch button options, picture choice cards with visual confirmation, instant sound/confetti encouragement toasts, and celebratory results screen without failure marks; ParentChildProgressView tab integration displaying nursery quizzes and sticker showcase; and 6 comprehensive Pest feature tests |
| 2026-11-29 | T-6.8 | Results and analytics per student, per question difficulty, class average, and the show-answers policy (§9): Show-answers policy enforcement in Quiz model and QuizAttemptRunner (AfterSubmission reveals answers immediately, AfterClosing hides answers and explanations until availability deadline passes, Never permanently hides answers from students, teacher/admin bypass); QuizAnalyticsService calculating class summary metrics (total attempts, distinct participants, class average score and percentage, pass rate, score range, median, avg time spent, manual grading count), question difficulty breakdown (Easy, Medium, Hard accuracy percentages and allocated marks), question-by-question item analysis (success rates, distractor option distribution), student results table with search and filtering, and streamed CSV export; Teacher QuizAnalytics Livewire component with interactive tabs, responsive charts/metrics, per-student attempt inspection modal, and CSV download; route registration and Quiz Builder analytics action link; and 9 comprehensive Pest feature tests |
| 2026-11-29 | T-7.1 | Public application form and lecturer notification suite (§5.3): Database migration creating applications table with applicant details, guardian information, emergency/medical notes, status (applied, lecturer_approved, rejected, registered), and institution-scoped application number; Application model and ApplicationStatus enum with relationships, helpers, and generation logic; NewApplicationReceivedNotification with mail and database channels; PublicApplicationForm Livewire component at /apply/{classId?} with multi-step student/guardian inputs, authenticated user prefill, class auto-selection, audit logging, and confirmation screen; ClassCatalog and LecturerPortfolioPage integration creating real applications; and 10 comprehensive Pest feature tests |
| 2026-11-29 | T-7.2 | Lecturer application review and decision queue suite (§5.3): Dedicated LecturerApplicationQueue Livewire component at /teacher/applications scoped strictly to classes taught by the authenticated lecturer (with admin cross-class override); metrics overview (pending review, approved, rejected, registered, total intake); multi-filter controls (search by student name, application reference, guardian, email or phone; status filter; class filter); full applicant dossier review modal (student personal details, applied class, guardian contact info, emergency & medical notes, applicant statement, and decision history); approval workflow transitioning status to lecturer_approved with optional remarks/notes, deciding user, and decided timestamp; rejection workflow enforcing mandatory reason validation (§5.3) transitioning status to rejected with decision reason; ApplicationApprovedNotification and ApplicationRejectedNotification notifications (mail and database channels); SMS fallback integration; comprehensive audit trail logging (application.lecturer_approved, application.rejected); navigation links in teacher sidebar and faculty workflows dashboard; and 11 comprehensive Pest feature tests |
| 2026-11-29 | T-7.3 | Super Admin student registration and unique Student ID issuance suite (§5.3, §7.3): StudentIdGeneratorService generating configurable, collision-free, institution-unique Student IDs (e.g. INS-26-00001); Student::generateInstituteStudentId model helper; StudentRegisteredNotification with mail and database channels; StudentRegistrationManager Livewire component at /admin/students featuring dual tabs ("Awaiting Registration" intake queue for lecturer_approved applications and "Registered Students" registry), multi-class enrollment linkages, photo upload with FileService integration, guardian profile and pivot linking, emergency contact creation, medical/accessibility notes, and direct walk-in student registration; route registration with role:super_admin|admin protection; navigation links in Admin dashboard and sidebar; and 8 comprehensive Pest feature tests |
| 2026-11-29 | T-7.4 | QrService opaque token, hashed storage, versioning, SVG and PNG output suite (§7.3): Database migration creating student_tokens table with token_hash (SHA-256), token_encrypted, qr_svg, version, prefix, is_active, issued_at, revoked_at, revocation_reason, and last_scanned_at; StudentToken model and Student model tokens/activeToken relationships; QrService service implementing high-entropy opaque token generation without personal data (LP1.<random>), SHA-256 hashed storage, strict single active token enforcement per student, version incrementing (v1, v2...), token revocation with reason, card reissue workflow, raw SVG markup and SVG data URI rendering, raw binary PNG and PNG data URI rendering, instant attendance scanner token resolution (hash lookup updating last_scanned_at), and detailed payload validation; automatic token generation during student registration in StudentRegistrationManager; attendance QR pass preview in student detail modal; and 9 comprehensive Pest feature tests |
| 2026-11-29 | T-7.5 | Printable student ID card PDF suite (§7.3): StudentIdCardPdfService generating high-resolution, production-grade PDF identity cards formatted for standard CR80 credit-card dimensions (85.6mm x 53.98mm dual-sided for dedicated PVC card printers) as well as printable A4 badge sheets with precision cut-and-fold guidelines; crisp base64-encoded student photo integration with stylized vector fallback avatar; high-contrast PNG QR code embedding via QrService with automated token provisioning; reverse-side terms, emergency contacts, and administrative return address; StudentPolicy printIdCard authorization enforcing multi-tenancy and permissions (admins, enrolled teachers, guardians, and the student themselves); StudentIdCardController offering download and browser print-streaming endpoints; StudentRegistrationManager UI integration with direct ID card download actions and print badge buttons; and 17 comprehensive Pest feature tests |
| 2026-11-29 | T-7.6 | Lost card revocation, automated reissuance, immediate QR invalidation, and audit logging suite (§7.3): QrService reissueToken and revokeActiveToken workflows deactivating superseded tokens with timestamp, revoker, and reason, while provisioning incremented version sequences (v1 -> v2); immediate scanner invalidation rendering old payloads dead on arrival across resolveStudentFromPayload and validatePayload; StudentPolicy manageCard gate restricting card management strictly to institution Super Admins and Admins; StudentIdCardController HTTP and JSON reissue and revoke endpoints; StudentRegistrationManager UI enhancements including table-row quick reissue action, modal reissuance and revocation workflows with warning banners, and full ID card / token history trail table (version, status, issuer, revoker, reason, last scan timestamp); Spatie Activitylog tracking (student.token_revoked, student.token_reissued); and 11 comprehensive Pest feature tests |
| 2026-11-29 | T-7.7 | Student private profile page with all sections and strict permissions suite (§7.2): StudentProfile Livewire component accessible at /students/{student}/profile and /student/profile shorthand; strict multi-tiered permissions via StudentPolicy (view, updatePersonalInfo, viewMedicalNotes, manageCard, printIdCard); full 6-tabbed architecture: Overview (demographics, encrypted medical/allergy notes, emergency protocols), ID Card & QR (§7.3 live SVG preview, stream/download PDF, lost card reissue/revoke actions, card history table), Enrolled Classes (schedules, lecturers, status), Academics & Marks (assignment submissions, marks, feedback, quiz attempts, scores), Guardians & Contacts (linked parents, emergency contacts with full CRUD, authorized pickups), and Records & Ledger (Phase 8 attendance, Phase 10 fee ledger, Phase 9 print quotas, Phase 12 messages placeholders); modal workflows for personal info edits, portrait photo upload, emergency contacts, and lost card reissuance; Student model assignmentSubmissions and quizAttempts relationships; and 15 comprehensive Pest feature tests |
| 2026-11-30 | T-7.8 | Optional student login and student dashboard suite (§7.2, §2 design principle 2): Dedicated StudentDashboard Livewire component replacing static view at /student/dashboard; dynamic student resolution and graceful unlinked account handling; digital attendance pass hero card with real student portrait, student code, active pass status, inline SVG QR code, and tap-to-enlarge high-contrast kiosk scanner modal; direct PDF ID card download integration; 4 key academic overview counters (enrolled classes, active pass status, pending coursework count, available quizzes count); enrolled classes section with lecturer name, schedule, room/link, and direct links to materials and coursework; pending coursework section with urgency badges, due dates, marks, and direct submission triggers; available quizzes section with assessment modes, time limits, and runner links; recent coursework submissions with version, marks, and lecturer feedback; recent quiz results with pass/fail badges and percentages; StudentActivation Livewire component at /student/activate for student self-service account activation using student_code and DOB; administrator login provisioning workflow in StudentRegistrationManager; login page student activation CTA; navigation links in app sidebar; and 15 comprehensive Pest feature tests |
| 2026-12-01 | T-7.9 | Free-card management suite (§5.4): free_cards database migration with institution scoping, concession type (full 100% / half 50%), mandatory reason, granted_by/revoked_by audit references, starts_on, review_on, expires_on, class_id (optional class scope vs all classes), status workflow (active, under_review, expired, revoked), and reminder tracking; FreeCardType and FreeCardStatus enums; FreeCard model with BelongsToInstitution scoping and date/eligibility helpers; Student model freeCards/activeFreeCards/hasActiveFreeCard/getActiveFreeCard priority helpers; FreeCardPolicy enforcing multi-tenancy and role permissions; FreeCardService handling grant (with automatic free_card source enrollment and registered->active student state transition), edit, renew, revoke, checkExpirations, and sendReviewReminders; FreeCardReviewReminderNotification (mail and database) and scheduled daily Artisan command free-cards:check-reviews; FreeCardManager Livewire dashboard at /admin/free-cards with metrics, search/type/status/class/review-due filters, and modals (grant, review/renew, edit, revoke); StudentRegistrationManager direct free-card issuance option and row shortcuts; StudentProfile and StudentDashboard concession badges and ledger integration; and 16 comprehensive Pest feature tests |
| 2026-12-01 | T-7.10 | Student status machine transitions with audit suite (§5.3): Enhanced StudentStatus enum with strict lifecycle transition matrix (registered->active/suspended/left, active->suspended/left, suspended->active/left, terminal left state), badgeClasses(), isTerminal(), and allowsPortalAccess() helpers; database migration adding student status audit metadata columns (status_reason, status_changed_at, status_changed_by, suspended_at, left_at) and immutable student_status_logs history table; StudentStatusLog model; StudentPolicy changeStatus authorization restricted to institution Super Admins and Admins; StudentStatusService enforcing atomic transactions, mandatory audit reason, dedicated student user login synchronization (suspended/deactivated/active without disrupting multi-role accounts), terminal Left cleanup (dropping active/waitlisted enrollments, revoking active Free Cards, and revoking active QR tokens), dual audit persistence (StudentStatusLog + Spatie Activitylog student.status_changed), and StudentStatusChangedNotification (mail and database) to student and linked guardians; QrService scan rejection for suspended or left students; StudentDashboard restricted access notice; FreeCardService integration; StudentRegistrationManager and StudentProfile UI status transition modals, dynamic status badges, warning banners, and audit history timeline; and 10 comprehensive Pest feature tests (with full Phase 7 suite passing: 122 tests, 557 assertions) |
| 2026-12-01 | T-8.1 | AttendanceService and scan logging suite (§7.4, §19): Created attendance_records (unique session_id+student_id, status present/late/absent/excused, method qr/manual, manual_reason) and scan_logs (student_id nullable, session_id nullable, token_id nullable, result ok/duplicate/outside_window/not_enrolled/revoked/unknown/blocked_unpaid, station, scanned_by, raw_payload_hash, notes) tables; AttendanceStatus, AttendanceMethod, and ScanResult enums; AttendanceRecord and ScanLog models with BelongsToInstitution scoping; Student and ClassSession attendance/scanLog relationships; AttendanceRecordPolicy enforcing multi-institution role permissions; AttendanceService implementing institution-timezone-aware session auto-detection and overlapping session picker escalation, configurable scan window (attendance.window_before_min / window_after_min), late rule cutoff (attendance.late_after_min), duplicate prevention, revoked token and suspended/left student rejection, unknown token rejection, optional fee-block gate (attendance.block_if_unpaid) with Full FreeCard exemption and approved payment check, manual attendance entry with mandatory reason and audit log, and 12 comprehensive unit tests (70 assertions) covering every ScanResult enum outcome |
| 2026-12-01 | T-8.2 | Attendance Station kiosk terminal suite (§7.4): AttendanceStation Livewire component at /station/attendance protected by super_admin/admin/attendance_marshal roles and two_factor.enforce; USB barcode/QR wedge keyboard-focus-locked scanner bar with instant Enter submission alongside live WebRTC camera QR scanning powered by html5-qrcode bundled via Vite (with 1.8s duplicate read cooldown); high-contrast verification card displaying a large student portrait photo via FileAsset signed URL (with initials avatar fallback), student code, status badge, green/amber/red banner outcomes, matched session info, and per-class fee clearance breakdown for all classes scheduled today; synthesized Web Audio API feedback chimes and error buzzes with station mute/unmute toggle; overlapping sessions picker modal for multi-class check-ins; optional station session lock dropdown; real-time recent scan log stream and daily check-in counters; updated sidebar navigation links; and 8 comprehensive Pest feature tests |
| 2026-12-01 | T-8.3 | Scan logging and rate-limited scan endpoint security suite (§14): Added configurable attendance.scan_rate_limit_per_min setting default in config/portal.php; migration adding ip_address column to scan_logs for forensic security auditing; ScanLogPolicy and Gate bindings in AppServiceProvider; named RateLimiter attendance-scan keyed per authenticated operator and IP; AttendanceScanController exposing JSON POST /station/attendance/scan protected by RBAC, two_factor.enforce, and throttle:attendance-scan middleware (returning 200/422 structured JSON and 429 Too Many Requests when throttled); Livewire RateLimiter throttling inside AttendanceStation::submitScan with red alert feedback and Spatie Activitylog audit('attendance.scan_rate_limited'); live AttendanceDashboard Livewire component at /attendance/dashboard replacing dummy placeholder with real daily telemetry and filterable scan_logs ledger; updated sidebar navigation links; and 6 comprehensive Pest feature tests |
| 2026-12-01 | T-8.4 | Manual attendance with required reason and audit trail suite (§7.4): Enhanced AttendanceService::markManual to capture previous_status and previous_method in central Spatie Activitylog audit('attendance.manual', ...) alongside markRemainingAbsentManual bulk session sweep; updated AttendanceRecordPolicy::markManual allowing nullable record gates restricted strictly to institution Super Admins and Admins; created ManualAttendanceManager Livewire workspace at /admin/attendance/manual featuring class/date/session roster picker, student search, per-student manual mark/override modal enforcing mandatory written reason (min 3 chars), bulk unmarked absent confirmation modal, and live recent manual override audit sidebar; added direct CTA links from AttendanceDashboard and sidebar navigation; replaced StudentProfile Phase 8 placeholder card with live AttendanceRecord history and quick override shortcut; and wrote 6 comprehensive Pest feature tests (with full Phase 8 + StudentProfile verification passing: 47 tests, 239 assertions) |
| 2026-12-01 | T-8.5 | Attendance reports per class, student and date with CSV/XLSX/PDF exports and parent absence notifications (§7.4, §13): Added absence_notified_at tracking migration and AttendanceRecord column/cast for idempotent alert delivery; created ParentAbsenceNotification (mail and database queued) integrated with NotificationService SMS/WhatsApp absence_alert routing; built AttendanceReportService delivering SQLite/MySQL-compatible class summary, student summary, daily ledger, and KPI aggregation with multi-word student search, strict multi-institution isolation, and teacher class scoping; built CSV (UTF-8 BOM), XLSX (AttendanceReportExport via Maatwebsite Excel), and landscape A4 PDF (DomPDF resources/views/pdf/attendance-report.blade.php) filtered exports; created attendance:send-absence-notifications Artisan command scheduled daily at 19:30 in routes/console.php; built AttendanceReportManager Livewire workspace at /admin/attendance/reports with By Class / By Student / By Date tabs, KPI cards, drilldown actions, export controls, and manual parent alert trigger; updated navigation links and AttendanceDashboard CTA; and wrote 7 comprehensive Pest feature tests (with full Phase 8 suite passing: 39 tests, 246 assertions; Pint & PHPStan Level 6 across 282 files clean) |
| 2026-12-02 | T-9.1 | Monthly fee calculation, discounts, half-fee concessions, and billing month engine (§7.5): Created DiscountType (percent/fixed), DiscountCategory (sibling/half_fee/merit/financial_aid/custom), and PaymentStatus (unpaid/pending/approved/rejected/free_card) enums; created discounts migration and Discount model with BelongsToInstitution scoping, soft deletes, activeForMonth scopes, and precision reduction math; added Discount relationships to Student and SchoolClass; implemented DiscountPolicy (SuperAdmin/Admin/Cashier/Teacher/Parent/Student multi-tenant RBAC) registered in AppServiceProvider; built FeeCalculationService supporting strict YYYY-MM/YYYY-MM-DD/Carbon month normalization in institution timezone, AcademicYear-bounded getBillingMonths generation, configurable fees.grace_days boundary calculation, Full/Half FreeCard precedence, Half-Fee and stacked percentage/fixed discounts safely clamped to zero, cross-institution rejection, and calculateStudentMonthlyFees portfolio totals; and wrote 8 comprehensive Pest unit tests (verified alongside FreeCardManagementTest and AttendanceServiceTest: 36 tests, 188 assertions; Pint & PHPStan Level 6 across 289 files clean) |
| 2026-12-02 | T-9.2 | Student payment slip upload and duplicate detection suite (§7.5): Created payments migration and Payment model (institution_id, student_id, class_id, canonical month, base_amount, discount_amount, amount, status, slip_file_id, slip_hash, reference_no, notes, submitted_by/at, reviewed_by/at, reject_reason) with soft deletes and relationships on Student and SchoolClass; added PaymentPolicy (registered in AppServiceProvider) and FileAssetPolicy privacy enforcement for payment_slip assets; created DuplicatePaymentSlipException and PaymentSlipService validating active enrollment, exemption guards, active slot guards (blocking redundant uploads while permitting re-upload after rejection), pre-sanitization SHA-256 slip_hash fingerprinting, normalized reference_no collision detection, FileService storage, InstitutionScope-safe multi-institution isolation, and Spatie audit logging (payment.slip_uploaded, payment.duplicate_detected); built StudentFeePayments Livewire portal at /student/fees with student/parent child switcher, live FeeCalculationService breakdown card, PDF/JPG/PNG slip upload form, duplicate alert warnings, and submission history ledger; wired StudentDashboard CTA and navigation links; and wrote 7 comprehensive Pest feature tests (verified alongside FeeCalculationServiceTest and StudentDashboardTest: 30 tests, 160 assertions; Pint & PHPStan Level 6 across 295 files clean) |
| 2026-12-02 | T-9.3 | Cashier and admin payment slip verification queue with approval/rejection workflows and notifications (§7.5): Created PaymentApprovedNotification and PaymentRejectedNotification (queued mail + database channels linking directly to student fee portal and carrying mandatory reject reason); built PaymentVerificationService implementing InstitutionScope-safe buildVerificationQueueQuery (search across student name, ID code, and reference number, class/month/status filtering), getQueueMetrics KPIs, atomic approve() and mandatory-reason reject() state transitions with Spatie Activitylog audits (payment.approved, payment.rejected), and deduplicated multi-channel recipient notification dispatch (student login, linked guardians, and submitter plus SMS fallback via NotificationService); built PaymentVerificationQueue Livewire workspace replacing placeholder /cashier/dashboard and serving /finance/payments (role:super_admin/admin/cashier + two_factor.enforce) with real-time KPIs, status tabs, inline slip preview/verification modal, and quick approve actions; updated sidebar links; and wrote 5 comprehensive Pest feature tests (verified alongside all Phase 9 suites: 20 tests, 154 assertions; Pint & PHPStan Level 6 across 299 files clean) |
| 2026-12-02 | T-9.4 | Official fee receipt PDF and automatic receipt numbering on payment approval (§7.5): Created receipts migration and Receipt model (institution_id, unique payment_id, institution-unique number, issued_at, pdf_file_id) with Payment::receipt() relation; implemented ReceiptPolicy (registered in AppServiceProvider) and FileAssetPolicy protection for receipt PDF assets; designed formatted DomPDF template resources/views/pdf/payment-receipt.blade.php displaying institution header, official receipt number, student & class details, gross/discount/net breakdown, reference number, and verifier; built ReceiptService featuring collision-free institution-scoped receipt number generation (RCP-{SLUG}-{YYYY}-{SEQ5}), idempotent generateForPayment() storing private FileAsset PDFs with Spatie audit logging (receipt.issued), and resilient downloadResponse() with on-demand regeneration fallback; hooked automatic receipt issuance into PaymentVerificationService::approve() and PaymentApprovedNotification; created ReceiptController endpoints (/finance/receipts/{receipt}/download and /finance/payments/{payment}/receipt); wired direct Receipt PDF download actions into PaymentVerificationQueue and StudentFeePayments; and wrote 4 comprehensive Pest feature tests (verified across all Phase 9 suites: 24 tests, 188 assertions; Pint & PHPStan Level 6 across 304 files clean) |
| 2026-12-02 | T-9.5 | Student profile payment history, unpaid enrollments desk, and scheduled fee-reminder job suite (§7.5): Created fee_reminder_logs migration and FeeReminderLog model tracking idempotent per-slot alerts (institution_id, student_id, class_id, canonical month, reminder_type); created FeeDueReminderNotification (queued mail + database with discounted amount, grace deadline, rejection reason when applicable, and fee upload CTA) paired with NotificationService SMS fee_due dispatch; built FeeReminderService implementing N+1-free getUnpaidSlots filtering (excluding paid, free classes, and Full FreeCard exemptions while factoring half-fee and active discounts), configurable fees.reminder_days_before pre-cutoff window checks, idempotent sendRemindersForInstitution, and sendReminderForSlot; integrated live current-month fee summary and complete Payment & Receipt PDF history table into StudentProfile; built UnpaidStudentsManager Livewire workspace at /finance/unpaid (role:super_admin/admin/cashier + two_factor.enforce) with KPI strip, month/class/status/search filters, single-slot and bulk reminder dispatch; added fees:send-reminders Artisan command scheduled daily at 08:30 in routes/console.php; updated navigation and verification queue links; and wrote 4 comprehensive Pest feature tests (verified across Phase 9, FreeCard, and StudentProfile suites: 59 tests, 314 assertions; Pint & PHPStan Level 6 across 310 files clean) |
| 2026-12-02 | T-9.6 | Fee discounts management (sibling, half-fee, merit, financial aid, custom) suite (§7.5): Built DiscountService implementing InstitutionScope-safe grant(), automatic guardian-based findSiblingsForStudent() and grantWithSiblings(), update(), setActiveState(), and soft-delete workflows with validation guards (positive values, percent <= 100%, mandatory written reason, end >= start date) and Spatie Activitylog audits (discount.granted, discount.updated, discount.deactivated, discount.reactivated, discount.deleted); built DiscountManager Livewire workspace at /finance/discounts (role:super_admin/admin/cashier + two_factor.enforce) featuring KPI strip, category/class-scope/active/search filters, automatic Half-Fee 50% preset, live guardian-linked sibling detection checkboxes, and Edit/Pause/Reactivate/Delete actions; integrated live Discount rows and Manage Discounts shortcut into StudentProfile, PaymentVerificationQueue, and sidebar navigation; and wrote 5 comprehensive Pest feature tests (verified across all 6 Phase 9 suites: 33 tests, 266 assertions; Pint & PHPStan Level 6 across 312 files clean) |
| 2026-12-02 | T-9.7 | Monthly collection and unpaid fee report with filtered CSV, XLSX, and PDF exports (§13): Built MonthlyCollectionReportService computing InstitutionScope-safe monthly KPIs (expected net, collected, pending review, outstanding due, concessions granted, recovery rate %), per-class collection breakdowns (including historical collections for dropped students), verified receipt ledgers, and unpaid slot reuse via FeeReminderService; created MonthlyCollectionReportExport (Maatwebsite Excel) and landscape A4 DomPDF template resources/views/pdf/monthly-collection-report.blade.php delivering filtered CSV (UTF-8 BOM), XLSX, and PDF downloads across all 3 report views; built MonthlyCollectionReport Livewire desk at /finance/reports (role:super_admin/admin/cashier + two_factor.enforce) with By Class Summary / Collected Receipts / Unpaid Students tabs, month/class/search filters, receipt drilldown, and export controls; updated sidebar navigation and PaymentVerificationQueue CTA; and wrote 4 comprehensive Pest feature tests (verified across all 7 Phase 9 suites: 37 tests, 306 assertions; Pint & PHPStan Level 6 across 315 files clean) |
| 2026-12-02 | T-10.1 | Lecture materials CRUD per class, session, and billing month with visibility, printable, and downloadable flags (§7.6): Added MaterialKind (file, link, note) and MaterialVisibility (paid_only, preview) enums; created learning_materials migration (polymorphic materialable linking SchoolClass/ClassSession, institution_id, class_id, session_id, title, description, kind, file_id, url, content, visibility, is_printable, is_downloadable, canonical month, sort, created_by, soft deletes) and LearningMaterial model alongside learningMaterials() relations on SchoolClass and ClassSession (matching ClassSession::hasAttachedData() guard); implemented LearningMaterialPolicy (registered in AppServiceProvider) enforcing institution scope and strict teacher class ownership; built LearningMaterialService with FileService private uploads (purpose material, up to 50 MB), FeeCalculationService canonical month normalization, session-to-class validation, inline flag toggling, and Spatie Activitylog audits (material.created, material.updated, material.deleted); built MaterialManager Livewire CRUD workspace at /teacher/materials (role:super_admin/admin/teacher + two_factor.enforce) with KPI strip, class/session/month/kind/visibility/search filters, inline flag toggles, and create/edit/delete modals; added Lecture Materials sidebar link; and wrote 7 comprehensive Pest feature tests (7 passed, 56 assertions; Pint & PHPStan Level 6 across 322 files clean) |
| 2026-12-02 | T-10.2 | Lecture material access gating service covering all enrollment and concession combinations (§7.6): Built MaterialAccessService integrating InstitutionScope-safe active Enrollment enforcement (blocking unenrolled, dropped, suspended, left, rejected, and cross-institution students regardless of preview, grace, or global free card), inactive student checks, monthly approved Payment verification isolated per class and canonical month, Full FreeCard / zero-fee class / 100% Discount exemptions via FeeCalculationService (while keeping unpaid Half FreeCard locked after grace), MaterialVisibility::Preview unlocks, and exact institution-timezone grace period boundaries via fees.grace_days; exposed detailed diagnostics (reason, payment_status, latest_payment_id, reject_reason, needs_slip_upload, can_download, can_print, fee_summary), SQLite/SQL-portable N+1-free evaluateMany() batch evaluation, and evaluateForUser() covering admin, assigned teacher, printing staff, student, and linked guardian accounts; and wrote 7 comprehensive Pest tests covering every combination (verified across Phase 10 suites: 14 passed, 142 assertions; Pint & PHPStan Level 6 across 323 files clean) |
| 2026-12-02 | T-10.3 | Student materials library grouped by month and session with locked states and slip upload prompts (§7.6): Built MaterialsLibrary Livewire portal at /student/materials/{student?} (role:super_admin/admin/student/parent + two_factor.enforce) supporting student self-access, guardian child switcher, KPI strip (total, unlocked, locked, months awaiting slip), class/month/kind/access/search filters, N+1-free MaterialAccessService::evaluateMany() batch evaluation, and hierarchical Month -> Session & Class-Level Resources grouping; enforced strict locked state hiding URLs, note contents, and file download routes from DOM and rejecting server-side openMaterialNote() probes on locked items (403); rendered month-level and per-item locked diagnostics (unpaid, payment_rejected with reject reason, payment_pending) with clear Upload your slip CTAs deep-linking directly to StudentFeePayments pre-selected by student, class_id, and month; added sidebar navigation links and StudentDashboard quick action; and wrote 5 comprehensive Pest feature tests (verified across all 3 Phase 10 suites: 19 passed, 191 assertions; Pint & PHPStan Level 6 across 324 files clean) |
| 2026-12-02 | T-10.4 | Secure material download and HTTP byte-range video/audio streaming with expiring signed URLs (§10): Built SecureMediaStreamService parsing single HTTP Byte Range headers (leading, middle, open-ended, and suffix ranges) to serve 206 Partial Content chunks (64 KB buffered streaming with Accept-Ranges: bytes, Content-Range, Content-Length, X-Content-Type-Options: nosniff, Cache-Control: private, no-store, and 416 Range Not Satisfiable on invalid/out-of-bounds ranges); added LearningMaterial::getDownloadUrl() and getStreamUrl() expiring temporary signed route helpers; built MaterialFileController (/materials/{material}/download and /materials/{material}/stream under signed + two_factor.enforce middleware) enforcing MaterialAccessService authorization, guardian child verification, and is_downloadable attachment guards (403 on non-downloadable items for students while permitting inline streaming); tightened FileAssetPolicy and FileDownloadController for material assets to delegate strictly to MaterialAccessService and share SecureMediaStreamService range streaming (including ?download=1 enforcement); wired signed streaming/download links and an embedded HTML5 video/audio player modal (with controlsList="nodownload" when stream-only) into MaterialsLibrary; and wrote 4 comprehensive Pest feature tests (verified across all 4 Phase 10 suites: 23 passed, 262 assertions; Pint & PHPStan Level 6 across 326 files clean) |
| 2026-12-02 | T-10.5 | Links to online papers inside lecture materials plus GitHub QA CI fixes (§7.6): Added quiz_id migration for learning_materials, MaterialKind::Paper enum case (purple Paper badge), LearningMaterial::quiz()/isPaper()/getPaperUrl() and inverse Quiz::learningMaterials() relationships; updated LearningMaterialService with resolveQuizForClass() (validating same-institution existence and class compatibility for class-scoped papers, while permitting institution-wide papers) and audit logging; extended MaterialManager with Online Paper selector (preferring QuizMode::Paper quizzes) and table metadata; wired MaterialsLibrary to launch published papers (/student/quizzes/{quiz}?material={id}) when unlocked while hiding locked paper links; hardened QuizAttemptRunner::mount() to enforce MaterialAccessService gating on material-linked papers without affecting standalone quizzes; fixed FileAssetPolicy fallback for unlinked Nursery ActivityMaterial purpose=material assets, updated stale Student/Attendance expectations in DashboardShellsTest, and disabled Composer process timeout for composer qa so full repository CI runs complete cleanly; and wrote 3 comprehensive Pest feature tests (verified across Phase 10, QuizAttempt, ActivityMaterial, and DashboardShells suites plus full composer qa run cleanly across all 327 PHPStan files) |
| 2026-12-03 | T-11.1 | Printing counter eligibility, monthly per-material limits, and reprint allowance service (§7.7): Added ReprintRequestStatus enum (pending, approved, rejected); created print_records and reprint_requests migrations and PrintRecord/ReprintRequest models alongside printRecords() relations on LearningMaterial and Student; implemented PrintRecordPolicy and ReprintRequestPolicy (registered in AppServiceProvider); built PrintService enforcing InstitutionScope-safe active enrollment, inactive student guards, is_printable requirement, strict paid/Full FreeCard/exempt financial clearance (explicitly blocking unpaid students during grace period, on Preview materials, and unpaid Half FreeCard holders), configurable printing.max_per_material_per_month limits, pessimistic DB row locking in markPrinted(), N+1-free evaluateManyForStudent() batch evaluation, single-use approved reprint consumption (requestReprint, approveReprint, rejectReprint), and Spatie Activitylog audits (printing.marked, printing.reprint_requested, printing.reprint_approved, printing.reprint_rejected, printing.reprint_used); and wrote 5 comprehensive Pest feature tests (5 passed, 70 assertions; Pint --test & PHPStan across 335 files clean) |
| 2026-12-03 | T-11.2 | Printing counter kiosk (/station/printing) with QR verification, identity photo, monthly clearance, and Mark printed workflow (§7.7): Extended PrintService with resolveStudentCounterScan() and loadStudentCounterData() supporting SHA-256 StudentToken QR verification, student code fallback lookup, revoked-token and inactive-student blocking, enrolled classes + monthly payment status summaries, and printable material eligibility evaluations; built PrintingStation Livewire kiosk component at /station/printing (role:super_admin/admin/printing_staff + two_factor.enforce) featuring USB-wedge + camera QR scanner, rate limiting, student photo verification card, class/month payment badges, class/month/status queue filters, inline printable file viewer links, live Mark printed actions (recording print_records and immediately updating status to Printed on date), audio feedback, and Today's Printed Queue counter feed; updated Printing Station sidebar link; and wrote 3 comprehensive Pest feature tests (verified alongside PrintServiceTest and DashboardShellsTest: 17 passed, 148 assertions; Pint --test & PHPStan across 336 files clean) |
| 2026-12-03 | T-11.3 | Reprint request workflow with written reason, admin approval queue, and single-use extra print allowance (§7.7): Extended PrintingStation with Request Reprint CTA and modal on monthly-limit-reached items (validating mandatory reason, persisting pending ReprintRequest via PrintService, and updating row state to Reprint Pending Approval / Awaiting Admin Approval while automatically exposing Reprint Approved (1 Copy) + Mark printed upon approval); built ReprintApprovalQueue Livewire admin workspace at /admin/reprints (role:super_admin/admin + two_factor.enforce) featuring KPI strip (pending review, approved ready, approved & used, rejected), status filter tabs, search across student/material/requester/reason, quick Approve (+1) action, decision modal with mandatory rejection reason, and used_at consumption tracking; added Reprint Approvals sidebar navigation link; and wrote 3 comprehensive Pest feature tests covering RBAC, end-to-end counter-to-admin approval and single-use consumption, mandatory rejection reason validation, and multi-tenancy isolation (verified across all 3 Phase 11 suites: 11 passed, 152 assertions; Pint --test & PHPStan across 337 files clean) |
| 2026-12-03 | T-11.4 | Print audit trail and daily print report with CSV, XLSX, and PDF exports (§7.7, §13): Built DailyPrintReportService computing InstitutionScope-safe daily and custom date-range KPIs in institution timezone (total transactions, total copies, initial copies, reprint copies, unique students, unique materials), per-material handout breakdowns, per-operator breakdowns, paginated PrintRecord activity logs (with InstitutionScope-safe eager loading across all related models), and Spatie Activitylog printing audit trail (printing.marked, printing.reprint_requested, printing.reprint_approved, printing.reprint_rejected, printing.reprint_used) strictly scoped to the active institution; created DailyPrintReportExport (Maatwebsite Excel) and landscape A4 DomPDF template resources/views/pdf/daily-print-report.blade.php delivering filtered UTF-8 BOM CSV, XLSX, and PDF downloads across Print Activity Log, Summary by Material, and Print Audit Trail modes; built DailyPrintReport Livewire component at /admin/printing/reports (role:super_admin/admin/printing_staff + two_factor.enforce) with 6-card KPI strip, 3 report mode tabs, date/class/operator/print-type/audit-event/search filters, and export controls; added Daily Print Report sidebar navigation link and quick header links from PrintingStation and ReprintApprovalQueue; and wrote 4 comprehensive Pest feature tests covering RBAC, timezone day-boundary KPIs, all 5 audit events, multi-mode filtering and exports, and strict multi-tenancy isolation (verified across Phase 11 and DashboardShells suites: 24 passed, 256 assertions; Pint --test & PHPStan across 340 files clean) |
| 2026-12-03 | T-12.1 | Live quiz runs with lecturer start/stop controls, Laravel Reverb broadcast events, and server-synchronized live timer (§7.8): Added LiveQuizRunState enum (lobby, running, closed), live_quiz_runs migration + live_quiz_run_id foreign key on quiz_attempts, LiveQuizRun model & factory, and inverse relations on Quiz, ClassSession, and QuizAttempt; implemented LiveQuizRunPolicy (registered in AppServiceProvider) and LiveQuizRunService enforcing row-locked state transitions (openLobby, startRun, launchImmediate, setCurrentQuestion, extendTimer, stopRun, syncExpiration), unique join codes, attendance check-in evaluation (isStudentCheckedInForRun), automatic in-progress QuizAttempt grading via QuizGrader on manual stop or timer expiration, and Spatie Activitylog audits; configured private Reverb broadcast channels (live-quiz.{runId} and class-session.{sessionId}.live-quiz) in routes/channels.php + bootstrap/app.php, Echo client setup in resources/js/echo.js, and 5 ShouldBroadcastNow Reverb events (LiveQuizLobbyOpened, LiveQuizStarted, LiveQuizQuestionChanged, LiveQuizTimerUpdated, LiveQuizStopped); built LiveQuizConsole Livewire workspace at /teacher/quizzes/{quiz}/live/{run?} (role:super_admin/admin/teacher + two_factor.enforce) with lobby configuration, live 1s Alpine countdown timer synced with server ends_at & Echo Reverb listeners, +30s/+1m/+2m timer extensions, synchronized question pacing, classroom metrics, and recent runs history; added Live Run CTA in QuizBuilder; and wrote 5 comprehensive feature tests (verified alongside QuizBuilderTest, QuizAttemptTest, QuizAnalyticsTest, and QuizGraderTest: 50 passed, 276 assertions; Pint --test & PHPStan across 353 files clean) |
| 2026-12-03 | T-12.2 | Student live answering UI and optional checked-in attendance gating (§7.8): Extended LiveQuizRunService with findByJoinCode(), getStudentActiveRuns(), evaluateStudentEligibility() (enforcing institution match, active student profile, active enrollment, optional Present/Late attendance check-in for the linked ClassSession when require_checkin is true, and active run checks), startOrResumeStudentAttempt() (preserving shuffle settings and single-attempt-per-run uniqueness), and submitStudentAttempt() via QuizGrader; updated QuizAttempt::getRemainingSeconds() to synchronize live attempt countdowns directly against LiveQuizRun::remainingSeconds(); built LiveQuizRunner Livewire room at /student/live-quiz/{run?} (role:student) with join-by-code lookup, active classroom lobby list with Check-In Required/Checked-In badges, entry restriction screen with QR pass CTA, synchronized Waiting Room transitioning automatically via Echo Reverb listeners (.live-quiz.started, .timer_updated, .question_changed, .stopped) + polling fallback, interactive MCQ/True-False/Multiple-Choice/text answering UI with live countdown timer, and instant auto-marked score & question review upon submit or run expiration; wired Live Class Quiz links in the sidebar and StudentDashboard; and wrote 4 comprehensive Pest feature tests (verified alongside LiveQuizRunTest, QuizAttemptTest, QuizBuilderTest, and DashboardShellsTest: 47 passed, 259 assertions; Pint --test & PHPStan across 354 files clean) |
| 2026-12-04 | T-12.3 | Instant auto-marked results for the lecturer with live Reverb leaderboard and question accuracy breakdown (§7.8): Added LiveQuizSubmissionRecorded ShouldBroadcastNow Reverb event dispatched on private-live-quiz.{runId} inside LiveQuizRunService::submitStudentAttempt(); extended LiveQuizRunService with getRunResultsSummary() (computing run-isolated KPIs for joined/in-progress/submitted counts, pass rate, class average score & percentage, high/low scores, ranked student leaderboard with name/code search, and per-question accuracy plus live option choice distributions across submitted and in-progress answers) and exportRunResultsCsv() UTF-8 BOM download; upgraded LiveQuizConsole (/teacher/quizzes/{quiz}/live/{run?}) and live-quiz-console.blade.php with real-time Echo submission listeners (.live-quiz.submission_recorded), tabbed Instant Auto-Marked Results (Student Leaderboard vs Question Accuracy with green correct-option bars), participant search, and Export Run CSV action; and wrote 2 comprehensive Pest feature tests (verified alongside LiveQuizRunTest, StudentLiveQuizAnsweringTest, QuizAnalyticsTest, and QuizGraderTest: 27 passed, 227 assertions; Pint --test & PHPStan across 355 files clean) |
| 2026-12-05 | T-12.4 | Online papers with timed window enforcement, MCQs plus file-upload answers, and manual marking workflow (§7.8): Added QuestionType::FileUpload (marked manual via isAutoMarked()) and migration 2026_12_04_150000_add_file_upload_to_quiz_attempt_answers_table adding file_asset_id foreign key on quiz_attempt_answers; extended QuizAttemptAnswer with fileAsset() relation, temporary signed getFileDownloadUrl(), and updated isAnswered()/isPendingManualGrading() checks; updated QuizAttempt::getRemainingSeconds() to cap active attempt countdowns by the paper's ends_at availability window deadline and updated pendingManualGradingCount() to track both ShortAnswer and FileUpload items; extended QuizGrader to auto-mark MCQs/objective items while routing FileUpload answers cleanly into getManualGradingQueueQuery() and recalculating combined paper totals upon manual marking; updated QuestionBank (controller + Blade) to create/edit FileUpload questions; extended QuizAttemptRunner with WithFileUploads, saveFileAnswer() via FileService (signature-verified private storage under purpose quiz_answer_upload for PDF/JPG/PNG/ZIP up to 50 MB), removeFileAnswer(), and file attachment review links; upgraded QuizGradingQueue (fixing pre-existing SchoolClass title column selection and displaying downloadable student file attachments in queue rows and grading modal); and wrote 2 comprehensive Pest feature tests covering timed window caps/auto-timeouts, forged-signature upload rejection, mixed MCQ + file-upload paper submission, signed download authorization, and manual grading recalculation (verified across all 9 Quiz & Paper suites: 75 passed, 477 assertions; Pint --test & PHPStan across 356 files clean) |
| 2026-12-05 | T-13.1 | Private 1:1 chat threads, strict child-safety policies, and exhaustive forbidden-pair test suite (§11, §14): Added ChatThreadStatus and ChatReportStatus enums, migration 2026_12_05_160000_create_chat_tables (chat_threads with unique thread_key and soft deletes, chat_messages with attachment/read_at/flagged_at/soft deletes, and chat_reports), plus ChatThread, ChatMessage, and ChatReport models and factories; built ChatThreadService enforcing strict 1:1 class-scoped pairs (allowing only active-enrollment Student<->Lecturer on InstituteClass and linked-guardian Parent<->Teacher, while blocking Student<->Student, Parent<->Student, Parent<->Parent, Teacher<->Teacher, non-class lecturers, Nursery student direct chat, non-chat staff/admin roles in 1:1 threads, dropped/suspended students, self-chat, disabled institution chat.enabled settings, and cross-institution pairs) alongside openOrGetThread(), sendMessage(), markThreadRead(), closeThread(), getThreadsForUser(), and audit logging; implemented ChatThreadPolicy, ChatMessagePolicy, and ChatReportPolicy (registered in AppServiceProvider with SuperAdmin participant bypass disabled and explicit chat.audit permission checks) and tightened FileAssetPolicy for chat_attachment assets; and wrote 4 comprehensive feature tests verifying every allowed and 20 distinct forbidden pair scenarios (verified alongside DashboardShellsTest: 13 passed, 181 assertions; Pint --test & PHPStan across 369 files clean) |
| 2026-12-06 | T-13.2 | Real-time 1:1 private chat UI with polling fallback and FileService attachments (§11, §14): Added ShouldBroadcastNow Reverb events ChatMessageSent (chat.message.sent) and ChatThreadRead (chat.thread.read) dispatching on PrivateChannel('chat-thread.{threadId}') and authorized same-institution thread participants in routes/channels.php; added ChatMessage::getAttachmentDownloadUrl() temporary signed download helper; extended ChatThreadService with real-time broadcast dispatches, getUnreadCountsByThread(), getUnreadCountForUser(), and child-safe getPermittedContactsForUser() (never exposing peer students, unrelated lecturers, or nursery student direct chats); built Livewire ChatInbox component (/chat/{thread?}, route chat.index, role:teacher|parent|student) and two-column UI view with Alpine Echo WebSocket listeners + wire:poll.4s fallback, New Conversation modal, XSS-safe escaping, read receipts, thread closing, disabled chat banner, and FileService private uploads (purpose chat_attachment for pdf/jpg/jpeg/png/zip with magic-byte validation); scoped the Private Chat sidebar link with unread badge in nav-links.blade.php; and added ChatInboxAndRealtimeTest (verified alongside ChatThreadAndPolicyTest and DashboardShellsTest: 17 passed, 266 assertions; Pint --test & PHPStan across 372 files clean) |
| 2026-12-06 | T-13.3 | Child-safety message reporting, flagging, retention job, and optional teacher availability hours (§11, §14): Added migration 2026_12_06_100000_add_chat_hours_to_teacher_profiles_table and chat_hours cast/property on TeacherProfile; extended ChatThreadService with reportMessage() (authorizing counterparty reporters via ChatMessagePolicy::report, creating open ChatReport rows, auto-flagging messages via flagged_at/flagged_by, rejecting duplicates/short reasons, and logging audits), getTeacherAvailability() and saveTeacherAvailability() (supporting per-teacher schedule hours overriding institution chat.hours settings across institution timezones with optional strict pause for student/parent sends outside hours while still letting teachers reply), and enforceRetention() (honoring per-institution chat.retention_days to soft-delete expired unflagged messages and empty threads while preserving flagged or open-reported evidence); created EnforceChatRetentionJob and chat:enforce-retention console command scheduled daily at 03:00 in routes/console.php; upgraded Livewire ChatInbox and chat-inbox.blade.php with Report Message modal, Flagged/Reported status pills, Availability Hours configuration modal for teachers, and outside-hours status banners; and added ChatSafetyRetentionAndHoursTest (verified alongside ChatInboxAndRealtimeTest, ChatThreadAndPolicyTest, and DashboardShellsTest: 20 passed, 308 assertions; Pint --test & PHPStan across 375 files clean) |
| 2026-12-06 | T-13.4 | Permission-protected and audit-logged admin chat audit console (§11, §14): Added ChatReportStatus::badgeClass(); tightened ChatThreadService::closeThread() to require SuperAdmin or same-institution Admin holding chat.audit, and added recordAuditDirectoryView(), viewThreadAudit() (recording chat.audit.thread_viewed with thread/class/participant metadata), and reviewChatReport() (transactional Reviewed/Dismissed resolution, optional flag clearing when no open reports remain, optional parent thread closure, and chat.report.reviewed audit log); built Livewire ChatAuditViewer component (/admin/chat-audit/{thread?}, route admin.chat-audit, middleware permission:chat.audit + two_factor.enforce) and chat-audit-viewer.blade.php featuring KPI summary cards, Flagged Reports queue, Conversations browser, Audit Trail feed (chat.* events), read-only thread transcript inspector surfacing soft-deleted retention evidence and signed FileService attachment downloads without participant impersonation, and report review/dismissal modal; added @can('chat.audit') Chat Audit & Reports sidebar link in nav-links.blade.php; and added ChatAuditViewerTest covering permission/2FA/cross-institution enforcement, audit logging on every inspection, soft-deleted evidence visibility, attachment download access, and report resolution/dismissal (verified alongside ChatSafetyRetentionAndHoursTest, ChatInboxAndRealtimeTest, ChatThreadAndPolicyTest, and DashboardShellsTest: 22 passed, 352 assertions; Pint --test & PHPStan across 376 files clean) |
| 2026-12-06 | T-14.1 | Complete §12 portal event notification wiring across all workflows: Enhanced NotificationService with string/array notifications.channels normalization plus shared resolveClassRecipients() and notifyClassRecipients() helpers; wired new-content activity_material notifications on LearningMaterialService::create(), ActivityManager publish/save, AssignmentManager publish/save, and QuizBuilder publish/save (filtering strictly to active enrollments and active users); added migration 2026_12_06_120000_create_assignment_deadline_reminders_table, AssignmentDeadlineReminder model, SendAssignmentDeadlineRemindersJob, and assignments:send-deadline-reminders console command scheduled hourly in routes/console.php for idempotent approaching assignment deadline reminders; wired submission_reviewed notifications in QuizGrader::recalculateAttempt() upon manual marking completion; unified session cancellation and reschedule SMS/WhatsApp notification dispatch via NotificationService (class_rescheduled) inside ClassScheduleManager; wired chat_message portal notifications in ChatThreadService::sendMessage() honoring user channel opt-outs; and wrote SectionTwelveNotificationWiringTest (verified alongside NotificationFoundationTest, HolidaysAndSessionCancellationTest, AssignmentManagerTest, QuizBuilderTest, QuizGraderTest, ChatInboxAndRealtimeTest, and ChatThreadAndPolicyTest: 58 passed, 455 assertions; Pint --test & PHPStan across 380 files clean) |
| 2026-12-06 | T-14.2 | Targeted announcements to everyone, a class, or a group/batch (§12): Added AnnouncementScope enum (everyone, class, group), migration 2026_12_06_140000_create_announcements_table (with soft deletes, pinning, publish_at scheduling, sent_at tracking, and recipient counts), Announcement model, and AnnouncementPolicy (registered in AppServiceProvider, limiting Teachers strictly to their own taught classes while Admins/SuperAdmins can target any scope within their institution); built AnnouncementService with createAnnouncement(), row-locked idempotent publishAndNotify() dispatching NotificationService ('announcement') to deduplicated active audience members, dispatchDueAnnouncements(), deleteAnnouncement(), resolveAudience(), isUserInAudience(), and SQL-scoped queryVisibleForUser(); created DispatchScheduledAnnouncementsCommand (announcements:dispatch-scheduled) scheduled every five minutes in routes/console.php; built Livewire AnnouncementManager (/admin/announcements, route admin.announcements) and AnnouncementBoard (/announcements, route announcements.index) with audience filtering, pinning, XSS-escaped rendering, and Communication sidebar links in nav-links.blade.php; and wrote AnnouncementsTest covering RBAC, teacher class-scoping, everyone/class/batch/named-group audience targeting, scheduled command dispatch, pinning, and soft-delete audits (verified alongside SectionTwelveNotificationWiringTest, NotificationFoundationTest, ChatInboxAndRealtimeTest, ChatAuditViewerTest, and DashboardShellsTest: 26 passed, 264 assertions; Pint --test & PHPStan across 388 files clean) |
| 2026-12-06 | T-14.3 | In-app notification centre and PWA Web Push delivery (§12): Added migration 2026_12_06_150000_create_push_subscriptions_table, PushSubscription model, User::pushSubscriptions() relation, config/portal.php web_push settings, WebPushChannelInterface (bound in AppServiceProvider), and VapidWebPushChannel supporting log-driver dev dispatch and OpenSSL ES256 VAPID JWT HTTP delivery with automatic 404/410 endpoint cleanup; extended NotificationService::send() to deliver push notifications to subscribed devices while honoring per-event 'push' channel preferences; added PushSubscriptionController endpoints (push-subscriptions.store/destroy), service worker push & notificationclick listeners in public/sw.js, and browser PushManager helper resources/js/pwa-push.js imported in resources/js/app.js; built Livewire NotificationBell (topbar dropdown replacing static stub in layouts/app.blade.php with live unread count, open-redirect URL sanitization, and markAllRead) and NotificationCentre (/notifications, route notifications.index) with status/event/search filters, mark read/unread, delete, clear read, registered device management, and Send Test Push; added Notification Centre sidebar link with unread badge in nav-links.blade.php and 'push' preference toggle in UserProfileManager; and wrote NotificationCentreAndWebPushTest (verified alongside AnnouncementsTest, SectionTwelveNotificationWiringTest, NotificationFoundationTest, and DashboardShellsTest: 22 passed, 177 assertions; Pint --test & PHPStan across 395 files clean) |
| 2026-12-06 | T-14.4 | Admin-editable notification templates with localization and live preview (§13): Added migration 2026_12_06_160000_create_notification_templates_table, NotificationTemplate model, and NotificationTemplatePolicy (registered in AppServiceProvider, scoped to institution Admins/settings.manage holders); built NotificationTemplateService providing built-in defaults and documented placeholders for all §12 event types, renderForUser() (resolving active custom templates by institution + user locale with English fallback), saveTemplate(), resetTemplate(), previewTemplate(), and audit logging (notification_template.updated / notification_template.reset); integrated template rendering directly into NotificationService::send() across email, in-app database, SMS, WhatsApp, and PWA Web Push; built Livewire NotificationTemplateManager (/admin/notification-templates, route admin.notification-templates, middleware permission:settings.manage + two_factor.enforce) with locale switcher (en, si, ta), placeholder chips, enable/pause toggle, live sample preview, and reset to default; added Notification Templates sidebar link in nav-links.blade.php; and wrote NotificationTemplatesTest (verified alongside NotificationCentreAndWebPushTest, AnnouncementsTest, SectionTwelveNotificationWiringTest, NotificationFoundationTest, and DashboardShellsTest: 24 passed, 201 assertions; Pint --test & PHPStan across 400 files clean) |
| 2026-12-06 | T-15.1 | Institution and portal settings UI covering every §19 key with strict validation (§13, §19): Added Institution::logo() relation; built Livewire PortalSettingsManager component (/admin/settings, route admin.settings, middleware permission:settings.manage + two_factor.enforce) and tabbed portal-settings-manager.blade.php managing institution branding (name, campus address, contact phone, FileService branding logo upload, locale.default, timezone) alongside every §19 key (modules.nursery, modules.institute, student.id_format with live sample preview, attendance.window_before_min, attendance.window_after_min, attendance.late_after_min, attendance.block_if_unpaid, attendance.scan_rate_limit_per_min, fees.grace_days, fees.reminder_days_before, printing.max_per_material_per_month, uploads.max_size_mb capped at 50 MB, uploads.chunk_size_mb, uploads.allowed_types rejecting unsafe executable extensions, uploads.zip_max_entries, uploads.zip_max_uncompressed_mb, submissions.allow_late, submissions.lock_after_review, quiz.live.require_checkin, chat.enabled, chat.hours HH:MM-HH:MM format check, chat.retention_days, notifications.channels, locale.default, and timezone); added Reset Defaults action and settings.updated/settings.reset audit logging; and wrote PortalSettingsTest verifying RBAC, 2FA enforcement, cross-institution isolation, persistence of all keys, validation guards, and reset behavior (verified alongside DashboardShellsTest: 12 passed, 115 assertions; Pint --test & PHPStan across 401 files clean) |
| 2026-12-06 | T-15.2 | Complete §13 reporting suite with filters and CSV, XLSX, and PDF exports: Added reusable TabularReportExport (Maatwebsite Excel) and landscape pdf.tabular-report (DomPDF) view; created PortalReportsService building filtered Assignment Completion (class, assignment, status, deadline range, search), Quiz Results & Question Difficulty (overview, student attempts, difficulty breakdown), and Free-Card Concession List (status, type, class, 14-day review-due flag, search) reports with CSV/XLSX/PDF export helpers; extended QuizAnalyticsService and QuizAnalytics with XLSX and PDF exports alongside existing CSV export; added filtered CSV/XLSX/PDF export actions to FreeCardManager; built unified Livewire ReportsHub (/admin/reports, route admin.reports, middleware permission:reports.view + two_factor.enforce) covering all six §13 reports (assignment completion, quiz results/difficulty, free-card list, attendance summary, monthly fee collection & unpaid, and daily print activity) with @can('reports.view') Reports & Exports sidebar link in nav-links.blade.php; and wrote PortalReportsAndExportsTest verifying RBAC, 2FA, multi-institution isolation, filters, and CSV/XLSX/PDF downloads across all reports (verified alongside QuizAnalyticsTest, FreeCardManagementTest, AttendanceReportsAndNotificationsTest, MonthlyCollectionReportTest, DailyPrintReportAndAuditTest, and DashboardShellsTest: 54 passed, 359 assertions; Pint --test & PHPStan across 404 files clean) |
| 2026-12-06 | T-15.3 | Bulk CSV import with dry-run validation preview and filtered exports across students, parents, classes, and enrollments (§13, §14): Created BulkCsvService supporting schema metadata, ready-to-fill CSV template downloads, BOM-stripped CSV parsing (capped at 2,000 rows per upload), missing-required-header detection, intra-CSV and cross-institution duplicate/existence validation across students (auto-generated student codes via StudentIdGeneratorService, optional student User accounts, guardian_email linking), parents (User + ParentProfile + Guardian + optional student_code linking), classes (same-institution teacher_email, academic_year, and batch resolution), and enrollments (delegating to EnrollmentService with capacity waitlisting), atomic DB::transaction commits with TOCTOU re-validation and bulk_csv.imported Spatie audits, failed error-row CSV downloads, and OWASP formula-injection-safe CSV exports; built Livewire BulkCsvManager (/admin/bulk-data, route admin.bulk-csv, middleware role:super_admin|admin + two_factor.enforce) with entity tabs, validation preview table, skip-invalid-rows guard, and filtered CSV exports alongside @role('super_admin|admin') Bulk CSV Import/Export sidebar link in nav-links.blade.php; and wrote BulkCsvImportAndExportTest (verified alongside DashboardShellsTest: 14 passed, 107 assertions; Pint --test & PHPStan across 406 files clean) |
| 2026-12-06 | T-15.4 | Multi-filter system audit log viewer with tenant isolation, property inspector, and exports (§13, §14): Upgraded AuditLogViewer (/admin/audit, route admin.audit, middleware permission:audit.view + two_factor.enforce) with explicit mount permission enforcement, strict institution isolation across tagged properties and User causers (blocking foreign-institution records across list queries, filter dropdowns, and detail inspections), KPI summary strip (matching entries, distinct actors, last 24 hours), domain category filter (approvals, attendance, finance, printing, academics, chat, users, system), exact event filter, actor/system filter, target resource filter, institution-timezone date range bounds, full-text search across descriptions/actors/metadata, XSS-escaped JSON property inspector modal (inspectLog), and filtered CSV/XLSX/PDF export downloads via PortalReportsService; added @can('audit.view') Audit Log sidebar navigation link in nav-links.blade.php; and expanded AuditLogTest covering RBAC, 2FA, cross-institution leakage prevention, all filter modes, inspector authorization, and exports (verified alongside ChatAuditViewerTest, DailyPrintReportAndAuditTest, and DashboardShellsTest: 20 passed, 189 assertions; Pint --test & PHPStan across 406 files clean) |
| 2026-12-06 | T-15.5 | Interactive Chart.js dashboards powered by live database metrics for every role: Bundled Chart.js 4 in resources/js/app.js (`npm run build` clean) and created reusable Alpine/Livewire-compatible `<x-chart>` component (resources/views/components/chart.blade.php); implemented RoleDashboardAnalyticsService computing institution-scoped, N+1-free KPIs and chart datasets across all seven portal roles (Admin/SuperAdmin 7-day attendance trend & 6-month revenue bar chart, Teacher class enrollment bar & marking pipeline doughnut, Parent 30-day child attendance doughnut & learning tasks bar, Student attendance doughnut & completed quiz score trend line, Cashier 7-day daily collections bar & slip verification status doughnut, Printing Staff 7-day initial/reprint volume bar & reprint pipeline doughnut with live print feed, and Attendance Marshal gate scan distribution bar & session status mix doughnut); updated routes/web.php dashboard routes, dashboards/{admin,parent,printing}.blade.php, TeacherDashboard, StudentDashboard, PaymentVerificationQueue, and AttendanceDashboard while replacing static stubs with real metrics; and wrote RoleDashboardsChartJsTest verifying Chart.js canvas rendering across all seven roles and strict multi-institution data isolation (verified alongside DashboardShellsTest, TeacherDashboardTest, StudentDashboardTest, and PaymentVerificationQueueTest: 38 passed, 190 assertions; Pint --test & PHPStan across 407 files clean) |
| 2026-12-06 | T-15.6 | Automated backup schedule with `spatie/laravel-backup` and backup health status console (§15): Added dedicated private `backups` disk in config/filesystems.php and published/configured config/backup.php (including database + base app files excluding vendor/node_modules/logs/storage temp, ZIP compression, health checks for MaximumAgeInDays => 1 and MaximumStorageInMegabytes => 5000, and DefaultStrategy retention); scheduled daily `backup:clean` (01:00), `backup:run` (01:30), and `backup:monitor` (02:30) commands in routes/console.php; built BackupStatusService leveraging Spatie BackupDestinationStatusFactory for destination health evaluation, archive listing, path-traversal-guarded `.zip` downloads/deletions, manual DB-only/full backup runs, retention cleanup execution, and Spatie Activitylog audits (backup.manual_triggered, backup.cleanup_triggered, backup.downloaded, backup.deleted); built Livewire BackupStatusManager (/admin/backups, route admin.backups, middleware role:super_admin|admin + two_factor.enforce) and added @role('super_admin|admin') Backups & Health sidebar link in nav-links.blade.php; and wrote BackupScheduleAndStatusTest verifying daily scheduler registration, RBAC/2FA guards, healthy vs stale destination checks, archive download/deletion, traversal blocking, and manual backup/cleanup audit logs (verified alongside AuditLogTest and DashboardShellsTest: 19 passed, 109 assertions; Pint --test & PHPStan across 410 files clean) |
| 2026-12-06 | T-16.1 | Portal-wide authorization audit and object-level IDOR hardening (§14): Audited every route, policy, and Livewire action and fixed ten authorization/IDOR gaps—removing stray `return true;` fallbacks in `ActivityPolicy::view()` and `AssignmentPolicy::view()` so non-owning teachers are denied; adding `QuizPolicy::viewAnalytics()` and `QuizPolicy::gradeManual()` enforced in `QuizAnalytics::mount()` and `QuizGradingQueue::openGradeModal()/saveGrade()`; hardening `ParentActivityShow` (`#[Url(as: 'child')]` hydration validation on `mount()`, `selectChild()`, and every submission mutation action), `ParentChildSafetyManager::getStudent()` (403 on non-guardian lookup), `ParentChildProgressView::selectChild()`, `AssignmentShow` (`mount()` `view` authorization + `selectStudent()` ownership check), `StudentFeePayments` (`mount(?student)` & `updatedSelectedStudentId()` validation), and `QuizAttemptRunner` (`mount()` `QuizPolicy::view` + class enrollment checks + `selectChild()` + `startAttempt()` child ownership check); and wrote `AuthorizationAuditAndIdorTest` verifying `403 Forbidden` across every role-gated route, cross-family IDORs (profiles, ID cards, fee slips, receipts, signed file downloads, safety/progress, parent activity & student assignment/quiz submissions, chat threads), cross-class/teacher IDORs, and direct Livewire component mounts (verified alongside QuizAttemptTest, QuizAnalyticsTest, QuizGraderTest, AssignmentReviewTest, TeacherActivityReviewTest, ParentActivityViewTest, and DashboardShellsTest: 78 passed, 661 assertions; Pint --test & PHPStan across 410 files clean) |
| 2026-12-06 | T-16.2 | Security headers and CSP, rate limits, and session hardening (§14): Added global `SecurityHeaders` web middleware registered in `bootstrap/app.php` and configurable via `config/portal.php` (`portal.security.*`), emitting `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `X-XSS-Protection: 0`, `X-Permitted-Cross-Domain-Policies: none`, `Strict-Transport-Security` on HTTPS/production responses, and a Livewire/Alpine/Chart.js/YouTube/Vimeo/Bunny-Fonts-compatible `Content-Security-Policy` (plus optional report-only and extra-source overrides); registered named `RateLimiter` policies in `AppServiceProvider` alongside existing `FortifyServiceProvider` (`login`, `two-factor`, `passkeys`) and `attendance-scan` limiters and wired `throttle:phone-verification` (5/min), `throttle:public-submissions` (30/min on `/invitation/{token}`, `/apply`, `/student/activate`), `throttle:file-uploads` (60/min on `/files/upload/chunk`), and `throttle:file-downloads` (120/min on `/files/download/{uuid}` and `/materials/{material}/download`) in `routes/web.php`; hardened `config/session.php` and `.env.example` defaults to encrypted sessions (`SESSION_ENCRYPT=true`), `http_only=true`, `same_site=lax`, and automatic HTTPS-only cookies (`secure=true`) in production; and wrote `SecurityHardeningTest` (verified alongside `AuthorizationAuditAndIdorTest`, `FortifyAuthenticationTest`, and `DashboardShellsTest`: 36 passed, 640 assertions; Pint `--test` & PHPStan across 411 files clean) |
| 2026-12-07 | T-16.3 | Performance pass across database indexes, caching, eager loading, scan latency (<1s), and queue tuning (§15): Added migration `2026_12_06_180000_add_performance_indexes` introducing composite indexes on `enrollments` (`enrollments_inst_class_status_idx`, `enrollments_inst_student_status_idx`), `class_sessions` (`class_sessions_inst_class_date_status_idx`), `attendance_records` (`attendance_records_inst_scanned_idx`), `learning_materials` (`lm_inst_class_print_month_idx`), `notifications` (`notifications_notifiable_read_created_idx`), and `activity_log` (`activity_log_event_created_idx`); added institution-scoped caching with automatic Eloquent & service invalidation across `SettingsService` (`portal:settings:institution:{id}` + `Setting` hooks + `PortalSettingsManager` flush on reset/delete), `Institution` / `FeeCalculationService` timezones (`portal:institution:{id}:timezone`), and `NotificationTemplateService` (`portal:notification_template:{inst}:{event}:{locale}`); optimized `AttendanceService::processScan()`, `AttendanceStation`, `PrintService`, and `PrintingStation` by filtering eager-loaded active class enrollments, collapsing dual session lookups into a single indexed `whereBetween('date', ...)` query, memoizing `Schema::hasTable('payments')`, consolidating grouped station count/aggregate queries, and switching scan settings/timezones to cached lookups; tuned `config/queue.php`, `config/portal.php` (`portal.queues.*`), `.env.example`, `GenericPortalNotification`, `ScanFileAsset`, `SendAssignmentDeadlineRemindersJob`, `SendActivityDeadlineRemindersJob`, `CheckActivityVideosHealthJob`, and `EnforceChatRetentionJob` with `after_commit=true`, `retry_after=120`, Redis `block_for=5`, explicit `$tries`/`$backoff`/`$timeout`, and priority queue routing; and wrote `PerformanceOptimizationTest` benchmarking sub-second (<1s) attendance and printing counter scans (verified alongside `AttendanceStationTest`, `ScanLogsAndRateLimitingTest`, `PrintingCounterStationTest`, `PrintServiceTest`, `PortalSettingsTest`, and `NotificationTemplatesTest`: 34 passed, 356 assertions; Pint `--test` & PHPStan across 412 files clean) |
| 2026-12-07 | T-16.4 | Accessibility and phone-layout pass across layouts, shared UI components, and key portal screens (§15): Hardened `layouts/app.blade.php`, `layouts/station.blade.php`, `layouts/guest.blade.php`, and `layouts/public.blade.php` with skip-to-main-content links (`#main-content`), explicit `<main id="main-content">` landmarks, mobile-safe toast/dropdown bounds (`inset-x-4`, `w-[calc(100vw-2rem)]`), `overflow-x-hidden` shells, non-overlapping mobile headers, single-`<h1>` hierarchy, ARIA dialogs/menus (`role="dialog"`, `aria-modal`, `aria-expanded`, `aria-controls`, `aria-label`, Escape dismissal, `aria-hidden` on decorative SVGs), and removal of WCAG-violating `maximum-scale=1, user-scalable=no` from `station.blade.php` so pinch-zoom remains enabled; added `:focus-visible`, `.touch-target` (`44px`), and `@media (prefers-reduced-motion: reduce)` styles in `resources/css/app.css` (`npm run build` clean); upgraded `components/{button,input,select,modal,toast}.blade.php` and `notification-bell.blade.php` with `min-h-[44px]` touch targets, `aria-invalid`/`aria-describedby` validation linkage, `role="dialog"`/`role="status"` semantics, and accessible text contrast; added missing `alt` attributes and `<label>` linkage on option images in `question-bank.blade.php`; refined mobile wrapping, breadcrumb labels, search labels, contrast, and 44px nursery/parent touch targets across `dashboards/{admin,parent}.blade.php`, `parent-activity-feed.blade.php`, `parent-activity-show.blade.php`, `chat-inbox.blade.php`, `auth/login.blade.php`, and `auth/register.blade.php`; and wrote `AccessibilityAndMobileLayoutTest` enforcing static Blade accessibility checks (`alt`, `iframe title`, `overflow-x-auto` tables, zoom-safe viewports) and rendered screen checks across all roles (verified alongside `DashboardShellsTest`, `RoleDashboardsChartJsTest`, `AttendanceStationTest`, `PrintingCounterStationTest`, `ParentActivityViewTest`, and `FortifyAuthenticationTest`: 45 passed, 383 assertions; Pint `--test` & PHPStan across 412 files clean) |
| 2026-12-07 | T-16.5 | Student & guardian portable data export and delete/anonymize privacy workflows (§14): Implemented `DataPrivacyService` collecting comprehensive student and guardian archives (demographics, decrypted medical/safety contacts, pickups, enrollments, attendance, payments/receipts, free cards/discounts, submissions/quizzes, print history, chats, notifications, and consents) packaged as formula-safe CSVs + `data-export.json` inside downloadable ZIP archives, alongside transactional `anonymize` and `delete` modes that scrub PII, delete private photos/emergency contacts/authorized pickups, revoke QR tokens, drop enrollments, detach family links, deactivate login credentials/2FA/push subscriptions/sessions, and soft-delete unflagged chat content while preserving flagged moderation evidence and financial/audit ledger integrity; added `DataPrivacyController` (`privacy.export.self`, `privacy.export.student`) enforcing same-institution Admin, linked Guardian, or Student self-access (blocking cross-family/cross-tenant IDORs with `403`); built Livewire `DataPrivacyManager` (`/admin/privacy`, `role:super_admin|admin`, `two_factor.enforce`) with typed `ANONYMIZE`/`DELETE` confirmation guards, recent privacy audit log feed, and `@role('super_admin|admin') Data Privacy & Exports` sidebar link in `nav-links.blade.php`, plus self-service export triggers in `user-profile-manager.blade.php` and `student-profile.blade.php`; and wrote `DataPrivacyExportAndErasureTest` (verified alongside `AuthorizationAuditAndIdorTest`, `AccessibilityAndMobileLayoutTest`, and `DashboardShellsTest`: 24 passed, 533 assertions; Pint `--test` & PHPStan across 415 files clean) |
| 2026-12-07 | T-16.6 | Idempotent `DemoDataSeeder` and per-role user guide (`docs/USER_GUIDE.md`): Created `database/seeders/DemoDataSeeder.php` (plus optional `PORTAL_SEED_DEMO` toggle via `config/portal.php` in `DatabaseSeeder.php`) populating active demo accounts across all eight portal roles (`superadmin`, `admin`, `teacher`, `lecturer`, `parent`, `student`, `cashier`, `printing`, `marshal`) using configured `portal.passwords.*` defaults, published lecturer portfolios, current `AcademicYear`/`Term`/`Batch`, active Nursery (`Sunshine Playgroup`) & Institute (`A/L Physics`) classes with weekly schedules and today's live session, linked nursery/institute students (`STU-26-1001`, `STU-26-1002`) with family links, emergency contacts, authorized pickups, and active `QrService` card tokens, a published nursery activity, printable & preview lecture materials, an assignment, a quiz, an approved payment + receipt (`RCP-2026-DEMO-0001`), a pending payment slip for the cashier queue, a gate attendance record, and a pinned welcome announcement; authored `docs/USER_GUIDE.md` documenting demo seeder usage, demo account tables, and clear step-by-step workflows for every portal role; and wrote `DemoSeederAndUserGuideTest` verifying idempotent seeding, role authentication across dashboards, and user guide completeness (verified alongside `DashboardShellsTest` and `RoleDashboardsChartJsTest`: 14 passed, 122 assertions; Pint `--test` & PHPStan across 416 files clean) |
| 2026-12-07 | T-16.7 | Production deployment guide, infrastructure templates, and tested backup restore drill (§3): Created ready-to-deploy configs under `deploy/`—`deploy/nginx/eduportal.conf` (HTTPS TLS 1.2/1.3, HTTP-to-HTTPS redirect, Certbot ACME challenge, `client_max_body_size 64M`, Laravel Reverb `/app` & `/apps` WebSocket proxy, immutable `/build/` caching, and dotfile/private storage blocking), `deploy/php/99-eduportal.ini` & `deploy/php/eduportal-fpm.conf` (`upload_max_filesize = 50M`, `post_max_size = 55M`, OPcache tuning, dedicated socket pool), `deploy/supervisor/eduportal-workers.conf` (`eduportal-worker` priority queue worker on `scans,notifications,maintenance,default` + `eduportal-reverb` WebSocket daemon), and `deploy/cron/eduportal.cron` (single-minute `artisan schedule:run` executing backups, reminders, retention, and alerts); authored `docs/PRODUCTION_GUIDE.md` with full server setup, hardened `.env` checklist, 50 MB upload alignment, TLS verification, Supervisor restart flow, and step-by-step MySQL + `storage/app/private` disaster recovery restore runbook; and wrote `BackupRestoreTest` performing a real ZIP archive backup of a migrated database + private uploaded file, full data wipe simulation, archive extraction, and 100% database + SHA-256 file integrity restore verification (verified alongside `BackupScheduleAndStatusTest`: 7 passed, 77 assertions; Pint `--test` & PHPStan across 416 files clean) |

### Blockers and questions

- *(none yet)*

---

## 23. 📌 Assumptions and open decisions

**Assumptions in this plan**

- One institution first, with every table ready for several institutions.
- Staff scan student QR codes at the attendance station (students do not scan themselves).
- Fees are monthly per class, paid by slip upload and verified manually.
- 50 MB is the limit for every file.
- Web only for now. A mobile app is out of scope; the PWA covers phones.
- Everything must run on free and open-source tools.

**To decide before or during the build** (record answers in `docs/DECISIONS.md`)

1. Single institution, or a product offered to many (switch on tenancy at T-17.5).
2. Whether unpaid students may still be marked present (`attendance.block_if_unpaid`).
3. Grace period length and print limit per material.
4. Which notification channels to pay for (SMS, WhatsApp).
5. Whether lecture videos are hosted in the system, on YouTube (unlisted), or both.
6. Whether ID cards are printed in-house.
7. Supported interface languages.

---

<p align="center"><b>Build it one task at a time. Tick it. Commit it. Move on. ✅</b></p>
