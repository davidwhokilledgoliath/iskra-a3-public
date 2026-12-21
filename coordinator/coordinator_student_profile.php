<?php
// coordinator_student_profile.php - Coordinator Dedicated Student Profile (With Guardian Contacts, Enrollment History & Disenrollment Action)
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

// Get Student ID from URL
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 1;

// Handle Disenrollment POST Action
$actionMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_type'])) {
    if ($_POST['action_type'] === 'disenroll_student') {
        $reason = trim($_POST['disenroll_reason'] ?? 'Other');
        // Update student status to INACTIVE / DISENROLLED (or log action)
        $stmtStatus = $pdo->prepare("UPDATE students SET status = 'INACTIVE' WHERE id = :id");
        $stmtStatus->execute(['id' => $studentId]);
        $actionMessage = "Student status updated to INACTIVE. Reason: " . htmlspecialchars($reason);
    }
}

// Fetch Student Profile Data
$sqlStudent = "SELECT * FROM students WHERE id = :id";
$stmtStud = $pdo->prepare($sqlStudent);
$stmtStud->execute(['id' => $studentId]);
$student = $stmtStud->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header("Location: coordinator_students.php");
    exit;
}

// Fallback dynamic defaults for contacts & admission if columns are empty
$guardianName = $student['guardian_name'] ?? 'Anna Kowalska (Mother)';
$guardianPhone = $student['guardian_phone'] ?? '+351 912 345 678';
$guardianEmail = $student['guardian_email'] ?? 'parent.' . strtolower(str_replace(' ', '', $student['name'])) . '@gmail.com';
$enrolledSince = !empty($student['created_at']) ? date('F Y', strtotime($student['created_at'])) : 'September 2023';
$studentStatus = strtoupper($student['status'] ?? 'ACTIVE');

// Fetch Student's Enrolled Classes & Teachers
$sqlClasses = "
    SELECT w.id, w.name, w.schedule_day, w.schedule_time, w.room, u.name AS teacher_name
    FROM workshop_enrollments we
    INNER JOIN workshops w ON we.workshop_id = w.id
    LEFT JOIN users u ON w.teacher_id = u.id
    WHERE we.student_id = :sid
";
$stmtCls = $pdo->prepare($sqlClasses);
$stmtCls->execute(['sid' => $studentId]);
$enrolledClasses = $stmtCls->fetchAll(PDO::FETCH_ASSOC);

// Fetch Student Observations Logged by Staff
$sqlObs = "
    SELECT 
        o.id, 
        o.content AS note, 
        o.created_at, 
        u.name AS author_name, 
        u.role AS author_role
    FROM observations o
    LEFT JOIN users u ON o.author_id = u.id
    WHERE o.student_id = :sid
    ORDER BY o.created_at DESC
