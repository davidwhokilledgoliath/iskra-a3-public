<?php
// student_profile.php - Dynamic Student Profile View (Iskra PostgreSQL Schema)
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'TEACHER');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

// Authentication Check
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'User';
$userRole = strtoupper(trim($_SESSION['user_role'] ?? 'VOLUNTEER'));

// User Initials for Avatar
$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// Contar quantas observações rejeitadas com feedback este voluntário tem por rever (para o menu global)
$stmtVolunteerAlerts = $pdo->prepare("
    SELECT COUNT(id) AS alert_count 
    FROM observations 
    WHERE author_id = :volunteer_id 
      AND status = 'rejected' 
      AND rejection_feedback IS NOT NULL
");
$stmtVolunteerAlerts->execute(['volunteer_id' => $userId]);
$alertRow = $stmtVolunteerAlerts->fetch(PDO::FETCH_ASSOC);
$volunteerAlertCount = (int)($alertRow['alert_count'] ?? 0);

// 1. Fetch ONLY students enrolled in workshops assigned to the logged-in user
$myStudents = [];

if ($userRole === 'ADMIN' || $userRole === 'COORDINATOR') {
    $stmtAllStudents = $pdo->query("SELECT id, name, group_name FROM students ORDER BY name ASC");
    $myStudents = $stmtAllStudents->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmtMyStudents = $pdo->prepare("
        SELECT DISTINCT s.id, s.name, s.group_name
        FROM students s
        INNER JOIN workshop_enrollments we ON s.id = we.student_id
        INNER JOIN workshop_volunteers wv ON we.workshop_id = wv.workshop_id
        WHERE wv.volunteer_id = :volunteer_id
        ORDER BY s.name ASC
    ");
    $stmtMyStudents->execute(['volunteer_id' => $userId]);
    $myStudents = $stmtMyStudents->fetchAll(PDO::FETCH_ASSOC);
}

// Extrair um array plano com os IDs dos alunos permitidos para este utilizador
$allowedStudentIds = array_column($myStudents, 'id');

// 2. Determine target student ID dynamically
$requestedStudentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

$studentId = 0;
if ($requestedStudentId > 0 && ($userRole === 'ADMIN' || $userRole === 'COORDINATOR' || in_array($requestedStudentId, $allowedStudentIds))) {
    $studentId = $requestedStudentId;
} elseif (!empty($myStudents)) {
    $studentId = (int)$myStudents[0]['id'];
}

// 3. Fetch student details from PostgreSQL database
$student = null;
if ($studentId > 0) {
    $stmtStudent = $pdo->prepare("
        SELECT s.id, s.name, s.age, s.group_name, s.support_tag, s.support_notes,
               COUNT(DISTINCT we.workshop_id) AS enrolled_workshops_count
        FROM students s
        LEFT JOIN workshop_enrollments we ON s.id = we.student_id
        WHERE s.id = :student_id
        GROUP BY s.id, s.name, s.age, s.group_name, s.support_tag, s.support_notes
    ");
    $stmtStudent->execute(['student_id' => $studentId]);
    $student = $stmtStudent->fetch(PDO::FETCH_ASSOC);
}

// Student Avatar Initial
$studentInitial = !empty($student['name']) ? strtoupper(substr($student['name'], 0, 1)) : 'S';

// 4. Fetch recent pedagogical observations history for this student
$observations = [];
if ($studentId > 0) {
    $stmtObs = $pdo->prepare("
        SELECT o.id, o.content, o.note_type, o.category_tag, o.status, o.created_at, 
               u.name AS author_name, u.role AS author_role, 
               w.name AS workshop_name
        FROM observations o
        LEFT JOIN users u ON o.author_id = u.id
        LEFT JOIN workshops w ON o.workshop_id = w.id
        WHERE o.student_id = :student_id
        ORDER BY o.created_at DESC
    ");
    $stmtObs->execute(['student_id' => $studentId]);
    $observations = $stmtObs->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - <?= htmlspecialchars($student['name'] ?? 'Student Profile') ?></title>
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

            <!-- Navigation Links -->
            <nav class="space-y-1">
                <a href="volunteer_week.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span class="sidebar-text truncate">My Week</span>
                </a>
                <a href="class_details.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span class="sidebar-text truncate">Class Details</span>
                </a>
                <a href="student_profile.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0112 20.055a11.952 11.952 0 01-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                    <span class="sidebar-text truncate">Student Profile</span>
                </a>
                <a href="add_observation.php<?= $student ? '?student_id=' . (int)$student['id'] : '' ?>" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    <span class="sidebar-text truncate">Add Observation</span>
                </a>
                <a href="my_contributions.php" class="flex items-center justify-between text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <div class="flex items-center space-x-3 min-w-0">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                        <span class="sidebar-text truncate">My Contributions</span>
                    </div>
                    <?php if ($volunteerAlertCount > 0): ?>
                        <span class="sidebar-text bg-rose-500 text-white font-extrabold text-[10px] px-2 py-0.5 rounded-full shadow-xs animate-pulse">
                            <?= $volunteerAlertCount ?>
                        </span>
                    <?php endif; ?>
                </a>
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
                    <p class="text-[10px] font-semibold text-emerald-600 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Active Session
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

        <!-- Top Header Navigation & Dynamic Student Selector -->
        <div class="flex flex-wrap items-center justify-between gap-4">
            <a href="javascript:history.back()" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back
            </a>

            <!-- Dynamic Student Selection Dropdown -->
            <div class="flex items-center space-x-3 bg-white px-4 py-2 rounded-2xl border border-slate-200/80 shadow-xs">
                <label for="studentSelect" class="text-xs font-bold text-slate-400">Select Student:</label>
                <select id="studentSelect" onchange="location = this.value;" class="text-xs font-bold text-slate-800 bg-transparent focus:outline-none cursor-pointer pr-2">
                    <?php if (empty($myStudents)): ?>
                        <option value="">No students assigned</option>
                    <?php else: ?>
                        <?php foreach ($myStudents as $s): ?>
                            <option value="student_profile.php?student_id=<?= (int)$s['id'] ?>" <?= $student && (int)$s['id'] === (int)$student['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['name']) ?> (<?= htmlspecialchars($s['group_name'] ?? 'Group A') ?>)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-[#D1F2E8] text-[#1B6B65] rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <?php if (!$student): ?>
            <!-- Fallback Display if Volunteer Has No Students Assigned -->
            <div class="bg-white rounded-3xl p-12 text-center border border-slate-200 text-slate-500 text-xs space-y-2">
                <p class="font-bold text-slate-700 text-sm">No Student Assigned</p>
                <p>You have no students enrolled in your assigned workshops.</p>
            </div>
        <?php else: ?>
            <!-- Student Main Profile Card -->
            <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-6">
                
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center space-x-5">
                        <div class="w-20 h-20 rounded-2xl bg-amber-100 text-amber-800 font-black flex items-center justify-center text-3xl shadow-inner shrink-0">
                            <?= htmlspecialchars($studentInitial) ?>
                        </div>
                        <div>
                            <div class="flex items-center space-x-2">
                                <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight"><?= htmlspecialchars($student['name']) ?></h2>
                                <span class="text-xs font-extrabold px-2.5 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200/60">ID: #STU-<?= (int)$student['id'] ?></span>
                            </div>
                            <p class="text-xs font-medium text-slate-500 mt-1">
                                <?= (int)$student['age'] ?> years old &bull; <?= htmlspecialchars($student['group_name'] ?? 'Group A') ?> &bull; Enrolled in <?= (int)$student['enrolled_workshops_count'] ?> Workshop<?= $student['enrolled_workshops_count'] != 1 ? 's' : '' ?>
                            </p>
                        </div>
                    </div>

                    <a href="add_observation.php?student_id=<?= (int)$student['id'] ?>" class="px-4 py-2.5 bg-[#1B6B65] hover:bg-[#14524E] text-white font-bold rounded-xl text-xs transition-all duration-200 shadow-md shadow-[#1B6B65]/20 hover:-translate-y-0.5 flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Add Observation for <?= htmlspecialchars(explode(' ', $student['name'])[0]) ?></span>
                    </a>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4 border-t border-slate-100">
                    
                    <!-- Left Column: Support Needs & Pedagogical Notes -->
                    <div class="space-y-4">
                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#1B6B65]">Support Needs &amp; Guidance</h3>
                        
                        <!-- Primary Support Tag -->
                        <?php if (!empty($student['support_tag'])): ?>
                            <div class="bg-[#E6F9F5] rounded-2xl p-4 border border-teal-100 space-y-1 shadow-2xs">
                                <span class="text-xs font-bold text-[#1B6B65] block">Primary Support Tag</span>
                                <p class="text-xs font-extrabold text-slate-800">
                                    <?= htmlspecialchars($student['support_tag']) ?>
                                </p>
                            </div>
                        <?php endif; ?>

                        <!-- Pedagogical Support Notes -->
                        <?php if (!empty($student['support_notes'])): ?>
                            <div class="bg-amber-50/80 rounded-2xl p-4 border border-amber-100 space-y-2 shadow-2xs">
                                <span class="text-xs font-bold text-amber-900 block flex items-center gap-1.5">📌 Pedagogical Guidelines &amp; Notes</span>
                                <p class="text-xs text-amber-950 leading-relaxed font-medium">
                                    <?= nl2br(htmlspecialchars($student['support_notes'])) ?>
                                </p>
                            </div>
                        <?php endif; ?>

                        <?php if (empty($student['support_tag']) && empty($student['support_notes'])): ?>
                            <div class="bg-slate-50 rounded-2xl p-4 text-xs font-semibold text-slate-400">
                                No specific support tags or notes registered for this student.
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Right Column: Recent Observations History -->
                    <div class="space-y-4">
                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#1B6B65]">Recent Observations</h3>

                        <div class="space-y-3">
                            <?php if (empty($observations)): ?>
                                <div class="bg-slate-50 p-6 rounded-2xl border border-slate-200/60 text-center space-y-1">
                                    <p class="text-xs font-bold text-slate-400">No observations logged yet for this student.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($observations as $obs): ?>
                                    <div class="bg-white p-4 rounded-2xl border border-slate-200/60 shadow-xs hover:shadow-md transition-all duration-200 space-y-2">
                                        <div class="flex justify-between items-center text-[11px]">
                                            <div class="flex items-center space-x-2">
                                                <span class="font-extrabold text-slate-800"><?= htmlspecialchars($obs['workshop_name'] ?? 'General Session') ?></span>
                                                <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-md <?= strtolower($obs['note_type']) === 'works' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' ?>">
                                                    <?= strtoupper(htmlspecialchars($obs['note_type'])) ?>
                                                </span>
                                            </div>
                                            <span class="text-slate-400 font-medium"><?= date('M d, Y', strtotime($obs['created_at'])) ?></span>
                                        </div>

                                        <p class="text-xs text-slate-600 leading-snug font-medium">
                                            "<?= nl2br(htmlspecialchars($obs['content'])) ?>"
                                        </p>

                                        <div class="flex items-center justify-between text-[10px] text-slate-400 font-semibold pt-1 border-t border-slate-50">
                                            <span>Category: <strong class="text-slate-600"><?= htmlspecialchars($obs['category_tag']) ?></strong></span>
                                            <span>Logged by <?= htmlspecialchars($obs['author_name'] ?? 'Volunteer') ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>

            </div>
        <?php endif; ?>

    </div>

    <!-- JavaScript for Collapsible Sidebar -->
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