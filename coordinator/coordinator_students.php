<?php
// coordinator_students.php - Coordinator Global Student Directory (Cleaned Table & Dedicated Coordinator Profile Links)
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

// Search Filter Input
$searchQuery = trim($_GET['search'] ?? '');
$selectedStudentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : null;

// FETCH ALL STUDENTS WITH ENROLLED WORKSHOPS & SUPPORT STAFF
$sqlStudents = "
    SELECT 
        s.id AS student_id,
        s.name AS student_name,
        s.age,
        s.group_name,
        STRING_AGG(DISTINCT w.name, ', ') AS active_classes,
        STRING_AGG(DISTINCT ut.name, ', ') AS lead_teachers,
        STRING_AGG(DISTINCT uv.name, ', ') AS assigned_volunteers
    FROM students s
    LEFT JOIN workshop_enrollments we ON s.id = we.student_id
    LEFT JOIN workshops w ON we.workshop_id = w.id
    LEFT JOIN users ut ON w.teacher_id = ut.id
    LEFT JOIN workshop_volunteers wv ON w.id = wv.workshop_id
    LEFT JOIN users uv ON wv.volunteer_id = uv.id
";

if (!empty($searchQuery)) {
    $sqlStudents .= " WHERE LOWER(s.name) LIKE :search OR LOWER(w.name) LIKE :search ";
}

$sqlStudents .= " GROUP BY s.id, s.name, s.age, s.group_name ORDER BY s.name ASC";

$stmtStud = $pdo->prepare($sqlStudents);
if (!empty($searchQuery)) {
    $stmtStud->execute(['search' => '%' . strtolower($searchQuery) . '%']);
} else {
    $stmtStud->execute();
}
$studentsList = $stmtStud->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Global Student Directory</title>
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

            <!-- Navigation Links do Coordinator -->
            <nav class="space-y-1">
                <a href="coordinator_dashboard.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                    <span class="sidebar-text truncate">Overview</span>
                </a>

                <!-- Categoria All Students com Subcategoria Dynamic -->
                <div class="space-y-1">
                    <a href="coordinator_students.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                        <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 100 8.292 4 4 0 000-8.292zm0 0h.01M15 21H9a6 6 0 016-6h-6a6 6 0 016 6z"/></svg>
                        <span class="sidebar-text truncate">All Students</span>
                    </a>

                    <?php if ($selectedStudentId): ?>
                        <div class="pl-6 space-y-1 sidebar-text">
                            <a href="coordinator_student_profile.php?student_id=<?= (int)$selectedStudentId ?>" class="flex items-center space-x-2 bg-[#1B6B65]/90 text-white px-3 py-2 rounded-xl font-semibold text-xs shadow-sm transition">
                                <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                                <span class="truncate">Student Profile</span>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <a href="coordinator_staff.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span class="sidebar-text truncate">Volunteers &amp; Staff</span>
                </a>
                <a href="coordinator_workshops.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span class="sidebar-text truncate">Workshops &amp; Classes</span>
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
            <a href="coordinator_dashboard.php" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to Overview
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-indigo-100 text-indigo-700 border border-indigo-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Header Card & Actions -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Institutional Student Directory</h2>
                    <p class="text-xs font-medium text-slate-500 mt-1">Full registry of enrolled students, assigned teachers, and support details.</p>
                </div>
                
                <form method="GET" action="coordinator_students.php" class="flex items-center space-x-3">
                    <input type="text" name="search" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Filter by name or class..." class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/40 transition w-64 shadow-xs">
                    <button type="submit" class="px-5 py-2.5 bg-[#1B6B65] hover:bg-[#14524E] text-white rounded-xl text-xs font-bold transition-all duration-200 shadow-md shadow-[#1B6B65]/20 hover:-translate-y-0.5 shrink-0">
                        Search
                    </button>
                </form>
            </div>
        </div>

        <!-- Global Student Table (Cleaned view without inline tags) -->
        <div class="bg-white rounded-2xl border border-slate-200/60 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-100 text-[11px] font-extrabold text-slate-400 uppercase tracking-wider bg-slate-50/70">
                            <th class="p-4">Student</th>
                            <th class="p-4">Age &amp; Group</th>
                            <th class="p-4">Active Classes</th>
                            <th class="p-4">Assigned Support Staff</th>
                            <th class="p-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <?php if (empty($studentsList)): ?>
                            <tr>
                                <td colspan="5" class="p-8 text-center text-slate-400 font-semibold">
                                    No students found matching your criteria.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($studentsList as $sIdx => $st): 
                                $stName = $st['student_name'];
                                $sInitial = strtoupper(substr($stName, 0, 1));
                                
                                // Alternância de Cores Suaves dos Avatares (Para distinguir visualmente cada linha)
                                $avatarStyles = [
                                    'bg-teal-100 text-teal-800',
                                    'bg-amber-100 text-amber-800',
                                    'bg-sky-100 text-sky-800',
                                    'bg-rose-100 text-rose-800'
                                ];
                                $avStyle = $avatarStyles[$sIdx % count($avatarStyles)];
                            ?>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="p-4 font-extrabold text-slate-900 flex items-center space-x-3">
                                        <div class="w-9 h-9 rounded-xl <?= $avStyle ?> font-extrabold flex items-center justify-center text-xs shadow-inner shrink-0">
                                            <?= htmlspecialchars($sInitial) ?>
                                        </div>
                                        <div>
                                            <span class="text-sm font-extrabold text-slate-900"><?= htmlspecialchars($stName) ?></span>
                                        </div>
                                    </td>
                                    <td class="p-4 text-slate-500 font-semibold">
                                        <?= (int)$st['age'] ?> yrs &bull; <?= htmlspecialchars($st['group_name'] ?? 'Group A') ?>
                                    </td>
                                    <td class="p-4 font-extrabold text-slate-800">
                                        <?= !empty($st['active_classes']) ? htmlspecialchars($st['active_classes']) : 'No Active Classes' ?>
                                    </td>
                                    <td class="p-4 text-slate-500 font-medium">
                                        Teacher: <strong class="text-slate-800 font-bold"><?= !empty($st['lead_teachers']) ? htmlspecialchars($st['lead_teachers']) : 'Unassigned' ?></strong><br>
                                        Volunteers: <span class="text-slate-600 font-semibold"><?= !empty($st['assigned_volunteers']) ? htmlspecialchars($st['assigned_volunteers']) : 'None assigned' ?></span>
                                    </td>
                                    <td class="p-4 text-right">
                                        <!-- LINK EXCLUSIVO PARA O FLUXO DO COORDENADOR -->
                                        <a href="coordinator_student_profile.php?student_id=<?= (int)$st['student_id'] ?>" class="px-3.5 py-1.5 bg-teal-50 hover:bg-teal-100 text-[#1B6B65] font-extrabold rounded-lg text-xs transition inline-block border border-teal-100">
                                            View Profile &rarr;
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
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
                collapsedLogo.classList.hidden = true;
            }
        }
    </script>

</body>
</html>