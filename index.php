<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

// Beni hatırla cookie kontrolü
if (!isLoggedIn()) {
    checkRememberMe($pdo);
}

if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if ($email && $password) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            loginUser($user, $remember, $pdo);
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'E-posta veya şifre hatalı.';
        }
    } else {
        $error = 'Lütfen tüm alanları doldurun.';
    }
}
?>
<!DOCTYPE html>
<html lang="tr" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giriş Yap - SEO Yönetim Paneli</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
    tailwind.config = {
        theme: {
            extend: {
                fontFamily: { sans: ['Inter', 'sans-serif'] },
                colors: {
                    brand: {
                        50: '#eff6ff', 100: '#dbeafe', 200: '#bfdbfe', 300: '#93c5fd',
                        400: '#60a5fa', 500: '#3b82f6', 600: '#2563eb', 700: '#1d4ed8',
                    }
                }
            }
        }
    }
    </script>
</head>
<body class="h-full bg-white font-sans antialiased">
    <div class="flex min-h-full">
        <!-- Sol Panel -->
        <div class="hidden lg:flex lg:w-1/2 bg-gradient-to-br from-slate-900 via-slate-800 to-slate-900 relative overflow-hidden">
            <div class="absolute inset-0 opacity-10">
                <div class="absolute top-20 left-20 w-72 h-72 bg-brand-500 rounded-full blur-3xl"></div>
                <div class="absolute bottom-20 right-20 w-96 h-96 bg-brand-400 rounded-full blur-3xl"></div>
            </div>
            <div class="relative flex flex-col justify-between p-12 w-full">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-brand-500 rounded-xl flex items-center justify-center">
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                    </div>
                    <div class="flex flex-col leading-tight">
                        <span class="text-white font-semibold text-base leading-snug">SEO Proje Yönetim Sistemi <span class="text-brand-300 font-normal text-xs">beta</span></span>
                        <span class="text-slate-400 text-xs">Ali DAĞDELEN</span>
                    </div>
                </div>

                <div class="space-y-6">
                    <h1 class="text-4xl font-bold text-white leading-tight">
                        Hoş Geldiniz
                    </h1>
                    <p class="text-slate-300 text-lg leading-relaxed max-w-md">
                        SEO projelerinizi yönetmek için giriş yapın.
                    </p>
                </div>

                <p class="text-slate-500 text-sm">&copy; <?= date('Y') ?> Ali DAĞDELEN</p>
            </div>
        </div>

        <!-- Sağ Panel - Giriş Formu -->
        <div class="w-full lg:w-1/2 flex items-center justify-center p-8">
            <div class="w-full max-w-md space-y-8">
                <div class="lg:hidden flex items-center gap-3 mb-8">
                    <div class="w-10 h-10 bg-brand-500 rounded-xl flex items-center justify-center">
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                    </div>
                    <div class="flex flex-col leading-tight">
                        <span class="font-semibold text-sm text-slate-900 leading-snug">SEO Proje Yönetim Sistemi <span class="text-brand-600 text-xs">beta</span></span>
                        <span class="text-slate-400 text-xs">Ali DAĞDELEN</span>
                    </div>
                </div>

                <div>
                    <h2 class="text-2xl font-bold text-slate-900">Hoş Geldiniz</h2>
                    <p class="mt-2 text-slate-500">Panele erişmek için giriş yapın</p>
                </div>

                <?php if ($error): ?>
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg text-sm">
                    <?= htmlspecialchars($error) ?>
                </div>
                <?php endif; ?>

                <form method="POST" class="space-y-5">
                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700 mb-1.5">E-posta</label>
                        <input type="email" id="email" name="email" required
                            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            class="w-full px-4 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent transition-shadow"
                            placeholder="ornek@email.com">
                    </div>
                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-700 mb-1.5">Şifre</label>
                        <input type="password" id="password" name="password" required
                            class="w-full px-4 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent transition-shadow"
                            placeholder="Şifrenizi girin">
                    </div>
                    <div class="flex items-center justify-between">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="remember" class="w-4 h-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 cursor-pointer">
                            <span class="text-sm text-slate-600">Beni hatırla <span class="text-slate-400">(30 gün)</span></span>
                        </label>
                    </div>
                    <button type="submit" class="w-full bg-brand-600 hover:bg-brand-700 text-white font-medium py-2.5 rounded-lg text-sm transition-colors shadow-sm">
                        Giriş Yap
                    </button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
