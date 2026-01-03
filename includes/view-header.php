<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rumah BUMN</title>
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Outfit:wght@400;500;700;800&display=swap" rel="stylesheet">
    
    <!-- Styles -->
    <link rel="stylesheet" href="assets/css/genz-theme.css">
</head>
<body>

<?php if (!isset($hide_sidebar) || !$hide_sidebar): ?>
<div class="app-layout">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="brand flex items-center gap-4 mb-8">
            <img src="assets/png/rumah-bumn.png" alt="Logo" style="width: 48px; border-radius: 12px; transform: rotate(-5deg);">
            <div>
                <h2 class="text-gradient" style="margin:0; font-size: 1.4rem;">RUMAH BUMN</h2>
                <small style="color: var(--text-muted); letter-spacing: 2px; font-size: 0.6rem;">BANJARMASIN</small>
            </div>
        </div>

        <nav class="flex-col flex" style="gap: 0.5rem;">
            <a href="index.php" class="nav-link <?= $current_page === 'index.php' ? 'active' : '' ?>">
                <span class="nav-icon">📊</span> Dashboard
            </a>
            
            <a href="attendance-self.php" class="nav-link <?= $current_page === 'attendance-self.php' ? 'active' : '' ?>">
                <span class="nav-icon">📝</span> Absensi Saya
            </a>

            <?php if ((isset($_SESSION['role']) ? $_SESSION['role'] : '') === 'admin'): ?>
                <div style="margin-top: 0.5rem; margin-bottom: 0.25rem; font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); letter-spacing: 1px; padding-left: 1rem;">Admin Menu</div>
                
                <a href="attendance.php" class="nav-link <?= $current_page === 'attendance.php' ? 'active' : '' ?>">
                    <span class="nav-icon">📅</span> Kelola Absensi
                </a>
                <a href="staff.php" class="nav-link <?= $current_page === 'staff.php' ? 'active' : '' ?>">
                    <span class="nav-icon">👥</span> Staff / Magang
                </a>
                <a href="finance.php" class="nav-link <?= $current_page === 'finance.php' ? 'active' : '' ?>">
                    <span class="nav-icon">💸</span> Keuangan
                </a>
                <a href="intern-data.php" class="nav-link <?= $current_page === 'intern-data.php' ? 'active' : '' ?>">
                    <span class="nav-icon">🎓</span> Data Pendaftar
                </a>
            <?php endif; ?>
            
            <div style="margin-top: 0.5rem; margin-bottom: 0.25rem; font-size: 0.75rem; text-transform: uppercase; color: var(--text-muted); letter-spacing: 1px; padding-left: 1rem;">Personal</div>
            <a href="profile.php" class="nav-link <?= $current_page === 'profile.php' ? 'active' : '' ?>">
                <span class="nav-icon">⚙️</span> Settings
            </a>
        </nav>
        
        <div style="margin-top: auto; padding-top: 2rem;">
             <a href="logout.php" class="nav-link" style="color: #ef4444;">
                <span class="nav-icon">🚪</span> Logout
            </a>
        </div>
    </aside>

    <main class="main-content">
        <!-- Topbar for Mobile/Desktop -->
        <header class="flex justify-between items-center mb-8">
            <div>
                <h1 style="margin:0; font-family: var(--font-display);">👋 Hello, <?= htmlspecialchars($_SESSION['username'] ?? 'Admin') ?></h1>
                <p style="margin:0; color: var(--text-muted);">Let's make today productive!</p>
            </div>
            <div class="flex gap-4">
               <button class="btn btn-ghost" style="border-radius: 50%; width: 48px; height: 48px; padding: 0;">🔔</button>
               <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['username'] ?? 'User') ?>&background=random" style="width: 48px; height: 48px; border-radius: 50%; border: 2px solid var(--accent-primary);">
            </div>
        </header>

        <div class="content-wrapper">
<?php endif; ?>
