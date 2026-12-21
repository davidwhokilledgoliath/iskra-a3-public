<?php
// volunteer_edit_observation.php - Edit and Resubmit Rejected Pedagogical Observation
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'VOLUNTEER');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

// Authentication Check
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Volunteer';
$userRole = $_SESSION['user_role'] ?? 'VOLUNTEER';

// User Initials for Avatar
$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// Global notification alert count for sidebar
$stmtVolunteerAlerts = $pdo->prepare("
    SELECT COUNT(id) AS alert_count 
    FROM observations 
    WHERE author_id = :volunteer_id 
      AND status = 'rejected' 
      AND rejection_feedback IS NOT NULL
");
$stmtVolunteerAlerts->execute(['volunteer_id' => $userId]);
$alertRow = $stmtVolunteerAlerts->fetch(PDO::FETCH_ASSOC);
$volunteerAlertCount = (int)($alertRow['alert_count'] ?? 0);

// Get Observation ID from URL
$obsId = isset($_GET['obs_id']) ? (int)$_GET['obs_id'] : 0;
if ($obsId <= 0) {
    header('Location: my_contributions.php');
    exit;
}

// Fetch the observation ensuring it belongs to this volunteer
$stmtObs = $pdo->prepare("
    SELECT o.*, s.name AS student_name, w.name AS workshop_name 
    FROM observations o
    INNER JOIN students s ON o.student_id = s.id
    LEFT JOIN workshops w ON o.workshop_id = w.id
    WHERE o.id = :obs_id AND o.author_id = :author_id
");
$stmtObs->execute(['obs_id' => $obsId, 'author_id' => $userId]);
$observation = $stmtObs->fetch(PDO::FETCH_ASSOC);

if (!$observation || ($observation['status'] !== 'rejected' && $_SERVER['REQUEST_METHOD'] !== 'POST')) {
    header('Location: my_contributions.php');
    exit;
}

$successMessage = false;
$errorMessage = '';

// --- HANDLE FORM SUBMISSION (UPDATE) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !iskraCheckCsrf()) { http_response_code(403); exit('Invalid form token'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $targetColumn = trim($_POST['target_column'] ?? 'what_works');
    $categoryTag = trim($_POST['category_tag'] ?? 'General');
    $content = trim($_POST['content'] ?? '');

    if ($targetColumn === 'what_to_avoid') {
        $noteType = 'avoid';
    } elseif ($targetColumn === 'how_to_communicate') {
        $noteType = 'communicate';
    } else {
        $noteType = 'works';
    }

    if (!empty($content)) {
        try {
            // Update observation, set status back to 'pending', and clear rejection feedback for re-evaluation
            $stmtUpdate = $pdo->prepare("
                UPDATE observations 
                SET note_type = :note_type,
                    category_tag = :category_tag,
                    content = :content,
                    status = 'pending',
                    rejection_feedback = NULL
                WHERE id = :obs_id
                  AND author_id = :author_id
                  AND status = 'rejected'
            ");
            $stmtUpdate->execute([
                'note_type'    => $noteType,
                'category_tag' => !empty($categoryTag) ? $categoryTag : 'General',
                'content'      => $content,
                'obs_id'       => $obsId,
                'author_id'    => $userId
            ]);

            $successMessage = true;
            
            // Refresh observation data for display
            $stmtObs->execute(['obs_id' => $obsId, 'author_id' => $userId]);
            $observation = $stmtObs->fetch(PDO::FETCH_ASSOC);
            
            // Recount alerts
            $stmtVolunteerAlerts->execute(['volunteer_id' => $userId]);
            $alertRow = $stmtVolunteerAlerts->fetch(PDO::FETCH_ASSOC);
            $volunteerAlertCount = (int)($alertRow['alert_count'] ?? 0);

        } catch (PDOException $e) {
            $errorMessage = "Database Error: " . $e->getMessage();
        }
    } else {
        $errorMessage = "Observation content cannot be empty.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Edit Observation</title>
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
                <a href="volunteer_week.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span class="sidebar-text truncate">My Week</span>
                </a>
                <a href="class_details.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span class="sidebar-text truncate">Class Details</span>
                </a>
                <a href="student_profile.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0112 20.055a11.952 11.952 0 01-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                    <span class="sidebar-text truncate">Student Profile</span>
                </a>
                <div class="space-y-0.5">
                    <a href="add_observation.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        <span class="sidebar-text truncate">Add Observation</span>
                    </a>
                    <a href="volunteer_edit_observation.php?obs_id=<?= (int)$obsId ?>" class="flex items-center space-x-2.5 bg-[#1B6B65] text-white pl-8 pr-3.5 py-2.5 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#98E2D5] shrink-0"></span>
                        <span class="sidebar-text truncate">Edit Observation</span>
                    </a>
                </div>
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

        <div class="border-t border-slate-100 pt-4 space-y-3">
            <div class="flex items-center space-x-3 px-1">
                <div class="w-9 h-9 rounded-full bg-[#1B6B65] text-white flex items-center justify-center font-bold text-xs shadow-md shadow-[#1B6B65]/20 shrink-0">
                    <?= htmlspecialchars($userInitials) ?>
                </div>
                <div class="flex-1 min-w-0 sidebar-text">
                    <p class="text-xs font-bold text-slate-800 truncate"><?= htmlspecialchars($userName) ?></p>
                    <p class="text-[10px] font-semibold text-emerald-600 flex items-center gap-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Active Session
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
            <a href="my_contributions.php" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to My Contributions
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-[#D1F2E8] text-[#1B6B65] rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Success Alert -->
        <?php if ($successMessage): ?>
            <div class="bg-emerald-50/90 border border-emerald-200 text-emerald-800 rounded-2xl p-4 flex justify-between items-center text-xs font-semibold shadow-xs">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Observation updated and resubmitted successfully for teacher review!</span>
                </div>
                <a href="my_contributions.php" class="underline font-bold text-[#1B6B65] hover:text-[#14524E] transition">View Contributions &rarr;</a>
            </div>
        <?php endif; ?>

        <!-- Error Alert -->
        <?php if (!empty($errorMessage)): ?>
            <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs font-semibold">
                <?= htmlspecialchars($errorMessage) ?>
            </div>
        <?php endif; ?>

        <!-- Edit Form Card -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 max-w-3xl space-y-6">

            <div>
                <span class="text-[10px] font-extrabold uppercase tracking-wider bg-rose-100 text-rose-800 px-2.5 py-1 rounded-md border border-rose-200">
                    Revision Mode
                </span>
                <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight mt-2">Edit & Resubmit Observation</h2>
                <p class="text-xs font-medium text-slate-500 mt-1">
                    Student: <strong class="text-slate-800"><?= htmlspecialchars($observation['student_name']) ?></strong> &bull; Workshop: <strong class="text-slate-800"><?= htmlspecialchars($observation['workshop_name'] ?? 'General Session') ?></strong>
                </p>
            </div>

            <!-- Teacher's Rejection Feedback Reference Box -->
            <?php if (!empty($observation['rejection_feedback'])): ?>
                <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 space-y-1.5">
                    <span class="text-xs font-bold text-amber-900 flex items-center gap-1.5">
                        ⚠️ Teacher's Feedback to Address:
                    </span>
                    <p class="text-xs text-amber-950 font-medium italic">
                        "<?= htmlspecialchars($observation['rejection_feedback']) ?>"
                    </p>
                </div>
            <?php endif; ?>

            <form action="volunteer_edit_observation.php?obs_id=<?= (int)$obsId ?>" method="POST" class="space-y-6">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(iskraCsrf()) ?>">

                <!-- 1. Target Profile Column Selection -->
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Target Profile Column</label>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">

                        <label class="border border-slate-200/80 rounded-2xl p-4 flex items-start space-x-3 cursor-pointer hover:border-emerald-400 hover:bg-emerald-50/40 transition bg-slate-50/50 group">
                            <input type="radio" name="target_column" value="what_works" <?= $observation['note_type'] === 'works' ? 'checked' : '' ?> class="mt-0.5 text-[#1B6B65] focus:ring-[#1B6B65]">
                            <div>
                                <span class="text-xs font-bold text-slate-900 block flex items-center gap-1">💡 What works</span>
                                <span class="text-[11px] text-slate-500 font-medium leading-tight block mt-0.5">Strategies that help the student succeed.</span>
                            </div>
                        </label>

                        <label class="border border-slate-200/80 rounded-2xl p-4 flex items-start space-x-3 cursor-pointer hover:border-amber-400 hover:bg-amber-50/40 transition bg-slate-50/50 group">
                            <input type="radio" name="target_column" value="what_to_avoid" <?= $observation['note_type'] === 'avoid' ? 'checked' : '' ?> class="mt-0.5 text-[#1B6B65] focus:ring-[#1B6B65]">
                            <div>
                                <span class="text-xs font-bold text-slate-900 block flex items-center gap-1">⚠️ What to avoid</span>
                                <span class="text-[11px] text-slate-500 font-medium leading-tight block mt-0.5">Known triggers or stressful conditions.</span>
                            </div>
                        </label>

                        <label class="border border-slate-200/80 rounded-2xl p-4 flex items-start space-x-3 cursor-pointer hover:border-sky-400 hover:bg-sky-50/40 transition bg-slate-50/50 group">
                            <input type="radio" name="target_column" value="how_to_communicate" <?= $observation['note_type'] === 'communicate' ? 'checked' : '' ?> class="mt-0.5 text-[#1B6B65] focus:ring-[#1B6B65]">
                            <div>
                                <span class="text-xs font-bold text-slate-900 block flex items-center gap-1">💬 How to communicate</span>
                                <span class="text-[11px] text-slate-500 font-medium leading-tight block mt-0.5">Effective phrasing, cues, or interaction style.</span>
                            </div>
                        </label>

                    </div>
                </div>

                <!-- 2. Tag / Theme -->
                <div class="space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Tag / Theme</label>
                    <select name="category_tag" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition-all">
                        <?php 
                        $tags = ['General', 'Sensory', 'Pacing', 'Social', 'Communication', 'Motor Skills'];
                        foreach ($tags as $tag): 
                        ?>
                            <option value="<?= $tag ?>" <?= $observation['category_tag'] === $tag ? 'selected' : '' ?>><?= $tag ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 3. Practical Tip / Note Content -->
                <div class="space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Practical Tip / Note Content</label>
                    <textarea name="content" rows="4" required placeholder="Update your observation based on teacher feedback..." class="w-full bg-slate-50 border border-slate-200 rounded-2xl p-4 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition-all resize-none"><?= htmlspecialchars($observation['content']) ?></textarea>
                </div>

                <!-- Action Buttons -->
                <div class="pt-2 flex justify-end items-center gap-3">
                    <a href="my_contributions.php" class="px-5 py-3 rounded-2xl border border-slate-200 text-slate-500 font-bold text-xs hover:bg-slate-50 transition">Cancel</a>
                    <button type="submit" class="px-6 py-3 bg-[#1B6B65] hover:bg-[#14524E] text-white font-bold rounded-2xl text-xs transition-all duration-200 shadow-md shadow-[#1B6B65]/20 hover:-translate-y-0.5">
                        Resubmit for Review &rarr;
                    </button>
                </div>

            </form>
        </div>

    </div>

    <!-- JavaScript for Collapsible Sidebar -->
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