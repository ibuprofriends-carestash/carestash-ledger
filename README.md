# Health Records Management System — Admin Module

A PHP + MySQL (PDO) admin panel for managing patient health records, built for XAMPP.

## Features
- Admin login (session-based, bcrypt-hashed password)
- Create, Read (list + view), Update, Delete patient records
- Search patients by name
- Review complete previous patient record versions after edits
- Create and print clinician-authored laboratory requests from a patient's consultation
- Schedule patient consultations to an account-specific calendar
- Generate clinician-reviewed medical certificate drafts
- Give linked patient accounts access to their own records, appointments, laboratory requests, certificates, and record history
- Publish doctor clinic status, regular hours, and planned absences to patient accounts

## Setup (XAMPP)

1. **Copy the project folder**
   Copy this whole `health_records` folder into your XAMPP `htdocs` directory, e.g.:
   `C:\xampp\htdocs\health_records` (Windows) or `/Applications/XAMPP/htdocs/health_records` (Mac).

2. **Start Apache and MySQL** in the XAMPP Control Panel.

3. **Import the database**
   Open `http://localhost/phpmyadmin`, click **Import**, and select
   `database/health_records_db.sql`. This creates the `health_records_db` database with
   the `admins`, `users`, `patients`, `patient_history`, `lab_requests`, `appointments`,
   and `medical_certificates` tables. The seed accounts are skipped if they already exist,
   so the script can be imported again to add missing tables to an existing installation.

4. **Check the DB config**
   `config/database.php` is already set for the default XAMPP MySQL user (`root`, no password).
   Change it there if your setup differs.

5. **Open the app**
   Visit `http://localhost/health_records/` for the patient/user sign-in page. For the
   administrator sign-in page, visit `http://localhost/health_records/admin/login.php`.

## Default Admin Login
- **Username:** `admin`
- **Password:** `admin123`

⚠️ Change this password (or add a new admin and delete this one) before using this with
real patient data.

## Patient History and Laboratory Requests
- Editing a patient record saves the complete prior version and the admin account that made the change. Open a patient and expand **Previous Record Versions** to review it.
- The patient detail page contains a laboratory request form. Consultation/diagnosis and notes are prefilled as clinical context; the clinician enters the tests to request and can print the saved request.
- Tests are selected by the clinician; the application does not infer or recommend tests. History is stored in the local database and is not blockchain-backed.
- Re-import `database/health_records_db.sql` in phpMyAdmin to add the new tables to an existing installation. Existing patient data is not dropped.
- Schedule a face-to-face or follow-up appointment from a patient record. Appointments appear on the signed-in admin account's calendar, overlapping scheduled visits are rejected, and events can be marked completed or cancelled.
- The calendar is internal to this application; it does not synchronize with Google Calendar or Outlook.
- Generate a medical certificate draft from a patient record. Findings and recommendations are clinician-entered, and each printout states that it requires clinician verification and signature.
- Admin accounts manage clinical records, appointments, and certificates. Doctor-role user accounts can publish availability but do not yet have access to clinical charts or appointment management.
- In **Users → Edit**, an admin can link one User account to one patient record. The patient dashboard shows only that linked record; new accounts must be linked by clinic staff before records are visible.
- Doctor-role accounts can sign in through the regular user login and publish status, clinic location/hours, public messages, and planned absence dates from **My availability**. Patients can view active doctors' published information on their dashboard.

## Duplicate Detection and Pop-up Warnings
Submitting a record that matches an existing entry stops before anything is written and shows a pop-up warning describing the existing entry. Shared logic lives in `includes/duplicate_guard.php`; the pop-up is rendered by `admin/includes/footer.php` and the doctor portal pages.

| Record | Treated as a duplicate when | Where |
|---|---|---|
| Patient record | Same full name (case/space-insensitive) and date of birth | `admin/create.php`, `doctors/log_record.php` |
| Visit | Same patient, visit date, complaint, and diagnosis | `doctors/patient_view.php` |
| Laboratory request | Same patient, consultation, and tests, and the earlier request is still open | `admin/lab_request_create.php` |
| Medical certificate | Same patient, exam date, purpose, findings, recommendation, and leave dates | `admin/medical_certificate_create.php` |
| Appointment | Same patient already scheduled at the same start time | `admin/appointment_create.php` |
| Document hash | SHA-256 hash is already on the chain | `admin/document_verification.php` |

