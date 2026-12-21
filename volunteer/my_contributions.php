<?php
// my_contributions.php - Volunteer Contributions History View (Exact Iskra PostgreSQL Schema)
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
$userName = $_SESSION['user_name'] ?? 'User';
$userRole = $_SESSION['user_role'] ?? 'VOLUNTEER';

// User Initials for Avatar
$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// 0. Handle Discard of a rejected observation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !iskraCheckCsrf()) { http_response_code(403); exit('Invalid form token'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['discard_obs_id'])) {
    $discardId = (int)$_POST['discard_obs_id'];
    if ($discardId > 0) {
        $stmtDiscard = $pdo->prepare("
            DELETE FROM observations
            WHERE id = :obs_id
              AND author_id = :author_id
              AND LOWER(TRIM(status)) = 'rejected'
        ");
        $stmtDiscard->execute([
            'obs_id'    => $discardId,
            'author_id' => $userId
        ]);
    }
    header('Location: my_contributions.php');
    exit;
}

// Contar quantas observações rejeitadas este voluntário tem por rever (para o menu global)
$stmtVolunteerAlerts = $pdo->prepare("
    SELECT COUNT(id) AS alert_count 
    FROM observations 
    WHERE author_id = :volunteer_id 
      AND LOWER(TRIM(status)) = 'rejected'
");
$stmtVolunteerAlerts->execute(['volunteer_id' => $userId]);
$alertRow = $stmtVolunteerAlerts->fetch(PDO::FETCH_ASSOC);
$volunteerAlertCount = (int)($alertRow['alert_count'] ?? 0);

// 1. Status Filter from URL parameter (?status=pending|approved|rejected)
$statusFilter = isset($_GET['status']) ? strtolower(trim($_GET['status'])) : 'all';

// Build SQL query for observations authored by the current user (incluindo rejection_feedback)
$sql = "
    SELECT o.id, o.content, o.note_type, o.category_tag, o.status, o.rejection_feedback, o.created_at,
           s.id AS student_id, s.name AS student_name, s.group_name,
           w.name AS workshop_name
    FROM observations o
    INNER JOIN students s ON o.student_id = s.id
    LEFT JOIN workshops w ON o.workshop_id = w.id
    WHERE o.author_id = :author_id
";

if (in_array($statusFilter, ['pending', 'approved', 'rejected'])) {
    $sql .= " AND LOWER(TRIM(o.status)) = :status_filter";
}

$sql .= " ORDER BY o.created_at DESC";

$stmt = $pdo->prepare($sql);
$params = ['author_id' => $userId];
if (in_array($statusFilter, ['pending', 'approved', 'rejected'])) {
    $params['status_filter'] = $statusFilter;
}
$stmt->execute($params);
$contributions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch Summary Statistics for this user
$stmtStats = $pdo->prepare("
    SELECT 
        COUNT(*) AS total,
        COUNT(CASE WHEN LOWER(TRIM(status)) = 'pending' THEN 1 END) AS pending_count,
        COUNT(CASE WHEN LOWER(TRIM(status)) = 'approved' THEN 1 END) AS approved_count,
        COUNT(CASE WHEN LOWER(TRIM(status)) = 'rejected' THEN 1 END) AS rejected_count,
        COUNT(CASE WHEN LOWER(TRIM(note_type)) = 'works' THEN 1 END) AS works_count,
        COUNT(CASE WHEN LOWER(TRIM(note_type)) = 'avoid' THEN 1 END) AS avoid_count
    FROM observations
    WHERE author_id = :author_id
");
$stmtStats->execute(['author_id' => $userId]);
$stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

$totalCount    = (int)($stats['total'] ?? 0);
$pendingCount  = (int)($stats['pending_count'] ?? 0);
$approvedCount = (int)($stats['approved_count'] ?? 0);
$rejectedCount = (int)($stats['rejected_count'] ?? 0);
$worksCount    = (int)($stats['works_count'] ?? 0);
$avoidCount    = (int)($stats['avoid_count'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - My Contributions</title>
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
                <a href="add_observation.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    <span class="sidebar-text truncate">Add Observation</span>
                </a>
                <a href="my_contributions.php" class="flex items-center justify-between bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <div class="flex items-center space-x-3 min-w-0">
                        <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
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
            <a href="javascript:history.back()" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-[#D1F2E8] text-[#1B6B65] rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Header Card -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">My Contributions</h2>
                    <p class="text-xs font-medium text-slate-500 mt-1">A log of all pedagogical tips and observations you have submitted for students.</p>
                </div>
                <a href="add_observation.php" class="px-4 py-2.5 bg-[#1B6B65] hover:bg-[#14524E] text-white font-bold rounded-xl text-xs transition-all duration-200 shadow-md shadow-[#1B6B65]/20 hover:-translate-y-0.5 flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Add New Observation</span>
                </a>
            </div>

            <!-- Stats Bar -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 pt-4 border-t border-slate-100 text-xs font-medium">
                <div class="bg-slate-50/80 rounded-2xl p-4 border border-slate-200/60 shadow-2xs">
                    <span class="text-slate-400 block text-[11px] font-bold uppercase tracking-wider">Total Submitted</span>
                    <span class="text-2xl font-black text-slate-900 mt-1 block"><?= $totalCount ?></span>
                </div>
                <div class="bg-amber-50/60 rounded-2xl p-4 border border-amber-200/60 shadow-2xs">
                    <span class="text-amber-700 block text-[11px] font-bold uppercase tracking-wider">Pending Review</span>
                    <span class="text-2xl font-black text-amber-900 mt-1 block"><?= $pendingCount ?></span>
                </div>
                <div class="bg-emerald-50/60 rounded-2xl p-4 border border-emerald-200/60 shadow-2xs">
                    <span class="text-emerald-700 block text-[11px] font-bold uppercase tracking-wider">Approved Notes</span>
                    <span class="text-2xl font-black text-emerald-900 mt-1 block"><?= $approvedCount ?></span>
                </div>
                <div class="bg-rose-50/60 rounded-2xl p-4 border border-rose-200/60 shadow-2xs">
                    <span class="text-rose-700 block text-[11px] font-bold uppercase tracking-wider">Needs Revision</span>
                    <span class="text-2xl font-black text-rose-900 mt-1 block"><?= $rejectedCount ?></span>
                </div>
            </div>
        </div>

        <!-- Filter Options -->
        <div class="flex items-center space-x-2 border-b border-slate-200/60 pb-3">
            <a href="my_contributions.php?status=all" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $statusFilter === 'all' ? 'bg-slate-900 text-white shadow-xs' : 'text-slate-500 hover:bg-slate-200/60' ?>">
                All (<?= $totalCount ?>)
            </a>
            <a href="my_contributions.php?status=pending" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $statusFilter === 'pending' ? 'bg-amber-500 text-white shadow-xs' : 'text-slate-500 hover:bg-slate-200/60' ?>">
                Pending (<?= $pendingCount ?>)
            </a>
            <a href="my_contributions.php?status=approved" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $statusFilter === 'approved' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-500 hover:bg-slate-200/60' ?>">
                Approved (<?= $approvedCount ?>)
            </a>
            <a href="my_contributions.php?status=rejected" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $statusFilter === 'rejected' ? 'bg-rose-600 text-white shadow-xs' : 'text-slate-500 hover:bg-slate-200/60' ?>">
                Rejected (<?= $rejectedCount ?>)
            </a>
        </div>

        <!-- Contributions List -->
        <div class="space-y-4">
            <?php if (empty($contributions)): ?>
                <div class="bg-white rounded-3xl p-12 text-center border border-slate-200/60 space-y-3">
                    <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </div>
                    <h3 class="text-sm font-bold text-slate-800">No contributions found</h3>
                    <p class="text-xs text-slate-500 max-w-sm mx-auto">You haven't logged any observations matching this filter yet.</p>
                    <a href="add_observation.php" class="inline-block px-4 py-2 bg-[#1B6B65] text-white font-bold rounded-xl text-xs shadow-xs hover:bg-[#14524E] transition">
                        Submit your first observation
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($contributions as $c):
                    $obsStatus = strtolower(trim($c['status'] ?? 'pending'));
                ?>
                    <div class="bg-white rounded-2xl p-6 border border-slate-200/60 shadow-xs hover:shadow-md transition-all duration-200 space-y-3">
                        
                        <!-- Header Line -->
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center space-x-3">
                                <a href="student_profile.php?student_id=<?= (int)$c['student_id'] ?>" class="text-sm font-extrabold text-slate-900 hover:text-[#1B6B65] transition flex items-center gap-1.5">
                                    <span><?= htmlspecialchars($c['student_name']) ?></span>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-500">#STU-<?= (int)$c['student_id'] ?></span>
                                </a>
                                <span class="text-xs text-slate-400 font-medium">&bull; <?= htmlspecialchars($c['workshop_name'] ?? 'General Session') ?></span>
                            </div>

                            <div class="flex items-center space-x-2">
                                <!-- Type Badge -->
                                <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-md <?= strtolower($c['note_type']) === 'works' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' ?>">
                                    <?= strtolower($c['note_type']) === 'works' ? '💡 WHAT WORKS' : '⚠️ WHAT TO AVOID' ?>
                                </span>

                                <!-- Status Badge -->
                                <?php if ($obsStatus === 'approved'): ?>
                                    <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-600 border border-emerald-200">
                                        ✓ Approved
                                    </span>
                                <?php elseif ($obsStatus === 'rejected'): ?>
                                    <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-md bg-rose-50 text-rose-600 border border-rose-200">
                                        ✕ Rejected
                                    </span>
                                <?php else: ?>
                                    <span class="text-[10px] font-extrabold px-2.5 py-1 rounded-md bg-amber-50 text-amber-700 border border-amber-200">
                                        ⏳ Pending Review
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Observation Body -->
                        <p class="text-xs text-slate-700 leading-relaxed font-medium bg-slate-50/70 p-3.5 rounded-xl border border-slate-100">
                            "<?= nl2br(htmlspecialchars($c['content'])) ?>"
                        </p>

                        <!-- REJECTION FEEDBACK BOX (Aparece sempre que a observação esteja rejeitada) -->
                        <?php if ($obsStatus === 'rejected'): ?>
                            <div class="bg-rose-50 border border-rose-200 rounded-2xl p-4 space-y-3 mt-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-[10px] font-extrabold text-rose-700 bg-rose-100 px-2.5 py-1 rounded-lg border border-rose-200/60 uppercase tracking-wider">
                                        ❌ Action Required: Teacher Feedback
                                    </span>
                                    <span class="text-[11px] text-slate-400 font-medium">Please review and resubmit</span>
                                </div>
                                
                                <?php if (!empty($c['rejection_feedback'])): ?>
                                    <div class="bg-white p-3.5 rounded-xl border border-rose-100 space-y-1 shadow-2xs">
                                        <p class="text-[11px] font-extrabold text-rose-600 uppercase tracking-wider">Teacher's Comment:</p>
                                        <p class="text-xs text-slate-700 font-medium italic">"<?= htmlspecialchars($c['rejection_feedback']) ?>"</p>
                                    </div>
                                <?php endif; ?>

                                <div class="pt-1 flex justify-end items-center gap-2">
                                    <form method="POST" action="my_contributions.php" onsubmit="return confirm('Discard this rejected observation?');" class="inline">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(iskraCsrf()) ?>">
                                        <input type="hidden" name="discard_obs_id" value="<?= (int)$c['id'] ?>">
                                        <button type="submit" class="px-3.5 py-2 bg-white hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl text-xs font-bold transition shadow-2xs">
                                            Discard
                                        </button>
                                    </form>
                                    <a href="volunteer_edit_observation.php?obs_id=<?= (int)$c['id'] ?>" class="px-4 py-2 bg-[#1B6B65] hover:bg-[#14524E] text-white rounded-xl text-xs font-bold transition shadow-xs inline-flex items-center gap-1.5">
                                        <span>Edit &amp; Resubmit Observation</span>
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                    </a>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Footer Info -->
                        <div class="flex items-center justify-between text-[11px] text-slate-400 font-medium pt-1">
                            <span>Category: <strong class="text-slate-700 font-bold"><?= htmlspecialchars($c['category_tag']) ?></strong></span>
                            <span>Submitted on <?= date('M d, Y - H:i', strtotime($c['created_at'])) ?></span>
                        </div>

                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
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