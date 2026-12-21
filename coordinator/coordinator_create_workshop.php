<?php
// coordinator_create_workshop.php - Create New Class/Workshop Form
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'COORDINATOR');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

function isCookingWorkshop(string $workshopName, string $room = ''): bool {
    $haystack = mb_strtolower(trim($workshopName . ' ' . $room));
    $keywords = ['cook', 'culin', 'kitchen', 'cozinha', 'bak', 'gastronom', 'nutrition', 'nutri'];
    foreach ($keywords as $kw) {
        if (str_contains($haystack, $kw)) {
            return true;
        }
    }
    return false;
}

function generateTemporaryActivityCode(PDO $pdo, string $prefix = 'COK-', int $length = 6): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $maxIndex = strlen($alphabet) - 1;

    do {
        $suffix = '';
        for ($i = 0; $i < $length; $i++) {
            $suffix .= $alphabet[random_int(0, $maxIndex)];
        }
        $code = $prefix . $suffix;

        $stmt = $pdo->prepare("SELECT 1 FROM workshops WHERE activity_code = :code LIMIT 1");
        $stmt->execute(['code' => $code]);
    } while ($stmt->fetchColumn() !== false);

    return $code;
}

// Get current coordinator user (fallback to ID 3 or COORDINATOR role)
$currentUserId = $_SESSION['user_id'] ?? 0;

