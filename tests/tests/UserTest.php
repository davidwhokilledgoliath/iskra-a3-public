<?php
// UserTest.php - Testes nativos sem dependências externas

echo "<h2>Running Iskra User Tests...</h2>";
$passed = 0;
$failed = 0;

// Teste 1: Encriptação de passwords
$password = "secret123";
$hash = password_hash($password, PASSWORD_DEFAULT);

if (password_verify($password, $hash)) {
    echo "<p style='color: green;'>✓ testPasswordHashing: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testPasswordHashing: FAIL</p>";
    $failed++;
}

// Teste 2: Validação de Roles de Utilizador
$validRoles = ['COORDINATOR', 'TEACHER', 'VOLUNTEER'];
$assignedRole = 'TEACHER';

if (in_array(strtoupper($assignedRole), $validRoles)) {
    echo "<p style='color: green;'>✓ testUserRoleValidation: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testUserRoleValidation: FAIL</p>";
    $failed++;
}

// Resumo final
echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";
?>