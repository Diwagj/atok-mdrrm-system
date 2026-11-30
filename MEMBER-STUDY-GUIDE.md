# Member study guide · Atok MDRRM System

Use this alongside the speaking script. Study your section and the sections immediately before and after it. When answering “how does that work?”, point to the screen, name the source record, explain the rule, and show its visible effect. The file names below refer to the [website on main](https://github.com/macJil/atok-mdrrm-system/tree/main). They are for rehearsal; you can answer the questions without projecting code.

## 1 · Staff dashboard, sign-in and staff accounts

**Follow the data.** The sign-in form posts the email and password to `login.php`. PHP looks up the account in `accounts` and uses `password_verify()` with the stored hash. The session identifies the signed-in account on later requests. `includes/session.php` provides `requireLogin()` and `requireRole()`; a protected staff page checks permission even when someone types its URL. `accounts.php` handles creating and editing staff, status changes and temporary passwords.

**Design and rules.** The staff overview in `dashboard/staff.php` separates work requiring attention from totals. The pending preview reads pending incidents, applies the barangay selection and sorts by report time, then ID, with a five-row limit. The center preview favors occupied centers. Neither preview is a complete register.

- **Why do I see five rows if the count is eight?** The count answers “how many?”; the preview answers “which should I review first?” Open the linked list for the remainder.
- **Does the system check Gmail?** No. The email identifies a local MySQL account. The password is checked by PHP. The shared classroom credential is for rehearsal.
- **Why does a resident need another browser window?** Ordinary tabs usually share the same session cookie. A private window lets the team show two roles at once.

**Hands-on demo (staff window).**
1. Before signing in, point out where a resident would see a published notice. On a fresh install there is none.
2. Sign in with the classroom staff account. Open the pending preview and then the full incident list. Both should be empty. Tell the audience to watch this queue after Member 3 submits.
3. Hand the staff window to Member 2. At the end of the demonstration return to Staff accounts, search for the initial email, identify its status and log out. Avoid issuing a new password during the live run.

**If asked how a session stays authorized:** The session carries the account identity. On a protected request, PHP checks the current account record, including active status, first-login flag and session version. That is why hiding a staff navigation link alone would be insufficient. The dashboard reads operational records again when loaded; it does not rely on the count from the previous presenter’s screen.

**Practice proof:** Sign in, follow a dashboard count to its list, then finish the demo by finding the initial account and logging out.

## 2 · Household registry and resident enrollment

**Follow the data.** `households/form.php` handles household information. `households/member.php` maintains people and representative selection. `households/enroll.php` creates a resident account and links it to the verified member. The tables are `households`, `household_members`, `household_representatives`, `accounts` and `resident_enrollments`. The address and emergency contact describe the household; an account belongs to one person.

**Design and rules.** Staff use representative, barangay and address to recognize a household. Related records store its internal ID. A representative must belong to the household. The registry reason records why staff are tracking the household; vulnerability is a separate manual assessment. Use **Affected** for the walkthrough so the household is eligible for relief.

- **Why can two people have the same name?** Their member IDs distinguish them. A name alone is insufficient to identify a person.
- **Does registering a household create logins for everyone?** No. Staff add members first and explicitly enroll an identified resident. The issued temporary password must be changed on first sign-in.
- **Does changing representative move earlier stays or distributions?** No. Those records link to the person or household ID. The representative is a separate relationship.

**Hands-on demo (staff window).**
1. Open Households → add a household. Enter Paoay, “Practice Lane near Sayangan,” a fictional emergency contact and mobile number, and select Affected. Choose a vulnerability assessment supported by the exercise.
2. Save and reopen the household. Add Mira Ramos and Leo Ramos as separate active members. Select Mira as representative. Show both names so the audience sees where evacuation will get its checklist.
3. Open enrollment for Mira, enter the practice email and mobile number, confirm identity and residency, and save. Give Member 3 the temporary password privately. Leave Leo without an account.

**Explain the distinction:** Leo can be included in an evacuation stay and receive relief even though he cannot sign in. Membership identifies a person in a household. Enrollment adds credentials for someone who needs website access. If the household is disabled in the distribution selector later, check its registry reason before adding a duplicate.

**Practice proof:** Add Mira and Leo, select Mira as representative, then show the saved household before enrolling her.

## 3 · Incident reporting and resident dashboard

**Follow the data.** `dashboard/resident.php` shows the signed-in resident’s information. `incidents/add.php` starts from the authenticated account, prefills the contact fields and saves the submitted details to `incidents`. An optional image goes in `incident_images`. Staff can encode phone or walk-in intake. `incidents/index.php` provides the list; `incidents/access.php` and `incidents/image.php` are relevant to access checks.

**Design and rules.** A written landmark remains useful when a map cannot load. The incident reference lets staff find the exact submission. A pending status means the office has received it. Photos must be JPEG, PNG or WebP, up to 2 MiB. The server checks the actual file; the browser’s file chooser only guides selection.

- **If Mira changes her callback number, does ownership change?** No. Contact details are incident-specific. Ownership uses the authenticated account ID.
- **Where is the photo stored?** This rebuild stores its image bytes and MIME type in MySQL, linked to the incident. An authorized request retrieves it.
- **Why can Mira see a report missing from the community map?** My reports checks ownership. The map separately checks status and coordinates.

**Hands-on demo (resident window).**
1. Sign in as Mira, change the temporary password and open Report an incident. Identify the prefilled contact name and number before typing anything.
2. Select Flooding and Paoay. Enter the exercise landmark and description, select a valid point inside the approximate boundary, and optionally attach the prepared training image. If tiles or address lookup fail, keep the written landmark.
3. Submit once. Read the reference and Pending status from My reports. Hand only the reference to Member 4, keeping Mira signed in to see the status changes.

**Where the different location values come from:** GPS comes from the browser after permission; a clicked point comes from the map. The picker is configured to use Photon for a requested reverse address lookup. Staff or residents can correct the written description. The boundary check uses the project’s Atok GeoJSON file. Neither the address provider nor the map creates an incident: PHP saves the form. The report and optional image inserts are wrapped in one transaction.

**Practice proof:** Save a report, open it using its reference, and distinguish the callback number, owner and current status.

## 4 · Emergency response

**Follow the data.** `response_teams.php` maintains the team catalog. `incidents/view.php` handles review and response updates. `incident_assignments` connects teams to incidents. `response_actions` stores dated actions and remarks. The incident’s overall status appears on the same record the resident already owns.

**Design and rules.** Verify only when staff have checked a report but have no team to dispatch. Verify and assign when a team is available. Reject when staff decide the report should not proceed. The update reads assignment statuses: an Assigned team means Responding; with no assigned team, cancellation leaves a decision for staff; completing all assignments resolves the report.

- **Why not put a team name directly in the incident?** One incident can need several teams. Each assignment needs its own progress.
- **Why keep remarks when there is already a status?** “Resolved” describes the outcome. A dated action says what staff actually did.
- **When will Mira see the change?** On refresh, her private detail page reads the updated incident. Staff do not have to send a second report.

**Hands-on demo (two windows).**
1. In staff, create an active Practice Response Team. Search Incident reports using Mira’s reference and read the submitted location and description before taking action.
2. Select the team and verify and assign. Point to its assignment on the staff page. Ask Member 3 to refresh the resident detail: the same reference should now say Responding.
3. Record “Road inspected; exercise completed” and complete the assignment. Show the resulting action entry, then refresh Mira’s screen again for Resolved.

**Explain three distinct records:** The team catalog identifies who can be dispatched. The assignment records which team is responsible for this incident. The action entry records what staff did and when. Renaming a team or typing a remark is different from completing the assignment. In rehearsal only, try multiple teams: completing one while another remains assigned should keep the incident Responding.

**Practice proof:** Read the same incident reference before assignment and after completion. Show both the latest status and its dated explanation.

## 5 · Evacuation management

**Follow the data.** `evacuation/index.php` maintains centers. `evacuation/view.php` handles arrivals and departures. `evacuation_centers` stores capacity in people; `evacuation_stays` records individual stays. A stay points to a registered member or a walk-in identity from `evacuation_walkins`. A missing checkout time means the person is still staying.

**Design and rules.** Selecting a household brings up its active members. Staff uncheck anyone absent. The server locks the center row with `SELECT ... FOR UPDATE`, verifies available space and member eligibility, then saves the arrivals together in a transaction.

- **Can two operators claim the last place?** The second request must wait for the center lock and recheck occupancy. A form displayed earlier cannot reserve space.
- **Why does checkout keep the stay row?** The departure timestamp ends occupancy while retaining evidence of the arrival.
- **What if a returning walk-in arrives?** Find the existing person and record a new stay. This separates the person’s identity from each visit.

**Hands-on demo (staff window).**
1. Create Practice Hall in Paoay, enter its address, set capacity to five people, and leave it open. Open the center detail and read the starting occupancy.
2. Select the Ramos household. Confirm that Mira and Leo are both arriving and submit. Read the list of two occupants and the three remaining places.
3. Check out Leo alone. Return to the dashboard or refresh the center and point to one staying. In history point to both arrivals and Leo’s departure. For separate rehearsal, select the walk-in flow, search before registering, and inspect the new stay.

**If asked where capacity comes from:** Five is the staff-entered center limit. Two and then one are counts of stays with no checkout time. Remaining places is the difference. Household size is never a substitute for actual attendance. To practice a failed group request, create a separate one-place training center and attempt two eligible arrivals; verify that neither person was added.

**Practice proof:** Five places, two arrivals, one checkout. Point to the two stay entries and explain the resulting one staying and four remaining.

## 6 · Municipal relief inventory

**Follow the data.** `relief_inventory/index.php` maintains goods, units, minimum stock and balances in `relief_goods`. Opening stock and subsequent adjustments produce entries in `stock_movements`. `relief_inventory/movements.php` displays movement history, including quantity, direction and staff attribution.

**Design and rules.** The stockroom serves the municipality. The unit selector reduces spelling variations; the catalog checks common singular and plural names. Out of stock means zero. Low stock means a positive balance at or below an enabled minimum. A movement explains how a balance changed; the balance answers what staff can issue now.

- **Why record opening stock as a movement?** Otherwise staff could see 18 bottles on hand without a transaction explaining their arrival.
- **Why avoid one total for all goods?** A pack and a bottle measure different things. Show a separate quantity and unit for each good.
- **If Water is deleted and added again, do old receipts point to the new entry?** No. The new good gets a new ID. History labels preserve the earlier item and unit.

**Hands-on demo (staff window).**
1. Open municipal inventory and add Food pack, unit pack, opening quantity 18 and minimum 3. Repeat for Water, unit bottle, with the same figures.
2. Open relief history and find each opening entry. Read its good, direction and quantity. Return to inventory and hand Member 7 the two balances.
3. After distribution, refresh inventory and find the issue history. Compare the two new balances against the receipt before describing the result.

**Separate threshold rehearsal:** Use a spare practice good with opening stock 4 and minimum 3. Issue one: 3 should show low stock. Issue the other three: zero should show out of stock. Try issuing one more and verify that the balance and movement history do not change. This distinguishes a warning that helps staff plan from a validation rule that stops an impossible issue.

**Practice proof:** Add 18 packs and 18 bottles. Locate each opening movement and leave both balances intact for distribution.

## 7 · Relief distribution and receipts

**Follow the data.** In `relief_distribution.php`, staff select the household, enter a receiver and submit quantities. `relief_distributions` stores the receipt header; `distribution_items` stores its individual goods. The same transaction updates stock and records movements. Receipt history uses saved identities and history labels to keep older transactions readable.

**Design and rules.** A household must be active and registered as Affected or Monitored and affected. A monitored-only household can be visible but unavailable for issue. The receiver can differ from the representative. Before committing, the server locks the selected goods and checks quantities against available balances.

- **Which barangay does the distribution report use?** The barangay recorded at issue. That preserves the area attributed to that transaction.
- **If packs are available but bottles are short, what happens?** The transaction rolls back. No partial receipt or one-sided deduction should remain.
- **Should staff record stock-out again?** No. Distribution already records the issue; entering it again would double-count the goods.

**Hands-on demo (staff window).**
1. Open Relief distribution and choose the Paoay household represented by Mira. Identify Leo as the actual receiver. Explain why the name at collection can differ from the one used to find the household.
2. Add Food pack, quantity 2, then Water, quantity 2. Read both lines before saving once. Open the receipt and point out the receiver, quantities and units.
3. Go back to inventory and verify both balances are 16. Show how one receipt explains two stock deductions.

**Separate rollback rehearsal:** Starting at 16 each, request one pack and 17 bottles in a single distribution. After the error, reopen inventory and distribution history. Expect 16 and 16 with no new receipt. This is observable evidence of an atomic transaction: the available first line was not issued before the second line failed.

**Practice proof:** Issue two of each to Leo. Read the receiver and both lines from the receipt, then confirm 16 of each remain.

## 8 · Announcements, community map and weather

**Follow the data.** `announcement.php` handles staff edits and publication. `dashboard/announcements.php` shows resident notices. `index.php` selects the latest published, non-archived announcement for the login page. `map/index.php` builds role-specific marker data; Leaflet draws the markers. `includes/weather.php` and `dashboard/weather.php` handle the external PAGASA information.

**Design and rules.** Drafts allow staff to prepare a message. Publishing can also expose the latest notice before sign-in, so use public-safe text. For community incidents, visibility requires coordinates, an eligible status (Verified, Responding or Resolved), and a non-archived record. The staff household layer is private. Weather describes the regional forecast area covering Atok.

- **Does a missing marker mean a missing report?** No. Check its status, archive state, coordinates and the selected filter. The record can still exist in its authorized list.
- **Is a map pin a hazard classification?** No. It shows a recorded location. Staff record household assessments separately.
- **What if PAGASA cannot be reached?** Explain the unavailable state and official links. Do not interpret missing weather data as clear weather.

**Hands-on demo (start in staff; keep the resident window available).**
1. Create “Practice Hall exercise update” as a draft. Refresh resident notices, then publish from staff and refresh again. The notice should appear only after publication. The signed-out login page reads the latest eligible published notice.
2. Open the community map as Mira. Locate the exercise flooding point by type and barangay. Explain that the report and coordinates came from Member 3, and Member 4’s review made it eligible. Household markers are restricted to staff.
3. Return to the **staff** dashboard → View full forecast and advisory. Read the forecast area and the displayed issue time if available. Identify one condition, its cause and a possible impact. Then point to the separately sourced Northern Luzon rainfall advisory. Use the official links if either section is unavailable.

**Weather data journey — what to say when asked “Where did you get that?”**
- **Publisher:** PAGASA prepares the weather information. The PHP server retrieves two published HTML pages over HTTPS: the [national weather page](https://bagong.pagasa.dost.gov.ph/weather) for the forecast and the [Northern Luzon regional page](https://bagong.pagasa.dost.gov.ph/regional-forecast/nlprsd) for the advisory. The system does not collect rain-gauge or phone sensor readings.
- **Retrieval:** In `includes/weather.php`, `fetchPagasa()` uses PHP’s cURL extension. It allows three seconds to connect and six seconds total per request, and expects a successful HTTP 200 response containing HTML. This integration reads public pages rather than calling a JSON forecast API.
- **Extraction:** `DOMDocument` reads the HTML as a document tree. `DOMXPath` locates the “Forecast Weather Conditions” table. PHP takes the first four-cell row whose area mentions Benguet, Cordillera Administrative Region or CAR, then extracts condition, cause and impacts. It separately looks for the national issue label. On the regional page it reads the element identified as `rainfalls`, cleans the markup and preserves readable line breaks.
- **Display and timing:** `dashboard/weather.php` displays the extracted text and official links. Successful source HTML is cached separately for each page in the PHP session for 900 seconds. A refresh inside that window can reuse the copy; a later page request can fetch again. The cache retrieval time is an application detail. The displayed issuance text comes from PAGASA. There is no guarantee of a new bulletin every 15 minutes.
- **Limits and fallback:** A barangay filter does not turn this into a barangay forecast. The first matching row represents a published regional forecast area. If cURL/DOM is missing, the request fails, or PAGASA changes the table layout, the corresponding section can be unavailable while the other still works. Missing advisory text is not evidence of safe conditions.

**Short oral answer:** “PAGASA issues the bulletin. Our PHP server fetches its public pages using cURL, finds the relevant regional text with DOM and XPath, and displays that text with source links. We do not calculate our own forecast.”

**Practice proof:** Compare staff draft, resident notices and login page before and after publishing. Identify a marker by type, then name the weather source.

## 9 · Disaster reports, PDF and archive

**Follow the data.** `dashboard/reports.php` calculates summaries; `reportDateRange()` applies dates to the relevant activity field. SQL `COUNT` counts records, `GROUP BY` separates categories, and `SUM` adds quantities. Active households supply current affected-household figures. Stays supply arrivals and current occupancy. Incident history labels support statistics; distribution items and saved distribution labels support relief totals. `includes/report_pdf.php` builds the PDF. `archived.php` handles archive actions.

**Design and rules.** State the unit and time basis before reading a total. “Arrivals during the selected period” counts check-ins dated in that period. “Currently staying” counts open stays now. A household’s current affected classification likewise describes its present registry state. Generated PDFs present the selected report in a dedicated layout, with office sign-off on the proposed format still pending.

- **Why does changing the date leave some figures unchanged?** A date filters activity, whereas current figures describe today’s state. Compare period arrivals to check-in timestamps, not to current occupancy.
- **Can one receipt count as two distributions because it has two goods?** No. Count the receipt header once, and sum each good’s quantity from its lines.
- **What is the difference between archive and permanent deletion?** Archive removes an eligible record from active use and allows restoration. Confirmed permanent deletion removes the archived original; historical labels preserve facts needed by linked records.

**Hands-on demo (staff window).**
1. Open Disaster reports. Select Paoay and the date on which the exercise records were entered. Read the filter labels before reading any figures.
2. Trace the results aloud: one affected household from registration, one flooding incident from Mira, two arrivals but one current occupant from Practice Hall, and one receipt containing two packs and two bottles.
3. Generate the summary PDF and compare the selected area, dates and totals against the screen. Open an individual incident PDF separately during practice to distinguish a single case from an aggregate report. Return to Member 1 for the staff-account close.

**If the teacher changes the dates:** Identify the event clock first. The report code filters incidents on `reported_at`, arrivals on `arrived_at`, and relief issues on `distributed_at`. Current affected-household and occupancy figures answer a present-state question. For a rehearsal check choose a period before the exercise: the exercise arrivals should disappear from period activity, while Mira can still be staying now. Check the database date and barangay before assuming a count is wrong.

**Practice proof:** Read one affected household, one flooding report, two arrivals, one currently staying and two units of each good issued. Open the PDF with the same filters and explain each figure by naming the presenter who generated it.
