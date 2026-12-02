# Acceptance and handoff

Test data came from isolated MAMP databases. Existing municipal records were not used.

| Check | Result and recheck |
|---|---|
| Installation | Imported the single `database/website.sql` file into a disposable MySQL 8.0.46 instance. Verified 12 synthetic households, incidents, centers, goods and announcements, all 12 household map points, and the active staff account/password through PDO. The configured MAMP MySQL service was unavailable, so browser sign-in against that local service was not checked. |
| Exports | The earlier copy opened an HTML page. The replacement returns a downloadable A4 PDF. Extracted the incident reference and generation time from downloads; staff received response history, residents received their own copy only. Another resident received a 404. The filtered summary contained two packs and two bottles for the seeded Paoay distribution. |
| Weather source | The dashboard displays PAGASA’s forecast for the rest of the Cordillera Administrative Region, which includes Atok, Benguet, and the Northern Luzon rainfall advisory. Source links remain available; display depends on PAGASA page availability and format. |
| Operational safeguards | Two independent sessions competed for the same last evacuation place. One succeeded. Duplicate and over-capacity group arrivals left occupancy unchanged. An insufficient second distribution line rolled back the first deduction and the receipt. |
| Roles and workflows | Exercised account reset/deactivation, household enrollment, private image/report access, response completion, individual checkout, municipal stock history, announcement publication/withdrawal, filtered dashboards, summaries and map privacy. |
| Responsive layout | Checked visible primary actions on the staff dashboard and eight module entry pages at 390 and 1280 pixels. The incident picker also passed side-by-side desktop and stacked phone checks. |
| Navigation | Checked filtered pagination, link destinations and blocked deletion of linked teams and households. |
| Acceptance environment | The first fresh-install check returned HTTP 503 with MAMP MySQL stopped. Started MySQL and repeated the import and login checks successfully. |

## Uncoached teammate exercise

For staff-only testing, give a teammate the local demo login listed in README.md and ask them to review a synthetic incident, inspect center occupancy, issue or receive inventory, and open the disaster report. To test resident-only workflows, first enroll a synthetic household member through the staff interface and use the newly issued resident account. Observe without directing them and record the first label or step they struggle with. All records from the one-file import are fictional and marked TEST ONLY.

## Decisions for office review

The team's visit record identifies the MDRRM Office, Atok, on 17 November 2026. The team reports approval of the eight proposed modules, a dashboard priority, and requests for CAR weather and printable reports. The sample report supplied by the team informed the PDF layout. Confirm office branding, print headings, signatories, and the municipal boundary with the office. Use an interview photograph only after confirming display permission. A timed team rehearsal, direct observation of an unfamiliar teammate, and office approval remain pending.

## Review fixes · 28 November 2026

- Open one notice in two staff sessions. Publish in the first, then save or withdraw from the stale form. Both stale actions were refused and the current notice reloaded.
- Issue supplies from a synthetic household and verify the distribution summary. The repository now ships a fresh-install test import only; existing databases require a separately managed upgrade process and must not be re-imported with `database/website.sql`.
- Open Print incident report in each role and Print disaster summary with a barangay filter. Checked the A4 output and the inline PDF response; private response remarks appeared only on the staff copy. Use the PDF viewer’s Print control.
- Rechecked the eight-module suite, including simultaneous arrivals, failed stock deductions, resident ownership, and map privacy. Primary actions on the module entry pages passed browser checks at 390 and 1280 pixels.

## Review of review-simplify-audit · 29 November 2026

Started from commit `370ce12`. Imported `database/website.sql` into a disposable MySQL 8 database and used the real PHP page URLs with separate anonymous, staff and resident sessions. The checks used fictional records.

| Area | Result of this run |
| --- | --- |
| Household registry and access | Created an affected household, added its representative, searched by member name, enrolled the resident and changed the temporary password. An attempt to restore an already-active account now leaves its password intact. Linked household deletion was blocked. |
| Incident and response | Submitted a resident incident, searched by description, verified and assigned it, then completed the assignment. The resident PDF showed Resolved and omitted the staff remark. Access to another submission's PDF and image was denied. Invalid image content was rejected, and a valid PNG was retrieved intact. |
| Evacuation | Checked in a household member, submitted the same arrival again, verified there was exactly one stay, and checked the person out. |
| Relief | Added a good with 18 units. Issuing two left 16. An excessive issue left 16 and created no extra receipt. Receiving three and recording a correction returned the balance to 16. A malformed movement date did not change stock. |
| Announcements | Published a fictional notice, verified it on anonymous sign-in, withdrew it and verified its removal. |
| Analytics | Compared pending and responding cards with independent SQL counts and filtered incident lists. Opened the filtered household registry, inventory attention list, a second registry page, an empty incident search, a historical date range and the Paoay summary PDF. |
| Map, weather and layout | Verified the Paoay resident map response contained only public fields and excluded households. The staff response included household markers. The weather page loaded. Ten staff pages had no horizontal page overflow at 390 and 1280 CSS pixels in Brave; saved map markers rendered at both widths. |

