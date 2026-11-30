# Atok MDRRM System

WEBSYS1 rebuild for the Municipal Disaster Risk Reduction and Management Office of Atok, Benguet. The eight modules cover households, incidents, response, evacuation, relief inventory, distribution, announcements and disaster summaries.

## Course foundation

Use grouped folders for multi-page workflows and root-level pages for standalone modules, with PHP sessions for named staff and resident accounts and one PDO/MySQL connection using prepared statements. Use ordinary forms, four-space indentation and simple classes where they clarify an operation. Keep map selection, weather and report exports separate from core CRUD.

Each page handles its own request with ordinary PHP and PDO. Bootstrap CSS provides the visual layout. The PHP pages use no application framework, MVC router, or Composer install step. Leaflet and FPDF are included directly for maps and PDF reports.

## Implementation practices

- Validate submitted data in PHP even when a form also uses HTML validation. Restrict choices such as roles, statuses, and barangays to known values.
- Bind user-provided SQL values with PDO prepared statements. Only build query fragments from fixed, application-defined choices; keep result limits numeric.
- Escape dynamic values with the shared `h()` helper when rendering HTML. Do not copy the older lab examples that place submitted values directly in SQL or page output.
- Use the shared session and role checks for protected pages. Every POST is checked against the session CSRF token; passwords use PHP's password hashing and verification functions.
- Deploy operational installations over HTTPS. Session cookies are HTTP-only, use SameSite=Lax, and are marked Secure when the request uses HTTPS.
- Use transactions when one action changes related records or balances. Reuse shared search, pagination and mobile-number helpers; keep page-specific work procedural. Add a class only when it represents a useful responsibility, not just to wrap a single query.
- Keep state-changing actions on POST, show clear validation or save errors, and retain operational history when records are deactivated or corrected.

## Interface

Use a text municipal masthead, square-cornered controls, plain HTML tables and responsive CSS grids, one shared stylesheet and small scripts for interactive maps. Use approved office branding when available.

## Local setup

1. Place the folder in htdocs and start Apache and MySQL.
2. Create the ignored `config.local.php` for your machine and set `$host`, `$port`, `$database`, `$username`, `$password` and `$baseUrl`. It overrides the safe defaults in `config.php`; do not commit local credentials. For example:
   ```php
   <?php
   $host = '127.0.0.1';
   $port = 8889;
   $database = 'atok_mdrrm_rebuild';
   $username = 'root';
   $password = 'your-local-mysql-password';
   $baseUrl = '/atok-mdrrm-system';
   ```