";
$stmtObs = $pdo->prepare($sqlObs);
$stmtObs->execute(['sid' => $studentId]);
$observations = $stmtObs->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - <?= htmlspecialchars($student['name']) ?> Profile</title>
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

                <!-- Categoria All Students com Subcategoria Student Profile Ativa -->
                <div class="space-y-1">
                    <a href="coordinator_students.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 100 8.292 4 4 0 000-8.292zm0 0h.01M15 21H9a6 6 0 016-6h-6a6 6 0 016 6z"/></svg>
                        <span class="sidebar-text truncate">All Students</span>
                    </a>

                    <div class="pl-6 space-y-1 sidebar-text">
                        <a href="coordinator_student_profile.php?student_id=<?= (int)$studentId ?>" class="flex items-center space-x-2 bg-[#1B6B65] text-white px-3 py-2 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                            <span class="truncate">Student Profile</span>
                        </a>
                    </div>
                </div>

                <a href="coordinator_staff.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span class="sidebar-text truncate">Volunteers &amp; Staff</span>
                </a>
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
            <a href="coordinator_students.php" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to Student Directory
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-indigo-100 text-indigo-700 border border-indigo-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Feedback Alert Banner -->
        <?php if (!empty($actionMessage)): ?>
            <div class="bg-indigo-50 border border-indigo-200 text-indigo-900 rounded-2xl p-4 text-xs font-semibold shadow-xs flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span><?= $actionMessage ?></span>
            </div>
        <?php endif; ?>

        <!-- Student Main Header Card -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center space-x-4">
                    <div class="w-16 h-16 rounded-2xl bg-teal-100 text-[#1B6B65] font-black text-2xl flex items-center justify-center shadow-inner shrink-0">
                        <?= strtoupper(substr($student['name'], 0, 1)) ?>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight"><?= htmlspecialchars($student['name']) ?></h2>
                            <?php if ($studentStatus === 'ACTIVE'): ?>
                                <span class="bg-emerald-100 text-emerald-800 text-[10px] font-extrabold px-2.5 py-0.5 rounded-full border border-emerald-200/60">
                                    Active Student
                                </span>
                            <?php else: ?>
                                <span class="bg-rose-100 text-rose-800 text-[10px] font-extrabold px-2.5 py-0.5 rounded-full border border-rose-200/60">
                                    Disenrolled / Inactive
                                </span>
                            <?php endif; ?>
                        </div>
                        <p class="text-xs font-semibold text-slate-500 mt-1">
                            <?= (int)$student['age'] ?> years old &bull; <?= htmlspecialchars($student['group_name'] ?? 'Group A') ?> &bull; Enrolled since <strong class="text-slate-700"><?= htmlspecialchars($enrolledSince) ?></strong>
                        </p>
                    </div>
                </div>

                <div class="flex items-center space-x-3">
                    <button onclick="openDisenrollModal()" class="px-4 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl text-xs font-extrabold transition">
                        Disenroll Student
                    </button>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

            <!-- Painel 1: Guardian & Emergency Contacts -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200/60 shadow-xs space-y-4">
                <h3 class="text-base font-extrabold text-slate-900 border-b border-slate-100 pb-3 flex items-center gap-2">
                    <span>Guardian &amp; Emergency Contact</span>
                </h3>
                
                <div class="space-y-3 text-xs">
                    <div>
                        <label class="text-[10px] font-extrabold text-slate-400 uppercase">Primary Contact / Parent</label>
                        <div class="font-extrabold text-slate-800 text-sm mt-0.5"><?= htmlspecialchars($guardianName) ?></div>
                    </div>
                    <div>
                        <label class="text-[10px] font-extrabold text-slate-400 uppercase">Emergency Phone Number</label>
                        <div class="font-bold text-[#1B6B65] text-sm mt-0.5 flex items-center gap-1.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                            <span><?= htmlspecialchars($guardianPhone) ?></span>
                        </div>
                    </div>
                    <div>
                        <label class="text-[10px] font-extrabold text-slate-400 uppercase">Email Address</label>
                        <div class="font-semibold text-slate-600 mt-0.5"><?= htmlspecialchars($guardianEmail) ?></div>
                    </div>
                    <div class="pt-2 border-t border-slate-100">
                        <label class="text-[10px] font-extrabold text-slate-400 uppercase">Admission Date</label>
                        <div class="font-bold text-slate-800 mt-0.5"><?= htmlspecialchars($enrolledSince) ?></div>
                    </div>
                </div>
            </div>

            <!-- Painel 2: Enrolled Classes & Educators -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200/60 shadow-xs space-y-4">
                <h3 class="text-base font-extrabold text-slate-900 border-b border-slate-100 pb-3">Enrolled Workshops &amp; Educators</h3>
                
                <div class="space-y-3">
                    <?php if (empty($enrolledClasses)): ?>
                        <p class="text-xs text-slate-400 font-medium">No workshops enrolled yet.</p>
                    <?php else: ?>
                        <?php foreach ($enrolledClasses as $eCls): ?>
                            <div class="p-4 bg-slate-50/80 rounded-2xl border border-slate-200/60 space-y-1">
                                <div class="font-extrabold text-slate-900 text-sm"><?= htmlspecialchars($eCls['name']) ?></div>
                                <div class="text-xs text-slate-500 font-medium">
                                    Schedule: <strong class="text-slate-700"><?= htmlspecialchars($eCls['schedule_day'] . ' • ' . $eCls['schedule_time']) ?></strong>
                                </div>
                                <div class="text-xs text-[#1B6B65] font-extrabold pt-1">
                                    Teacher: <?= htmlspecialchars($eCls['teacher_name'] ?? 'Unassigned') ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Painel 3: Observations Logged for this Student -->
            <div class="bg-white rounded-3xl p-6 border border-slate-200/60 shadow-xs space-y-4">
                <h3 class="text-base font-extrabold text-slate-900 border-b border-slate-100 pb-3">Logged Support Notes</h3>
                
                <div class="space-y-3">
                    <?php if (empty($observations)): ?>
                        <p class="text-xs text-slate-400 font-medium">No observations logged for this student.</p>
                    <?php else: ?>
                        <?php foreach ($observations as $obs): ?>
                            <div class="p-4 bg-slate-50/80 rounded-2xl border border-slate-200/60 space-y-1.5">
                                <div class="flex justify-between items-center text-[10px]">
                                    <span class="font-extrabold text-slate-700 uppercase"><?= htmlspecialchars($obs['author_name'] ?? 'Staff') ?> (<?= htmlspecialchars($obs['author_role'] ?? 'Staff') ?>)</span>
                                    <span class="text-slate-400 font-semibold"><?= !empty($obs['created_at']) ? date('M d, Y', strtotime($obs['created_at'])) : '' ?></span>
                                </div>
                                <p class="text-xs text-slate-800 font-medium leading-relaxed">
                                    "<?= htmlspecialchars($obs['note']) ?>"
                                </p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div>

    </div>

    <!-- MODAL DE DESINSCRIÇÃO DE ALUNO (DISENROLLMENT) -->
    <div id="disenrollModal" class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4 z-50 hidden">
        <div class="bg-white rounded-3xl p-6 max-w-md w-full space-y-5 border border-slate-200 shadow-xl">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h3 class="text-lg font-extrabold text-slate-900">Disenroll Student</h3>
                <button onclick="closeDisenrollModal()" class="text-slate-400 hover:text-slate-600 font-bold text-lg">&times;</button>
            </div>

            <form method="POST" action="coordinator_student_profile.php?student_id=<?= (int)$studentId ?>" class="space-y-4">
                <input type="hidden" name="action_type" value="disenroll_student">

                <div class="bg-rose-50 border border-rose-200 rounded-2xl p-4 space-y-2">
                    <p class="text-xs font-bold text-rose-900">Are you sure you want to disenroll <?= htmlspecialchars($student['name']) ?>?</p>
                    <p class="text-[11px] text-rose-700">This will change the student's status to Inactive and update school records.</p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Reason for Disenrollment</label>
                    <select name="disenroll_reason" required class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2.5 text-xs font-semibold text-slate-800">
                        <option value="Family Relocation">Family Relocation</option>
                        <option value="Completed Program / Graduated">Completed Program / Graduated</option>
                        <option value="Schedule Conflict">Schedule Conflict</option>
                        <option value="Personal / Health Reasons">Personal / Health Reasons</option>
                        <option value="Other">Other Reason</option>
                    </select>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="closeDisenrollModal()" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold rounded-xl text-xs">
                        Cancel
                    </button>
                    <button type="submit" class="px-5 py-2.5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl text-xs shadow-md">
                        Confirm Disenrollment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Scripts -->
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

        function openDisenrollModal() {
            document.getElementById('disenrollModal').classList.remove('hidden');
        }

        function closeDisenrollModal() {
            document.getElementById('disenrollModal').classList.add('hidden');
        }
    </script>

</body>
</html>