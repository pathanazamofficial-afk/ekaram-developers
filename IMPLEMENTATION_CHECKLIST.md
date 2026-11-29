# EK Aram Developers - Implementation Checklist

## Completed local foundation

- [x] PHP/XAMPP/MariaDB environment diagnosed
- [x] VS Code PHP validation configured; `.env` excluded from source control
- [x] GD and ZIP enabled in XAMPP PHP CLI configuration
- [x] Added a user-authorized 24-table local development schema
- [x] Created the local `ekaram_developers` database and imported the schema
- [x] Verified PDO connectivity, 24 tables, six roles, and 100% default commission allocation
- [x] Added secure configuration, PDO, session, CSRF, output escaping, and upload helpers
- [x] Added database-backed public content and enquiry/callback/site-visit request endpoints
- [x] Added admin sign-in and project/specification/plot/amenity/gallery management screens
- [x] Unified all team accounts under the Marketing Associate role, portal, and login
- [x] Added lead assignment/status and follow-up workflows
- [x] Added permanent admin bookings and admin confirmation/cancellation; legacy automatic expiry is disabled in the current code
- [x] Added additive commission/lead workflow migration for verified collections, milestone batches, ownership and recruitment history, and visit logistics
- [x] Removed booking-confirmation commission generation; added agreement/registration commission batch creation, review, holds/rejections, and transactional wallet credits
- [x] Added Admin-only designation allocation with change history; existing reporting links remain intact
- [x] Added explicit Admin approve/reject actions, required rejection reason, and persisted decision actor/timestamps
- [x] Simplified registration to designation allocation and profile approval; successful approval notifies the Admin dashboard
- [x] Added hashed, single-use seven-day invitations that do not grant a role or designation; invitees remain pending until Admin approval
- [x] Added associate-owned customer selection, full plot availability, booking requests that do not change plot status, and fixed two-hour site visit requests with vehicle selection
- [x] Added pending site visit cancellation/rescheduling, admin status/project/associate/date filters, rejection remarks, vehicle assignment, and notifications
- [x] Added commission CSV reports with date, customer, plot, lead owner, recipient, stage, and status filters
- [x] Added encrypted withdrawal details, balance reservations, approvals/payout ledger, and audit events
- [x] Added admin/associate notification views and dashboard operational counts
- [x] Added customer contact management and filtered CSV reports
- [x] Replaced the combined admin dashboard modules with dedicated pages and a shared responsive navigation shell
- [x] Added separate admin plot, booking, customer, site-visit, website-content, lead, commission, and notification pages
- [x] Added permanent admin plot booking for new or existing customers
- [x] Added a shared live SVG map to the public site, admin, and associate portal; all plots are clickable and positions pending verification are marked explicitly
- [x] Added 14 approximate centers from the user-provided crop; crop-derived placements and rectangular footprints remain pending verification
- [x] Added admin-only map-position and boundary editing with CSRF validation, coordinate bounds, and audit history; plot status and booking workflows remain unchanged
- [x] Added additive map-geometry storage for existing plot records
- [x] Split the Marketing Associate dashboard into dedicated profile, team, customer, inventory, request, site-visit, wallet, and performance pages
- [x] Added local CLI bootstrap for the first admin account

## Current validation

- [x] PHP syntax check passed for 72 PHP files after the unified-account migration
- [x] Updated commission workflow smoke test passes with a common account role and five assigned designations
- [x] Approval workflow test verifies assignment stays pending, approval/rejection actor and times persist, and rejection without a reason is refused
- [x] Recruitment invitations use hashed tokens, expire after seven days, are single-use, and never assign a designation
- [x] Local PHP server returned HTTP 200 for the homepage and both registration pages
- [x] Local public page and static assets smoke test
- [x] Enquiry POST returned success; invalid CSRF returned 403; rapid repeat returned 429
- [x] Admin and Marketing Associate sign-in/dashboard smoke tests
- [x] Additive account-security migration applied to local MariaDB after prerequisite and employee-ID collision checks
- [x] Associate account password, filter, XLSX, pending-request uniqueness, and stale-session smoke tests
- [x] Commission/designation workflow smoke test passes with session-version authentication
- [x] Site visit schedule/schema smoke test passes; additive site-visit migration applied to the local database only
- [x] Local database migrated to the shared account/designation model; no legacy rank-role accounts remain
- [x] PHP lint passed for the dedicated CRM pages; local protected routes redirect when unauthenticated
- [x] Added the approved nullable map-geometry column to the local database without updating plot or booking rows
- [x] Shared map smoke test renders 235 unique clickable shapes, with no separate untraced list
- [x] Database smoke test confirms all 235 plot IDs, statuses, and positions match across public, admin, and associate data views; admin-only customer fields stay private
- [x] Local public homepage returns HTTP 200 and renders 235 map shapes; browser click, plot details, search, and mobile scrolling verified
- [x] Admin and associate map routes retain authentication and redirect unauthenticated visitors to their login pages
- [x] Lead assignment, owner-lock history, follow-up, reservation, and booking confirmation without booking-stage commission
- [x] Rollback-only smoke test passed for verified collection milestones, batch review/holds, wallet ledger credits, and duplicate-milestone rejection
- [x] Commission workflow smoke test verifies permanent admin-created bookings and associate requests without automatic plot status changes
- [x] Encrypted payout detail round-trip, withdrawal approval/payment, and wallet debit
- [x] Legacy reservation expiry CLI job no longer releases plots
- [x] Removed temporary integration-test users, customers, projects, bookings, and ledger data
- [ ] Browser-level create/reset/change-password workflows and desktop/mobile layout review
- [ ] Manually verify all 235 plot positions and trace actual plot boundaries before publishing shared public/admin/associate maps
- [ ] Verify root and `public/` `.htaccess` rules through Apache

## Remaining before full CRM completion

- [x] Employee registration/login and account approval/activation/blocking
- [x] Reporting hierarchy and manager-scoped dashboards
- [x] Administrator-reviewed password reset and mandatory password change
- [ ] OTP provider integration
- [x] Permanent admin booking creation and admin approval workflow for associate requests
- [x] Commission calculation from verified collections at agreement and registration milestones
- [x] Wallet ledger entries and withdrawal approval/payout
- [x] Lead assignment/follow-up and notifications
- [x] Customer contact management and report/export workflows
- [x] Filtered commission reporting and team-level performance summary
- [ ] Focused automated tests for auth, IDOR boundaries, concurrency, and financial invariants
- [ ] Confirm payment/cancellation/commission reversal policies and reconcile the development schema before production
- [ ] Complete Hostinger deployment and backup procedure

## Database status

The local database has the Marketing Associate account-security migration applied after the unified and approval-audit migrations, followed by the additive site-visit dashboard migration; the local MariaDB is version 10.11.19. The account migration adds account/session fields, generated associate identifiers, and reset-request history without deleting existing rows or changing phone/email login identities, hierarchy, or commission ledgers. The site-visit migration adds vehicle type, admin remarks, a filter index, and a rejected status without removing visit rows. Back up any target database and verify the prerequisite chain before applying migrations once; the employee-ID collision preflight in the account migration must return no rows. No Hostinger or production database migration has been applied.

## Important

`database/dev_baseline.sql` is a development schema created at the user's request; it is not an approved production migration. The old `database/phase2_public_schema.sql` is a four-table starter. Do not deploy the local `.env` or use development/test content as production data.
