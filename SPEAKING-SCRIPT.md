# Nine-member live demonstration · 30 minutes

Everything happens on the running website. There are no slides. Each time slot includes typing, saving, checking the result on a second screen, and handing the browser to the next presenter. One person keeps time. Q&A follows minute 30.

## Before the demonstration (setup owner's checklist)

1. Import a fresh `database/website.sql` into a practice database the night before, then again for the assessed run. The assessed run must start with one staff account and no operational records.
2. Start MAMP. Open `http://localhost:8888/atok-mdrrm-system/` and confirm the login page renders with the weather panel.
3. Sign in once with the seeded staff account (**mdrrmo@gmail.com** / **12345678**) and change the password to the agreed classroom password — or keep the seeded one and agree never to show it on screen. Only one person needs to type it.
4. Prepare one harmless training image under 2 MiB (JPEG or PNG) on the desktop for Member 3.
5. Write the fictional scenario on a card: **Ramos household, Paoay, "Practice Lane near Sayangan", Mira Ramos 09000000001, Leo Ramos.**
6. Open two browser windows: a normal window for staff, a private window for the resident. Ordinary tabs share one session cookie; a private window lets us show two roles at once.
7. Assign the timekeeper. Agree on the compression order if we run late: skip optional browsing first, but never skip a save, a resident refresh, or Member 9's reconciliation.

## What everyone should know (the team baseline)

Read this whole section before your own part. Any member may be asked any of these questions.

### Who we built for

Our client is the MDRRM Office of the Municipality of Atok, Benguet. The team interviewed the office on November 17, 2026. The office accepted the eight required modules, prioritized the dashboard, and requested weather information and printable reports. The eight modules are: household and resident registry, disaster incident reporting, emergency response management, evacuation center management, relief goods inventory, relief distribution management, emergency announcements, and disaster reports. The municipal boundary and report format still need final office validation — never present a classroom figure as an approved municipal statistic.

### How the whole website works (one cycle, memorize this)

1. A person opens a URL. The web server (Apache under MAMP) runs the matching PHP page.
2. `includes/session.php` runs first on every page. It starts the session, creates or reuses the CSRF token, and — if a session exists — re-reads the account row from MySQL and checks it is still active and still on the same session version. Disabling an account kills its live sessions on the next request.
3. The page calls `requireRole('staff')` or `requireLogin()`. A wrong role gets HTTP 403; a missing session is redirected to the public page. Hiding a link is never the security boundary — the check runs even if someone types the URL directly.
4. The browser sends the form (POST) with the hidden CSRF token. `session.php` compares it with `hash_equals()`; a mismatch exits with 403 before any database work.
5. The page validates every submitted value in PHP (type lists, barangay lists, number ranges, mobile-number pattern, date format) and then reads or writes MySQL through PDO with prepared statements — every value travels as a bound placeholder, never concatenated into SQL.
6. Multi-part changes (a distribution plus its deductions, a check-in group, an incident plus its photo) run inside one transaction: `beginTransaction()`, then either `commit()` or `rollBack()`.
7. A successful save redirects with HTTP 303 back to a sensible page (Post/Redirect/Get), so refreshing never resubmits the form.
8. Output is escaped with `h()` (htmlspecialchars) so record names are displayed, never executed.

### The data model in one breath

MySQL holds everything: `accounts`, `households`, `household_members`, `household_representatives`, `resident_enrollments`, `incidents`, `incident_images`, `response_teams`, `incident_assignments`, `response_actions`, `evacuation_centers`, `evacuation_stays`, `evacuation_walkins`, `relief_goods`, `stock_movements`, `relief_distributions`, `distribution_items`, `announcements`. Records point to each other by internal integer IDs (primary key / foreign key), which is why links keep working when names change. Most operational tables also carry `archived_at` — a timestamp that hides a record from active use without deleting it — and a companion `*_history_labels` table that keeps old names readable in reports after a rename or deletion.

