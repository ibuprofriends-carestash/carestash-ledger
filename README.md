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

## Project Structure
```
health_records/
├── config/
│   └── database.php        # PDO DB connection
├── includes/
│   └── session.php         # shared session starter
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
- File uploads (e.g. lab results, scanned documents) attached to a record
- An audit log of who created/edited/deleted each record


## US-07 medical document access

Upload a PDF, JPEG, PNG or plain-text file (up to 2 MiB), or write a document in **Medical documents** in the Doctor Portal. Staff can use **Document status → Upload or write a private medical document**. Staff select a patient and an active doctor assigned to that patient. The chart’s existing lab request and certificate forms also create protected, printable snapshots.

The linked patient and the document’s designated, currently assigned doctor can view it. If the patient has no linked account yet, link it through the existing patient-account workflow. The responsible doctor can grant a single active CareStash account view access by email and revoke that grant from the document page. Each read and download checks current permissions. Removing access stops future reads in CareStash. Previously downloaded copies remain with their recipients.

**Install or upgrade**

1. For a fresh installation, import the base database and then the existing document verification and blockchain migrations into `health_records_db`. On an existing installation with blockchain enabled, keep those tables and data.
2. Import `database/record_access.sql` into that database. This migration is safe to rerun and enables the activity-log IDs required by clinical document creation.
3. Restart the Express blockchain service with this patch. Use the existing private token file, or set `CARESTASH_BLOCKCHAIN_TOKEN_FILE` in the PHP server environment. PHP needs PDO MySQL, fileinfo and cURL. For a different loopback API port, set `CARESTASH_BLOCKCHAIN_PORT` on both services (default 3001).
4. For previous lab requests and certificates, run `php scripts/import_clinical_documents.php` once. Reruns skip imported records. The import snapshots the available data and makes each document available to its linked patient. Historical clinician names are free text. After verifying the responsible account, run `php scripts/import_clinical_documents.php lab SOURCE_ID DOCTOR_USER_ID` (use `certificate` for a certificate). Only an active doctor assigned to that patient can be designated. Previously registered fingerprints have no stored file to recover.

The document bytes, patient links and viewer grants stay in MySQL. Ethereum stores the SHA-256 fingerprint using the existing DocumentRegistry contract. When the chain is offline the document remains private and available. The responsible doctor can retry registration from its detail page. Revoking a viewer changes the CareStash permission only. The registry’s separate **Revoke document** operation changes the validity of the fingerprint.

Run `php tests/document_access.php` after the migration for the permission regression checks. Use `TEST_DB_DSN`, `TEST_DB_USER` and `TEST_DB_PASSWORD` for a non-default test connection. The checks use temporary tables.
