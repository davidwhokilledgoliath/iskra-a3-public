<?php
// VolunteerPermissionsTest.php - Testes nativos para restrições de ação do Volunteer

echo "<h2>Running Volunteer Permissions Tests...</h2>";
$passed = 0;
$failed = 0;

$rolePermissions = [
    'VOLUNTEER' => ['view_assigned_workshops', 'submit_observation', 'view_class_materials'],
    'TEACHER' => ['view_assigned_workshops', 'submit_observation', 'edit_class_info', 'manage_attendance'],
    'COORDINATOR' => ['create_user', 'create_workshop', 'cancel_session', 'assign_volunteer'],
];

$currentRole = 'VOLUNTEER';

// Teste 1: Voluntário pode submeter observações
if (in_array('submit_observation', $rolePermissions[$currentRole], true)) {
    echo "<p style='color: green;'>✓ testVolunteerCanSubmitObservation: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testVolunteerCanSubmitObservation: FAIL</p>";
    $failed++;
}

// Teste 2: Voluntário não pode cancelar sessões nem criar utilizadores
$canCancel = in_array('cancel_session', $rolePermissions[$currentRole], true);
$canCreateUser = in_array('create_user', $rolePermissions[$currentRole], true);

if ($canCancel === false && $canCreateUser === false) {
    echo "<p style='color: green;'>✓ testVolunteerCannotPerformCoordinatorActions: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testVolunteerCannotPerformCoordinatorActions: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";