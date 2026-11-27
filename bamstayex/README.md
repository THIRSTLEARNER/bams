# BAMStay (Laravel / XAMPP)

BAMStay uses Laravel 13 as its HTTP front controller and server runtime, with
the existing PHP-rendered interface, local CSS, and vanilla JavaScript. It
requires PHP 8.3 or newer. Existing application handlers are currently called
through an explicit Laravel compatibility dispatcher so pages, forms, and API
operations keep working while they are migrated into Laravel controllers.
This is a compatibility-stage migration: business handlers still live in the
existing PHP scripts, but only the allowlisted routes can invoke them through
Laravel. Until the XAMPP PHP runtime is upgraded to 8.3, the public entry point
continues to dispatch those allowlisted legacy handlers so the current portal
remains available; Laravel itself does not boot on older PHP.
Property and bed photos remain regular files under `assets/images/`. The
chatbot does not read or write the existing `site_images` database table.

## XAMPP setup

1. Keep this whole project folder outside Apache's served web root, for example:

   ```text
   C:\xampp\projects\bamstayex
   ```

2. Use PHP 8.3 or newer and start **MySQL** in the XAMPP Control Panel. For local
   Laravel development, use the PHP 8.3 CLI to run `php artisan serve`. If you
   use Apache instead, configure a virtual host whose document root is
   `C:\xampp\projects\bamstayex\public` and enable `mod_rewrite` and
   `AllowOverride All`. Never set the document root to the project folder or
   place it under `htdocs`; the root `.htaccess` is only defense in depth and
   does not replace a `public`-only document root.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`.
4. Select **Import**, choose `database.sql` from this project folder, and run
   the import. The script creates the `bamstay_onboarding` database and the
   `inquiries` table.
5. Copy [`.env.example`](./.env.example) to `.env` (merge these settings if a
   local `.env` already exists) and set `APP_URL`,
   `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` for
   your local installation. Ensure `php -v` and Composer both use PHP 8.3 or
   newer. From the project directory, run:

   ```powershell
   composer install
   php artisan key:generate
   ```

   Laravel uses `.env` for its MySQL connection. Do not run `php artisan migrate`
   for the existing BAMStay database; apply the project's SQL files in
   phpMyAdmin as listed below. Copy [`config.example.php`](./config.example.php)
   to `config.php` for the existing Gmail notification transport. Its
   defaults match a standard local XAMPP setup (`127.0.0.1`, port `3306`,
   database `bamstay_onboarding`, user `root`, blank password). If your MySQL
   credentials differ, change those values in your local `config.php` as well.
   The local config, administrator-provided GCash QR, and uploaded room photos
   are excluded from Git.
   Connect the database with a dedicated MySQL user instead of `root`:

   ```sql
   CREATE USER IF NOT EXISTS 'bamstay_app'@'localhost' IDENTIFIED BY '<a long random password>';
   CREATE USER IF NOT EXISTS 'bamstay_app'@'127.0.0.1' IDENTIFIED BY '<the same password>';
   GRANT ALL PRIVILEGES ON bamstay_onboarding.* TO 'bamstay_app'@'localhost';
   GRANT ALL PRIVILEGES ON bamstay_onboarding.* TO 'bamstay_app'@'127.0.0.1';
   FLUSH PRIVILEGES;
   ```

   For production, use `APP_ENV=production`, `APP_DEBUG=false`,
   `SESSION_SECURE_COOKIE=true`, `bamstay_app` with a strong unique password (not the `root`/empty default), and HTTPS for the entire site. Keep the
   production `.env` and `config.php` outside the public document root and
   never reuse example or local-development credentials. Never run MySQL with `--skip-grant-tables` and never leave `root` with an empty password — XAMPP ships that way by default, so hardening must include removing the flag from `my.ini` and restarting the MariaDB service.

   Before going live, verify the mail transport with:

   ```powershell
   php tools/verify-mail.php
   ```

   With no arguments it checks connect + STARTTLS + AUTH. To send a small test message to yourself: `php tools/verify-mail.php you@example.com`.
   Set Gmail delivery in the local, untracked `.env`: enable 2-Step
   Verification and create an App Password, then set `MAIL_MAILER=smtp`,
   `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_ENCRYPTION=tls`,
   `MAIL_USERNAME`, `MAIL_FROM_ADDRESS`, and `MAIL_PASSWORD`. Use the same
   Gmail address for `MAIL_USERNAME` and `MAIL_FROM_ADDRESS`; paste the
   16-character App Password without spaces. Keep it out of source control and
   never share it in chat. The `notifications.to` value in `config.php`
   remains the admin recipient. Existing XAMPP installations that use
   `sendmail.ini` and PHP's `sendmail_path` remain supported when SMTP is not
   selected in `.env`. Successful inquiry and registration submissions are emailed to
   the configured recipient. The submitter's email is used as Reply-To, and their
   message is included in the admin notification; a separate receipt is sent
   to the email address entered on the form. Both emails are sent from the
   configured Gmail account. Private registration details and verification
   images are not emailed. If mail is not configured or cannot be handed to
   the mail transport, the request remains saved and the confirmation page
   reports which email could not be sent.
6. Confirm `PDO_MySQL`, `cURL`, `mbstring`, `fileinfo`, `openssl`, and `xml` are
   enabled in `C:\xampp\php\php.ini` for Apache and the CLI. If you enable an extension, remove
   the leading `;` from its `extension=...` line, save the file, and restart
   Apache.
7. Import [`migrations/20261012_create_public_faqs.sql`](./migrations/20261012_create_public_faqs.sql)
   in phpMyAdmin. It adds a separate `public_faqs` table and seeds only
   information already shown on the public BAMStay website. It does not alter
   `inquiries`, `site_images`, or any existing table.
8. Import [`migrations/20261012_add_verified_room_and_facility_faqs.sql`](./migrations/20261012_add_verified_room_and_facility_faqs.sql)
   in phpMyAdmin. This adds the published room rates, room descriptions,
   listed bedspaces, and confirmed facility details to the chatbot's approved
   FAQ data. The local AI uses these verified entries to answer visitor
   questions. It is safe to run again and updates these seeded answers
   to match the published website.
9. Import [`migrations/20261028_create_payment_management.sql`](./migrations/20261028_create_payment_management.sql)
   in phpMyAdmin. It adds the admin, tenant, rental obligation, payment, and
   payment audit tables without changing the existing inquiry, FAQ, or image
   tables. Tenant accounts start empty and are created by an administrator.
10. Import [`migrations/20261028_create_tenant_payment_submissions.sql`](./migrations/20261028_create_tenant_payment_submissions.sql)
   in phpMyAdmin. It adds a separate review queue for tenant-submitted GCash
   payment requests.
   Then back up the database and import
   [`migrations/20261111_align_rental_cycles_and_payment_allocations.sql`](./migrations/20261111_align_rental_cycles_and_payment_allocations.sql)
   once. This migration maps existing billing dates to each tenant's move-in
   anniversary, preserves confirmed payment history, and creates the allocation
   and advance-credit tables used by the billing workflow. Existing confirmed
   receipts also receive transaction-time balance snapshots, and overpayments
   are retained as tenant credit. It uses SQL window
   functions and requires MySQL 8.0+ or a compatible MariaDB version. Do not
   import it more than once.
11. Import [`migrations/20261028_create_room_management.sql`](./migrations/20261028_create_room_management.sql)
   in phpMyAdmin. It creates the editable room and bedspace catalogue and
   seeds the existing rooms and bedspaces. Existing tenant assignments are
   preserved and shown as occupied.
12. To display the official GCash QR in the tenant portal, place the
   administrator-provided image at
   `assets\images\gcash.jpg`. Use the real payment QR only; do not use a
   generated or sample QR. Replacing the file updates the QR shown in the
   portal. Without this file, GCash payment requests are unavailable.
13. Import [`migrations/20261104_create_remember_tokens.sql`](./migrations/20261104_create_remember_tokens.sql)
   to enable secure 30-day sign-in when **Keep me signed in** is selected.
   Apply both tenant QR migrations:

   ```powershell
   php artisan migrate --path=database/migrations/2026_11_06_000001_create_tenant_qr_login_tokens_table.php --force
   php artisan migrate --path=database/migrations/2026_11_06_000002_create_tenant_qr_login_credentials_table.php --force
   ```

   A tenant QR identifier is prepared when their account is activated and
   appears in their profile after onboarding; it can be scanned by the login
   page's camera. The QR identifies the account but cannot sign in by itself:
   tenants must enter their password after scanning. The database stores a
   hash for lookup and an encrypted copy so the same QR can be shown again.
   Deactivating a tenant revokes their QR, password-reset codes, and remembered
   sessions; a newly activated account needs a new QR. Camera scanning requires
   browser camera permission and HTTPS, except on localhost.
14. Import [`migrations/20261104_repair_faq_peso_encoding.sql`](./migrations/20261104_repair_faq_peso_encoding.sql)
   if FAQ prices display with garbled currency characters after a Windows SQL
   import.
15. Import [`migrations/20261105_create_registration_requests.sql`](./migrations/20261105_create_registration_requests.sql)
   to enable public tenant registration requests. Requests do not grant portal
   access; an administrator must review the request and assign an available
   room and bedspace before creating the tenant account.
16. Import [`migrations/20261105_add_registration_verification.sql`](./migrations/20261105_add_registration_verification.sql)
   to require an ID or Barangay Clearance image with new registration
   requests. Images are stored in the access-restricted `private` directory
   and available only to signed-in administrators while the request is
   pending. ID and clearance documents are retained until the tenant's Digital
   ID is successfully generated, then deleted; the selfie is retained privately
   for the tenant's Digital ID and served only to that signed-in tenant. All
   verification images are deleted when a request is closed.
17. After the preceding registration migrations, import
   [`migrations/20261106_move_inquiries_to_registration_and_multiple_photos.sql`](./migrations/20261106_move_inquiries_to_registration_and_multiple_photos.sql).
   It moves existing verification-image references into a private photo queue,
   adds optional room and bedspace preferences, and distinguishes questions
   from registration requests. The registration page is now the single place
   to ask questions or request tenant registration. Question-only inquiries do
   not require verification photos; registration requests accept up to 10 JPG,
   PNG, or WebP document photos plus one selfie (5 MB each, 30 MB total).
   Photos remain    administrator-only while the request is pending and remain stored through
   account approval. After successful Digital ID generation, document photos
   are deleted and only the selfie is retained privately for the tenant's
   Digital ID; all photos are deleted when a request is closed.
   For Apache PHP, allow at least 11 files and set
   `upload_max_filesize` to `5M` and `post_max_size`
   to at least `35M`.
18. Import [`migrations/20261105_add_registration_application_details.sql`](./migrations/20261105_add_registration_application_details.sql)
   to save the personal, guardian, school, move-in, stay-type, and agreement
   details submitted with registration requests. Applicants provide birthday
   dates and the form calculates age. Existing question-only inquiries remain
   unchanged. The admin Registration Requests page displays the submitted
   details.
19. Import [`migrations/20261107_add_registration_selfie_review.sql`](./migrations/20261107_add_registration_selfie_review.sql)
   to classify private registration images as ID documents or selfies. New
   registration applications require both document photos and a selfie. An
   administrator must visually compare the selfie with the ID and confirm that
   review before creating a tenant account. This is manual review only; the
   application does not perform automated face matching or liveness detection.
   Pending images are available only to signed-in administrators. On approval,
   ID documents remain in private storage until the Digital ID is successfully
   generated, then are deleted. The selfie is retained in private storage for
   the tenant's Digital ID and can be retrieved only by that authenticated
   tenant. Uploaded verification and room photos have identifying image
   metadata removed before storage. All images are deleted when an application
   is closed. Admins can decline a pending application while retaining its
   decision and refund history; private verification files are deleted after
   decline. Registration applicants provide a GCash account name and number
   for a possible refund. When a deposit is actually refunded, the admin
   records the refund amount and GCash reference while declining. BAMStay emails
   the applicant a terminal-style deposit refund receipt. If email delivery
   fails, the admin can retry the decline email from the application list.
   After backing up the database, import
   [`migrations/20261112_add_registration_refund_tracking.sql`](./migrations/20261112_add_registration_refund_tracking.sql)
   once to add GCash refund details, retained declined status, refund receipt
   data, and decline-email delivery tracking.
20. Import [`migrations/20261108_add_tenant_credentials_and_worksheets.sql`](./migrations/20261108_add_tenant_credentials_and_worksheets.sql)
   after the tenant and registration tables exist. It adds generated tenant
   usernames and user numbers, activation and credential-delivery status,
   temporary-password expiration, one-time password-reset tokens, and the
   legacy Tenant Worksheet data table. Worksheet submission and administrator
   review are discontinued. Configure `APP_URL` as the public HTTPS
   application origin (localhost HTTP is allowed for development), and set
   `temporary_password_expiry_hours` in `config.php` to a value from 1 to 168
   (24 hours by default). Credential and reset-code emails use the configured
   notification sender and the existing PHPMailer transport. For direct PHP
   deployments without Laravel's environment helper, set
   `app_url` in `config.php` to the canonical application origin; use HTTPS
   outside localhost. If email delivery fails, administrators can resend new
   activation instructions from **Tenants**;
   the previous temporary password is replaced and never shown in the admin UI.
   Tenants must change that password at first sign-in, then can access the
   Tenant Dashboard without submitting a worksheet or waiting for administrator
   worksheet review. Tenants can request a one-time password reset code from
   the sign-in page if the temporary password expires or is lost.
21. After backing up the database configured by `DB_DATABASE` in `.env`
   (the local default is `bamstay_onboarding`), select it in phpMyAdmin and import
   [`migrations/20261112_add_registration_deposit_flow.sql`](./migrations/20261112_add_registration_deposit_flow.sql)
   once before deploying the staged registration flow. Registration now
   requires a specific available bedspace; the system locks it for 24 hours
   from the initial application, including after payment-reference submission.
   The GCash QR, BAMStay receiving account, fixed ₱1,800 deposit, and a
   system-generated payment code are shown only after the bed is confirmed
   available. Applicants submit the actual GCash transaction reference (no
   screenshot upload is required). Only then does the application appear in
   the admin queue. Administrators must verify the payment before the system
   emails the official terminal-style deposit receipt; tenant creation is
   blocked until verification. A hold expires 24 hours after the application
   even if the administrator has not reviewed a submitted payment reference.
22. Import [`migrations/20261107_create_auth_login_attempts.sql`](./migrations/20261107_create_auth_login_attempts.sql)
   before enabling sign-in. It stores only hashed identifier/IP rate-limit
   buckets; eight failed attempts for an identifier or 30 from one IP within
   15 minutes temporarily block further attempts. This applies to both
   administrator and tenant sign-in. Import
   [`migrations/20261107_create_chat_rate_limits.sql`](./migrations/20261107_create_chat_rate_limits.sql)
   before enabling the chatbot's additional per-IP rate limit.
   Import [`migrations/20261109_add_two_factor_authentication.sql`](./migrations/20261109_add_two_factor_authentication.sql)
   before enabling two-factor sign-in. Administrators must enroll an
   authenticator at their next sign-in; tenants can enable or disable this
   option from **Personal Information → Two-factor authentication**. The app
   encrypts authenticator secrets with `APP_KEY`, stores only hashes of
   one-time recovery codes, prevents reuse of a TOTP time-step, and requires
   the extra code after password-based or QR-plus-password sign-in. Remembered
   sign-in is not used for administrators or tenants who enable two-factor
   authentication. Keep `APP_KEY` private and backed up: losing it prevents
   decryption of enrolled authenticator secrets. If an account loses its
   authenticator and all recovery codes, an authorized operator must verify
   the account holder out of band before running
   `php tools\reset_two_factor.php <admin|tenant> <account-email>` from
   PowerShell. The command requires typing `RESET`, removes the account's
   two-factor and remembered-session records, and invalidates tenant sessions.
23. Import [`migrations/20261110_create_property_features.sql`](./migrations/20261110_create_property_features.sql)
   after the tenant, administrator, room, and registration tables exist.
   Select the database configured by `DB_DATABASE` in `.env` before importing.
   It creates the database-backed cleaning schedule, maintenance request,
   announcement, house-rule, and tenant-feedback records used by the Admin
   and Tenant dashboards. New installations include database storage for
   cleaning proof images. For an existing installation, back up the database,
   import [`migrations/20261113_store_cleaning_proofs_in_database.sql`](./migrations/20261113_store_cleaning_proofs_in_database.sql)
   once, set `max_allowed_packet=16M` under `[mysqld]` in the MariaDB option
   file and restart MariaDB, then run
   `php tools\migrate_cleaning_proofs_to_database.php` from the project folder.
   The tool verifies each stored image before removing its legacy private file.
   New proof uploads are limited to 5 MB and stored in the database with
   identifying image metadata removed. The current authentication architecture
   supports Admin and Tenant roles; it does not define a Staff account role.
   Administrators are required to enroll again at their next sign-in. Never
   expose this operator-only script through the web server.
24. Create an administrator from PowerShell in the project folder. This uses
   the database selected by `DB_DATABASE` in `.env`; enter the password at the
   secure PowerShell prompt rather than putting it in the command:

   ```powershell
   $email = 'admin@example.com'
   $securePassword = Read-Host 'New admin password (minimum 12 characters)' -AsSecureString
   $passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
   try {
       $env:BAMSTAY_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
       php tools\create_admin.php $email
   } finally {
       Remove-Item Env:BAMSTAY_ADMIN_PASSWORD -ErrorAction SilentlyContinue
       [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
   }
   ```

   Use a unique email and a password of at least 12 characters. Keep this
   password private. Run the command again only when intentionally creating
   another administrator. Administrators must enroll in two-factor
   authentication at their next sign-in.
25. Start the Laravel development server from the project directory:

   ```powershell
   php artisan serve --host 127.0.0.1 --port 8000
   ```

   Open **http://127.0.0.1:8000**.

   The **Tenant Portal** link opens the existing `login.php` handler through
   Laravel. Administrators sign in with
   the account created above. From **Applications**, an administrator can
   review a registration, confirm the manual ID/selfie check, and create its
   tenant account. BAMStay emails the applicant their generated username,
   user number, assigned room, and temporary password. Tenants must change
   their password at first sign-in before accessing the dashboard; no worksheet
   submission or administrator acceptance is required. The tenant dashboard's
   **Personal Information** area contains separate **Digital ID** and **Tenant
   Worksheet** views. The ID is burgundy and includes their verified registration selfie,
   username, user number, room and bedspace, and a private, revocable QR sign-in
   credential shown automatically when the card opens. The tenant can download
   a private SVG copy of the complete card; it is saved automatically when the
   card opens, outside the public web root, and is removed when the QR is
   revoked or rotated. The printable worksheet fills in available registration
   and previously saved worksheet details, leaves unavailable details blank, and can be
   printed as a portrait letter-sized form. A generic registration document
   upload is reflected in both document checkboxes as requested. The downloaded
   card contains a working sign-in credential and must be kept private; changing
   the tenant password revokes the existing QR, and the tenant can issue a new
   one afterward. If credential email cannot be sent,
   the admin dashboard records the failure and offers a secure resend; it
   never reveals a password. Payment, rental balance, receipt, and rent-report data are
   stored in MySQL and scoped by the signed-in role. Tenant payment requests
   remain pending until an administrator verifies them. Accepting a request
   creates a confirmed payment and receipt; declining it leaves the rent
   balance unchanged. From **Tenants**, administrators can update a tenant’s
   name, email, phone, emergency contact, and active status. Deactivation
   disables sign-in and releases the bedspace without deleting the tenant or
   their payment history; reactivation is allowed only when the assigned
   bedspace remains available. Administrators can edit room details and upload a room
   photo from **Rooms & Bedspaces → Edit room**. From **View room**, they can
   add/edit bedspaces and upload an optional photo for each bedspace; a
   bedspace without its own image uses the room photo. Uploads accept JPG,
   PNG, or WebP images up to 5 MB.
   PHP/Apache must have write permission to
   `assets\images\room-uploads`; updated room photos appear in the dashboard
   and tenant room view. Room details, status, rent, and bedspaces are edited
   from the Rooms & Bedspaces page; a bedspace with a tenant record cannot be
   deleted, but it can be marked for maintenance when vacant.

   The installed command-line PHP runtime is 8.2.12. The local chatbot endpoint
   has also been exercised through the running Apache/PHP site with PDO MySQL,
   cURL, and mbstring enabled.

### Chatbot response speed

Every public chat message is answered by the local Ollama model using approved,
active FAQ entries retrieved from MySQL as its only source of BAMStay facts.
The model generates and paraphrases each reply; it must not guess when an
answer is not in the approved FAQ. Requests for private tenant or account
information are refused before reaching the model. Chat messages are not saved
to the database. Replies can take longer while Ollama loads the model; close
memory-heavy applications if it struggles. The installed `qwen2.5:3b` model
needs substantially more free memory than FAQ-only responses.

## Inquiry submissions

The inquiry form validates and normalizes input on the server, checks a
session-based CSRF token, confirms a requested bed is currently available,
then inserts the inquiry with a PDO prepared statement. A success message is
shown only after MySQL confirms that the row was inserted. If MySQL is stopped,
the database is missing, or saving fails, the form displays an error instead.

Submitted inquiries are available in phpMyAdmin under
`bamstay_onboarding.inquiries`. Do not put photos or other image data in this table.
Room, bedspace, facility, and gallery content is structured in
[`data/site.php`](./data/site.php) and can later be loaded from a database
without changing the page templates.

## BAMStay Assistant (local Ollama)

The public floating chat widget sends requests only to `api/chat.php`.
PHP checks the session CSRF token, input sizes, and both per-session and
per-IP rate limits; retrieves only approved and active answers from
`bamstay_onboarding.public_faqs`; and forwards the
approved facts and visitor message to Ollama at `127.0.0.1:11434`. The browser
never connects to Ollama, and the chatbot never reads inquiry or image rows.
Visitor messages are not saved in MySQL. The endpoint uses the existing PDO
settings in `config.php` and the installed `qwen2.5:3b` model.
The model stays loaded for 30 minutes after a request to avoid cold-start
delays between visitor messages.

### Install and start Ollama

1. Install Ollama for Windows from [ollama.com/download/windows](https://ollama.com/download/windows)
   if it is not already installed.
2. In PowerShell, download the free model. If the `ollama` command is already
   on your PATH, run:

   ```powershell
   ollama pull qwen2.5:3b
   ```

   Otherwise, use the Windows install location:

   ```powershell
   $ollama = Join-Path $env:LOCALAPPDATA 'Programs\Ollama\ollama.exe'
   & $ollama pull qwen2.5:3b
   ```

3. Confirm the model is listed (`ollama list`, or `& $ollama list`).
4. Leave Ollama running. If the installer did not start it, run `ollama serve`
   in a separate PowerShell window (`& $ollama serve` when using the full path).
   Its local API should answer at
   `http://127.0.0.1:11434`. Do not forward or expose port `11434` to the
   internet.
5. Open the BAMStay site and use the round assistant button at the bottom-right.

The first response can take longer while Ollama loads the model into memory.
The server gives Ollama up to 90 seconds. The machine must have enough free RAM
for the model and XAMPP's Apache/MySQL processes together.

### Approved FAQ maintenance

The migration starts with public facts already displayed by the website.
Private, unconfirmed details—such as phone numbers, exact rental terms,
payment steps, and house rules—are intentionally not seeded. If an answer is
missing, the assistant directs visitors to the inquiry form rather than
guessing.

To add or change an answer, edit `public_faqs` in phpMyAdmin only after the
BAMStay administrator approves the wording. Set `is_approved = 1` and
`is_active = 1` for public answers; drafts should remain unapproved or
inactive. The web endpoint runs SELECT queries only and cannot edit this table.

The FAQ seed includes the ₱1,800 monthly rate, room details, and bedspace
statuses published for BAMStay. The AI uses these approved facts to generate
answers and does not claim that an inquiry reserves a bed. Questions unrelated
to the dorm are redirected to BAMStay topics. Payment
procedures, house rules, and contact details are not added because the project
does not provide those details. The web endpoint runs SELECT queries only and cannot edit this table.

To roll back the chatbot FAQ data, first export/backup `public_faqs` if its
contents matter, then run `DROP TABLE bamstay_onboarding.public_faqs;` in phpMyAdmin.
This removes only chatbot FAQ data; it does not affect inquiries or images.
The chatbot will show an unavailable message until the migration is re-applied.

### Troubleshooting

- **“cannot reach its approved information”**: start MySQL, check the values in
  `config.php`, and import the FAQ migration.
- **“Ollama is unavailable”**: start Ollama and test `http://127.0.0.1:11434/api/tags`
  locally. Check that `qwen2.5:3b` appears in `ollama list`.
- **Model fails to load or times out**: close memory-heavy applications and
  check available RAM. Ollama logs show local model-load errors.
- **Chat says no approved information**: add an administrator-approved entry
  in `public_faqs`; do not ask the model to guess missing policy details.
- **Chat session expired**: reload the website so it can issue a current CSRF
  token, then reopen the chat.

### Local development vs public hosting

This integration is for a local XAMPP installation. A public web host cannot
reach Ollama on your personal computer's `127.0.0.1`; on the host, that address
means the host itself. For a public deployment, run Ollama on a server you
control and let the PHP server call it over a private network/VPN, or host the
PHP site and Ollama together on a suitably sized private server. Restrict the
Ollama port to the PHP server, use TLS for public site traffic, and use a
least-privilege MySQL account. No paid AI API is required, but public serving
requires your own server resources and operations.

### Scope and authentication

The remaining project contains the public `index.php` site and its inquiry
form; it has no login, registration, tenant pages, admin pages, or role-based
access-control files. This chatbot is included once on that public page and
does not create, replace, or bypass an authentication system. No private
inquiry, tenant, payment-history, or password data is queried.

## Project layout

- `index.php` handles requests, server-side validation, and form submissions.
- `data/site.php` holds rooms, bedspaces, rates, facilities, and gallery data.
- `partials/` contains the page sections, navigation, footer, and dialogs.
- `assets/css/` contains the site stylesheet and the bundled compiled styles
  matching the current BAMStay design.
- `assets/js/site.js` implements the responsive menu, room carousel and modal,
  bed selection, inquiry preview, and continuous gallery carousel.
- `assets/images/` contains the existing property and bed photos.
- `database.sql` creates the MySQL database and inquiry table.
- `migrations/20261012_create_public_faqs.sql` adds the isolated, approved FAQ table.
- `api/chat.php` validates and rate-limits chat requests, reads public FAQs,
  and calls the local Ollama model.
- `partials/chatbot.php` and `assets/js/chatbot.js` provide the public chat
  interface without storing messages.
