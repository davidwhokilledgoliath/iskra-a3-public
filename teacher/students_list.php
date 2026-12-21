<?php
// students_list.php - Volunteer Student Directory View
require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'TEACHER');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

$currentUserId = $_SESSION['user_id'] ?? 0;
$userName = $_SESSION['user_name'] ?? 'Iris Soares';
$userRole = $_SESSION['user_role'] ?? 'VOLUNTEER';

$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// Contar quantas observações rejeitadas com feedback este voluntário tem por rever (para aparecer no menu global)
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Student Directory</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#EAEAEA] min-h-screen text-slate-800 font-sans flex antialiased">

    <!-- Sidebar do Voluntário -->
    <aside class="w-64 bg-white min-h-screen border-r border-slate-200 p-6 flex flex-col justify-between shrink-0">
        <div class="space-y-8">
            <!-- Logo -->
            <div>
                <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight flex items-center">
                    iskra<span class="text-[#1B6B65] text-4xl leading-none">.</span>
                </h1>
            </div>

            <!-- Navigation Links -->
            <nav class="space-y-1.5">
                <a href="volunteer_week.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 px-4 py-3 rounded-xl font-medium text-sm transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span>My Week</span>
                </a>
                <a href="class_details.php?class_id=1" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 px-4 py-3 rounded-xl font-medium text-sm transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span>Class Details</span>
                </a>
                <a href="students_list.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-4 py-3 rounded-xl font-medium text-sm shadow-sm transition">
                    <svg class="w-5 h-5 opacity-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0112 20.055a11.952 11.952 0 01-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                    <span>Student Directory</span>
                </a>
                <a href="add_observation.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 px-4 py-3 rounded-xl font-medium text-sm transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    <span>Add Observation</span>
                </a>
                <a href="my_contributions.php" class="flex items-center justify-between text-slate-500 hover:bg-slate-50 px-4 py-3 rounded-xl font-medium text-sm transition">
                    <div class="flex items-center space-x-3 min-w-0">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                        <span class="truncate">My Contributions</span>
                    </div>
                    <?php if ($volunteerAlertCount > 0): ?>
                        <span class="bg-rose-500 text-white font-extrabold text-[10px] px-2 py-0.5 rounded-full shadow-xs animate-pulse">
                            <?= $volunteerAlertCount ?>
                        </span>
                    <?php endif; ?>
                </a>
            </nav>
        </div>

        <!-- User Profile & Logout -->
        <div class="border-t border-slate-100 pt-4 space-y-3">
            <div class="flex items-center space-x-3">
                <div class="w-9 h-9 rounded-full bg-[#1B6B65] text-white flex items-center justify-center font-bold text-xs shadow-xs">
                    <?= $userInitials ?>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($userName) ?></p>
                    <p class="text-[10px] font-medium text-emerald-600 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Active Session
                    </p>
                </div>
            </div>
            <a href="index.php" class="text-xs font-semibold text-slate-400 hover:text-rose-600 transition flex items-center gap-2 pt-1">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                Log out
            </a>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 p-8 space-y-6 overflow-y-auto">

        <!-- Top Header Navigation -->
        <div class="flex justify-between items-center">
            <span class="text-xs text-slate-400 font-semibold uppercase tracking-wider">All Active Students</span>
            <div class="flex items-center space-x-3">
                <span class="text-sm font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-xs font-semibold px-3 py-1 bg-[#D1F2E8] text-[#1B6B65] rounded-full shadow-2xs">
                    Volunteer
                </span>
            </div>
        </div>

        <!-- Header Card & Search Filter -->
        <div class="bg-white rounded-3xl p-8 shadow-xs border border-slate-100 space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Student Directory</h2>
                    <p class="text-xs text-slate-500 mt-1">Browse all active student profiles and support guidelines.</p>
                </div>
                <div class="flex items-center space-x-3">
                    <input type="text" placeholder="Search student name..." class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65] w-64">
                </div>
            </div>
        </div>

        <!-- Student Cards Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">

            <!-- Student 1 -->
            <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-2xs hover:shadow-xs transition space-y-4 flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center space-x-4">
                        <div class="w-12 h-12 rounded-2xl bg-amber-100 text-amber-800 font-black flex items-center justify-center text-lg shadow-inner">
                            O
                        </div>
                        <div>
                            <h4 class="font-bold text-slate-900 text-base">Olka Kowalska</h4>
                            <p class="text-xs text-slate-400">12 yrs &bull; Group A</p>
                        </div>
                    </div>
                    <div class="bg-amber-50 border border-amber-100 rounded-xl p-3 text-xs text-amber-800 font-medium">
                        ⚠️ Sensitive to loud noises. Needs 2-min warning.
                    </div>
                </div>
                <div class="pt-3 border-t border-slate-100 flex justify-between items-center text-xs">
                    <span class="text-slate-400 font-medium">3 Workshops</span>
                    <a href="student_profile.php?student_id=1" class="font-bold text-[#1B6B65] hover:underline">View Profile &rarr;</a>
                </div>
            </div>

            <!-- Student 2 -->
            <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-2xs hover:shadow-xs transition space-y-4 flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center space-x-4">
                        <div class="w-12 h-12 rounded-2xl bg-sky-100 text-sky-800 font-black flex items-center justify-center text-lg shadow-inner">
                            T
                        </div>
                        <div>
                            <h4 class="font-bold text-slate-900 text-base">Tomasz Nowak</h4>
                            <p class="text-xs text-slate-400">14 yrs &bull; Group A</p>
                        </div>
                    </div>
                    <div class="bg-sky-50 border border-sky-100 rounded-xl p-3 text-xs text-sky-800 font-medium">
                        💡 Visual learner. Works best with step cards.
                    </div>
                </div>
                <div class="pt-3 border-t border-slate-100 flex justify-between items-center text-xs">
                    <span class="text-slate-400 font-medium">2 Workshops</span>
                    <a href="student_profile.php?student_id=2" class="font-bold text-[#1B6B65] hover:underline">View Profile &rarr;</a>
                </div>
            </div>

            <!-- Student 3 -->
            <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-2xs hover:shadow-xs transition space-y-4 flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center space-x-4">
                        <div class="w-12 h-12 rounded-2xl bg-purple-100 text-purple-800 font-black flex items-center justify-center text-lg shadow-inner">
                            P
                        </div>
                        <div>
                            <h4 class="font-bold text-slate-900 text-base">Piotrek Wisniewski</h4>
                            <p class="text-xs text-slate-400">11 yrs &bull; Group B</p>
                        </div>
                    </div>
                    <div class="bg-purple-50 border border-purple-100 rounded-xl p-3 text-xs text-purple-800 font-medium">
                        👥 Pair measuring &amp; team tasks preference.
                    </div>
                </div>
                <div class="pt-3 border-t border-slate-100 flex justify-between items-center text-xs">
                    <span class="text-slate-400 font-medium">2 Workshops</span>
                    <a href="student_profile.php?student_id=3" class="font-bold text-[#1B6B65] hover:underline">View Profile &rarr;</a>
                </div>
            </div>

        </div>

    </div>

</body>
</html>