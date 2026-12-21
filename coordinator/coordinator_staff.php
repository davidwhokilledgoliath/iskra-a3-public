<?php
// coordinator_staff.php - Volunteers & Staff Management with Direct Links to Staff Profiles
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

// 1. FETCH TEACHERS & STAFF WITH WORKSHOP NAMES FOR DEPARTMENT COLORING
$sqlTeachers = "
    SELECT 
        u.id AS teacher_id,
        u.name AS teacher_name,
        u.email,
        COUNT(DISTINCT w.id) AS workshop_count,
        COUNT(DISTINCT we.student_id) AS total_students,
        STRING_AGG(DISTINCT w.name, ', ') AS workshop_names
    FROM users u
    LEFT JOIN workshops w ON u.id = w.teacher_id
    LEFT JOIN workshop_enrollments we ON w.id = we.workshop_id
    WHERE u.role = 'TEACHER'
    GROUP BY u.id, u.name, u.email
    ORDER BY u.name ASC
";
$teachersList = $pdo->query($sqlTeachers)->fetchAll(PDO::FETCH_ASSOC);

// 2. FETCH VOLUNTEERS
$sqlVolunteers = "
    SELECT 
        u.id AS volunteer_id,
        u.name AS volunteer_name,
        u.email,
        STRING_AGG(DISTINCT w.name, ', ') AS assigned_workshops,
        COUNT(DISTINCT o.id) AS obs_count
    FROM users u
    LEFT JOIN workshop_volunteers wv ON u.id = wv.volunteer_id
    LEFT JOIN workshops w ON wv.workshop_id = w.id
    LEFT JOIN observations o ON u.id = o.author_id
    WHERE u.role = 'VOLUNTEER'
    GROUP BY u.id, u.name, u.email
    ORDER BY u.name ASC
