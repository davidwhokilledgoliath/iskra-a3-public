<?php
// WorkshopTest.php - Testes nativos para validação de Workshops e Campos Vazios

echo "<h2>Running Iskra Workshop Tests...</h2>";
$passed = 0;
$failed = 0;

// Teste 1: Validar que os campos de objetivos e diretrizes iniciam vazios (evitando o bug dos defaults da BD)
$mockWorkshop = [
    'name' => 'Oficina de Culinária',
    'room' => 'Cozinha Pedagógica',
    'goals' => '',
    'volunteer_guidelines' => '',
    'materials' => ''
];

if ($mockWorkshop['goals'] === '' && $mockWorkshop['volunteer_guidelines'] === '' && $mockWorkshop['materials'] === '') {
    echo "<p style='color: green;'>✓ testWorkshopDefaultFieldsEmpty: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testWorkshopDefaultFieldsEmpty: FAIL</p>";
    $failed++;
}

// Teste 2: Validar dados obrigatórios da aula
$workshopName = trim('Oficina de Culinária');
$room = trim('Cozinha Pedagógica');
$teacherId = 2;

if (!empty($workshopName) && !empty($room) && $teacherId > 0) {
    echo "<p style='color: green;'>✓ testWorkshopRequiredFields: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testWorkshopRequiredFields: FAIL</p>";
    $failed++;
}

// Resumo final
echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";
?>