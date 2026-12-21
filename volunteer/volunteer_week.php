<?php
// volunteer_week.php - Volunteer My Week (Dynamic Version)
require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'VOLUNTEER');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

// Se não houver sessão de utilizador definida, assumimos por omissão o Voluntário ID 1 (Greg) ou o da sessão
$currentUserId = $_SESSION['user_id'] ?? 0;

// Procurar dados do utilizador
$stmtUser = $pdo->prepare("SELECT name, role FROM users WHERE id = :id");
$stmtUser->execute(['id' => $currentUserId]);
$user = $stmtUser->fetch();

$userName = $user['name'] ?? 'Greg';
$userRole = $user['role'] ?? 'VOLUNTEER';

// Gerar iniciais para o avatar
$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// Contar quantas observações rejeitadas com feedback este voluntário tem por rever (para aparecer logo na entrada)
$stmtVolunteerAlerts = $pdo->prepare("
    SELECT COUNT(id) AS alert_count 
    FROM observations 
    WHERE author_id = :volunteer_id 
      AND status = 'rejected' 
      AND rejection_feedback IS NOT NULL
");
$stmtVolunteerAlerts->execute(['volunteer_id' => $currentUserId]);
$alertRow = $stmtVolunteerAlerts->fetch(PDO::FETCH_ASSOC);
$volunteerAlertCount = (int)($alertRow['alert_count'] ?? 0);

// Consulta SQL Dinâmica: Obter todas as aulas atribuídas a este voluntário com Support Focus específico por aula
$sqlWorkshops = "
    SELECT 
        w.id AS workshop_id,
        w.name AS workshop_name,
        w.room,
        w.schedule_day,
        w.schedule_time,
        u.name AS teacher_name,
        COUNT(DISTINCT we.student_id) AS enrolled_students,
        CASE 
            WHEN w.name ILIKE '%Cooking%' OR w.id = 1 THEN '🍳 Kitchen Safety & Noise Warnings (Mixers/Blenders)'
            WHEN w.name ILIKE '%Paint%' OR w.name ILIKE '%Art%' OR w.id = 2 THEN '🎨 Sensory Exploration & Visual Cards'
            WHEN w.name ILIKE '%Sport%' OR w.name ILIKE '%Fitness%' OR w.id = 3 THEN '🏃 Peer Teamwork & Scheduled Rest Breaks'
            WHEN w.name ILIKE '%Phonetic%' OR w.name ILIKE '%Language%' OR w.id = 4 THEN '🗣️ Speech Rhythm & Flashcards Support'
            ELSE '💡 Individual Guidance & Focused Task Completion'
        END AS support_focus
    FROM workshops w
    INNER JOIN workshop_volunteers wv ON w.id = wv.workshop_id
    LEFT JOIN users u ON w.teacher_id = u.id
    LEFT JOIN workshop_enrollments we ON w.id = we.workshop_id
    WHERE wv.volunteer_id = :volunteer_id
    GROUP BY w.id, w.name, w.room, w.schedule_day, w.schedule_time, u.name
    ORDER BY
    CASE w.schedule_day
        WHEN 'Mondays'    THEN 1
        WHEN 'Tuesdays'   THEN 2
        WHEN 'Wednesdays' THEN 3
        WHEN 'Thursdays'  THEN 4
        WHEN 'Fridays'    THEN 5
        WHEN 'Saturdays'  THEN 6
        WHEN 'Sundays'    THEN 7
        ELSE 8
    END ASC,
    w.schedule_time ASC
";

$stmtWorkshops = $pdo->prepare($sqlWorkshops);
$stmtWorkshops->execute(['volunteer_id' => $currentUserId]);
$assignedWorkshops = $stmtWorkshops->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - My Week</title>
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
                <a href="volunteer_week.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span class="sidebar-text truncate">My Week</span>
                </a>
                <a href="class_details.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span class="sidebar-text truncate">Class Details</span>
                </a>
                <a href="student_profile.php?student_id=1" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0112 20.055a11.952 11.952 0 01-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                    <span class="sidebar-text truncate">Student Profile</span>
                </a>
                <a href="add_observation.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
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
                    <?= $userInitials ?>
                </div>
                <div class="flex-1 min-w-0 sidebar-text">
                    <p class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($userName) ?></p>
                    <p class="text-[10px] font-semibold text-emerald-600 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Active Session
                    </p>
                </div>
            </div>
            <a href="index.php" class="text-xs font-semibold text-slate-400 hover:text-rose-600 transition flex items-center gap-2 px-1 pt-1 sidebar-text">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                <span>Log out</span>
            </a>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 p-8 space-y-6 overflow-y-auto">

        <!-- Top Navigation Bar -->
        <div class="flex justify-between items-center">
            <span class="text-xs text-slate-400 font-bold uppercase tracking-wider">Weekly Support Schedule</span>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-[#D1F2E8] text-[#1B6B65] rounded-full shadow-xs">
                    Volunteer
                </span>
            </div>
        </div>

        <!-- Header Hero Card -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-3 relative overflow-hidden">
            <div class="absolute right-0 top-0 w-64 h-full bg-gradient-to-l from-[#1B6B65]/5 to-transparent pointer-events-none"></div>
            <span class="text-[10px] font-extrabold uppercase tracking-widest bg-emerald-50 text-emerald-700 border border-emerald-100 px-3 py-1 rounded-lg">Shift Assigned</span>
            <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Your Schedule for This Week</h2>
            <p class="text-xs text-slate-500 max-w-xl">Review your upcoming assigned classes and student support tasks.</p>
        </div>

        <!-- Week Cards Grid -->
        <div class="space-y-4">
            <h3 class="text-lg font-extrabold text-slate-900 tracking-tight">Assigned Classes</h3>

            <?php if (empty($assignedWorkshops)): ?>
                <div class="bg-white rounded-2xl p-8 text-center border border-slate-200/60 text-slate-500 text-xs">
                    No workshops assigned for this week.
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <?php foreach ($assignedWorkshops as $workshop): ?>
                        <div class="bg-white rounded-2xl p-6 border border-slate-200/60 shadow-xs hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 space-y-4 flex flex-col justify-between group">
                            <div class="space-y-3">
                                <div class="flex justify-between items-start">
                                    <span class="text-[10px] font-extrabold uppercase tracking-wider bg-[#1B6B65] text-white px-3 py-1 rounded-lg shadow-xs">
                                        <?= htmlspecialchars($workshop['schedule_day']) ?> &bull; <?= htmlspecialchars($workshop['schedule_time']) ?>
                                    </span>
                                    <span class="text-xs font-bold text-emerald-600 bg-emerald-50 px-2.5 py-1 rounded-md border border-emerald-100 flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Confirmed
                                    </span>
                                </div>
                                <div>
                                    <h4 class="font-extrabold text-slate-900 text-lg group-hover:text-[#1B6B65] transition-colors">
                                        <?= htmlspecialchars($workshop['workshop_name']) ?>
                                    </h4>
                                    <p class="text-xs font-medium text-slate-400 mt-0.5">
                                        Location: <?= htmlspecialchars($workshop['room']) ?> &bull; Lead: <?= htmlspecialchars($workshop['teacher_name'] ?? 'Unassigned') ?>
                                    </p>
                                </div>
                                <div class="bg-slate-50 p-3 rounded-xl border border-slate-100 text-xs text-slate-600 space-y-1">
                                    <div class="font-bold text-slate-700">Support Focus:</div>
                                    <div class="text-[11px] text-slate-500"><?= htmlspecialchars($workshop['support_focus']) ?></div>
                                </div>
                            </div>
                            <div class="pt-4 border-t border-slate-100 flex justify-between items-center text-xs">
                                <span class="text-slate-400 font-medium"><?= (int)$workshop['enrolled_students'] ?> Students Enrolled</span>
                                <a href="class_details.php?expand_class=<?= (int)$workshop['workshop_id'] ?>" class="font-extrabold text-[#1B6B65] hover:underline flex items-center gap-1">
                                    Open Class Details &rarr;
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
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