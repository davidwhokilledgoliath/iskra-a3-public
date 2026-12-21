<?php
// class_details.php - Assigned Classes Overview with Expandable Session Details
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'VOLUNTEER');

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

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

$currentUserId = (int)$_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'User';
$userRole = strtoupper(trim($_SESSION['user_role'] ?? 'VOLUNTEER'));

// Iniciais para o avatar
$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains($userName, ' ')) {
    $parts = explode(' ', $userName);
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// Contar quantas observações rejeitadas com feedback este voluntário tem por rever (para aparecer globalmente no menu)
$stmtVolunteerAlerts = $pdo->prepare("
    SELECT COUNT(id) AS alert_count 
    FROM observations 
    WHERE author_id = :volunteer_id 
      AND status = 'rejected' 
      AND rejection_feedback IS NOT NULL
");
$stmtVolunteerAlerts->execute(['volunteer_id' => $currentUserId]);
$alertRow = $stmtVolunteerAlerts->fetch(PDO::FETCH_ASSOC);
$volunteerAlertCount = (int)($alertRow['alert_count'] ?? 0);

// Helper para Session Goals dinâmicos por disciplina
function getSessionGoalsForWorkshop(string $workshopName): array
{
    $wName = strtolower($workshopName);

    if (str_contains($wName, 'cook') || str_contains($wName, 'culinar')) {
        return [
            "Ensure hand hygiene and safe handling of kitchen equipment before starting.",
            "Assist students in measuring ingredients and following step-by-step recipe visual cards.",
            "Promote collaborative cleanup and encourage motor skill coordination during food prep."
        ];
    }
    if (str_contains($wName, 'phonetic') || str_contains($wName, 'foneti') || str_contains($wName, 'language')) {
        return [
            "Support articulation exercises and pronunciation repetition through visual prompts.",
            "Assist students with phonetic flashcards and auditory recognition games.",
            "Provide positive reinforcement and encourage confidence during oral exercises."
        ];
    }
    if (str_contains($wName, 'music') || str_contains($wName, 'som')) {
        return [
            "Guide students in instrument handling and rhythm coordination exercises.",
            "Observe auditory sensitivity and offer noise-reduction support if needed.",
            "Encourage active listening and group participation in vocal or instrumental tasks."
        ];
    }
    if (str_contains($wName, 'art') || str_contains($wName, 'craft') || str_contains($wName, 'pintura')) {
        return [
            "Help prepare tactile materials (paints, brushes, clays) and personal protective aprons.",
            "Support creative self-expression while monitoring tactile boundary comforts.",
            "Assist with material distribution and post-activity organization."
        ];
    }
    if (str_contains($wName, 'sport') || str_contains($wName, 'physic') || str_contains($wName, 'motri')) {
        return [
            "Assist lead teacher in setting up movement circuits and safety equipment.",
            "Encourage turn-taking, team engagement, and positive physical feedback.",
            "Monitor individual fatigue levels and facilitate hydration breaks."
        ];
    }

    return [
        "Provide individualized guidance according to student support tags and routines.",
        "Observe student interactions and note pedagogical preferences (Works vs Avoid).",
        "Maintain focus and facilitate transition breaks when required."
    ];
}

// 1. Obter APENAS as aulas efetivamente atribuídas a este utilizador específico
$myWorkshops = [];

if ($userRole === 'TEACHER') {
    $sqlMyWorkshops = "
        SELECT 
            w.id AS workshop_id,
            w.name AS workshop_name,
            w.room,
            w.schedule_day,
            w.schedule_time,
            u.name AS teacher_name
        FROM workshops w
        LEFT JOIN users u ON w.teacher_id = u.id
        WHERE w.teacher_id = :uid
        ORDER BY w.id ASC
    ";
    $stmtMyWorkshops = $pdo->prepare($sqlMyWorkshops);
    $stmtMyWorkshops->execute(['uid' => $currentUserId]);
    $myWorkshops = $stmtMyWorkshops->fetchAll(PDO::FETCH_ASSOC);

} elseif ($userRole === 'ADMIN') {
    $sqlMyWorkshops = "
        SELECT 
            w.id AS workshop_id,
            w.name AS workshop_name,
            w.room,
            w.schedule_day,
            w.schedule_time,
            u.name AS teacher_name
        FROM workshops w 
        LEFT JOIN users u ON w.teacher_id = u.id 
        ORDER BY w.id ASC
    ";
    $myWorkshops = $pdo->query($sqlMyWorkshops)->fetchAll(PDO::FETCH_ASSOC);

} else {
    $sqlMyWorkshops = "
        SELECT DISTINCT
            w.id AS workshop_id,
            w.name AS workshop_name,
            w.room,
            w.schedule_day,
            w.schedule_time,
            u.name AS teacher_name,
            CASE 
                WHEN LOWER(TRIM(w.schedule_day)) LIKE '%mon%' OR LOWER(TRIM(w.schedule_day)) LIKE '%seg%' THEN 1
                WHEN LOWER(TRIM(w.schedule_day)) LIKE '%tue%' OR LOWER(TRIM(w.schedule_day)) LIKE '%ter%' THEN 2
                WHEN LOWER(TRIM(w.schedule_day)) LIKE '%wed%' OR LOWER(TRIM(w.schedule_day)) LIKE '%qua%' THEN 3
                WHEN LOWER(TRIM(w.schedule_day)) LIKE '%thu%' OR LOWER(TRIM(w.schedule_day)) LIKE '%qui%' THEN 4
                WHEN LOWER(TRIM(w.schedule_day)) LIKE '%fri%' OR LOWER(TRIM(w.schedule_day)) LIKE '%sex%' THEN 5
                WHEN LOWER(TRIM(w.schedule_day)) LIKE '%sat%' OR LOWER(TRIM(w.schedule_day)) LIKE '%sáb%' OR LOWER(TRIM(w.schedule_day)) LIKE '%sab%' THEN 6
                WHEN LOWER(TRIM(w.schedule_day)) LIKE '%sun%' OR LOWER(TRIM(w.schedule_day)) LIKE '%dom%' THEN 7
                ELSE 8
            END AS day_order
        FROM workshops w
        INNER JOIN workshop_volunteers wv ON w.id = wv.workshop_id
        LEFT JOIN users u ON w.teacher_id = u.id
        WHERE wv.volunteer_id = :uid
        ORDER BY day_order ASC, w.schedule_time ASC
    ";
    $stmtMyWorkshops = $pdo->prepare($sqlMyWorkshops);
    $stmtMyWorkshops->execute(['uid' => $currentUserId]);
    $myWorkshops = $stmtMyWorkshops->fetchAll(PDO::FETCH_ASSOC);
}

// 2. Carregar alunos inscritos e receita/ingredientes disponíveis (apenas se existirem)
$studentsByWorkshop = [];
$cookingActivityByWorkshop = [];
$ingredientsByActivity = [];

if (!empty($myWorkshops)) {
    $workshopIds = array_map(fn($w) => (int)$w['workshop_id'], $myWorkshops);
    $placeholders = implode(',', array_fill(0, count($workshopIds), '?'));

    $stmtStudents = $pdo->prepare("
        SELECT
            we.workshop_id,
            s.id AS student_id,
            s.name AS student_name,
            s.age
        FROM students s
        INNER JOIN workshop_enrollments we ON s.id = we.student_id
        WHERE we.workshop_id IN ($placeholders)
        ORDER BY s.name ASC
    ");
    $stmtStudents->execute($workshopIds);
    foreach ($stmtStudents->fetchAll(PDO::FETCH_ASSOC) as $st) {
        $studentsByWorkshop[(int)$st['workshop_id']][] = $st;
    }

    try {
        $stmtCooking = $pdo->prepare("
            SELECT
                id,
                workshop_id,
                title,
                pedagogical_description,
                servings,
                recipe_title,
                recipe_instructions
            FROM cooking_activities
            WHERE workshop_id IN ($placeholders)
            ORDER BY id DESC
        ");
        $stmtCooking->execute($workshopIds);
        $activityIds = [];
        foreach ($stmtCooking->fetchAll(PDO::FETCH_ASSOC) as $act) {
            $wKey = (int)$act['workshop_id'];
            if (!isset($cookingActivityByWorkshop[$wKey])) {
                $cookingActivityByWorkshop[$wKey] = $act;
                $activityIds[] = (int)$act['id'];
            }
        }

        if (!empty($activityIds)) {
            $actPlaceholders = implode(',', array_fill(0, count($activityIds), '?'));
            $stmtIng = $pdo->prepare("
                SELECT cooking_activity_id, ingredient_name, quantity, unit
                FROM cooking_activity_ingredients
                WHERE cooking_activity_id IN ($actPlaceholders)
                ORDER BY sort_order ASC, id ASC
            ");
            $stmtIng->execute($activityIds);
            foreach ($stmtIng->fetchAll(PDO::FETCH_ASSOC) as $ing) {
                $qtyFormatted = rtrim(rtrim(number_format((float)$ing['quantity'], 4, '.', ''), '0'), '.');
                $ingredientsByActivity[(int)$ing['cooking_activity_id']][] = [
                    'name' => (string)$ing['ingredient_name'],
                    'quantity' => $qtyFormatted,
                    'unit' => (string)$ing['unit'],
                ];
            }
        }
    } catch (Exception $e) {
        // Silencia caso a tabela ainda não esteja disponível
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Class Details</title>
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

    <!-- Sidebar Navigation -->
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
                <a href="class_details.php" class="flex items-center space-x-3 bg-[#1B6B65] text-white px-3.5 py-3 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                    <svg class="w-5 h-5 shrink-0 opacity-95" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span class="sidebar-text truncate">Class Details</span>
                </a>
                <a href="student_profile.php?student_id=1" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0112 20.055a11.952 11.952 0 01-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/></svg>
                    <span class="sidebar-text truncate">Student Profile</span>
                </a>
                <a href="add_observation.php" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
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
    <div class="flex-1 p-8 space-y-8 overflow-y-auto">

        <!-- Top Header Navigation -->
        <div class="flex justify-between items-center">
            <a href="volunteer_week.php" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to My Week
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-[#D1F2E8] text-[#1B6B65] rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- LISTA DE CARTÕES DE AULAS EXPANSÍVEIS -->
        <div class="space-y-4">
            <div class="flex justify-between items-end">
                <div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Class Details</h2>
                    <p class="text-xs text-slate-500 mt-1">All your assigned classes. Expand any card to inspect session goals and enrolled students.</p>
                </div>
                <span class="text-xs font-bold text-slate-400"><?= count($myWorkshops) ?> workshops total</span>
            </div>

            <?php if (empty($myWorkshops)): ?>
                <div class="bg-white rounded-2xl p-8 text-center border border-slate-200 text-slate-500 text-xs">
                    You have no workshops assigned yet.
                </div>
            <?php else: ?>
                <div class="flex flex-col space-y-3.5">
                    <?php foreach ($myWorkshops as $w):
                        $wId = (int)$w['workshop_id'];
                        $enrolledStudents = $studentsByWorkshop[$wId] ?? [];
                        $totalStudents = count($enrolledStudents);
                        $sessionGoals = getSessionGoalsForWorkshop($w['workshop_name']);

                        $isCookingClass = isCookingWorkshop((string)$w['workshop_name'], (string)($w['room'] ?? ''));
                        $cookingActivity = $isCookingClass ? ($cookingActivityByWorkshop[$wId] ?? null) : null;
                        $cookingIngredients = $cookingActivity ? ($ingredientsByActivity[(int)$cookingActivity['id']] ?? []) : [];
                    ?>
                        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs hover:shadow-md transition-all duration-200 overflow-hidden">
                            
                            <!-- Resumo do Cartão -->
                            <div class="p-5 flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
                                <div class="flex items-center space-x-4">
                                    <span class="text-[10px] font-extrabold uppercase tracking-wider bg-slate-100 text-slate-700 px-3 py-1.5 rounded-xl shrink-0">
                                        <?= htmlspecialchars(strtoupper($w['schedule_day'])) ?>
                                    </span>
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="font-extrabold text-base text-slate-900 tracking-tight"><?= htmlspecialchars($w['workshop_name']) ?></h3>
                                            <span class="text-xs font-bold text-slate-400">#<?= $wId ?></span>
                                            <?php if ($cookingActivity !== null): ?>
                                                <span class="text-[10px] font-extrabold uppercase tracking-wider bg-emerald-50 text-emerald-700 border border-emerald-200/70 px-2.5 py-0.5 rounded-lg">
                                                    Recipe Ready
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="text-xs text-slate-500 mt-0.5 flex flex-wrap items-center gap-2">
                                            <span>🕒 <?= htmlspecialchars($w['schedule_time']) ?></span>
                                            <span>&bull;</span>
                                            <span>📍 <?= htmlspecialchars($w['room'] ?? 'Main Hall') ?></span>
                                            <span>&bull;</span>
                                            <span>👤 Teacher: <strong><?= htmlspecialchars($w['teacher_name'] ?? 'Unassigned') ?></strong></span>
                                            <span>&bull;</span>
                                            <span class="font-bold text-[#1B6B65]">👥 <?= $totalStudents ?> Student<?= $totalStudents === 1 ? '' : 's' ?></span>
                                        </p>
                                    </div>
                                </div>

                                <div class="shrink-0 w-full md:w-auto flex items-center justify-end gap-2">
                                    <a href="add_observation.php?class_id=<?= $wId ?>" 
                                       class="px-3.5 py-2.5 border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl transition">
                                        + Log Observation
                                    </a>
                                    <button type="button" onclick="toggleClassCard(<?= $wId ?>)" id="btn-toggle-<?= $wId ?>"
                                            class="px-4 py-2.5 bg-[#1B6B65] hover:bg-[#14524E] text-white font-extrabold text-xs rounded-xl shadow-md shadow-[#1B6B65]/15 transition inline-flex items-center gap-1.5">
                                        <span id="label-toggle-<?= $wId ?>">Expand Details</span>
                                        <svg id="icon-toggle-<?= $wId ?>" class="w-4 h-4 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <!-- Conteúdo Expansível -->
                            <div id="details-<?= $wId ?>" class="hidden border-t border-slate-100 bg-slate-50/70 p-6 space-y-6">
                                
                                <!-- Barra de Informação Chave -->
                                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-xs font-medium text-slate-600">
                                    <div class="bg-white p-4 rounded-2xl border border-slate-200/60 space-y-1">
                                        <span class="text-slate-400 block text-[11px] font-bold uppercase tracking-wider">Schedule</span>
                                        <span class="font-bold text-slate-800 flex items-center gap-1.5">🕒 <?= htmlspecialchars($w['schedule_time']) ?></span>
                                    </div>
                                    <div class="bg-white p-4 rounded-2xl border border-slate-200/60 space-y-1">
                                        <span class="text-slate-400 block text-[11px] font-bold uppercase tracking-wider">Location</span>
                                        <span class="font-bold text-slate-800 flex items-center gap-1.5">📍 <?= htmlspecialchars($w['room'] ?? 'Main Hall') ?></span>
                                    </div>
                                    <div class="bg-white p-4 rounded-2xl border border-slate-200/60 space-y-1">
                                        <span class="text-slate-400 block text-[11px] font-bold uppercase tracking-wider">Lead Teacher</span>
                                        <span class="font-bold text-slate-800 flex items-center gap-1.5">👤 <?= htmlspecialchars($w['teacher_name'] ?? 'Unassigned') ?></span>
                                    </div>
                                    <div class="bg-white p-4 rounded-2xl border border-slate-200/60 space-y-1">
                                        <span class="text-slate-400 block text-[11px] font-bold uppercase tracking-wider">Total Students</span>
                                        <span class="font-extrabold text-[#1B6B65] flex items-center gap-1.5">👥 <?= $totalStudents ?> Students</span>
                                    </div>
                                </div>

                                <!-- Session Goals Dinâmicos -->
                                <div class="bg-white rounded-2xl p-5 border border-slate-200/60 space-y-2 text-xs">
                                    <h4 class="font-bold text-slate-900 uppercase tracking-wider text-[11px]">Session Goals for Volunteers</h4>
                                    <ul class="list-disc list-inside text-slate-600 space-y-1 leading-relaxed">
                                        <?php foreach ($sessionGoals as $goal): ?>
                                            <li><?= htmlspecialchars($goal) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>

                                <?php if ($cookingActivity !== null): ?>
                                    <!-- Bloco de Culinária (apenas visível se for aula de culinária e já houver receita guardada pelo professor) -->
                                    <div class="bg-white rounded-2xl p-6 border border-emerald-200/70 space-y-5 text-xs">
                                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                                            <div>
                                                <span class="text-[10px] font-extrabold uppercase tracking-wider bg-emerald-50 text-emerald-700 border border-emerald-200/70 px-2.5 py-0.5 rounded-lg">
                                                    Cooking Activity &amp; Recipe
                                                </span>
                                                <h4 class="text-base font-extrabold text-slate-900 mt-1.5">
                                                    <?= htmlspecialchars((string)$cookingActivity['title']) ?>
                                                </h4>
                                                <p class="text-slate-500 font-medium">
                                                    Recipe: <strong class="text-slate-800"><?= htmlspecialchars((string)$cookingActivity['recipe_title']) ?></strong> &bull; <?= (int)$cookingActivity['servings'] ?> Servings
                                                </p>
                                            </div>
                                        </div>

                                        <?php if (trim((string)$cookingActivity['pedagogical_description']) !== ''): ?>
                                            <div class="space-y-1">
                                                <h5 class="font-bold text-slate-800 uppercase tracking-wider text-[11px]">Activity Pedagogical Goals</h5>
                                                <p class="text-slate-600 leading-relaxed"><?= nl2br(htmlspecialchars((string)$cookingActivity['pedagogical_description'])) ?></p>
                                            </div>
                                        <?php endif; ?>

                                        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                                            <?php if (!empty($cookingIngredients)): ?>
                                                <div class="bg-slate-50/80 rounded-xl p-4 border border-slate-200/60 space-y-2">
                                                    <h5 class="font-bold text-slate-800 uppercase tracking-wider text-[11px]">Ingredients</h5>
                                                    <ul class="space-y-1.5 text-slate-700">
                                                        <?php foreach ($cookingIngredients as $ing): ?>
                                                            <li class="flex justify-between gap-2 border-b border-slate-200/50 pb-1 last:border-b-0 last:pb-0">
                                                                <span class="font-medium"><?= htmlspecialchars($ing['name']) ?></span>
                                                                <span class="font-bold text-[#1B6B65] shrink-0"><?= htmlspecialchars($ing['quantity'] . ' ' . $ing['unit']) ?></span>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            <?php endif; ?>

                                            <div class="<?= !empty($cookingIngredients) ? 'md:col-span-2' : 'md:col-span-3' ?> space-y-1.5">
                                                <h5 class="font-bold text-slate-800 uppercase tracking-wider text-[11px]">Preparation Steps</h5>
                                                <div class="text-slate-600 leading-relaxed bg-slate-50/50 rounded-xl p-4 border border-slate-100">
                                                    <?= nl2br(htmlspecialchars((string)$cookingActivity['recipe_instructions'])) ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Alunos Inscritos na Aula -->
                                <div class="space-y-3">
                                    <div class="flex justify-between items-center">
                                        <h4 class="text-sm font-extrabold text-slate-900 tracking-tight">Students Enrolled in <?= htmlspecialchars($w['workshop_name']) ?></h4>
                                        <span class="text-xs font-semibold text-slate-400"><?= $totalStudents ?> students active</span>
                                    </div>

                                    <?php if (empty($enrolledStudents)): ?>
                                        <div class="bg-white rounded-2xl p-6 text-center border border-slate-200/60 text-slate-500 text-xs">
                                            No students currently enrolled in this workshop session.
                                        </div>
                                    <?php else: ?>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <?php foreach ($enrolledStudents as $student):
                                                $initial = strtoupper(substr($student['student_name'], 0, 1));
                                            ?>
                                                <div class="bg-white rounded-2xl p-4 border border-slate-200/60 shadow-2xs hover:shadow-sm transition flex items-center justify-between">
                                                    <div class="flex items-center space-x-3.5">
                                                        <div class="w-10 h-10 rounded-full bg-emerald-100 text-[#1B6B65] font-black flex items-center justify-center text-sm shrink-0 shadow-inner">
                                                            <?= htmlspecialchars($initial) ?>
                                                        </div>
                                                        <div>
                                                            <h5 class="font-bold text-slate-900 text-sm"><?= htmlspecialchars($student['student_name']) ?></h5>
                                                            <p class="text-xs text-slate-400"><?= (int)$student['age'] ?> yrs old</p>
                                                        </div>
                                                    </div>
                                                    <a href="student_profile.php?student_id=<?= (int)$student['student_id'] ?>" class="px-3.5 py-2 bg-slate-100 hover:bg-[#1B6B65] hover:text-white text-slate-700 rounded-xl font-bold text-xs transition-all duration-200">
                                                        Profile &rarr;
                                                    </a>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- JavaScript para a Sidebar Retrátil e Expansão dos Cartões -->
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

        function toggleClassCard(workshopId) {
            const panel = document.getElementById('details-' + workshopId);
            const label = document.getElementById('label-toggle-' + workshopId);
            const icon = document.getElementById('icon-toggle-' + workshopId);

            if (!panel) return;
            const isHidden = panel.classList.contains('hidden');
            if (isHidden) {
                panel.classList.remove('hidden');
                if (label) label.textContent = 'Hide Details';
                if (icon) icon.classList.add('rotate-180');
            } else {
                panel.classList.add('hidden');
                if (label) label.textContent = 'Expand Details';
                if (icon) icon.classList.remove('rotate-180');
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            const params = new URLSearchParams(window.location.search);
            const expandId = parseInt(params.get('expand_class') || '0', 10);

            if (expandId > 0) {
                const panel = document.getElementById('details-' + expandId);
                if (panel) {
                    if (panel.classList.contains('hidden')) {
                        toggleClassCard(expandId);
                    }
                    const cardContainer = panel.closest('.bg-white.rounded-2xl');
                    if (cardContainer) {
                        cardContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                }
            }
        });
    </script>
</body>
</html>
