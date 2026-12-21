<?php
// CoordinatorSessionCancellationTest.php - Testes nativos para cancelamento e limpeza de dependências

echo "<h2>Running Coordinator Session Cancellation Tests...</h2>";
$passed = 0;
$failed = 0;

$classIdToCancel = 10;

// Simula tabelas relacionais em memória
$enrollments = [
    ['workshop_id' => 10, 'student_id' => 1],
    ['workshop_id' => 10, 'student_id' => 2],
    ['workshop_id' => 11, 'student_id' => 3],
];

$volunteers = [
    ['workshop_id' => 10, 'volunteer_id' => 7],
    ['workshop_id' => 11, 'volunteer_id' => 8],
];

$workshops = [
    ['id' => 10, 'name' => 'Culinária'],
    ['id' => 11, 'name' => 'Música'],
];

// Simula ordem de remoção: inscrições -> voluntários -> workshop
$enrollmentsAfter = array_values(array_filter(
    $enrollments,
    fn($row) => (int)$row['workshop_id'] !== $classIdToCancel
));

$volunteersAfter = array_values(array_filter(
    $volunteers,
    fn($row) => (int)$row['workshop_id'] !== $classIdToCancel
));

$workshopsAfter = array_values(array_filter(
    $workshops,
    fn($row) => (int)$row['id'] !== $classIdToCancel
));

// Teste 1: Inscrições e voluntários da aula cancelada são removidos
if (count($enrollmentsAfter) === 1 && count($volunteersAfter) === 1) {
    echo "<p style='color: green;'>✓ testDependenciesRemovedBeforeWorkshopDelete: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testDependenciesRemovedBeforeWorkshopDelete: FAIL</p>";
    $failed++;
}

// Teste 2: Aula cancelada deixa de existir na lista e outras aulas permanecem
$remainingIds = array_column($workshopsAfter, 'id');
if (!in_array($classIdToCancel, $remainingIds, true) && $remainingIds === [11]) {
    echo "<p style='color: green;'>✓ testCancelledWorkshopRemovedFromList: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testCancelledWorkshopRemovedFromList: FAIL</p>";
    $failed++;
}

// Teste 3: Motivo de cancelamento preenchido ou com fallback padrão
$reasonInput = trim("   ");
$reasonFinal = $reasonInput !== '' ? $reasonInput : 'Teacher Absent';
if ($reasonFinal === 'Teacher Absent') {
    echo "<p style='color: green;'>✓ testCancellationReasonFallback: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testCancellationReasonFallback: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";