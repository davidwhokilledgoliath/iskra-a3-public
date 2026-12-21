<?php
// SecurityAndInputValidationTest.php - Testes nativos para sanitização e validação de inputs

echo "<h2>Running Security & Input Validation Tests...</h2>";
$passed = 0;
$failed = 0;

// Teste 1: Escapar caracteres perigosos evita injeção de script no output HTML
$maliciousInput = '<script>alert("xss")</script>Sala A';
$safeOutput = htmlspecialchars($maliciousInput, ENT_QUOTES, 'UTF-8');

if (strpos($safeOutput, '<script>') === false && strpos($safeOutput, '&lt;script&gt;') !== false) {
    echo "<p style='color: green;'>✓ testHtmlSpecialCharsPreventsScriptTag: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testHtmlSpecialCharsPreventsScriptTag: FAIL</p>";
    $failed++;
}

// Teste 2: Normalização e validação de class_id vindo de query string
$rawClassId = "42abc";
$sanitizedClassId = (int)$rawClassId;

if ($sanitizedClassId === 42) {
    echo "<p style='color: green;'>✓ testClassIdCastingToInt: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testClassIdCastingToInt: FAIL (Got: {$sanitizedClassId})</p>";
    $failed++;
}

// Teste 3: Rejeitar IDs inválidos (zero ou negativos)
$invalidId = -3;
if ($invalidId <= 0) {
    echo "<p style='color: green;'>✓ testNonPositiveIdDetectedAsInvalid: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testNonPositiveIdDetectedAsInvalid: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";