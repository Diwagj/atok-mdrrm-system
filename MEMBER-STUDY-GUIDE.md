# Member study guide · Atok MDRRM System

Use this alongside the speaking script. Study your section and the sections immediately before and after it. When answering “how does that work?”, point to the screen, name the source record, explain the rule, and show its visible effect. The file names below refer to the [website on main](https://github.com/macJil/atok-mdrrm-system/tree/main). They are for rehearsal; you can answer the questions without projecting code.

## 1 · Staff dashboard, sign-in and staff accounts

**Follow the data.** The sign-in form posts the email and password to `login.php`. PHP looks up the account in `accounts` and uses `password_verify()` with the stored hash. The session identifies the signed-in account on later requests. `includes/session.php` provides `requireLogin()` and `requireRole()`; a protected staff page checks permission even when someone types its URL. `accounts.php` handles creating and editing staff, status changes and temporary passwords.

**Design and rules.** The staff overview in `dashboard/staff.php` separates work requiring attention from totals. The pending preview reads pending incidents, applies the barangay selection and sorts by report time, then ID, with a five-row limit. The center preview favors occupied centers. Neither preview is a complete register.

- **Why do I see five rows if the count is eight?** The count answers “how many?”; the preview answers “which should I review first?” Open the linked list for the remainder.
- **Does the system check Gmail?** No. The email identifies a local MySQL account. The password is checked by PHP. The shared classroom credential is for rehearsal.
- **Why does a resident need another browser window?** Ordinary tabs usually share the same session cookie. A private window lets the team show two roles at once.

**Practice proof:** Sign in, follow a dashboard count to its list, then finish the demo by finding the initial account and logging out.

## 2 · Household registry and resident enrollment

**Follow the data.** `households/form.php` handles household information. `households/member.php` maintains people and representative selection. `households/enroll.php` creates a resident account and links it to the verified member. The tables are `households`, `household_members`, `household_representatives`, `accounts` and `resident_enrollments`. The address and emergency contact describe the household; an account belongs to one person.

**Design and rules.** Staff use representative, barangay and address to recognize a household. Related records store its internal ID. A representative must belong to the household. The registry reason records why staff are tracking the household; vulnerability is a separate manual assessment. Use **Affected** for the walkthrough so the household is eligible for relief.

- **Why can two people have the same name?** Their member IDs distinguish them. A name alone is insufficient to identify a person.
- **Does registering a household create logins for everyone?** No. Staff add members first and explicitly enroll an identified resident. The issued temporary password must be changed on first sign-in.
- **Does changing representative move earlier stays or distributions?** No. Those records link to the person or household ID. The representative is a separate relationship.

**Practice proof:** Add Mira and Leo, select Mira as representative, then show the saved household before enrolling her.

## 3 · Incident reporting and resident dashboard

**Follow the data.** `dashboard/resident.php` shows the signed-in resident’s information. `incidents/add.php` starts from the authenticated account, prefills the contact fields and saves the submitted details to `incidents`. An optional image goes in `incident_images`. Staff can encode phone or walk-in intake. `incidents/index.php` provides the list; `incidents/access.php` and `incidents/image.php` are relevant to access checks.

**Design and rules.** A written landmark remains useful when a map cannot load. The incident reference lets staff find the exact submission. A pending status means the office has received it. Photos must be JPEG, PNG or WebP, up to 2 MiB. The server checks the actual file; the browser’s file chooser only guides selection.

- **If Mira changes her callback number, does ownership change?** No. Contact details are incident-specific. Ownership uses the authenticated account ID.
- **Where is the photo stored?** This rebuild stores its image bytes and MIME type in MySQL, linked to the incident. An authorized request retrieves it.
- **Why can Mira see a report missing from the community map?** My reports checks ownership. The map separately checks status and coordinates.

**Practice proof:** Save a report, open it using its reference, and distinguish the callback number, owner and current status.

## 4 · Emergency response

**Follow the data.** `response_teams.php` maintains the team catalog. `incidents/view.php` handles review and response updates. `incident_assignments` connects teams to incidents. `response_actions` stores dated actions and remarks. The incident’s overall status appears on the same record the resident already owns.

**Design and rules.** Verify only when staff have checked a report but have no team to dispatch. Verify and assign when a team is available. Reject when staff decide the report should not proceed. The update reads assignment statuses: an Assigned team means Responding; with no assigned team, cancellation leaves a decision for staff; completing all assignments resolves the report.

- **Why not put a team name directly in the incident?** One incident can need several teams. Each assignment needs its own progress.
- **Why keep remarks when there is already a status?** “Resolved” describes the outcome. A dated action says what staff actually did.
- **When will Mira see the change?** On refresh, her private detail page reads the updated incident. Staff do not have to send a second report.

**Practice proof:** Read the same incident reference before assignment and after completion. Show both the latest status and its dated explanation.

## 5 · Evacuation management

**Follow the data.** `evacuation/index.php` maintains centers. `evacuation/view.php` handles arrivals and departures. `evacuation_centers` stores capacity in people; `evacuation_stays` records individual stays. A stay points to a registered member or a walk-in identity from `evacuation_walkins`. A missing checkout time means the person is still staying.

**Design and rules.** Selecting a household brings up its active members. Staff uncheck anyone absent. The server locks the center row with `SELECT ... FOR UPDATE`, verifies available space and member eligibility, then saves the arrivals together in a transaction.

- **Can two operators claim the last place?** The second request must wait for the center lock and recheck occupancy. A form displayed earlier cannot reserve space.
- **Why does checkout keep the stay row?** The departure timestamp ends occupancy while retaining evidence of the arrival.
- **What if a returning walk-in arrives?** Find the existing person and record a new stay. This separates the person’s identity from each visit.

**Practice proof:** Five places, two arrivals, one checkout. Point to the two stay entries and explain the resulting one staying and four remaining.

## 6 · Municipal relief inventory

**Follow the data.** `relief_inventory/index.php` maintains goods, units, minimum stock and balances in `relief_goods`. Opening stock and subsequent adjustments produce entries in `stock_movements`. `relief_inventory/movements.php` displays movement history, including quantity, direction and staff attribution.

**Design and rules.** The stockroom serves the municipality. The unit selector reduces spelling variations; the catalog checks common singular and plural names. Out of stock means zero. Low stock means a positive balance at or below an enabled minimum. A movement explains how a balance changed; the balance answers what staff can issue now.

- **Why record opening stock as a movement?** Otherwise staff could see 18 bottles on hand without a transaction explaining their arrival.
- **Why avoid one total for all goods?** A pack and a bottle measure different things. Show a separate quantity and unit for each good.
- **If Water is deleted and added again, do old receipts point to the new entry?** No. The new good gets a new ID. History labels preserve the earlier item and unit.

**Practice proof:** Add 18 packs and 18 bottles. Locate each opening movement and leave both balances intact for distribution.

## 7 · Relief distribution and receipts

**Follow the data.** In `relief_distribution.php`, staff select the household, enter a receiver and submit quantities. `relief_distributions` stores the receipt header; `distribution_items` stores its individual goods. The same transaction updates stock and records movements. Receipt history uses saved identities and history labels to keep older transactions readable.

**Design and rules.** A household must be active and registered as Affected or Monitored and affected. A monitored-only household can be visible but unavailable for issue. The receiver can differ from the representative. Before committing, the server locks the selected goods and checks quantities against available balances.

- **Which barangay does the distribution report use?** The barangay recorded at issue. That preserves the area attributed to that transaction.
- **If packs are available but bottles are short, what happens?** The transaction rolls back. No partial receipt or one-sided deduction should remain.
- **Should staff record stock-out again?** No. Distribution already records the issue; entering it again would double-count the goods.

**Practice proof:** Issue two of each to Leo. Read the receiver and both lines from the receipt, then confirm 16 of each remain.

## 8 · Announcements, community map and weather

**Follow the data.** `announcement.php` handles staff edits and publication. `dashboard/announcements.php` shows resident notices. `index.php` selects the latest published, non-archived announcement for the login page. `map/index.php` builds role-specific marker data; Leaflet draws the markers. `includes/weather.php` and `dashboard/weather.php` handle the external PAGASA information.

**Design and rules.** Drafts allow staff to prepare a message. Publishing can also expose the latest notice before sign-in, so use public-safe text. For community incidents, visibility requires coordinates, an eligible status (Verified, Responding or Resolved), and a non-archived record. The staff household layer is private. Weather describes the regional forecast area covering Atok.

- **Does a missing marker mean a missing report?** No. Check its status, archive state, coordinates and the selected filter. The record can still exist in its authorized list.
- **Is a map pin a hazard classification?** No. It shows a recorded location. Staff record household assessments separately.
- **What if PAGASA cannot be reached?** Explain the unavailable state and official links. Do not interpret missing weather data as clear weather.

**Practice proof:** Compare staff draft, resident notices and login page before and after publishing. Identify a marker by type, then name the weather source.

## 9 · Disaster reports, PDF and archive

**Follow the data.** `dashboard/reports.php` calculates summaries; `reportDateRange()` applies dates to the relevant activity field. SQL `COUNT` counts records, `GROUP BY` separates categories, and `SUM` adds quantities. Active households supply current affected-household figures. Stays supply arrivals and current occupancy. Incident history labels support statistics; distribution items and saved distribution labels support relief totals. `includes/report_pdf.php` builds the PDF. `archived.php` handles archive actions.

**Design and rules.** State the unit and time basis before reading a total. “Arrivals during the selected period” counts check-ins dated in that period. “Currently staying” counts open stays now. A household’s current affected classification likewise describes its present registry state. Generated PDFs present the selected report in a dedicated layout, with office sign-off on the proposed format still pending.

- **Why does changing the date leave some figures unchanged?** A date filters activity, whereas current figures describe today’s state. Compare period arrivals to check-in timestamps, not to current occupancy.
- **Can one receipt count as two distributions because it has two goods?** No. Count the receipt header once, and sum each good’s quantity from its lines.
- **What is the difference between archive and permanent deletion?** Archive removes an eligible record from active use and allows restoration. Confirmed permanent deletion removes the archived original; historical labels preserve facts needed by linked records.

**Practice proof:** Read one affected household, one flooding report, two arrivals, one currently staying and two units of each good issued. Open the PDF with the same filters and explain each figure by naming the presenter who generated it.
