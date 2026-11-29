-- Backfill synthetic map coordinates for existing fixture records only.
-- Run against the local test database, never an operational database.
USE atok_mdrrm_rebuild;

UPDATE households
SET latitude=CASE RIGHT(address,2)
        WHEN '01' THEN 16.6000 WHEN '02' THEN 16.6100 WHEN '03' THEN 16.6200
        WHEN '04' THEN 16.6300 WHEN '05' THEN 16.6400 WHEN '06' THEN 16.6500
        WHEN '07' THEN 16.6600 WHEN '08' THEN 16.6100 WHEN '09' THEN 16.6200
        WHEN '10' THEN 16.6300 WHEN '11' THEN 16.6400 WHEN '12' THEN 16.6500
        ELSE latitude END,
    longitude=CASE RIGHT(address,2)
        WHEN '01' THEN 120.6600 WHEN '02' THEN 120.6800 WHEN '03' THEN 120.7000
        WHEN '04' THEN 120.7200 WHEN '05' THEN 120.7400 WHEN '06' THEN 120.7600
        WHEN '07' THEN 120.7800 WHEN '08' THEN 120.7200 WHEN '09' THEN 120.7400
        WHEN '10' THEN 120.7600 WHEN '11' THEN 120.7600 WHEN '12' THEN 120.7800
        ELSE longitude END
WHERE address LIKE 'TEST ONLY - % block %';

UPDATE evacuation_centers
SET latitude=CASE RIGHT(name,2)
        WHEN '01' THEN 16.6000 WHEN '02' THEN 16.6100 WHEN '03' THEN 16.6200
        WHEN '04' THEN 16.6300 WHEN '05' THEN 16.6400 WHEN '06' THEN 16.6500
        WHEN '07' THEN 16.6600 WHEN '08' THEN 16.6100 WHEN '09' THEN 16.6200
        WHEN '10' THEN 16.6300 WHEN '11' THEN 16.6400 WHEN '12' THEN 16.6500
        ELSE latitude END,
    longitude=CASE RIGHT(name,2)
        WHEN '01' THEN 120.6600 WHEN '02' THEN 120.6800 WHEN '03' THEN 120.7000
        WHEN '04' THEN 120.7200 WHEN '05' THEN 120.7400 WHEN '06' THEN 120.7600
        WHEN '07' THEN 120.7800 WHEN '08' THEN 120.7200 WHEN '09' THEN 120.7400
        WHEN '10' THEN 120.7600 WHEN '11' THEN 120.7600 WHEN '12' THEN 120.7800
        ELSE longitude END
WHERE name LIKE 'TEST ONLY - Center %';

UPDATE incidents
SET latitude=CASE RIGHT(location,2)
        WHEN '01' THEN 16.6000 WHEN '02' THEN 16.6100 WHEN '03' THEN 16.6200
        WHEN '04' THEN 16.6300 WHEN '05' THEN 16.6400 WHEN '06' THEN 16.6500
        WHEN '07' THEN 16.6600 WHEN '08' THEN 16.6100 WHEN '09' THEN 16.6200
        WHEN '10' THEN 16.6300 WHEN '11' THEN 16.6400 WHEN '12' THEN 16.6500
        ELSE latitude END,
    longitude=CASE RIGHT(location,2)
        WHEN '01' THEN 120.6600 WHEN '02' THEN 120.6800 WHEN '03' THEN 120.7000
        WHEN '04' THEN 120.7200 WHEN '05' THEN 120.7400 WHEN '06' THEN 120.7600
        WHEN '07' THEN 120.7800 WHEN '08' THEN 120.7200 WHEN '09' THEN 120.7400
        WHEN '10' THEN 120.7600 WHEN '11' THEN 120.7600 WHEN '12' THEN 120.7800
        ELSE longitude END
WHERE location LIKE 'TEST ONLY - location %';

UPDATE relief_points
SET latitude=CASE RIGHT(name,2)
        WHEN '01' THEN 16.6000 WHEN '02' THEN 16.6100 WHEN '03' THEN 16.6200
        ELSE latitude END,
    longitude=CASE RIGHT(name,2)
        WHEN '01' THEN 120.6600 WHEN '02' THEN 120.6800 WHEN '03' THEN 120.7000
        ELSE longitude END
WHERE name LIKE 'TEST ONLY - Distribution point %';

SELECT 'Households (staff map only)' AS map_layer,COUNT(*) AS points
FROM households
WHERE address LIKE 'TEST ONLY - % block %' AND latitude IS NOT NULL AND longitude IS NOT NULL
UNION ALL
SELECT 'Visible incidents',COUNT(*)
FROM incidents
WHERE location LIKE 'TEST ONLY - location %'
  AND status IN ('Verified','Responding','Resolved')
  AND latitude IS NOT NULL AND longitude IS NOT NULL
UNION ALL
SELECT 'Open evacuation centers',COUNT(*)
FROM evacuation_centers
WHERE name LIKE 'TEST ONLY - Center %' AND status='Open'
  AND latitude IS NOT NULL AND longitude IS NOT NULL
UNION ALL
SELECT 'Active relief points',COUNT(*)
FROM relief_points
WHERE name LIKE 'TEST ONLY - Distribution point %' AND active=1
  AND latitude IS NOT NULL AND longitude IS NOT NULL;
