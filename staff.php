<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_admin();
$pdo = get_pdo();

$messages = [];
$errors = [];
$allowedRoles = ['admin', 'staff'];
$currentUserId = $_SESSION['user_id'] ?? 0;
$currentUsername = current_username();
$currentRole = current_user_role();

$countAdmins = static function () use ($pdo): int {
    return (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
};

$fetchUser = static function (int $userId) use ($pdo): ?array {
    $stmt = $pdo->prepare('SELECT id, username, role FROM users WHERE id = :id');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    return $user ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'staff';

        if ($username === '' || !preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $username)) {
            $errors[] = 'Username harus 3-32 karakter dan hanya boleh huruf, angka, titik, strip, atau garis bawah.';
        } elseif (strlen($password) < 8) {
            $errors[] = 'Password minimal 8 karakter.';
        } elseif (!in_array($role, $allowedRoles, true)) {
            $errors[] = 'Peran tidak valid.';
        } else {
            $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :username');
            $checkStmt->execute([':username' => $username]);
            if ((int) $checkStmt->fetchColumn() > 0) {
                $errors[] = 'Username sudah digunakan.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $insertStmt = $pdo->prepare('INSERT INTO users (username, password_hash, role) VALUES (:username, :password_hash, :role)');
                $insertStmt->execute([
                    ':username' => $username,
                    ':password_hash' => $hash,
                    ':role' => $role,
                ]);
                $messages[] = 'Akun baru berhasil dibuat.';
            }
        }
    } elseif ($action === 'update_role') {
        $userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $newRole = $_POST['role'] ?? '';

        if ($userId <= 0 || !in_array($newRole, $allowedRoles, true)) {
            $errors[] = 'Data peran tidak valid.';
        } else {
            $user = $fetchUser($userId);
            if ($user === null) {
                $errors[] = 'Pengguna tidak ditemukan.';
            } elseif ($user['role'] === $newRole) {
                $messages[] = 'Peran pengguna tidak berubah.';
            } elseif ($user['role'] === 'admin' && $newRole !== 'admin' && $countAdmins() <= 1) {
                $errors[] = 'Tidak dapat menurunkan peran admin terakhir.';
            } else {
                $stmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                $stmt->execute([
                    ':role' => $newRole,
                    ':id' => $userId,
                ]);
                $messages[] = 'Peran pengguna berhasil diperbarui.';
            }
        }
    } elseif ($action === 'update_password') {
        $userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $newPassword = $_POST['new_password'] ?? '';

        if ($userId <= 0) {
            $errors[] = 'Pengguna tidak valid.';
        } elseif (strlen($newPassword) < 8) {
            $errors[] = 'Password baru minimal 8 karakter.';
        } else {
            $user = $fetchUser($userId);
            if ($user === null) {
                $errors[] = 'Pengguna tidak ditemukan.';
            } else {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE users SET password_hash = :password WHERE id = :id');
                $stmt->execute([
                    ':password' => $hash,
                    ':id' => $userId,
                ]);
                $messages[] = 'Password pengguna berhasil diperbarui.';
            }
        }
    } elseif ($action === 'delete_user') {
        $userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        if ($userId <= 0) {
            $errors[] = 'Pengguna tidak valid.';
        } elseif ($userId === $currentUserId) {
            $errors[] = 'Tidak dapat menghapus akun yang sedang digunakan.';
        } else {
            $user = $fetchUser($userId);
            if ($user === null) {
                $errors[] = 'Pengguna tidak ditemukan.';
            } elseif ($user['role'] === 'admin' && $countAdmins() <= 1) {
                $errors[] = 'Tidak dapat menghapus admin terakhir.';
            } else {
                $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
                $stmt->execute([':id' => $userId]);
                $messages[] = 'Pengguna berhasil dihapus.';
            }
        }
    }
}

$users = $pdo->query('SELECT id, username, role, created_at FROM users ORDER BY role DESC, username ASC')->fetchAll(PDO::FETCH_ASSOC);
$generatedAt = new DateTime('now', new DateTimeZone('Asia/Makassar'));
?>
<?php require_once __DIR__ . '/includes/view-header.php'; ?>

