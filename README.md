# Atok MDRRM System

A PHP and MySQL website for municipal disaster operations in Atok, Benguet. Staff register households, enroll residents, review incidents, dispatch teams, manage evacuation centers, receive and distribute relief goods, publish notices, and generate disaster reports. Residents can submit incidents and follow their progress.

## Run locally

1. Start Apache and MySQL in MAMP or XAMPP. Place the project in the web server’s htdocs folder as `atok-mdrrm-system`.
2. Import **database/website.sql** once in phpMyAdmin on a fresh installation. It creates **atok_mdrrm_classroom**, with one staff account and empty operational tables.
3. Check the host, port and MySQL credentials in config.php. An existing config.local.php overrides those settings. Set its database to atok_mdrrm_classroom when using this edition.
4. Open http://localhost/atok-mdrrm-system/ (MAMP commonly uses http://localhost:8888/atok-mdrrm-system/). Sign in with **mdrrmo@gmail.com** and **12345678**.

The shared login is for a local classroom demonstration. Replace it before operational use. Map tiles, address suggestions and PAGASA information need internet access.

[Thirty-minute live demo and nine presenter assignments](submission/presentation.md)
