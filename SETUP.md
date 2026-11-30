# Campus Finds setup

Campus Finds is a plain PHP application (not Laravel). Its backend uses MySQL or MariaDB through PDO. Student accounts, item reports, report photos, ownership claims, and profile updates are saved in the database on the server.

## Requirements

- PHP 8.1 or later with `pdo_mysql` enabled.
- A running MySQL or MariaDB server; either allow the app's database user to create the database, or create it in advance.

## Run locally on Windows

1. Start MySQL from the XAMPP Control Panel.
2. Open PowerShell in this project folder and run:

   ```powershell
   & 'C:\xampp\php\php.exe' -d post_max_size=32M -d memory_limit=128M -S 127.0.0.1:8000
   ```

3. Keep the terminal open and visit [http://127.0.0.1:8000](http://127.0.0.1:8000).

This PHP built-in server is for local development only, not public production hosting. If you open `index.html` or `register.html` directly with `file://`, the page redirects to the local server.

By default, the app connects to MySQL on `127.0.0.1:3306` as `root` with an empty password and creates a database named `campus_finds` if needed. Override these defaults with environment variables before starting PHP:

- `CAMPUS_FINDS_DB_HOST`
- `CAMPUS_FINDS_DB_PORT`
- `CAMPUS_FINDS_DB_NAME` (letters, numbers, and underscores only)
- `CAMPUS_FINDS_DB_USER`
- `CAMPUS_FINDS_DB_PASSWORD`

The app creates its tables when it connects. On hosts that do not grant permission to create databases, create the database in the hosting control panel and set `CAMPUS_FINDS_DB_CREATE` to `0`; the app will connect to the existing database without trying to create it.

## Use Supabase PostgreSQL

The application also supports Supabase's PostgreSQL database. In the Supabase Dashboard, open the project, click **Connect**, choose **Session pooler**, and copy the host, port, database, and user values. Do not guess the pooler host; copy it from the Dashboard.

For the easiest setup, open the VS Code terminal in this project folder and run:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\connect-supabase.ps1
```

The script asks for the Supabase Session pooler host, database user, and password locally. It does not save the password. It creates the PostgreSQL tables, copies the existing local MySQL data, and starts the PHP app at `http://127.0.0.1:8000`.

Set these private environment variables before starting PHP:

- `CAMPUS_FINDS_DB_DRIVER=pgsql`
- `CAMPUS_FINDS_DB_HOST` — the host copied from Supabase
- `CAMPUS_FINDS_DB_PORT=5432`
- `CAMPUS_FINDS_DB_NAME=postgres`
- `CAMPUS_FINDS_DB_USER` — normally `postgres.PROJECT_REF` for the shared session pooler
- `CAMPUS_FINDS_DB_PASSWORD` — the database password created for the Supabase project
- `CAMPUS_FINDS_DB_SSLMODE=require`

The first connection creates the PostgreSQL tables. The existing MySQL path remains available when `CAMPUS_FINDS_DB_DRIVER` is omitted or set to `mysql`.

For local XAMPP, confirm that `C:\xampp\php\ext\php_pdo_pgsql.dll` and `C:\xampp\php\ext\php_pgsql.dll` exist. In `C:\xampp\php\php.ini`, uncomment `extension=pdo_pgsql` and `extension=pgsql`, then restart the PHP server. The extension files are present in the current XAMPP installation but are not enabled yet.

To copy the current local XAMPP data, first export or back up the `campus_finds` database. Then set the Supabase variables above and these source variables:

- `CAMPUS_FINDS_SOURCE_DB_HOST` (default `127.0.0.1`)
- `CAMPUS_FINDS_SOURCE_DB_PORT` (default `3306`)
- `CAMPUS_FINDS_SOURCE_DB_NAME` (default `campus_finds`)
- `CAMPUS_FINDS_SOURCE_DB_USER` (default `root`)
- `CAMPUS_FINDS_SOURCE_DB_PASSWORD` (default empty)

Run the migration from the project folder:

```powershell
& 'C:\xampp\php\php.exe' '.\migrate-mysql-to-supabase.php'
```

The migration copies accounts, reports, claims, history, verification records, and stored image data. It does not delete the MySQL source and refuses to import into a Supabase table that already contains rows.

## Email verification and password reset

New student registrations are saved only after the student enters a 6-digit code sent to their CvSU email. The code expires after 10 minutes, allows up to five verification attempts, and can be requested again after 60 seconds. The **Forgot password?** page uses the same email sender and sends a reset code with the same expiry and attempt limits. Verification emails contain only the code in their body.

For Gmail, enable 2-Step Verification and create an App Password for the sending account. Do not use the account's regular Gmail password. Set these environment variables on the PHP server:

- `CAMPUS_FINDS_SMTP_USER` — the Gmail address used to send verification and reset codes.
- `CAMPUS_FINDS_SMTP_PASSWORD` — the Gmail App Password.
- `CAMPUS_FINDS_EMAIL_FROM` — optional; defaults to `CAMPUS_FINDS_SMTP_USER` and must match it.

For a local PowerShell session, enter the App Password at the hidden prompt before starting PHP:

```powershell
$env:CAMPUS_FINDS_SMTP_USER = Read-Host 'Gmail sender address'
$secureMailPassword = Read-Host 'Gmail App Password' -AsSecureString
$mailPasswordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secureMailPassword)
try {
  $env:CAMPUS_FINDS_SMTP_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($mailPasswordPointer)
  & 'C:\xampp\php\php.exe' -S 127.0.0.1:8000
} finally {
  Remove-Item Env:CAMPUS_FINDS_SMTP_USER -ErrorAction SilentlyContinue
  Remove-Item Env:CAMPUS_FINDS_SMTP_PASSWORD -ErrorAction SilentlyContinue
  [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($mailPasswordPointer)
}
```

Keep both values in the hosting provider's private environment settings on a deployed site. Never put them in browser code or commit them to source control. Gmail SMTP uses a secure STARTTLS connection on port 587.

## Create the first School Admin

Create an Admin account from PowerShell. The password prompt below is masked and the password is not written into the command itself:

```powershell
$env:CAMPUS_ADMIN_EMAIL = Read-Host 'School Admin CvSU email'
$securePassword = Read-Host 'School Admin password (12+ characters)' -AsSecureString
$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
try {
  $env:CAMPUS_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
  & 'C:\xampp\php\php.exe' '.\create-admin.php'
} finally {
  Remove-Item Env:CAMPUS_ADMIN_EMAIL -ErrorAction SilentlyContinue
  Remove-Item Env:CAMPUS_ADMIN_PASSWORD -ErrorAction SilentlyContinue
  [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
}
```

Run this once for each authorized administrator. The script runs only in the command line, requires a `@cvsu.edu.ph` email and a 12-character minimum password, and will not overwrite an existing account. On a hosted server, run it through the provider's secure shell/CLI and configure the database environment variables first.

### Admin registration page

The project also includes `admin-register.html` for an authorized School Admin who needs to create an account from the browser. This page is protected by a private server-side registration key. It will not work until `CAMPUS_ADMIN_REGISTRATION_KEY` is configured before PHP starts.

For a local PowerShell session, enter the private key at the hidden prompt and keep the PHP server running in that same terminal:

```powershell
$secureAdminKey = Read-Host 'Private Admin registration key' -AsSecureString
$adminKeyPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secureAdminKey)
try {
  $env:CAMPUS_ADMIN_REGISTRATION_KEY = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($adminKeyPointer)
  & 'C:\xampp\php\php.exe' -d post_max_size=32M -d memory_limit=128M -S 127.0.0.1:8000
} finally {
  Remove-Item Env:CAMPUS_ADMIN_REGISTRATION_KEY -ErrorAction SilentlyContinue
  [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($adminKeyPointer)
}
```

Then open `http://127.0.0.1:8000/admin-register.html`. The form requires an official `@cvsu.edu.ph` email, a 12–72 character password, and the private registration key. The key is not saved in the database and must never be committed to source control. Use HTTPS and a private environment variable on a public deployment.

Students can then create accounts at `register.html` using their CvSU email and log in at `index.html`. Successful logins are routed by the database role. Student pages and School Admin pages are protected by server-side role checks. An authorized School Admin can change account roles from **Registered accounts**; admins cannot change their own role or demote the last School Admin.

## Optional local demo accounts

For local demonstrations only, run `& 'C:\xampp\php\php.exe' '.\seed-demo-accounts.php'` from the project folder. This creates one Student and one School Admin using strong randomly generated passwords, stores only password hashes, and displays the credentials once in the terminal. It refuses to overwrite an existing demo account. Do not use demo accounts on a public deployment.

## Lost-and-found workflow

1. A student or School Admin submits a lost/found report, with an optional JPEG, PNG, or WebP photo (up to 10 MB). A student may also attach one private claim-evidence photo up to 10 MB.
2. Newly submitted reports appear in student browse immediately; School Admin can hide a report when needed.
3. Students can browse and search reports. They can submit one private ownership claim per found item they did not report.
4. School Admin verifies ownership proof, then approves or declines the claim. Approval resolves the item and rejects any other open claims for it.
5. School Admin marks approved claims as **Ready for Pickup**. Students can track claim progress and updates on **My reports & claims**.

The app creates its MySQL tables automatically. Photos are stored as validated image BLOBs. Report and claim photos are limited to 10 MB each; because upload requests use base64 JSON, configure PHP with `post_max_size` of at least `32M` and `memory_limit` of at least `128M` (the AI image search can send up to 20 MB combined). The local run command and VS Code PHP tasks set these values automatically; restart the server after changing them. Pending report photos are only accessible to their reporter and School Admin; published photos are viewable by logged-in students. Ownership evidence is private to the claimant and School Admin.

The **Browse lost and found** page also supports AI-assisted image search with up to 10 JPEG, PNG, or WebP photos (20 MB combined). Because these photos are sent as base64 JSON, configure PHP with `post_max_size` of at least `32M` and `memory_limit` of at least `128M` in `php.ini` so the full 20 MB combined search limit can be accepted. Restart the PHP server after changing `php.ini`.

### Optional AI photo search

The Browse lost and found page can use Google Gemini to identify an item from selected photos, then search reviewed reports using the suggested item name. The user can edit the search term and verify the results. Photos are sent to Google's Gemini API only after the user clicks **Search with AI**.

Create a Gemini API key in Google AI Studio and configure it on the PHP server as `CAMPUS_FINDS_GEMINI_API_KEY`. For a local PowerShell session, enter it at the masked prompt before starting PHP:

```powershell
$secureKey = Read-Host 'Gemini API key' -AsSecureString
$keyPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secureKey)
try {
  $env:CAMPUS_FINDS_GEMINI_API_KEY = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($keyPointer)
  & 'C:\xampp\php\php.exe' -S 127.0.0.1:8000
} finally {
  Remove-Item Env:CAMPUS_FINDS_GEMINI_API_KEY -ErrorAction SilentlyContinue
  [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($keyPointer)
}
```

Keep the key in the hosting provider's private environment settings on a deployed site. Never place it in browser code or commit it to source control. If no key is configured, report submission and photo uploads continue to work; only AI suggestions are unavailable.

### Local machine-learning match suggestions

The School Admin dashboard now includes **Smart match suggestions**. It compares active lost and found reports using a local TF-IDF text model with cosine similarity. Titles, categories, descriptions, locations, and incident dates contribute to a score from 0 to 100. The model runs inside PHP, requires no API key, and does not send report text to an outside service.

The feature is an assistant, not an automatic decision-maker. It only ranks possible pairs; School Admin must still inspect the report and verify ownership evidence. As more reports are collected, the scoring can later be upgraded to a supervised model trained from confirmed matches and rejected suggestions.

Student pages: `student-overview.php`, `browse-items.php`, `report-item.php`, `item-details.php?id=ITEM_ID`, `my-reports.php`, and `student-profile.php`. Admin moderation and registered accounts are in `admin-dashboard.php`.

## Public deployment

The local server command above is not suitable for a public website. Public deployment requires a hosting provider that supports PHP 8.1+, the PDO driver for the selected database (`pdo_mysql` for MySQL/MariaDB or `pdo_pgsql` for Supabase), and a persistent database. Before launch:

1. Create a production database and a dedicated database user with access only to that database.
2. Configure the `CAMPUS_FINDS_DB_*` variables in the hosting provider's private environment settings. Use a strong database password; do not commit credentials to source control.
3. Set `CAMPUS_FINDS_DB_CREATE` to `0` unless the database user is intentionally allowed to create databases.
4. Use the provider's production PHP server and enable HTTPS. Do not expose the development server to the internet.
5. Create authorized School Admin accounts, avoid demo accounts, and arrange private, regular database backups.

Choose the hosting provider before following its deployment-specific steps; domain setup and environment-variable configuration vary by provider.