### Course alignment and remaining decisions

The reviewed Git revision contains no tracked ALL directory. The local WEBSYS ALL course collection supplied the reference materials. Units 1–2 and FG Labs 1–2 cover PHP forms and CRUD. The login exercise demonstrates sessions and role redirects. Unit 4 and MG Lab 2 support prepared PDO queries, Unit 3 and MG Lab 1 cover classes, and Unit 5 covers security. The application follows direct PHP pages with shared sessions and PDO. Leaflet, the office PDF library, and PAGASA page parsing are feature-specific additions. Database transactions protect related writes during arrivals and relief issues.

The final assessment's role criterion lists System Administrator, LGU/Office Personnel, Inspectors/Officers and Residents/Applicants, with merged roles listed as a possible deduction. This branch intentionally implements staff and resident access. The tested workflows support a classroom demonstration; acceptance of that role mapping remains unresolved. Live PAGASA bulletin accuracy, device GPS permission prompts, and simultaneous submissions were not independently rechecked in this run. The boundary, signatories and live-use account/data setup still require office review.

## Stakeholder phases 7–8 release status · December 2, 2026

This status distinguishes repository behavior from office approval and from tests not run during this handoff. The earlier phase 1–6 MAMP checks above are evidence reported in the implementation conversation; they were not repeated as part of this phase 7–8 documentation update.

| Phase/check | Expected result | Actual result / status | Fix and recheck |
|---|---|---|---|
| 7 · Existing weather display | Identify the geographic scope and PAGASA source; unavailable content must not be presented as a local reading or zero. | Code inspection confirms a CAR forecast label, a Northern Luzon advisory, official PAGASA links, and explicit unavailable states. Live source accuracy was not rechecked. | No code change. Live PAGASA content and source timing require an online acceptance check. |
| 7 · Radio intake without map tiles | Save a staff report with a written landmark and no coordinates; retrieve it later without the external map. | Radio intake, required written location and optional coordinates are implemented. Staff incident search now matches reference, type, location and description locally; the query was checked against a fictional radio record in the disposable schema test. Browser network-block rehearsal is documented but not run here. | Run the outage rehearsal in `TEST-WALKTHROUGH.md` before release. |
| 7 · Requested weather measurements | Only show measurements with verified source coverage, timestamp, units and office-ranked priority. | Not implemented: questionnaire lists requested values but does not rank them or approve individual data sources. | Obtain staff ranking and verify each proposed source before implementation. |
| 8 · Fresh install and schema upgrades | Fresh schema works; upgrades preserve existing records and run once in documented order. | Earlier test: imported the fresh schema and base `8176b35` schema into separate disposable MySQL databases and applied the three earlier upgrades; required objects were present and the seeded staff row remained. Latest test: fresh schema and `upgrade-operations-review.sql` against the pre-change `HEAD` schema both passed in separate disposable databases. Confirmed all new migration fields are nullable, an existing walk-in remains intact with unknown demographics, per-stay categories retain history on both paths, the seeded staff account remains, and both test databases were dropped. | Schema checks passed. Browser-level workflow, PDFs, phone layout, archived history and office rehearsal still require their separately documented acceptance checks. |
| 8 · Staff handoff and sign-off | Rehearse the full fictional workflow and obtain approval for terminology, outputs, privacy/access, retention and training. | Rehearsal steps are documented; staff exercise and office sign-off remain pending. The minimal optional age/sex and per-arrival walk-in category fields are implemented but not approved for operational collection. | Run with office staff, record corrections and recheck them. Do not claim office approval or collect real records before authorization. |

### December 2 follow-up on c8ec95d

- **Install and upgrade:** Imported website.sql on isolated MySQL, then separately imported base 8176b35 and applied all four README migrations in order. Compared table/column names, types and nullability; matched. Used the upgraded database for the outage rehearsal. No office database was altered.
- **Outage and print parity:** Disabled PHP cURL and blocked external HTTPS in Brave. At 390 px staff opened Weather, saw unavailable messaging, saved a Radio incident using only “Practice footbridge”, then found it by that landmark. The filtered incident list and its single-entry PDF contained the same reference. This exercises the local-server-reachable case. The previous search limitation was fixed in 9c7ef7c and browser recheck passed.
- **Permissions and layout:** Anonymous staff URL redirected to login. Resident SitRep request returned 403. Tested the 390 px staff list and 1280 px resident landing page for page overflow. Earlier MAMP checks cover resident phone-width map/picker behavior.
- **Batch and history:** In a rollback-only database check, created dated batches of 3 and 5, rejected an issue of 9, rolled it back, then issued 8. Both batches and catalog closed at zero; after archiving the good its three movement rows joined to historical labels. This was a data-layer check; prior MAMP tests cover the staff forms.
- **Office decision:** Regional PAGASA links retained; the dated model sample is a review artifact. Office LAN access, metric priorities, rehearsal and signatures remain unverified. See [office rehearsal](office-rehearsal.md).
