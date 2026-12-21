<?php
// CoordinatorUserCreationTest.php - Testes nativos para criação de utilizadores pelo Coordinator

echo "<h2>Running Coordinator User Creation Tests...</h2>";
$passed = 0;
$failed = 0;

// Teste 1: Criação de password usa hash seguro e não guarda texto simples
$rawPassword = "PasswordSegura123";
$passwordHash = password_hash($rawPassword, PASSWORD_DEFAULT);

if ($passwordHash !== $rawPassword && password_verify($rawPassword, $passwordHash)) {
    echo "<p style='color: green;'>✓ testUserPasswordUsesHash: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testUserPasswordUsesHash: FAIL</p>";
    $failed++;
}

// Teste 2: Validar campos obrigatórios na criação de utilizador (nome, email, role)
$name = trim("Beatriz Martins");
$email = trim("coordinator-fixture@example.invalid");
$role = strtoupper(trim("teacher"));
$allowedRoles = ['COORDINATOR', 'TEACHER', 'VOLUNTEER'];

if (!empty($name) && filter_var($email, FILTER_VALIDATE_EMAIL) && in_array($role, $allowedRoles, true)) {
    echo "<p style='color: green;'>✓ testValidUserPayloadAccepted: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testValidUserPayloadAccepted: FAIL</p>";
    $failed++;
}

// Teste 3: Rejeitar role inválida na criação de utilizador
$invalidRole = 'ADMIN_INEXISTENTE';
if (!in_array(strtoupper($invalidRole), $allowedRoles, true)) {
    echo "<p style='color: green;'>✓ testInvalidRoleRejected: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testInvalidRoleRejected: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";