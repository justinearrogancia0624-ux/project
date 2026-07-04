# Changelog - San Isidro Labrador Parish Information System

All notable updates and improvements to the system are documented here.

## [2026-05-01]

### Added
- **Officers Management:** Launched a new dashboard to track and manage leaders across all Commissions and Ministries. This includes organization-wide statistics and easy viewing of leadership hierarchies.
- **Enhanced Printing Suite:** 
    - **Leadership Directories:** Professional, legal-size layouts for printing lists of officers.
    - **Attendance Reports:** Standardized event reports featuring official church branding and "Certified Correct" signature sections for formal documentation.
- **Event Context for Encoders:** When recording attendance, staff can now view exactly which groups (Ministries/Commissions) are expected for that specific gathering via a new information window.
- **Advanced Audit Tracking:** Administrators can now filter the system logs by specific staff members, making it easier to review activity history for individual accounts.
- **Offline Reliability:** The attendance scanning system has been upgraded to work reliably in areas with low or no internet connectivity by storing necessary tools directly on the server.

### Changed
- **Improved Event Searching:** Re-engineered the "Ongoing," "Upcoming," and "Ended" filters to ensure 100% accuracy and faster performance, even as the number of parish records grows.
- **Standardized Visual Design:** Transitioned the system to a permanent, professional light theme to ensure a consistent and readable experience that matches the Parish's official branding.
- **Enhanced Reliability Testing:** Updated the system's internal testing tools to simulate high-volume scenarios (500+ members), ensuring the software remains fast during major parish-wide events.
- **Seamless Navigation:** Improved the way lists and search results work; your active filters and search terms will now stay active as you move between different pages of results.

### Fixed
- **System Stability:** Resolved several underlying issues that caused intermittent display errors on the organizations and scanning pages.
- **Security & Access Control:** Refined the audit logs to ensure that sensitive administrator activity remains protected and visible only to authorized personnel.
- **Visual Accuracy:** Fixed an issue where system information was sometimes displayed incorrectly in the header of the Events page.
- **Scanner Consistency:** Improved the QR code scanner to prevent it from failing when the system is under heavy use or when network speeds are slow.
