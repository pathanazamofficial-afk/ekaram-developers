# EK Aram Developers

PHP/MySQL real-estate website and CRM for XAMPP locally and Apache/MySQL shared hosting.

## Local development

Requirements: XAMPP with PHP 8.1+ and MariaDB/MySQL. The application does not need Node.js, Composer, or a long-running application server.

1. The local `.env` is configured for the XAMPP `root` account and local `ekaram_developers` database. It is ignored by Git and must never be deployed.
2. The local database and 24-table development baseline are installed. For a fresh local setup, create an empty database in phpMyAdmin and import `database/dev_baseline.sql`.
3. `database/dev_baseline.sql` is a development schema created with the user's authorization, not the previously referenced approved production migration. The older `database/phase2_public_schema.sql` is only a four-table starter.
4. Import `database/brochure_content_seed.sql` after the baseline to publish the brochure-backed Quantum City @ Lam project page. It adds the brochure's location distances, listed features, amenities, address, and map search only; it creates no sample plots or availability. This seed is safe to re-run and does not change the schema. Admin-managed specifications use `Location: <place>` labels for distance cards and `Highlight: <feature>` labels for project highlights.
5. Import `database/marketing_associates_migration.sql` after the baseline to add the separate Marketing Associate role and encrypted registration table. The portal uses `APP_ENCRYPTION_KEY` to encrypt Aadhaar, PAN, and bank account numbers and to create keyed duplicate-detection fingerprints. Keep this key backed up and do not rotate it without a data migration plan.
6. Import `database/marketing_associate_wallet_migration.sql` after the Marketing Associate migration to add private associate profiles, reporting-manager assignments, immutable withdrawal status history, and auditable wallet administration. It extends the existing wallet and withdrawal ledger instead of creating parallel wallet tables. Then run `php scripts/migrate_marketing_associate_bank_data.php` with the environment's `APP_ENCRYPTION_KEY` set; it encrypts existing IFSC/branch values and clears their plaintext columns. Profile photos are re-encoded and stored under private `storage/uploads/marketing-associates/`; serve them only through the authenticated photo endpoint.
7. After the Marketing Associate, wallet, commission/team, and recruitment-invite migrations, apply `database/unified_marketing_associate_migration.sql`, then `database/marketing_associate_approval_audit_migration.sql`, then `database/marketing_associate_account_security_migration.sql`, each only once. Back up the target database first, verify those prerequisites, and run the migration's employee-ID collision preflight; the account-security migration is additive and intended to preserve existing records. It backfills login IDs, retains legacy employee codes and joining dates, adds mandatory password-change and session-version fields, and creates administrator-reviewed password-reset request history. The `Associate Login Management` page supports temporary passwords, account activation, and filtered XLSX export. Temporary passwords are generated in the browser, stored only as password hashes, and never written to application logs. XLSX exports use ZipArchive when available and have a zlib-based ZIP fallback.
8. For local testing, apply `database/site_visit_dashboard_migration.sql` after the account-security migration to add vehicle selection, admin remarks, a visit filter index, and the `rejected` visit status. This additive migration preserves existing visit rows. Do not apply it to production without separate approval and a verified backup. The associate dashboard validates future visits against four two-hour local-time slots; run `php tests\site_visit_schedule_smoke.php` to verify the schema and slot/date rules.
9. The supplied brochure PDF is served from `public/assets/project-brochure.pdf`; the extracted page images in `public/assets/images/` are brochure artwork/reference images, not photos of completed facilities. The supplied 235-plot price sheet is verified and imported by `php scripts/import_quantum_city_plot_prices.php`; plots 188–197 intentionally retain no area or price. The public homepage, admin `Layout Management → Interactive Map`, and Marketing Associate plot-availability page use the same live plot inventory and SVG renderer. Every database plot is individually clickable and status-colored; OCR centers, 14 centers estimated from the user-provided plan crop, and fallback temporary placements are explicitly marked `Position Pending Verification`. Crop-estimated rectangular footprints are not approved plot boundaries. Admins can adjust a plot's map center and rectangular boundary and mark it verified after checking the supplied PDF. Map edits persist only to `plots.map_x`, `plots.map_y`, and `plots.map_geometry`; the map-specific API leaves plot status and booking/customer records unchanged and writes an audit event. For an existing local database, apply `database/quantum_city_map_geometry_migration.sql` once after backing it up. Do not apply it to production without separate approval and a verified backup. Fresh local databases include the nullable geometry column in `database/dev_baseline.sql`. The PDF does not provide verified digital boundary coordinates; admin confirmation is required before positions can be labeled verified. Plot status changes are recorded in `plot_status_history`. For existing databases, apply `database/quantum_city_plot_facing_migration.sql` and `database/quantum_city_recent_agreement_migration.sql` once, then run `php scripts/import_quantum_city_plot_facings.php` and `php scripts/mark_quantum_city_recent_agreements.php`.
10. Configure a random payout encryption key in the local `.env`. Generate it without displaying it in the shell:

   ```powershell
   $key = & "C:\xampp\php\php.exe" -r "echo base64_encode(random_bytes(32));"
   Add-Content -LiteralPath .env -Value "APP_ENCRYPTION_KEY=$key"
   Remove-Variable key
   ```

   Back up this key securely. Losing it makes encrypted payout details unreadable. Use a different key for every environment.
