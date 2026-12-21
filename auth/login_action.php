<?php
require_once __DIR__.'/paths.php';
// Legacy role-only login is disabled. Authentication requires the password portal.
header('Location: '.iskraUrl('/login.php'),true,303);
exit;
