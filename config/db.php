<?php
declare(strict_types=1);
// Configure outside the web root / in the hosting environment. No credentials in Git.
$dsn=getenv('ISKRA_DATABASE_DSN');$user=getenv('ISKRA_DATABASE_USER');$password=getenv('ISKRA_DATABASE_PASSWORD');
if (!$dsn || !str_starts_with($dsn,'pgsql:') || !$user) { http_response_code(503);exit('Database configuration unavailable.'); }
try {
    $pdo=new PDO($dsn,$user,$password ?: null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $pdo->exec('SET search_path TO "Iskra", public');
} catch(Throwable $e) { http_response_code(503);exit('Database temporarily unavailable.'); }