11. Create the first admin from PowerShell without putting the password in command history:

   ```powershell
   $env:ADMIN_NAME = Read-Host "Administrator name"
   $env:ADMIN_EMAIL = Read-Host "Administrator email"
   $env:ADMIN_PHONE = Read-Host "Administrator phone"
   $secure = Read-Host "Administrator password (12+ characters)" -AsSecureString
   $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
   try {
     $env:ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
     & "C:\xampp\php\php.exe" scripts\create_admin.php
   } finally {
     Remove-Item Env:\ADMIN_PASSWORD -ErrorAction SilentlyContinue
     [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr)
   }
   ```

12. Start the PHP development server from the project root:

   ```powershell
   & "C:\xampp\php\php.exe" -S 127.0.0.1:8097 -t public
   ```

13. Visit `http://127.0.0.1:8097/` for the public site, `/admin/login.php` for admin content management, `/agent/register.php` for employee registration, and `/marketing-associate/signup.php` for Marketing Associate registration.

Admin and Marketing Associate portals use separate pages for each workspace module. An admin-created booking immediately marks the plot Booked without expiry. Associate booking requests do not change plot status; an administrator reviews and confirms them. Existing expiry timestamps remain in booking history but are not used to release plots.

The homepage has one form for enquiries, callbacks and site visits. Admins can view requests and messages in Lead Management; site visit details also appear under All Site Visit Requests.

Admin mutation forms use `data-admin-form` and the shared `AdminDialogs` component for confirmation and server-confirmed success or error messages. Forms can specify `data-confirm` and `data-success-title`; custom admin handlers can call `AdminDialogs.confirm`, `success`, or `error` and await the result. A connection error does not prove a save failed, so check the current record before retrying.

The stored plot status codes are displayed as Available (`available`), Agreement Completed (`recent_agreement`), Booked (`booked`), Sold (`sold`), Booking Pending (`reserved`), Blocked (`blocked`), and Mortgage (`mortgage`). For an existing database, back it up and apply `database/plot_mortgage_status_migration.sql` before using Mortgage; this adds an enum value without changing existing plot statuses. Do not apply it to production without separate approval and a verified backup. Admins can update an individual plot, including one with an active booking; an incompatible booking is cancelled only after explicit confirmation and its history is retained. The bulk status tool continues to reject plots with active bookings.

Map shapes and status indicators use cream for Available, light blue for Agreement Completed, purple for Booked, green for Sold, yellow for Booking Pending, dark gray for Blocked, and red for Mortgage.
The map displays the complete status legend in its top-right corner.

Open public, admin and associate maps and the admin inventory dashboard refresh status data approximately every 15 seconds while visible. An on-page message warns if live updates fail; public feeds contain published projects only.
The homepage hero counts Available plots from the same project shown on its map and refreshes with that map; its displayed project capacity is 235 plots.

Booking details support remarks, price changes, and confirmed transfers between plots in the same project. Price and plot changes are rejected if payment, agreement, or commission records exist; transfers also require an available destination and explicit confirmation. Customer contact information is edited on the linked customer page. These safeguards do not reverse payments or commissions.

The project rate is stored in `projects.price_per_sqyd`; area and facing are stored per plot in `plots.area_sqyd` and `plots.facing_direction`. The public map and CSV download calculate each total from the project rate and plot area. The plot map displays and filters by facing, and admins can update a plot's facing from the plot inventory form. Updating a project rate in the admin dashboard recalculates inventory prices while leaving existing booking amounts unchanged.

Marketing Associate IDs are displayed using at least three digits (for example, `#001`); the underlying IDs and links remain numeric.

