<?php
// login.php - Iskra Volunteer & Staff Login Portal
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/db.php';

// Garantir que o PDO utiliza o schema "Iskra" do PostgreSQL
$pdo->exec('SET search_path TO "Iskra"');

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // 1. Validar se os campos obrigatórios foram preenchidos
    if (!iskraCheckCsrf() || strlen($email)>254 || strlen($password)>1024) {
        $error='Invalid login request. Refresh and try again.';
    } elseif (empty($email) && empty($password)) {
        $error = "Please enter both your email address and password.";
    } elseif (empty($email)) {
        $error = "Please enter your email address.";
    } elseif (empty($password)) {
        $error = "Please enter your password.";
    } else {
        // 2. Procurar o utilizador na base de dados
        $stmt = $pdo->prepare("SELECT id, name, role, password_hash FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1");
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        // 3. Validar se o utilizador existe E verificar a palavra-passe encriptada
        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id']   = (int)$user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = strtoupper($user['role']);

            // Encaminhamento dinâmico consoante o Role
            $role = strtoupper($user['role']);
            if ($role === 'TEACHER') {
                header('Location: '.iskraUrl('/teacher/teacher_dashboard.php'));
            } elseif ($role === 'COORDINATOR') {
                header('Location: '.iskraUrl('/coordinator/coordinator_dashboard.php'));
            } else {
                header('Location: '.iskraUrl('/volunteer/volunteer_week.php'));
            }
            exit;
        } else {
            // Mensagem genérica e segura em inglês
            $error = "Invalid email address or password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iskra - Login</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="bg-slate-100/80 font-['Plus_Jakarta_Sans'] antialiased flex items-center justify-center min-h-screen p-4 selection:bg-[#1B6B65] selection:text-white">

    <div class="bg-white p-8 sm:p-10 rounded-3xl shadow-xl border border-slate-200/80 w-full max-w-md space-y-6 relative overflow-hidden">
        
        <!-- Top Decorative Gradient -->
        <div class="absolute right-0 top-0 w-32 h-32 bg-gradient-to-br from-[#1B6B65]/10 to-transparent rounded-bl-full pointer-events-none"></div>

        <!-- Header -->
        <div class="text-center space-y-2">
            <h1 class="text-4xl font-extrabold text-slate-900 tracking-tight">
                iskra<span class="text-[#1B6B65]">.</span>
            </h1>
            <p class="text-xs font-semibold text-slate-400">Educational Support Platform &bull; Portal</p>
        </div>

        <!-- Error Alert -->
        <?php if (!empty($error)): ?>
            <div class="bg-rose-50 text-rose-600 text-xs font-bold p-3.5 rounded-2xl border border-rose-100 text-center">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Form -->
        <form method="POST" class="space-y-4"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(iskraCsrf(), ENT_QUOTES) ?>">
            <div>
                <label class="block text-xs font-extrabold text-slate-700 uppercase tracking-wider mb-1.5">
                    Email address
                </label>
                <input 
                    type="email" 
                    name="email" 
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                    placeholder="Enter your email" 
                    required
                    class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3.5 text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1B6B65] focus:bg-white transition"
                >
            </div>

            <div>
                <label class="block text-xs font-extrabold text-slate-700 uppercase tracking-wider mb-1.5">
                    Password
                </label>
                <input 
                    type="password" 
                    name="password" 
                    placeholder="••••••••" 
                    required
                    class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3.5 text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#1B6B65] focus:bg-white transition"
                >
            </div>

            <button type="submit" class="w-full bg-[#1B6B65] text-white py-3.5 rounded-xl font-extrabold text-xs shadow-lg shadow-[#1B6B65]/20 hover:bg-[#165752] transition active:scale-[0.99] mt-2">
                Log in &rarr;
            </button>
        </form>

        <div class="pt-2 text-center border-t border-slate-100">
            <span class="text-[11px] font-medium text-slate-400">FEUP &bull; Iskra</span>
        </div>

    </div>

</body>
</html>