<?php
// Loopback-only test router. Never included in the deployable artifact.
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$base=getenv('ISKRA_BASE_PATH') ?: '';
if($base!==''){if(!str_starts_with($path,$base.'/')){http_response_code(404);return;}$path=substr($path,strlen($base));}
if(preg_match('~^/api/integration/v1/~',$path)){require $root.'/api/integration/v1/index.php';return;}
if(in_array($path,['/login.php','/index.php','/logout.php','/auth/login_action.php','/teacher/teacher_class.php','/teacher/teacher_cooking_activities.php','/teacher/teacher_dashboard.php','/coordinator/coordinator_dashboard.php'],true)){require $root.$path;return;}
http_response_code(404);echo 'Unavailable';
