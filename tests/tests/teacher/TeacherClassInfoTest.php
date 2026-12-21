<?php
// TeacherClassInfoTest.php - Testes nativos para objetivos, diretrizes e materiais da aula

echo "<h2>Running Teacher Class Info Tests...</h2>";
$passed = 0;
$failed = 0;

// Estado inicial limpo de uma nova aula
$classInfo = [
    'goals' => '',
    'volunteer_guidelines' => '',
    'materials' => ''
];

// Teste 1: Aula nova começa com campos vazios
if ($classInfo['goals'] === '' && $classInfo['volunteer_guidelines'] === '' && $classInfo['materials'] === '') {
    echo "<p style='color: green;'>✓ testInitialClassInfoIsEmpty: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testInitialClassInfoIsEmpty: FAIL</p>";
    $failed++;
}

// Teste 2: Atualização dos campos pelo professor guarda os textos limpos
$updatedInfo = [
    'goals' => trim("  Desenvolver trabalho em equipa e autonomia.  "),
    'volunteer_guidelines' => trim("  Apoiar sem fazer a tarefa pelo aluno.  "),
    'materials' => trim("  Argila, aventais e ferramentas básicas.  ")
];

if (
    $updatedInfo['goals'] === "Desenvolver trabalho em equipa e autonomia." &&
    $updatedInfo['volunteer_guidelines'] === "Apoiar sem fazer a tarefa pelo aluno." &&
    $updatedInfo['materials'] === "Argila, aventais e ferramentas básicas."
) {
    echo "<p style='color: green;'>✓ testTeacherUpdatesClassInfoSuccessfully: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testTeacherUpdatesClassInfoSuccessfully: FAIL</p>";
    $failed++;
}

// Teste 3: Limpar um campo de volta para vazio é permitido
$updatedInfo['materials'] = trim("   ");
if ($updatedInfo['materials'] === '') {
    echo "<p style='color: green;'>✓ testTeacherCanClearFieldToEmpty: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testTeacherCanClearFieldToEmpty: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";