<?php if (!empty($messages)): ?>
    <div class="flex-col flex gap-2 mb-4">
        <?php foreach ($messages as $message): ?>
            <div style="background: rgba(34,197,94,0.15); color: #4ade80; border: 1px solid rgba(34,197,94,0.3); padding: 1rem; border-radius: 12px;">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="flex-col flex gap-2 mb-4">
        <?php foreach ($errors as $error): ?>
            <div style="background: rgba(248,113,113,0.15); color: #f87171; border: 1px solid rgba(248,113,113,0.3); padding: 1rem; border-radius: 12px;">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
    
    <!-- Create Account Module -->
    <div class="glass" style="padding: 2rem; height: fit-content;">
        <h2 style="margin-top: 0; font-family: var(--font-display);">Buat Akun Staff</h2>
        <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1.5rem;">Tambahkan pengguna baru untuk mengelola sistem.</p>
        
        <form method="post" action="staff.php" class="flex-col flex gap-4">
            <input type="hidden" name="action" value="create_user">
            <div>
                <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Username</label>
                <input type="text" name="username" placeholder="contoh: staff.rbb" required style="width: 100%;">
            </div>
            <div>
                <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Password</label>
                <input type="password" name="password" placeholder="Minimal 8 karakter" required style="width: 100%;">
            </div>
            <div>
                <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Peran</label>
                <select name="role" style="width: 100%;">
                    <option value="staff" selected>Staff</option>
                    <option value="admin">Admin</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary w-full" style="justify-content: center; margin-top: 0.5rem;">
                ✨ Simpan Akun
            </button>
        </form>
    </div>

    <!-- User List Module -->
    <div class="glass md:col-span-2" style="padding: 2rem;">
        <div class="flex justify-between items-center mb-6">
            <div>
                <h2 style="margin: 0; font-family: var(--font-display);">Daftar Pengguna</h2>
                <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0.25rem;">Kelola peran dan keamanan akun pengguna.</p>
            </div>
            <a href="report-staff.php" target="_blank" class="btn btn-ghost" style="padding: 0.5rem 1rem; gap: 0.5rem;">
                🖨️ Cetak
            </a>
        </div>
        
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: separate; border-spacing: 0 0.5rem;">
                <thead>
                    <tr style="text-align: left; color: var(--text-muted); font-size: 0.85rem; text-transform: uppercase;">
                        <th style="padding: 1rem;">User</th>
                        <th style="padding: 1rem;">Peran</th>
                        <th style="padding: 1rem;">Keamanan</th>
                        <th style="padding: 1rem;">Dibuat</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr><td colspan="4" style="text-align: center; padding: 2rem; color: var(--text-muted);">Belum ada pengguna.</td></tr>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                            <tr style="background: rgba(255,255,255,0.02); transition: background 0.2s;">
                                <td style="padding: 1rem; border-radius: 12px 0 0 12px; vertical-align: top;">
                                    <div class="flex items-center gap-3">
                                        <div style="width: 36px; height: 36px; background: linear-gradient(135deg, rgba(255,255,255,0.1), rgba(255,255,255,0.05)); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-weight: 700;">
                                            <?= strtoupper(substr($user['username'], 0, 1)) ?>
                                        </div>
                                        <div>
                                            <div style="font-weight: 600; font-size: 0.95rem;"><?= htmlspecialchars($user['username']) ?></div>
                                            <div style="font-size: 0.75rem; color: var(--text-muted);">ID: #<?= $user['id'] ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td style="padding: 1rem; vertical-align: top;">
                                    <form method="post" action="staff.php#user-<?= (int) $user['id'] ?>" class="flex gap-2 items-center">
                                        <input type="hidden" name="action" value="update_role">
                                        <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                        
                                        <select name="role" <?= $user['id'] === $currentUserId ? 'disabled' : '' ?> style="padding: 0.3rem 0.5rem; font-size: 0.85rem; border-radius: 8px; background: rgba(0,0,0,0.2); color:white; border: 1px solid var(--glass-border);">
                                            <?php foreach ($allowedRoles as $roleOption): ?>
                                                <option value="<?= $roleOption ?>" <?= $roleOption === $user['role'] ? 'selected' : '' ?>>
                                                    <?= ucfirst($roleOption) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if ($user['id'] !== $currentUserId): ?>
                                            <button type="submit" class="btn btn-ghost" style="padding: 0.3rem 0.5rem;" title="Simpan Peran">💾</button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                                <td style="padding: 1rem; vertical-align: top;" id="user-<?= (int) $user['id'] ?>">
                                    <div class="flex-col flex gap-2">
                                        <form method="post" action="staff.php#user-<?= (int) $user['id'] ?>" class="flex gap-2">
                                            <input type="hidden" name="action" value="update_password">
                                            <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                            <input type="password" name="new_password" placeholder="Pass Baru" required style="padding: 0.3rem 0.5rem; font-size: 0.85rem; width: 120px;">
                                            <button type="submit" class="btn btn-ghost" style="padding: 0.3rem;" title="Ubah Password">🔑</button>
                                        </form>
                                        
                                        <?php if ($user['id'] !== $currentUserId): ?>
                                            <form method="post" action="staff.php" onsubmit="return confirm('Hapus pengguna ini?');" style="margin-top: 0.25rem;">
                                                <input type="hidden" name="action" value="delete_user">
                                                <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                                <button type="submit" class="btn btn-ghost" style="padding: 0.3rem 0.6rem; color: #f87171; border-color: rgba(248,113,113,0.2); font-size: 0.75rem;">
                                                    🗑️ Hapus User
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td style="padding: 1rem; border-radius: 0 12px 12px 0; vertical-align: top; font-size: 0.85rem; color: var(--text-muted);">
                                    <?= date('d M Y', strtotime($user['created_at'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>
