<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_login();

$pdo = get_pdo();
$userId = (int) ($_SESSION['user_id'] ?? 0);

if ($userId <= 0) {
    http_response_code(403);
    exit('Akun pengguna tidak ditemukan di sesi.');
}

/**
 * Utility kecil supaya kita tidak lupa mengamankan output HTML.
 */
function safe(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$alerts = [
    'success' => [],
    'error' => [],
];

/**
 * Ambil ulang data user dari database agar tampilan terbaru.
 */
function fetch_current_user(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT id, username, role, password_hash, created_at FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        http_response_code(404);
        exit('Pengguna tidak ditemukan.');
    }
    return $user;
}

$currentUser = fetch_current_user($pdo, $userId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $newUsername = trim((string) ($_POST['username'] ?? ''));

        if ($newUsername === '') {
            $alerts['error'][] = 'Username tidak boleh kosong.';
        } elseif (!preg_match('/^[A-Za-z0-9_.\-]{3,30}$/', $newUsername)) {
            $alerts['error'][] = 'Username hanya boleh berisi huruf, angka, titik, underscore, atau minus (3-30 karakter).';
        } else {
            $existsStmt = $pdo->prepare('SELECT id FROM users WHERE username = :username AND id <> :id LIMIT 1');
            $existsStmt->execute([
                ':username' => $newUsername,
                ':id' => $userId,
            ]);
            if ($existsStmt->fetch()) {
                $alerts['error'][] = 'Username sudah digunakan pengguna lain.';
            }
        }

        if (empty($alerts['error'])) {
            $updateStmt = $pdo->prepare('UPDATE users SET username = :username WHERE id = :id');
            $updateStmt->execute([
                ':username' => $newUsername,
                ':id' => $userId,
            ]);
            $_SESSION['username'] = $newUsername;
            $alerts['success'][] = 'Profil berhasil diperbarui.';
            $currentUser = fetch_current_user($pdo, $userId);
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $alerts['error'][] = 'Isi semua kolom password terlebih dahulu.';
        } elseif (!password_verify($currentPassword, (string) $currentUser['password_hash'])) {
            $alerts['error'][] = 'Password saat ini tidak sesuai.';
        } elseif (strlen($newPassword) < 8) {
            $alerts['error'][] = 'Password baru minimal 8 karakter.';
        } elseif ($newPassword !== $confirmPassword) {
            $alerts['error'][] = 'Konfirmasi password tidak cocok.';
        }

        if (empty($alerts['error'])) {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $updatePassStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $updatePassStmt->execute([
                ':hash' => $hash,
                ':id' => $userId,
            ]);
            $alerts['success'][] = 'Password berhasil diperbarui.';
            $currentUser = fetch_current_user($pdo, $userId);
        }
    }
}

