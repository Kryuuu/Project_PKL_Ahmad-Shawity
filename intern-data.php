<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/timezone.php';

require_admin(); // Restricted to Admin
$pdo = get_pdo();

// Delete Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare("DELETE FROM intern_applicants WHERE id = :id");
        $stmt->execute([':id' => $id]);
    }
    header('Location: intern-data.php');
    exit;
}

$rows = $pdo->query('SELECT id, full_name, email, phone, university, major, start_date, end_date, duration, position, cv_type, cv_value, created_at FROM intern_applicants ORDER BY created_at DESC')->fetchAll(PDO::FETCH_ASSOC);

function safe(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$current_page = 'intern-data.php';
?>
<?php require_once __DIR__ . '/includes/view-header.php'; ?>

<div class="glass" style="padding: 2rem;">
    <div class="flex justify-between items-center mb-6 flex-wrap gap-4">
        <div>
            <h2 class="text-gradient" style="margin: 0; font-size: 2rem;">Data Pendaftar Magang</h2>
            <p style="color: var(--text-muted); margin-top: 0.5rem;">Kelola data mahasiswa yang mendaftar magang.</p>
        </div>
        <div class="flex gap-2">
            <a href="intern-apply.php" class="btn btn-ghost">➕ Form Daftar</a>
            <a href="report-intern.php" target="_blank" class="btn btn-primary">🖨️ Cetak Member Magang</a>
        </div>
    </div>
    
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: separate; border-spacing: 0 0.5rem;">
            <thead>
                <tr style="text-align: left; color: var(--text-muted); font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.05em;">
                    <th style="padding: 1rem;">Nama / Info</th>
                    <th style="padding: 1rem;">Posisi & Kampus</th>
                    <th style="padding: 1rem;">Periode</th>
                    <th style="padding: 1rem;">CV</th>
                    <th style="padding: 1rem;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="5" style="text-align: center; padding: 3rem; color: var(--text-muted);">Belum ada pendaftar.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr style="background: rgba(255,255,255,0.02); transition: all 0.2s;">
                            <td style="padding: 1rem; border-radius: 12px 0 0 12px; vertical-align: top;">
                                <div style="font-weight: 600; font-size: 1rem;"><?= safe($row['full_name']) ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">
                                    📧 <?= safe($row['email'] ?? '-') ?><br>
                                    📞 <?= safe($row['phone'] ?? '-') ?>
                                </div>
                            </td>
                            <td style="padding: 1rem; vertical-align: top;">
                                <span style="background: rgba(168, 85, 247, 0.1); color: #c084fc; padding: 0.2rem 0.6rem; border-radius: 6px; font-size: 0.75rem; font-weight: 700; display: inline-block; margin-bottom: 0.3rem;">
                                    <?= safe($row['position'] ?? 'Umum') ?>
                                </span>
                                <div style="font-size: 0.9rem; font-weight: 500;"><?= safe($row['university'] ?? '-') ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= safe($row['major'] ?? '-') ?></div>
                            </td>
                            <td style="padding: 1rem; vertical-align: top;">
                                <div style="font-weight: 600;"><?= $row['duration'] ? $row['duration'] . ' Bulan' : '-' ?></div>
                                <?php if ($row['start_date']): ?>
                                    <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem;">
                                        Mulai: <?= (new DateTime($row['start_date']))->format('d M Y') ?><br>
                                        Selesai: <?= $row['end_date'] ? (new DateTime($row['end_date']))->format('d M Y') : '?' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 1rem; vertical-align: top;">
                                <?php if (($row['cv_type'] ?? '') === 'upload' && !empty($row['cv_value'])): ?>
                                    <a href="<?= safe($row['cv_value']) ?>" target="_blank" class="btn btn-ghost" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">⬇️ Unduh CV</a>
                                <?php elseif (!empty($row['cv_value'])): ?>
                                    <a href="<?= safe($row['cv_value']) ?>" target="_blank" class="btn btn-ghost" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">🔗 Link CV</a>
                                <?php else: ?>
                                    <span style="color: var(--text-muted);">-</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 1rem; border-radius: 0 12px 12px 0; vertical-align: top;">
                                <form method="post" onsubmit="return confirm('Hapus data pendaftar ini?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                    <button type="submit" class="btn btn-ghost" style="color: #f87171; border-color: rgba(248,113,113,0.3); padding: 0.4rem 0.8rem;">
                                        🗑️
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>
