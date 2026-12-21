<?php
// add_observation.php - Add Pedagogical Observation Form (PostgreSQL Integration)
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

// Contar quantas observações rejeitadas com feedback este voluntário tem por rever (para o menu global)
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

// Parâmetros recebidos por URL
$preSelectedStudentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$preSelectedClassId = isset($_GET['workshop_id']) ? (int)$_GET['workshop_id'] : (isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0);

$successMessage = false;
$errorMessage = '';

// --- HANDLE FORM SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !iskraCheckCsrf()) { http_response_code(403); exit('Invalid form token'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $workshopId = (int)($_POST['workshop_id'] ?? 0);
    $studentId = (int)($_POST['student_id'] ?? 0);
    $targetColumn = $_POST['target_column'] ?? 'what_works';
    $categoryTag = trim($_POST['category_tag'] ?? 'General');
    $content = trim($_POST['content'] ?? '');

    $allowed = $pdo->prepare('SELECT 1 FROM workshop_volunteers v JOIN workshop_enrollments e ON e.workshop_id=v.workshop_id WHERE v.volunteer_id=:volunteer AND v.workshop_id=:workshop AND e.student_id=:student');
    $allowed->execute(['volunteer'=>$userId,'workshop'=>$workshopId,'student'=>$studentId]);
    if (!$allowed->fetchColumn()) { http_response_code(403); exit('Class or student unavailable'); }
    $noteType = ($targetColumn === 'what_to_avoid') ? 'avoid' : 'works';

    if ($workshopId > 0 && $studentId > 0 && !empty($content)) {
        try {
            $stmtInsert = $pdo->prepare("
                INSERT INTO observations (student_id, author_id, workshop_id, note_type, category_tag, content, status)
                VALUES (:student_id, :author_id, :workshop_id, :note_type, :category_tag, :content, 'pending')
            ");
            $stmtInsert->execute([
                'student_id'   => $studentId,
                'author_id'    => $userId,
                'workshop_id'  => $workshopId,
                'note_type'    => $noteType,
                'category_tag' => !empty($categoryTag) ? $categoryTag : 'General',
                'content'      => $content
            ]);

            $successMessage = true;
        } catch (PDOException $e) {
            $errorMessage = "Could not save the observation.";
        }
    } else {
        $errorMessage = "Please fill in all required fields (Class, Student and Content).";
    }
}

// --- FETCH DATA FOR DROPDOWNS ---

