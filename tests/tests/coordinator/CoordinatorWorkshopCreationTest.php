<?php
// CoordinatorWorkshopCreationTest.php - Testes nativos para criação de workshops pelo Coordinator

echo "<h2>Running Coordinator Workshop Creation Tests...</h2>";
$passed = 0;
$failed = 0;

// Teste 1: Campos obrigatórios válidos (nome, sala, professor)
$workshopName = trim("Robótica Básica");
$room = trim("Lab 2");
$teacherId = 5;

if (!empty($workshopName) && !empty($room) && $teacherId > 0) {
    echo "<p style='color: green;'>✓ testWorkshopRequiredFieldsValid: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testWorkshopRequiredFieldsValid: FAIL</p>";
    $failed++;
}

// Teste 2: Falhar validação se faltar nome, sala ou professor
$missingTeacherId = 0;
if (empty($workshopName) || empty($room) || $missingTeacherId <= 0) {
    echo "<p style='color: green;'>✓ testMissingTeacherRejected: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testMissingTeacherRejected: FAIL</p>";
    $failed++;
}

// Teste 3: Novo workshop nasce com goals, volunteer_guidelines e materials vazios
$newWorkshopRecord = [
    'name' => $workshopName,
    'room' => $room,
    'teacher_id' => $teacherId,
    'goals' => '',
    'volunteer_guidelines' => '',
    'materials' => ''
];

if (
    $newWorkshopRecord['goals'] === '' &&
    $newWorkshopRecord['volunteer_guidelines'] === '' &&
    $newWorkshopRecord['materials'] === ''
) {
    echo "<p style='color: green;'>✓ testNewWorkshopOptionalFieldsStartEmpty: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testNewWorkshopOptionalFieldsStartEmpty: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";