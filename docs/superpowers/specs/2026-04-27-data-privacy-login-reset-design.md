# Design Doc: Persistent Data Privacy Acknowledgment on Login

## Objective
Ensure that the Data Privacy Notice modal is shown to every user every time they log in, regardless of how their previous session ended.

## Current Behavior
- A user acknowledges the data privacy notice once.
- The `data_privacy_acknowledged` field in the `users` table is set to `1`.
- `sidebar.php` checks this field and only shows the modal if it is `0`.
- Once set to `1`, the modal is never shown again for that user.

## Proposed Changes

### 1. Reset Acknowledgment on Login
Modify `index.php` to reset the `data_privacy_acknowledged` status to `0` during the login process.

- **Location:** `index.php`
- **Action:** After successful password verification (and 2FA if enabled), execute a SQL `UPDATE` to set `data_privacy_acknowledged = 0` for the logging-in user, and explicitly set `$_SESSION['data_privacy_acknowledged'] = 0`.
- **Reasoning:** By resetting the status at the point of entry, we guarantee that the `sidebar.php` (which handles the UI) will see a `0` value and trigger the modal for the new session.

### 2. UI Logic in Sidebar
The existing logic in `sidebar.php` already handles showing the modal when `data_privacy_acknowledged == 0`. No major changes are needed here, but we should ensure the session variable is properly synchronized with the database.

- **Location:** `sidebar.php`
- **Logic:** 
  1. Check if `$_SESSION['data_privacy_acknowledged']` is set.
  2. If not set, fetch from database.
  3. If value is `0`, set `$show_privacy_modal = true`.

### 3. Acknowledgment (AJAX)
The existing `ajax_data_privacy.php` already sets the value back to `1` when the user clicks "Acknowledge". This remains unchanged.

## Success Criteria
- [ ] User logs in -> Modal appears.
- [ ] User acknowledges modal -> Modal disappears, status saved as `1`.
- [ ] User logs out (or closes browser) and logs back in -> Modal appears again.
- [ ] User logs in from a different device -> Modal appears.

## Constraints & Considerations
- **Performance:** Adds one simple `UPDATE` query to the login flow.
- **User Experience:** The notice is mandatory; users cannot proceed to interact with the sidebar/main content until acknowledged.
- **Security:** CSRF protection is already in place for the login form.
