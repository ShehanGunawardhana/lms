# Portal User Guide by Role

Welcome to **EduPortal** — our unified learning, attendance, printing, and administration system for **Nursery & Kindergarten** and **Tuition Institute** operations.

---

## Demo Seeders & Accounts

To populate realistic demonstration data across every role (academics, classes, sessions, nursery & institute students, QR passes, materials, activities, assignments, quizzes, payments, receipts, attendance, and announcements):

```bash
php artisan db:seed --class=DemoDataSeeder
```

*(Or set `PORTAL_SEED_DEMO=true` in `.env` and run `php artisan migrate --seed`.)*

| Role | Demo Email | Default Password Key (`config/portal.php`) | Landing Route |
| :--- | :--- | :--- | :--- |
| **Super Admin** | `superadmin@portal.local` | `portal.passwords.super_admin` (`password`) | `/admin/dashboard` |
| **Admin / Office Staff** | `admin@portal.local` | `portal.passwords.admin` (`password`) | `/admin/dashboard` |
| **Teacher (Nursery)** | `teacher@portal.local` | `portal.passwords.teacher` (`password`) | `/teacher/dashboard` |
| **Lecturer (Institute)** | `lecturer@portal.local` | `portal.passwords.teacher` (`password`) | `/teacher/dashboard` |
| **Parent / Guardian** | `parent@portal.local` | `portal.passwords.parent` (`password`) | `/parent/dashboard` |
| **Student** | `student@portal.local` | `portal.passwords.student` (`password`) | `/student/dashboard` |
| **Cashier** | `cashier@portal.local` | `portal.passwords.cashier` (`password`) | `/cashier/dashboard` |
| **Printing Staff** | `printing@portal.local` | `portal.passwords.printing_staff` (`password`) | `/printing/dashboard` |
| **Attendance Marshal** | `marshal@portal.local` | `portal.passwords.admin` (`password`) | `/attendance/dashboard` |

> **Note:** Staff roles requiring Two-Factor Authentication (`super_admin`, `admin`, `cashier`, `printing_staff`, `attendance_marshal`) are pre-configured in demo seeding or prompted to enroll 2FA at `/user/two-factor-setup`.

---

## Role Guides

### 1. Super Admin
- **Primary Dashboard:** `/admin/dashboard`
- **Key Responsibilities:**
  1. **System & Portal Configuration:** Configure modules (`nursery`, `institute`), student ID formats, scan/late windows, upload limits (up to 50 MB), notification channels, and timezones at `/admin/settings`.
  2. **Backups & Health Monitoring:** Check backup status, trigger manual backups, and download `.zip` archives at `/admin/backups`.
  3. **Data Privacy & Compliance (§14):** Export portable student/guardian archives (`JSON` + `CSV` ZIP) or anonymize/purge personal records at `/admin/privacy`.
  4. **Security & Audit Trails:** Review `audit_log` entries (`/admin/audit`), flagged 1:1 chat moderation reports (`/admin/chat-audit`), and institution-wide notification templates (`/admin/notification-templates`).

### 2. Admin / Office Staff
- **Primary Dashboard:** `/admin/dashboard`
- **Key Responsibilities:**
  1. **Intake & Approvals:** Review pending nursery parent registrations (`/admin/approvals/parents`), lecturer portfolios (`/admin/portfolios`), and invite faculty (`/admin/teachers/invite`).
  2. **Students, Cards & Enrollments:** Register institute students (`/admin/students`), generate or revoke/reissue QR ID cards (`/students/{id}/profile`), manage nursery child profiles (`/admin/nursery/students`), manage academic years/terms/batches (`/admin/academics`), schedules, and enrollments.
  3. **Concessions, Reprints & Bulk Data:** Issue free-card waivers (`/admin/free-cards`), approve print counter reprint requests (`/admin/reprints`), run unified CSV/XLSX/PDF reports (`/admin/reports`), and perform dry-run CSV imports (`/admin/bulk-data`).

