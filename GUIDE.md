# Atok MDRRM System — Operation Guide

How the website works in practice: who can do what, each module's workflow, and the rules the system enforces. For developer practices and setup, see `README.md`.

## 1. Roles and sign-in

| Role | Who | What they can do |
|------|-----|------------------|
| Staff | MDRRM office personnel (BDRRMC, barangay officials, response personnel all use this role) | Everything: registry, incident review and response, evacuation, inventory, distribution, announcements, reports, archive |
| Resident | Community members with a staff-created account | Submit incident reports, track their own reports, view published announcements |

Sign-in rules:

- Every sign-in is throttled: five failed attempts for the same email and client within 15 minutes blocks further tries.
- Staff create and manage resident accounts separately in `resident-accounts.php`; accounts are not required to be linked to a household member. The system generates a temporary password shown exactly once; the resident must change it at first sign-in.
- Staff accounts are created and deactivated in `accounts.php`. Deactivating an account immediately ends its sessions (session versioning).
- All state-changing actions are POST requests checked against a session CSRF token. Session cookies are HTTP-only, SameSite=Lax, and Secure over HTTPS.

## 2. Household and resident registry

Households organize members, evacuation check-ins, and relief distributions. Resident accounts are independent and are not linked to household records.

- On phones, the household registry uses cards with one clear **Open household** action; the wider table remains available on desktop. Bulk archive selection remains available in either layout.
- Fixed barangay list: Abiang, Caliking, Cattubo, Naguey, Paoay, Pasdong, Poblacion, Topdac.
- Registry status (`registry_reason`): Monitored, Affected, Monitored and affected. Only Affected and Monitored and affected households can receive relief distributions and count in affected-household reports.
- Vulnerability classification: Not assessed, No additional need identified, Additional assistance needed.
- Each household has emergency contact details, hazard notes, an optional map pin, and one household representative.
- Household members are simple current records; there is no active/inactive member flag. Choose one current member as the household representative.
- Resident sign-in accounts are independent of household membership and are managed separately.
- Use **Resident accounts** in staff navigation to register an account, issue its one-time temporary password, reset access, or deactivate/reactivate sign-in. Verify identity before issuing credentials or restoring access.

Rules the system enforces:

- Archive household members individually before archiving their household; an empty household can be archived directly.
- A member with an active evacuation stay must be checked out before archiving or permanent deletion. Archiving a representative clears that assignment.
- Permanently deleting archived households or members removes the current registry record and preserves historical label records for incidents, distributions, stays, and accounts. Deleting a member only unlinks any legacy enrollment; it does not delete the resident login account.
- Restoring an archived household puts its pin back on the community map immediately.

## 3. Disaster incident reporting

- Incident types: Flooding, Fire, Landslide, Road obstruction, Other emergency.
- Residents report through the public-facing form; staff can also file reports. Reports may include one image (maximum 2 MiB, validated as a real image).
- A report records barangay, location description, optional map pin, reporter contact, and source.
- Report references use the format `ATOK-IR-YEAR-0001`.
- The staff navbar opens all incident reports; use the status filter or the dashboard's pending queue to narrow the list. The **View** action opens the complete report, map, and response history in the shared modal. Use **Review report** to open response actions.

## 4. Emergency response management

Status flow: **Pending → Verified → Responding → Resolved** (or **Rejected**).

- Pending reports are reviewed on the incident page: Verify and assign, Verify only, or Reject.
- Assignment picks from active teams that are not already assigned to that report; a team stays listed on the report even after its assignment is cancelled.
- While responding, staff record progress updates, complete the assignment, or cancel it (cancel can be resumed).
- Every assignment on a report must be Completed before the report can be resolved.
- Each action is written to the response history with the acting staff member and timestamp.
- Only Resolved reports can be archived; archiving removes the response history and team links.

## 5. Evacuation center management

- Centers are registered per barangay with a person capacity, status (Open or Closed), and optional map pin.
- Occupancy is monitored live: per-center progress bars on the dashboard and the reports section.
- Check-in supports registered households (select household, then members staying) and walk-ins (people not in the registry). Check-outs record departure.
- In household check-in, choosing a household immediately loads its members; select the people who arrived and confirm once. There is no separate Show members step.
- Tabs per center: Check in household, Check in walk-in, Currently staying, Completed stays (history).
- **Manage stays** opens the center's full working page, including its tabs and check-in/check-out controls, in the shared modal.
- Rules:
  - A center must be **Closed** and have **no remaining occupants** before it can be archived.
  - The community map shows only Open centers; a restored center reappears on the map once it is set back to Open.
  - Centers with stay history must be retained (they can be archived, not deleted).

## 6. Relief goods inventory

- Goods are free-form records with a name, unit (packs, bottles, blankets, ...), current balance, and minimum stock.
- Stock changes are always recorded as movements (Stock-in or Stock-out) with a date, quantity, reason, and the staff member who recorded them. The current balance is derived and kept in sync transactionally.
- The first positive stock entry is recorded as the opening balance movement.
- Goods at or below minimum stock are flagged; the inventory page has a "needing attention" filter, and the receipts and dashboard reflect deductions.
- Rules:
  - Goods with remaining stock cannot be archived or deleted.
  - Stock movements that support a distribution receipt cannot be deleted; keep them archived instead.

## 7. Relief distribution

