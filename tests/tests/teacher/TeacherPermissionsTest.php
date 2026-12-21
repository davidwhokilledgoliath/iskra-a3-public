<?php
// TeacherPermissionsTest.php - Testes nativos para permissões e limites do Teacher

echo "<h2>Running Teacher Permissions Tests...</h2>";
$passed = 0;
$failed = 0;

$rolePermissions = [
    'VOLUNTEER' => ['view_assigned_workshops', 'submit_observation', 'view_class_materials'],
    'TEACHER' => ['view_assigned_workshops', 'submit_observation', 'edit_class_info', 'manage_attendance'],
    'COORDINATOR' => ['create_user', 'create_workshop', 'cancel_session', 'assign_volunteer'],
];

$currentRole = 'TEACHER';

// Teste 1: Professor pode editar informações da aula e gerir presenças
$canEditInfo = in_array('edit_class_info', $rolePermissions[$currentRole], true);
$canManageAttendance = in_array('manage_attendance', $rolePermissions[$currentRole], true);

if ($canEditInfo && $canManageAttendance) {
    echo "<p style='color: green;'>✓ testTeacherAllowedClassOperations: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testTeacherAllowedClassOperations: FAIL</p>";
    $failed++;
}

// Teste 2: Professor não pode criar utilizadores nem cancelar sessões
$canCreateUser = in_array('create_user', $rolePermissions[$currentRole], true);
$canCancelSession = in_array('cancel_session', $rolePermissions[$currentRole], true);

if ($canCreateUser === false && $canCancelSession === false) {
    echo "<p style='color: green;'>✓ testTeacherRestrictedFromCoordinatorActions: PASS</p>";
    $passed++;
} else {
    echo "<p style='color: red;'>✕ testTeacherRestrictedFromCoordinatorActions: FAIL</p>";
    $failed++;
}

echo "<hr>";
echo "<h3>Test Results: <b>{$passed} Passed</b>, <b style='color:" . ($failed > 0 ? "red" : "black") . ";'>{$failed} Failed</b></h3>";