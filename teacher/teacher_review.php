<?php
// teacher_review.php - Teacher Review & Approval Interface (Dynamic PostgreSQL Integration)
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'TEACHER');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

// Get active session user or fallback to Teacher (ID 2 / Elena Rostowa)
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

// Process Approve / Reject Actions directly on Database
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
        $ownsObs = (bool)$stmtVerifyObs->fetchColumn();

        if (!$ownsObs) {
            $actionMessage = 'Error: You do not have permission to review this observation.';
            $actionIsError = true;
        } elseif ($act === 'approved') {
            $stmtUpdate = $pdo->prepare("UPDATE observations SET status = 'approved', rejection_feedback = NULL WHERE id = :id");
            $stmtUpdate->execute(['id' => $obsId]);
            $actionMessage = 'Observation approved and published to student profile!';
        } elseif ($act === 'rejected') {
            if ($rejectionFeedback !== '') {
                $stmtUpdate = $pdo->prepare("UPDATE observations SET status = 'rejected', rejection_feedback = :feedback WHERE id = :id");
                $stmtUpdate->execute(['feedback' => $rejectionFeedback, 'id' => $obsId]);
                $actionMessage = 'Observation rejected and returned to the volunteer with feedback.';
            } else {
                $actionMessage = 'Error: You must provide a comment/feedback when rejecting an observation.';
                $actionIsError = true;
            }
        }
    }
} elseif (isset($_GET['action']) && isset($_GET['obs_id'])) {
    $act = $_GET['action'];
    $obsId = (int)$_GET['obs_id'];

    if ($obsId > 0 && $act === 'approved') {
        $stmtVerifyObs->execute(['obs_id' => $obsId, 'teacher_id' => $currentUserId]);
        if ($stmtVerifyObs->fetchColumn()) {
            $stmtUpdate = $pdo->prepare("UPDATE observations SET status = 'approved', rejection_feedback = NULL WHERE id = :id");
            $stmtUpdate->execute(['id' => $obsId]);
            $actionMessage = 'Observation approved and published to student profile!';
        } else {
            $actionMessage = 'Error: You do not have permission to review this observation.';
            $actionIsError = true;
        }
    }
}

