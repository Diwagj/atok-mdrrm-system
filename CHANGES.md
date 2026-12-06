# Atok MDRRM System, update 4: roles, notifications, team members, UI fixes

## Install, in this order
1. **Back up the database** (phpMyAdmin > Export) and your project folder.
2. **Run `migrations/001_roles_teams_notifications.sql`** (phpMyAdmin > SQL). It adds the new roles, `team_members`, `notifications` and `audit_log` tables, and turns the **earliest staff account into the System Administrator**. Check afterwards: `SELECT id, full_name, email, role FROM accounts;`
3. Copy every file in this folder over your project, keeping the same paths.
4. Delete the old `assets/css/site.css`, `enhance.css` and `ui.css` (`app.css` replaces them).
5. Sign in as the administrator, open **Accounts**, and set up everyone's role.

If you copy the PHP files before step 2, sign-in will fail (the database does not know the new roles yet).

## Roles (all rules live in `includes/permissions.php`)
| Role | Can do |
|---|---|
| System Administrator | Everything, including Accounts and the Activity log |
| MDRRMO Staff | Daily operations: incidents (record, verify, assign), households, evacuation, relief, teams, announcements, archive |
| Emergency Response Personnel | See incidents; record progress or complete work **only for their own team**; view (read-only) evacuation, relief goods, teams, reports |
| BDRRMC / Barangay Official | View-only: incidents, evacuation, relief, reports, map, announcements |
| Community Resident | Report incidents and follow their own; read announcements; map |

A staff account can also be given **response duties** (checkbox on the account) so it can join a response team.
Read and write are separate permissions (`relief.view` vs `relief.manage`). Read-only roles never see edit buttons, and the server refuses the request anyway if someone posts it directly.

## New and changed
- **Notifications** (bell + pop-up): new report, status changes, assignment, resolved. Each role gets wording that fits it: the assigned team gets "Assigned to you", staff and administrators get the full detail and who did it, the resident gets plain language. The person who made a change is not notified about it. Read state is saved on the server.
- **Team members**: add and remove members on each team; only active Responder accounts and staff accounts with response duties can be added. Members are removed automatically if they lose eligibility.
- **Accounts page**: pick a role, change roles, response-duties checkbox. Safeguards: cannot change your own role, cannot deactivate yourself, keeps at least one active administrator, signs the person out when their role changes, tells them.
- **Activity log** (`activity.php`, administrators only): who did what and when.
- **UI fixes**: neighbouring dashboard cards are equal height; buttons have gaps when side by side and when stacked on phones; footer is one centered row separated by middle dots (stacked on phones).
- Dashboard tabs, the report summary link and the post-login redirect now work for every role.

## What was tested
- 82 scenario checks running the real PHP files against a real database (SQLite stand-in): the full permission matrix, 13 refused-by-the-server cases, team eligibility, who is notified for each event, the responder-only-own-team rule, and every account safeguard.
- Real Chromium against the real PHP: bell, unread count, read state surviving a reload, toast pop-up, role-specific menus, team and Accounts pages; no sideways scrolling at 320 to 768px.
- Equal-height dashboard cards measured: both 438px.

## Not tested
- **MySQL itself.** Tests used SQLite; the SQL is standard, but please run the migration and click through each role on your own server before the demo.
- The relief, evacuation and household pages against real data (guards and read-only behaviour are tested; the data screens are your original code).
