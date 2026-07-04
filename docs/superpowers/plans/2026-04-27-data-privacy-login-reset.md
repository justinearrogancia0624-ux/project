# Persistent Data Privacy Acknowledgment Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ensure the Data Privacy Notice modal is shown on every login by resetting the acknowledgment status during the login process.

**Architecture:** Reset `data_privacy_acknowledged` to `0` in the database and session during the login phase in `index.php`. `sidebar.php` will then detect this `0` value and trigger the modal.

**Tech Stack:** PHP, MySQL (mysqli), Bootstrap 5

---

### Task 1: Reset Acknowledgment in index.php

**Files:**
- Modify: `index.php`

- [ ] **Step 1: Identify login success block and add reset query**

Modify `index.php` around line 55 (after password verification and before 2FA check or normal login).

```php
                // Reset Data Privacy Acknowledgment for the new session
                $reset_stmt = $conn->prepare("UPDATE users SET data_privacy_acknowledged = 0 WHERE id = ?");
                $reset_stmt->bind_param("i", $row['id']);
                $reset_stmt->execute();
                
                // Set session variable to 0 immediately to ensure sidebar detects it
                $_SESSION['data_privacy_acknowledged'] = 0;
```

- [ ] **Step 2: Commit changes**

```bash
git add index.php
git commit -m "feat(auth): reset data privacy acknowledgment on login"
```

### Task 2: Verify Sidebar Logic and Integration

**Files:**
- Modify: `sidebar.php`

- [ ] **Step 1: Ensure session state is handled correctly**

Verify `sidebar.php` (around line 9) correctly prioritizes the database or session. We've set the session to `0` in `index.php`, so `sidebar.php` should naturally pick it up.

```php
// Check for Data Privacy Acknowledgment
$show_privacy_modal = false;
if (isset($_SESSION['user_id'])) {
    if (!isset($_SESSION['data_privacy_acknowledged'])) {
        // ... fetching from DB ...
    }
    
    if ($_SESSION['data_privacy_acknowledged'] == 0) {
        $show_privacy_modal = true;
    }
}
```
(No code change needed if logic is already correct, but verify and add a log if helpful).

- [ ] **Step 2: Commit verification**

```bash
git add sidebar.php
git commit -m "test(privacy): verify sidebar detection of reset status"
```

### Task 3: Manual Verification Flow

- [ ] **Step 1: Perform full login flow**
1. Open `index.php`.
2. Log in with a valid account.
3. Verify `data_privacy_acknowledged` modal appears on `main.php`.
4. Click "Acknowledge & Continue".
5. Verify modal disappears.
6. Refresh the page; verify modal does NOT reappear.
7. Log out.
8. Log back in; verify modal APPEARS again.

- [ ] **Step 2: Check database state**
Run SQL: `SELECT data_privacy_acknowledged FROM users WHERE username = 'your_username';`
Verify it is `0` immediately after login and `1` after acknowledgment.