### Roles

- **Staff** (MDRRMO personnel) do everything operational: registry, review, dispatch, evacuation, inventory, distribution, announcements, reports, staff accounts.
- **Residents** sign in only after staff enroll a verified household member. They see their own reports, published announcements, the community map, and the weather — never other households and never staff controls.

### The demo scenario (all nine slots build this)

One affected household (Ramos, Paoay), two members (Mira and Leo), one resident login (Mira), one flooding report (reference `ATOK-IR-<year>-0001`), one response team, one center (capacity five), two goods (18 food packs, 18 bottles), one receipt (two of each), two arrivals, one checkout.

### Honesty rules (say these the same way every time)

- A zero on a fresh database describes today's classroom database, not actual conditions in Atok.
- Vulnerability is a staff assessment, not a diagnosis; we only select what the scenario supports.
- A map pin is a reported location; a forecast describes a regional area. Neither proves a household is safe or unsafe.
- If asked for any figure, name its unit, its time period, and its barangay filter before saying the number.
- The PDF layout is the project's proposed format, pending office approval.

## 1 · Stakeholder, sign-in and dashboard · 00:00–02:00

**Do:** One sentence on the client (about 10 seconds — the stakeholder talk is deliberately short). Sign in, open the staff overview, point at the empty pending queue and occupancy, and open the full pending list from the preview. Keep the window open and hand it to Member 2.

**Say:** "Our client is Atok's MDRRM Office; they prioritized the dashboard and requested weather information and printable reports. I'll sign in as staff — the office where the eight modules are operated. Right now the database holds one staff account and no households, incidents or evacuees. A zero here tells you what is in this database today, not the situation in Atok. Watch these numbers change as the next eight presenters work. This preview shows the five oldest pending reports; the count beside it says how many exist in total."

**Remember:** session, password hash (`password_verify`), role guard, dashboard count vs preview limit.

**Practice before your slot:** sign in and out twice; open the pending preview and the full list; find where Households, Incident reports and Evacuation live in the navigation.

**Transition:** "With the office signed in, we start where every response starts — knowing who lives where."

**If asked while demoing:** Is that a Gmail sign-in? — No; the email only identifies a local account. PHP checks the password against a stored one-way hash. Can residents self-register? — No; staff enroll a verified household member, which is Member 2's part.

## 2 · Household registry and enrollment · 02:00–07:00

**Do:** Households → add: barangay Paoay, address "Practice Lane near Sayangan", emergency contact Mira Ramos / 09000000001, registry reason **Affected**, a vulnerability selection the scenario supports (e.g. "No additional need identified"), save. Reopen the household, add active members Mira Ramos and Leo Ramos, select Mira as representative. Open enrollment for Mira, enter `mira.ramos@example.org` and a fictional mobile number, confirm and save. Privately pass her temporary password to Member 3.

**Say:** "A household is our common reference for evacuation and relief. Barangay, landmark, emergency contact and registry reason are entered once. I mark this household Affected for our exercise — vulnerability is a staff assessment, so I select only what the scenario supports. Here are the two people registered at this address; their member records are what evacuation and distribution will use. Selecting Mira as representative gives staff a familiar name to search, but the household keeps its own identity — if the representative changes, earlier stays and receipts still point to the right family. I've verified our fictional resident and issued her account. She can now report directly; Leo has no login but is still fully registered."

**Remember:** primary key, foreign key, member vs enrollment, prepared INSERT, `must_change` flag.

**Practice before your slot:** create the household and both members twice until the clicks are automatic; try enrolling before adding a member and read the system's response.

**Transition:** "Mira is now signed in from her home — here is her window."

**If asked:** Is the member count typed in? — No, it is counted from member records. Two people with the same name? — Yes; member IDs distinguish them. Does enrollment create logins for everyone? — No; enrollment is a separate deliberate step that also forces a password change at first sign-in.

