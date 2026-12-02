# Atok MDRRM System · Stakeholder implementation plan

Base: main at 8176b35. Evidence: the team's December 1, 2026 stakeholder follow-up questionnaire, sections A–L, and the subsequent request to search for a specific location or landmark. The office accepted the eight modules, dashboard, weather display and existing incident and summary prints. Preserve those workflows as the baseline. The features below are planned; the questionnaire describes office practices, and the proposed interface and schema choices are team recommendations.

## 1. Search for a place on the community map · first implementation

**Deliverable:** One “Search a place or landmark in Atok” field and Search button in map/index.php for staff and residents. A place should be searchable even if no application record exists there. This first version is online. Offline operation remains unconfirmed.

1. Ask for 5–10 sample searches, including official names and local aliases. Use them to evaluate coverage; do not promise that every sitio is indexed.
2. Select a forward-geocoding service after checking its current terms for submitted searches, attribution, usage limits and availability in Atok. The existing picker uses reverse lookup for an already selected point; searching a name needs forward lookup. Use explicit submit, a modest result limit and a timeout. Keep any required private credential server-side.
3. Send only the typed public place name and area context. Restrict results to Atok using locality information and the existing approximate municipal boundary; document the limitation for edge locations. Display place name and locality so users can distinguish similar results.
4. On selection, zoom and show one temporary pin. Replace it on the next selection and clear it with the search. Preserve existing markers, role restrictions, layer controls and Show all Atok. Search never saves an incident or changes a record.
5. Support keyboard selection and narrow screens. Distinguish no match from service unavailable. Leave the main map usable if lookup fails. No new database table or form-picker change is needed for this phase.

**Accept:** Search a known landmark with zero operational records, disambiguate similar names, reject an outside result, clear a pin, and test keyboard, phone and network failure in both roles. Capture failed local aliases for office review. Decide on a local directory or offline imagery only if the office needs them.

## 2. Staff intake and response closure · questionnaire A, C, D

Extend incidents/add.php and the incident schema with SMS, Messenger and Radio intake alongside existing sources. Keep staff as encoder and the caller as the reported contact. Distinguish occurrence time from submission time so delayed radio reports are accurate. Agree on severity choices and who verifies counts. Allow affected and injured counts to be unknown; a confirmed zero is a different value. Preserve existing rows with missing new fields.

In incidents/view.php, use the final team update to record who confirmed containment and what action was taken. Confirm whether a post-incident report must be attached or referenced. Keep multiple-team status rules. Show verified figures on the staff report only after fields and labels are agreed.

**Accept:** Encode a delayed radio report, verify and assign two teams, complete one, then close with leader confirmation. Check timestamps, resident privacy, status history and staff PDF. Test unknown and zero separately.

## 3. Barangay situational report · questionnaire I

Add a small staff-only direct PHP page to create and retrieve dated SitReps. Use the supplied headings: Barangay, Date & Time, Weather, Roadlines, ComNet, Kuryente, Incidents, Preparedness activities/response. Confirm the intended wording and units with staff. Store the reported observations as a dated record so a later weather update cannot rewrite yesterday’s conditions. Reuse the existing A4 PDF layout and staff-only export pattern. Keep the accepted incident and disaster summaries available.

**Accept:** Save two updates from one barangay, retrieve each by date and reproduce its original contents in PDF. Verify a resident cannot open the page or its export. Ask which additional documents staff still prepare by hand; a full RDANA form requires a sample and agreed fields.

## 4. Relief acknowledgment receipt · questionnaire G

Extend relief_distribution.php. Capture actual receiver, address/sitio and family size at issue, distribution date and location, goods, quantities and issuing staff. Reuse current stored values where available. Use a written distribution location; add no relief-point catalog. Discuss whether RDANA assessment, displacement or evacuation registration should be recorded as the basis for eligibility. Keep eligibility decisions with staff.

Provide a staff acknowledgment PDF with signature/thumbmark space. Confirm whether the office retains signed paper or needs a restricted proof photo or signed scan. Agree access and retention before storing evidence. Preserve receipt snapshots when a household changes. Keep line items, deductions and movement history in one transaction.

