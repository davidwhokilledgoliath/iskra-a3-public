<?php
// coordinator_manage_session.php - Coordinator Dedicated Class Management & Operations Panel
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'COORDINATOR');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

// Get logged user or fallback to Coordinator
$currentUserId = $_SESSION['user_id'] ?? 0;

$stmtUser = $pdo->prepare("SELECT id, name, role FROM users WHERE id = :id");
$stmtUser->execute(['id' => $currentUserId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

if (!$user || strtoupper($user['role']) !== 'COORDINATOR') {
    $stmtFallback = $pdo->query("SELECT id, name, role FROM users WHERE role = 'COORDINATOR' LIMIT 1");
    $user = $stmtFallback->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $currentUserId = (int)$user['id'];
    }
}

$userName = $user['name'] ?? $_SESSION['user_name'] ?? 'Claudia';
$userRole = strtoupper($user['role'] ?? $_SESSION['user_role'] ?? 'COORDINATOR');

$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// Get Workshop ID from URL
$classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 1;

// Process Actions (Update Details, Manage Volunteers, Cancel Session)
$actionFeedback = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !iskraCheckCsrf()) { http_response_code(403); exit('Invalid form token'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actionType = $_POST['action_type'] ?? '';

    if ($actionType === 'update_logistics') {
        $newRoom = trim($_POST['room'] ?? '');
        $newDay = trim($_POST['schedule_day'] ?? '');
        $newTime = trim($_POST['schedule_time'] ?? '');

        $stmtUpd = $pdo->prepare("UPDATE workshops SET room = :room, schedule_day = :sday, schedule_time = :stime WHERE id = :id");
        $stmtUpd->execute([
            'room' => $newRoom,
            'sday' => $newDay,
            'stime' => $newTime,
            'id' => $classId
        ]);
        $actionFeedback = "Logistics updated: Room '{$newRoom}' | {$newDay} at {$newTime}.";
    } elseif ($actionType === 'assign_volunteer') {
        $volunteerId = (int)($_POST['volunteer_id'] ?? 0);
        if ($volunteerId > 0) {
            // Check if already assigned
            $chk = $pdo->prepare("SELECT COUNT(*) FROM workshop_volunteers WHERE workshop_id = :wid AND volunteer_id = :vid");
            $chk->execute(['wid' => $classId, 'vid' => $volunteerId]);
            if ($chk->fetchColumn() == 0) {
                $ins = $pdo->prepare("INSERT INTO workshop_volunteers (workshop_id, volunteer_id) VALUES (:wid, :vid)");
                $ins->execute(['wid' => $classId, 'vid' => $volunteerId]);
                $actionFeedback = "New volunteer successfully assigned to class.";
            } else {
                $actionFeedback = "Volunteer is already assigned to this class.";
            }
        }
    } elseif ($actionType === 'remove_volunteer') {
        $volunteerId = (int)($_POST['volunteer_id'] ?? 0);
        if ($volunteerId > 0) {
            $del = $pdo->prepare("DELETE FROM workshop_volunteers WHERE workshop_id = :wid AND volunteer_id = :vid");
            $del->execute(['wid' => $classId, 'vid' => $volunteerId]);
            $actionFeedback = "Volunteer unassigned from session.";
        }
    } elseif ($actionType === 'cancel_session') {
        $reason = trim($_POST['cancel_reason'] ?? 'Teacher Absent');
        
        try {
            $pdo->beginTransaction();
            
            // Apagar dependências e o workshop para desaparecer da listagem
            $pdo->prepare("DELETE FROM workshop_enrollments WHERE workshop_id = :id")->execute(['id' => $classId]);
            $pdo->prepare("DELETE FROM workshop_volunteers WHERE workshop_id = :id")->execute(['id' => $classId]);
            $pdo->prepare("DELETE FROM workshops WHERE id = :id")->execute(['id' => $classId]);
            
            $pdo->commit();
            
            header("Location: coordinator_workshops.php?msg=cancelled");
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $actionFeedback = "Error cancelling session: " . $e->getMessage();
        }
    }
}

// 1. Fetch Class Details & Teacher
$sqlClass = "
    SELECT 
        w.id AS workshop_id,
        w.name AS workshop_name,
        w.schedule_day,
        w.schedule_time,
        w.room,
        u.id AS teacher_id,
        u.name AS teacher_name,
        u.email AS teacher_email
    FROM workshops w
    LEFT JOIN users u ON w.teacher_id = u.id
    WHERE w.id = :id
";
$stmtClass = $pdo->prepare($sqlClass);
$stmtClass->execute(['id' => $classId]);
$classData = $stmtClass->fetch(PDO::FETCH_ASSOC);

if (!$classData) {
    header("Location: coordinator_workshops.php");
    exit;
}

// 2. Fetch Assigned Volunteers
$sqlAssignedVols = "
    SELECT u.id, u.name, u.email
    FROM workshop_volunteers wv
    INNER JOIN users u ON wv.volunteer_id = u.id
    WHERE wv.workshop_id = :wid
    ORDER BY u.name ASC
";
$stmtAssignedVols = $pdo->prepare($sqlAssignedVols);
$stmtAssignedVols->execute(['wid' => $classId]);
$assignedVolunteers = $stmtAssignedVols->fetchAll(PDO::FETCH_ASSOC);

// 3. Fetch All Available Volunteers for Assignment Dropdown
$allVolunteers = $pdo->query("SELECT id, name FROM users WHERE role = 'VOLUNTEER' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// 4. Fetch Enrolled Students Count
$stmtStudCount = $pdo->prepare("SELECT COUNT(*) FROM workshop_enrollments WHERE workshop_id = :wid");
$stmtStudCount->execute(['wid' => $classId]);
$studentCount = (int)$stmtStudCount->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Class Management (Coordinator)</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .sidebar-transition { transition: width 0.25s cubic-bezier(0.4, 0, 0.2, 1); }
    </style>
</head>
<body class="bg-slate-100/70 min-h-screen text-slate-800 flex antialiased selection:bg-[#1B6B65] selection:text-white">

    <!-- Collapsible Sidebar -->
    <aside id="sidebar" class="sidebar-transition w-64 bg-white min-h-screen border-r border-slate-200/80 p-5 flex flex-col justify-between shrink-0 relative z-20 group">
        
        <!-- Toggle Collapse Button -->
        <button id="sidebarToggle" onclick="toggleSidebar()" class="absolute -right-3 top-7 bg-white border border-slate-200 rounded-full p-1 text-slate-400 hover:text-slate-700 shadow-sm transition hover:scale-110">
            <svg id="toggleIcon" class="w-3.5 h-3.5 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
        </button>

        <div class="space-y-8">
            <!-- Logo Header -->
            <div class="px-2 flex items-center justify-between">
                <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight flex items-center sidebar-text">
                    iskra<span class="text-[#1B6B65] text-3xl leading-none">.</span>
                </h1>
                <span class="sidebar-collapsed-logo hidden text-xl font-black text-[#1B6B65]">i.</span>
            </div>

            <!-- Navigation Links do Coordinator com a Subcategoria Ativa -->
            <nav class="space-y-1">
                <a href="coordinator_dashboard.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                    <span class="sidebar-text truncate">Overview</span>
                </a>
                <a href="coordinator_students.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 100 8.292 4 4 0 000-8.292zm0 0h.01M15 21H9a6 6 0 016-6h-6a6 6 0 016 6z"/></svg>
                    <span class="sidebar-text truncate">All Students</span>
                </a>
                <a href="coordinator_staff.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span class="sidebar-text truncate">Volunteers &amp; Staff</span>
                </a>

                <!-- Categoria Pai + Subcategoria Ativa -->
                <div class="space-y-1">
                    <a href="coordinator_workshops.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                        <span class="sidebar-text truncate">Workshops &amp; Classes</span>
                    </a>

                    <!-- Subcategoria Class Management -->
                    <div class="pl-6 space-y-1 sidebar-text">
                        <a href="coordinator_manage_session.php?class_id=<?= (int)$classId ?>" class="flex items-center space-x-2 bg-[#1B6B65] text-white px-3 py-2 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                            <span class="truncate">Class Management</span>
                        </a>
                    </div>
                </div>
            </nav>
        </div>

        <!-- User Profile & Logout -->
        <div class="border-t border-slate-100 pt-4 space-y-3">
            <div class="flex items-center space-x-3 px-1">
                <div class="w-9 h-9 rounded-full bg-[#1B6B65] text-white flex items-center justify-center font-bold text-xs shadow-md shadow-[#1B6B65]/20 shrink-0">
                    <?= htmlspecialchars($userInitials) ?>
                </div>
                <div class="flex-1 min-w-0 sidebar-text">
                    <p class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($userName) ?></p>
                    <p class="text-[10px] font-semibold text-indigo-600 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 animate-pulse"></span> Active Session
                    </p>
                </div>
            </div>
            <a href="<?= htmlspecialchars(iskraUrl('/logout.php'),ENT_QUOTES,'UTF-8') ?>" class="text-xs font-semibold text-slate-400 hover:text-rose-600 transition flex items-center gap-2 px-1 pt-1 sidebar-text">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                <span>Log out</span>
            </a>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 p-8 space-y-6 overflow-y-auto">

        <!-- Top Header Navigation -->
        <div class="flex justify-between items-center">
            <a href="coordinator_workshops.php" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to Workshops Directory
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-indigo-100 text-indigo-700 border border-indigo-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Feedback Alert Banner -->
        <?php if (!empty($actionFeedback)): ?>
            <div class="bg-indigo-50 border border-indigo-200 text-indigo-900 rounded-2xl p-4 text-xs font-semibold shadow-xs flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-indigo-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span><?= htmlspecialchars($actionFeedback) ?></span>
                </div>
            </div>
        <?php endif; ?>

        <!-- Class Operational Header -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex items-center space-x-3">
                        <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight"><?= htmlspecialchars($classData['workshop_name']) ?></h2>
                        <span class="text-xs font-extrabold px-3 py-1 rounded-full bg-slate-100 text-slate-600 border border-slate-200">
                            <?= (int)$studentCount ?> Students Enrolled
                        </span>
                    </div>
                    <p class="text-xs font-medium text-slate-500 mt-1">
                        Schedule: <strong class="text-slate-700"><?= htmlspecialchars($classData['schedule_day'] . ' • ' . $classData['schedule_time']) ?></strong> &bull; Location: <strong class="text-slate-700"><?= htmlspecialchars($classData['room'] ?? 'Main Room') ?></strong>
                    </p>
                </div>

                <div class="flex items-center space-x-3">
                    <span class="text-xs font-extrabold px-3.5 py-2 rounded-xl bg-teal-50 text-[#1B6B65] border border-teal-200/60">
                        Lead Teacher: <?= htmlspecialchars($classData['teacher_name'] ?? 'Unassigned') ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

            <!-- Painel 1: Gestão de Voluntários Alocados -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200/60 shadow-xs space-y-5">
                <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                    <h3 class="text-base font-extrabold text-slate-900 flex items-center gap-2">
                        <span>Assigned Volunteer Team</span>
                        <span class="text-xs bg-emerald-100 text-emerald-800 font-extrabold px-2.5 py-0.5 rounded-full border border-emerald-200/60">
                            <?= count($assignedVolunteers) ?> Volunteers
                        </span>
                    </h3>
                </div>

                <!-- Lista de Voluntários Alocados -->
                <div class="space-y-3">
                    <?php if (empty($assignedVolunteers)): ?>
                        <div class="bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl text-xs font-medium">
                            ⚠️ No volunteers assigned to this session yet. Please assign at least 1 volunteer below.
                        </div>
                    <?php else: ?>
                        <?php foreach ($assignedVolunteers as $vol): ?>
                            <div class="flex justify-between items-center p-3.5 bg-slate-50/80 rounded-2xl border border-slate-200/60 text-xs">
                                <div class="flex items-center space-x-3">
                                    <div class="w-8 h-8 rounded-full bg-[#1B6B65] text-white font-bold flex items-center justify-center shrink-0">
                                        <?= strtoupper(substr($vol['name'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div class="font-extrabold text-slate-800"><?= htmlspecialchars($vol['name']) ?></div>
                                        <div class="text-[10px] text-slate-400 font-medium"><?= htmlspecialchars($vol['email']) ?></div>
                                    </div>
                                </div>
                                <form method="POST" action="coordinator_manage_session.php?class_id=<?= (int)$classId ?>" onsubmit="return confirm('Remove this volunteer from class?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(iskraCsrf()) ?>">
                                    <input type="hidden" name="action_type" value="remove_volunteer">
                                    <input type="hidden" name="volunteer_id" value="<?= (int)$vol['id'] ?>">
                                    <button type="submit" class="text-rose-600 hover:text-rose-800 font-extrabold text-[11px] px-2.5 py-1 rounded-lg hover:bg-rose-50 transition">
                                        Remove
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Adicionar Novo Voluntário -->
                <form method="POST" action="coordinator_manage_session.php?class_id=<?= (int)$classId ?>" class="pt-3 border-t border-slate-100 flex gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(iskraCsrf()) ?>">
                    <input type="hidden" name="action_type" value="assign_volunteer">
                    <select name="volunteer_id" required class="flex-1 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-700">
                        <option value="">Select Volunteer to Assign...</option>
                        <?php foreach ($allVolunteers as $vOpt): ?>
                            <option value="<?= (int)$vOpt['id'] ?>"><?= htmlspecialchars($vOpt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="px-4 py-2 bg-[#1B6B65] hover:bg-[#14524E] text-white font-bold text-xs rounded-xl transition shadow-xs">
                        + Assign
                    </button>
                </form>
            </div>

            <!-- Painel 2: Ajuste de Logística & Cancelamento -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200/60 shadow-xs space-y-5">
                <div class="border-b border-slate-100 pb-3">
                    <h3 class="text-base font-extrabold text-slate-900">Update Logistics &amp; Schedule</h3>
                </div>

                <!-- Formulário de Alteração de Horário / Sala -->
                <form method="POST" action="coordinator_manage_session.php?class_id=<?= (int)$classId ?>" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(iskraCsrf()) ?>">
                    <input type="hidden" name="action_type" value="update_logistics">
                    
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Weekday</label>
                            <input type="text" name="schedule_day" value="<?= htmlspecialchars($classData['schedule_day'] ?? '') ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-xs font-semibold">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Time</label>
                            <input type="text" name="schedule_time" value="<?= htmlspecialchars($classData['schedule_time'] ?? '') ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-xs font-semibold">
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Assigned Room / Facility</label>
                        <input type="text" name="room" value="<?= htmlspecialchars($classData['room'] ?? '') ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-xs font-semibold">
                    </div>

                    <button type="submit" class="w-full py-2.5 bg-[#1B6B65] hover:bg-[#14524E] text-white font-bold text-xs rounded-xl transition shadow-sm">
                        Save Logistics Changes
                    </button>
                </form>

                <!-- Zona de Cancelamento de Emergência -->
                <div class="pt-4 border-t border-slate-100 space-y-3">
                    <h4 class="text-xs font-extrabold text-rose-900 uppercase tracking-wider">Cancel Class Session</h4>
                    <form method="POST" action="coordinator_manage_session.php?class_id=<?= (int)$classId ?>" onsubmit="return confirm('Are you sure you want to cancel and delete this class session?');" class="bg-rose-50 border border-rose-200/80 p-4 rounded-2xl space-y-3">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(iskraCsrf()) ?>">
                        <input type="hidden" name="action_type" value="cancel_session">
                        <label class="block text-[11px] font-bold text-rose-900">Reason for Cancellation:</label>
                        <select name="cancel_reason" class="w-full bg-white border border-rose-200 rounded-xl p-2 text-xs font-semibold text-rose-900">
                            <option value="Teacher Absent">Teacher Absent</option>
                            <option value="Kitchen / Facility Maintenance">Kitchen / Facility Maintenance</option>
                            <option value="Weather / Safety Precaution">Weather / Safety Precaution</option>
                            <option value="Low Attendance Expected">Low Attendance Expected</option>
                        </select>
                        <button type="submit" class="w-full py-2 bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs rounded-xl transition">
                            Confirm Cancellation
                        </button>
                    </form>
                </div>

            </div>

        </div>

    </div>

    <!-- JavaScript para a Sidebar Retrátil -->
    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const toggleIcon = document.getElementById('toggleIcon');
            const sidebarTexts = document.querySelectorAll('.sidebar-text');
            const collapsedLogo = document.querySelector('.sidebar-collapsed-logo');

            if (sidebar.classList.contains('w-64')) {
                sidebar.classList.remove('w-64');
                sidebar.classList.add('w-20');
                toggleIcon.classList.add('rotate-180');
                sidebarTexts.forEach(el => el.classList.add('hidden'));
                collapsedLogo.classList.remove('hidden');
            } else {
                sidebar.classList.remove('w-20');
                sidebar.classList.add('w-64');
                toggleIcon.classList.remove('rotate-180');
                sidebarTexts.forEach(el => el.classList.remove('hidden'));
                collapsedLogo.classList.add('hidden');
            }
        }
    </script>

</body>
</html>