The workspace PHP validator uses the XAMPP executable in `.vscode/settings.json`. To make `php` available in new VS Code terminals, add `C:\xampp\php` to your Windows user `Path` and restart VS Code.

## Interactive map check

Run `php tests\plot_map_smoke.php` to verify 235 unique clickable SVG plots, temporary-position coverage, map coordinate bounds, and rendered-plan dimensions. After importing the local 235-plot inventory and applying the map migration, run `php tests\plot_map_database_smoke.php` to verify that public, admin, and associate views use the same live plot IDs, statuses, and positions while customer data remains admin-only. Passing these checks does not validate OCR positions or plot boundaries.

### Experimental plot extraction

The offline extractor uses Python, OpenCV, PyMuPDF and Tesseract; these are not required by the PHP application or its hosting. Install Python dependencies with `python -m pip install -r tools\requirements.txt` and install Tesseract separately. Generate `data\plots.csv` from the existing local database with `php tools\export_plot_numbers.php` (the command refuses to overwrite a file).

Run `python tools\extract_pdf_vectors.py --tesseract "C:\path\to\tesseract.exe" --output-dir "C:\path\to\empty-review-directory"` to polygonize the PDF vector lines and OCR its outlined numbers and extent table. Output in the review directory is normalized `plot-shapes.json`, an extraction report and `plot-debug.svg`; the command refuses to overwrite output. Back up existing map and calibration data and review results before publishing them. The current published run produced 211 candidate regions and 190 unique OCR matches; 45 plot numbers remain unmatched. OCR confidence is not independently verified boundary accuracy. The PDF has no plot-sized colored fills, so no status meanings were inferred.

The report compares OCR-read PDF table extents with the supplied inventory CSV where available, and compares vector polygon areas with the PDF extents using a median scale and 10% tolerance. Missing table values, inventory areas and low-confidence geometry remain unverified. Subsequent reference-plan review assigned boundaries for all 235 plots, including corrections to ambiguous OCR labels and approximate PDF-line contours where vector paths did not close. These remain pending verification, not surveyed boundaries. Use `Layout Management → Calibrate Map` (`/admin/calibrate.php`) to adjust them. Import/export uses normalized coordinates, while also accepting legacy pixel-coordinate files. The data directory must be writable by PHP. Existing database geometry and saved map pins take precedence over extracted shapes; plots without boundaries remain clickable markers.

`Layout Management → Bulk Plot Status` accepts plot numbers and ranges. Hold maps to admin-blocked. The operation changes plot statuses only, creates audit and status-history records, and rejects the whole batch if a plot has an active booking or reservation; it does not create, cancel or change bookings.

## Associate account management checks

After applying the account-security migration to the local database, run:

```powershell
& "C:\xampp\php\php.exe" tests\associate_account_security_smoke.php
& "C:\xampp\php\php.exe" tests\associate_account_database_smoke.php
& "C:\xampp\php\php.exe" tests\commission_workflow_smoke.php
& "C:\xampp\php\php.exe" tests\site_visit_schedule_smoke.php
```

The workflow tests use transactions and roll back synthetic records. The site-visit smoke test checks the fixed-slot/date rules and confirms that the local visit migration is installed.

## Schema and production warning

The development baseline has 24 tables and seeds only system roles and the default commission distribution. It does not include production or demo customers, bookings, wallets, or transactions. Review and approve the schema and business rules before deployment; configure production database credentials, HTTPS, uploads, backups, and the Hostinger document root separately. Never deploy the local `.env`.

For Hostinger, point the domain document root at the `public` directory where possible. Keep `.env`, `app`, `database`, `scripts`, and `storage` outside the public document root. Configure the encryption key as an environment variable or in a protected `.env` outside the web root. Remove any scheduled reservation-expiry job; the legacy script now reports that expiry is disabled without changing records.

### Admin credentials and recovery

Back up the target database and test restoration before applying `database/permanent_booking_requests_migration.sql` and `database/admin_login_credentials_migration.sql` once. The existing account-security migration providing `users.session_version` is a prerequisite. These migrations do not update existing plot, customer, booking or administrator records. Test them and the application on an isolated copy before production use.

An authorized server operator can inspect existing admin accounts with `php scripts/configure_admin_login.php --list`. If there are multiple administrators, choose the account with the owner before proceeding; no account is deleted or disabled. Independently verify the recovery mailbox, then configure the chosen account's initial login ID (`admin`) and password on the server. For example, in a private Bash terminal:

```bash
read -rs -p "New administrator password: " password; echo
printf '%s\n' "$password" | php scripts/configure_admin_login.php --configure ADMIN_ID VERIFIED_RECOVERY_EMAIL
unset password
```

