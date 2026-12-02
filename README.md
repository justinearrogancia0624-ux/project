# MDAPPS - Malolos Diocesan Association of Parish Prex Secretariat (v1.2.0 Stable)

A professional, high-fidelity PHP/MySQL membership management and attendance suite designed for the San Isidro Labrador Parish Church - Malinta, Valenzuela City. Version 1.2.0 integrates an events management system, QR-based attendance tracking, officer leadership hierarchies, property inventory logging, and detailed administrative features.

---

## Release Features (v1.2.0)

- **Officers & Leadership Hierarchy**: Comprehensive tracking of church leadership structures across Commissions and Ministries. Supports hierarchical default rank levels for automated directories.
- **Property Inventory Module**: Comprehensive tracking of parish assets with distinct category logging (AV/IT, Liturgical, Library, Instruments, General). Supports logging for item borrowing, returns, repairs, and scrapped history.
- **Events & Attendance Suite**: End-to-end management for Regular Assemblies and Special Events with real-time QR scanning and manual check-ins. Supports targeting restrictions based on specific Commissions or Ministries.
- **Resilient Offline Scanning**: Upgraded attendance scanner capable of reliable operation in low-bandwidth or offline environments by hosting assets locally on the church server.
- **Enhanced Printing & Document Generation**: Dedicated layouts for legal-size Leadership Directories, branded Event Attendance lists with certification signatures, multi-page member profile printouts, and restricted internal ID card templates.
- **Advanced Audit Trail**: Searchable transaction log that tracks all major actions (Create, Update, Delete, Security, Print), featuring advanced filtering to review activity by specific staff members.
- **Two-Factor Authentication (2FA)**: Robust account security via TOTP (Google Authenticator) for administrative accounts.
- **Premium UI & UX**: Replaced all native JavaScript pop-ups with professional Bootstrap 5 modals and a unified system notice architecture.

---

## System Architecture

The application is a monolithic LAMP-stack platform optimized for high-density data management and professional report generation.

### 1. Attendance & Event Logic
- **Gathering Types**:
  - Regular Assembly: Recurring ministry meetings and weekly gatherings.
  - Special Event: One-time seminars, celebrations, or parish feasts.
- **Automatic Status**: Events transition states automatically based on server time, preventing unauthorized check-ins for ended sessions.
- **Validation**: Strict enforcement of organizational membership if an event is targeted to specific groups.

### 2. Security & Integrity
- **Authentication**: Secure sessions with BCrypt password hashing.
- **2FA Layer**: Integrated `robthree/twofactorauth` for time-based one-time passwords.
- **Audit Trail**: Detailed `transaction_logs` tracking all system actions including ID printing and attendance removal.
- **RBAC**:
  - superadmin: Full system configuration and user management.
  - admin: Standard administrative access and retroactive attendance recording.
  - head: Data entry, event creation, and attendance scanning.
  - stockman: Dedicated property inventory tracking.
  - user: View-only access to directories and reports.

---

## Project Structure

