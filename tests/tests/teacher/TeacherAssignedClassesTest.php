<?php
// TeacherAssignedClassesTest.php - Testes nativos para listagem e filtragem de aulas do Teacher

echo "<h2>Running Teacher Assigned Classes Tests...</h2>";
$passed = 0;
$failed = 0;

$workshops = [
    ['id' => 1, 'name' => 'Culinária', 'teacher_id' => 5],
    ['id' => 2, 'name' => 'Cerâmica', 'teacher_id' => 8],
    ['id' => 3, 'name' => 'Robótica', 'teacher_id' => 5],
];

// Teste 1: Professor 5 vê apenas as aulas atribuídas a ele (1 e 3)
$teacherId = 5;
$myClasses = array_values(array_filter(
    $workshops,
    fn($w) => (int)$w['teacher_id'] === $teacherId
));

$myClassIds = array_column($myClasses, 'id');
if ($myClassIds === [1, 3]) {
    echo "<p style='color: green;'>✓ testTeacherSeesOnlyOwnClasses: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testTeacherSeesOnlyOwnClasses: FAIL</p>";
    $failed++;
}

// Teste 2: Professor sem aulas devolve lista vazia sem erro
$teacherWithoutClasses = 99;
$emptyClasses = array_values(array_filter(
    $workshops,
    fn($w) => (int)$w['teacher_id'] === $teacherWithoutClasses
));

if (is_array($emptyClasses) && count($emptyClasses) === 0) {
    echo "<p style='color: green;'>✓ testTeacherWithNoClassesReturnsEmptyArray: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testTeacherWithNoClassesReturnsEmptyArray: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";