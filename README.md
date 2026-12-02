# Atok MDRRM System · Presenter practice

Read the [timed speaking script](SPEAKING-SCRIPT.md) for the shared system explanation, individual speeches, handoffs and teacher questions. Then study [your section of the member study guide](MEMBER-STUDY-GUIDE.md) — rules, data sources, code to recognize and questions to rehearse. Website and setup instructions are on [main](https://github.com/macJil/atok-mdrrm-system/tree/main). There are no slides: the running website is the presentation.

## Live route · one owner per required module

Member 1 owns access and the dashboard and returns for the last minute. Members 2–9 each own one of the eight required modules. Same fictional records throughout:

1. **Member 1 · Dashboard.** Sign in → staff overview → empty queue and counts → open Households.
2. **Member 2 · Household registry.** Add the affected household → two members → Mira as representative → enroll Mira → pass the login privately.
3. **Member 3 · Incident reporting.** Resident window → change temporary password → flooding report with pin and photo → read the reference from My reports.
4. **Member 4 · Emergency response.** Create a team → find the reference → verify and assign → Responding on the resident screen → record action and complete → Resolved.
5. **Member 5 · Evacuation.** Five-place center → check in both members → check Leo out → 1 staying, 4 remaining.
6. **Member 6 · Relief inventory.** Food packs and water, opening 18 each → show the two opening movements.
7. **Member 7 · Relief distribution.** Ramos household → Leo as receiver → two of each good → receipt → balances 16.
8. **Member 8 · Announcements, map, weather.** Draft → publish → resident refresh → community marker → weather source.
9. **Member 9 · Disaster reports.** Filter to today and Paoay → reconcile every figure → open the PDF.
10. **Member 1 · Staff accounts.** Find the seeded account → status and reset options → log out → questions.

## What the whole team must know cold

Any member can be asked any of these; the study guide's opening section is the full version.

- The client and scope: Atok's MDRRM Office; eight modules; dashboard priority; weather and printing requested; interview of November 17, 2026.
- The request cycle: PHP page → session and role check → validated input → PDO prepared statement → transaction → 303 redirect.
- The security order: hashed passwords, server-side role checks, CSRF tokens on every POST, escaped output, access-checked images.
- Why IDs, not names, link records; what archive means; what a history label preserves.
- The scenario numbers: 1 household, 2 members, 1 report (`ATOK-IR-…-0001`), 1 team, 1 center of 5, 18+18 stock, 1 receipt of 2+2, 2 arrivals, 1 staying.
- The honesty rules: a zero describes the database, not Atok; a pin is a reported location; a forecast is regional; name unit, period and barangay before any figure.

## Practice by assignment

| Member | Owns | Practice task | Check before handing over |
|---|---|---|---|
| 1 | Login, dashboard, staff accounts | Sign in with the seeded account; open the pending preview and full list; at the close, find `mdrrmo@gmail.com` and log out | Queue is empty on a fresh import; staff window stays signed in for Member 2 |
| 2 | Households, members, enrollment | Create the Ramos household in Paoay; add Mira and Leo; select Mira; enroll her; search the household again | Both members active; Mira's temp password handed to Member 3 privately |
| 3 | Resident workspace, incident form, My reports | Private window; change password; flooding report with landmark, pin and photo; try a bad file once in practice | Status Pending; exact reference written on the card; window stays open |
| 4 | Teams, review, response history | Create the team; verify and assign; watch Responding on the resident screen; complete with a remark | Resolved on both screens; pending queue empty again |
| 5 | Centers, stays, checkout | Five-place center; check in both; check out Leo; read history | 1 staying · 4 remaining; arrivals still 2 in history |
| 6 | Inventory and relief history | Add both goods at 18; show opening movements; try the "waters" duplicate once in practice | Balances intact for Member 7; units shown beside quantities |
| 7 | Distribution and receipts | Select household; Leo as receiver; two of each; open receipt; reopen inventory | Balances 16 and 16; receipt lines match the units |
| 8 | Announcements, map, weather | Draft → publish → resident refresh; compare map layers in both windows; name the weather source | Notice visible on resident pages and the sign-in page; marker identified by type |
| 9 | Reports, PDF, archive | Filter today + Paoay; reconcile all figures; generate the PDF; practice restore separately in rehearsal | Every number traced to an action; PDF matches the screen |

## Rehearsal plan (do all four, in order)

1. **Individual passes.** Each member runs only their slot three times, reading their study-guide section afterwards.
2. **Chain rehearsal.** Slots 1–9 back to back with handoffs, no stopwatch, fixing friction (find the buttons, agree the exact phrases for statuses and numbers).
3. **Timed run.** Full 30 minutes with a stopwatch on a fresh database import. Record where you drift; compress optional browsing, never saves or refreshes.
4. **Interruption drill.** The timekeeper (or a friend) interrupts each member with two questions from their study-guide list mid-demo; practise answering in two sentences and continuing the demo.

## Day-of checklist

- [ ] Fresh `database/website.sql` imported; sign-in works; dashboard all zeros.
- [ ] Staff window (normal) + resident window (private) open; resident not yet signed in.
- [ ] Training image under 2 MiB on the desktop; scenario card written (Ramos / Paoay / landmark / numbers).
- [ ] Timekeeper assigned with the slot table; compression order agreed (skip optional browsing first; never skip a save, a resident refresh, or the final reconciliation).
- [ ] Internet available for map tiles and PAGASA; rehearsed fallback lines ready if either is down.
- [ ] Passwords never shown on screen or spoken; fictional data only; no real resident names.

## Should we credit the frontend?

Yes, briefly, once names are confirmed. **Presenting a module and building its interface are different assignments** — record who actually worked on shared styling, forms, map interactions and the report layout, and credit joint work jointly. One line is enough: "I worked on the household form layout with [name]; here is how staff select a representative." If unsure, omit the credit and instead explain one interface decision in your own module: HTML provides the forms and tables, Bootstrap and shared CSS organize the layout, small JavaScript supports pin selection, and PHP validates everything the browser sends — a disabled button is never the security boundary.

[Detailed member study guide: rules, data sources, implementation and teacher questions](MEMBER-STUDY-GUIDE.md)

## Stakeholder revision demonstration

Use the [phase 7–8 website](https://github.com/macJil/atok-mdrrm-system/tree/stakeholder-questionnaire-phase7-8) for the revised workflows. In the existing timed slots, Member 3 demonstrates written-landmark radio intake with staff assistance, Member 4 demonstrates closure confirmations, Member 5 explains actual arrivals, Member 6 shows two expiry batches, Member 7 prints the acknowledgment, Member 8 distinguishes the regional bulletin from the dated review sample, and Member 9 retrieves a dated SitRep. Members 1 and 2 handle access and the fictional registry. Staff alone generate PDFs. Keep the office review and Q&A outside the timed classroom demonstration. [Review sample, status and rehearsal checklist](OFFICE-REHEARSAL.md).
