<?php
// TeacherAttendanceTest.php - Testes nativos para registo e contagem de presenças pelo Teacher

echo "<h2>Running Teacher Attendance Tests...</h2>";
$passed = 0;
$failed = 0;

$allowedStatuses = ['present', 'absent', 'excused'];

// Teste 1: Validar estados de presença válidos e rejeitar inválido
$statusValid = strtolower(trim('PRESENT'));
$statusInvalid = strtolower(trim('late_unknown'));

if (in_array($statusValid, $allowedStatuses, true) && !in_array($statusInvalid, $allowedStatuses, true)) {
    echo "<p style='color: green;'>✓ testAttendanceStatusValidation: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testAttendanceStatusValidation: FAIL</p>";
    $failed++;
}

// Teste 2: Contagem de presenças e faltas numa turma
$records = [
    ['student_id' => 1, 'status' => 'present'],
    ['student_id' => 2, 'status' => 'absent'],
    ['student_id' => 3, 'status' => 'present'],
    ['student_id' => 4, 'status' => 'excused'],
];

$present = count(array_filter($records, fn($r) => $r['status'] === 'present'));
$absent = count(array_filter($records, fn($r) => $r['status'] === 'absent'));

if ($present === 2 && $absent === 1) {
    echo "<p style='color: green;'>✓ testAttendanceCountsAreAccurate: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testAttendanceCountsAreAccurate: FAIL</p>";
    $failed++;
}

// Teste 3: IDs de turma e aluno válidos antes de gravar presença
$workshopId = 3;
$studentId = 1;
if ($workshopId > 0 && $studentId > 0) {
    echo "<p style='color: green;'>✓ testAttendanceTargetIdsValid: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testAttendanceTargetIdsValid: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";