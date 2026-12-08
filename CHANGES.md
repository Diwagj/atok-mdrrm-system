# Update 5: button alignment, mobile sizing, scroll snapping

No database changes. Copy these files over the previous update:
`assets/css/app.css`, `assets/js/nav.js`, `includes/header.php`, `includes/footer.php`, `map/picker.php`

## Button fixes
- **Cause of the off-centre button.** A spacing rule from the last update (`.btn + .btn { margin-left }`) also hit buttons inside grids, so the second button of a pair was pushed sideways (and, on phones, downward). It is removed. Side-by-side buttons now sit in a wrapping row with an even gap and no margins, so they cannot be pushed off-centre.
- **Map picker (the screenshots).** The three map buttons (Use my current location, Show all Atok, Clear pin) are now one evenly spaced row of equal-size buttons above the address field and the map, so the two columns line up. "Location" is a bold heading like the others.
- **Text wraps inside the button.** Small buttons no longer refuse to wrap, and words are only broken as a last resort.
- **Uniform on phones.** Every button is full width with the same height, text size and padding. Buttons stacked in one group are exactly the same size, even when one label wraps to two lines.
- **Tables.** A table that does not fit its box (any screen, any text size) turns each row into a labelled card, so Edit, Deactivate and similar buttons are never hidden off the right edge.

## Scroll snapping
- The Contact section (footer) is the snap point. Scrolling is smooth, and stopping near the Contact section glides the rest of the way. On public pages a "Contact" link in the top bar jumps there.
- The long section above is not a snap point, so no content is skipped or cut off.
- Snapping turns on only when the Contact section fits on screen and the page is long enough to scroll. It stays off for short pages, short landscape screens, extra-large text that makes the section too tall, and for anyone whose device is set to reduced motion. It re-checks when the window or text size changes.
- To exclude a page, add `data-no-snap` to its `<body>`.

## Tested
- Button audit: every button on 22 pages (and 7 sample-data pages) at desktop, tablet, phone, small phone and phone with extra-large text. It checks text overflow, buttons outside their container or the screen, rows that are not level or not equal height, stacked buttons with different widths or heights, words split mid-word, and sideways scrolling. The audit reproduced the original bug when the old rule was put back, and now finds nothing.
- Snapping: real browser, 42 page/size combinations. Never on when it would clip.
- Everything from earlier updates still passes (82 permission checks, notification and role tests, live search, pop-up forms, phone menu).
- Not tested: the evacuation add form, relief distribution, archived records and staff dashboard against a real database (they need MySQL); they were checked through sample-data previews instead.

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
