<?php
declare(strict_types=1);
require_once __DIR__.'/paths.php';
// Shared authentication boundary. Never derive identity or role from request fields.
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode','1');
    if(iskraBasePath()!=='')session_name('ISKRA_'.substr(hash('sha256',iskraBasePath()),0,16));
    session_set_cookie_params(['httponly'=>true,'secure'=>getenv('ISKRA_COOKIE_SECURE')!=='false','samesite'=>'Lax','path'=>iskraBasePath().'/']);
    session_start();
}
function iskraRequireRole(PDO $db, string $role): void {
    $id=filter_var($_SESSION['user_id']??null,FILTER_VALIDATE_INT);
    if (!$id || $id<1) { header('Location: '.iskraUrl('/login.php'),true,303); exit; }
    $s=$db->prepare('SELECT role FROM "Iskra".users WHERE id=:id');$s->execute(['id'=>$id]);
    if (strtoupper((string)$s->fetchColumn())!==$role || ($_SESSION['user_role']??'')!==$role) {
        http_response_code(403);exit('Access denied');
    }
}
function iskraCsrf(): string {
    if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function iskraCheckCsrf(): bool {
    return is_string($_POST['csrf_token']??null) && hash_equals(iskraCsrf(),$_POST['csrf_token']);
}
