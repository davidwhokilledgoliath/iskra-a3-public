<?php
// teacher/teacher_cooking_activities.php - Collective Cooking Class Activities
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/../auth/session.php';
}
require_once __DIR__ . '/../integration/common.php';

require_once __DIR__ . '/../config/db.php';
iskraRequireRole($pdo, 'TEACHER');
$pdo->exec('SET search_path TO "Iskra", public');

// Set this base URL (e.g., 'https://nutriflow.example.com/enter?code=') once NutriFlow direct access is ready.
$nutriflowOrigin=getenv('NUTRIFLOW_APP_ORIGIN') ?: '';
$nutriflowEntryBaseUrl=preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]+)?$~',$nutriflowOrigin) ? $nutriflowOrigin.'/app/education' : '';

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

// 1. Enforce authenticated TEACHER role
$currentUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$sessionRole = strtoupper((string)($_SESSION['user_role'] ?? ''));

if ($currentUserId <= 0) {
    header('Location: ../login.php');
    exit;
}

$stmtUser = $pdo->prepare("SELECT id, name, role FROM users WHERE id = :id LIMIT 1");
$stmtUser->execute(['id' => $currentUserId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

$dbRole = strtoupper((string)($user['role'] ?? ''));
if (!$user || $sessionRole !== 'TEACHER' || $dbRole !== 'TEACHER') {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Iskra - Access Denied</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
        <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
    </head>
    <body class="bg-slate-100 min-h-screen flex items-center justify-center p-6 text-slate-800">
        <div class="bg-white rounded-3xl p-8 max-w-md w-full text-center space-y-4 border border-slate-200/80 shadow-sm">
            <h2 class="text-xl font-extrabold text-slate-900">Teacher Access Required</h2>
            <p class="text-xs text-slate-500 font-medium">Only teachers can manage collective cooking class activities.</p>
            <a href="<?= htmlspecialchars(iskraUrl('/logout.php'),ENT_QUOTES,'UTF-8') ?>" class="inline-block px-5 py-2.5 bg-[#1B6B65] text-white rounded-xl text-xs font-bold hover:bg-[#14524E] transition">Return to Login</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$userName = (string)$user['name'];
$userRole = 'TEACHER';

$userInitials = strtoupper(substr($userName, 0, 1));
if (str_contains(trim($userName), ' ')) {
    $parts = preg_split('/\s+/', trim($userName));
    $userInitials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}

// 2. Resolve workshop owned by this teacher
$stmtDefaultClass = $pdo->prepare("SELECT id FROM workshops WHERE teacher_id = :teacher_id ORDER BY id ASC LIMIT 1");
$stmtDefaultClass->execute(['teacher_id' => $currentUserId]);
$defaultClassId = (int)($stmtDefaultClass->fetchColumn() ?: 0);

$requestedClassId = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !($integrationCodeIssued ?? false)) {
    $requestedClassId = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;
} elseif (isset($_GET['class_id'])) {
    $requestedClassId = (int)$_GET['class_id'];
} elseif (isset($_SESSION['active_teacher_class_id'])) {
    $requestedClassId = (int)$_SESSION['active_teacher_class_id'];
} else {
    $requestedClassId = $defaultClassId;
}

$stmtCheckOwner = $pdo->prepare("
    SELECT id, name, room, schedule_day, schedule_time, activity_code, code_expires_at
    FROM workshops
    WHERE id = :class_id AND teacher_id = :teacher_id
    LIMIT 1
");
$stmtCheckOwner->execute([
    'class_id' => $requestedClassId,
    'teacher_id' => $currentUserId,
]);
$workshop = $stmtCheckOwner->fetch(PDO::FETCH_ASSOC);

if (!$workshop && $defaultClassId > 0) {
    $stmtCheckOwner->execute([
        'class_id' => $defaultClassId,
        'teacher_id' => $currentUserId,
    ]);
    $workshop = $stmtCheckOwner->fetch(PDO::FETCH_ASSOC);
}

if (!$workshop) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Iskra - No Classes Assigned</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
        <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
    </head>
    <body class="bg-slate-100 min-h-screen flex items-center justify-center p-6 text-slate-800">
        <div class="bg-white rounded-3xl p-8 max-w-md w-full text-center space-y-4 border border-slate-200/80 shadow-sm">
            <h2 class="text-xl font-extrabold text-slate-900">No Classes Assigned</h2>
            <p class="text-xs text-slate-500 font-medium">You do not have a workshop assigned to create cooking activities.</p>
            <a href="teacher_dashboard.php" class="inline-block px-5 py-2.5 bg-[#1B6B65] text-white rounded-xl text-xs font-bold hover:bg-[#14524E] transition">Back to Dashboard</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$classId = (int)$workshop['id'];
$_SESSION['active_teacher_class_id'] = $classId;

if (!isCookingWorkshop((string)$workshop['name'], (string)$workshop['room'])) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Iskra - Not a Cooking Class</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
        <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
    </head>
    <body class="bg-slate-100 min-h-screen flex items-center justify-center p-6 text-slate-800">
        <div class="bg-white rounded-3xl p-8 max-w-md w-full text-center space-y-4 border border-slate-200/80 shadow-sm">
            <h2 class="text-xl font-extrabold text-slate-900">Not a Cooking Class</h2>
            <p class="text-xs text-slate-500 font-medium">
                Recipes, ingredients, and NutriFlow codes are only available for cooking workshops.
            </p>
            <a href="teacher_class.php?class_id=<?= $classId ?>" class="inline-block px-5 py-2.5 bg-[#1B6B65] text-white rounded-xl text-xs font-bold hover:bg-[#14524E] transition">Back to Class Roster</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$dbActivityCode = trim((string)($workshop['activity_code'] ?? ''));
$isDemoCode = ($dbActivityCode === '');
$activityCode = $isDemoCode ? ('DEMO-NUTRI-' . $classId) : $dbActivityCode;
$codeExpiresAt = (string)($workshop['code_expires_at'] ?? '');

$nutriflowLaunchUrl = '';
$isNutriflowLinkActive = false;
if ($isNutriflowLinkActive) {
    $separator = str_contains($nutriflowEntryBaseUrl, '?') ? '&' : '?';
    $nutriflowLaunchUrl = $nutriflowEntryBaseUrl . $separator . 'code=' . urlencode($activityCode);
}

// 3. Load existing cooking activity & ingredients for this workshop (if already saved)
$stmtExisting = $pdo->prepare("
    SELECT id, title, pedagogical_description, servings, recipe_title, recipe_instructions
    FROM cooking_activities
    WHERE workshop_id = :workshop_id
    ORDER BY id DESC
    LIMIT 1
");
$stmtExisting->execute(['workshop_id' => $classId]);
$existingActivity = $stmtExisting->fetch(PDO::FETCH_ASSOC) ?: null;

$existingIngredients = [];
if ($existingActivity) {
    $stmtExistingIng = $pdo->prepare("
        SELECT ingredient_name, quantity, unit
        FROM cooking_activity_ingredients
        WHERE cooking_activity_id = :activity_id
        ORDER BY sort_order ASC, id ASC
    ");
    $stmtExistingIng->execute(['activity_id' => (int)$existingActivity['id']]);
    foreach ($stmtExistingIng->fetchAll(PDO::FETCH_ASSOC) as $ingRow) {
        $qtyFormatted = rtrim(rtrim(number_format((float)$ingRow['quantity'], 4, '.', ''), '0'), '.');
        $existingIngredients[] = [
            'name' => (string)$ingRow['ingredient_name'],
            'quantity' => $qtyFormatted,
            'unit' => (string)$ingRow['unit'],
        ];
    }
}

// Launch creates a fresh teacher-owned code only after an explicit CSRF-protected POST.
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='open_nutriflow') {
    if (!verify_csrf_token($_POST['csrf_token']??null) || !$existingActivity) { http_response_code(403); exit('Request unavailable'); }
    if (getenv('ISKRA_INTEGRATION_ENABLED')!=='true' || $nutriflowEntryBaseUrl==='') { http_response_code(503); exit('NutriFlow connection is not configured'); }
    $launchCode=integrationIssueCode($pdo,(int)$existingActivity['id'],$currentUserId);
    header('Referrer-Policy: no-referrer');
    header('Location: '.$nutriflowEntryBaseUrl.'#activityCode='.rawurlencode($launchCode),true,303);exit;
}
// Integration code issuance is teacher-owned, short-lived and independent of legacy workshop codes.
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='issue_integration_code') {
    if (!verify_csrf_token($_POST['csrf_token']??null) || !$existingActivity) { http_response_code(403); exit('Request unavailable'); }
    $activityCode=integrationIssueCode($pdo,(int)$existingActivity['id'],$currentUserId);
    $isDemoCode=false; $codeExpiresAt=gmdate('Y-m-d H:i:s',time()+300);
    $integrationCodeIssued=true;
} else { $activityCode='A secure code is generated when you open NutriFlow'; $isDemoCode=false; $codeExpiresAt=''; }
$isNutriflowLinkActive = getenv('ISKRA_INTEGRATION_ENABLED')==='true' && $nutriflowEntryBaseUrl!=='' && preg_match('/^[a-f0-9]{48}$/',$activityCode);
$nutriflowLaunchUrl = $isNutriflowLinkActive ? $nutriflowEntryBaseUrl.'#activityCode='.rawurlencode($activityCode) : '';
// 4. Handle POST actions (create / update / delete)
$errors = [];
$successMessage = '';

if (isset($_GET['saved']) && $_GET['saved'] === '1') {
    $successMessage = 'Cooking activity, recipe, and ingredients saved successfully.';
} elseif (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
    $successMessage = 'Cooking activity deleted successfully.';
}

$titleInput = $existingActivity ? (string)$existingActivity['title'] : '';
$descriptionInput = $existingActivity ? (string)$existingActivity['pedagogical_description'] : '';
$servingsInput = $existingActivity ? (string)$existingActivity['servings'] : '4';
$recipeTitleInput = $existingActivity ? (string)$existingActivity['recipe_title'] : '';
$recipeInstructionsInput = $existingActivity ? (string)$existingActivity['recipe_instructions'] : '';
$ingredientRowsInput = !empty($existingIngredients)
    ? $existingIngredients
    : [['name' => '', 'quantity' => '', 'unit' => 'g']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid or expired form token. Please reload and try again.';
    } else {
        $action = (string)($_POST['action'] ?? 'save');

        if ($action === 'delete') {
            $activityId = isset($_POST['activity_id']) ? (int)$_POST['activity_id'] : 0;
            if ($activityId > 0) {
                integrationDelete($pdo, $activityId, $currentUserId);
                header('Location: teacher_cooking_activities.php?class_id=' . $classId . '&deleted=1');
                exit;
            }
        } else {
            $titleInput = trim((string)($_POST['title'] ?? ''));
            $descriptionInput = trim((string)($_POST['pedagogical_description'] ?? ''));
            $servingsRaw = trim((string)($_POST['servings'] ?? ''));
            $servingsInput = $servingsRaw;
            $recipeTitleInput = trim((string)($_POST['recipe_title'] ?? ''));
            $recipeInstructionsInput = trim((string)($_POST['recipe_instructions'] ?? ''));

            $rawNames = $_POST['ingredient_name'] ?? [];
            $rawQuantities = $_POST['ingredient_quantity'] ?? [];
            $rawUnits = $_POST['ingredient_unit'] ?? [];

            $ingredientRowsInput = [];
            $parsedIngredients = [];
            $rowCount = max(count($rawNames), count($rawQuantities), count($rawUnits));

            for ($i = 0; $i < $rowCount; $i++) {
                $ingName = trim((string)($rawNames[$i] ?? ''));
                $ingQtyRaw = str_replace(',', '.', trim((string)($rawQuantities[$i] ?? '')));
                $ingUnit = trim((string)($rawUnits[$i] ?? ''));

                if ($ingName === '' && $ingQtyRaw === '' && $ingUnit === '') {
                    continue;
                }

                $ingredientRowsInput[] = [
                    'name' => $ingName,
                    'quantity' => (string)($rawQuantities[$i] ?? ''),
                    'unit' => $ingUnit !== '' ? $ingUnit : 'g',
                ];

                if ($ingName === '' || mb_strlen($ingName) > 150) {
                    $errors[] = 'Ingredient #' . ($i + 1) . ' requires a valid name (up to 150 characters).';
                    continue;
                }
                if ($ingQtyRaw === '' || !is_numeric($ingQtyRaw) || (float)$ingQtyRaw <= 0 || (float)$ingQtyRaw > 100000) {
                    $errors[] = 'Ingredient "' . $ingName . '" requires a positive quantity.';
                    continue;
                }
                if ($ingUnit === '' || mb_strlen($ingUnit) > 40) {
                    $errors[] = 'Ingredient "' . $ingName . '" requires a unit (e.g., g, ml, tbsp, cup).';
                    continue;
                }

                $parsedIngredients[] = [
                    'name' => $ingName,
                    'quantity' => (float)$ingQtyRaw,
                    'unit' => $ingUnit,
                    'sort_order' => count($parsedIngredients),
                ];
            }

            if (empty($ingredientRowsInput)) {
                $ingredientRowsInput = [['name' => '', 'quantity' => '', 'unit' => 'g']];
            }

            if ($titleInput === '') {
                $errors[] = 'Activity title is required.';
            } elseif (mb_strlen($titleInput) > 150) {
                $errors[] = 'Activity title must be 150 characters or fewer.';
            }

            if ($descriptionInput === '') {
                $errors[] = 'Class / activity pedagogical goals are required.';
            } elseif (mb_strlen($descriptionInput) > 4000) {
                $errors[] = 'Class / activity pedagogical goals must be 4,000 characters or fewer.';
            }

            if ($servingsRaw === '' || filter_var($servingsRaw, FILTER_VALIDATE_INT) === false) {
                $errors[] = 'Number of servings must be a whole number.';
                $servingsInt = 0;
            } else {
                $servingsInt = (int)$servingsRaw;
                if ($servingsInt < 1 || $servingsInt > 200) {
                    $errors[] = 'Number of servings must be between 1 and 200.';
                }
            }

            if ($recipeTitleInput === '') {
                $errors[] = 'Recipe name is required.';
            } elseif (mb_strlen($recipeTitleInput) > 150) {
                $errors[] = 'Recipe name must be 150 characters or fewer.';
            }

            if ($recipeInstructionsInput === '') {
                $errors[] = 'Recipe preparation steps are required.';
            } elseif (mb_strlen($recipeInstructionsInput) > 6000) {
                $errors[] = 'Recipe preparation steps must be 6,000 characters or fewer.';
            }

            if (empty($parsedIngredients)) {
                $errors[] = 'Please add at least one ingredient with quantity and unit.';
            }

            if (empty($errors)) {
                try {
                    $pdo->beginTransaction();

                    if ($existingActivity) {
                        $targetActivityId = (int)$existingActivity['id'];

                        $stmtUpdate = $pdo->prepare("
                            UPDATE cooking_activities
                            SET title = :title,
                                pedagogical_description = :pedagogical_description,
                                servings = :servings,
                                recipe_title = :recipe_title,
                                recipe_instructions = :recipe_instructions
                            WHERE id = :id AND workshop_id = :workshop_id
                        ");
                        $stmtUpdate->execute([
                            'title' => $titleInput,
                            'pedagogical_description' => $descriptionInput,
                            'servings' => $servingsInt,
                            'recipe_title' => $recipeTitleInput,
                            'recipe_instructions' => $recipeInstructionsInput,
                            'id' => $targetActivityId,
                            'workshop_id' => $classId,
                        ]);

                        $stmtClearIng = $pdo->prepare("
                            DELETE FROM cooking_activity_ingredients
                            WHERE cooking_activity_id = :activity_id
                        ");
                        $stmtClearIng->execute(['activity_id' => $targetActivityId]);
                    } else {
                        $stmtInsert = $pdo->prepare("
                            INSERT INTO cooking_activities (
                                workshop_id, title, pedagogical_description, servings, recipe_title, recipe_instructions
                            )
                            VALUES (
                                :workshop_id, :title, :pedagogical_description, :servings, :recipe_title, :recipe_instructions
                            )
                            RETURNING id
                        ");
                        $stmtInsert->execute([
                            'workshop_id' => $classId,
                            'title' => $titleInput,
                            'pedagogical_description' => $descriptionInput,
                            'servings' => $servingsInt,
                            'recipe_title' => $recipeTitleInput,
                            'recipe_instructions' => $recipeInstructionsInput,
                        ]);
                        $targetActivityId = (int)$stmtInsert->fetchColumn();
                    }

                    $stmtIng = $pdo->prepare("
                        INSERT INTO cooking_activity_ingredients (
                            cooking_activity_id, ingredient_name, quantity, unit, sort_order
                        )
                        VALUES (
                            :activity_id, :name, :quantity, :unit, :sort_order
                        )
                    ");
                    foreach ($parsedIngredients as $ing) {
                        $stmtIng->execute([
                            'activity_id' => $targetActivityId,
                            'name' => $ing['name'],
                            'quantity' => $ing['quantity'],
                            'unit' => $ing['unit'],
                            'sort_order' => $ing['sort_order'],
                        ]);
                    }

                    $pdo->commit();
                    header('Location: teacher_cooking_activities.php?class_id=' . $classId . '&saved=1');
                    exit;
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $errors[] = 'Error saving activity: ' . $e->getMessage();
                }
            }
        }
    }
}

// Pending observations count for sidebar badge
$stmtPendingCount = $pdo->prepare("
    SELECT COUNT(o.id) AS pending_count
    FROM observations o
    INNER JOIN workshops w ON o.workshop_id = w.id
    WHERE w.teacher_id = :teacher_id AND o.status = 'pending'
");
$stmtPendingCount->execute(['teacher_id' => $currentUserId]);
$pendingCount = (int)($stmtPendingCount->fetchColumn() ?? 0);

$unitOptionsList = ['g', 'kg', 'ml', 'l', 'unit', 'tsp', 'tbsp', 'cup'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Cooking Class Activities</title>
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

    <!-- Sidebar -->
    <aside id="sidebar" class="sidebar-transition w-64 bg-white min-h-screen border-r border-slate-200/80 p-5 flex flex-col justify-between shrink-0 relative z-20">
        <button id="sidebarToggle" onclick="toggleSidebar()" class="absolute -right-3 top-7 bg-white border border-slate-200 rounded-full p-1 text-slate-400 hover:text-slate-700 shadow-sm transition hover:scale-110" type="button">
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

                <div class="space-y-1">
                    <a href="teacher_class.php?class_id=<?= $classId ?>" class="flex items-center space-x-3 text-slate-500 hover:bg-slate-50 hover:text-slate-900 px-3.5 py-3 rounded-xl font-medium text-xs transition">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                        <span class="sidebar-text truncate">Manage Classes</span>
                    </a>
                    <div class="pl-6 space-y-1 sidebar-text">
                        <a href="teacher_cooking_activities.php?class_id=<?= $classId ?>" class="flex items-center space-x-2 bg-[#1B6B65] text-white px-3 py-2 rounded-xl font-semibold text-xs shadow-md shadow-[#1B6B65]/15 transition">
                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                            <span class="truncate">Cooking Activities</span>
                        </a>
                    </div>
                </div>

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

    <!-- Main Content -->
    <div class="flex-1 p-8 space-y-6 overflow-y-auto">
        <div class="flex justify-between items-center">
            <a href="teacher_class.php?class_id=<?= $classId ?>" class="inline-flex items-center text-xs font-bold text-slate-500 hover:text-[#1B6B65] transition gap-1.5">
                &larr; Back to Class Roster
            </a>
            <div class="flex items-center space-x-3">
                <span class="text-xs font-bold text-slate-700"><?= htmlspecialchars($userName) ?></span>
                <span class="text-[11px] font-extrabold px-3 py-1 bg-purple-100 text-purple-700 border border-purple-200/60 rounded-full shadow-xs">
                    <?= htmlspecialchars(ucfirst(strtolower($userRole))) ?>
                </span>
            </div>
        </div>

        <!-- Header Card + NutriFlow Temporary Activity Code -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="space-y-2 max-w-2xl">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider bg-[#1B6B65] text-white px-3 py-0.5 rounded-lg">
                            Workshop #<?= $classId ?>
                        </span>
                        <span class="text-xs font-semibold text-slate-400">
                            <?= htmlspecialchars((string)$workshop['schedule_day']) ?> &bull; <?= htmlspecialchars((string)$workshop['schedule_time']) ?> &bull; Room <?= htmlspecialchars((string)$workshop['room']) ?>
                        </span>
                    </div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Cooking Class Activities</h2>
                    <p class="text-xs font-medium text-slate-500">
                        Define class/activity goals, recipe, and ingredients for <strong class="text-slate-800"><?= htmlspecialchars((string)$workshop['name']) ?></strong>, save the activity and click <strong class="text-slate-800">Open in NutriFlow</strong>. A single-use code is generated automatically and expires after five minutes.
                    </p>
                </div>

                <div class="bg-[#E6F9F5] border border-teal-200/80 rounded-2xl px-5 py-4 space-y-2.5 min-w-[260px]">
                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-[#14524E]">
                        NutriFlow Participation Code <?= $isDemoCode ? '(Demo)' : '' ?>
                    </p>

                    <div class="flex items-center justify-between gap-3">
                        <p id="activityCodeValue" class="text-lg font-extrabold tracking-widest text-[#1B6B65] font-mono">
                            <?= htmlspecialchars($activityCode) ?>
                        </p>
                        <button
                            type="button"
                            id="copyCodeBtn"
                            onclick="copyActivityCode()"
                            class="px-3 py-1.5 bg-white hover:bg-teal-50 text-[#14524E] border border-teal-300/80 rounded-xl text-[11px] font-bold transition shadow-2xs shrink-0"
                        >
                            Copy code
                        </button>
                    </div>

                    <?php if ($codeExpiresAt !== ''): ?>
                        <p class="text-[10px] font-semibold text-teal-800/80">Valid until <?= htmlspecialchars(date('M d, Y H:i', strtotime($codeExpiresAt))) ?></p>
                    <?php elseif ($isDemoCode): ?>
                        <p class="text-[10px] font-semibold text-teal-800/80">Temporary demo code for NutriFlow participation</p>
                    <?php endif; ?>

                    <div class="pt-1">
                        <form method="post" target="_blank" rel="noopener noreferrer">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                            <input type="hidden" name="class_id" value="<?= (int)$classId ?>">
                            <input type="hidden" name="action" value="open_nutriflow">
                            <button type="submit" <?= !$existingActivity || getenv('ISKRA_INTEGRATION_ENABLED')!=='true' ? 'disabled' : '' ?> class="w-full inline-flex items-center justify-center px-4 py-2 bg-[#1B6B65] text-white rounded-xl text-xs font-bold">Open in NutriFlow</button>
                            <?php if (!$existingActivity): ?><p>Save the activity before opening NutriFlow.</p><?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($successMessage !== ''): ?>
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl p-4 text-xs font-semibold">
                <?= htmlspecialchars($successMessage) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs font-semibold space-y-1">
                <?php foreach ($errors as $err): ?>
                    <p><?= htmlspecialchars($err) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>


        <!-- Create / Edit Form: Goals, Recipe & Ingredients -->
        <div class="bg-white rounded-3xl p-8 shadow-sm border border-slate-200/60 space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-1">
                    <h3 class="text-lg font-extrabold text-slate-900">
                        <?= $existingActivity ? 'Saved Cooking Activity, Recipe & Ingredients' : 'New Cooking Activity, Recipe & Ingredients' ?>
                    </h3>
                    <?php if ($existingActivity): ?>
                        <p class="text-xs font-medium text-slate-500">
                            Showing the activity already saved for this class. You can edit any field below and save your changes.
                        </p>
                    <?php endif; ?>
                </div>

                <?php if ($existingActivity): ?>
                    <form action="teacher_cooking_activities.php?class_id=<?= $classId ?>" method="POST" onsubmit="return confirm('Delete this saved cooking activity and recipe?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                        <input type="hidden" name="class_id" value="<?= $classId ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="activity_id" value="<?= (int)$existingActivity['id'] ?>">
                        <button type="submit" class="px-3.5 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-xl text-xs font-bold transition">
                            Delete Saved Activity
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <form action="teacher_cooking_activities.php?class_id=<?= $classId ?>" method="POST" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="class_id" value="<?= $classId ?>">
                <input type="hidden" name="action" value="save">

                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div class="md:col-span-3 space-y-1.5">
                        <label for="title" class="block text-xs font-bold text-slate-700">Activity Title <span class="text-rose-500">*</span></label>
                        <input
                            id="title"
                            name="title"
                            type="text"
                            maxlength="150"
                            required
                            value="<?= htmlspecialchars($titleInput) ?>"
                            placeholder="e.g., Balanced Lunch Preparation"
                            class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition"
                        >
                    </div>

                    <div class="space-y-1.5">
                        <label for="servings" class="block text-xs font-bold text-slate-700">Servings <span class="text-rose-500">*</span></label>
                        <input
                            id="servings"
                            name="servings"
                            type="number"
                            min="1"
                            max="200"
                            step="1"
                            required
                            value="<?= htmlspecialchars($servingsInput) ?>"
                            class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition"
                        >
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label for="pedagogical_description" class="block text-xs font-bold text-slate-700">Class &amp; Activity Pedagogical Goals <span class="text-rose-500">*</span></label>
                    <textarea
                        id="pedagogical_description"
                        name="pedagogical_description"
                        rows="3"
                        maxlength="4000"
                        required
                        placeholder="State the class/activity learning goals, food literacy objectives, and group expectations..."
                        class="w-full bg-slate-50 border border-slate-200 rounded-2xl p-4 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition"
                    ><?= htmlspecialchars($descriptionInput) ?></textarea>
                </div>

                <div class="border-t border-slate-100 pt-5 space-y-4">
                    <h4 class="text-sm font-extrabold text-slate-900">Recipe</h4>

                    <div class="space-y-1.5">
                        <label for="recipe_title" class="block text-xs font-bold text-slate-700">Recipe Name <span class="text-rose-500">*</span></label>
                        <input
                            id="recipe_title"
                            name="recipe_title"
                            type="text"
                            maxlength="150"
                            required
                            value="<?= htmlspecialchars($recipeTitleInput) ?>"
                            placeholder="e.g., Whole-Grain Oat & Apple Bake"
                            class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition"
                        >
                    </div>

                    <div class="space-y-1.5">
                        <label for="recipe_instructions" class="block text-xs font-bold text-slate-700">Preparation Steps <span class="text-rose-500">*</span></label>
                        <textarea
                            id="recipe_instructions"
                            name="recipe_instructions"
                            rows="4"
                            maxlength="6000"
                            required
                            placeholder="Write the step-by-step preparation instructions..."
                            class="w-full bg-slate-50 border border-slate-200 rounded-2xl p-4 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65] transition"
                        ><?= htmlspecialchars($recipeInstructionsInput) ?></textarea>
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-5 space-y-3">
                    <div class="flex items-center justify-between">
                        <h4 class="text-sm font-extrabold text-slate-900">Ingredients (Quantity &amp; Unit) <span class="text-rose-500">*</span></h4>
                        <button type="button" onclick="addIngredientRow()" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition">
                            + Add Ingredient
                        </button>
                    </div>

                    <div id="ingredientsContainer" class="space-y-2.5">
                        <?php foreach ($ingredientRowsInput as $idx => $row): ?>
                            <?php
                            $rowUnits = $unitOptionsList;
                            $currentUnit = (string)($row['unit'] ?? 'g');
                            if ($currentUnit === '') {
                                $currentUnit = 'g';
                            }
                            if (!in_array($currentUnit, $rowUnits, true)) {
                                $rowUnits[] = $currentUnit;
                            }
                            ?>
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center ingredient-row">
                                <div class="md:col-span-6">
                                    <input
                                        name="ingredient_name[]"
                                        type="text"
                                        maxlength="150"
                                        required
                                        value="<?= htmlspecialchars((string)$row['name']) ?>"
                                        placeholder="Ingredient (e.g., Rolled oats)"
                                        class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65]"
                                    >
                                </div>
                                <div class="md:col-span-3">
                                    <input
                                        name="ingredient_quantity[]"
                                        type="number"
                                        step="any"
                                        min="0.01"
                                        max="100000"
                                        required
                                        value="<?= htmlspecialchars((string)$row['quantity']) ?>"
                                        placeholder="Quantity (e.g., 250)"
                                        class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65]"
                                    >
                                </div>
                                <div class="md:col-span-2">
                                    <select
                                        name="ingredient_unit[]"
                                        required
                                        class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs text-slate-800 font-semibold focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65]"
                                    >
                                        <?php foreach ($rowUnits as $unitOption): ?>
                                            <option value="<?= htmlspecialchars($unitOption) ?>" <?= ($currentUnit === $unitOption) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($unitOption) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="md:col-span-1 flex justify-end">
                                    <button type="button" onclick="removeIngredientRow(this)" class="text-xs font-bold text-rose-500 hover:text-rose-700 px-2 py-2" title="Remove row">
                                        &times;
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <button type="submit" class="px-6 py-3 bg-[#1B6B65] hover:bg-[#14524E] text-white rounded-2xl text-xs font-bold transition shadow-md shadow-[#1B6B65]/20">
                        <?= $existingActivity ? 'Update Activity & Recipe' : 'Save Activity & Recipe' ?>
                    </button>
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

        function copyActivityCode() {
            const codeEl = document.getElementById('activityCodeValue');
            const btn = document.getElementById('copyCodeBtn');
            if (!codeEl || !btn) return;
            const codeText = codeEl.textContent.trim();

            const onCopied = () => {
                const original = btn.textContent;
                btn.textContent = 'Copied!';
                setTimeout(() => {
                    btn.textContent = original;
                }, 1800);
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(codeText).then(onCopied).catch(() => {
                    fallbackCopy(codeText, onCopied);
                });
            } else {
                fallbackCopy(codeText, onCopied);
            }
        }

        function fallbackCopy(text, callback) {
            const helper = document.createElement('textarea');
            helper.value = text;
            helper.style.position = 'fixed';
            helper.style.opacity = '0';
            document.body.appendChild(helper);
            helper.select();
            try {
                document.execCommand('copy');
                callback();
            } catch (e) {}
            document.body.removeChild(helper);
        }

        function addIngredientRow() {
            const container = document.getElementById('ingredientsContainer');
            const row = document.createElement('div');
            row.className = 'grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center ingredient-row';
            row.innerHTML = `
                <div class="md:col-span-6">
                    <input name="ingredient_name[]" type="text" maxlength="150" required placeholder="Ingredient (e.g., Rolled oats)" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65]">
                </div>
                <div class="md:col-span-3">
                    <input name="ingredient_quantity[]" type="number" step="any" min="0.01" max="100000" required placeholder="Quantity (e.g., 250)" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65]">
                </div>
                <div class="md:col-span-2">
                    <select name="ingredient_unit[]" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-2.5 text-xs text-slate-800 font-semibold focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#1B6B65]/20 focus:border-[#1B6B65]">
                        <option value="g" selected>g</option>
                        <option value="kg">kg</option>
                        <option value="ml">ml</option>
                        <option value="l">l</option>
                        <option value="unit">unit</option>
                        <option value="tsp">tsp</option>
                        <option value="tbsp">tbsp</option>
                        <option value="cup">cup</option>
                    </select>
                </div>
                <div class="md:col-span-1 flex justify-end">
                    <button type="button" onclick="removeIngredientRow(this)" class="text-xs font-bold text-rose-500 hover:text-rose-700 px-2 py-2" title="Remove row">&times;</button>
                </div>
            `;
            container.appendChild(row);
        }

        function removeIngredientRow(btn) {
            const container = document.getElementById('ingredientsContainer');
            const rows = container.querySelectorAll('.ingredient-row');
            if (rows.length <= 1) {
                rows[0].querySelectorAll('input').forEach(input => {
                    input.value = '';
                });
                const select = rows[0].querySelector('select[name="ingredient_unit[]"]');
                if (select) {
                    select.value = 'g';
                }
                return;
            }
            btn.closest('.ingredient-row').remove();
        }
    </script>
</body>
</html>