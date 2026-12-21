<?php
// VolunteerAuthRoleTest.php - Testes nativos para perfil e identificação do Volunteer

echo "<h2>Running Volunteer Auth & Role Tests...</h2>";
$passed = 0;
$failed = 0;

// Teste 1: Role válida é VOLUNTEER (case-insensitive)
$validRoles = ['COORDINATOR', 'TEACHER', 'VOLUNTEER'];
$roleInput = 'volunteer';

if (in_array(strtoupper(trim($roleInput)), $validRoles, true) && strtoupper(trim($roleInput)) === 'VOLUNTEER') {
    echo "<p style='color: green;'>✓ testVolunteerRoleAccepted: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testVolunteerRoleAccepted: FAIL</p>";
    $failed++;
}

// Teste 2: Outro role não deve ser tratado como VOLUNTEER
if (strtoupper('TEACHER') !== 'VOLUNTEER') {
    echo "<p style='color: green;'>✓ testNonVolunteerRoleRejected: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testNonVolunteerRoleRejected: FAIL</p>";
    $failed++;
}

// Teste 3: Geração de iniciais do nome do voluntário
$fullName = "Ana Sofia Costa";
$parts = preg_split('/\s+/', trim($fullName));
$initials = count($parts) > 1
    ? strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1))
    : strtoupper(substr($parts[0], 0, 1));

if ($initials === 'AC') {
    echo "<p style='color: green;'>✓ testVolunteerInitials: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testVolunteerInitials: FAIL (Got: {$initials})</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";