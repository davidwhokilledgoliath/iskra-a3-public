<?php
// teacher_students.php - Teacher Students Directory View (Strict Teacher Workshops Filter)
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'TEACHER');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

// Get current active teacher user
$currentUserId = $_SESSION['user_id'] ?? 0;

$stmtUser = $pdo->prepare("SELECT id, name, role FROM users WHERE id = :id");
$stmtUser->execute(['id' => $currentUserId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

$userName = $user['name'] ?? $_SESSION['user_name'] ?? 'Elena Rostowa';
$userRole = strtoupper($user['role'] ?? $_SESSION['user_role'] ?? 'TEACHER');

$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// 1. Descobrir qual é a primeira aula/workshop deste professor (fallback padrão para o menu)
$stmtDefaultClass = $pdo->prepare("SELECT id FROM workshops WHERE teacher_id = :teacher_id ORDER BY id ASC LIMIT 1");
$stmtDefaultClass->execute(['teacher_id' => $currentUserId]);
$defaultClassId = $stmtDefaultClass->fetchColumn() ?: 1;

// O ID da aula a usar no link do menu lateral (respeita a sessão ou usa a padrão)
$navClassId = $_SESSION['active_teacher_class_id'] ?? $defaultClassId;

// Pending observations count for sidebar badge
$stmtPendingCount = $pdo->prepare("
    SELECT COUNT(o.id) AS pending_count
    FROM observations o
    INNER JOIN workshops w ON o.workshop_id = w.id
    WHERE w.teacher_id = :teacher_id AND o.status = 'pending'
");
$stmtPendingCount->execute(['teacher_id' => $currentUserId]);
$pendingRow = $stmtPendingCount->fetch(PDO::FETCH_ASSOC);
$pendingCount = $pendingRow['pending_count'] ?? 0;

// Fetch ONLY students enrolled in workshops taught by this specific teacher
$searchQuery = trim($_GET['search'] ?? '');
$sql = "
    SELECT DISTINCT s.id AS student_id, s.name, s.age, s.group_name, s.support_tag
    FROM students s
    INNER JOIN workshop_enrollments we ON s.id = we.student_id
    INNER JOIN workshops w ON we.workshop_id = w.id
    WHERE w.teacher_id = :teacher_id
";
$params = ['teacher_id' => $currentUserId];

if (!empty($searchQuery)) {
    $sql .= " AND s.name ILIKE :search";
    $params['search'] = '%' . $searchQuery . '%';
}

$sql .= " ORDER BY s.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Students Directory</title>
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
                <a href="teacher_dashboard.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 001 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    <span class="sidebar-text truncate">My Dashboard</span>
                </a>
                <!-- Link Dinâmico para Manage Classes usando a sessão -->
                <a href="teacher_class.php?class_id=<?= (int)$navClassId ?>" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                    <span class="sidebar-text truncate">Manage Classes</span>
                </a>
                <a href="teacher_review.php" class="flex items-center justify-between text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <div class="flex items-center space-x-3 min-w-0">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="sidebar-text truncate">Review Notes</span>
                    </div>
                    <span class="sidebar-text bg-amber-100 text-amber-800 font-extrabold text-[10px] px-2 py-0.5 rounded-full border border-amber-200/60"><?= (int)$pendingCount ?></span>
                </a>
                <a href="teacher_students.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 100 8.292 4 4 0 000-8.292zm0 0h.01M15 21H9a6 6 0 016-6h-6a6 6 0 016 6z"/></svg>
                    <span class="sidebar-text truncate">Students Directory</span>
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
                    <p class="text-[10px] font-semibold text-purple-600 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500 animate-pulse"></span> Active Session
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
            <a href="teacher_dashboard.php" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to Teacher Dashboard
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-purple-100 text-purple-700 border border-purple-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Header & Search -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 flex flex-wrap justify-between items-center gap-4">
            <div>
                <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Students Directory</h2>
                <p class="text-xs font-medium text-slate-500 mt-1">Browse enrolled students in your classes and view their pedagogical profiles.</p>
            </div>
            <form action="teacher_students.php" method="GET" class="flex items-center gap-2">
                <input type="text" name="search" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Search student..." class="bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition-all">
                <button type="submit" class="px-4 py-2.5 bg-[#1B6B65] text-white rounded-2xl text-xs font-bold hover:bg-[#14524E] transition shadow-xs">Search</button>
            </form>
        </div>

        <!-- Students Grid / List -->
        <div class="bg-white rounded-2xl border border-slate-200/60 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-100 text-[11px] font-extrabold text-slate-400 uppercase tracking-wider bg-slate-50/70">
                            <th class="p-4">Student Name</th>
                            <th class="p-4">Group</th>
                            <th class="p-4">Support Tag</th>
                            <th class="p-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="4" class="p-8 text-center text-slate-400 font-semibold">
                                    No students found enrolled in your classes.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($students as $student): 
                                $studentInitial = strtoupper(substr($student['name'], 0, 1));
                                
                                // Cores fixas baseadas estritamente no student_id (idêntico ao perfil e Manage Class)
                                $bgColors = [
                                    'bg-amber-100 text-amber-800', 
                                    'bg-sky-100 text-sky-800', 
                                    'bg-purple-100 text-purple-800', 
                                    'bg-emerald-100 text-emerald-800'
                                ];
                                $avatarStyle = $bgColors[((int)$student['student_id'] - 1) % count($bgColors)];
                            ?>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="p-4 font-bold text-slate-900">
                                        <div class="flex items-center space-x-3">
                                            <div class="w-8 h-8 rounded-full <?= $avatarStyle ?> font-black flex items-center justify-center text-xs shrink-0 shadow-inner">
                                                <?= $studentInitial ?>
                                            </div>
                                            <span><?= htmlspecialchars($student['name']) ?></span>
                                        </div>
                                    </td>
                                    <td class="p-4 text-slate-500 font-medium"><?= htmlspecialchars($student['group_name'] ?? 'Group A') ?></td>
                                    <td class="p-4">
                                        <?php if (!empty($student['support_tag'])): ?>
                                            <span class="bg-amber-50 text-amber-800 text-[10px] font-extrabold px-2.5 py-1 rounded-lg border border-amber-200/60 inline-block">
                                                <?= htmlspecialchars($student['support_tag']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-slate-400 text-[11px] font-medium">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 text-right">
                                        <a href="teacher_student_profile.php?student_id=<?= (int)$student['student_id'] ?>" class="text-[#1B6B65] font-extrabold hover:underline">View Profile &rarr;</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- JavaScript para a Sidebar -->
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