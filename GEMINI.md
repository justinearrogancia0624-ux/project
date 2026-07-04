# San Isidro Labrador Parish Profiling System (GEMINI.md)

## Project Overview
A professional, high-fidelity PHP/MySQL monolithic application for the **San Isidro Labrador Parish Church - Malinta, Valenzuela City**. It manages church membership, attendance via QR codes, events, leadership hierarchies (officers), and property inventory.

### Core Technologies
- **Backend:** PHP 8.1+ (LAMP stack)
- **Database:** MySQL 8.0+
- **Frontend:** Bootstrap 5, Bootstrap Icons, HTML5-QRCode (for scanning)
- **Dependencies (Composer):**
  - `robthree/twofactorauth`: TOTP-based 2FA.
  - `chillerlan/php-qrcode`: QR code generation.

### Key Modules
- **Membership:** Directory with filtering, profile editing, and ID card printing.
- **Attendance & Events:** Lifecycle management (Upcoming/Ongoing/Ended) with QR scanning and guest check-ins.
- **Officers:** Hierarchical leadership tracking across Commissions and Ministries.
- **Property Management:** Inventory tracking and scrapped property logging.
- **Administration:** RBAC, User Management, and detailed Transaction Logs (Audit Trail).

## Building and Running
### Prerequisites
- PHP 8.1 or higher.
- MySQL 8.0 or higher.
- Composer.

### Setup Steps
1. **Install Dependencies:**
   ```bash
   composer install
   ```
2. **Database Configuration:**
   - Create a database (e.g., `churchwebdb`).
   - Import the latest SQL export from `context/` (e.g., `churchwebdb_export_latest.sql`).
   - Update credentials in `config.php`. Note: The system detects `localhost` vs. production environments automatically.
3. **Web Server:**
   - Point your document root to the project directory.
   - Ensure the `uploads/` directory is writable by the web server.

### Running Tests
- No automated testing framework (like PHPUnit) is currently integrated.
- Manual validation is performed via the `debugSampleData.php` script (when `DEBUG_SAMPLE_DATA_ENABLED` is true in `config.php`).

## Development Conventions
### Security & Integrity
- **CSRF Protection:** Every POST request must include a CSRF token using `csrf_input()` and be validated with `csrf_validate()`.
- **RBAC:** Roles include `superadmin`, `admin`, `head`, `user`, and `stockman`. Permissions are checked using `in_array($user_role, [...])`.
- **Audit Logging:** All significant actions (Create, Update, Delete, Security, Print) must be logged using `log_transaction($conn, $user_id, $action, $module, $target_id, $description)`.
- **Password Hashing:** Use `password_hash()` (BCrypt). Legacy plain-text passwords are rehashed upon successful login.

### Code Style & Patterns
- **Database:** Use `mysqli` with prepared statements (`$stmt = $conn->prepare(...)`) for all user-supplied data to prevent SQL injection.
- **UI:** Leverage Bootstrap 5 components and modals. Avoid native JS `alert()` or `confirm()` in favor of the global `showSystemNotice()` modal.
- **AJAX:** Use the `ajax_*.php` files for asynchronous operations (e.g., check-ins, searches). These return JSON responses.
- **Timezone:** Consistently use `Asia/Manila` (set globally in `config.php`).

### Architecture Note
- The system uses a "soft delete" pattern for members and organizations (`is_deleted = 1`).
- Event status is calculated dynamically based on server time (`end_date` and `end_time`).
- Do not use em-dashes
- Always use icons instead of emojis
- Do not use Javascript Pop-ups, use modals.
- Your target user is a Church, everything should be easy to use and understand but should always be proffesional.
- Always follow the design language of Bootstrap and implement 'sidebar.php' when it is supposed to be shown.
- If you must, use Chrome Dev Tools MCP.
- Always make sure that Dark Mode Colors are proper when creating or editing pages.
- When user is asking for a request in 'printForm.php' or 'blankForm.php', make sure that they have the same fields that can be added in 'memberForm.php' except for thedata privacy and signatures.