Checks run on the server, so they cannot be bypassed from the browser. The check and insert are serialized (row lock or `GET_LOCK`) so two simultaneous submissions cannot both succeed. The old "confirm creating duplicate record anyway" checkbox in the doctor portal was removed because duplicates are now blocked outright.

## Project Structure
```
health_records/
├── config/
│   └── database.php        # PDO DB connection
├── includes/
│   └── session.php         # shared session starter
│   └── duplicate_guard.php # duplicate detection + pop-up warning
├── database/
│   └── health_records_db.sql
├── admin/
│   ├── auth_check.php      # login guard, include at top of protected pages
│   ├── login.php
│   ├── logout.php
│   ├── dashboard.php       # READ: list + search
│   ├── create.php          # CREATE
│   ├── edit.php            # UPDATE
│   ├── view.php            # READ: patient details, history, and lab requests
│   ├── lab_request_create.php
│   ├── lab_request.php     # Printable laboratory request
│   ├── appointment_create.php
│   ├── calendar.php        # Account-specific appointment calendar
│   ├── medical_certificate_create.php
│   ├── medical_certificate.php
│   ├── delete.php          # DELETE
│   └── includes/
│       ├── header.php
│       └── footer.php
└── index.php                # redirects to admin/login.php
```

## Next Steps
This covers the **admin** side. Natural next additions:
- A public/staff-facing section with more limited permissions
- Pagination on the dashboard table for large record sets
- An audit log of who created/edited/deleted each record

## US-07 Medical Document Access

Doctors use **Medical Documents** in the Doctor Portal to upload a PDF, PNG, JPEG or plain-text file up to 2 MiB, or write a document. Staff can create or upload a private document from **Document status** or use **Add Medical Document** in a patient chart. Staff select an active doctor assigned to the patient. The staff chart also saves private, printable copies of new laboratory requests and medical certificate drafts.

The Patient Portal lists only the documents attached to the signed-in patient's linked chart. The linked patient and the designated doctor can open and download the document while their link or assignment is active. The designated doctor can grant another active CareStash doctor or administrator account access by email and revoke that grant on the document page. Revocation takes effect on the next request.

### Installation and upgrade

1. For a fresh install, import `database/health_records_db.sql`, then `database/document_verification_migration.sql` and `database/blockchain_migration.sql`. Existing installations can keep their verification tables and data.
2. Import `database/record_access.sql`. This migration is safe to rerun.
3. Restart the Express blockchain service with the updated code. PHP uses the existing private token path or the `CARESTASH_BLOCKCHAIN_TOKEN_FILE` environment variable. If using a different loopback port, set `CARESTASH_BLOCKCHAIN_PORT` for both PHP and Express.
4. Run `php scripts/import_clinical_documents.php` to make existing laboratory requests and certificates available to their linked patients. Reruns skip records already imported. After confirming the responsible doctor's account, use `php scripts/import_clinical_documents.php lab SOURCE_ID DOCTOR_USER_ID` or replace `lab` with `certificate` to assign an imported document. Older fingerprint-only entries do not contain copies to import.

The upload form shows the limit supported by the current MySQL connection, capped at 2 MiB. To support the full 2 MiB, configure `max_allowed_packet` to at least 4 MiB, PHP `upload_max_filesize` to at least 2 MiB, and PHP `post_max_size` to at least 4 MiB.

MySQL stores document contents and viewer permissions. Ethereum stores the SHA-256 fingerprint. Documents remain available to authorized accounts while fingerprint confirmation is pending. The designated doctor can retry from the document page. The **Revoke document** action in Document status changes blockchain validity. Viewer grants and revocations are managed separately from the document page.

Run `php tests/document_access.php` after the migration to verify permissions using temporary tables. Set `TEST_DB_DSN`, `TEST_DB_USER` and `TEST_DB_PASSWORD` for a separate test database.
