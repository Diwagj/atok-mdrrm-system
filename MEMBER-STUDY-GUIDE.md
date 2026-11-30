# Member study guide · Atok MDRRM System

Study your own section fully, then the sections immediately before and after yours. When a teacher asks "how does that work?", follow the same four steps every time: point to the screen, name the source record, explain the rule, show the visible effect. File names refer to the [website on main](https://github.com/macJil/atok-mdrrm-system/tree/main); they are for rehearsal — you can answer without projecting any code.

## Whole-team technical baseline (every member must be able to say this)

- **Stack.** Plain PHP 8 served by Apache (MAMP), MySQL through PDO, Bootstrap for layout, Leaflet with OpenStreetMap tiles for maps, FPDF for PDFs. No framework, no JavaScript build step.
- **Request cycle.** URL → PHP page → `includes/session.php` (session, CSRF token, live account re-check) → role check → validate input in PHP → PDO prepared statement → transaction where writes are related → HTTP 303 redirect → page re-reads fresh data.
- **Security model, in order.** Passwords are one-way hashed (`password_hash` / `password_verify`). Sessions carry identity; every protected page re-validates the account (active flag, session version) from the database — URL guessing and hidden-link removal achieve nothing. Every POST carries a CSRF token compared with `hash_equals`. All output is escaped with `h()`. Uploaded images are validated by real file content and served only through an access-checked endpoint.
- **Identity rule.** Records reference each other by internal integer IDs. A representative, a receiver, or a good's name is a label; the ID is the identity. That is why renames, representative changes and catalog deletions never corrupt history.
- **Integrity rules.** Related writes are transactional (all-or-nothing). Competing stock or capacity claims are serialized with `SELECT … FOR UPDATE` row locks inside the transaction. Archive (`archived_at`) hides without deleting; history-label tables keep old names readable in reports.
- **The eight modules** map to the client's requirements 1-to-1: registry, incident reporting, response, evacuation, inventory, distribution, announcements, reports. Weather and printing are client-requested additions; the dashboard was the client's stated priority.
- **Never say.** "The map proves the household is safe." "The forecast is our own data." "This number is the official municipal figure." "The office approved this report format."

---

## 1 · Staff dashboard, sign-in and staff accounts

**Your part in one sentence:** establish that the office is signed in, show where work is waiting, and close the demo by showing how staff access is managed.

**Follow the data.** `login.php` posts email + password, looks up the row in `accounts`, and verifies it with `password_verify()` against `password_hash`. On success it stores `user_id` and a session version in `$_SESSION`. `includes/session.php` provides `requireLogin()` and `requireRole()`: a protected page re-reads the account on every request and checks active status, the `must_change` flag, and `session_version` — bumping the version (done when a password is reset or an account is deactivated) invalidates all existing sessions for that account. `accounts.php` creates staff, issues temporary passwords, deactivates accounts. `dashboard/staff.php` shows the queues.

**Design and rules.** The pending preview runs `WHERE status='Pending' ORDER BY reported_at, id LIMIT 5` — the five oldest first. The count and the preview answer different questions ("how many" vs "which first"). The occupancy preview favors occupied, open centers (`ORDER BY staying>0 DESC, staying/capacity DESC`). Affected-household counts use `registry_reason IN ('Affected','Monitored and affected')`.

**Hands-on demo:** see script slot 1. Rehearse signing in and out, opening the preview and its full list, and finding the seeded account by email.

**Code to recognize · Member 1**

```php
} elseif (!password_verify(posted('password'), $account['password_hash'])) {
```

`password_verify()` re-computes the one-way hash and compares; `!` makes this branch the mismatch case. Authentication (who you are) happens here; authorization (what you may do) happens later in `requireRole()`. A correct password never grants a resident staff powers.

**Terminology:** session = identity carried between requests; hash = stored password verifier; role guard = server-side permission check; session version = generation counter that kills old sessions; CSRF token = proof the POST came from our own form.

**Teacher questions:**
1. *Is the email a Gmail login?* No — it identifies a local MySQL account; PHP checks the password against the stored hash.
2. *Can residents register themselves?* No. Staff enroll a verified household member; the account starts with `must_change=1` so the first sign-in forces a new password.
3. *What stops someone opening a staff URL directly?* The role guard runs on the page itself before any HTML; a wrong role gets HTTP 403.
4. *Why does the preview show 5 when the count says 8?* Different questions; the link opens the complete list.
5. *Where is the password stored?* Only its hash, in `accounts.password_hash`; plaintext is never stored or logged.
6. *What happens when staff are deactivated?* Their row flips to inactive and the session version increments; their next request destroys the session.
7. *What does the dashboard count "affected households" mean?* Active households whose registry reason is Affected or Monitored and affected, optionally filtered by barangay — a present-state count.

**Cross-module connections:** every later slot depends on this session; Member 9's dashboard totals are the sums of everything the others save.

**If it breaks on stage:** wrong password → retype calmly and mention hashing; weather panel empty → say the feed is unavailable and the office follows the PAGASA link; the demo continues.

---

## 2 · Household registry and resident enrollment

**Your part in one sentence:** create the household that every other module will point to, and issue the one resident login used in the demo.

**Follow the data.** `households/form.php` inserts into `households(barangay, address, emergency_name, emergency_phone, registry_reason, vulnerability, hazard_notes, latitude, longitude)`. `households/member.php` maintains `household_members` and the `household_representatives` link. `households/enroll.php` creates the account in `accounts(full_name, email, password_hash, phone, role='resident', must_change=1)` and ties it to the member via `resident_enrollments`. The eight barangays are a fixed list in `includes/session.php`: Abiang, Caliking, Cattubo, Naguey, Paoay, Pasdong, Poblacion, Topdac. Registry reasons: `Monitored`, `Affected`, `Monitored and affected`. Vulnerability: `Not assessed`, `No additional need identified`, `Additional assistance needed`.

**Design and rules.** Barangay, reason and vulnerability are validated against those fixed lists — no free text. The emergency contact describes the household; an account belongs to one member. A representative must be an active member of that household. Enrollment checks the optional mobile number against the Philippine pattern `09XXXXXXXXX` or `+639XXXXXXXXX` (`validMobileNumber()`). Deactivating or deleting a representative does not move history: stays and receipts link to member/household IDs, not to the representative link.

**Hands-on demo:** see script slot 2. Rehearse until the household → two members → representative → enrollment sequence is automatic, and rehearse searching for the household by name afterwards.

**Code to recognize · Member 2**

```php
"INSERT INTO accounts(full_name,email,password_hash,phone,role,must_change) VALUES(?,?,?,?,'resident',1)"
```

Each `?` is a bound value sent separately to MySQL — the structure of prepared statements. The role and the `must_change` flag are fixed by this workflow: every enrolled resident starts by choosing a new password.

**Terminology:** primary key = identity of one row; foreign key = ID pointing at another row; placeholder = bound SQL value; registry reason = why staff track the household; representative = displayed contact link, not an owner.

**Teacher questions:**
1. *Is the member count typed in?* No — it is counted from that household's active member rows.
2. *Can two members share a name?* Yes; member IDs distinguish them, which is why selection lists show more than a bare name.
3. *Does registering a household create logins?* No; membership and enrollment are separate steps.
4. *Why is vulnerability a staff selection rather than a test result?* It records staff judgment; we only select what the case supports.
5. *What happens to relief records if the representative changes?* Nothing moves — receipts and stays reference the household or member ID.
6. *What if the emergency contact is the same as a member?* Allowed; the contact fields are information, not a relationship.
7. *Why a fixed barangay list?* It matches Atok's actual barangays and keeps filters and reports consistent.
8. *Can a household be marked affected by mistake?* Yes — the reason is editable, and Member 9's report counts whatever the current reason says.

**Cross-module connections:** evacuation check-in lists this household's active members; distribution selects affected households; Member 9 counts households by this reason field.

**If it breaks on stage:** duplicate-name error → a household with that name exists on the practice DB; rename the street detail. Enrollment says the email exists → pick another practice email; say aloud that emails are unique per account.

---

## 3 · Incident reporting and the resident workspace

**Your part in one sentence:** show a resident creating the demo's one incident — with photo and pin — and explain what the system stores and who may see it.

**Follow the data.** `dashboard/resident.php` shows the signed-in resident's own reports (`WHERE … submitted_by = this account`) and the latest published announcement. `incidents/add.php` saves to `incidents(submitted_by, source, contact_name, contact_phone, incident_type, barangay, location, description, latitude, longitude)` and, if a photo passes validation, to `incident_images(incident_id, mime, image_data)`. Both inserts run in one transaction. `incidents/index.php` builds the human-readable reference `ATOK-IR-<year>-<id padded to 4>` with SQL string functions; `incidents/access.php` decides which incidents the current role may read; `incidents/image.php` serves image bytes only after that access check.

**Design and rules.** Incident types: `Flooding`, `Fire`, `Landslide`, `Road obstruction`, `Other emergency`. Sources: `Resident` (self-submitted), `Phone` and `Walk-in` (staff-only intake for people who cannot use the site). Barangay is optional — a report without one displays "Awaiting confirmation". Statuses: `Pending`, `Verified`, `Responding`, `Resolved`, `Rejected`. Photos must be JPEG/PNG/WebP and at most 2 MiB (2 × 1024 × 1024 bytes); the server checks `is_uploaded_file`, size, and the declared MIME against an allow-list — the browser's `accept` attribute is only a chooser hint. The map's pin picker uses Leaflet with Photon for optional reverse address lookup, and a GeoJSON boundary check keeps the pin inside Atok; neither is required to submit.

**Hands-on demo:** see script slot 3. Rehearse the full submission twice; rehearse a failed upload (oversized or wrong type) and a pin-less submission.

**Code to recognize · Member 3**

```php
'INSERT INTO incidents(submitted_by,source,contact_name,contact_phone,incident_type,barangay,location,description,latitude,longitude) VALUES(?,?,?,?,?,?,?,?,?,?)'
```

Read the first four columns aloud: `submitted_by` is the authenticated account (ownership), `source` distinguishes resident self-reporting from phone and walk-in intake, and `contact_name`/`contact_phone` snapshot who should be called for this case — for assisted intake the encoder and the caller are different people. Coordinates live on the same row as the written location.

**Terminology:** snapshot = values copied at submission time; MIME type = the file's real content format; transaction = related writes saved together or not at all; ownership = the account that created the record.

**Teacher questions:**
1. *Where is the photo stored?* As bytes plus MIME type in MySQL (`incident_images`), linked to the incident — not as a file in a public web folder.
2. *Can another resident open the image by URL?* No; `incidents/image.php` checks the viewer's access to the incident before sending any bytes.
3. *What if the map or GPS fails?* The written location stands alone; submit without a pin and the report shows "Awaiting confirmation".
4. *Who can edit the report afterwards?* The demo doesn't cover editing; staff act through verification and response records — history is preserved rather than rewritten.
5. *Why is the callback number editable per incident?* It is a snapshot for this case; the profile number is unchanged.
6. *What prevents fake reports?* The account identifies the reporter, and staff verification is the control step; the system records, the office judges.
7. *Why does a staff-encoded report have a different source?* So statistics can distinguish resident self-reports from phone and walk-in intake.
8. *How is the reference number generated?* From the year and the row ID, zero-padded — generated by SQL, unique by construction.

**Cross-module connections:** Member 4 reviews this exact record; the map (Member 8) shows it only once verified with coordinates; Member 9 counts it under incident statistics.

**If it breaks on stage:** image rejected → say the rule aloud (type and size), skip the photo, submit; tiles missing → rely on the written landmark and say why it is entered first.

---

## 4 · Emergency response management

**Your part in one sentence:** turn the pending report into a verified, dispatched, completed response — and explain how the resident-visible status is derived.

**Follow the data.** `response_teams.php` maintains the catalog (`response_teams` with name, active flag). `incidents/view.php` handles review and updates: verification writes the new status; assignment inserts into `incident_assignments(incident_id, team_id, status, …)`; actions insert into `response_actions` with a date and remark. The incident's displayed status is derived from its assignments, not stored separately.

**Design and rules.** From Pending: `Verify only` → Verified; `Reject` → Rejected; `Verify and assign` → assignment created and status Responding. From Verified/Responding: `Assign team` adds another assignment. Derived rule, in order: any assignment `Assigned` → Responding; else any `Cancelled` → Verified (staff follow-up); else `Resolved`. A dated action remark records what was actually done — the status says the outcome, the action says the work.

**Hands-on demo:** see script slot 4. Rehearse the two-team variant: assign A and B, complete A, confirm the incident still reads Responding, then complete B.

**Code to recognize · Member 4**

```php
if (in_array('Assigned', $statuses, true)) {
    $status = 'Responding';
} elseif (in_array('Cancelled', $statuses, true)) {
    $status = 'Verified';
} else {
    $status = 'Resolved';
```

PHP examines the collection of assignment statuses for the incident. The check order matters: one still-assigned team outranks a cancelled one. "Resolved" is not typed in — it appears when no assignment is outstanding.

**Terminology:** assignment = one team's responsibility for one incident; action log = dated record of work done; derived status = computed from assignments, not stored; status transition = movement between workflow states.

**Teacher questions:**
1. *Why is the team a separate table rather than a field on the incident?* One incident can need several teams; each needs its own progress and completion.
2. *Two teams assigned, one finishes — what does the resident see?* Responding, until the last assignment completes.
3. *What does "Rejected" mean and where does the report go?* Staff decided it should not proceed; it stays in records and history but leaves active review.
4. *Why keep remarks when there is a status?* "Resolved" is an outcome; "Road inspected, cleared at 3 pm" is evidence.
5. *Does the resident get notified?* They see the current status whenever they refresh their report — no push notification in the classroom build.
6. *Can a completed assignment be undone?* The demo flow records new actions rather than rewriting history.
7. *Who is allowed to do this?* Staff only — the resident sees the resulting status but no controls.
8. *What happens to the pending count?* It drops when the report leaves Pending, which is why Member 1's queue was watched.

**Cross-module connections:** consumes Member 3's report; the team catalog is created here; the map shows the incident from Verified onward; Member 9's incident statistics group by type and status.

**If it breaks on stage:** the reference search finds nothing → re-check the year prefix and retype the reference from the card; the assign dropdown is empty → create the team first (it is part of your slot).

---

## 5 · Evacuation center management

**Your part in one sentence:** register a center, check the demo family in and one person out, and explain what the occupancy number really counts.

**Follow the data.** `evacuation/index.php` maintains `evacuation_centers(name, barangay, address, capacity, status, latitude, longitude)` — capacity is in people. `evacuation/view.php` (tabs: household, walk-in, current, history) records stays in `evacuation_stays(center_id, member_id | walkin_id, arrived_by, left_at, checked_out_by)`; unregistered people are identities in `evacuation_walkins`. A stay with `left_at IS NULL` is active.

**Design and rules.** Group check-in from a household lists active members only. The transaction: lock the center row `FOR UPDATE`, count open stays, compute remaining = capacity − staying, lock each selected member row, verify eligibility, insert one stay per arrival. If the group exceeds capacity, nothing is inserted — "Nobody was checked in." Walk-in flow searches existing walk-ins first (a returning person gets a new stay, not a new identity) and blocks a second open stay for the same walk-in. Checkout stamps `left_at` and `checked_out_by` on one individual stay; the row remains as evidence of the arrival.

**Hands-on demo:** see script slot 5. Rehearse the arithmetic out loud: 5 − 2 = 3 remaining; after checkout 1 staying, 4 remaining, arrivals still 2. In rehearsal, try the one-place center with two people.

**Code to recognize · Member 5**

```php
$query = $pdo->prepare('SELECT capacity,status FROM evacuation_centers WHERE archived_at IS NULL AND id=? FOR UPDATE');
```

`FOR UPDATE` locks the center's row until the transaction ends, so two simultaneous check-ins cannot both rely on the same free space — the second waits, then recounts. The `archived_at IS NULL` condition keeps archived centers out of the flow.

**Terminology:** active stay = arrival with no departure; row lock = temporary exclusive access inside a transaction; rollback = undo the whole group submission; capacity = staff-entered limit in people.

**Teacher questions:**
1. *Where does capacity come from?* Staff enter it per center; household size is never substituted for attendance.
2. *Can two operators claim the last place?* No — the row lock serializes them; the second recomputes after the first commits.
3. *Why keep the stay row after checkout?* The departure timestamp ends occupancy while preserving the arrival history.
4. *What about people not in the registry?* Walk-in identities; searched first so returning people keep one identity across visits.
5. *What does "arrivals" mean in reports?* Stays whose arrival timestamp falls in the selected period — it does not decrease on checkout.
6. *Can someone be checked in to two centers?* The flow checks for an existing open stay and prevents duplicate active stays.
7. *Why check in people individually?* Attendance is per person; families may split, and checkout is individual too.
8. *What does the center card number mean?* Count of open stays for that center right now.

**Cross-module connections:** reads Member 2's members; contributes arrivals and occupancy to Member 9; open centers appear on the map.

**If it breaks on stage:** capacity error → lower the group or raise capacity and explain the rule — the error message itself is a good teaching moment; household missing from the picker → confirm it was saved as active in Member 2's slot.

---

## 6 · Relief goods inventory

**Your part in one sentence:** stock the municipal warehouse and show that every balance is explainable by its movement history.

**Follow the data.** `relief_inventory/index.php` manages `relief_goods(name, unit, minimum_stock, balance, catalog_slot, archived_at, created_at)` and records into `stock_movements(good_id, direction, quantity, movement_date, reason, recorded_by)`. `relief_inventory/movements.php` shows the ledger. A positive opening quantity on creation is saved as a `Stock-in` movement with reason "Opening stock", so balance = sum of movements. Unit options: bag, bottle, box, can, carton, dozen, kit, liter, pack, pair, piece, roll, sachet, set, tablet — plus **Other**, which reveals a text field for any unit up to 40 characters. Minimum stock is a warning threshold: a positive balance at or below it is flagged low; zero is flagged out of stock.

**Design and rules.** The form normalizes typed units to the catalog and blocks duplicate goods by comparing names with common singular/plural variants ("water" vs "waters"). Editing a good whose unit already has recorded movements is refused — register a separate good instead, so history keeps one consistent unit. Every adjustment requires direction, a positive whole quantity (1 to 1,000,000,000) and a reason; stock-outs cannot exceed the balance. Inventory is municipal-wide, not per barangay.

**Hands-on demo:** see script slot 6. Rehearse adding both goods, opening the history, and trying "waters" to show the duplicate check.

**Code to recognize · Member 6**

```php
'INSERT INTO stock_movements(good_id,direction,quantity,movement_date,reason,recorded_by) VALUES(?,?,?,CURRENT_DATE,?,?)'
```

A movement is an event: what changed, by how much, when, why, and which staff account recorded it. `CURRENT_DATE` comes from the database clock. The balance on `relief_goods` is derived state — the ledger is the evidence.

**Terminology:** ledger = chronological movement records; balance = current derived quantity; threshold = the minimum that flags low stock; unit = what one quantity measures; opening stock = the first recorded stock-in.

**Teacher questions:**
1. *Why can't I add "Waters"?* The name check compares plural variants — duplicates would split the apparent supply.
2. *Is stock tracked per barangay?* No, municipal-wide; distribution records the barangay at issue instead.
3. *Who recorded a movement?* The signed-in staff account, stored in `recorded_by`.
4. *Can a unit be changed later?* Only while no movements exist; otherwise register a new good so old records keep their unit.
5. *What happens at minimum stock?* Nothing automatic — the item is flagged low so staff can reorder; a warning, not an action.
6. *Why is an opening balance also a movement?* So the history explains every balance from day one.
7. *What does the Other unit do?* It stores a typed unit (max 40 characters) for goods outside the common list.
8. *Can a good be removed?* It is archived rather than deleted while history references it; receipts keep their own label copies.

**Cross-module connections:** Member 7 deducts from these balances; the dashboard's relief-activity card summarizes recent receipts; Member 9 sums issued quantities by name and unit.

**If it breaks on stage:** duplicate-name error → change the practice name slightly and explain the rule; wrong opening number → delete the practice good and re-add, mentioning archive rules.

---

## 7 · Relief distribution management and receipts

**Your part in one sentence:** issue goods to the affected household on one receipt and show the automatic, all-or-nothing inventory deductions.

**Follow the data.** `relief_distribution.php` writes four kinds of rows in one transaction: the header `relief_distributions(household_id, receiver, staff_id, barangay_at_issue, …)`; one `distribution_items(distribution_id, good_id, quantity, movement_id)` line per good; one `UPDATE relief_goods SET balance = balance - ?` per line; and one `Stock-out` movement (reason "Household relief distribution") per line, linked back to the item. The household picker offers households whose registry reason marks them affected; the goods picker lists only active goods with balance > 0. The receipt view reads the header plus its line items.

**Design and rules.** The receiver is recorded separately from the representative — who collected can differ from who represents. Each good's row is locked `FOR UPDATE` and its balance re-checked; if any line lacks stock, the exception rolls back everything — header, items, movements, deductions. Distributions are grouped by the barangay recorded at issue for the reports. If a good is later deleted, receipts keep a copied label so history stays readable.

**Hands-on demo:** see script slot 7. Rehearse the two-line receipt and the balance check (18 → 16 twice). In rehearsal, request more bottles than exist and confirm nothing at all was saved.

**Code to recognize · Member 7**

```php
'INSERT INTO relief_distributions(household_id,receiver,staff_id,submission_key,barangay_at_issue) VALUES(?,?,?,?,?)'
```

The header captures who gave (staff account), to whom (household ID), who collected (receiver name), and where the issue happened (barangay at issue). The line items, movements and deductions that follow in the same transaction all reference this header.

**Terminology:** header + line items = one receipt with many goods; commit/rollback = all-or-nothing save; deduction = balance decrease tied to a movement; barangay at issue = where the distribution was recorded.

**Teacher questions:**
1. *One receipt, two goods — two distributions?* No; the header is one receipt counted once, and each good's quantity is summed from its lines.
2. *If only one item has stock, is the other still issued?* No — the whole submission fails and neither balance changes.
3. *Why record the receiver separately?* The representative is a contact link; the receiver is who actually collected, which may differ.
4. *Do staff need to make a separate stock-out?* No — the deduction and movement are part of saving the distribution.
5. *Where does the report's barangay grouping come from?* The barangay recorded on the distribution header at issue time.
6. *Can a distribution be edited?* The demo flow records it once; corrections are new records, keeping history intact.
7. *What if the good was deleted after the receipt?* The receipt retains a label copy, so it stays readable.
8. *How does this prevent double counting?* Inventory decreases only through this path; nobody re-enters the deduction manually.

**Cross-module connections:** consumes Members 2 and 6; feeds the dashboard's relief-activity card and Member 9's goods-distributed totals (SUM per name and unit).

**If it breaks on stage:** insufficient-stock error → lower the quantity and explain the rollback — the error is the lesson; household missing from the picker → check its registry reason from Member 2's slot.

---

## 8 · Announcements, community map and weather

**Your part in one sentence:** show the office talking to the community (draft → publish → visible), the map's role-based markers, and where the weather really comes from.

**Follow the data.** `announcement.php` manages `announcements(title, category, message, status, published_at, revision, archived_at)`. Categories: `Disaster advisory`, `Evacuation instructions`, `Emergency announcement`, `Preparedness reminder`. Status flows Draft → Published → Withdrawn; each save bumps `revision` and updates use `WHERE revision=?` so two staff cannot silently overwrite each other. The newest published, non-archived notice also shows on the public sign-in page. `map/index.php` builds marker data per role: residents see incidents with status in (Verified, Responding, Resolved), not archived, with coordinates, plus open centers; staff additionally see the private household layer. Leaflet renders the markers. `includes/weather.php` fetches PAGASA pages; `dashboard/weather.php` displays them.

**Design and rules.** Publishing makes text public — the page reminder to use public-safe wording is a policy the system enforces only by making drafts invisible. Withdrawn notices disappear from residents but keep their record. The map never shows pending reports, archived records, points without coordinates, or any contact numbers. Weather: the server retrieves PAGASA's national weather page and the Northern Luzon regional page over HTTPS using PHP's cURL extension (3-second connect timeout, 6-second total, HTTPS-only, response-size cap); DOMDocument + DOMXPath extract the forecast row covering the Cordillera region and the regional rainfall advisory; results are cached in the PHP session for 900 seconds. There are no sensors and no API keys — it reads published public pages, and a changed page layout can cause "unavailable" even while PAGASA is online.

**Hands-on demo:** see script slot 8. Rehearse draft → publish → resident refresh → sign-in-page notice, and opening the map in both windows to compare layers.

**Code to recognize · Member 8**

```php
$nationalHtml = fetchPagasa('national', 'https://bagong.pagasa.dost.gov.ph/weather');
```

`fetchPagasa()` wraps cURL: it reuses a cached copy from the session when one is younger than 900 seconds, otherwise performs the HTTPS request and caches the HTML. Separately, DOMXPath finds the forecast table and the element with id `rainfalls`. Publisher (PAGASA), transport (cURL over HTTPS), parser (DOMXPath), cache (PHP session) — four distinct steps you can name.

**Terminology:** publication status = Draft/Published/Withdrawn; revision = change counter for safe concurrent edits; role-specific query = the map builds different marker sets per role; cache = temporarily reused fetched copy; XPath = pattern for selecting parts of an HTML document.

**Teacher questions:**
1. *Where does the weather data come from?* PAGASA's published web pages, fetched by our PHP server with cURL — not our own sensors and not a paid API.
2. *How often does it update?* The page is refetched when the 900-second session cache expires; display text comes from PAGASA's issuance, so there is no guaranteed bulletin every 15 minutes.
3. *What happens if PAGASA is down?* The page shows an unavailable state with the official links; local modules are unaffected.
4. *Why doesn't the resident see households on the map?* The household layer is staff-only, by query — visibility is decided server-side.
5. *Why can't residents see a pending report's pin?* Map visibility requires an eligible status, coordinates, and a non-archived record.
6. *Can a resident read a draft?* No; only Published notices reach resident pages and the sign-in page.
7. *What stops two staff overwriting each other's announcement?* The revision counter — the second save is rejected and must be redone on the newer version.
8. *Is missing weather data "no storm"?* Never say that; absence of data is absence of data.

**Cross-module connections:** the map reads Members 3–5's records; the sign-in page notice is this module's output; nothing here writes to Member 9's totals except what other modules already recorded.

**If it breaks on stage:** weather unavailable → say the source, the link, and that local work continues; map tiles blank → markers may still render on the plain background; mention tiles are third-party.

---

## 9 · Disaster reports, PDF generation and archive

**Your part in one sentence:** reconcile every figure on screen with an action the audience watched, and produce the printable office document.

**Follow the data.** `dashboard/reports.php` computes the summary. `reportDateRange()` applies the chosen dates to the correct activity column: incidents on `reported_at`, arrivals on `arrived_at`, relief issues on `distributed_at`. Queries use `COUNT(*)` with `GROUP BY` (incidents by type and status, households by reason and vulnerability) and `SUM(i.quantity)` grouped by good name and unit for goods distributed. Current affected households and current occupancy are present-state queries: registry reason now, and stays with `left_at IS NULL` now. `includes/report_pdf.php` builds the PDF; `archived.php` handles archive, restore and permanent deletion with a confirmation.

**Design and rules.** Every figure has three coordinates: unit, time basis, and barangay filter. Period activity (arrivals, incidents reported, goods issued) is filtered by the selected dates; current state (staying now, affected households now) is not. Archive hides a record from active use and is reversible; permanent deletion is separate and confirmed — and when operational history references the row, MySQL's foreign-key constraint blocks it with a readable message rather than corrupting history. Resident deletion also removes the enrollment and the resident account.

**Hands-on demo:** see script slot 9. Rehearse reading the filter labels before any number, and matching one screen figure to the same figure in the PDF. In rehearsal, choose a period before the exercise: period activity empties while Mira can still be staying now.

**Code to recognize · Member 9**

```php
$pdf->Output('I', 'atok-disaster-summary.pdf');
```

Together with `require_once … /vendor/fpdf/fpdf.php` and `new OfficeReport('P', 'mm', 'A4')`, this is the delivery end of the PDF workflow (deep dive below).

**Terminology:** COUNT/SUM/GROUP BY = SQL aggregation; period vs snapshot = filtered activity vs present state; archive = reversible hide; foreign-key constraint = database rule blocking deletion of referenced rows.

**Teacher questions:**
1. *Why doesn't changing the start date change occupancy?* Occupancy counts open stays now; arrivals count check-ins inside the dates.
2. *Is the PDF an approved municipal form?* No — proposed layout, pending office validation.
3. *If records change after I save a PDF, does my file update?* No; a saved PDF is a snapshot; a regenerated one reflects current data.
4. *Archive vs delete?* Archive hides and can restore; delete is permanent and blocked while history references the row.
5. *Where do the goods-distributed numbers come from?* SUM of distribution line quantities, grouped by good name and unit, filtered on the distribution date.
6. *Can this report be wrong?* It reports exactly what was saved — that is why each presenter verified their save, and why filters are read aloud first.
7. *How does the whole team stay honest with numbers?* Name unit, period, and barangay before any figure.
8. *What does the dashboard show that the report doesn't?* The dashboard is a live operational snapshot for work-in-progress; the report is a filtered, printable summary.

**Cross-module connections:** your figures are the sums of every other slot's saves — that is the reconciliation you narrate.

### Member 9 deep dive · How a printable PDF is supplied

| Step | What actually happens | What to point out |
|---|---|---|
| 1. Request and permission | A staff summary uses the selected area and dates; an individual incident PDF uses its reference record and the viewer's access. | Identify the filters or incident first; the print action represents the same authorized information as the view. |
| 2. Supply the content | PHP prepares the summary results and builds labeled fields and table rows — households, occupancy and arrivals, incident counts, receipts by area, goods distributed. An incident PDF instead supplies its location, classification and narrative. | Compare one evacuation row in the PDF with the center screen. Distinguish "not collected" (injuries, damage) from a measured zero. |
| 3. Load the library | FPDF 1.86 is bundled in the repository under `vendor/fpdf` with its license and font definitions; the shared report file loads it with `require_once`. No web service, no Composer install needed. | If asked who made what: FPDF is the third-party PDF writer; the project supplies the queries, layout and report sections. |
| 4. Lay out pages | `OfficeReport extends FPDF`. Overridden `Header` and `Footer` draw the municipal heading and page numbers. The constructor requests portrait A4 in millimeters; setup applies 17 mm side margins, automatic page breaks and a Philippine generation timestamp. Shared helpers draw labeled fields, wrap table text and reserve signature space. | Point to three separately generated elements: heading, dated content, page number. Signature lines are placeholders — they do not prove office approval. |
| 5. Deliver the file | `Output('I', 'atok-disaster-summary.pdf')` sends the document inline with a suggested filename; the browser's viewer displays or downloads it. Printing is the viewer's action. | Show the filename; compare one quantity with the website. No template file is fetched or edited — the layout is expressed in PHP. |

**Terminology for follow-ups:** class = reusable behavior; object = the particular report being built; inheritance = OfficeReport reuses FPDF's page and drawing methods; overriding = replacing Header/Footer with our own; `Cell` = one text cell; `MultiCell` = wrapping text; history-list export = a table of matching entries with its own count.

**Rehearse these two:** "Does an edited record change my saved PDF?" — No; snapshots don't retroactively change. "Is the signature line official?" — No; proposed format pending approval.

---

## Final shared reminder

Every member can answer any question with the same skeleton: **what you saw on screen → the record it came from → the rule that produced it → the effect on the next module.** If you don't know a number, name its filters first. If you don't know a mechanism, say what it does on screen before guessing how it is implemented.