";
$volunteersList = $pdo->query($sqlVolunteers)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Volunteers &amp; Staff</title>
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
                <a href="coordinator_students.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 100 8.292 4 4 0 000-8.292zm0 0h.01M15 21H9a6 6 0 016-6h-6a6 6 0 016 6z"/></svg>
                    <span class="sidebar-text truncate">All Students</span>
                </a>
                
                <!-- Volunteers & Staff Menu Principal -->
                <a href="coordinator_staff.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span class="sidebar-text truncate">Volunteers &amp; Staff</span>
                </a>

                <a href="coordinator_workshops.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition mt-1">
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

        <!-- Header Card & Actions (COM BOTÃO PARA CRIAR NOVO UTILIZADOR) -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-4">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Volunteers &amp; Staff Directory</h2>
                    <p class="text-xs font-medium text-slate-500 mt-1">Manage teaching staff, active volunteers, and class allocations.</p>
                </div>
                <a href="coordinator_create_user.php" class="px-5 py-3 bg-[#1B6B65] hover:bg-[#14524E] text-white font-bold rounded-2xl text-xs transition-all duration-200 shadow-md shadow-[#1B6B65]/20 hover:-translate-y-0.5 flex items-center gap-2">
                    <span>+ Create New User</span>
                </a>
            </div>
        </div>

        <!-- Section 1: Teachers & Staff -->
        <div class="space-y-4">
            <h3 class="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
                <span>Teaching Staff</span>
                <span class="bg-amber-100 text-amber-800 text-xs font-extrabold px-2.5 py-0.5 rounded-full border border-amber-200/60"><?= count($teachersList) ?> Teachers</span>
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php if (empty($teachersList)): ?>
                    <div class="col-span-full bg-white rounded-2xl p-6 border border-slate-200/60 text-center text-slate-400 text-xs font-medium">
                        No teachers currently registered.
                    </div>
                <?php else: ?>
                    <?php foreach ($teachersList as $t):
                        $tInitial = strtoupper(substr($t['teacher_name'], 0, 1));
                        if (str_contains($t['teacher_name'], ' ')) {
                            $parts = explode(' ', $t['teacher_name']);
                            $tInitial = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
                        }
                        
                        $workshopsLower = strtolower($t['workshop_names'] ?? '');
                        if (str_contains($workshopsLower, 'cook') || str_contains($workshopsLower, 'bake') || str_contains($workshopsLower, 'baking') || str_contains($workshopsLower, 'kitchen')) {
                            $deptColor = 'bg-amber-100 text-amber-800'; 
                            $deptLabel = 'Culinary Teacher';
                        } elseif (str_contains($workshopsLower, 'art') || str_contains($workshopsLower, 'paint') || str_contains($workshopsLower, 'express')) {
                            $deptColor = 'bg-rose-100 text-rose-800';   
                            $deptLabel = 'Arts & Expression Teacher';
                        } elseif (str_contains($workshopsLower, 'music') || str_contains($workshopsLower, 'sport')) {
                            $deptColor = 'bg-sky-100 text-sky-800';    
                            $deptLabel = 'Music & Sports Teacher';
                        } else {
                            $deptColor = 'bg-slate-200 text-slate-700'; 
                            $deptLabel = 'Lead Educator';
                        }
                    ?>
                        <div class="bg-white rounded-2xl p-6 border border-slate-200/60 shadow-xs hover:shadow-md transition-all duration-200 flex items-center justify-between group">
                            <div class="flex items-center space-x-4">
                                <div class="w-12 h-12 rounded-2xl <?= $deptColor ?> font-black flex items-center justify-center text-base shadow-inner shrink-0">
                                    <?= htmlspecialchars($tInitial) ?>
                                </div>
                                <div>
                                    <h4 class="font-extrabold text-slate-900 text-sm group-hover:text-[#1B6B65] transition-colors"><?= htmlspecialchars($t['teacher_name']) ?></h4>
                                    <p class="text-xs font-semibold text-slate-400"><?= htmlspecialchars($deptLabel) ?></p>
                                    <span class="inline-block mt-1 text-[10px] font-extrabold text-[#1B6B65] bg-[#E6F9F5] border border-teal-100 px-2 py-0.5 rounded-md">
                                        <?= (int)$t['workshop_count'] ?> Active Workshop<?= (int)$t['workshop_count'] !== 1 ? 's' : '' ?>
                                    </span>
                                </div>
                            </div>
                            <div class="text-right text-xs space-y-2">
                                <div class="font-extrabold text-slate-800"><?= (int)$t['total_students'] ?> Enrolled Student<?= (int)$t['total_students'] !== 1 ? 's' : '' ?></div>
                                <div>
                                    <a href="coordinator_staff_profile.php?user_id=<?= (int)$t['teacher_id'] ?>" class="px-3 py-1 bg-teal-50 hover:bg-teal-100 text-[#1B6B65] font-extrabold rounded-lg text-xs transition inline-block border border-teal-100">
                                        View Profile &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Section 2: Active Volunteers -->
        <div class="space-y-4 pt-2">
            <h3 class="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
                <span>Active Volunteers</span>
                <span class="bg-emerald-100 text-emerald-800 text-xs font-extrabold px-2.5 py-0.5 rounded-full border border-emerald-200/60"><?= count($volunteersList) ?> Volunteers</span>
            </h3>

            <div class="bg-white rounded-2xl border border-slate-200/60 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-100 text-[11px] font-extrabold text-slate-400 uppercase tracking-wider bg-slate-50/70">
                                <th class="p-4">Volunteer Name</th>
                                <th class="p-4">Assigned Workshops</th>
                                <th class="p-4 text-center">Observations Logged</th>
                                <th class="p-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            <?php if (empty($volunteersList)): ?>
                                <tr>
                                    <td colspan="4" class="p-8 text-center text-slate-400 font-semibold">
                                        No active volunteers registered.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($volunteersList as $vIndex => $v): 
                                    $vInitial = strtoupper(substr($v['volunteer_name'], 0, 1));
                                    if (str_contains($v['volunteer_name'], ' ')) {
                                        $parts = explode(' ', $v['volunteer_name']);
                                        $vInitial = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
                                    }
                                    $avatarColors = [
                                        'bg-teal-100 text-teal-800',
                                        'bg-sky-100 text-sky-800',
                                        'bg-purple-100 text-purple-800',
                                        'bg-amber-100 text-amber-800'
                                    ];
                                    $avColor = $avatarColors[$vIndex % count($avatarColors)];
                                ?>
                                    <tr class="hover:bg-slate-50/50 transition-colors">
                                        <td class="p-4 font-extrabold text-slate-900 flex items-center space-x-3">
                                            <div class="w-8 h-8 rounded-full <?= $avColor ?> font-black flex items-center justify-center text-xs shrink-0"><?= htmlspecialchars($vInitial) ?></div>
                                            <span><?= htmlspecialchars($v['volunteer_name']) ?></span>
                                        </td>
                                        <td class="p-4 text-slate-600 font-semibold"><?= !empty($v['assigned_workshops']) ? htmlspecialchars($v['assigned_workshops']) : 'Unassigned' ?></td>
                                        <td class="p-4 text-center font-black text-slate-800"><?= (int)$v['obs_count'] ?></td>
                                        <td class="p-4 text-right">
                                            <a href="coordinator_staff_profile.php?user_id=<?= (int)$v['volunteer_id'] ?>" class="px-3 py-1.5 bg-teal-50 hover:bg-teal-100 text-[#1B6B65] font-extrabold rounded-lg text-xs transition inline-block border border-teal-100">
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