- [config.php](file:///Users/zandaamac/Coding/ChurchLabrador/config.php): Core database connection, 2FA utilities, CSRF validation, and transaction logger.
- [main.php](file:///Users/zandaamac/Coding/ChurchLabrador/main.php): Dashboard with metrics, statistics, and navigation cards.
- [members.php](file:///Users/zandaamac/Coding/ChurchLabrador/members.php): Member directory with searching, filters, and printable reports.
- [memberForm.php](file:///Users/zandaamac/Coding/ChurchLabrador/memberForm.php): Profile editor with member photo upload and ID print triggers.
- [attendance_choice.php](file:///Users/zandaamac/Coding/ChurchLabrador/attendance_choice.php): Gateway for event management and attendance scanning.
- [attendance_scan.php](file:///Users/zandaamac/Coding/ChurchLabrador/attendance_scan.php): Real-time camera viewfinder scanner and guest entry.
- [attendance_list.php](file:///Users/zandaamac/Coding/ChurchLabrador/attendance_list.php): Interactive event check-in list and manual record controls.
- [events.php](file:///Users/zandaamac/Coding/ChurchLabrador/events.php): Event creation, editing, scheduling, and target ministry mapping.
- [organizations.php](file:///Users/zandaamac/Coding/ChurchLabrador/organizations.php): Commissions and Ministries organization manager.
- [officers.php](file:///Users/zandaamac/Coding/ChurchLabrador/officers.php): Officer registry and leadership hierarchy status view.
- [admin_positions.php](file:///Users/zandaamac/Coding/ChurchLabrador/admin_positions.php): Officer positions manager supporting default rank weights.
- [inventory.php](file:///Users/zandaamac/Coding/ChurchLabrador/inventory.php): Property inventory ledger with borrowing/repair timelines.
- [scrapped_properties.php](file:///Users/zandaamac/Coding/ChurchLabrador/scrapped_properties.php): Archived or scrapped church property registry.
- [printForm.php](file:///Users/zandaamac/Coding/ChurchLabrador/printForm.php): High-fidelity double-page A4 member profile sheets.
- [printID.php](file:///Users/zandaamac/Coding/ChurchLabrador/printID.php): Printable 85.6mm x 54mm internal staff ID card.
- [printAttendancePreview.php](file:///Users/zandaamac/Coding/ChurchLabrador/printAttendancePreview.php): Event attendance report generator with branding and certification lines.
- [blankForm.php](file:///Users/zandaamac/Coding/ChurchLabrador/blankForm.php): Physical blank member application sheet.
- [quickguide.php](file:///Users/zandaamac/Coding/ChurchLabrador/quickguide.php): Interactive staff training and support guide.
- [transaction_logs.php](file:///Users/zandaamac/Coding/ChurchLabrador/transaction_logs.php): System-wide changes tracker with staff filter features.
- [sidebar.php](file:///Users/zandaamac/Coding/ChurchLabrador/sidebar.php): Navigation panel with data privacy notice integration.
- [2fa_setup.php](file:///Users/zandaamac/Coding/ChurchLabrador/2fa_setup.php) / [2fa_verify.php](file:///Users/zandaamac/Coding/ChurchLabrador/2fa_verify.php): TOTP 2FA setup and confirmation flows.
- [adminCreateUser.php](file:///Users/zandaamac/Coding/ChurchLabrador/adminCreateUser.php): Administration panel for staff account creation.
- [trash.php](file:///Users/zandaamac/Coding/ChurchLabrador/trash.php): Deleted member archive with restore options.

---

## Core Workflows

### 1. Event Lifecycle
- **Creation**: Define Start/End dates and times. Select target ministries via the hierarchical accordion.
- **Recording**: Access the scanner via "Record Attendance". The system automatically filters for ongoing events.
- **Analysis**: Print attendance lists for post-event documentation and ministry reporting.

### 2. QR ID Pipeline
- **Generation**: Unique tokens are no longer public. QR codes are generated based on Member IDs.
- **Printing**: Staff can click the QR in a member's profile to open the ID Print View, designed for manual cutting from bond paper.

### 3. Property Tracking
- **Inventory Ledger**: Stockmen and admins can register items and search them.
- **Borrowing / Returns**: Track items loaned out to members, organizations, or staff with expected return dates.
- **Maintenance**: Mark items in repair or scrap damaged items into the scrapped properties archive.

---

## Setup & Migration

1. **Environment**: PHP 8.2+ with `mysqli` and `mbstring`, and MySQL 8.0+.
2. **Database**: Import the current parish schema from a database backup. Copy `config.php.example` to `config.php` and set your local database credentials.
3. **Dependencies**: Run `composer install` to fetch 2FA and QR components.
4. **Permissions**: Ensure `uploads/` is writable by the web server.

### Sentry error reporting

1. Enable PHP's `curl` extension. The Plesk Git deployment includes the generated `vendor/` and loads Sentry through Composer's autoloader. When building a checkout without `vendor/`, run `composer install --no-dev --optimize-autoloader`.
2. Set `SENTRY_DSN` to this application's PHP project DSN in the PHP worker environment. Set `SENTRY_ENVIRONMENT` to `production`, `staging`, or `local` as appropriate. Optionally set `SENTRY_RELEASE` to the deployed Git SHA.
3. To report handled database connection errors from an existing installation, add `report_application_exception($e);` inside the database connection catch block in its `config.php`, using the caught exception variable. The example config includes this hook.
4. From the application directory, with the same Sentry settings available to PHP CLI, run:

   ```sh
   php -r 'require "vendor/autoload.php"; trigger_error("Sentry setup check", E_USER_WARNING);'
   ```

   Check the project for a PHP warning in the configured environment. The event keeps the exception type and stack frames. Exception messages and arguments are redacted, and request and user collection are disabled.

The SDK samples 100% of request traces in the `local` environment and 10% elsewhere. Traces use the PHP script filename. Handled database and QR rendering failures also emit a structured warning with the exception type.

Leave `SENTRY_DSN` unset to disable reporting. Keep `config.php` out of Git.

---

## Guidelines for AI Developer Agents

If you are an AI assistant or developer agent working on this repository, please review the instructions in [agents.md](file:///Users/zandaamac/Coding/ChurchLabrador/agents.md) and [GEMINI.md](file:///Users/zandaamac/Coding/ChurchLabrador/GEMINI.md) before making code edits.
