<?php
// teacher_student_profile.php - Teacher's View of Individual Student Profile (Dynamic PostgreSQL Integration)
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'TEACHER');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

// Get active session user or fallback to Teacher (Elena Rostowa / ID 2)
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

// Student ID from URL
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 1;

// 2. Fetch Student Details & Enrolled Workshop
$sqlStudent = "
    SELECT 
        s.id AS student_id,
        s.name AS student_name,
        s.age,
        s.group_name,
        s.support_tag,
        w.id AS workshop_id,
        w.name AS workshop_name
    FROM students s
    LEFT JOIN workshop_enrollments we ON s.id = we.student_id
    LEFT JOIN workshops w ON we.workshop_id = w.id
    WHERE s.id = :student_id
";
$stmtStudent = $pdo->prepare($sqlStudent);
$stmtStudent->execute(['student_id' => $studentId]);
$student = $stmtStudent->fetch(PDO::FETCH_ASSOC);

// Fallback if student not found
if (!$student) {
    $studentId = 1;
    $stmtStudent->execute(['student_id' => $studentId]);
    $student = $stmtStudent->fetch(PDO::FETCH_ASSOC);
}

// Student Avatar Initial
$studentInitial = strtoupper(substr($student['student_name'] ?? 'O', 0, 1));

// ATRIBUIÇÃO DE COR FIXA BASEADA NO ID DO ALUNO
$bgColors = [
    'bg-amber-100 text-amber-800', 
    'bg-sky-100 text-sky-800', 
    'bg-purple-100 text-purple-800', 
    'bg-emerald-100 text-emerald-800'
];
$avatarStyle = $bgColors[($studentId - 1) % count($bgColors)];

// 3. Fetch Approved Observations for this Student
$sqlApprovedObs = "
    SELECT 
        o.id,
        o.content,
        o.note_type,
        o.created_at,
        w.name AS workshop_name,
        u.name AS author_name,
        u.role AS author_role
    FROM observations o
    LEFT JOIN workshops w ON o.workshop_id = w.id
    LEFT JOIN users u ON o.author_id = u.id
    WHERE o.student_id = :student_id AND o.status = 'approved'
    ORDER BY o.created_at DESC
";
$stmtApprovedObs = $pdo->prepare($sqlApprovedObs);
$stmtApprovedObs->execute(['student_id' => $studentId]);
$approvedObservations = $stmtApprovedObs->fetchAll(PDO::FETCH_ASSOC);