## 3 · Resident reporting · 07:00–10:30

**Do:** In the private window sign in as Mira, set a personal classroom password, open Report an incident. Point out the prefilled contact name and number. Choose Flooding and Paoay, type the landmark "Practice Lane near Sayangan", select a nearby valid pin, describe "Training exercise: water across the road", attach the training image, save. Open My reports and read the reference (`ATOK-IR-…-0001`) aloud. Write it on the card for Member 4.

**Say:** "This is Mira's first sign-in, so she chooses her own password — the system forced that change. Her dashboard leads straight to reporting. Her contact details come from her account, but she can correct the callback number for this one incident without changing her profile. I type a written landmark first, so staff have a usable description even if map tiles fail to load. The pin adds coordinates staff can see on a map. The photo must be JPEG, PNG or WebP and under 2 MiB — the server checks the real file content, not just the file name. After submitting, I get a reference and see Pending: the office now has a record to review. I'll hand this reference to our staff presenter and keep this window open so you can watch the status change."

**Remember:** POST, ownership via the signed-in account, MIME validation, image bytes stored in MySQL, transaction wrapping the report and photo.

**Practice before your slot:** submit a full report twice; once try an unsupported file or a file over 2 MiB and read the validation message; once submit without a pin and see "Awaiting confirmation".

**Transition:** "The report is pending. Now the office reviews it."

**If asked:** Could another resident open this image by URL? — No; the image endpoint checks the viewer's access to the incident before sending bytes. What if GPS fails? — The written location is enough; submit without a point. Who owns the report? — The account that submitted it; editing the callback number does not change ownership.

## 4 · Verification and response · 10:30–14:00

**Do:** In the staff window create an active "Practice Response Team" under Response teams. Search Incident reports for Mira's reference. Verify and assign the team. Ask Member 3 to refresh the resident detail — it should say **Responding**. Record a dated action remark ("Road inspected; exercise completed") and complete the assignment. Refresh Mira's screen again — **Resolved**. Point out the emptied pending queue.

**Say:** "The reference connects us to the exact report Mira submitted; I can read her location and description before acting. Staff can verify only, reject, or verify and assign. We have a team available, so I verify and dispatch in one action. The status the resident sees is derived from the assignments: while any team is assigned, the incident reads Responding — even if a second team already finished. Before completing, staff record what the team actually did; a status alone doesn't say that. Completing the last assignment resolves the incident automatically. The pending queue is empty again, but the resolved report stays in the incident statistics you'll see in the final report."

**Remember:** team catalog vs assignment vs action log; derived status; transaction.

**Practice before your slot:** run the whole loop twice; in rehearsal, assign two teams, complete one, and confirm the incident still reads Responding; try Reject on another pending report and see where it lands.

**Transition:** "People are safe, and the report is resolved. Now we manage where displaced families stay."

**If asked:** What if two teams are assigned? — All assignments must complete before automatic resolution. Does cancellation mean success? — No; with no active assignment a cancelled assignment leaves the incident Verified for staff follow-up. Why not store the team name on the incident? — One incident can need several teams, each with its own progress.

## 5 · Evacuation · 14:00–17:30

**Do:** Create an open "Practice Hall" in Paoay with a written address and capacity five. Open it, read the starting occupancy, select the Ramos household, check in both members, read "2 staying · 3 places remaining". Check Leo out individually. Read "1 staying · 4 places remaining" and the history showing both arrivals and Leo's departure time.

**Say:** "Knowing a household is affected does not tell us who actually arrived. Here staff select the people physically present — anyone absent is unchecked. Both arrive, so two places are occupied and three remain. Leo now leaves; I check him out alone, and Mira stays checked in. The occupancy number is not the household size — it is a count of open stays, people with an arrival and no departure. We have recorded two arrivals today, and that figure stays two even after checkout; arrivals and current occupancy answer different questions, which the final report will show side by side."

