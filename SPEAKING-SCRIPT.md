# Nine-member live demonstration · 30 minutes

Use the website throughout. Each time slot includes typing, saving, checking the result, and handing over the browser. Q&A follows minute 30. One person keeps time. Leave staff signed in in the normal window and use a private window for the resident. Never project the resident’s temporary password. Use fictional names, contact details and a harmless training image under 2 MiB. Before class, rehearse on a separate database. For the assessed run start again with a fresh import, one staff account and no operational records.

## What everyone should know

Our client is the MDRRM Office at the Municipality of Atok. Our source for the visit and feedback is the team’s interview on November 17, 2026. The office accepted the eight modules, emphasized the dashboard, and requested weather information and printing. The geographic boundary and report format still need final office validation. Do not call a classroom report an approved municipal form.

This is direct-page PHP. A form sends a request to a PHP page, the page checks the session, role and submitted values, and PDO reads or writes MySQL using prepared statements. A redirect after saving brings the user back to a usable page. Bootstrap styles the interface, Leaflet displays map points, and FPDF produces a separate PDF. A staff login represents the administrative and operational functions. A resident login is linked to an enrolled member. Personal records are restricted. Internal IDs keep links stable when names change. A transaction either saves all parts or rolls them back. Archive hides an entry from active use. Permanent deletion removes the original eligible archived row, while history labels allow earlier records to remain readable.

Our example crosses modules: one affected household, two members, one flooding report, one team, one center with five places, and one receipt. Forecasts describe a regional area. A pin shows a reported location. Neither establishes that a particular household is safe or unsafe. If asked for a figure, name its unit, time period and barangay filter before giving the number.

## 1 · Stakeholder and staff sign-in · 00:00–02:00

**Do:** Use one sentence for the client (about 10 seconds). Sign in, open the staff overview and point out the empty pending queue and occupancy. Keep the window open.

**Say:** “Our client, Atok’s MDRRM Office, prioritized the dashboard and requested weather information and printable reports. I’ll sign in as staff and show where an operator starts. Right now we have one staff account. There are no households, incidents, or evacuees. A zero here tells us what is in this database today. It makes no claim about actual conditions in Atok. Watch what happens to these same numbers as the next eight presenters work.”

**While showing the screen, say:** “I’ll open the pending reports list from the dashboard. It is empty. When Mira submits her report, this same list will give staff a review action.”

**Remember:** session, password hash, staff role, dashboard count. **Teacher Q:** Is that a Gmail sign-in? **A:** The email identifies a local account. PHP verifies its password against a stored hash. **Q:** Who can create a resident login? **A:** Staff enroll a registered member after verifying residency.

## 2 · Household registry and enrollment · 02:00–07:00

**Do:** Add a Paoay household at “Practice Lane near Sayangan,” mark it Affected, enter fictional emergency contact Mira Ramos and 09000000001, select the appropriate manual assessment, and save. Add active members Mira Ramos and Leo Ramos. Select Mira as representative. Enroll Mira with mira.ramos@example.org and the fictional mobile number. Privately pass her temporary password to Member 3.

**Say:** “A household is our common reference for evacuation and relief. I’ll enter the barangay, landmark, emergency contact and registry reason once. I’m marking this household affected for our exercise. Vulnerability is a staff assessment, so I select only what our scenario supports. Here are the two people registered at this address. Selecting Mira as representative gives staff a familiar name to search. The household still has its own internal identity. If the representative changes, the record of where this family stayed can still be found. I’ve verified our fictional resident and issued her account. She can now report directly.”

**While showing the screen, say:** “Notice that I can select a representative from the saved members. That keeps the representative connected to a real member when staff search for this family later.”

**Remember:** primary key, member-to-household relationship, prepared INSERT, enrollment. **Q:** Is the member count typed in? **A:** It comes from member records. **Q:** Can two people share a name? **A:** Yes. Their member identities are separate.

## 3 · Resident reporting · 07:00–10:30

**Do:** Sign in as Mira in the private window, set a personal classroom password, open Report an incident, choose Flooding and Paoay, enter the landmark, select a nearby valid pin, describe “Training exercise: water across the road,” and attach the prepared training image. Save, open My reports and read the reference aloud.