**Accept:** Issue multiple goods, reprint after changing the household, and verify the original receipt details. A stock shortage must leave no partial receipt or deduction. Older receipts must identify unavailable snapshot values honestly.

## 5. Perishable inventory · questionnaire F

Keep the municipal inventory, stock warning labels and movement history. Classify food/non-food and identify which goods require expiry tracking. Record expiration per delivery batch so the same good can have two expiry dates. Ask MSWDO/staff for warning lead time, handling of expired stock and batch issue order. Use the existing stock-in and distribution pages; lock and update batch quantities and catalog balances together. Plan reconciliation for existing stock whose expiry is unknown.

**Accept:** Receive two batches with different dates, flag only the due batch and keep batch totals aligned with municipal stock through stock-out, rollback and corrections. Demonstrate warnings separately from low-stock indicators.

## 6. Household and evacuation information · questionnaire B, E, G, K

Confirm the operational minimum before extending households/form.php, households/member.php and evacuation/view.php. First candidates are optional sitio/purok, head versus representative, age information, sex and individual assistance needs. Agree whether date of birth or age as of registration is appropriate. Reuse registered details at check-in and count actual arrivals. Agree labels for transient, visitor and unregistered walk-ins. Preserve individual checkout and returning-person history.

Review civil status, medical needs, housing construction, hazard exposure, livelihood, animals and vehicles field by field with the office. Record who uses each field, why, who can view or print it and how long it is retained. Keep sensitive details away from resident map/search results. Manual vulnerability assessments remain staff decisions.

**Accept:** An existing household remains editable with unknown values. Staff register a returning walk-in and a partial household without repeated data entry. Duplicate check-in and capacity protection still work. Verify sensitive fields using staff and resident sessions.

## 7. Dashboard, weather and communications · questionnaire H–L

Retain the accepted dashboard and PAGASA forecast/advisory links. Show staff a sample of the requested temperature, rainfall amount or probability, wind speed/direction, humidity, cyclone and flood warnings only after verifying source coverage, observation or forecast time, units and permitted access for each. Distinguish regional bulletins from local measurements and missing readings from zero. Have staff rank additions before coding. Keep website announcements alongside radio, SMS and other existing channels.

**Accept:** Weather outages leave local work usable. A staff member can encode a call or radio message with a written landmark and find it later even when map tiles are unavailable. Confirm whether the office has access to the application server during an internet outage; online hosting and office LAN hosting behave differently.

## 8. Database upgrades, acceptance and staff handoff

For every schema-changing phase, update the single fresh-install website.sql and provide a versioned upgrade procedure for existing installations. Back up before applying any upgrade. Avoid assigning guessed demographic details, historical quantities or occurrence times to old records. Keep this branch on direct PHP pages, PDO prepared statements, session guards and the existing PDF and map components.

Test fresh and upgraded fictional databases, staff/resident/anonymous access, printed/list parity, phone layouts, batch stock consistency and archived history. Record expected result, actual result, fix and recheck per phase. Ask staff to rehearse one scenario: radio intake → locate landmark → dispatch → evacuation → relief acknowledgment → SitRep. Collect sign-off on terminology, output layout, privacy/access rules and training needs before real records are entered. Update the presentation branch after features pass and label pending items explicitly.

**Release order:** Deliver map search independently. Review intake and the SitRep next, then receipts and expiry tracking. The minimal age/sex and walk-in arrival fields in this implementation remain subject to office review; do not extend sensitive registry fields or weather measurements without validation. Track each phase as planned, implemented, tested and office-reviewed separately.

### Phase 1–2 implementation and checks · December 1, 2026

Existing installations: back up the selected database and run database/upgrade-incident-intake.sql once before deploying these pages. Fresh installations use database/website.sql alone. Original occurrence time, counts, severity and closing leader stay unknown for old records.

