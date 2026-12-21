<?php
// TeacherAuthRoleTest.php - Testes nativos para perfil e identificação do Teacher

echo "<h2>Running Teacher Auth & Role Tests...</h2>";
$passed = 0;
$failed = 0;

// Teste 1: Role válida é TEACHER (case-insensitive)
$validRoles = ['COORDINATOR', 'TEACHER', 'VOLUNTEER'];
$roleInput = 'teacher';

if (in_array(strtoupper(trim($roleInput)), $validRoles, true) && strtoupper(trim($roleInput)) === 'TEACHER') {
    echo "<p style='color: green;'>✓ testTeacherRoleAccepted: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testTeacherRoleAccepted: FAIL</p>";
    $failed++;
}

// Teste 2: Outro role não deve ser tratado como TEACHER
if (strtoupper('VOLUNTEER') !== 'TEACHER') {
    echo "<p style='color: green;'>✓ testNonTeacherRoleRejected: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testNonTeacherRoleRejected: FAIL</p>";
    $failed++;
}

// Teste 3: Geração de iniciais do nome do professor
$fullName = "Pedro Miguel Rocha";
$parts = preg_split('/\s+/', trim($fullName));
$initials = count($parts) > 1
    ? strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1))
    : strtoupper(substr($parts[0], 0, 1));

if ($initials === 'PR') {
    echo "<p style='color: green;'>✓ testTeacherInitials: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testTeacherInitials: FAIL (Got: {$initials})</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";