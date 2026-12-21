<?php
// coordinator_workshops.php - Workshops & Classes Directory with Class Management Subcategory Support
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

// Optional active class selection ID for subcategory navigation display
$selectedClassId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : null;

// FETCH ALL WORKSHOPS ORDERED CHRONOLOGICALLY BY WEEK DAY AND TIME
$sqlWorkshops = "
    SELECT 
        w.id AS workshop_id,
        w.name AS workshop_name,
        w.schedule_day,
        w.schedule_time,
        w.room,
        u.name AS teacher_name,
        COUNT(DISTINCT we.student_id) AS student_count,
        COUNT(DISTINCT wv.volunteer_id) AS volunteer_count,
        STRING_AGG(DISTINCT uv.name, ', ') AS assigned_volunteers
    FROM workshops w
    LEFT JOIN users u ON w.teacher_id = u.id
    LEFT JOIN workshop_enrollments we ON w.id = we.workshop_id
    LEFT JOIN workshop_volunteers wv ON w.id = wv.workshop_id
    LEFT JOIN users uv ON wv.volunteer_id = uv.id
    GROUP BY w.id, w.name, w.schedule_day, w.schedule_time, w.room, u.name
    ORDER BY 
        CASE 
            WHEN LOWER(w.schedule_day) LIKE '%monday%' OR LOWER(w.schedule_day) LIKE '%segunda%' THEN 1
            WHEN LOWER(w.schedule_day) LIKE '%tuesday%' OR LOWER(w.schedule_day) LIKE '%terça%' THEN 2
            WHEN LOWER(w.schedule_day) LIKE '%wednesday%' OR LOWER(w.schedule_day) LIKE '%quarta%' THEN 3
            WHEN LOWER(w.schedule_day) LIKE '%thursday%' OR LOWER(w.schedule_day) LIKE '%quinta%' THEN 4
            WHEN LOWER(w.schedule_day) LIKE '%friday%' OR LOWER(w.schedule_day) LIKE '%sexta%' THEN 5
            WHEN LOWER(w.schedule_day) LIKE '%saturday%' OR LOWER(w.schedule_day) LIKE '%sábado%' THEN 6
            WHEN LOWER(w.schedule_day) LIKE '%sunday%' OR LOWER(w.schedule_day) LIKE '%domingo%' THEN 7
            ELSE 8
        END ASC,
        w.schedule_time ASC
