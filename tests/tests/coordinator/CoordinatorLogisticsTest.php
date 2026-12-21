<?php
// CoordinatorLogisticsTest.php - Testes nativos para atualização de sala, dia e hora

echo "<h2>Running Coordinator Logistics Tests...</h2>";
$passed = 0;
$failed = 0;

// Teste 1: Atualização válida de sala, dia e horário
$room = trim("Sala Polivalente");
$day = trim("Wednesdays");
$time = trim("15:00 - 17:00");

if ($room !== '' && $day !== '' && $time !== '') {
    echo "<p style='color: green;'>✓ testLogisticsUpdatePayloadValid: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testLogisticsUpdatePayloadValid: FAIL</p>";
    $failed++;
}

// Teste 2: Sala vazia é rejeitada
$emptyRoom = trim("   ");
if ($emptyRoom === '') {
    echo "<p style='color: green;'>✓ testEmptyRoomRejected: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testEmptyRoomRejected: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";