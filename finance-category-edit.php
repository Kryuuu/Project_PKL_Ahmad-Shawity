<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_admin();
$pdo = get_pdo();

function safe(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$catId = isset($_GET['cat']) ? (int) $_GET['cat'] : 0;
if ($catId <= 0) {
    header('Location: finance.php');
    exit;
}

$stmt = $pdo->prepare('SELECT id, name, description FROM finance_categories WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $catId]);
$category = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$category) {
    header('Location: finance.php');
    exit;
}

$messages = [];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '') {
        $errors[] = 'Nama kategori wajib diisi.';
    }

    if (empty($errors)) {
        try {
            $update = $pdo->prepare('UPDATE finance_categories SET name = :name, description = NULL WHERE id = :id');
            $update->execute([
                ':name' => $name,
                ':id' => $catId,
            ]);
            header('Location: finance.php?cat_updated=1');
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Gagal memperbarui kategori: ' . $e->getMessage();
        }
    }
}
?>
<?php require_once __DIR__ . '/includes/view-header.php'; ?>

<div class="flex justify-center">
    <div class="glass" style="padding: 2.5rem; width: 100%; max-width: 500px;">
        <h1 style="margin-top: 0; font-family: var(--font-display); text-align: center;">Edit Kategori</h1>
        <p style="text-align: center; color: var(--text-muted); margin-bottom: 2rem;">Ubah nama kategori keuangan.</p>

        <?php foreach ($messages as $message): ?>
            <div style="background: rgba(34,197,94,0.15); color: #4ade80; border: 1px solid rgba(34,197,94,0.3); padding: 1rem; border-radius: 12px; margin-bottom: 1rem;">
                <?= safe($message) ?>
            </div>
        <?php endforeach; ?>
        <?php foreach ($errors as $error): ?>
            <div style="background: rgba(248,113,113,0.15); color: #f87171; border: 1px solid rgba(248,113,113,0.3); padding: 1rem; border-radius: 12px; margin-bottom: 1rem;">
                <?= safe($error) ?>
            </div>
        <?php endforeach; ?>

        <form method="post" action="finance-category-edit.php?cat=<?= (int) $catId ?>" class="flex-col flex gap-5">
            <div>
                 <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Nama Kategori</label>
                <input type="text" name="name" required value="<?= safe($category['name'] ?? '') ?>" style="width: 100%;">
            </div>

            <button type="submit" class="btn btn-primary w-full" style="justify-content: center;">✅ Simpan Perubahan</button>
        </form>

        <div style="margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid var(--glass-border); display: flex; justify-content: space-between; align-items: center;">
            <a href="finance.php" class="btn btn-ghost" style="padding: 0.4rem 0.8rem; font-size: 0.9rem;">← Batal</a>
            
            <form method="post" action="finance.php" onsubmit="return confirm('Hapus kategori ini? Data transaksi terkait mungkin akan kehilangan kategori.');" style="margin:0;">
                <input type="hidden" name="action" value="delete_category">
                <input type="hidden" name="category_id" value="<?= (int) $catId ?>">
                <button type="submit" class="btn btn-ghost" style="color: #f87171; padding: 0.4rem 0.8rem; font-size: 0.9rem;">🗑️ Hapus Kategori</button>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>
