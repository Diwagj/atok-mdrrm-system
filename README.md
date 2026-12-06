# Atok MDRRM System

A PHP and MySQL website for the Municipal Disaster Risk Reduction and Management Office of Atok, Benguet. Staff coordinate disaster operations, while residents with staff-created accounts report incidents and follow their status.

## Features

- Register households and members, choose a household representative, and separately register resident accounts.
- Review incident reports and photos, assign response teams, and record actions taken.
- Check evacuees in and out of centers and monitor occupancy.
- Track municipal relief stock and record goods issued to affected households.
- Publish announcements, review dashboard totals, and generate PDF reports.
- Locate incidents and evacuation centers on a Leaflet map and view the official PAGASA Northern Luzon regional forecast and advisories, clearly distinguished from Atok-specific measurements.
- Use Bootstrap's animated modal dialogs for dedicated create, edit and confirmation workflows across the modules. Longer forms remain scrollable, while dashboards, lists and maps stay on regular pages.

## Requirements

Use Apache, PHP 8.1 or newer with PDO MySQL, and MySQL 8.0.16 or newer. MAMP and XAMPP can serve the PHP pages. Online map tiles, address suggestions, and weather updates require internet access.

## Local setup

1. Place the project in your server’s `htdocs` folder under the name `atok-mdrrm-system`. Start Apache and the database server.
2. In phpMyAdmin, import [database/website.sql](database/website.sql) once on a fresh installation. It creates `atok_mdrrm_classroom`, one staff account, and empty operational tables.
3. Configure the database in [config.php](config.php) or in an ignored `config.local.php` file. Set `$host` to `127.0.0.1`, `$database` to `atok_mdrrm_classroom`, `$username` and `$password` to your local MySQL credentials, `$port` to the **MySQL port** shown in your server settings, and `$baseUrl` to `/atok-mdrrm-system`. This project was tested on MAMP with MySQL port `8889`; XAMPP commonly uses `3306`.
4. To use the CARTO Voyager map tiles, create a [CARTO Basemaps API key](https://dashboard.basemaps.carto.com) for local development and restrict its allowed website hostname to `localhost` (or `127.0.0.1` if you use that host; do not include scheme, path, or port). Use a separate key for the deployed hostname. Add the local key to ignored `config.local.php`:

   ```php
   <?php
   $cartoApiKey = 'YOUR_LOCAL_CARTO_KEY';
   ```

   The key is necessarily sent to the browser with map tile requests. Restrict its allowed hostnames and usage in the CARTO dashboard; do not commit it. The map uses CARTO's normal HTTP caching headers, which may reduce repeat tile data use but do not guarantee offline access.
5. Open [the local website](http://localhost/atok-mdrrm-system/) or [the MAMP website on port 8888](http://localhost:8888/atok-mdrrm-system/), depending on your Apache port.

For an existing database, back it up and run `database/upgrade-02-household-member-lifecycle.sql` once. Change its `USE atok_mdrrm_classroom;` line to the database configured in `config.local.php`. The migration archives members previously marked inactive, clears their representative assignments, detaches their legacy account-enrollment links without deleting the accounts, then removes the obsolete member `active` column. A fresh install already uses the new schema.

## Try the system

For the classroom demonstration, sign in with **mdrrmo@gmail.com** and password **12345678**. Add a household and members, then create a separate resident account from **Resident accounts**. Sign in as that resident to submit an incident. Return to the staff account to review the report and assign a team.

Use individual staff credentials before deploying the system with real records.

## Resident accounts

Residents cannot register from the sign-in page. Staff create independent resident accounts from **Resident accounts**; household membership and representative selection are managed separately. Verify the resident's identity before creating or restoring an account. Staff-issued temporary passwords must be shared privately and changed at first sign-in. Account deactivation does not delete the account or its incident history.

## Automatic page updates

Open pages check for updated information with same-origin AJAX requests every 10 seconds while visible, and immediately when returning to a tab. Changing sections such as incident statuses and response history, report queues and lists, dashboard totals, center occupancy and stays, household records, team availability, inventory, archived records, report summaries, announcements, and map markers update in place. Staff incident response actions save through AJAX and update the status/history without navigating away. Unsaved fields, active controls, map view, and open confirmations are preserved; updates may wait until a field is no longer being edited. The page shows its last successful update time or an unavailable notice. This is periodic polling, so other open sessions typically see a change within 10 seconds; it does not require a manual browser refresh.

### Household and relief upgrade

For a fresh installation import database/website.sql once. For the standard schema through upgrade 03, pause writes, back up MySQL, then apply database/upgrade-04-household-relief.sql once. Check for earlier experimental columns or batch tables before applying. Existing balances become opening batches with unknown delivery dates. Verify expiry before enabling tracking. For mixed dates, reconcile the physical stock by recording documented adjustments and separate deliveries.

Staff can select a household head, record optional assistance needs and review actual arrivals at check-in. Restrict access to authorized staff. Confirm local retention rules before collecting sensitive information.

The inventory flags batches due within 30 days. Distribution uses the earliest unexpired batch first. The inventory edit page supports a separate disposal stock-out. Staff confirm eligibility and any additional same-day issue. Print the acknowledgment for a paper signature or thumbmark. Proof photos await office approval.