Photon's public service permits moderate use and has no guaranteed availability ([provider policy](https://github.com/komoot/photon#demo-server)). The search uses explicit submissions, five results, a seven-second timeout, Philippine results inside the approximate outline, and OpenStreetMap attribution. Live bounded queries returned Sayangan, Englandad, Paoay, Sakura Park and Northern Blossom Flower Farm. Paoay returned multiple candidates; locality and coordinates help distinguish them. Approximate boundaries can exclude edge landmarks. Coverage and service availability may change.

Isolated MySQL fresh import and upgrade succeeded. Staff encoded a delayed radio report with zero injured and unknown affected. A two-team exercise stayed Responding after the first completion, rolled back a final completion missing its leader, and resolved after named confirmation. A resident could not open the staff intake. Browser tests used staff desktop (1280px) and resident phone width (375px), with controlled provider responses for duplicate names, an outside point and an outage; keyboard selection and clearing passed. Live provider coverage was checked separately. Severity terms, verified counts and mandatory post-incident attachments/references await office confirmation; intake figures are staff-only and omitted from PDFs.

### Phases 3–4 · implementation and MAMP checks

For an existing installation that has the incident-intake upgrade, back up first and import database/upgrade-sitreps-receipts.sql once. Fresh installations use website.sql alone. Open Staff dashboard → Barangay SitReps for dated local observations. The supplied headings are retained as free text pending office agreement on terminology and units. Relief distribution requires a written issue location. Family size is the count of active, non-archived registered members at issue. Issuing staff, address, item names and units are copied at issue inside the same transaction. Older receipts label missing snapshots. The PDF provides space for a paper signature or thumbmark. Eligibility rules remain unchanged pending office review of assessment evidence and retention requirements.

MAMP acceptance used two different observations in Paoay, date-filtered retrieval, extracted PDF text, and resident denials. A fictional two-item issue with one short line rolled back both balances, the receipt and movements. A successful issue reduced both balances, and its reprinted receipt retained the original household address and size after the registry changed. Resident receipt export was denied.

### Phase 5 pilot and Phase 6 field review

Upgrade existing installations with database/upgrade-batches.sql once after backing up. New installs use website.sql. Existing goods remain unclassified with tracking off until staff review each one. Enabling expiry tracking moves the existing balance into an unknown-date batch, which is unavailable for distribution. Staff physically count and date each lot on Edit good and use Assign verified expiry until all unknown quantities are accounted for. Reconciliation changes neither the total balance nor past movements. Tracking remains enabled thereafter.

Provisional classroom settings pending MSWDO confirmation: 30-day warnings, earliest eligible expiry first (ID breaks ties), usable through the printed expiry date. Unknown and expired batches cannot be distributed. Staff can select a specific batch and record a reasoned stock-out adjustment for a disposal/correction. A mistaken delivery date with actual stock can be corrected with an explained stock-out of the specific lot and a corresponding stock-in using the correct expiry. Reconcile both entries against the physical count. These are proposed pilot procedures, not office approval to dispose of goods.

MAMP checks: received two deliveries with different expiry dates, checked due versus within-date labels, issued across both batches, rejected an excessive issue, recorded a stock correction and reconciled part of an unknown batch. Staff could consult existing household details while selecting arrivals. Partial arrival, capacity block, checkout, returning walk-in and resident access checks passed.

#### Office decision worksheet before collecting new resident details

Proposed uses and access below require office review. Retention periods and print permissions are **undecided for each row**. Ask the office records custodian to specify a period, disposal procedure and authorized recipients before enabling collection or export. Keep these fields out of map search and resident responses.

