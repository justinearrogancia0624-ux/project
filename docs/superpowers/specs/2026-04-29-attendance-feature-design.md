# Attendance Feature Design

## 1. Background & Purpose
The church requires a professional, easy-to-use system for tracking attendance at various gatherings. The primary goal is to speed up check-ins using QR codes while maintaining flexibility for guests and manual lookups.

## 2. Success Criteria
*   Admins/Staff can create and manage specific Events.
*   Check-in is fast via QR code scanning.
*   Guests (non-members) can be recorded with minimal friction.
*   Data integrity is preserved by locking "Ended" events.

## 3. Architecture & Data Model

### Tables
*   `events`:
    *   `id` (INT, PK, AI)
    *   `event_name` (VARCHAR)
    *   `event_date` (DATE)
    *   `location` (VARCHAR)
    *   `description` (TEXT)
    *   `status` (ENUM: 'active', 'ended')
    *   `created_by` (INT, FK to users.id)
    *   `created_at` (TIMESTAMP)
*   `attendance`:
    *   `id` (INT, PK, AI)
    *   `event_id` (INT, FK to events.id)
    *   `member_id` (INT, NULLable, FK to members.id)
    *   `guest_name` (VARCHAR, NULLable)
    *   `guest_contact` (VARCHAR, NULLable)
    *   `check_in_time` (TIMESTAMP)
    *   `checked_in_by` (INT, FK to users.id)

## 4. UI/UX Design

### Sidebar Integration
*   New "Attendance" module with sub-items: "Manage Events" and "Scan Attendance".
*   Always implement `sidebar.php` for consistency.

### Scanner Page (`attendance_scan.php`)
*   **Scan Tab:** Real-time camera preview for QR scanning.
*   **Manual Tab:** Search bar for registered members.
*   **Guest Tab:** Simple form (Name, Contact).
*   **Dynamic Feedback:** Modals for "Check-in Successful" or "Already Checked In".

### Member Profiles
*   Display a printable QR code on `memberForm.php`, `printForm.php`, and `blankForm.php`.
*   The QR code will contain the `member_id` as a string.

## 5. Security & Roles
*   `head` (Staff): Can create/edit active events and perform check-ins. Access to ended events is read-only.
*   `admin`/`superadmin`: Full control, including retroactive attendance logs on ended events.

## 6. Implementation Strategy (High Level)
1.  **SQL Migration:** Create new tables.
2.  **QR Integration:** Add `html5-qrcode` (JS) and a QR rendering library.
3.  **Module Development:** Build `events.php` and `attendance_scan.php`.
4.  **AJAX Logic:** Implement `ajax_attendance.php` for seamless check-ins.