**Remember:** active stay (no checkout time), capacity, `SELECT … FOR UPDATE` row lock, all-or-nothing group check-in.

**Practice before your slot:** run the check-in and checkout twice; in rehearsal, create a one-place center and try to check in two people — verify nobody was added; try the walk-in tab and search before registering a returning person.

**Transition:** "Families are sheltered. The office also has to supply them — starting from the stockroom."

**If asked:** Can two operators claim the last place? — The second request waits on the center's row lock and rechecks the count; a form opened earlier reserves nothing. Unregistered person? — Walk-ins are searched first, then registered as a new walk-in identity; a returning walk-in gets a new stay, not a new person.

## 6 · Municipal relief inventory · 17:30–20:30

**Do:** Add "Food pack", unit pack, opening 18, minimum 3. Add "Water", unit bottle, opening 18, minimum 3. Open Relief history and show the two "Opening stock" movements.

**Say:** "This is the municipal stockroom, and it is municipal-wide, not per barangay. We count packs and bottles separately, because adding them together would produce a number nobody can use. The unit tells the next operator what a quantity means. Entering an opening quantity also creates a stock-in movement, so the history explains how the stock arrived — the next presenter will issue from this without making a separate deduction. The minimum is the point where a positive balance is flagged low; zero is shown as out of stock."

**Remember:** ledger (movements) vs balance; threshold; unit catalog; singular/plural duplicate-name check.

**Practice before your slot:** add both goods twice; search the history; try adding "waters" as a second water item and read the duplicate-name error.

**Transition:** "Stock is on the shelf. Now it moves to the affected family."

**If asked:** Why block "Water" and "Waters"? — Duplicate entries would split the apparent supply; the form compares common singular and plural variants. Is stock per barangay? — No, municipal. Who recorded a movement? — The signed-in staff account, saved with the movement.

## 7 · Relief distribution and receipt · 20:30–23:30

**Do:** Relief distribution → select the Ramos household, record **Leo** as the actual receiver, add two food packs and two bottles of water in one distribution, save. Open the receipt. Reopen both inventory items and read the balances: sixteen each.

**Say:** "Mira represents the household, but Leo is the person who actually collected the goods, so his name is recorded as the receiver. I'm issuing both goods on one receipt. Saving runs in a transaction: it checks each balance, deducts each item, and writes one stock-out movement per good — if either item lacked stock, the whole submission would fail and nothing would change. The receipt shows the household, the receiver, and each good on its own line with the unit. Notice the balances fell from eighteen to sixteen without anyone visiting the inventory page — that connection prevents double counting."

**Remember:** distribution header + line items; commit / rollback; per-good `FOR UPDATE` lock; movement per line.

**Practice before your slot:** run the distribution twice; in rehearsal, request more bottles than exist and confirm the entire distribution is rejected; compare the receiver with the representative.

**Transition:** "Goods delivered. The office also needs to talk to the whole community — and show what is happening where."

**If asked:** One receipt, two goods — is that two distributions? — No; the receipt is one header, counted once, and each good's quantity is summed from its lines. What if a good is deleted later? — The receipt keeps its own copy of the good's label, so history stays readable.

## 8 · Announcements, map and weather · 23:30–26:30

**Do:** Create "Practice Hall exercise update" (category Evacuation instructions), save as Draft. Refresh the resident Announcements page — nothing there. Publish. Refresh again — it appears; also point at the latest-notice line on the sign-in page. Open the community map and identify the flooding marker (Verified, has coordinates). Open the staff weather panel and name the source.

**Say:** "Staff need to communicate beyond one reporter. While this notice is a draft, residents cannot read it. Publishing makes it readable — and the newest published notice also appears on the public sign-in page, which is why we keep public-safe wording. On the community map you can see our reported flooding location: a marker appears only for reports that are verified or further along, not archived, and have coordinates. Residents never see the private household layer or anyone's contact number. Weather is a different kind of information: our server fetches PAGASA's published national forecast and the Northern Luzon regional advisory, extracts the line covering the Cordillera region, and caches it briefly. If the feed is unavailable, the page says so and links to PAGASA — missing weather data is not clear weather, and it never blocks local records."

