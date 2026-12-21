<?php
// coordinator_staff_profile.php - Reading 100% Staff Data From PostgreSQL Schema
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

// Get Selected Staff/Volunteer ID from URL
$staffId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 1;

// Fetch Staff/Volunteer Data Directly from Database (with phone & active_until)
$sqlStaff = "SELECT id, name, email, role, phone, active_until, created_at FROM users WHERE id = :id";
$stmtStf = $pdo->prepare($sqlStaff);
$stmtStf->execute(['id' => $staffId]);
$staffMember = $stmtStf->fetch(PDO::FETCH_ASSOC);

if (!$staffMember) {
    header("Location: coordinator_staff.php");
    exit;
}

$staffRole = strtoupper($staffMember['role']);
$staffName = $staffMember['name'];
$staffEmail = $staffMember['email'];
$staffPhone = $staffMember['phone'] ?: 'N/A';
$joinedDate = !empty($staffMember['created_at']) ? date('M Y', strtotime($staffMember['created_at'])) : 'Sep 2023';
$activeUntil = !empty($staffMember['active_until']) ? date('M Y', strtotime($staffMember['active_until'])) : 'Jun 2027';

// Fetch Associated Classes & Data based on Role
$assignedWorkshops = [];
$leadVolunteers = [];
$loggedObsCount = 0;

