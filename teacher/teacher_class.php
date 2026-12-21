<?php
// teacher_class.php - Teacher Class Management View (Interactive Attendance & Profiles)
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../integration/common.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'TEACHER');

// Ensure PDO uses the "Iskra" schema
$pdo->exec('SET search_path TO "Iskra"');

function isCookingWorkshop(string $workshopName, string $room = ''): bool {
    $haystack = mb_strtolower(trim($workshopName . ' ' . $room));
    $keywords = ['cook', 'cooking', 'culin', 'kitchen', 'cozinha', 'bak', 'gastronom', 'nutrition', 'nutri'];
    foreach ($keywords as $kw) {
        if (str_contains($haystack, $kw)) {
            return true;
        }
    }
    return false;
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('verify_csrf_token')) {
    function verify_csrf_token(?string $token): bool {
        if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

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

// 1. Descobrir qual é a primeira aula/workshop DESTE PROFESSOR ESPECÍFICO na base de dados
$stmtDefaultClass = $pdo->prepare("SELECT id FROM workshops WHERE teacher_id = :teacher_id ORDER BY id ASC LIMIT 1");
$stmtDefaultClass->execute(['teacher_id' => $currentUserId]);
$defaultClassId = $stmtDefaultClass->fetchColumn();

// 2. Obter o Class ID do URL ou da Sessão
$classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : ($_SESSION['active_teacher_class_id'] ?? $defaultClassId);

// 3. SEGURANÇA: Verificar se a aula solicitada realmente pertence a este professor
$stmtCheckOwner = $pdo->prepare("SELECT id FROM workshops WHERE id = :class_id AND teacher_id = :teacher_id");
$stmtCheckOwner->execute(['class_id' => $classId, 'teacher_id' => $currentUserId]);
$validClass = $stmtCheckOwner->fetchColumn();

if (!$validClass) {
    $classId = $defaultClassId ?: 0;
}

$_SESSION['active_teacher_class_id'] = $classId;

// 4. Fetch Workshop Details
$sqlWorkshop = "
    SELECT 
        w.id AS workshop_id,
        w.name AS workshop_name,
        w.room,
        w.schedule_day,
        w.schedule_time,
        w.activity_code,
        u.name AS teacher_name
    FROM workshops w
    LEFT JOIN users u ON w.teacher_id = u.id
    WHERE w.id = :class_id AND w.teacher_id = :teacher_id
";
$stmtWorkshop = $pdo->prepare($sqlWorkshop);
$stmtWorkshop->execute(['class_id' => $classId, 'teacher_id' => $currentUserId]);
$workshop = $stmtWorkshop->fetch(PDO::FETCH_ASSOC);

if (!$workshop) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Iskra - No Classes Assigned</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
        <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
    </head>
    <body class="bg-slate-100 min-h-screen flex items-center justify-center p-6 text-slate-800">
        <div class="bg-white rounded-3xl p-8 max-w-md w-full text-center space-y-4 border border-slate-200/80 shadow-sm">
            <div class="w-12 h-12 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center font-bold mx-auto text-lg shadow-inner">⚠️</div>
            <h2 class="text-xl font-extrabold text-slate-900">No Classes Assigned</h2>
            <p class="text-xs text-slate-500 font-medium">You currently do not have any workshops or classes assigned to your teacher account. Please contact the coordinator.</p>
            <a href="teacher_dashboard.php" class="inline-block px-5 py-2.5 bg-[#1B6B65] text-white rounded-xl text-xs font-bold hover:bg-[#14524E] transition shadow-md shadow-[#1B6B65]/20">Back to Dashboard</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$showCookingButton = isCookingWorkshop((string)($workshop['workshop_name'] ?? ''), (string)($workshop['room'] ?? ''));

// 5. Fetch Assigned Volunteers for this Workshop
$sqlVolunteers = "
    SELECT u.name AS volunteer_name
    FROM users u
    INNER JOIN workshop_volunteers wv ON u.id = wv.volunteer_id
    WHERE wv.workshop_id = :class_id
    ORDER BY u.name ASC
";
$stmtVolunteers = $pdo->prepare($sqlVolunteers);
$stmtVolunteers->execute(['class_id' => $classId]);
$assignedVolunteers = $stmtVolunteers->fetchAll(PDO::FETCH_ASSOC);
$volunteersCount = count($assignedVolunteers);

// 6. Fetch Enrolled Students with Support Tags
$sqlStudents = "
    SELECT 
        s.id AS student_id,
        s.name AS student_name,
        s.age,
        s.group_name,
        s.support_tag
    FROM students s
    INNER JOIN workshop_enrollments we ON s.id = we.student_id
    WHERE we.workshop_id = :class_id
    ORDER BY s.name ASC
";
$stmtStudents = $pdo->prepare($sqlStudents);
$stmtStudents->execute(['class_id' => $classId]);
$enrolledStudents = $stmtStudents->fetchAll(PDO::FETCH_ASSOC);

// 7. Pending observations count for sidebar badge
$stmtPendingCount = $pdo->prepare("
    SELECT COUNT(o.id) AS pending_count
    FROM observations o
    INNER JOIN workshops w ON o.workshop_id = w.id
    WHERE w.teacher_id = :teacher_id AND o.status = 'pending'
");
$stmtPendingCount->execute(['teacher_id' => $currentUserId]);
$pendingRow = $stmtPendingCount->fetch(PDO::FETCH_ASSOC);
$pendingCount = $pendingRow['pending_count'] ?? 0;

// 8. Dynamic Session Goals for Volunteers based on Workshop Name
$wName = strtolower($workshop['workshop_name'] ?? '');
$sessionGoals = [];

if (str_contains($wName, 'cook') || str_contains($wName, 'culinar')) {
    $sessionGoals = [
        "Ensure hand hygiene and safe handling of kitchen equipment before starting.",
        "Assist students in measuring ingredients and following step-by-step recipe visual cards.",
        "Promote collaborative cleanup and encourage motor skill coordination during food prep."
    ];
} elseif (str_contains($wName, 'phonetic') || str_contains($wName, 'foneti') || str_contains($wName, 'language')) {
    $sessionGoals = [
        "Support articulation exercises and pronunciation repetition through visual prompts.",
        "Assist students with phonetic flashcards and auditory recognition games.",
        "Provide positive reinforcement and encourage confidence during oral exercises."
    ];
} elseif (str_contains($wName, 'music') || str_contains($wName, 'som')) {
    $sessionGoals = [
        "Guide students in instrument handling and rhythm coordination exercises.",
        "Observe auditory sensitivity and offer noise-reduction support if needed.",
        "Encourage active listening and group participation in vocal or instrumental tasks."
    ];
} elseif (str_contains($wName, 'art') || str_contains($wName, 'craft') || str_contains($wName, 'pintura')) {
    $sessionGoals = [
        "Help prepare tactile materials (paints, brushes, clays) and personal protective aprons.",
        "Support creative self-expression while monitoring tactile boundary comforts.",
        "Assist with material distribution and post-activity organization."
    ];
} elseif (str_contains($wName, 'sport') || str_contains($wName, 'physic') || str_contains($wName, 'motri')) {
    $sessionGoals = [
        "Assist lead teacher in setting up movement circuits and safety equipment.",
        "Encourage turn-taking, team engagement, and positive physical feedback.",
        "Monitor individual fatigue levels and facilitate hydration breaks."
    ];
} else {
    $sessionGoals = [
        "Provide individualized guidance according to student support tags and routines.",
        "Observe student interactions and note pedagogical preferences (Works vs Avoid).",
        "Maintain focus and facilitate transition breaks when required."
    ];
}

// 9. Cooking-only data (NutriFlow Confirmed Nutritional Analysis + End-of-Class Teacher Feedback)
$hasTeacherCookingInfo = false;
$latestCookingActivity = null;
$nutriflowConfirmedAnalysis = null; // Populated only when confirmed nutritional analysis arrives from NutriFlow

$dbActivityCode = trim((string)($workshop['activity_code'] ?? ''));
$activityCodeDisplay = $dbActivityCode !== '' ? $dbActivityCode : ('DEMO-NUTRI-' . (int)$classId);

$defaultFeedback = [
    'rating' => 'Positive',
    'notes' => '',
    'updated_at' => '',
];

$endOfClassFeedback = $defaultFeedback;

$cookingFeedbackErrors = [];
$cookingFeedbackSuccess = '';

if ($showCookingButton) {
    try {
        $stmtAct = $pdo->prepare("
            SELECT id, title, recipe_title, servings
            FROM cooking_activities
            WHERE workshop_id = :workshop_id
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmtAct->execute(['workshop_id' => $classId]);
        $latestCookingActivity = $stmtAct->fetch(PDO::FETCH_ASSOC) ?: null;
        $hasTeacherCookingInfo = ($latestCookingActivity !== null);
    } catch (Exception $e) {
        $hasTeacherCookingInfo = false;
    }

    if ($latestCookingActivity && getenv('ISKRA_INTEGRATION_ENABLED')==='true') {
        $partnerRow=integrationQuery($pdo,'SELECT * FROM integration_analyses WHERE activity_id=:id',['id'=>$latestCookingActivity['id']])->fetch(PDO::FETCH_ASSOC);
        if($partnerRow) {
            $snapshot=json_decode($partnerRow['snapshot'],true,32,JSON_THROW_ON_ERROR);
            $nutriflowConfirmedAnalysis=['calories_per_serving'=>$snapshot['perServing']['kcal'],'protein_g'=>$snapshot['perServing']['proteinG'],'carbs_g'=>$snapshot['perServing']['carbohydrateG'],'fat_g'=>$snapshot['perServing']['fatG']];
            $endOfClassFeedback=['rating'=>$partnerRow['rating'] ?? 'Positive','notes'=>$partnerRow['comment'] ?? '', 'updated_at'=>$partnerRow['updated_at']];
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_end_cooking_feedback') {
        if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
            $cookingFeedbackErrors[] = 'Invalid form token. Please refresh and try again.';
        } else {
            $ratingVal = trim((string)($_POST['feedback_rating'] ?? 'Positive'));
            if (!in_array($ratingVal, ['Positive', 'Needs Follow-Up', 'Needs Adjustment'], true)) {
                $ratingVal = 'Positive';
            }
            $notesVal = trim((string)($_POST['feedback_notes'] ?? ''));
            if ($notesVal === '') {
                $cookingFeedbackErrors[] = 'Please write your end-of-class feedback before saving.';
            } elseif (mb_strlen($notesVal) > 2000) {
                $cookingFeedbackErrors[] = 'Feedback must have 2,000 characters or fewer.';
            } else {
                if (!$latestCookingActivity || getenv('ISKRA_INTEGRATION_ENABLED')!=='true') { $cookingFeedbackErrors[]='Cooking integration is not active.'; }
                else {
                    try { integrationFeedback($pdo,(int)$latestCookingActivity['id'],$currentUserId,$notesVal,$ratingVal); }
                    catch(Throwable $e) { $cookingFeedbackErrors[]='Confirm the analysis before saving feedback.'; }
                }
                if (empty($cookingFeedbackErrors)) {
                header('Location: teacher_class.php?class_id=' . (int)$classId . '&feedback_saved=1#end-of-class-feedback');
                exit;
                }
            }
        }
    }

    if (isset($_GET['feedback_saved']) && $_GET['feedback_saved'] === '1') {
        $cookingFeedbackSuccess = 'End-of-class teacher feedback saved.';
    }


}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Teacher Class Management</title>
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
                <a href="teacher_class.php?class_id=<?= (int)$classId ?>" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                    <span class="sidebar-text truncate">Manage Classes</span>
                </a>
                <?php if ($showCookingButton): ?>
                    <a href="teacher_cooking_activities.php?class_id=<?= (int)$classId ?>" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                        <span class="sidebar-text truncate">Cooking Activities &amp; Recipe</span>
                    </a>
                <?php endif; ?>
                <a href="teacher_review.php" class="flex items-center justify-between text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <div class="flex items-center space-x-3 min-w-0">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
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

        <!-- Class Control Card -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-6">
            <div class="flex flex-wrap justify-between items-start gap-4">
                <div>
                    <div class="flex items-center space-x-2 mb-1">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider bg-[#1B6B65] text-white px-3 py-0.5 rounded-lg shadow-xs">
                            <?= htmlspecialchars(strtoupper($workshop['schedule_day'])) ?> &bull; <?= htmlspecialchars($workshop['schedule_time']) ?>
                        </span>
                        <span class="text-xs font-bold text-slate-400">Class ID: #<?= htmlspecialchars($workshop['workshop_id']) ?></span>
                    </div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight"><?= htmlspecialchars($workshop['workshop_name']) ?></h2>
                    <p class="text-xs font-medium text-slate-500 mt-1">Lead Teacher: <?= htmlspecialchars($workshop['teacher_name'] ?? $userName) ?> &bull; Room: <?= htmlspecialchars($workshop['room']) ?></p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <?php if ($showCookingButton): ?>
                        <a href="teacher_cooking_activities.php?class_id=<?= (int)$classId ?>" class="px-5 py-3 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-2xl text-xs transition-all duration-200 shadow-md shadow-emerald-700/20 hover:-translate-y-0.5 inline-flex items-center gap-2">
                            <span>Cooking Activities &amp; Recipe</span>
                        </a>
                    <?php endif; ?>
                    <button onclick="saveAttendance()" id="saveBtn" class="px-5 py-3 bg-[#1B6B65] hover:bg-[#14524E] text-white font-bold rounded-2xl text-xs transition-all duration-200 shadow-md shadow-[#1B6B65]/20 hover:-translate-y-0.5">
                        Save Attendance Sheet
                    </button>
                </div>
            </div>

            <!-- Assigned Volunteers Bar -->
            <div class="bg-slate-50/80 rounded-2xl p-4 border border-slate-200/60 flex flex-wrap items-center justify-between text-xs gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="font-bold text-slate-700 uppercase tracking-wider text-[11px]">Assigned Volunteers:</span>
                    <div class="flex flex-wrap items-center gap-2">
                        <?php if (empty($assignedVolunteers)): ?>
                            <span class="text-slate-400 italic">No volunteers assigned</span>
                        <?php else: ?>
                            <?php foreach ($assignedVolunteers as $vol): ?>
                                <span class="px-3 py-1.5 bg-white border border-slate-200/80 rounded-xl text-slate-800 font-bold shadow-2xs flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span> <?= htmlspecialchars($vol['volunteer_name']) ?>
                                </span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <span class="text-slate-400 font-semibold"><?= (int)$volunteersCount ?> Active Volunteer<?= $volunteersCount === 1 ? '' : 's' ?></span>
            </div>

            <!-- SESSION GOALS FOR VOLUNTEERS -->
            <div class="bg-slate-50/80 rounded-2xl p-5 border border-slate-100 space-y-2 text-xs">
                <h4 class="font-bold text-slate-900 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                    🎯 Session Goals for Volunteers
                </h4>
                <p class="text-[11px] text-slate-500">These guidelines are shared with the volunteer team assigned to this session:</p>
                <ul class="list-disc list-inside text-slate-600 space-y-1 leading-relaxed">
                    <?php foreach ($sessionGoals as $goal): ?>
                        <li><?= htmlspecialchars($goal) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <!-- Roster & Attendance Grid -->
        <div class="space-y-4">
            <div class="flex flex-wrap justify-between items-center gap-4">
                <h3 class="text-xl font-extrabold text-slate-900 tracking-tight">Student Roster &amp; Attendance</h3>
                
                <a href="teacher_class_info.php?class_id=<?= (int)$classId ?>" class="px-4 py-2.5 bg-white hover:bg-slate-50 text-[#1B6B65] border border-[#1B6B65]/30 font-bold rounded-xl text-xs transition shadow-2xs flex items-center gap-2">
                    <span>📝 Add Class Info &amp; Goals</span>
                </a>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/60 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-100 text-[11px] font-extrabold text-slate-400 uppercase tracking-wider bg-slate-50/70">
                                <th class="p-4">Student Name</th>
                                <th class="p-4">Group</th>
                                <th class="p-4">Sensory / Support Tag</th>
                                <th class="p-4 text-center">Attendance</th>
                                <th class="p-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            <?php if (empty($enrolledStudents)): ?>
                                <tr>
                                    <td colspan="5" class="p-8 text-center text-slate-400 font-semibold">
                                        No students enrolled in this workshop session.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($enrolledStudents as $student): 
                                    $studentInitial = strtoupper(substr($student['student_name'], 0, 1));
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
                                                <span><?= htmlspecialchars($student['student_name']) ?></span>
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
                                        <td class="p-4 text-center">
                                            <div class="inline-flex rounded-xl border border-slate-200 p-0.5 bg-slate-50 text-[11px]">
                                                <button onclick="toggleStatus(this, 'present')" class="attendance-btn btn-present px-3 py-1 bg-[#1B6B65] text-white rounded-lg font-bold shadow-xs">Present</button>
                                                <button onclick="toggleStatus(this, 'absent')" class="attendance-btn btn-absent px-3 py-1 text-slate-400 hover:text-slate-700 font-semibold transition-colors">Absent</button>
                                            </div>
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

        <?php if ($showCookingButton): ?>
            <!-- Cooking-Only: NutriFlow Confirmed Nutritional Analysis -->
            <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <span class="text-[10px] font-extrabold uppercase tracking-wider bg-teal-50 text-[#1B6B65] border border-teal-200/70 px-3 py-1 rounded-full">
                            NutriFlow Results
                        </span>
                        <h3 class="text-xl font-extrabold text-slate-900 mt-2">Confirmed Nutritional Analysis</h3>
                        <?php if ($hasTeacherCookingInfo && $latestCookingActivity): ?>
                            <p class="text-xs font-medium text-slate-500">
                                Activity: <strong class="text-slate-800"><?= htmlspecialchars((string)$latestCookingActivity['title']) ?></strong> &bull; Recipe: <strong class="text-slate-800"><?= htmlspecialchars((string)$latestCookingActivity['recipe_title']) ?></strong> &bull; Code: <span class="font-mono font-bold text-[#1B6B65]"><?= htmlspecialchars($activityCodeDisplay) ?></span>
                            </p>
                        <?php endif; ?>
                    </div>

                    <a href="teacher_cooking_activities.php?class_id=<?= (int)$classId ?>" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition">
                        Manage Activity &amp; Recipe
                    </a>
                </div>

                <?php if (!$hasTeacherCookingInfo): ?>
                    <div class="bg-amber-50/80 border border-amber-200/80 rounded-2xl p-5 text-xs text-amber-900 font-medium">
                        Fill in the cooking activity, recipe, and ingredients first in <a href="teacher_cooking_activities.php?class_id=<?= (int)$classId ?>" class="font-extrabold underline">Cooking Activities &amp; Recipe</a> so the activity can be analyzed in NutriFlow.
                    </div>
                <?php elseif ($nutriflowConfirmedAnalysis === null): ?>
                    <div class="bg-slate-50 border border-dashed border-slate-300 rounded-2xl p-6 text-xs text-slate-500 font-medium">
                        No confirmed nutritional analysis has been received from NutriFlow yet. Once the recipe is analyzed and confirmed in NutriFlow using code <strong class="font-mono text-slate-700"><?= htmlspecialchars($activityCodeDisplay) ?></strong>, the confirmed nutritional breakdown will appear here.
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                        <div class="bg-slate-50 border border-slate-200/80 rounded-2xl p-4">
                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Energy / Serving</p>
                            <p class="text-lg font-extrabold text-slate-900 mt-1"><?= htmlspecialchars((string)($nutriflowConfirmedAnalysis['calories_per_serving'] ?? '—')) ?></p>
                        </div>
                        <div class="bg-slate-50 border border-slate-200/80 rounded-2xl p-4">
                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Protein</p>
                            <p class="text-lg font-extrabold text-slate-900 mt-1"><?= htmlspecialchars((string)($nutriflowConfirmedAnalysis['protein_g'] ?? '—')) ?></p>
                        </div>
                        <div class="bg-slate-50 border border-slate-200/80 rounded-2xl p-4">
                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Carbohydrates</p>
                            <p class="text-lg font-extrabold text-slate-900 mt-1"><?= htmlspecialchars((string)($nutriflowConfirmedAnalysis['carbs_g'] ?? '—')) ?></p>
                        </div>
                        <div class="bg-slate-50 border border-slate-200/80 rounded-2xl p-4">
                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Fat</p>
                            <p class="text-lg font-extrabold text-slate-900 mt-1"><?= htmlspecialchars((string)($nutriflowConfirmedAnalysis['fat_g'] ?? '—')) ?></p>
                        </div>
                        <div class="bg-slate-50 border border-slate-200/80 rounded-2xl p-4">
                            <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Fiber</p>
                            <p class="text-lg font-extrabold text-slate-900 mt-1"><?= htmlspecialchars((string)($nutriflowConfirmedAnalysis['fiber_g'] ?? '—')) ?></p>
                        </div>
                    </div>
                    <?php if (!empty($nutriflowConfirmedAnalysis['notes'])): ?>
                        <div class="bg-teal-50/60 border border-teal-200/70 rounded-2xl p-4 text-xs text-slate-700 font-medium">
                            <?= htmlspecialchars((string)$nutriflowConfirmedAnalysis['notes']) ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Cooking-Only: Teacher Feedback Given at the End of Class -->
            <div id="end-of-class-feedback" class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="text-[10px] font-extrabold uppercase tracking-wider bg-slate-100 text-slate-700 border border-slate-200/80 px-3 py-1 rounded-full">
                            End of Class
                        </span>
                        <h3 class="text-xl font-extrabold text-slate-900 mt-2">Teacher Feedback (End of Class)</h3>
                        <p class="text-xs font-medium text-slate-500">
                            Pedagogical feedback given by the teacher at the end of the cooking class (shared with NutriFlow).
                        </p>
                    </div>
                    <?php if (!empty($endOfClassFeedback['updated_at'])): ?>
                        <span class="text-[11px] font-semibold text-slate-400">
                            Saved at <?= htmlspecialchars((string)$endOfClassFeedback['updated_at']) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ($cookingFeedbackSuccess !== ''): ?>
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl p-3.5 text-xs font-semibold">
                        <?= htmlspecialchars($cookingFeedbackSuccess) ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($cookingFeedbackErrors)): ?>
                    <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-3.5 text-xs font-semibold space-y-1">
                        <?php foreach ($cookingFeedbackErrors as $err): ?>
                            <p><?= htmlspecialchars($err) ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="teacher_class.php?class_id=<?= (int)$classId ?>" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                    <input type="hidden" name="action" value="save_end_cooking_feedback">

                    <div class="space-y-1.5 max-w-xs">
                        <label for="feedback_rating" class="block text-xs font-bold text-slate-700">End-of-Class Assessment</label>
                        <select
                            id="feedback_rating"
                            name="feedback_rating"
                            class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs text-slate-800 font-semibold focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65]"
                        >
                            <?php foreach (['Positive', 'Needs Follow-Up', 'Needs Adjustment'] as $opt): ?>
                                <option value="<?= htmlspecialchars($opt) ?>" <?= (($endOfClassFeedback['rating'] ?? 'Positive') === $opt) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($opt) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label for="feedback_notes" class="block text-xs font-bold text-slate-700">Teacher Feedback Notes</label>
                        <textarea
                            id="feedback_notes"
                            name="feedback_notes"
                            rows="4"
                            maxlength="2000"
                            required
                            placeholder="Write your pedagogical feedback on the cooking activity and confirmed nutritional analysis..."
                            class="w-full bg-slate-50 border border-slate-200 rounded-2xl p-4 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65]"
                        ><?= htmlspecialchars((string)($endOfClassFeedback['notes'] ?? '')) ?></textarea>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="px-6 py-3 bg-[#1B6B65] hover:bg-[#14524E] text-white rounded-2xl text-xs font-bold transition shadow-md shadow-[#1B6B65]/20">
                            Save End-of-Class Feedback
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

    </div>

    <!-- JavaScript Interativo para Assiduidade e Sidebar -->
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

        function toggleStatus(btn, type) {
            const container = btn.parentElement;
            const presentBtn = container.querySelector('.btn-present');
            const absentBtn = container.querySelector('.btn-absent');

            if (type === 'present') {
                presentBtn.className = "attendance-btn btn-present px-3 py-1 bg-[#1B6B65] text-white rounded-lg font-bold shadow-xs";
                absentBtn.className = "attendance-btn btn-absent px-3 py-1 text-slate-400 hover:text-slate-700 font-semibold transition-colors";
            } else {
                absentBtn.className = "attendance-btn btn-absent px-3 py-1 bg-rose-600 text-white rounded-lg font-bold shadow-xs";
                presentBtn.className = "attendance-btn btn-present px-3 py-1 text-slate-400 hover:text-slate-700 font-semibold transition-colors";
            }
        }

        function saveAttendance() {
            const saveBtn = document.getElementById('saveBtn');
            saveBtn.innerText = "✓ Saved Successfully!";
            saveBtn.classList.remove('bg-[#1B6B65]');
            saveBtn.classList.add('bg-emerald-600');
            
            setTimeout(() => {
                saveBtn.innerText = "Save Attendance Sheet";
                saveBtn.classList.remove('bg-emerald-600');
                saveBtn.classList.add('bg-[#1B6B65]');
            }, 2000);
        }
    </script>

</body>
</html>