";
$workshopsList = $pdo->query($sqlWorkshops)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Workshops &amp; Classes</title>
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
                <a href="coordinator_staff.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span class="sidebar-text truncate">Volunteers &amp; Staff</span>
                </a>

                <!-- Categoria Workshops & Classes -->
                <div class="space-y-1">
                    <a href="coordinator_workshops.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                        <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                        <span class="sidebar-text truncate">Workshops &amp; Classes</span>
                    </a>

                    <!-- Subcategoria Ativa: Class Management (apenas quando uma aula está selecionada) -->
                    <?php if ($selectedClassId): ?>
                        <div class="pl-6 space-y-1 sidebar-text">
                            <a href="coordinator_manage_session.php?class_id=<?= (int)$selectedClassId ?>" class="flex items-center space-x-2 bg-[#1B6B65]/90 text-white px-3 py-2 rounded-xl font-semibold text-xs shadow-sm transition">
                                <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                                <span class="truncate">Class Management</span>
                            </a>
                        </div>
                    <?php endif; ?>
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

        <!-- Header Card & Actions (BOTÃO ATUALIZADO PARA LINKAR AO FICHEIRO DE CRIAÇÃO) -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Active Workshops &amp; Classes</h2>
                    <p class="text-xs font-medium text-slate-500 mt-1">Manage schedules, assigned spaces, and teaching allocations.</p>
                </div>
                <div class="flex items-center space-x-3">
                    <a href="coordinator_create_workshop.php" class="px-5 py-3 bg-[#1B6B65] hover:bg-[#14524E] text-white rounded-2xl text-xs font-bold transition-all duration-200 shadow-md shadow-[#1B6B65]/20 hover:-translate-y-0.5 inline-flex items-center gap-2">
                        <span>+ Create Workshop</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- Workshop Cards Grid -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <?php if (empty($workshopsList)): ?>
                <div class="col-span-full bg-white rounded-2xl p-8 border border-slate-200/60 text-center text-slate-400 font-semibold text-xs">
                    No active workshops currently available.
                </div>
            <?php else: ?>
                <?php foreach ($workshopsList as $ws): 
                    $volCount = (int)$ws['volunteer_count'];
                    $isFullyStaffed = $volCount >= 2;
                    
                    // Format Schedule String
                    $dayLower = strtolower($ws['schedule_day'] ?? '');
                    $scheduleDisplay = trim(($ws['schedule_day'] ?? '') . ' • ' . ($ws['schedule_time'] ?? ''));
                    if (empty($scheduleDisplay) || $scheduleDisplay === '•') {
                        $scheduleDisplay = 'TBD';
                    }

                    // Soft Pastel Day Color Badges
                    if (str_contains($dayLower, 'monday') || str_contains($dayLower, 'segunda')) {
                        $badgeStyle = 'bg-sky-100 text-sky-800 border-sky-200/60';      // 🩵 Monday
                    } elseif (str_contains($dayLower, 'tuesday') || str_contains($dayLower, 'terça')) {
                        $badgeStyle = 'bg-amber-100 text-amber-800 border-amber-200/60';  // 🟠 Tuesday
                    } elseif (str_contains($dayLower, 'wednesday') || str_contains($dayLower, 'quarta')) {
                        $badgeStyle = 'bg-purple-100 text-purple-800 border-purple-200/60';// 🟣 Wednesday
                    } elseif (str_contains($dayLower, 'thursday') || str_contains($dayLower, 'quinta')) {
                        $badgeStyle = 'bg-rose-100 text-rose-800 border-rose-200/60';    // 🦩 Thursday
                    } elseif (str_contains($dayLower, 'friday') || str_contains($dayLower, 'sexta')) {
                        $badgeStyle = 'bg-emerald-100 text-emerald-800 border-emerald-200/60';// 🟢 Friday
                    } else {
                        $badgeStyle = 'bg-slate-100 text-slate-700 border-slate-200/60';  // 🩶 Other
                    }
                ?>
                    <!-- Workshop Card -->
                    <div class="bg-white rounded-2xl p-6 border border-slate-200/60 shadow-xs hover:shadow-md transition-all duration-200 space-y-4 flex flex-col justify-between group">
                        <div class="space-y-3">
                            <div class="flex justify-between items-start gap-2">
                                <span class="text-[10px] font-extrabold uppercase tracking-wider <?= $badgeStyle ?> px-2.5 py-1 rounded-lg border shadow-2xs">
                                    <?= htmlspecialchars($scheduleDisplay) ?>
                                </span>
                                <?php if ($isFullyStaffed): ?>
                                    <span class="bg-emerald-50 text-emerald-700 font-extrabold px-2.5 py-1 rounded-lg text-[10px] border border-emerald-200/60 shrink-0">
                                        Fully Staffed
                                    </span>
                                <?php else: ?>
                                    <span class="bg-amber-50 text-amber-700 font-extrabold px-2.5 py-1 rounded-lg text-[10px] border border-amber-200/60 shrink-0">
                                        Needs +<?= max(0, 2 - $volCount) ?> Volunteer<?= max(0, 2 - $volCount) !== 1 ? 's' : '' ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h4 class="font-extrabold text-slate-900 text-lg group-hover:text-[#1B6B65] transition-colors"><?= htmlspecialchars($ws['workshop_name']) ?></h4>
                                <p class="text-xs font-semibold text-slate-400 mt-0.5">Location: <?= htmlspecialchars($ws['room'] ?? 'Main Room') ?></p>
                            </div>
                            <div class="bg-slate-50/80 p-3.5 rounded-xl border border-slate-100 space-y-1.5 text-xs text-slate-600">
                                <div>Teacher: <strong class="text-slate-800 font-extrabold"><?= htmlspecialchars($ws['teacher_name'] ?? 'Unassigned') ?></strong></div>
                                <div>Volunteers: <span class="text-slate-700 font-semibold"><?= !empty($ws['assigned_volunteers']) ? htmlspecialchars($ws['assigned_volunteers']) : 'None assigned' ?></span></div>
                            </div>
                        </div>
                        <div class="pt-4 border-t border-slate-100 flex justify-between items-center text-xs">
                            <span class="text-slate-400 font-extrabold"><?= (int)$ws['student_count'] ?> Enrolled Student<?= (int)$ws['student_count'] !== 1 ? 's' : '' ?></span>
                            
                            <!-- REDIRECIONA PARA A PÁGINA DE CLASS MANAGEMENT DO COORDENADOR -->
                            <a href="coordinator_manage_session.php?class_id=<?= (int)$ws['workshop_id'] ?>" class="font-extrabold text-[#1B6B65] hover:text-[#14524E] transition flex items-center gap-1">
                                Manage Class &rarr;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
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