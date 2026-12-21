<?php
require __DIR__.'/auth/session.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Cache-Control: no-store');
    $token=htmlspecialchars(iskraCsrf(),ENT_QUOTES,'UTF-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Iskra - Sign out</title><h1>Sign out of Iskra?</h1><form method="post"><input type="hidden" name="csrf_token" value="'.$token.'"><button type="submit">Sign out</button></form></html>';
    exit;
}
if (!iskraCheckCsrf()) { http_response_code(403); exit('Invalid request'); }
$_SESSION=[];
$cookie=session_get_cookie_params();
session_destroy();
setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$cookie['path'],'secure'=>$cookie['secure'],'httponly'=>true,'samesite'=>'Lax']);
header('Location: '.iskraUrl('/login.php'),true,303);exit;
