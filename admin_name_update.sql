-- Run once on the existing project database; preserves login credentials.
UPDATE users SET name = TRIM(SUBSTRING(name, 4)) WHERE role = 'admin' AND LOWER(LEFT(name, 3)) = 'dr.';
UPDATE users SET name = TRIM(SUBSTRING(name, 3)) WHERE role = 'admin' AND LOWER(LEFT(name, 3)) = 'dr ';