**Remember:** Draft / Published / Withdrawn; revision counter; role-specific map query; external forecast via cURL.

**Practice before your slot:** draft → publish → refresh twice; open the map as staff and as the resident and compare layers; open Weather twice within a minute and mention it may reuse the cached copy.

**Transition:** "Everything the team did is now in the record. Our last presenter turns it into numbers."

**If asked:** Does the map predict flooding? — No; it displays recorded, eligible points. Does an outage stop check-ins? — No; the weather feed is separate from local records.

## 9 · Disaster reports, PDF and close · 26:30–29:00

**Do:** Return to the staff dashboard, open Disaster reports. Select today and Paoay. Read the filter labels first, then reconcile aloud: one affected household, one flooding incident (Resolved), two arrivals but one currently staying, one receipt, two packs and two bottles issued. Open the summary PDF in a new tab and match one figure against the screen. Hand the staff browser back to Member 1.

**Say:** "At the start every one of these numbers was zero, and you saw the action behind each one. The filter labels matter: I selected today and Paoay, so every figure is for that area and period. One household was registered as affected. Mira submitted one flooding report and the team resolved it. Two people arrived at the center during the period; one later checked out, which is why only one is staying now — arrivals count check-ins in the period, current occupancy counts open stays right now. Leo received two packs and two bottles on one receipt. Here is the generated PDF — the same figures in a portable office layout with the selected area and dates printed on it. It is our proposed format, pending the office's approval. The dashboard now reflects all eight modules working together."

**Remember:** COUNT / SUM / GROUP BY; period activity vs current snapshot; FPDF; archive vs permanent delete (show Archived records only if time allows).

**Practice before your slot:** run the report with the exact scenario numbers twice; generate the PDF twice and compare; separately, open an individual incident PDF so you can distinguish one case from the aggregate.

**If asked:** Why doesn't changing the start date change occupancy? — Occupancy counts open stays now; arrivals count check-ins inside the selected dates. Is the PDF an official municipal form? — No; proposed format pending office review.

## 1 returns · Staff accounts and logout · 29:00–30:00

**Do:** From the staff dashboard open Staff accounts. Search for `mdrrmo@gmail.com`. Point out the account status and the add-staff and reset options — do not actually reset during the live run. Log out, show the sign-in page, invite questions.

**Say:** "We began with an empty dashboard and one authorized staff account; you have now seen that account operate all eight modules. This page is where the office manages staff access: individual accounts, temporary passwords that must be changed at first sign-in, and deactivation that also ends live sessions. Resident enrollment, by contrast, belongs to the household workflow you saw earlier. I'll sign out to close the staff session. That concludes our demonstration — what would you like us to revisit?"

**Remember:** individual staff accounts, temporary password + `must_change`, `session_version`, role separation.

**If asked:** Why separate staff accounts? — Movements and distributions record which signed-in staff member entered them, and access can be revoked per person. What happens to a resident account when the member is deleted? — The enrollment and the resident account are removed with it.

## Rehearsal rules

- Assign real names to slots 1–9 and rehearse in order, with a stopwatch and real typing. Switch at the listed times even mid-sentence.
- If behind schedule, in order skip: optional browsing, the walk-in demo, the archive peek, extra map layers. Never skip: a save, a resident refresh, or Member 9's reconciliation.
- If a total differs from the script, check the barangay filter, the date range, and the saved entries before narrating — then say the correct number with its filters.
- Keep the staff window, the private resident window, the training image, and the scenario card ready. The resident's password is never shown on screen and never said aloud.
- End the timed demonstration before taking questions.