| Field | Proposed operator and purpose | Decision |
|---|---|---|
| Sitio/purok | Registry and evacuation staff locating households | Confirm optional terminology and whether address alone suffices |
| Head of household | Registry staff identifying the head separately from the contact representative | Confirm selection rules |
| Age | Registration and evacuation staff identifying assistance needs | Choose age recorded with date or date of birth |
| Sex | Registration staff for approved demographic summaries | Confirm necessity and choices |
| Assistance needs | Registry/evacuation staff arranging practical assistance | Agree minimum categories and visibility |
| Transient, visitor, unregistered | Center staff recording circumstances of an arrival | Confirm wording and whether category varies by stay |
| Civil status | Registry staff only if an identified eligibility decision uses it | Identify decision first |
| Medical details | Authorized care personnel coordinating specific assistance | Confirm whether an assistance flag suffices |
| Housing construction | Assessment staff evaluating damage | Confirm assessment form and timing |
| Hazard exposure | Staff recording a manual assessment | Confirm categories and source |
| Livelihood | Recovery staff planning aid | Confirm recovery workflow |
| Animals | Evacuation staff arranging transport or shelter | Confirm need and minimum detail |
| Vehicles | Logistics staff planning transport support | Confirm necessity and access |

### Phase 7–8 handoff status

**Phase 7 — paper/radio fallback and later entry implemented; additional measurements remain gated.** The application does not work offline. Staff can print a paper intake worksheet while the application is reachable, record a report through the approved office radio/paper process during an outage, then enter it later with the office-received time distinct from occurrence time and system-entry time. Written locations remain required; coordinates are optional. Staff can search locally by reference, type, location or description. The staff weather page continues to identify its forecast as the Cordillera Administrative Region and its rainfall advisory as Northern Luzon, links to PAGASA, and reports when either feed is unavailable. Website announcements remain an additional channel. No new weather measurements are included in this change.

Temperature, precipitation amounts/probabilities, wind, humidity, and expanded cyclone or flood measurements are **not implemented**. Before adding them, staff must rank the requested values and review each source's Atok coverage, observation/forecast time, units, outage behavior and permitted use. Do not interpret a missing reading as zero. The questionnaire says the office has stable internet; access to an office-hosted application during an internet outage remains unconfirmed.

**Phase 8 — implementation handoff expanded; office sign-off remains outstanding.** Fresh installs use `database/website.sql`. Existing installations must be backed up and upgraded once, in order, using `database/upgrade-incident-intake.sql`, `database/upgrade-sitreps-receipts.sql`, `database/upgrade-batches.sql`, and `database/upgrade-operations-review.sql`. The last migration adds optional person age/sex fields, a category snapshot on each walk-in evacuation stay, office-received time, closure confirmations/report reference, and receipt eligibility-basis snapshots; old values remain NULL. The intended rehearsal and expected outcomes are in `TEST-WALKTHROUGH.md`. Do not re-import the fresh-install schema over populated data.

Final-team resolution now records whether the hazard is contained, affected people have been assisted or transported, the area is safe, and the post-incident report reference/title; the leader remains required. Relief receipts can snapshot the staff-recorded assessment basis without deciding eligibility, and signed receipts remain paper-only. Optional age and sex fields and walk-in categories are staff-facing only, unknowns remain blank, and new values are not added to resident/map/PDF outputs.

The staff scenario (Radio report → landmark → response → evacuation → relief receipt → SitRep) can be rehearsed with fictional records. A review-ready, unpublished privacy notice draft is in `submission/privacy-notice-draft.md`. Training, unfamiliar-staff observation, office approval of labels and print layouts, privacy/access and retention decisions, the paper-record procedure, and release sign-off have not been completed. Do not enter real records until the municipality reviews the fields, notice, access model, retention, paper handling and training arrangements.

### Optional household profiles for office review

Staff may record sitio, a household head independent of the representative, housing, livelihood, transport or animal support, and assessment source/date. Member civil status and practical assistance notes are optional. Keep uncollected values blank. The household assessment records whether needs were reviewed. Use fictional examples until the office approves field purposes, labels, access and retention. New profile details are restricted to staff screens. A new relief receipt also retains the address and sitio at issue.

Staff can revise reported severity and counts with a source and reason. Changes retain the prior and updated values, staff identity and time. Blank counts mean unknown, and zero is a confirmed count. The separate assessment history is staff-only. Expiry attention can be browsed ten batches at a time with separate expired, due and unknown labels. The 30-day warning remains provisional.