// 4. Count Pending Observations for sidebar and review button
$stmtPendingCount = $pdo->prepare("
    SELECT COUNT(o.id) AS pending_count
    FROM observations o
    INNER JOIN workshops w ON o.workshop_id = w.id
    WHERE w.teacher_id = :teacher_id AND o.status = 'pending'
");
$stmtPendingCount->execute(['teacher_id' => $currentUserId]);
$pendingRow = $stmtPendingCount->fetch(PDO::FETCH_ASSOC);
$pendingCount = $pendingRow['pending_count'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Teacher Student Profile</title>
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

    <!-- Collapsible Sidebar do Professor -->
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

            <!-- Navigation Links do Teacher -->
            <nav class="space-y-1">
                <a href="teacher_dashboard.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 001 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    <span class="sidebar-text truncate">My Dashboard</span>
                </a>
                <!-- Link Dinâmico para Manage Classes -->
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
                
                <!-- Student Directory & Active Subcategory -->
                <div class="space-y-1">
                    <a href="teacher_students.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 100 8.292 4 4 0 000-8.292zm0 0h.01M15 21H9a6 6 0 016-6h-6a6 6 0 016 6z"/></svg>
                        <span class="sidebar-text truncate">Students Directory</span>
                    </a>
                    <!-- Subcategoria Ativa -->
                    <div class="pl-6 space-y-1 sidebar-text">
                        <a href="teacher_student_profile.php?student_id=<?= (int)$studentId ?>" class="flex items-center space-x-2 bg-[#1B6B65] text-white px-3 py-2 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                            <span class="truncate">Student Profile</span>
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
            <a href="teacher_students.php" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to Students Directory
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-purple-100 text-purple-700 border border-purple-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Ficha Principal do Aluno (Visão do Professor) -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-6">
            
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center space-x-5">
                    <!-- Avatar com cor fixa baseada no student_id -->
                    <div class="w-20 h-20 rounded-2xl <?= $avatarStyle ?> font-black flex items-center justify-center text-3xl shadow-inner shrink-0">
                        <?= htmlspecialchars($studentInitial) ?>
                    </div>
                    <div>
                        <div class="flex items-center space-x-2">
                            <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight"><?= htmlspecialchars($student['student_name']) ?></h2>
                            <span class="text-xs font-extrabold px-2.5 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200/60">ID: #STU-<?= htmlspecialchars($student['student_id']) ?></span>
                        </div>
                        <p class="text-xs font-medium text-slate-500 mt-1">
                            <?= (int)$student['age'] ?> years old &bull; <?= htmlspecialchars($student['group_name'] ?? 'Group A') ?> &bull; Enrolled in <?= htmlspecialchars($student['workshop_name'] ?? 'Cooking Workshop') ?>
                        </p>
                    </div>
                </div>

                <div class="flex items-center space-x-3">
                    <a href="teacher_review.php" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl text-xs transition">
                        Review Notes (<?= (int)$pendingCount ?> Pending)
                    </a>
                    <a href="teacher_class.php?class_id=<?= !empty($student['workshop_id']) ? (int)$student['workshop_id'] : 1 ?>" class="px-4 py-2.5 bg-[#1B6B65] hover:bg-[#14524E] text-white font-bold rounded-xl text-xs transition-all duration-200 shadow-md shadow-[#1B6B65]/20 hover:-translate-y-0.5 flex items-center gap-2">
                        Manage Class Roster &rarr;
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-4 border-t border-slate-100">
                
                <!-- Coluna Esquerda: Suporte & Preferências -->
                <div class="space-y-4">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#1B6B65]">Support Needs &amp; Pedagogical Strategy</h3>
                    
                    <div class="bg-[#E6F9F5] rounded-2xl p-4 border border-teal-100 space-y-2 shadow-2xs">
                        <span class="text-xs font-bold text-slate-900 block flex items-center gap-1.5">🎧 Sensory &amp; Pedagogical Tag</span>
                        <p class="text-xs text-slate-700 leading-relaxed font-medium">
                            <?= !empty($student['support_tag']) ? htmlspecialchars($student['support_tag']) : 'Sensitive to sudden loud sounds. Give a 2-minute verbal warning before using noisy tools.' ?>
                        </p>
                    </div>

                    <div class="bg-slate-50/80 rounded-2xl p-4 border border-slate-200/60 space-y-2 shadow-2xs">
                        <span class="text-xs font-bold text-slate-900 block flex items-center gap-1.5">💬 Communication Style</span>
                        <p class="text-xs text-slate-600 leading-relaxed font-medium">
                            Responds best to short, direct visual instructions. Uses gesture cards when feeling overwhelmed.
                        </p>
                    </div>
                </div>

                <!-- Coluna Direita: Histórico de Observações Aprovadas -->
                <div class="space-y-4">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#1B6B65]">Validated Class Observations</h3>

                    <?php if (empty($approvedObservations)): ?>
                        <div class="bg-white p-6 rounded-2xl border border-slate-200/60 text-center text-slate-400 text-xs font-medium">
                            No approved observations recorded yet for this student.
                        </div>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($approvedObservations as $obs): ?>
                                <div class="bg-white p-4 rounded-2xl border border-slate-200/60 shadow-xs hover:shadow-md transition-all duration-200 space-y-1.5">
                                    <div class="flex justify-between items-center text-[11px]">
                                        <span class="font-extrabold text-slate-800"><?= htmlspecialchars($obs['workshop_name'] ?? 'Workshop') ?></span>
                                        <span class="text-slate-400 font-medium"><?= date('M d, Y', strtotime($obs['created_at'])) ?></span>
                                    </div>
                                    <p class="text-xs text-slate-600 leading-snug font-medium">
                                        "<?= htmlspecialchars($obs['content']) ?>"
                                    </p>
                                    <span class="text-[10px] text-slate-400 block font-semibold">
                                        Logged by <?= htmlspecialchars($obs['author_name'] ?? 'Staff') ?> (<?= htmlspecialchars(ucfirst(strtolower($obs['author_role'] ?? 'Teacher'))) ?>) &bull; Verified
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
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