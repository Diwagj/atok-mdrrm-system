# Atok MDRRM usability and resident registration plan

The starting point is the submitted main release. Keep the eight modules, staff and resident roles, direct PHP pages, PDO, Bootstrap, and server-side PDF generation. Implement one phase per reviewed change. Run checks on an isolated fictional database. This branch begins with planning.

## 1. Record the baseline

Use README.md and TEST-WALKTHROUGH.md for a clean installation. Create one staff account and two fictional resident households, two residents with similar names, an open center, relief goods, and private and public map records. Record expected counts, who can open each record, and the current steps to report, dispatch, check in, and distribute. Record phone and desktop observations in an issue log.

**Pass when** both roles can finish the existing workflows and each proposed change has a baseline for comparison.

## 2. Simplify the shared interface

Review the shared navigation and both dashboards. Give every task page a descriptive title, one primary action, consistent return links and a visible success message. Put Report an incident first for residents. Put the five oldest pending reports with Review first for staff. Keep the complete lists one click away. Use visible labels, readable type, keyboard focus, text with icons, and touch targets around 44 px. Show secondary filters on demand.

Use Bootstrap modals for short decisions such as checkout or permanent deletion. Show the record and consequence, offer Cancel, return focus to the trigger and retain server-side confirmation for users without JavaScript. Keep registration, incident reporting and multi-good distribution on full pages.

**Pass when** users can navigate by keyboard, read forms at 200% zoom, and reach the primary action on a narrow phone.

## 3. Let residents request accounts

Keep sign-in first on index.php and add Request a resident account. Collect name, barangay, email, contact number and a chosen password. Save a password hash. Keep pending requests separate from active and inactive accounts. Normalize emails, enforce uniqueness in the database, reject duplicate submissions safely, and restrict public requests to the resident role. Use a modest server-side submission cooldown that accounts for shared networks. Keep public responses from revealing enrollment. Update website.sql and supply a versioned upgrade for existing installations. Preserve existing accounts.

**Pass when** a valid request is acknowledged, a duplicate never creates two accounts, and a pending applicant cannot sign in, upload a file or open protected records.

## 4. Give staff an approval queue

Link the queue from the staff dashboard. Let staff match a request to a household member using name, barangay and address. Keep registry matches staff-only. Approve and link one account in one transaction. If two staff approve simultaneously, create only one account. Support declining a request, recovering existing access, and the existing staff-assisted enrollment path. A resident who chose a password can use it upon approval. Staff-issued temporary passwords still require a first-login change.

**Office decision** Confirm acceptable residency evidence, handling of people missing from the registry, the follow-up process for declined requests, and retention before using real applicant information.

**Pass when** someone with the same name as another resident is linked correctly, pending and inactive remain distinct, and approval cannot reactivate a disabled account accidentally.

## 5. Give useful validation feedback

Start with login, registration and incidents. Then review household, response, evacuation, relief, announcements, filters and archive actions. Label each invalid field, explain how to correct it, keep valid entries, and focus the first error after submission. Leave passwords blank and explain when a photo must be selected again. Keep server validation authoritative. Add Show password. Give specific messages for missing fields, malformed email, password creation rules, phone format, invalid photos, outside points, insufficient places and stock. For a well-formed failed public login, keep a shared credentials message and an account-help path.

**Pass when** testers can correct a single bad field without retyping the rest and public login messages do not identify registered email addresses.

## 6. Add live record search

Start on incidents/index.php. Reuse a small JavaScript interaction across household, team, center, relief, announcement and archived lists, and where a record must be selected on a form. Use task-specific labels. Search only fields and records the signed-in role can access. Residents may search only their own incident history. Use prepared queries with a modest limit. Keep ordinary Search and Enter working. Choosing a result opens the record on a list page or fills the selection on a form.

Trim the query. Blank or spaces-only input clears suggestions immediately without a request. Clearing a list filter restores its ordinary list. Preserve spaces inside names. Start after two characters, debounce typing, ignore stale results and show up to five suggestions. Provide keyboard navigation, Escape, touch selection, and distinct empty and unavailable states.

**Pass when** clearing during a slow request never brings back old matches, Water and water bottle work, and private results are absent from resident responses.

## 7. Add Atok landmark search

Apply the search to map/index.php and the shared map/picker.php used on entry forms. It must find places even if they have no incident or household record. Verify provider terms before sending queries. If remote autocomplete is unsuitable, suggest approved local landmarks while typing and search online only on explicit submit. Keep private record searches separate. Show locality, apply the approximate Atok boundary, preserve layer choices, and keep one temporary search marker. Form users confirm a point and may edit the written address. Keep manual entry usable during outages.

**Pass when** staff and residents can find a known landmark on a phone or keyboard, distinguish similar names, reject outside points, and recover from lookup failure without losing form data. Evaluate Sayangan, Englandad, Paoay, Sakura Park and Northern Blossom and record any missed aliases.

## 8. Refresh changing information automatically

Start with resident status and the staff pending queue. Then update dashboard counts, announcements, lists, map markers, capacity and stock availability where useful. Reuse existing filter and permission rules. Begin with a 30-second interval while a page is visible and refresh when returning to it. Refresh only the changing portion. Avoid overlapping requests, keep the last successful data on failure, and show its update time. Defer list changes during selection or confirmation. Preserve pagination, keyboard focus, map zoom, layers, text, photos and pins. Keep generated PDFs as dated snapshots.

**Pass when** two browsers show a dispatch and subsequent resolution without manual refresh, and a third browser keeps its unfinished report intact.

## 9. Shorten operational workflows

Prefill reporter details, keep the written landmark prominent and show a reference after submission. Keep Verify and assign in one action. In evacuation, choose the household once, uncheck absent people, preview occupancy and confirm arrivals together. In distribution, selecting the household loads eligible receivers, then staff can add several goods and save one receipt. Use current availability as guidance and recheck it inside the existing transaction at save time.

**Pass when** a group exceeding capacity or a distribution exceeding stock leaves no partial records, concurrent requests cannot take the same last unit or place, and the updated figures appear without refreshing.

## 10. Verify and hand off

Test clean and upgraded databases, all eight modules, role guards, staff-only prints, ownership, public map privacy, archives, duplicate requests, failed network calls, and layouts on an actual phone and desktop. Use two sessions to check automatic updates and one with JavaScript disabled to check core forms. Ask a first-time staff tester and resident tester, including an older adult if available, to perform tasks without coaching. Record completion, hesitation, repeated clicks, fixes and rechecks. Compare with Phase 1. Update README and the walkthrough for the released behavior.

**Release checkpoint** A resident requests access, staff approve the correct member, the resident reports flooding, staff assign a team, and the resident sees Responding without reloading. Office enrollment rules and outstanding accessibility issues are documented before operational use.