// 1. Fetch Workshops assigned to this volunteer (filtered by selected student if applicable)
if ($preSelectedStudentId > 0) {
    $stmtWorkshops = $pdo->prepare("
        SELECT DISTINCT w.id, w.name, w.schedule_day, w.schedule_time, w.room
        FROM workshops w
        INNER JOIN workshop_volunteers wv ON w.id = wv.workshop_id
        INNER JOIN workshop_enrollments we ON w.id = we.workshop_id
        WHERE wv.volunteer_id = :volunteer_id
          AND we.student_id = :student_id
        ORDER BY w.name ASC
    ");
    $stmtWorkshops->execute([
        'volunteer_id' => $userId,
        'student_id'   => $preSelectedStudentId
    ]);
    $myWorkshops = $stmtWorkshops->fetchAll(PDO::FETCH_ASSOC);

    if (empty($myWorkshops)) {
        $stmtAllWorkshops = $pdo->prepare("
            SELECT DISTINCT w.id, w.name, w.schedule_day, w.schedule_time, w.room
            FROM workshops w
            INNER JOIN workshop_enrollments we ON w.id = we.workshop_id
            WHERE we.student_id = :student_id
            ORDER BY w.name ASC
        ");
        $stmtAllWorkshops->execute(['student_id' => $preSelectedStudentId]);
        $myWorkshops = $stmtAllWorkshops->fetchAll(PDO::FETCH_ASSOC);
    }
} else {
    $stmtWorkshops = $pdo->prepare("
        SELECT w.id, w.name, w.schedule_day, w.schedule_time, w.room
        FROM workshops w
        INNER JOIN workshop_volunteers wv ON w.id = wv.workshop_id
        WHERE wv.volunteer_id = :volunteer_id
        ORDER BY w.name ASC
    ");
    $stmtWorkshops->execute(['volunteer_id' => $userId]);
    $myWorkshops = $stmtWorkshops->fetchAll(PDO::FETCH_ASSOC);

    if (empty($myWorkshops)) {
        $stmtAllWorkshops = $pdo->query("SELECT id, name, schedule_day, schedule_time, room FROM workshops ORDER BY name ASC");
        $myWorkshops = $stmtAllWorkshops->fetchAll(PDO::FETCH_ASSOC);
    }
}

// 2. Fetch Students (Dinamico com base na seleção do Workshop)
$myStudents = [];
if ($preSelectedClassId > 0) {
    $stmtStudents = $pdo->prepare("
        SELECT DISTINCT s.id, s.name, s.group_name
        FROM students s
        INNER JOIN workshop_enrollments we ON s.id = we.student_id
        WHERE we.workshop_id = :workshop_id
        ORDER BY s.name ASC
    ");
    $stmtStudents->execute(['workshop_id' => $preSelectedClassId]);
    $myStudents = $stmtStudents->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmtStudents = $pdo->prepare("
        SELECT DISTINCT s.id, s.name, s.group_name
        FROM students s
        INNER JOIN workshop_enrollments we ON s.id = we.student_id
        INNER JOIN workshop_volunteers wv ON we.workshop_id = wv.workshop_id
        WHERE wv.volunteer_id = :volunteer_id
        ORDER BY s.name ASC
    ");
    $stmtStudents->execute(['volunteer_id' => $userId]);
    $myStudents = $stmtStudents->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Add Observation</title>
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
                <a href="add_observation.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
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

        <!-- Success Alert -->
        <?php if ($successMessage): ?>
            <div class="bg-emerald-50/90 border border-emerald-200 text-emerald-800 rounded-2xl p-4 flex justify-between items-center text-xs font-semibold shadow-xs">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>Observation saved successfully to the database! Pending teacher review.</span>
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

        <!-- Form Card -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 max-w-3xl space-y-6">

            <div>
                <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Add New Observation</h2>
                <p class="text-xs font-medium text-slate-500 mt-1">Submit a practical note to support the student's learning experience.</p>
            </div>

            <form action="add_observation.php<?= $preSelectedClassId > 0 ? '?workshop_id=' . $preSelectedClassId : '' ?>" method="POST" class="space-y-6">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(iskraCsrf()) ?>">

                <!-- 1. Context (Class & Student) -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    
                    <!-- Select Class -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Select Class</label>
                        <select name="workshop_id" id="workshopSelect" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition-all">
                            <option value="">-- Choose Workshop --</option>
                            <?php foreach ($myWorkshops as $w): ?>
                                <option value="<?= (int)$w['id'] ?>" <?= ($preSelectedClassId === (int)$w['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($w['name']) ?> (<?= htmlspecialchars($w['schedule_day'] . ' ' . $w['schedule_time']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Select Student -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Select Student</label>
                        <select name="student_id" id="studentSelect" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition-all">
                            <option value="">-- Choose Student --</option>
                            <?php foreach ($myStudents as $s): ?>
                                <option value="<?= (int)$s['id'] ?>" <?= ($preSelectedStudentId === (int)$s['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['name']) ?> (<?= htmlspecialchars($s['group_name'] ?? 'Group A') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                </div>

                <!-- 2. Target Profile Column -->
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Target Profile Column</label>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">

                        <label class="border border-slate-200/80 rounded-2xl p-4 flex items-start space-x-3 cursor-pointer hover:border-emerald-400 hover:bg-emerald-50/40 transition bg-slate-50/50 group">
                            <input type="radio" name="target_column" value="what_works" checked class="mt-0.5 text-[#1B6B65] focus:ring-[#1B6B65]">
                            <div>
                                <span class="text-xs font-bold text-slate-900 block flex items-center gap-1">💡 What works</span>
                                <span class="text-[11px] text-slate-500 font-medium leading-tight block mt-0.5">Strategies that help the student succeed.</span>
                            </div>
                        </label>

                        <label class="border border-slate-200/80 rounded-2xl p-4 flex items-start space-x-3 cursor-pointer hover:border-amber-400 hover:bg-amber-50/40 transition bg-slate-50/50 group">
                            <input type="radio" name="target_column" value="what_to_avoid" class="mt-0.5 text-[#1B6B65] focus:ring-[#1B6B65]">
                            <div>
                                <span class="text-xs font-bold text-slate-900 block flex items-center gap-1">⚠️ What to avoid</span>
                                <span class="text-[11px] text-slate-500 font-medium leading-tight block mt-0.5">Known triggers or stressful conditions.</span>
                            </div>
                        </label>

                        <label class="border border-slate-200/80 rounded-2xl p-4 flex items-start space-x-3 cursor-pointer hover:border-sky-400 hover:bg-sky-50/40 transition bg-slate-50/50 group">
                            <input type="radio" name="target_column" value="how_to_communicate" class="mt-0.5 text-[#1B6B65] focus:ring-[#1B6B65]">
                            <div>
                                <span class="text-xs font-bold text-slate-900 block flex items-center gap-1">💬 How to communicate</span>
                                <span class="text-[11px] text-slate-500 font-medium leading-tight block mt-0.5">Best practices for instructions &amp; rapport.</span>
                            </div>
                        </label>

                    </div>
                </div>

                <!-- 3. Tag / Theme -->
                <div class="space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Tag / Theme <span class="text-slate-400 font-normal lowercase">(optional)</span></label>
                    <select name="category_tag" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition-all">
                        <option value="General">-- General / No specific theme --</option>
                        <option value="Sensory">🎧 Sensory (Noises, Lights, Touch)</option>
                        <option value="Pacing">⏱️ Pacing &amp; Time Warnings</option>
                        <option value="Social">🤝 Social &amp; Peer Group</option>
                        <option value="Communication">🗣️ Communication &amp; Visual Cards</option>
                        <option value="Motor Skills">🎨 Motor Skills &amp; Prep</option>
                    </select>
                </div>

                <!-- 4. Practical Tip / Note Content -->
                <div class="space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Practical Tip / Note</label>
                    <textarea name="content" rows="3" required placeholder="Write a clear, practical tip (e.g., 'Give a 2-minute verbal warning before using the blender')." class="w-full bg-slate-50 border border-slate-200 rounded-2xl p-4 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition-all resize-none"></textarea>
                </div>

                <!-- Submit Buttons -->
                <div class="pt-2 flex justify-end items-center gap-3">
                    <a href="volunteer_week.php" class="px-5 py-3 rounded-2xl border border-slate-200 text-slate-500 font-bold text-xs hover:bg-slate-50 transition">Cancel</a>
                    <button type="submit" class="px-6 py-3 bg-[#1B6B65] hover:bg-[#14524E] text-white font-bold rounded-2xl text-xs transition-all duration-200 shadow-md shadow-[#1B6B65]/20 hover:-translate-y-0.5">
                        Submit Observation &rarr;
                    </button>
                </div>

            </form>
        </div>

    </div>

    <!-- JavaScript for Collapsible Sidebar & Dynamic Class Student Filter -->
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

        document.getElementById('workshopSelect').addEventListener('change', function() {
            const workshopId = this.value;
            const studentId = document.getElementById('studentSelect').value;
            const params = new URLSearchParams();

            if (workshopId) params.set('workshop_id', workshopId);
            if (studentId) params.set('student_id', studentId);

            const query = params.toString();
            window.location.href = 'add_observation.php' + (query ? '?' + query : '');
        });

        document.getElementById('studentSelect').addEventListener('change', function() {
            const studentId = this.value;
            const workshopId = document.getElementById('workshopSelect').value;
            const params = new URLSearchParams();

            if (workshopId) params.set('workshop_id', workshopId);
            if (studentId) params.set('student_id', studentId);

            const query = params.toString();
            window.location.href = 'add_observation.php' + (query ? '?' + query : '');
        });
    </script>

</body>
</html>