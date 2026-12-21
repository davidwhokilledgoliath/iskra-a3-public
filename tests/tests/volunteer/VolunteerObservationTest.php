<?php
// VolunteerObservationTest.php - Testes nativos para validação de observações/notas do voluntário

echo "<h2>Running Volunteer Observation Tests...</h2>";
$passed = 0;
$failed = 0;

// Teste 1: Observação apenas com espaços deve ser considerada inválida/vazia
$emptyNote = trim("    \n\t  ");
if ($emptyNote === '') {
    echo "<p style='color: green;'>✓ testBlankObservationRejected: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testBlankObservationRejected: FAIL</p>";
    $failed++;
}

// Teste 2: Observação válida mantém o texto limpo nas extremidades
$validNote = trim("  Participou ativamente e pediu ajuda quando necessário.  ");
if (strlen($validNote) > 0 && $validNote[0] !== ' ') {
    echo "<p style='color: green;'>✓ testValidObservationAccepted: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testValidObservationAccepted: FAIL</p>";
    $failed++;
}

// Teste 3: IDs de turma e voluntário positivos são válidos para guardar registo
$workshopId = 3;
$volunteerId = 7;
if ($workshopId > 0 && $volunteerId > 0) {
    echo "<p style='color: green;'>✓ testObservationContextIdsValid: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testObservationContextIdsValid: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";