$stmtUser = $pdo->prepare("SELECT id, name, role FROM users WHERE id = :id");
$stmtUser->execute(['id' => $currentUserId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

$userName = $user['name'] ?? $_SESSION['user_name'] ?? 'Claudia';
$userRole = strtoupper($user['role'] ?? $_SESSION['user_role'] ?? 'COORDINATOR');

$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// 1. Fetch Teachers list for the dropdown
$stmtTeachers = $pdo->query("SELECT id, name FROM users WHERE role = 'TEACHER' ORDER BY name ASC");
$teachers = $stmtTeachers->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch all Students for checkboxes/multiselect
$stmtStudents = $pdo->query("SELECT id, name, group_name FROM students ORDER BY name ASC");
$allStudents = $stmtStudents->fetchAll(PDO::FETCH_ASSOC);

// 3. Fetch all Volunteers for checkboxes/multiselect
$stmtVolunteers = $pdo->query("SELECT id, name FROM users WHERE role = 'VOLUNTEER' ORDER BY name ASC");
$allVolunteers = $stmtVolunteers->fetchAll(PDO::FETCH_ASSOC);

$errorMessage = '';
$successMessage = '';

// --- PROCESS FORM SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !iskraCheckCsrf()) { http_response_code(403); exit('Invalid form token'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $workshopName = trim($_POST['workshop_name'] ?? '');
    $room = trim($_POST['room'] ?? '');
    $scheduleDay = trim($_POST['schedule_day'] ?? 'Mondays');
    $scheduleTime = trim($_POST['schedule_time'] ?? '10:00');
    $teacherId = (int)($_POST['teacher_id'] ?? 0);
    $selectedStudents = $_POST['students'] ?? [];
    $selectedVolunteers = $_POST['volunteers'] ?? [];

    if (empty($workshopName) || empty($room) || $teacherId <= 0) {
        $errorMessage = 'Please fill in all required fields (Workshop Name, Room, and Teacher).';
    } else {
        try {
            $pdo->beginTransaction();

            $isCooking = isCookingWorkshop($workshopName, $room);
            $activityCode = $isCooking ? generateTemporaryActivityCode($pdo) : null;
            $codeExpiresAt = $isCooking ? date('Y-m-d H:i:s', strtotime('+7 days')) : null;

            // Insert new workshop (generates temporary NutriFlow code only for cooking workshops)
            $stmtInsertW = $pdo->prepare("
                INSERT INTO workshops (name, room, schedule_day, schedule_time, teacher_id, activity_code, code_expires_at)
                VALUES (:name, :room, :schedule_day, :schedule_time, :teacher_id, :activity_code, :code_expires_at)
                RETURNING id
            ");
            $stmtInsertW->execute([
                'name' => $workshopName,
                'room' => $room,
                'schedule_day' => $scheduleDay,
                'schedule_time' => $scheduleTime,
                'teacher_id' => $teacherId,
                'activity_code' => $activityCode,
                'code_expires_at' => $codeExpiresAt,
            ]);
            $newWorkshopId = $stmtInsertW->fetchColumn();

            // Insert student enrollments
            if (!empty($selectedStudents)) {
                $stmtInsertEnroll = $pdo->prepare("INSERT INTO workshop_enrollments (workshop_id, student_id) VALUES (:wid, :sid)");
                foreach ($selectedStudents as $stdId) {
                    $stmtInsertEnroll->execute(['wid' => $newWorkshopId, 'sid' => (int)$stdId]);
                }
            }

            // Insert volunteer assignments
            if (!empty($selectedVolunteers)) {
                $stmtInsertVol = $pdo->prepare("INSERT INTO workshop_volunteers (workshop_id, volunteer_id) VALUES (:wid, :vid)");
                foreach ($selectedVolunteers as $volId) {
                    $stmtInsertVol->execute(['wid' => $newWorkshopId, 'vid' => (int)$volId]);
                }
            }

            $pdo->commit();
            header("Location: coordinator_workshops.php?msg=created");
            exit;

        } catch (Exception $e) {
            $pdo->rollBack();
            $errorMessage = 'Error creating workshop: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Add Class / Workshop</title>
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
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                    <span class="sidebar-text truncate">Overview</span>
                </a>
                <a href="coordinator_students.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 100 8.292 4 4 0 000-8.292zm0 0h.01M15 21H9a6 6 0 016-6h-6a6 6 0 016 6z"/></svg>
                    <span class="sidebar-text truncate">All Students</span>
                </a>
                <a href="coordinator_staff.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span class="sidebar-text truncate">Volunteers &amp; Staff</span>
                </a>

                <div class="space-y-1">
                    <a href="coordinator_workshops.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                        <span class="sidebar-text truncate">Workshops &amp; Classes</span>
                    </a>

                    <div class="pl-6 space-y-1 sidebar-text">
                        <a href="coordinator_create_workshop.php" class="flex items-center space-x-2 bg-[#1B6B65] text-white px-3 py-2 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                            <span class="truncate">Add Class</span>
                        </a>
                    </div>
                </div>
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

        <div class="flex justify-between items-center">
            <a href="coordinator_workshops.php" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to Workshops Management
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-indigo-100 text-indigo-700 border border-indigo-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 max-w-4xl mx-auto space-y-6">
            <div>
                <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Add New Class / Workshop</h2>
                <p class="text-xs font-medium text-slate-500 mt-1">Configure schedule details, assign the lead teacher, and enroll students and volunteers.</p>
            </div>

            <?php if (!empty($errorMessage)): ?>
                <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs font-semibold">
                    <?= htmlspecialchars($errorMessage) ?>
                </div>
            <?php endif; ?>

            <form action="coordinator_create_workshop.php" method="POST" class="space-y-6"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(iskraCsrf(), ENT_QUOTES) ?>">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Workshop Name *</label>
                        <input type="text" name="workshop_name" required placeholder="e.g. Pottery &amp; Ceramics" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition-all">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Room / Location *</label>
                        <input type="text" name="room" required placeholder="e.g. Studio 3B" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition-all">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Schedule Day *</label>
                        <select name="schedule_day" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20">
                            <option value="Mondays">Mondays</option>
                            <option value="Tuesdays">Tuesdays</option>
                            <option value="Wednesdays">Wednesdays</option>
                            <option value="Thursdays">Thursdays</option>
                            <option value="Fridays">Fridays</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Schedule Time *</label>
                        <input type="text" name="schedule_time" required placeholder="e.g. 14:00 - 16:00" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Lead Teacher *</label>
                        <select name="teacher_id" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20">
                            <option value="">Select teacher...</option>
                            <?php foreach ($teachers as $t): ?>
                                <option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700">Assign Volunteers</label>
                    <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 max-h-40 overflow-y-auto grid grid-cols-1 md:grid-cols-2 gap-2">
                        <?php foreach ($allVolunteers as $vol): ?>
                            <label class="flex items-center space-x-2 text-xs font-medium text-slate-700 cursor-pointer">
                                <input type="checkbox" name="volunteers[]" value="<?= (int)$vol['id'] ?>" class="rounded border-slate-300 text-[#1B6B65] focus:ring-[#1B6B65]">
                                <span><?= htmlspecialchars($vol['name']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700">Enroll Students</label>
                    <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 max-h-48 overflow-y-auto grid grid-cols-1 md:grid-cols-2 gap-2">
                        <?php foreach ($allStudents as $std): ?>
                            <label class="flex items-center space-x-2 text-xs font-medium text-slate-700 cursor-pointer">
                                <input type="checkbox" name="students[]" value="<?= (int)$std['id'] ?>" class="rounded border-slate-300 text-[#1B6B65] focus:ring-[#1B6B65]">
                                <span><?= htmlspecialchars($std['name']) ?> <span class="text-slate-400">(<?= htmlspecialchars($std['group_name'] ?? 'Group A') ?>)</span></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-slate-100">
                    <a href="coordinator_workshops.php" class="px-5 py-3 border border-slate-200 text-slate-600 rounded-2xl text-xs font-bold hover:bg-slate-50 transition">Cancel</a>
                    <button type="submit" class="px-6 py-3 bg-[#1B6B65] text-white rounded-2xl text-xs font-bold hover:bg-[#14524E] transition shadow-md shadow-[#1B6B65]/20">Create Class</button>
                </div>

            </form>
        </div>

    </div>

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
