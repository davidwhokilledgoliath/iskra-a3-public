<?php
// Never scrape credentials from source or connect to a production test database.
$passed=0;$failed=0;
try {
 if(getenv('ISKRA_ALLOW_TEST_DATABASE')!=='true' || !preg_match('/host=(127\.0\.0\.1|localhost)(;|$)/',getenv('ISKRA_DATABASE_DSN')?:''))throw new RuntimeException('An explicitly authorised loopback test database is required.');
 require __DIR__.'/../../config/db.php';$pdo->query('SELECT 1');$passed++;
 foreach(['users','workshops','workshop_volunteers','workshop_enrollments','students','cooking_activities','cooking_activity_ingredients','integration_codes','integration_analyses'] as $table){
  $s=$pdo->prepare("SELECT to_regclass(:name)");$s->execute(['name'=>'"Iskra".'.$table]);if(!$s->fetchColumn())throw new RuntimeException('Required schema missing');
 }
 $passed++;
} catch(Throwable $e){$failed++;echo '<p>Database schema test: FAIL. Check the isolated test setup.</p>';}
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b>{$failed} Failed</b></h3>";
if($failed)exit(1);
