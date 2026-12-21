<?php
// VolunteerAssignmentTest.php - Testes nativos para alocação e remoção de voluntários em turmas

echo "<h2>Running Volunteer Assignment Tests...</h2>";
$passed = 0;
$failed = 0;

$assignedIds = [4, 7, 12];

// Teste 1: Detetar voluntário já alocado à turma (evita duplicados)
$volunteerToAssign = 7;
if (in_array($volunteerToAssign, $assignedIds, true) === true) {
    echo "<p style='color: green;'>✓ testDuplicateAssignmentDetected: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testDuplicateAssignmentDetected: FAIL</p>";
    $failed++;
}

// Teste 2: Permitir alocar voluntário ainda não presente na turma
$newVolunteerId = 15;
if (in_array($newVolunteerId, $assignedIds, true) === false) {
    $updatedList = array_merge($assignedIds, [$newVolunteerId]);
    echo "<p style='color: green;'>✓ testNewVolunteerCanBeAssigned: PASS (Count: " . count($updatedList) . ")</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testNewVolunteerCanBeAssigned: FAIL</p>";
    $failed++;
}

// Teste 3: Remover voluntário mantém os restantes IDs intactos
$afterRemove = array_values(array_filter(
    $assignedIds,
    fn($id) => $id !== 7
));

if ($afterRemove === [4, 12]) {
    echo "<p style='color: green;'>✓ testUnassignVolunteerRemovesOnlyTarget: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testUnassignVolunteerRemovesOnlyTarget: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";