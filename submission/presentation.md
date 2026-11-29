# Nine-member live demonstration

30 minutes including live actions. Q&A follows. Import database/website.sql into a fresh local MySQL database and sign in using the demo staff credentials in README.md. For resident workflows, enroll one of the synthetic household members and sign in with the issued resident account. Use separate browser profiles and keep a signed-out window available.

## ATOK MDRRM SYSTEM  /  MEMBER 1 · 00:00–00:35 — Atok MDRRM System for Atok

We visited the Municipal Disaster Risk Reduction and Management Office in Atok on 17 November 2026. Today we will follow one household through a fictional incident, evacuation and relief issue. Open separate staff and resident browser sessions before starting.

## ATOK MDRRM SYSTEM  /  MEMBER 1 · 00:35–01:10 — The stakeholder visit

Our team presented all eight course modules. The staff approved the proposed modules, and the team reports that the head also approved the project. The office kept our contact details for further suggestions. Show a classroom-cleared visit photograph here if available.

## ATOK MDRRM SYSTEM  /  MEMBER 1 · 01:10–02:00 — What staff asked to see

The staff emphasized the dashboard and asked for weather information and printable reports. The staff dashboard shows a concise PAGASA forecast summary and links to a dedicated Weather page with the Cordillera forecast area that includes Atok, Benguet, and the Northern Luzon rainfall advisory. Source links are available for the full bulletins.

## ATOK MDRRM SYSTEM  /  MEMBER 1 · 02:00–04:00 — Read the fictional database records

Open database/website.sql at the synthetic household and member inserts. Records are fictional and marked TEST ONLY. In config.php show how PDO opens this local test database. The test import supplies a staff account; enroll a synthetic member to create a resident login.

## ATOK MDRRM SYSTEM  /  MEMBER 2 · 04:00–07:15 — Plain PHP modules and household registration

Open Households and search for TEST ONLY. Open a synthetic household and enroll one of its members. In households/form.php follow one address from POST to the prepared statement. In households/enroll.php show the member-to-account link and hand over the generated temporary password privately.

## ATOK MDRRM SYSTEM  /  MEMBER 3 · 07:15–10:45 — Submit an incident as a resident

In the enrolled resident window open Report an incident. Enter a clearly synthetic training report and submit it. In incidents/add.php point to the signed-in account ID saved beside the editable contact details. Read the new reference aloud for the staff presenter.

## ATOK MDRRM SYSTEM  /  MEMBER 4 · 10:45–14:00 — Keep response and incident status in step

Use Incident reports to find that exact reference; an older pending example is already in the queue. Verify and assign the Municipal Field Team with a short dated remark. Refresh the resident view to show Responding. Complete the assignment and refresh again. Show how incidents/view.php checks remaining assignments before setting Resolved.

## ATOK MDRRM SYSTEM  /  MEMBER 5 · 14:00–17:15 — Count the people who actually arrive

Open TEST ONLY - Center 01 in Abiang. A synthetic member is already staying there. Select another active test member and check them in. In evacuation/view.php find the capacity check inside the transaction. Attempt a repeat arrival and show that the person is not counted twice.

## ATOK MDRRM SYSTEM  /  MEMBER 6 · 17:15–20:30 — Distribute several goods in one transaction

Open municipal inventory and review the TEST ONLY goods and their opening balances. Use the synthetic Abiang household and distribution point to issue a small quantity of food packs and drinking water. Open the receipt and verify the corresponding balances. In relief_distribution.php show the commit after all lines.

## ATOK MDRRM SYSTEM  /  MEMBER 7 · 20:30–23:30 — Publish and withdraw a preparedness notice

Create a preparedness reminder as a draft. Locate one of the TEST ONLY published notices. Publish the new reminder for residents, then explicitly enable login-page display. Check the signed-out page. Withdraw and refresh. Show the publication and visibility conditions in index.php.

## ATOK MDRRM SYSTEM  /  MEMBER 8 · 23:30–25:20 — Read the dashboard in people and records

Filter the staff dashboard to Paoay. Follow the flooding count into the incident list. Return and compare the assembly hall’s three occupants against its current stays. Show dashboard/staff.php counting stays with no checkout time. Municipal stock still covers all barangays.

## ATOK MDRRM SYSTEM  /  MEMBER 8 · 25:20–27:00 — Print the staff disaster summary

Open Disaster Reports on the staff dashboard, select Paoay and use today for both dates. Choose Print PDF to open the report, then choose an earlier period and show how arrivals change while occupancy remains current. In dashboard/reports.php trace the selected totals into the PDF.

## ATOK MDRRM SYSTEM  /  MEMBER 9 · 27:00–29:20 — Find the same incident on the shared map

Open the community map in the resident session. Point out a visible verified TEST ONLY incident and open center. In map/index.php show that household rows are requested only for staff. Open the resident’s incident and its print copy. Compare it to the staff download; response remarks appear only in the staff copy.

## ATOK MDRRM SYSTEM  /  MEMBER 9 · 29:20–30:00 — Documentation and handoff

Return to the interview requests. Demonstrate the dashboard weather summary, then open the Weather page to show the PAGASA forecast and advisory. The proposed PDF layout, signatories, seals, municipal boundary and permission to use photographs still need office confirmation. The SQL files let another team rehearse privately with the same starting records. We are ready for questions.

## Supporting documents

Use the team’s 17 November visit record for client inputs, and the supplied sample for the proposed print layout. Bring a permitted photograph separately. For the weather demonstration use PAGASA’s [national weather forecast](https://bagong.pagasa.dost.gov.ph/weather) and [Northern Luzon regional forecast](https://bagong.pagasa.dost.gov.ph/regional-forecast/nlprsd). Demonstrate counts with the fictional records in database/website.sql.