### 3. Teacher / Lecturer
- **Primary Dashboard:** `/teacher/dashboard`
- **Key Responsibilities:**
  1. **Public Portfolio & Applications:** Maintain your bio, subjects, and sample materials (`/teacher/portfolio`) and accept/waitlist public class applications (`/teacher/applications`).
  2. **Nursery Activities:** Publish photo/video home tasks (`/teacher/activities`) using unlisted YouTube links and review guardian submissions (`/teacher/activities/review`).
  3. **Institute Materials, Assignments & Quizzes:** Upload handouts, printable tutes, and videos (`/teacher/materials`), post assignments & grade work (`/teacher/assignments`), manage question banks (`/teacher/question-bank`), build timed papers or run live buzzer quizzes (`/teacher/quizzes`), and view analytics.
  4. **Parent & Student Communication:** Send class announcements (`/admin/announcements`), reply in 1:1 private chat (`/chat`), and set your teaching availability hours.

### 4. Parent / Guardian
- **Primary Dashboard:** `/parent/dashboard`
- **Key Responsibilities:**
  1. **Nursery Home Fun:** Open weekly learning tasks (`/parent/activities`), switch between linked children, watch embedded lesson videos, upload activity photos/notes, and view progress & star stickers (`/parent/progress`).
  2. **Child Health & Safety:** Keep allergies, medical notes, emergency contacts, and authorized pickup persons up to date (`/parent/safety`).
  3. **Fees & Payment Slips:** View monthly class balances, upload bank-transfer slips (`/student/fees`), and download official PDF receipts once approved.
  4. **Communication & Privacy:** Message your child's teacher 1:1 (`/chat`), configure email/SMS/push notifications (`/user/profile`), or download your family's personal data archive (`/privacy/export/self`).

### 5. Student
- **Primary Dashboard:** `/student/dashboard`
- **Key Responsibilities:**
  1. **Self-Service Activation & QR Pass:** Activate portal login via `/student/activate` if invited, view your digital QR pass and print/download your Student ID Card PDF (`/student/profile`).
  2. **Materials & Media:** Access preview materials and fee-cleared lecture PDFs, links, and byte-range streamed videos (`/student/materials`).
  3. **Assignments & Quizzes:** Submit assignment files before deadlines (`/assignments`), sit timed online papers (`/quizzes`), and join live classroom quizzes (`/student/live-quiz`).
  4. **Fees & Personal Data:** Upload payment slips (`/student/fees`), message your class lecturer (`/chat`), and export your personal data ZIP (`/user/profile`).

### 6. Cashier
- **Primary Dashboard:** `/cashier/dashboard`
- **Key Responsibilities:**
  1. **Slip Verification Queue:** Inspect uploaded bank slips (`/finance/payments`), verify reference numbers and duplicate slip hashes, and approve (issuing an automatic receipt) or reject with clear feedback.
  2. **Discounts & Unpaid Tracking:** Apply sibling/merit/hardship discounts (`/finance/discounts`), review overdue accounts, trigger fee reminders (`/finance/unpaid`), and export monthly collection reports (`/finance/reports`).

### 7. Printing Staff
- **Primary Dashboard:** `/printing/dashboard` | **Kiosk Terminal:** `/station/printing`
- **Key Responsibilities:**
  1. **QR Counter Verification:** Scan the student's QR ID card (or enter student code) at `/station/printing`, visually verify the student's identity photo, and confirm paid/free-card status.
  2. **Issue Handouts & Reprints:** Print cleared printable materials (`initial` copy quota per month), submit written-reason reprint requests for admin approval if a replacement copy is needed, and review daily totals (`/admin/printing/reports`).

### 8. Attendance Marshal
- **Primary Dashboard:** `/attendance/dashboard` | **Kiosk Terminal:** `/station/attendance`
- **Key Responsibilities:**
  1. **Live Gate Scanning:** Scan QR ID cards at `/station/attendance` using USB keyboard-wedge scanners or device camera; pick a session when classes overlap; monitor green/amber/red status banners and live arrival totals.
  2. **Monitoring & Reports:** Inspect real-time scan logs (`/attendance`) and export class/student attendance reports (`/admin/attendance/reports`).
