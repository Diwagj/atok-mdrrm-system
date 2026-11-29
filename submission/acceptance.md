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