Replace the placeholders with the selected account ID and independently verified mailbox. Do not send passwords in chat or put them in command arguments. This explicit operation changes only the chosen administrator's password hash and session version and records an audit event. Once configured, that account signs in using its login ID; other existing admin accounts retain their previous sign-in method until individually configured. Admin Settings changes the ID or password after current-password verification and invalidates other sessions. Four-character passwords are permitted but carry a substantial brute-force risk; use a longer password where possible.

If an administrator already has a login ID but no recovery address, an authorized server operator can enroll an independently verified mailbox with `php scripts/configure_admin_login.php --enroll-recovery ADMIN_ID VERIFIED_RECOVERY_EMAIL`. This does not change the login ID or password, invalidates outstanding reset tokens, and records an audit event. It refuses to replace an existing recovery address.

For local Windows setup, the operator can use PowerShell instead:

```powershell
& "C:\xampp\php\php.exe" scripts\configure_admin_login.php --list
$adminId = Read-Host "Selected administrator ID"
$recoveryEmail = Read-Host "Independently verified recovery email"
$secure = Read-Host "New administrator password" -AsSecureString
$ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
try {
  $password = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
  $password | & "C:\xampp\php\php.exe" scripts\configure_admin_login.php --configure $adminId $recoveryEmail
} finally {
  Remove-Variable password -ErrorAction SilentlyContinue
  [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr)
}
```

For email recovery, set `APP_URL` to the canonical HTTPS origin and `ADMIN_RECOVERY_FROM` to a valid sender address, and configure PHP's mail transport. Test delivery to the verified mailbox before relying on recovery. Links contain random, single-use, 15-minute tokens; only token hashes are stored. Without a working mail transport and verified mailbox, email recovery is unavailable.

Set `WHATSAPP_PHONE` to the business WhatsApp number in international digits-only format (including country code). Set `CONTACT_PHONE`, `CONTACT_EMAIL`, and `CONTACT_ADDRESS` to company-approved contact details; these are intentionally blank until the company supplies real values.

## Current features

- Database-backed project details, specifications, amenities, gallery, plot inventory, brochure links, and map
- Enquiry, callback, and site-visit request flows with CSRF checks and transactional inserts
- Admin sign-in and management of projects, specifications, plots, amenities, gallery images, and visit status
- Dedicated responsive admin and associate CRM pages with shared sidebars, breadcrumbs, active states, and separate module routes
- Dedicated plot, booking creation/list/detail, customer, site-visit list/detail, and site-visit calendar pages
- Separate Marketing Associate sign-up/login and admin approval, rejection, blocking, remarks, and masked sensitive-data review
- Marketing Associate profile photo, approved-only performance and wallet dashboard, admin credits/reversals, and auditable withdrawal lifecycle
- Employee registration, admin approval, role assignment, reporting hierarchy, employee sign-in, and scoped team dashboards
- Lead assignment/status updates and employee follow-up notes
- Admin customer contact management and filtered CSV reports for leads, bookings, commissions, and withdrawals
- Permanent admin bookings and associate booking requests with administrator confirmation/cancellation
- Versioned commission percentages, hierarchy-based commission records, admin approval, and wallet credits
- Encrypted payout details, balance-checked withdrawal requests, admin review, and auditable payout ledger entries
- Admin/employee notifications and basic operational dashboard counts
- Private upload storage for re-encoded JPEG/PNG images and validated PDF brochures
- Hero Banner Management uses a separate `hero_banners` table. Back up the target database, verify restoration and test on an isolated copy before applying `database/hero_banners_migration.sql` once; deploy the migration with the application code before serving requests. JPEG, PNG and WebP uploads (up to 5 MB) require PHP GD with WebP decoding, are resized proportionally to fit 2560×1440, and are stored under private `storage/uploads/hero/` (WebP is re-encoded as JPEG). The existing gallery and default homepage image are unchanged when no banners are active. Banner changes appear on the next homepage load.
- Audit records for public leads, employee actions, bookings, commission/withdrawal changes, and sensitive payout-detail access

## Remaining production work

- Select and integrate an OTP/SMS provider; the OTP table exists but passwordless OTP login is not enabled.
- Finalize booking payment/receipt, cancellation, commission reversal, and payout approval policies.
- Expand reports/analytics beyond the current filtered operational tables and CSV exports.
- Review the development schema as the production migration and complete an Apache/Hostinger deployment test, backups, retention, and recovery procedures.