**Say:** “This is Mira’s first sign-in, so she chooses her own password. Her dashboard leads directly to reporting. Her contact details are already available; a callback number can be corrected for this incident. I’m entering a written landmark so staff have a usable description even if tiles are unavailable. The photo gives staff additional context. After submitting, I receive a reference and see Pending. That tells me the office has a record to review. I’ll give this reference to our staff presenter and keep this window available so we can check the update.”

**While showing the screen, say:** “I can type the landmark before using the map. The pin adds a location staff can see, while the written description still explains where help is needed.”

**Remember:** POST, ownership, upload MIME validation, protected image access. **Q:** Could another resident open this image using its URL? **A:** The server checks authorized access to the incident. **Q:** What if GPS fails? **A:** Enter the written location and submit without a point.

## 4 · Verification and response · 10:30–14:00

**Do:** In the staff window create an active “Practice Response Team.” Return to the pending report and verify and assign the team. Refresh Mira’s report. Record completion with a dated action remark, e.g. “Road inspected; exercise completed.” Refresh again.

**Say:** “The reference connects us to the exact report Mira submitted. Staff can verify only, reject, or verify and assign. Here we have a team available, so I can verify and dispatch in one action. On Mira’s screen the report now reads Responding. I’ll record what the team actually did before completing its assignment. With this single assignment complete, Mira sees Resolved. The pending queue no longer contains this incident. A resolved report remains part of the incident statistics.”

**While showing the screen, say:** “Watch the status text on the resident screen when I refresh. Mira can see the result of dispatch without seeing the staff controls.”

**Remember:** assignment, action history, derived status, transaction. **Q:** What if two teams are assigned? **A:** An active assignment keeps the incident responding. All must complete for automatic resolution. **Q:** Does cancellation imply success? **A:** No. With no active assignment, a cancelled assignment leaves the incident verified for staff follow-up.

## 5 · Evacuation · 14:00–17:30

**Do:** Create an open “Practice Hall” in Paoay with a written address and capacity five. Select the Ramos household, check in both members, then check Leo out individually. Read the occupancy before and after.

**Say:** “Knowing that a household is affected does not tell us who arrived at a center. Here staff select the people physically present. Both arrive, so two places are occupied and three remain. Leo is now leaving. I check out Leo alone, and Mira remains checked in. That gives us one staying and four places available. We have recorded two arrivals today. Those figures answer different questions, which you’ll see again in the final report.”

**While showing the screen, say:** “I’ll compare the two names in the stay history. Leo has a checkout time; Mira still has an open stay. That explains the number on the center card.”

**Remember:** active stay, capacity, row lock, transaction. **Q:** What if both people cannot fit? **A:** The group submission fails as a whole. **Q:** How about an unregistered person? **A:** Staff search returning walk-ins before creating a new walk-in record.

## 6 · Municipal relief inventory · 17:30–20:30

**Do:** Add Food pack, unit pack, opening balance 18, minimum 3. Add Water, unit bottle, opening balance 18, minimum 3. Open relief history to show the opening entries.

**Say:** “This is the municipal stockroom. We count packs and bottles separately so staff can issue the right quantity and unit. An opening quantity also creates a movement entry. That means the next staff member can explain how this stock arrived. The minimum is the point where a positive balance needs attention. A zero balance is shown as out of stock. We have eighteen of each available. I’ll hand these two items to distribution without making a separate stock-out.”

**While showing the screen, say:** “The unit selector tells the next operator whether a quantity means bottles or packs. I’ll point to the unit alongside each balance.”

**Remember:** catalog, unit, stock movement, threshold. **Q:** Why avoid Water and Waters? **A:** Duplicate names can split the apparent supply. The form checks common singular and plural variants. **Q:** Are stocks per barangay? **A:** This inventory is municipal.

## 7 · Relief distribution and receipt · 20:30–23:30

**Do:** Select the affected Ramos household. Record Leo as actual receiver. Add two food packs and two bottles to one distribution. Save, open its receipt, and verify both inventory balances.

