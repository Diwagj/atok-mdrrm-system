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

### Code to recognize · Member 1

[Open the source at the excerpt](https://github.com/macJil/atok-mdrrm-system/blob/02a62f0a8a2698f0846adda059e690f3be22e0ea/login.php#L21). This is an excerpt from the page.

```php
    } elseif (!password_verify(posted('password'), $account['password_hash'])) {
```

Authentication verifies the supplied password against a one-way hash. The exclamation mark reverses the result, so this branch handles a mismatch. Authorization happens later: the shared guard checks the signed-in account’s role before allowing access to staff pages. A correct password alone does not authorize a resident to manage staff.

**Terms in this workflow:** session = identity carried between requests; hash = stored password verifier; role guard = permission check.

**Defense exercise:** If the teacher asks where the five oldest pending reports come from, explain that MySQL filters pending incidents, orders them by reporting time and ID, then limits the preview to five. Changing the limit affects the preview length, not how many pending reports exist.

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

### Code to recognize · Member 2

[Open the source at the excerpt](https://github.com/macJil/atok-mdrrm-system/blob/02a62f0a8a2698f0846adda059e690f3be22e0ea/households/enroll.php#L38). This is an excerpt from the page.

```php
                "INSERT INTO accounts(full_name,email,password_hash,phone,role,must_change) VALUES(?,?,?,?,'resident',1)"
```

Each question mark is filled by PDO with a separate submitted value. The last two values are fixed by this staff enrollment workflow: the new account receives the resident role and must change its password. The enrollment link ties that login to the existing member. Creating a member alone does not run this account insert.

**Terms in this workflow:** primary key = identity of one row; foreign key = link between records; placeholder = bound SQL value.

**Defense exercise:** Point to Mira’s name as representative, her membership in the household, and her login email. Those are three separate facts. Changing the representative updates a relationship; it does not reassign Mira’s login to Leo.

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

### Code to recognize · Member 3

[Open the source at the excerpt](https://github.com/macJil/atok-mdrrm-system/blob/02a62f0a8a2698f0846adda059e690f3be22e0ea/incidents/add.php#L85). This is an excerpt from the page.

```php
                'INSERT INTO incidents(submitted_by,source,contact_name,contact_phone,incident_type,barangay,location,description,latitude,longitude) VALUES(?,?,?,?,?,?,?,?,?,?)'
```

Read the first four columns aloud. Submitted_by identifies the authenticated encoder, source distinguishes resident, phone or walk-in intake, and contact_name and contact_phone record who staff should contact for this case. For assisted intake, the staff encoder and the caller can be different people. The same insert stores a written location and optional coordinates.

**Terms in this workflow:** snapshot = copy at submission time; MIME type = content format; transaction = related writes saved together.

**Defense exercise:** Explain why a changed callback number is retained on this report. Then open the photo: the image endpoint checks access before supplying image bytes. Uploading the file does not give the resident a public URL to distribute.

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

### Code to recognize · Member 4

[Open the source at the excerpt](https://github.com/macJil/atok-mdrrm-system/blob/02a62f0a8a2698f0846adda059e690f3be22e0ea/incidents/view.php#L135). This is an excerpt from the page.

```php
            if (in_array('Assigned', $statuses, true)) {
                $status = 'Responding';
            } elseif (in_array('Cancelled', $statuses, true)) {
                $status = 'Verified';
            } else {
                $status = 'Resolved';
```

PHP examines the collection of assignment statuses for the incident. The order of the checks matters: if one team is still assigned, the incident stays Responding even when another has completed. When none is assigned and one was cancelled, staff get a Verified incident to reconsider. The completion branch applies within this assignment-update workflow.

**Terms in this workflow:** array = collection of values; in_array = membership check; status transition = change between workflow states.

**Defense exercise:** Give a two-team example: Teams A and B are assigned, A completes, and B is still assigned. Ask what the resident should see before refreshing. The answer is Responding. The progress belongs to the incident as a whole.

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

### Code to recognize · Member 5

[Open the source at the excerpt](https://github.com/macJil/atok-mdrrm-system/blob/02a62f0a8a2698f0846adda059e690f3be22e0ea/evacuation/view.php#L26). This is an excerpt from the page.

```php
        $query = $pdo->prepare('SELECT capacity,status FROM evacuation_centers WHERE archived_at IS NULL AND id=? FOR UPDATE');
```

The question mark selects the requested center. The archive condition rejects an archived center from this lookup. FOR UPDATE locks the selected database row inside the transaction while the page checks status, counts occupants and records arrivals. Other check-ins for the same center must wait, so they cannot both rely on the same last space.

**Terms in this workflow:** row lock = temporary exclusive protection; active stay = no checkout time; rollback = undo an incomplete transaction.

**Defense exercise:** Suppose two staff see one place available. The first commits a check-in. The second must use the updated count after obtaining the lock. Refreshing a browser display alone would not prevent overbooking.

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

### Code to recognize · Member 6

[Open the source at the excerpt](https://github.com/macJil/atok-mdrrm-system/blob/02a62f0a8a2698f0846adda059e690f3be22e0ea/relief_inventory/index.php#L123). This is an excerpt from the page.

```php
                    $query = $pdo->prepare('INSERT INTO stock_movements(good_id,direction,quantity,movement_date,reason,recorded_by) VALUES(?,?,?,CURRENT_DATE,?,?)');
```

The movement identifies a good, direction, quantity, date, reason and staff encoder. CURRENT_DATE is supplied by the database. The good ID links the movement to an item; the operator does not retype its label into every movement. Explain the difference between an event (three bottles arrived) and a balance (how many are available now).

**Terms in this workflow:** ledger = chronological movement records; threshold = minimum used for warnings; unit = what one quantity measures.

**Defense exercise:** Choose one history row and identify who recorded it, what changed, and why. If asked whether changing a minimum creates a delivery, answer no: a warning threshold changes how a balance is flagged, not the physical quantity.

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

### Code to recognize · Member 7

[Open the source at the excerpt](https://github.com/macJil/atok-mdrrm-system/blob/02a62f0a8a2698f0846adda059e690f3be22e0ea/relief_distribution.php#L89). This is an excerpt from the page.

```php
        $stock = $pdo->prepare('SELECT name,balance FROM relief_goods WHERE archived_at IS NULL AND id=? FOR UPDATE');
```

The distribution page locks each selected good and reads its available balance while processing the issue. The receipt header answers who received goods and when. Its child lines answer which goods and how many. The same transaction records stock-out movements and reduces balances. Saving twice manually in inventory would misstate stock.

**Terms in this workflow:** one-to-many = one receipt with several lines; atomic = all changes succeed together; commit = make the transaction final.

**Defense exercise:** Show that one household receipt for two products produces one receipt count and two item lines. In a shortage, check both the balances and the receipt list; observing just an error message is weaker evidence.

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

### Code to recognize · Member 8

[Open the source at the excerpt](https://github.com/macJil/atok-mdrrm-system/blob/02a62f0a8a2698f0846adda059e690f3be22e0ea/includes/weather.php#L32). This is an excerpt from the page.

```php
    $html = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
```

cURL performs the outbound HTTPS request from the PHP server. The return value supplies the page HTML, while the HTTP response code indicates whether the server delivered a successful response. A successful download is only step one: DOMXPath must also find the forecast table or rainfall section. A changed source layout can therefore cause an unavailable message even when PAGASA itself is online.

**Terms in this workflow:** HTML = source page markup; DOM = parsed document tree; XPath = path used to select nodes; cache = temporarily reused response.

**Defense exercise:** Contrast three sources on your screen: a notice is authored by staff in MySQL, a map marker comes from eligible local records with coordinates, and a forecast comes from external PAGASA pages. A weather outage should not be described as a database outage.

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

### Code to recognize · Member 9

[Open the source at the excerpt](https://github.com/macJil/atok-mdrrm-system/blob/02a62f0a8a2698f0846adda059e690f3be22e0ea/dashboard/reports.php#L71). This is an excerpt from the page.

```php
    [$arrivalRange, $arrivalArgs] = reportDateRange('arrived_at', $dates);
```

The date helper supplies a SQL condition and its bound arguments. For arrivals it filters the check-in timestamp. It uses a different event date for incidents and distributions. The PDF receives rows derived from these queries. It does not infer figures by counting visible rows on the screen.

**Terms in this workflow:** aggregation = grouping records into totals; snapshot = current state; renderer = component that lays out the output.

**Defense exercise:** Change the range to a date before the exercise. Compare period arrivals with people staying now, then generate the PDF under those same filters. Be ready to name which underlying timestamp explains each value.

**Practice proof:** Read one affected household, one flooding report, two arrivals, one currently staying and two units of each good issued. Open the PDF with the same filters and explain each figure by naming the presenter who generated it.

### Member 9 deep dive · How a printable PDF is supplied

**Thirty-second spoken answer:** “The Print link requests a report from PHP. The server checks access and reads the selected records from MySQL. Our report page passes those values to a shared office layout built with FPDF. FPDF generates an A4 PDF and sends it to the browser. The viewer can then save the file or send it to a printer. We do not capture the dashboard as an image.”

| Step | What actually happens | What to point out during the demo |
|---|---|---|
| 1. Request and permission | A staff summary uses the selected area and dates. An individual incident uses its reference record and the viewer’s access. The incident page builds its staff-only response section conditionally. | Identify the filters or incident first. The print action should represent the same authorized information as that view. |
| 2. Supply the content | PHP prepares the summary results and builds labeled fields and table rows. The summary covers households, occupancy and arrivals, incident counts, receipts by area and goods distributed. An individual incident instead supplies its location, classification and narrative. | Compare the evacuation row in the PDF with the center screen. On an incident PDF, distinguish “not collected” for injuries or damage from a measured zero. |
| 3. Load the library | The repository bundles FPDF 1.86, its license and Helvetica font definitions under vendor/fpdf. The shared report file loads fpdf.php with require_once. The classroom installation needs neither a PDF web service nor a Composer download. | If asked who made what: FPDF is the third-party PDF writer. The project supplies the data queries, office layout and report-specific sections. |
| 4. Lay out pages | OfficeReport extends FPDF. Header and Footer implement the municipal heading and page numbering. The constructor requests portrait A4 in millimeters. The setup applies 17 mm side margins, automatic page breaks and a Philippine generation timestamp. Shared methods draw labeled fields, wrap table text and reserve space for signatures where requested. | Point to three separately generated elements: page heading, dated content and page number. Signature lines are placeholders for people to sign; they do not prove office approval. |
| 5. Deliver the file | Output with destination I sends the generated document inline with a suggested filename. A compatible browser opens the PDF viewer; browser preferences can also cause a download. Printing paper is a later viewer action. | Show the PDF filename and compare one quantity with the website. No prefilled PDF file is fetched or edited. The office-style template is expressed in PHP. |

**Three actual lines from different points in the PDF workflow:**

```php
require_once __DIR__ . '/../vendor/fpdf/fpdf.php';
$pdf = new OfficeReport('P', 'mm', 'A4');
$pdf->Output('I', 'atok-disaster-summary.pdf');
```

**Terminology for follow-up questions.** A *class* defines behavior; an *object* is the particular report being built. *Inheritance* lets OfficeReport reuse FPDF’s page and drawing methods. *Overriding* Header and Footer supplies the project’s own repeated layout. Cell draws a single text cell; MultiCell allows text to wrap. A *history-list export* accepts headers, rows, column widths and scope, prints the matching-entry count, then draws a table. It has a different purpose from printing one incident detail.

**Rehearse two teacher questions.** “If a report is edited after I save the PDF, does my downloaded file change?” No. A newly generated document can reflect updated records; the saved file is a snapshot. “Does a printed signature line mean this is the municipality’s official form?” No. The application implements a proposed layout pending office approval.

[Shared PDF layout](https://github.com/macJil/atok-mdrrm-system/blob/main/includes/report_pdf.php) · [Disaster summary data and output](https://github.com/macJil/atok-mdrrm-system/blob/main/dashboard/reports.php) · [Individual incident output](https://github.com/macJil/atok-mdrrm-system/blob/main/incidents/view.php)