3. On a fresh local MySQL installation, import the single SQL file `database/website.sql` in phpMyAdmin. It creates `atok_mdrrm_rebuild`, all application tables, and one demo staff account.
4. The demo login is `demo.staff@atok.example.org` with password `AtokDemo-Local!2026`. It can sign in without a forced password change. This shared account and synthetic dataset are for local testing only; never use them in an operational deployment. This system has staff and resident roles, not a separate admin role.
5. Typical MySQL ports are 3306 on XAMPP and 8889 on MAMP. Set `$baseUrl` to the project folder with a leading slash. Use PHP 8.2+ with PDO MySQL, mbstring, fileinfo and iconv.
6. Open the project in your browser (for standard MAMP, http://localhost:8888/atok-mdrrm-system/). The presentation, timed speaker notes, code walkthrough and acceptance record are in [submission](submission/). The staff dashboard shows a concise PAGASA weather summary and links to a dedicated Weather page with the regional forecast covering Atok, Benguet, and the Northern Luzon rainfall advisory fetched from official pages. The forecast is regional, not a town-specific measurement; content depends on PAGASA’s availability and page format. Residents can print or download a PDF of their own incident report; staff can print incident reports and filtered disaster summaries. Use the PDF viewer’s printer control or save the PDF.

The optional database/presentation-records.sql file contains fictional households, incidents, evacuation centers, teams, inventory, distributions and announcements. All synthetic records are marked `TEST ONLY`; map coordinates are illustrative and are not surveyed locations. Pending incidents and closed centers remain hidden by the map's normal visibility rules. Import the file only once into a fresh database. It is not a migration or upgrade script for an existing database.

The sign-in page includes MDRRMO contact information, the emergency contacts transcribed from the supplied Atok hotline poster, privacy guidance, and public announcements. Confirm hotline numbers with the relevant offices before operational use. The sign-in form posts to `login.php`, which verifies the saved password hash, renews the session ID and redirects by role. Shared session checks read the current account on each request. Password resets and status changes invalidate earlier sessions. The staff management page locks staff records during changes so at least one staff account remains active.

## Database scope

This repository intentionally provides a staff-only SQL import and optional presentation records for a local test installation. It includes a shared demo credential and synthetic data, so it must not be used for operational deployment. The SQL import is for a fresh database only; it does not upgrade an existing installation.

## Staff archive and relief receipts

Every active staff account can open **Registry & admin → Archived records**. The page lists every archived record type together, newest archive first, with a record type filter, search and the Archived/Current tabs; most module lists also let staff tick rows and **Archive selected** with one JavaScript confirmation. Teams must be inactive and have no unresolved or rejected-linked incidents outstanding; a team with an active incident cannot be set inactive. Centers must be closed and empty and goods must have zero stock. Archived records leave current lists and selectors. Announcements can be archived while published or still a draft; residents stop seeing them immediately. Incident reports can be archived only when resolved, and archiving a report removes its response history logs and clears its community map marker until the report is restored. Response logs and completed stays are never listed or archived here; they stay attached to their incident or center.

Choose **Archived records** to restore an entry or confirm permanent deletion. Only unused archived records can be permanently deleted. The stock movement and distribution history lists keep a staff-only Print history PDF action. Staff can open **Relief → Relief distribution**, select a receipt in history and choose **Print receipt PDF**.

For an existing database from the preceding version, select the application database and run `database/archive-master-records.sql` once. Fresh installations already include these fields.

## Household registry

Staff open Households to search by member name, barangay or written address. Add a household, add its members, then select an active member as representative. To replace the representative, select another member in the same household. Enrollment verifies residency and issues one resident login per member; hand over the temporary password privately. Temporary passwords are short, exclude easily confused characters, are shown once, and require a password change at first sign-in. Do not print or share them publicly. The sign-in page has no navigation bar.

To update a resident's login email or manage sign-in access, open the household and choose Manage member. From there, staff can explicitly restore an inactive resident account or issue a password reset after verifying the resident's identity. These are separate actions. A reset shows a temporary password once, signs out existing sessions, and requires a new password at next sign-in. Staff cannot retrieve an existing password. The **Staff accounts** page is for staff accounts only.

## Incident reporting

Enrollment can now record the resident’s own mobile number. Older accounts can enter a contact number when reporting. Report-specific changes stay with the report. Staff use phone or walk-in intake. Each report receives a reference and a submission timestamp.

The optional image is validated using PHP fileinfo and image metadata. One JPEG, PNG or WebP of up to 2 MiB is stored privately in MySQL with its incident in one transaction. The report, image and print-format page share the same staff/owner permission check. Set upload_max_filesize to at least 2M and post_max_size above that limit.

## Emergency response

Staff open Response teams on the dashboard to register a team, then review a pending incident on its detail page. Verify and assign dispatches the selected team immediately. Progress, cancellation, resumption and completion appear in dated staff history. Residents see the overall status when they refresh. Previously assigned teams can be deactivated after outstanding work ends; a team linked to an incident that is not yet resolved or rejected must stay available, and only an inactive team can be archived. Staff print or download an incident report from the Print action in the reports list; the PDF includes the report's response history. Reports can be ticked and archived in one batch. The incident detail page shows a small map beside the location details with a pin at the reported coordinates.

## Evacuation management

From the staff dashboard open Evacuation centers, add a center and select Manage stays. Household arrivals are saved as one transaction; checkout ends an individual stay. Search returning walk-ins by name before registering a new person. New walk-ins may have an optional location pin selected on the map; it is retained on the staff-only walk-in record and is not published on the community map. Occupancy is the number of stays without a checkout time. Closed centers accept no arrivals. Staff print a center from the Print action in the list; the PDF includes the center's full stay history. Archiving happens only from Archived records, and only once the center is closed and everyone has checked out. A center with no current occupants can be permanently deleted from Archived records, removing its past stays.

## Municipal relief inventory

Open Relief inventory from the staff dashboard. When adding a good, enter its opening quantity; a positive opening balance is recorded as a stock-in movement in the same transaction. Use Record or find a stock movement for later deliveries and issues. For a balance adjustment, edit the good and record the quantity and reason. Archive hides a movement from the working log and its list PDF. The original remains in the ledger, and distribution-linked stock-outs cannot be reversed through inventory because they are part of a receipt. The encoder comes from the signed-in staff account. Zero stock displays Out of stock; a positive balance at or below the minimum displays Low stock.

## Page organization

Keep request handling, prepared SQL and the form for a task together. The household form handles both creation and editing, with its validation and SQL above the fields. Share incident ownership checks because details, images, and report copies need identical permissions. Keep multi-page workflows grouped by module; standalone modules use root-level page names such as `accounts.php`, `announcement.php`, `response_teams.php`, `relief_distribution.php`. Creation, editing and confirmation screens open only when requested. All modules use the same session checks, header and footer.

## Household relief distribution

Open Relief distribution, find an affected household, choose or type the actual receiver, then add a row for each good and quantity. One POST saves the distribution, receipt lines and municipal stock movements together. History opens the receipt for each issue.

## Announcements

From the staff dashboard choose Manage announcements. Save a draft or publish a notice to residents. The latest published announcement appears below sign-in. Withdrawing it reveals the next most recent published notice, if one exists. Staff can tick announcements and archive the selection, whether published or draft, and restore them later from the archived list.

## Dashboards, disaster summaries and maps

New distributions record the receiving household directly. Existing records keep their written locations and start without pins. Household details now include deletion confirmation. Incident details also serve their print copy; image access is a separate binary response. The map legend uses compact text codes and wraps for narrow screens; Show all mapped locations fits the current pins without replacing Show all Atok.

The staff dashboard has Overview and Disaster Reports tabs. Overview links the current incident and household counts to the selected barangay. Inventory covers the whole municipality. Disaster Reports shows four totals, expandable breakdowns and a filtered office PDF. Household classification and occupancy are current; incident counts, arrivals and distributions use the selected dates.

Account deactivation is confirmed and preserves the account and its references. Announcements are withdrawn rather than deleted. Marking an enrolled household member inactive also deactivates the linked sign-in account while retaining household, evacuation-stay and distribution history; reactivating a member does not restore account access. Incident and summary PDFs use black-and-white office styling with blank signature fields; they do not imply approval or invent signatories.

The shared picker supports written-only locations and optional pin selection. The bundled approximate outline comes from the previous project's Atok extract (license in assets/data). Confirm it with the municipality before operational use. Current location requires localhost or HTTPS and browser permission. Map tiles use an external service. Address lookup is opt-in: coordinates are sent to Photon only after the user selects “Suggest address from selected pin”; a written address works without lookup. The community map includes located verified/responding/resolved incidents, open centers and active distribution points. Household pins are staff-only.

For existing installations, apply `database/archive-history-entries.sql` once. Archiving does not change operational totals.

Sign-in takes email and password together. To archive a household member, first clear any representative assignment and mark the member inactive. Restore or permanently delete the archived entry from Archived records. Deleting an enrolled member requires confirming removal of their account. Referenced records remain protected. Existing databases need `database/archive-household-members.sql` once.

Staff can select current rows on the module list and choose **Archive selected**. The page keeps its filters and shows the result. **Archived records** also supports batch archive, restore and confirmed permanent deletion across record types. All changes in a selection succeed or roll back together. Response logs and completed stays stay attached to their incident or center and are never archived or deleted separately; stock movements and distribution receipts remain protected because they support balances or reported totals.

[Step-by-step staff-only website test](TEST-WALKTHROUGH.md)

### Permanent archive removal

Archive from each module. The Archived records page shows only archived entries. After staff confirm permanent deletion, unused records are deleted. Linked records and stock-ledger entries are permanently removed from the archive and cannot be restored, while their historical labels, receipts and physical stock balances are preserved. Existing installations should run `database/remove-archive-entries.sql` once.

### Upgrade an existing archive-enabled database

Back up the database and pause website writes. In the selected database, import `database/reuse-deleted-goods.sql` if `relief_goods.catalog_slot` is missing, then import `database/physical-good-deletion.sql` and `database/physical-record-deletion.sql` once in that order. A fresh installation needs only `database/website.sql`. History references keep separate labels so deleting an archived original releases its name while past receipts retain the original item and quantity.