**Say:** “Mira represents the household, but Leo is collecting the goods. Recording his name separately tells us who actually received them. I’ll submit both items together. The receipt shows the receiving household and the quantities issued. Each inventory balance has fallen from eighteen to sixteen. Staff do not have to repeat the deductions on the inventory page. That connection helps avoid double counting.”

**While showing the screen, say:** “The receipt puts both goods on separate lines under one receiver. I can check what Leo collected without opening each inventory item.”

**Remember:** distribution header, line items, commit, rollback. **Q:** If only one item has enough stock, is it issued anyway? **A:** The whole distribution fails and neither balance changes. **Q:** Does a newly created Water item inherit earlier issues? **A:** No. The receipt retains its original item identity and historical label.

## 8 · Announcements, map and weather · 23:30–26:30

**Do:** Create “Practice Hall exercise update,” save as draft, then publish. Refresh the resident Announcements page. Open the community map, find the published-eligible flooding point, and show the weather source on the staff dashboard.

**Say:** “Staff also need a way to communicate beyond one reporter. While this notice is a draft the resident cannot read it. Now I publish it and refresh Mira’s page. She can read the update. On the community map we can see our eligible reported location. A resident does not receive the private household layer or the reporter’s contact number. Weather is another source of context. The weather page identifies PAGASA and the regional area covering Atok. If the feed is unavailable, we can follow the official link and continue working in the local modules.”

**While showing the screen, say:** “I’ll compare the draft on the staff screen with the resident notices, then publish and refresh so you can see when the notice becomes readable.”

**Remember:** publication status, role-specific query, Leaflet marker, external forecast. **Q:** Does the map predict flooding? **A:** It displays recorded points. **Q:** Can an outage stop a staff check-in? **A:** The weather feed is separate from local evacuation records.

## 9 · Disaster reports, PDF and close · 26:30–29:00

**Do:** Return to the staff dashboard and Disaster reports. Select today and Paoay. Show one affected household, one flooding report, two arrivals, one currently staying, and two of each relief item issued. Open the summary PDF in a new tab and compare its filters and figures with the screen. Hand the staff browser back to Member 1.

**Say:** “At the beginning all these records were empty. We can now explain each figure by pointing to an action you saw. One household was registered as affected. Mira submitted one flooding report, and the team resolved it. Two people arrived at the center during the period. One later checked out, which explains why only one is staying now. Leo received two packs and two bottles on one receipt. The period filter describes activity during the selected dates. Current occupancy and current affected-household figures describe the present state. Here is the generated PDF with the selected area and reporting dates. It gives staff a portable copy of the same summary. The dashboard now reflects the work of all eight modules. I’ll hand back to our first presenter to show who can operate this system.”

**While showing the screen, say:** “I’ll read the selected dates and barangay before opening the PDF. Those labels tell the reader exactly which records the totals describe.”

**Remember:** COUNT, SUM, GROUP BY, date filter, current snapshot, FPDF. **Q:** Why does changing the start date leave current occupancy unchanged? **A:** Current occupancy counts open stays now; period arrivals count check-ins inside the selected range. **Q:** Is the PDF an approved office form? **A:** It is the project’s proposed format pending office review.

## 1 returns · Staff accounts and logout · 29:00–30:00

1. From the staff dashboard open **Staff accounts**.
2. Search for the initial staff email. Point out the account status and the option to add staff. Leave the single classroom login available.
3. Log out, show the sign-in page, then invite questions.

**Say:** “We began with an empty dashboard and one authorized staff account. You have now seen what that account can do across eight modules. This final page is where the office manages staff access. I can find a staff account, edit it or issue a temporary password. Resident enrollment belongs to the household workflow you saw earlier. I’ll sign out to close this staff session. That concludes our demonstration. What would you like us to revisit?”

**Teacher Q:** Why have separate staff accounts? **A:** Actions such as stock movements can record which signed-in staff member entered them. An office can issue individual credentials and deactivate access when someone leaves.

## Rehearsal check

Assign actual names to slots 1–9. Run a stopwatch with real typing; switch presenters at the listed times. If behind, skip optional browsing and preserve the saves, resident refreshes and final reconciliation. If a total differs, check the barangay, dates, status and saved entries before narrating it. Keep a second browser session, the training image and local server ready. End the timed demonstration before taking questions.