if ($staffRole === 'TEACHER') {
    // Workshops where user is Lead Teacher
    $sqlTWorkshops = "
        SELECT w.id, w.name, w.schedule_day, w.schedule_time, w.room, COUNT(we.student_id) AS student_count
        FROM workshops w
        LEFT JOIN workshop_enrollments we ON w.id = we.workshop_id
        WHERE w.teacher_id = :tid
        GROUP BY w.id, w.name, w.schedule_day, w.schedule_time, w.room
    ";
    $stmtTW = $pdo->prepare($sqlTWorkshops);
    $stmtTW->execute(['tid' => $staffId]);
    $assignedWorkshops = $stmtTW->fetchAll(PDO::FETCH_ASSOC);

    // Volunteers assigned to teacher's classes
    $sqlTVols = "
        SELECT DISTINCT u.name, u.email
        FROM workshop_volunteers wv
        INNER JOIN workshops w ON wv.workshop_id = w.id
        INNER JOIN users u ON wv.volunteer_id = u.id
        WHERE w.teacher_id = :tid
    ";
    $stmtTV = $pdo->prepare($sqlTVols);
    $stmtTV->execute(['tid' => $staffId]);
    $leadVolunteers = $stmtTV->fetchAll(PDO::FETCH_ASSOC);

    // Count observations written by this teacher
    $stmtObsC = $pdo->prepare("SELECT COUNT(*) FROM observations WHERE author_id = :aid");
    $stmtObsC->execute(['aid' => $staffId]);
    $loggedObsCount = (int)$stmtObsC->fetchColumn();

} elseif ($staffRole === 'VOLUNTEER') {
    // Workshops where user is assigned as Volunteer
    $sqlVWorkshops = "
        SELECT w.id, w.name, w.schedule_day, w.schedule_time, w.room, u.name AS teacher_name
        FROM workshop_volunteers wv
        INNER JOIN workshops w ON wv.workshop_id = w.id
        LEFT JOIN users u ON w.teacher_id = u.id
        WHERE wv.volunteer_id = :vid
    ";
    $stmtVW = $pdo->prepare($sqlVWorkshops);
    $stmtVW->execute(['vid' => $staffId]);
    $assignedWorkshops = $stmtVW->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - <?= htmlspecialchars($staffName) ?> Profile</title>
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
        
        <button id="sidebarToggle" onclick="toggleSidebar()" class="absolute -right-3 top-7 bg-white border border-slate-200 rounded-full p-1 text-slate-400 hover:text-slate-700 shadow-sm transition hover:scale-110">
            <svg id="toggleIcon" class="w-3.5 h-3.5 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
        </button>

        <div class="space-y-8">
            <div class="px-2 flex items-center justify-between">
                <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight flex items-center sidebar-text">
                    iskra<span class="text-[#1B6B65] text-3xl leading-none">.</span>
                </h1>
                <span class="sidebar-collapsed-logo hidden text-xl font-black text-[#1B6B65]">i.</span>
            </div>

            <nav class="space-y-1">
                <a href="coordinator_dashboard.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2h-2a2 2 0 01-2-2v-2z"/></svg>
                    <span class="sidebar-text truncate">Overview</span>
                </a>
                <a href="coordinator_students.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 100 8.292 4 4 0 000-8.292zm0 0h.01M15 21H9a6 6 0 016-6h-6a6 6 0 016 6z"/></svg>
                    <span class="sidebar-text truncate">All Students</span>
                </a>

                <!-- Categoria Staff com Subcategoria Staff Profile Ativa -->
                <div class="space-y-1">
                    <a href="coordinator_staff.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                        <span class="sidebar-text truncate">Volunteers &amp; Staff</span>
                    </a>

                    <div class="pl-6 space-y-1 sidebar-text">
                        <a href="coordinator_staff_profile.php?user_id=<?= (int)$staffId ?>" class="flex items-center space-x-2 bg-[#1B6B65] text-white px-3 py-2 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                            <span class="truncate">Staff Profile</span>
                        </a>
                    </div>
                </div>

                <a href="coordinator_workshops.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                    <span class="sidebar-text truncate">Workshops &amp; Classes</span>
                </a>
            </nav>
        </div>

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

        <!-- Header Navigation -->
        <div class="flex justify-between items-center">
            <a href="coordinator_staff.php" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to Volunteers &amp; Staff Directory
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-indigo-100 text-indigo-700 border border-indigo-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Staff Member Main Header Card -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 rounded-2xl bg-[#1B6B65]/10 text-[#1B6B65] font-black text-2xl flex items-center justify-center shadow-inner shrink-0">
                        <?= strtoupper(substr($staffName, 0, 1)) ?>
                    </div>
                    <div>
                        <div class="flex items-center gap-2.5">
                            <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight"><?= htmlspecialchars($staffName) ?></h2>
                            <?php if ($staffRole === 'TEACHER'): ?>
                                <span class="bg-indigo-100 text-indigo-800 text-[10px] font-extrabold px-3 py-0.5 rounded-full border border-indigo-200/60">
                                    Lead Teacher
                                </span>
                            <?php else: ?>
                                <span class="bg-emerald-100 text-emerald-800 text-[10px] font-extrabold px-3 py-0.5 rounded-full border border-emerald-200/60">
                                    Volunteer Staff
                                </span>
                            <?php endif; ?>
                        </div>
                        <p class="text-xs font-semibold text-slate-500 mt-1">
                            Joined Institution: <strong class="text-slate-700"><?= htmlspecialchars($joinedDate) ?></strong>
                            <?php if ($staffRole === 'VOLUNTEER'): ?>
                                &bull; Volunteer Commitment Until: <strong class="text-slate-700"><?= htmlspecialchars($activeUntil) ?></strong>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div class="flex items-center space-x-3">
                    <span class="text-xs font-extrabold px-3.5 py-2 rounded-xl bg-slate-100 text-slate-700 border border-slate-200">
                        <?= count($assignedWorkshops) ?> Active Workshop<?= count($assignedWorkshops) !== 1 ? 's' : '' ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

            <!-- Painel 1: Contact & Staff Details (Database Direct) -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200/60 shadow-xs space-y-4">
                <h3 class="text-base font-extrabold text-slate-900 border-b border-slate-100 pb-3">Contact &amp; Institutional Info</h3>
                
                <div class="space-y-3 text-xs">
                    <div>
                        <label class="text-[10px] font-extrabold text-slate-400 uppercase">Direct Email</label>
                        <div class="font-extrabold text-slate-800 text-sm mt-0.5"><?= htmlspecialchars($staffEmail) ?></div>
                    </div>
                    <div>
                        <label class="text-[10px] font-extrabold text-slate-400 uppercase">Phone Contact</label>
                        <div class="font-bold text-[#1B6B65] text-sm mt-0.5 flex items-center gap-1.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                            <span><?= htmlspecialchars($staffPhone) ?></span>
                        </div>
                    </div>

                    <?php if ($staffRole === 'VOLUNTEER'): ?>
                        <div class="pt-2 border-t border-slate-100">
                            <label class="text-[10px] font-extrabold text-slate-400 uppercase">Active Term / Commitment</label>
                            <div class="font-extrabold text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl p-2.5 mt-1">
                                🗓️ Active until <?= htmlspecialchars($activeUntil) ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="pt-2 border-t border-slate-100">
                            <label class="text-[10px] font-extrabold text-slate-400 uppercase">Pedagogical Activity</label>
                            <div class="font-bold text-slate-800 mt-0.5">
                                <?= (int)$loggedObsCount ?> Pedagogical Observations Logged
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Painel 2: Assigned Workshops & Classes -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200/60 shadow-xs space-y-4 md:col-span-2">
                <h3 class="text-base font-extrabold text-slate-900 border-b border-slate-100 pb-3">
                    <?= $staffRole === 'TEACHER' ? 'Workshops Lead by Teacher' : 'Assigned Volunteer Classes' ?>
                </h3>
                
                <div class="space-y-3">
                    <?php if (empty($assignedWorkshops)): ?>
                        <p class="text-xs text-slate-400 font-medium">No workshops currently assigned.</p>
                    <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <?php foreach ($assignedWorkshops as $aW): ?>
                                <div class="p-4 bg-slate-50/80 rounded-2xl border border-slate-200/60 space-y-2">
                                    <div class="font-extrabold text-slate-900 text-sm flex justify-between items-center">
                                        <span><?= htmlspecialchars($aW['name']) ?></span>
                                        <a href="coordinator_manage_session.php?class_id=<?= (int)$aW['id'] ?>" class="text-[10px] font-extrabold text-[#1B6B65] hover:underline">Manage &rarr;</a>
                                    </div>
                                    <div class="text-xs text-slate-500 font-medium space-y-0.5">
                                        <div>Schedule: <strong class="text-slate-700"><?= htmlspecialchars($aW['schedule_day'] . ' • ' . $aW['schedule_time']) ?></strong></div>
                                        <div>Room: <strong class="text-slate-700"><?= htmlspecialchars($aW['room'] ?? 'Main Hall') ?></strong></div>
                                    </div>

                                    <?php if ($staffRole === 'TEACHER'): ?>
                                        <div class="text-[11px] text-indigo-700 font-extrabold pt-1">
                                            <?= (int)($aW['student_count'] ?? 0) ?> Students Enrolled
                                        </div>
                                    <?php else: ?>
                                        <div class="text-[11px] text-[#1B6B65] font-extrabold pt-1">
                                            Lead Teacher: <?= htmlspecialchars($aW['teacher_name'] ?? 'Unassigned') ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Volunteer Support Team for Teachers -->
                <?php if ($staffRole === 'TEACHER' && !empty($leadVolunteers)): ?>
                    <div class="pt-4 border-t border-slate-100 space-y-3">
                        <h4 class="text-xs font-extrabold text-slate-700 uppercase">Assigned Support Volunteers</h4>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach ($leadVolunteers as $lVol): ?>
                                <span class="bg-teal-50 border border-teal-200 text-[#1B6B65] text-xs font-bold px-3 py-1.5 rounded-xl flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-[#1B6B65]"></span>
                                    <?= htmlspecialchars($lVol['name']) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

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