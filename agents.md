# AI Developer Agents Guide (agents.md)

Welcome, AI Developer Agent. This document outlines the protocols, database schemas, role-based access controls, visual design systems, and programming conventions you must follow when working on the San Isidro Labrador Parish Profiling System.

Please read this file in conjunction with the project overview in [GEMINI.md](file:///Users/zandaamac/Coding/ChurchLabrador/GEMINI.md), the user experience guidelines in [PRODUCT.md](file:///Users/zandaamac/Coding/ChurchLabrador/PRODUCT.md), and the styling tokens in [DESIGN.md](file:///Users/zandaamac/Coding/ChurchLabrador/DESIGN.md).

---

## Developer Agent Protocol

When executing tasks or proposing edits in this repository:
1. **Locate Code**: Identify the exact files and lines targeted by the task.
2. **Review Specifications**: Ensure you are aligned with the visual constraints in [DESIGN.md](file:///Users/zandaamac/Coding/ChurchLabrador/DESIGN.md) and security rules in [GEMINI.md](file:///Users/zandaamac/Coding/ChurchLabrador/GEMINI.md).
3. **Draft Plan**: Focus edits on specific files. Do not perform wholesale rewrites of multi-thousand-line files.
4. **Audit Logging**: Any feature that adds, edits, or deletes records must record logs using [log_transaction()](file:///Users/zandaamac/Coding/ChurchLabrador/config.php).
5. **Verify**: Use [debugSampleData.php](file:///Users/zandaamac/Coding/ChurchLabrador/debugSampleData.php) to seed and validate data modifications when required.

---

## Deployment Workflow

### Git Remotes
- **production** (default): Plesk git server at `gintongbutil.hfnconsultancy.com`. Pushing to production auto-deploys changes.
- **origin**: GitHub mirror at `github.com/Zandaa1/ChurchLabrador`. Backup and version history.

### Production Rules
- **config.php is NOT in the repository**. It is maintained manually on the production server. Never commit or push config.php.
- Use `config.php.example` as the template for new deployments.
- All code changes deploy automatically on push to production.
- Production does not follow `.gitignore` for config management - config.php is always present on the server.

### Development Rules
- **config.php is in `.gitignore`** and must never be committed.
- Local development uses ServBay with localhost DB credentials.
- `composer.lock` IS tracked for reproducible builds.

### Deployment Checklist
1. Test changes locally with ServBay.
2. Commit and push to production: `git push production main`
3. Verify deployment on the live site.
4. Optionally sync to GitHub: `git push origin main`

---

## User Roles & Role-Based Access Control (RBAC)

The system enforces permissions based on the following roles stored in the database:

- **superadmin**: Full administrative permissions. Access to user management, logs, inventory, and system setup.
- **admin**: Standard administrative permissions. Access to all features except advanced user configuration. Can retroactively update attendance logs.
- **head**: Staff member responsible for event registration, scanning, and member directory editing. Access to closed events is read-only.
- **stockman**: Dedicated property manager. Has CRUD permissions on property inventory but restricted from membership directories.
- **user**: Read-only directory access for browsing and viewing reports. No data entry.

### Role Authorization Logic
Every restricted page must verify the logged-in session role at the beginning of execution, redirecting unauthorized users:
```php
$user_role = $_SESSION['role'] ?? 'user';
if (!in_array($user_role, ['admin', 'superadmin'], true)) {
    header("Location: main.php");
    exit();
}
```

---

## Database SQL Schema

The system uses MySQL 8.0+. The core database structure contains the following tables:

### 1. members Table
Stores the parish membership directory.
- `id` (INT, Primary Key, Auto Increment)
- `qr_token` (VARCHAR 64, Unique): Security token.
- `first_name` (VARCHAR 100, Not Null)
- `last_name` (VARCHAR 100, Not Null)
- `nickname` (VARCHAR 100, Nullable)
- `middle_name` (VARCHAR 100, Nullable)
- `current_address` (TEXT, Nullable)
- `contact_no` (VARCHAR 50, Nullable)
- `sex` (VARCHAR 20, Nullable)
- `email` (VARCHAR 150, Nullable)
- `emergency_contact_person` (VARCHAR 150, Nullable)
- `emergency_contact_no` (VARCHAR 50, Nullable)
- `date_of_birth` (DATE, Nullable)
- `place_of_birth` (VARCHAR 150, Nullable)
- `religion` (VARCHAR 100, Default: 'ROMAN CATHOLIC')
- `served_as_officer` (TINYINT 1, Default: 0)
- `last_position_held` (VARCHAR 150, Nullable)
- `company_name` (VARCHAR 150, Nullable)
- `profession` (VARCHAR 150, Nullable)
- `company_address` (TEXT, Nullable)
- `education_post_grad` (VARCHAR 150, Nullable)
- `education_college` (VARCHAR 150, Nullable)
- `education_highschool` (VARCHAR 150, Nullable)
- `data_privacy_ack` (TINYINT 1, Default: 0)
- `created_at` (TIMESTAMP, Default: Current)
- `is_sample` (TINYINT 1, Default: 0)
- `is_deleted` (TINYINT 1, Default: 0): Used for soft deletes.
- `deleted_at` (DATETIME, Nullable)
- `picture` (VARCHAR 255, Nullable)
- `purok` (VARCHAR 10, Nullable)
- `member_type` (VARCHAR 100, Nullable)
- `position_id` (INT, Nullable)

### 2. organizations Table
Tracks the commissions and ministries.
- `id` (INT, Primary Key, Auto Increment)
- `organization_name` (VARCHAR 150, Not Null)
- `parent_id` (INT, Nullable): References parent Commission.
- `membership_type` (ENUM 'current', 'previous')
- `is_active` (TINYINT 1, Default: 1)
- `created_at` (TIMESTAMP, Default: Current)
- `is_sample` (TINYINT 1, Default: 0)
- `is_deleted` (TINYINT 1, Default: 0)
- `deleted_at` (DATETIME, Nullable)

### 3. member_organizations Table
Resolves membership affiliations and officer positions.
- `id` (INT, Primary Key, Auto Increment)
- `member_id` (INT, Not Null): References members table.
- `membership_type` (ENUM 'current', 'previous')
- `organization_id` (INT, Nullable): References organizations table.
- `year_active` (VARCHAR 20, Nullable)
- `position_held` (VARCHAR 150, Nullable)
- `is_primary` (TINYINT 1, Default: 0)
- `created_at` (TIMESTAMP, Default: Current)
- `year_start` (INT, Nullable)
- `year_end` (INT, Nullable)
- `is_ongoing` (TINYINT 1, Default: 0)
- `previous_org_name` (VARCHAR 150, Nullable)
- `sort_order` (INT, Default: 0)
- `position_id` (INT, Nullable): References officer_positions table.

### 4. officer_positions Table
Specifies titles and rank weights.
- `id` (INT, Primary Key, Auto Increment)
- `name` (VARCHAR 255, Not Null)
- `position_type` (ENUM 'commission', 'ministry', 'both')
- `default_rank` (INT, Default: 10): Rank 1 is primary leader.
- `parent_id` (INT, Nullable): Self-references officer_positions table.
- `created_at` (TIMESTAMP, Default: Current)
- `is_sample` (TINYINT 1, Default: 0)

### 5. events Table
Tracks gathering details.
- `id` (INT, Primary Key, Auto Increment)
- `event_name` (VARCHAR 255, Not Null)
- `event_date` (DATE, Not Null)
- `end_date` (DATE, Nullable)
- `start_time` (TIME, Nullable)
- `end_time` (TIME, Nullable)
- `event_type` (ENUM 'organization', 'commission', 'general')
- `target_organizations` (TEXT, Nullable): Comma-separated list of target organization IDs.
- `location` (VARCHAR 255, Nullable)
- `description` (TEXT, Nullable)
- `status` (ENUM 'active', 'ended', Default: 'active')
- `created_by` (INT, Nullable): References users table.
- `created_at` (TIMESTAMP, Default: Current)
- `is_deleted` (TINYINT 1, Default: 0)
- `is_sample` (TINYINT 1, Default: 0)

### 6. attendance Table
Records check-in data.
- `id` (INT, Primary Key, Auto Increment)
- `event_id` (INT, Not Null): References events table.
- `member_id` (INT, Nullable): References members table.
- `guest_name` (VARCHAR 255, Nullable)
- `guest_contact` (VARCHAR 255, Nullable)
- `guest_address` (TEXT, Nullable)
- `check_in_time` (TIMESTAMP, Default: Current)
- `checked_in_by` (INT, Nullable): References users table.

### 7. inventory_items Table
Tracks church property assets.
- `id` (INT, Primary Key, Auto Increment)
- `item_name` (VARCHAR 255, Not Null)
- `brand` (VARCHAR 100, Nullable)
- `color` (VARCHAR 50, Nullable)
- `item_code` (VARCHAR 50, Unique, Nullable): Internal tag format.
- `serial_number` (VARCHAR 255, Nullable)
- `category` (ENUM 'General', 'AV/IT', 'Liturgical', 'Library', 'Instruments')
- `description` (TEXT, Nullable)
- `condition_status` (ENUM 'Good', 'Fair', 'Needs Repair', 'Damaged')
- `availability_status` (ENUM 'Available', 'Reserved', 'Borrowed', 'In Repair')
- `created_at` (TIMESTAMP, Default: Current)
- `invoice_path` (VARCHAR 255, Nullable)
- `is_archived` (TINYINT 1, Default: 0)
- `archive_reason` (TEXT, Nullable)
- `archived_at` (DATETIME, Nullable)
- `archived_by` (INT, Nullable): References users table.
- `acquisition_type` (ENUM 'Purchased', 'Donated')
- `acquisition_date` (DATE, Nullable)
- `vendor_donor` (VARCHAR 255, Nullable)
- `estimated_value` (DECIMAL 10,2, Default: 0.00)
- `is_sample` (TINYINT 1, Default: 0)

### 8. inventory_logs Table
Tracks item releases, loans, and returns.
- `id` (INT, Primary Key, Auto Increment)
- `item_id` (INT, Not Null): References inventory_items table.
- `borrower_type` (ENUM 'Member', 'Organization', 'Staff')
- `borrower_id` (INT, Nullable)
- `borrowed_date` (DATETIME, Default: Current)
- `expected_return_date` (DATETIME, Nullable)
- `returned_date` (DATETIME, Nullable)
- `released_by` (INT, Nullable): References users table.
- `received_by` (INT, Nullable): References users table.
- `notes` (TEXT, Nullable)
- `location` (VARCHAR 255, Nullable)

### 9. users Table
System administrative log-in credentials.
- `id` (INT, Primary Key, Auto Increment)
- `full_name` (VARCHAR 255, Nullable)
- `username` (VARCHAR 255, Not Null)
- `password` (VARCHAR 255, Not Null): BCrypt hashed string.
- `role` (ENUM 'user', 'head', 'admin', 'superadmin', 'stockman')
- `google_2fa_secret` (VARCHAR 255, Nullable)
- `google_2fa_enabled` (TINYINT 1, Default: 0)
- `data_privacy_acknowledged` (TINYINT 1, Default: 0)

### 10. transaction_logs Table
The audit trail of actions.
- `log_id` (INT, Primary Key, Auto Increment)
- `user_id` (INT, Not Null): References users table.
- `action_type` (VARCHAR 50, Not Null): Create, Update, Delete, Security, Print.
- `module` (VARCHAR 100, Not Null): Target module name.
- `target_id` (INT, Nullable): ID of affected record.
- `description` (TEXT, Nullable): Written description.
- `created_at` (TIMESTAMP, Default: Current)

---

## UI/UX & Styling Tokens

Implement styles in compliance with [DESIGN.md](file:///Users/zandaamac/Coding/ChurchLabrador/DESIGN.md):

### 1. Colors
- **Primary Accent**: Indigo (`#4f46e5`).
- **Success Operations**: Green (`#198754`).
- **Destructive/Warnings**: Red (`#dc3545`).
- **Secondary Actions**: Gray (`#6c757d`).
- **Neutral Background**: White (`#ffffff`).
- **Subtle Containers**: Off-White (`#f8f9fa`).
- **Body Text**: Dark (`#212529`).

### 2. Design Rules
- **The One Voice Rule**: The primary Indigo accent must not exceed 10% of any screen layout. The rest of the layout must remain neutral.
- **The Flat-by-Default Rule**: Buttons and cards must have flat shadows at rest (using `shadow-sm` or basic borders). Add transitions to show shadows (`shadow` or `shadow-lg`) only on hover or focus.
- **Corner Style**: Cards use generous corner rounding of 1rem (`rounded-4`). Primary buttons are pill-shaped (`rounded-pill`).
- **No Em-Dashes**: Do not use the em-dash character (`—`) in text or descriptions. Use simple hyphens or other clear punctuation.
- **No Emojis**: Do not use emojis in UI layouts or user-facing text. Rely strictly on Bootstrap Icons.
- **Dark Mode Support**: Ensure all colors, backgrounds, and text styling are fully compatible with dark mode.

---

## Security & Architectural Guidelines

### 1. SQL Injection Prevention
Always use parameter-bound prepared statements:
```php
$stmt = $conn->prepare("SELECT * FROM members WHERE id = ?");
$stmt->bind_param("i", $member_id);
$stmt->execute();
$result = $stmt->get_result();
```

### 2. CSRF Mitigation
Include a token in POST forms:
```php
<?= csrf_input() ?>
```
Validate the token on the post handler target:
```php
if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    die("Invalid CSRF token.");
}
```

### 3. Transaction Logging
Use [log_transaction()](file:///Users/zandaamac/Coding/ChurchLabrador/config.php) on every database modification:
```php
log_transaction($conn, $_SESSION['user_id'], 'UPDATE', 'members', $member_id, "Updated profile fields");
```

### 4. Data Privacy Notice Resets
Ensure that when a user logs in via [index.php](file:///Users/zandaamac/Coding/ChurchLabrador/index.php), the `data_privacy_acknowledged` status is reset to `0` in both database and session variables:
```php
$_SESSION['data_privacy_acknowledged'] = 0;
```
This forces [sidebar.php](file:///Users/zandaamac/Coding/ChurchLabrador/sidebar.php) to trigger the consent notice modal on the new session.

### 5. Print Layout Fields Mirroring
When updating member fields in [memberForm.php](file:///Users/zandaamac/Coding/ChurchLabrador/memberForm.php), also update [printForm.php](file:///Users/zandaamac/Coding/ChurchLabrador/printForm.php) and [blankForm.php](file:///Users/zandaamac/Coding/ChurchLabrador/blankForm.php) to maintain consistent field synchronization.

---

## File Map Quick Reference

- [config.php](file:///Users/zandaamac/Coding/ChurchLabrador/config.php): Core configuration, CSRF validations, and logging hooks.
- [sidebar.php](file:///Users/zandaamac/Coding/ChurchLabrador/sidebar.php): Shell navigation, active session verification, and privacy modal.
- [index.php](file:///Users/zandaamac/Coding/ChurchLabrador/index.php) / [logout.php](file:///Users/zandaamac/Coding/ChurchLabrador/logout.php): Session initialization and termination.
- [members.php](file:///Users/zandaamac/Coding/ChurchLabrador/members.php) / [memberForm.php](file:///Users/zandaamac/Coding/ChurchLabrador/memberForm.php): Directories, profile editing.
- [events.php](file:///Users/zandaamac/Coding/ChurchLabrador/events.php) / [attendance_scan.php](file:///Users/zandaamac/Coding/ChurchLabrador/attendance_scan.php): Gathering creation and check-in scanner.
- [officers.php](file:///Users/zandaamac/Coding/ChurchLabrador/officers.php) / [admin_positions.php](file:///Users/zandaamac/Coding/ChurchLabrador/admin_positions.php): Leadership hierarchies.
- [inventory.php](file:///Users/zandaamac/Coding/ChurchLabrador/inventory.php) / [scrapped_properties.php](file:///Users/zandaamac/Coding/ChurchLabrador/scrapped_properties.php): Assets directory and scrapping log.
