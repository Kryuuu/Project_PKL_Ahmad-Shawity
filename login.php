<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$defaultRedirect = app_url('index.php');
$next = $defaultRedirect;

if (isset($_GET['next']) && is_string($_GET['next'])) {
    $next = $_GET['next'];
}
if (isset($_POST['next']) && is_string($_POST['next'])) {
    $next = $_POST['next'];
}
if (!str_starts_with($next, '/')) {
    $next = $defaultRedirect;
}

if (is_logged_in()) {
    header('Location: ' . $next);
    exit;
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Silakan isi username dan kata sandi.';
    } elseif (!attempt_login($username, $password)) {
        $error = 'Username atau kata sandi tidak valid.';
    } else {
        header('Location: ' . $next);
        exit;
    }
}
?>
<?php
// Special variable to hide sidebar in login page but use the header styles
$hide_sidebar = true;
require_once __DIR__ . '/includes/view-header.php';
?>

<div style="min-height: 100vh; display: flex; align-items: center; justify-content: center; position: relative; overflow: hidden;">
    
    <!-- Floating Background Blobs -->
    <div style="position: absolute; top: -10%; left: -10%; width: 50vw; height: 50vw; background: radial-gradient(circle, var(--accent-primary), transparent 70%); opacity: 0.2; filter: blur(80px); animation: float 10s infinite alternate;"></div>
    <div style="position: absolute; bottom: -10%; right: -10%; width: 40vw; height: 40vw; background: radial-gradient(circle, var(--accent-secondary), transparent 70%); opacity: 0.2; filter: blur(80px); animation: float 12s infinite alternate-reverse;"></div>

    <div class="glass" style="width: 100%; max-width: 420px; padding: 3rem; position: relative; z-index: 10;">
        <div class="text-center" style="text-align: center; margin-bottom: 2.5rem;">
            <div style="display: inline-block; padding: 1rem; background: rgba(255,255,255,0.05); border-radius: 24px; margin-bottom: 1.5rem; transform: rotate(-5deg); border: 1px solid var(--glass-border);">
                <img src="assets/png/rumah-bumn.png" alt="Logo" style="width: 64px; height: 64px; object-fit: contain;">
            </div>
            <h1 style="font-family: var(--font-display); font-size: 2rem; margin: 0; line-height: 1.2;">Welcome Back</h1>
            <p style="color: var(--text-muted); margin-top: 0.5rem;">Access the Rumah BUMN Dashboard</p>
        </div>

        <?php if ($error): ?>
            <div style="background: rgba(220, 38, 38, 0.2); border: 1px solid rgba(220, 38, 38, 0.4); color: #fca5a5; padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 1.5rem; font-size: 0.9rem;">
                ⚠️ <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= htmlspecialchars(app_url('login.php'), ENT_QUOTES, 'UTF-8') ?>" autocomplete="off" class="flex-col flex gap-4">
            <input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
            
            <div>
                <label>Username</label>
                <input type="text" name="username" required autofocus placeholder="Enter your username">
            </div>
            
            <div>
                <label>Password</label>
                <input type="password" name="password" required placeholder="Enter your password">
            </div>

            <button type="submit" class="btn btn-primary w-full" style="margin-top: 1rem;">
                Sign In 🚀
            </button>
        </form>
        
        <div style="text-align: center; margin-top: 2rem; font-size: 0.85rem; color: var(--text-muted);">
            &copy; <?= date('Y') ?> Rumah BUMN Banjarmasin
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>