$attendanceSummaryStmt = $pdo->prepare('
    SELECT attendance_date, status, verification_status, notes, check_in_at
    FROM staff_attendance
    WHERE user_id = :id
    ORDER BY attendance_date DESC
    LIMIT 10
');
$attendanceSummaryStmt->execute([':id' => $userId]);
$attendanceSummary = $attendanceSummaryStmt->fetchAll(PDO::FETCH_ASSOC);

$loginLogsStmt = $pdo->prepare('
    SELECT ip_address, user_agent, location_label, login_time
    FROM user_login_logs
    WHERE user_id = :id
    ORDER BY login_time DESC
    LIMIT 10
');
$loginLogsStmt->execute([':id' => $userId]);
$loginLogs = $loginLogsStmt->fetchAll(PDO::FETCH_ASSOC);

$statusLabels = [
    'hadir' => 'Hadir',
    'izin' => 'Izin',
    'sakit' => 'Sakit',
    'alpa' => 'Alpa',
];

$verificationLabels = [
    'pending' => 'Menunggu verifikasi',
    'approved' => 'Disetujui',
    'rejected' => 'Ditolak',
];

$username = $currentUser['username'] ?? 'Pengguna';
$role = strtoupper((string) ($currentUser['role'] ?? 'staff'));

?>
<?php require_once __DIR__ . '/includes/view-header.php'; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    <div class="glass flex-col flex gap-4" style="padding: 2rem;">
        <div class="flex flex-col items-center text-center">
            <div style="width: 100px; height: 100px; background: linear-gradient(135deg, rgba(255,255,255,0.1), rgba(255,255,255,0.05)); border-radius: 24px; display: flex; align-items: center; justify-content: center; font-size: 2.5rem; border: 1px solid var(--glass-border); margin-bottom: 1rem;">
                <?= strtoupper(substr($currentUser['username'], 0, 1)) ?>
            </div>
            <h2 style="margin: 0; font-family: var(--font-display); font-size: 1.5rem;"><?= safe($currentUser['username']) ?></h2>
            <div style="margin-top: 0.5rem; display: inline-block; padding: 0.2rem 0.8rem; background: rgba(59,130,246,0.15); border: 1px solid rgba(59,130,246,0.3); border-radius: 20px; color: #60a5fa; font-size: 0.8rem; font-weight: 700; text-transform: uppercase;">
                <?= safe($role) ?>
            </div>
        </div>
        
        <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid rgba(255,255,255,0.1);">
             <div class="flex justify-between items-center mb-2">
                <span style="color: var(--text-muted); font-size: 0.9rem;">Bergabung</span>
                <span style="font-weight: 600; font-size: 0.9rem;"><?= (new DateTime($currentUser['created_at']))->format('d M Y') ?></span>
             </div>
             <div class="flex justify-between items-center">
                <span style="color: var(--text-muted); font-size: 0.9rem;">User ID</span>
                <span style="font-weight: 600; font-size: 0.9rem;">#<?= safe((string) $currentUser['id']) ?></span>
             </div>
        </div>
    </div>

    <div class="lg:col-span-2 flex-col flex gap-6">
        
        <?php if (!empty($alerts['success'])): ?>
            <div class="flex-col flex gap-2">
                <?php foreach ($alerts['success'] as $message): ?>
                    <div style="background: rgba(34,197,94,0.15); color: #4ade80; border: 1px solid rgba(34,197,94,0.3); padding: 1rem; border-radius: 12px;">
                        <?= safe($message) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($alerts['error'])): ?>
            <div class="flex-col flex gap-2">
                <?php foreach ($alerts['error'] as $message): ?>
                    <div style="background: rgba(248,113,113,0.15); color: #f87171; border: 1px solid rgba(248,113,113,0.3); padding: 1rem; border-radius: 12px;">
                        <?= safe($message) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Edit Profile Forms -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="glass" style="padding: 2rem;">
                <h3 style="margin-top: 0; font-family: var(--font-display); margin-bottom: 1.5rem;">Ubah Username</h3>
                <form method="post" action="profile.php" class="flex-col flex gap-3">
                    <input type="hidden" name="action" value="update_profile">
                    <div>
                        <label style="display: block; margin-bottom: 0.5rem; font-size: 0.85rem; color: var(--text-muted);">Username Baru</label>
                        <input type="text" name="username" value="<?= safe((string) $currentUser['username']) ?>" required style="width: 100%;">
                    </div>
                    <button type="submit" class="btn btn-primary w-full" style="justify-content: center; margin-top: 0.5rem;">Simpan Perubahan</button>
                </form>
            </div>

            <div class="glass" style="padding: 2rem;">
                <h3 style="margin-top: 0; font-family: var(--font-display); margin-bottom: 1.5rem;">Ganti Password</h3>
                <form method="post" action="profile.php" class="flex-col flex gap-3">
                    <input type="hidden" name="action" value="change_password">
                    <div>
                         <label style="display: block; margin-bottom: 0.5rem; font-size: 0.85rem; color: var(--text-muted);">Password Saat Ini</label>
                        <input type="password" name="current_password" required style="width: 100%;">
                    </div>
                    <div>
                         <label style="display: block; margin-bottom: 0.5rem; font-size: 0.85rem; color: var(--text-muted);">Password Baru</label>
                        <input type="password" name="new_password" required style="width: 100%;">
                    </div>
                    <div>
                         <label style="display: block; margin-bottom: 0.5rem; font-size: 0.85rem; color: var(--text-muted);">Konfirmasi Password</label>
                        <input type="password" name="confirm_password" required style="width: 100%;">
                    </div>
                    <button type="submit" class="btn btn-ghost w-full" style="justify-content: center; margin-top: 0.5rem; border: 1px solid var(--glass-border);">Perbarui Password</button>
                </form>
            </div>
        </div>

        <!-- Attendance Summary -->
        <div class="glass" style="padding: 2rem;">
            <h3 style="margin-top: 0; font-family: var(--font-display); margin-bottom: 1.5rem;">Riwayat Absensi Terakhir</h3>
            
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: separate; border-spacing: 0 0.5rem;">
                    <thead>
                        <tr style="text-align: left; color: var(--text-muted); font-size: 0.8rem; text-transform: uppercase;">
                            <th style="padding: 0.75rem;">Tanggal</th>
                            <th style="padding: 0.75rem;">Status</th>
                            <th style="padding: 0.75rem;">Jam</th>
                            <th style="padding: 0.75rem;">Ket.</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($attendanceSummary)): ?>
                             <tr><td colspan="4" style="text-align: center; padding: 2rem; color: var(--text-muted);">Belum ada data.</td></tr>
                        <?php else: ?>
                            <?php foreach ($attendanceSummary as $row): ?>
                                <tr style="background: rgba(255,255,255,0.02);">
                                    <td style="padding: 0.75rem; border-radius: 12px 0 0 12px; font-weight: 600;">
                                        <?= (new DateTime($row['attendance_date']))->format('d M Y') ?>
                                    </td>
                                    <td style="padding: 0.75rem;">
                                        <span style="padding: 0.2rem 0.6rem; border-radius: 20px; font-size: 0.75rem; font-weight: 700; background: rgba(255,255,255,0.1);">
                                            <?= safe($statusLabels[$row['status']] ?? ucfirst($row['status'])) ?>
                                        </span>
                                    </td>
                                    <td style="padding: 0.75rem; font-size: 0.85rem;">
                                        In: <?= $row['check_in_at'] ? (new DateTime($row['check_in_at']))->format('H:i') : '-' ?>
                                    </td>
                                    <td style="padding: 0.75rem; border-radius: 0 12px 12px 0; color: var(--text-muted); font-size: 0.85rem;">
                                        <?= safe($row['notes'] ?? '-') ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>
