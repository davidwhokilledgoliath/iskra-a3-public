<?php
// teacher_dashboard.php - Teacher Main Dashboard View (Dynamic PostgreSQL Integration)
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'TEACHER');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

// Get active session user or fallback to Teacher Elena (ID 2 or TEACHER role)
$currentUserId = $_SESSION['user_id'] ?? 0;

// Fetch teacher user info
$stmtUser = $pdo->prepare("SELECT id, name, role FROM users WHERE id = :id");
$stmtUser->execute(['id' => $currentUserId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

// If logged user is not teacher, fallback to the first teacher found in database
if (!$user || strtoupper($user['role']) !== 'TEACHER') {
    $stmtFallback = $pdo->query("SELECT id, name, role FROM users WHERE role = 'TEACHER' LIMIT 1");
    $user = $stmtFallback->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $currentUserId = (int)$user['id'];
    }
}

$userName = $user['name'] ?? 'Elena Rostowa';
$userRole = $user['role'] ?? 'TEACHER';

// Generate initials for avatar
$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// Fetch Workshops taught by this teacher (ordered chronologically)
$sqlWorkshops = "
    SELECT 
        w.id AS workshop_id,
        w.name AS workshop_name,
        w.room,
        w.schedule_day,
        w.schedule_time,
        COUNT(DISTINCT we.student_id) AS enrolled_students,
        COUNT(DISTINCT wv.volunteer_id) AS assigned_volunteers
    FROM workshops w
    LEFT JOIN workshop_enrollments we ON w.id = we.workshop_id
    LEFT JOIN workshop_volunteers wv ON w.id = wv.workshop_id
    WHERE w.teacher_id = :teacher_id
    GROUP BY w.id, w.name, w.room, w.schedule_day, w.schedule_time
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
$stmtWorkshops->execute(['teacher_id' => $currentUserId]);
$teacherWorkshops = $stmtWorkshops->fetchAll(PDO::FETCH_ASSOC);
$totalClassesCount = count($teacherWorkshops);

// Definir a aula padrão (primeira aula do professor)
$defaultClassId = !empty($teacherWorkshops) ? (int)$teacherWorkshops[0]['workshop_id'] : 1;

// Gerir o ID da aula ativa no menu lateral (lê da sessão ou usa o padrão)
$navClassId = $_SESSION['active_teacher_class_id'] ?? $defaultClassId;

// --- HANDLE APPROVE / MANDATORY-FEEDBACK REJECT ACTIONS ---
$actionMessage = '';
$actionIsError = false;

$stmtVerifyObs = $pdo->prepare("
    SELECT o.id
    FROM observations o
    INNER JOIN workshops w ON o.workshop_id = w.id
    WHERE o.id = :obs_id AND w.teacher_id = :teacher_id
");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $obsId = (int)($_POST['obs_id'] ?? 0);
    $rejectionFeedback = trim($_POST['rejection_feedback'] ?? '');

    if ($obsId > 0) {
        $stmtVerifyObs->execute(['obs_id' => $obsId, 'teacher_id' => $currentUserId]);
        if (!$stmtVerifyObs->fetchColumn()) {
            $actionMessage = 'Error: You do not have permission to review this observation.';
            $actionIsError = true;
        } elseif ($act === 'rejected') {
            if ($rejectionFeedback !== '') {
                $stmtUpdate = $pdo->prepare("UPDATE observations SET status = 'rejected', rejection_feedback = :feedback WHERE id = :id");
                $stmtUpdate->execute(['feedback' => $rejectionFeedback, 'id' => $obsId]);
                header("Location: teacher_dashboard.php");
                exit;
            } else {
                $actionMessage = 'Error: You must provide a comment/feedback when rejecting an observation.';
                $actionIsError = true;
            }
        }
    }
} elseif (isset($_GET['action']) && isset($_GET['obs_id'])) {
    $action = $_GET['action'];
    $obsId = (int)$_GET['obs_id'];
    if ($action === 'approved' && $obsId > 0) {
        $stmtVerifyObs->execute(['obs_id' => $obsId, 'teacher_id' => $currentUserId]);
        if ($stmtVerifyObs->fetchColumn()) {
            $stmtUpdate = $pdo->prepare("UPDATE observations SET status = 'approved', rejection_feedback = NULL WHERE id = :id");
            $stmtUpdate->execute(['id' => $obsId]);
            header("Location: teacher_dashboard.php");
            exit;
        }
    }
}

// 1. Fetch Pending Observations for this teacher's workshops
$sqlPending = "
    SELECT 
        o.id AS obs_id,
        o.content,
        o.note_type,
        o.created_at,
        s.name AS student_name,
        u.name AS volunteer_name
    FROM observations o
    INNER JOIN students s ON o.student_id = s.id
    INNER JOIN workshops w ON o.workshop_id = w.id
    LEFT JOIN users u ON o.author_id = u.id
    WHERE w.teacher_id = :teacher_id AND o.status = 'pending'
    ORDER BY o.created_at DESC
    LIMIT 4
";
$stmtPending = $pdo->prepare($sqlPending);
$stmtPending->execute(['teacher_id' => $currentUserId]);
$pendingObservations = $stmtPending->fetchAll(PDO::FETCH_ASSOC);
$pendingCount = count($pendingObservations);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Teacher Dashboard</title>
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
                <a href="teacher_dashboard.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 001 1v4a1 1 0 001 1m-6 0h6"/></svg>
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
                    <span class="sidebar-text bg-amber-100 text-amber-800 font-extrabold text-[10px] px-2 py-0.5 rounded-full border border-amber-200/60"><?= $pendingCount ?></span>
                </a>
                <a href="teacher_students.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 100 8.292 4 4 0 000-8.292zm0 0h.01M15 21H9a6 6 0 016-6h-6a6 6 0 016 6z"/></svg>
                    <span class="sidebar-text truncate">Students Directory</span>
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
            <span class="text-xs text-slate-400 uppercase tracking-widest font-extrabold">Teacher Overview &bull; Semester 1</span>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-purple-100 text-purple-700 border border-purple-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <?php if (!empty($actionMessage)): ?>
            <div class="<?= $actionIsError ? 'bg-rose-50/90 border-rose-200 text-rose-800' : 'bg-emerald-50/90 border-emerald-200 text-emerald-800' ?> border rounded-2xl p-4 text-xs font-semibold shadow-xs">
                <?= htmlspecialchars($actionMessage) ?>
            </div>
        <?php endif; ?>

        <!-- Welcome Banner -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-4">
            <div>
                <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Welcome back, <?= htmlspecialchars(explode(' ', $userName)[0]) ?>!</h2>
                <p class="text-xs font-medium text-slate-500 mt-1">You have <?= $totalClassesCount ?> classes assigned and <?= $pendingCount ?> volunteer observation<?= $pendingCount === 1 ? '' : 's' ?> pending review.</p>
            </div>
        </div>

        <!-- Section 1: Pending Volunteer Observations for Review -->
        <div class="space-y-4">
            <div class="flex justify-between items-center">
                <h3 class="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
                    <span>Pending Volunteer Observations</span>
                    <span class="bg-amber-100 text-amber-800 text-xs font-extrabold px-2.5 py-0.5 rounded-full border border-amber-200/60"><?= $pendingCount ?> Needs Review</span>
                </h3>
                <a href="teacher_review.php" class="text-xs text-[#1B6B65] font-extrabold hover:underline">View All Reviews &rarr;</a>
            </div>

            <?php if (empty($pendingObservations)): ?>
                <div class="bg-white rounded-2xl p-6 border border-slate-200/60 text-slate-500 text-xs font-medium text-center">
                    ✨ Great job! All volunteer observations have been reviewed.
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php foreach ($pendingObservations as $obs): ?>
                        <div class="bg-white rounded-2xl p-5 border border-amber-200/80 shadow-xs hover:shadow-md transition-all duration-200 space-y-3">
                            <div class="flex justify-between items-start">
                                <div>
                                    <h4 class="font-extrabold text-slate-900 text-sm"><?= htmlspecialchars($obs['student_name']) ?></h4>
                                    <?php if ($obs['note_type'] === 'avoid'): ?>
                                        <span class="text-[10px] font-extrabold text-amber-800 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200 inline-block mt-1">⚠️ What to avoid</span>
                                    <?php else: ?>
                                        <span class="text-[10px] font-extrabold text-emerald-800 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200 inline-block mt-1">💡 What works</span>
                                    <?php endif; ?>
                                </div>
                                <span class="text-[10px] text-slate-400 font-semibold"><?= date('H:i, M d', strtotime($obs['created_at'])) ?></span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed italic font-medium">
                                "<?= htmlspecialchars($obs['content']) ?>"
                            </p>
                            <div class="text-[10px] text-slate-400 font-semibold">Submitted by: <?= htmlspecialchars($obs['volunteer_name'] ?? 'Volunteer') ?></div>
                            <div class="pt-2 border-t border-slate-100 flex gap-2">
                                <a href="teacher_dashboard.php?action=approved&obs_id=<?= (int)$obs['obs_id'] ?>" class="flex-1 py-2 bg-[#1B6B65] text-white rounded-xl text-xs font-bold hover:bg-[#14524E] transition shadow-xs text-center">Approve</a>
                                <button type="button" onclick="openRejectModal(<?= (int)$obs['obs_id'] ?>)" class="px-4 py-2 border border-rose-200 text-rose-600 bg-rose-50/50 rounded-xl text-xs font-bold hover:bg-rose-100 transition text-center">Reject</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Section 2: Teacher's Classes Today -->
        <div class="space-y-4 pt-2">
            <h3 class="text-xl font-extrabold text-slate-900 tracking-tight">Classes Taught by You</h3>

            <?php if (empty($teacherWorkshops)): ?>
                <div class="bg-white rounded-2xl p-6 border border-slate-200/60 text-slate-500 text-xs font-medium text-center">
                    No classes currently assigned to your profile.
                </div>
            <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($teacherWorkshops as $w): ?>
                        <div class="bg-white rounded-2xl p-5 border border-slate-200/60 shadow-xs hover:shadow-md transition-all duration-200 flex flex-wrap items-center justify-between gap-4">
                            <div class="flex items-center space-x-6">
                                <div class="w-28 text-xs font-extrabold text-[#1B6B65]">
                                    <div class="flex items-center gap-1.5 uppercase">
                                        <?= htmlspecialchars($w['schedule_day']) ?> 
                                        <span class="text-[9px] bg-[#98E2D5] text-[#14524E] px-1.5 py-0.2 rounded-md font-extrabold"><?= htmlspecialchars($w['schedule_time']) ?></span>
                                    </div>
                                    <div class="text-slate-400 font-semibold mt-0.5">Room: <?= htmlspecialchars($w['room']) ?></div>
                                </div>
                                <div>
                                    <h4 class="font-extrabold text-slate-900 text-sm"><?= htmlspecialchars($w['workshop_name']) ?></h4>
                                    <p class="text-xs font-medium text-slate-400 mt-0.5"><?= (int)$w['enrolled_students'] ?> Students &bull; <?= (int)$w['assigned_volunteers'] ?> Volunteer(s)</p>
                                </div>
                            </div>
                            <a href="teacher_class.php?class_id=<?= (int)$w['workshop_id'] ?>" class="px-4 py-2.5 bg-[#1B6B65] text-white rounded-xl text-xs font-bold hover:bg-[#14524E] transition-all shadow-xs">
                                Manage Class &rarr;
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- MODAL DE REJEIÇÃO OBRIGATÓRIA COM COMENTÁRIO -->
    <div id="rejectModal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-3xl p-6 max-w-md w-full shadow-xl space-y-4 border border-slate-100">
            <div>
                <h3 class="text-lg font-extrabold text-slate-900">Reject Observation</h3>
                <p class="text-xs text-slate-500 mt-1">Please provide a pedagogical reason or comment so the volunteer knows what to correct.</p>
            </div>

            <form action="teacher_dashboard.php" method="POST" onsubmit="return validateRejectForm()" class="space-y-4">
                <input type="hidden" name="action" value="rejected">
                <input type="hidden" name="obs_id" id="modalObsId" value="">

                <div class="space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                        Teacher Feedback / Reason <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="modalRejectionFeedback" name="rejection_feedback" required rows="3" placeholder="Explain why this observation needs revision..." class="w-full bg-slate-50 border border-slate-200 rounded-2xl p-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 transition-all resize-none"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="closeRejectModal()" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-bold text-xs hover:bg-slate-50 transition">
                        Cancel
                    </button>
                    <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold text-xs transition shadow-xs">
                        Confirm Rejection
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- JavaScript para a Sidebar Retrátil e Gestão do Modal -->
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

        function openRejectModal(obsId) {
            document.getElementById('modalObsId').value = obsId;
            const textarea = document.getElementById('modalRejectionFeedback');
            textarea.value = '';
            const modal = document.getElementById('rejectModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            textarea.focus();
        }

        function closeRejectModal() {
            const modal = document.getElementById('rejectModal');
            modal.classList.remove('flex');
            modal.classList.add('hidden');
        }

        function validateRejectForm() {
            const textarea = document.getElementById('modalRejectionFeedback');
            if (textarea.value.trim() === '') {
                textarea.focus();
                return false;
            }
            return true;
        }
    </script>

</body>
</html>