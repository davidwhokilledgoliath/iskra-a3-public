<?php
// TEMPLATE ONLY. Install a populated copy OUTSIDE the web root, mode 0600.
// Configure the site's PHP auto_prepend_file to that private absolute path.
// Never put the populated file in Git or a publicly served directory.
$settings = [
 'ISKRA_DATABASE_DSN'=>'pgsql:host=database.example.invalid;port=5432;dbname=example_database;sslmode=verify-full',
 'ISKRA_DATABASE_USER'=>'example_application_user',
 'ISKRA_DATABASE_PASSWORD'=>'replace_securely',
 'ISKRA_INTEGRATION_ENABLED'=>'false',
 'ISKRA_COOKIE_SECURE'=>'true',
 'ISKRA_BASE_PATH'=>'', // Set /a3-staging for the isolated staging site.
 'ISKRA_INBOUND_KEY'=>'replace_with_independent_random_secret_at_least_32_characters',
 'ISKRA_OUTBOUND_KEY'=>'replace_with_another_independent_random_secret_at_least_32_characters',
 'NUTRIFLOW_API_ORIGIN'=>'https://nutriflow-staging.example.invalid',
 'NUTRIFLOW_APP_ORIGIN'=>'https://nutriflow-staging.example.invalid',
];
foreach($settings as $name=>$value)putenv($name.'='.$value);
unset($settings,$name,$value);
