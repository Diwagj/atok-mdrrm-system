# Atok MDRRM System

A PHP and MySQL website for the Municipal Disaster Risk Reduction and Management Office of Atok, Benguet. Staff coordinate disaster operations, while enrolled residents report incidents and follow their status.

## Features

- Register households and members, choose a household representative, and issue resident accounts.
- Review incident reports and photos, assign response teams, and record actions taken.
- Check evacuees in and out of centers and monitor occupancy.
- Track municipal relief stock and record goods issued to affected households.
- Publish announcements, review dashboard totals, and generate PDF reports.
- Locate incidents and evacuation centers on a Leaflet map and view regional PAGASA weather information.

## Requirements

Use Apache, PHP 8.1 or newer with PDO MySQL, and MySQL 8.0.16 or newer. MAMP and XAMPP can serve the PHP pages. Online map tiles, address suggestions, and weather updates require internet access.

## Local setup

1. Place the project in your server’s `htdocs` folder under the name `atok-mdrrm-system`. Start Apache and the database server.
2. In phpMyAdmin, import [database/website.sql](database/website.sql) once on a fresh installation. It creates `atok_mdrrm_classroom`, one staff account, and empty operational tables.
3. Open [config.php](config.php). Set `$host` to `127.0.0.1`, `$database` to `atok_mdrrm_classroom`, and `$username` and `$password` to your local MySQL credentials. Set `$port` to the **MySQL port** shown in your server settings. This project was tested on MAMP with `8889`; XAMPP commonly uses `3306`. Keep `$baseUrl` as `/atok-mdrrm-system` if you used the folder name in step 1.
4. Open [the local website](http://localhost/atok-mdrrm-system/) or [the MAMP website on port 8888](http://localhost:8888/atok-mdrrm-system/), depending on your Apache port.

## Try the system

For the classroom demonstration, sign in with **mdrrmo@gmail.com** and password **12345678**. Add a household and a member, then issue the member a resident account. Sign in as that resident to submit an incident. Return to the staff account to review the report and assign a team.

Use individual staff credentials before deploying the system with real records.

## Resident registration on this branch

For an existing classroom database, back it up and import [the registration upgrade](database/upgrade-01-registration.sql) into that database. Fresh installations use website.sql as usual. Residents can request an account from the sign-in page. Staff review the queue from the dashboard, verify identity, Atok residency and control of the requested email, then link one active member. The office should agree on acceptable verification evidence before real enrollment. Staff-assisted enrollment remains available. Pending requests do not grant access. The initial limit is 20 valid submissions per connection per clock hour.
