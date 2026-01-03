<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

require_once __DIR__ . '/includes/view-header.php';
?>

<div style="min-height: 60vh; display: flex; align-items: center; justify-content: center;">
    <div class="glass" style="padding: 3rem; max-width: 600px; text-align: center;">
        <div style="font-size: 4rem; margin-bottom: 1rem; opacity: 0.8;">🚧</div>
        <h1 style="margin: 0; font-family: var(--font-display); line-height: 1.2;">Modul Dinonaktifkan</h1>
        <p style="color: var(--text-muted); margin: 1rem 0 2rem; font-size: 1.1rem;">
            Pengelolaan konten (berita, testimoni, mitra) saat ini tidak tersedia atau dinonaktifkan di instalasi ini.
        </p>
        <div class="flex gap-4 justify-center">
            <a href="index.php" class="btn btn-primary">
                🏠 Dashboard
            </a>
            <a href="javascript:history.back()" class="btn btn-ghost">
                ⬅️ Kembali
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>
