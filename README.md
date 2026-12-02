# Atok MDRRM System

A PHP and MySQL website for municipal disaster operations in Atok, Benguet. Staff register households, enroll residents, review incidents, dispatch teams, manage evacuation centers, receive and distribute relief goods, publish notices, and generate disaster reports. Residents can submit incidents and follow their progress.

## Run locally

1. Start Apache and MySQL in MAMP or XAMPP. Place the project in the web server’s htdocs folder as `atok-mdrrm-system`.
2. Import **database/website.sql** once in phpMyAdmin on a fresh installation. It creates **atok_mdrrm_classroom**, with one staff account and empty operational tables.
3. Check the host, port and MySQL credentials in config.php. An existing config.local.php overrides those settings. Set its database to atok_mdrrm_classroom when using this edition.
4. Open http://localhost/atok-mdrrm-system/ (MAMP commonly uses http://localhost:8888/atok-mdrrm-system/). Sign in with **mdrrmo@gmail.com** and **12345678**.

The shared login is for a local classroom demonstration. Replace it before operational use. Map tiles, address suggestions and PAGASA information need internet access.

## Upgrade an existing installation

Do not import `database/website.sql` over an existing database; it is only for a fresh installation. Back up the database and verify that the backup can be restored before upgrading. In phpMyAdmin or another MySQL client, select the existing application database and run each applicable script once, in this order:

1. `database/upgrade-incident-intake.sql`
2. `database/upgrade-sitreps-receipts.sql`
3. `database/upgrade-batches.sql`
4. `database/upgrade-operations-review.sql`
5. `database/upgrade-household-profile.sql`

These upgrades assume the existing schema from the stakeholder implementation branch. Apply them in order; do not skip a script or rerun one that has already succeeded. New installations already include these changes in `database/website.sql`. Use a disposable copy of the database to rehearse upgrades before changing a live installation.

The operations-review upgrade adds optional member/evacuee age and sex fields, arrival categories on walk-in evacuation stays, office-received time, incident closure confirmations and a post-incident report reference, and the staff-recorded basis on relief receipts. Existing values remain unknown; the upgrade does not fill them with guesses.

## Weak-connectivity fallback

The application does not work offline or queue changes for later synchronization. When staff cannot reach the application server, use the pre-printed radio/phone intake worksheet from **Incident reports → Print paper intake worksheet** (print copies while connected). Log the time received by the office separately from when the incident occurred. Keep the paper record secure; an authorized staff member enters it when the application is reachable, preserving the original received time. Verify the saved entry against the paper record. Never treat a paper worksheet as if it were already saved in the system.

The worksheet and application are operational aids, not an approved municipal privacy notice or retention policy. The privacy notice draft in `submission/privacy-notice-draft.md` requires review and completion by the municipality before operational deployment.

[Thirty-minute live demo and nine presenter assignments](submission/presentation.md)
