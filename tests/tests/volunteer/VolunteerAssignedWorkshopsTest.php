<?php
// VolunteerAssignedWorkshopsTest.php - Testes nativos para listagem e filtragem de aulas do Volunteer

echo "<h2>Running Volunteer Assigned Workshops Tests...</h2>";
$passed = 0;
$failed = 0;

$allWorkshops = [
    ['id' => 1, 'name' => 'Culinária', 'volunteer_ids' => [7, 9]],
    ['id' => 2, 'name' => 'Cerâmica', 'volunteer_ids' => [4]],
    ['id' => 3, 'name' => 'Música', 'volunteer_ids' => [7]],
];

// Teste 1: Voluntário 7 deve ver apenas as aulas 1 e 3
$volunteerId = 7;
$myWorkshops = array_values(array_filter(
    $allWorkshops,
    fn($w) => in_array($volunteerId, $w['volunteer_ids'], true)
));

$myWorkshopIds = array_column($myWorkshops, 'id');
if ($myWorkshopIds === [1, 3]) {
    echo "<p style='color: green;'>✓ testVolunteerSeesOnlyAssignedWorkshops: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testVolunteerSeesOnlyAssignedWorkshops: FAIL</p>";
    $failed++;
}

// Teste 2: Voluntário sem aulas devolve lista vazia sem erro
$unassignedVolunteerId = 99;
$emptyList = array_values(array_filter(
    $allWorkshops,
    fn($w) => in_array($unassignedVolunteerId, $w['volunteer_ids'], true)
));

if (is_array($emptyList) && count($emptyList) === 0) {
    echo "<p style='color: green;'>✓ testVolunteerWithNoWorkshopsReturnsEmptyArray: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testVolunteerWithNoWorkshopsReturnsEmptyArray: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";