// Fetch Pending Observations Taught/Supervised by this Teacher
$sqlPending = "
    SELECT 
        o.id AS obs_id,
        o.content,
        o.note_type,
        o.created_at,
        s.id AS student_id,
        s.name AS student_name,
        w.name AS workshop_name,
        u.name AS volunteer_name
    FROM observations o
    INNER JOIN students s ON o.student_id = s.id
    INNER JOIN workshops w ON o.workshop_id = w.id
    LEFT JOIN users u ON o.author_id = u.id
    WHERE w.teacher_id = :teacher_id AND o.status = 'pending'
    ORDER BY o.created_at DESC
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
    <title>Iskra - Review Volunteer Notes</title>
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
                <a href="teacher_dashboard.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 001 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    <span class="sidebar-text truncate">My Dashboard</span>
                </a>
                <a href="teacher_class.php?class_id=<?= (int)$navClassId ?>" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                    <span class="sidebar-text truncate">Manage Classes</span>
                </a>
                <a href="teacher_review.php" class="flex items-center justify-between bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <div class="flex items-center space-x-3 min-w-0">
                        <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="sidebar-text truncate">Review Notes</span>
                    </div>
                    <span class="sidebar-text bg-amber-100 text-amber-800 font-extrabold text-[10px] px-2 py-0.5 rounded-full border border-amber-200/60"><?= (int)$pendingCount ?></span>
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
                &larr; Back to Dashboard
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-purple-100 text-purple-700 border border-purple-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Alert Notification -->
        <?php if (!empty($actionMessage)): ?>
            <div class="<?= $actionIsError ? 'bg-rose-50/90 border-rose-200 text-rose-800' : 'bg-emerald-50/90 border-emerald-200 text-emerald-800' ?> border rounded-2xl p-4 text-xs font-semibold shadow-xs flex items-center gap-2">
                <svg class="w-5 h-5 <?= $actionIsError ? 'text-rose-600' : 'text-emerald-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span><?= htmlspecialchars($actionMessage) ?></span>
            </div>
        <?php endif; ?>

        <!-- Main Card Header -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-2">
            <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Review Volunteer Observations</h2>
            <p class="text-xs font-medium text-slate-500">Validate or edit observations submitted by volunteers before publishing them to official student profiles.</p>
        </div>

        <!-- Pending Items Queue -->
        <div class="space-y-4">
            <div class="flex justify-between items-center">
                <h3 class="text-xl font-extrabold text-slate-900 tracking-tight">Pending Submissions</h3>
                <span class="text-xs font-semibold text-slate-400"><?= (int)$pendingCount ?> item<?= $pendingCount === 1 ? '' : 's' ?> requiring action</span>
            </div>

            <?php if (empty($pendingObservations)): ?>
                <div class="bg-white rounded-2xl p-8 text-center border border-slate-200/60 text-slate-500 text-xs font-medium">
                    ✨ No pending observations requiring approval at this time.
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($pendingObservations as $obs): 
                        $studentInitial = strtoupper(substr($obs['student_name'], 0, 1));
                        
                        $bgColors = [
                            'bg-amber-100 text-amber-800', 
                            'bg-sky-100 text-sky-800', 
                            'bg-purple-100 text-purple-800', 
                            'bg-emerald-100 text-emerald-800'
                        ];
                        $avatarStyle = $bgColors[((int)$obs['student_id'] - 1) % count($bgColors)];
                    ?>
                        <!-- Observation Card -->
                        <div class="bg-white rounded-2xl p-6 border border-slate-200/60 shadow-xs hover:shadow-md transition-all duration-200 space-y-4">
                            <div class="flex flex-wrap justify-between items-start gap-2">
                                <div class="flex items-center space-x-3">
                                    <div class="w-10 h-10 rounded-full <?= $avatarStyle ?> font-black flex items-center justify-center text-sm shrink-0 shadow-inner">
                                        <?= $studentInitial ?>
                                    </div>
                                    <div>
                                        <h4 class="font-extrabold text-slate-900 text-sm"><?= htmlspecialchars($obs['student_name']) ?></h4>
                                        <p class="text-xs font-medium text-slate-400 mt-0.5">
                                            Class: <?= htmlspecialchars($obs['workshop_name']) ?> &bull; <?= date('M d, Y', strtotime($obs['created_at'])) ?>
                                        </p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <?php if ($obs['note_type'] === 'avoid'): ?>
                                        <span class="text-[10px] font-extrabold text-amber-800 bg-amber-50 px-2.5 py-1 rounded-lg border border-amber-200/60">⚠️ What to avoid</span>
                                    <?php else: ?>
                                        <span class="text-[10px] font-extrabold text-emerald-800 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-200/60">💡 What works</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="bg-slate-50/80 p-4 rounded-xl border border-slate-200/60 text-xs text-slate-700 leading-relaxed font-medium">
                                "<?= htmlspecialchars($obs['content']) ?>"
                            </div>

                            <div class="flex flex-wrap justify-between items-center text-xs pt-1 gap-3">
                                <span class="text-slate-400 font-medium text-[11px]">
                                    Submitted by: <strong class="text-slate-700"><?= htmlspecialchars($obs['volunteer_name'] ?? 'Volunteer') ?></strong> (Volunteer)
                                </span>
                                <div class="flex items-center gap-2">
                                    <button type="button" onclick="openRejectModal(<?= (int)$obs['obs_id'] ?>)" class="px-4 py-2 border border-rose-200 text-rose-600 bg-rose-50/50 rounded-xl font-bold hover:bg-rose-100 transition-colors">
                                        Reject Note
                                    </button>
                                    <a href="teacher_review.php?action=approved&obs_id=<?= (int)$obs['obs_id'] ?>" class="px-5 py-2 bg-[#1B6B65] text-white rounded-xl font-bold hover:bg-[#14524E] transition-all shadow-xs hover:-translate-y-0.5">
                                        Approve &amp; Publish &rarr;
                                    </a>
                                </div>
                            </div>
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

            <form action="teacher_review.php" method="POST" class="space-y-4">
                <input type="hidden" name="action" value="rejected">
                <input type="hidden" name="obs_id" id="modalObsId" value="">

                <div class="space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                        Teacher Feedback / Reason <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="modalRejectionFeedback" name="rejection_feedback" required rows="3" placeholder="Explain why this observation needs revision (e.g., please adjust the tone or be more specific)..." class="w-full bg-slate-50 border border-slate-200 rounded-2xl p-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 transition-all resize-none"></textarea>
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
            document.getElementById('modalRejectionFeedback').value = '';
            const modal = document.getElementById('rejectModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeRejectModal() {
            const modal = document.getElementById('rejectModal');
            modal.classList.remove('flex');
            modal.classList.add('hidden');
        }
    </script>

</body>
</html>