- Distributions can only be recorded for households classified as Affected or Monitored and affected.
- A receipt records: the household, the actual receiver (a household member or another name), the goods and quantities issued, and the barangay at issue.
- Stock is deducted inside the same database transaction that saves the receipt; insufficient stock aborts the whole save.
- Receipt references use the format `ATOK-RD-0001` and are printable as a PDF.
- Distribution history is searchable by receipt reference, receiver, household, barangay, and date, and can be printed as a PDF.
- Receipts have no distribution point field; the reports group distribution activity by barangay at issue.
- The distribution form offers one searchable household picker, limited to eligible affected households, rather than a separate find field and dropdown.

## 8. Emergency announcements

- Categories: Disaster advisory, Evacuation instructions, Emergency announcement, Preparedness reminder.
- Lifecycle: Draft → Published → Withdrawn. Drafts can be edited; publishing stamps the publish time.
- Publishing and withdrawing use revision checks so two staff members cannot overwrite each other's change.
- Only Published, non-archived announcements are shown to residents (latest one on the sign-in page).

## 9. Staff dashboard and disaster reports

Dashboard tabs: Overview, Disaster Reports, Weather — all filtered by the selected barangay.

- Staff navigation shows destinations as direct links instead of dropdown groups; on phones, use **Show menu** to reveal the links. The oldest pending reports remain the first dashboard task, with common staff tasks available as shortcuts. Less frequently used report summaries can be expanded when needed.
- Overview: pending/under-response incident counters, people staying in centers, affected households, incidents by type, oldest pending reports, open centers with occupancy bars, relief distribution activity for the last 7 days, and the PAGASA weather summary.
- Disaster Reports (`dashboard/reports.php`): period-filtered summary with affected household classifications, evacuation occupancy and arrivals, incidents, distribution activity by location, and goods distributed. Everything is exportable as a PDF with signature blocks.
- Print features: household registry list (respects current filters), a single household's info with its members, distribution receipts and history, and evacuation reports.

## 10. Community map

- Layers: incidents (Verified, Responding, Resolved), Open evacuation centers, and — staff only — households. Residents never receive household data.
- Archived records never appear on the map; restoring a record brings its pin back (centers also need to be Open again).
- Close pins are clustered into numbered markers; the legend explains the icons. Barangay filter narrows every layer.
- The map and form location pickers suggest Atok places while typing, using Photon search backed by OpenStreetMap data.
- Map zoom can continue to level 22; above CARTO's working native tile zoom of 18, Leaflet scales the last native tiles instead of requesting zoom levels that the configured key/provider rejects. These extra-zoom tiles may look softer. Selecting a search suggestion moves the map to and marks that location; **Clear search** removes the search pin, and on form pickers also clears the selected coordinates.
- The community map and form pickers use CARTO Voyager tiles when a CARTO Basemaps API key is configured. Without a key, the map shows an explicit setup message rather than making requests to an unconfigured tile provider. Public barangay and landmark labels are drawn as an overlay; their positions are approximate, so verify them before operational use. The map is online-only; offline tile downloads are not enabled.
- Map tiles use normal browser HTTP caching according to provider response headers. This can reduce repeat tile downloads, but browser storage and expiry are not guaranteed and do not make the map reliably offline. Place lookup and live record updates still require a connection. Configure a hostname-restricted local CARTO key in ignored `config.local.php`; never commit it.
- The incident form keeps the written location visible and puts optional map-based pin placement inside a collapsed **Choose a point on the map** section.
- Searchable lists update as the user types. **Clear search** removes the query while keeping other filters; Search and Enter remain available.

## 11. Archived records

One combined page (`archived.php`) for every record type: households, household members, response teams, evacuation centers, relief goods, stock movements, distributions, announcements, and incident reports.

- Two views: **Archived** (restore, delete) and **Current** (archive).
- Filter by record type and search by name; batch select with checkbox actions.
- Records listed under Current exclude things that cannot be archived yet (for example, household members with a current evacuation stay).
- Archive safeguards per type are enforced server-side and reported inline:
  - Household: all members must be archived first.
  - Household members: no current evacuation stay; archiving clears representative assignment.
  - Evacuation center: Closed and empty.
  - Response team: inactive with no open incident.
  - Incident: Resolved only.
  - Relief goods and stock ledger entries: balance zero / keep archived.
- Permanent delete is a separate confirm action and is blocked when operational history depends on the record.
- Archived members must be permanently deleted before their archived household can be permanently deleted. Delete archived members first, then the household; historical label rows remain to preserve records.

## 12. Weather

- The dashboard and weather tab read the official PAGASA Northern Luzon regional forecast and advisories, including its published day/night ranges and issue time. This is regional guidance, not an Atok-specific station observation.
- The official page is fetched server-side with cURL and cached in the session for up to five minutes. Expired or unverified forecasts are not shown; when PAGASA is unreachable or its bulletin cannot be parsed, the page directs staff to the official source instead of substituting a broad national forecast.
- Weather-by-location estimates are provided separately by Open-Meteo and are labeled with that source; they are not PAGASA observations or official warnings.

## 13. Quick data reference

- Database: `atok_mdrrm_rebuild` (see `database/website.sql` for the full schema and demo data).
- Main tables: `households`, `household_members`, `household_representatives`, `resident_enrollments`, `accounts`, `incidents`, `incident_assignments`, `response_actions`, `response_teams`, `evacuation_centers`, `evacuation_stays`, `evacuation_walkins`, `relief_goods`, `stock_movements`, `relief_distributions`, `distribution_items`, `announcements`, `login_attempts`.
- Deletion is preferred over nothing, but history wins: when a record feeds receipts, stays, or assignments, archive it instead of deleting.
