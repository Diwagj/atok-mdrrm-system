# Fictional workflow baseline

Start with the supplied classroom staff account in an isolated database. Use two browser sessions. These are expected starting counts and outcomes for comparison with the revised interface.

| Task | Baseline steps | Expected result |
| --- | --- | --- |
| Register household and account | Staff add an affected Paoay household at Practice Lane, add Ana Practice and Ben Practice, choose Ana as representative, then create a separate resident account for Ana. | One household, two current members, one representative, and one independent resident account. |
| Report | Ana signs in, reports a fire and opens My reports. | One pending report visible to staff and Ana. A second resident has zero reports and cannot open Ana’s private detail. |
| Respond | Staff open the oldest pending report and verify and assign Practice Team. | Pending drops from one to zero. Responding rises to one. |
| Evacuate | Open Practice Hall with capacity two, select Ana only and confirm arrival. | One staying, one remaining. Individual checkout restores two available places. |
| Distribute | Receive 18 packs and 18 bottles, issue two of each to the affected household. | One receipt, two lines, 16 of each left. A shortage blocks the whole issue. |
| Announce and summarize | Save a draft, publish it, review resident notices and print the filtered staff summary. | Only published notices are resident-visible. Resident accounts cannot export staff reports. |

Registration acceptance used fictional names and separate staff/resident HTTP sessions. Tested fresh schema, field rejection, duplicate request suppression, blocked pending login, queue count, approval, chosen-password sign-in and resident denial on the staff queue. The operational scenarios above are rehearsal expectations; use TEST-WALKTHROUGH.md to repeat them. Timing, narrow-screen layout, modal focus and first-time-user observations require an interactive rehearsal.
