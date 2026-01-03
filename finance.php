<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/timezone.php';

require_admin();
$pdo = get_pdo();
$timezone = app_timezone();

function safe(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$messages = [];
$errors = [];
$banks = [
    'BRI',
    'BCA',
    'Mandiri',
    'BNI',
    'BSI',
    'BTN',
    'CIMB Niaga',
    'Danamon',
    'Permata',
    'Lainnya',
];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_category') {
        $name = trim((string) ($_POST['name'] ?? ''));

        if ($name === '') {
            $errors[] = 'Nama kategori wajib diisi.';
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO finance_categories (name) VALUES (:name)');
                $stmt->execute([':name' => $name]);
                $messages[] = 'Kategori keuangan berhasil ditambahkan.';
            } catch (Throwable $e) {
                $errors[] = 'Gagal menambah kategori: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'delete_category') {
        $catId = isset($_POST['category_id']) ? (int) $_POST['category_id'] : 0;
        if ($catId > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM finance_categories WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $catId]);
                $messages[] = 'Kategori keuangan berhasil dihapus.';
            } catch (Throwable $e) {
                $errors[] = 'Gagal menghapus kategori: ' . $e->getMessage();
            }
        } else {
            $errors[] = 'Kategori tidak ditemukan.';
        }
    } elseif ($action === 'delete_transaction') {
        $txId = isset($_POST['tx_id']) ? (int) $_POST['tx_id'] : 0;
        if ($txId > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM finance_transactions WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $txId]);
                $messages[] = 'Transaksi berhasil dihapus.';
            } catch (Throwable $e) {
                $errors[] = 'Gagal menghapus transaksi: ' . $e->getMessage();
            }
        } else {
            $errors[] = 'Transaksi tidak ditemukan.';
        }
    }
}

// Filters
$defaultStart = (new DateTime('first day of this month', $timezone))->format('Y-m-d');
$defaultEnd   = (new DateTime('last day of this month', $timezone))->format('Y-m-d');

$start          = isset($_GET['start']) && $_GET['start'] !== '' ? $_GET['start'] : $defaultStart;
$end            = isset($_GET['end'])   && $_GET['end']   !== '' ? $_GET['end']   : $defaultEnd;
$filterCategory = isset($_GET['category_id']) ? (int) $_GET['category_id'] : 0;
$filterType     = isset($_GET['type']) && in_array($_GET['type'], ['pemasukan','pengeluaran'], true) ? $_GET['type'] : '';

// Fetch categories
$categories = $pdo->query('SELECT id, name FROM finance_categories ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);

// Totals
$params = [
    ':start' => $start,
    ':end'   => $end,
];
$where = 'txn_date BETWEEN :start AND :end';

if ($filterCategory > 0) {
    $where .= ' AND category_id = :cat';
    $params[':cat'] = $filterCategory;
}
if ($filterType !== '') {
    $where .= ' AND type = :type';
    $params[':type'] = $filterType;
}

$sumStmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN type = 'pemasukan' THEN amount ELSE 0 END) AS total_income,
        SUM(CASE WHEN type = 'pengeluaran' THEN amount ELSE 0 END) AS total_expense
    FROM finance_transactions
    WHERE {$where}
");
$sumStmt->execute($params);
$sums = $sumStmt->fetch(PDO::FETCH_ASSOC) ?: ['total_income' => 0, 'total_expense' => 0];
$balance = (float) ($sums['total_income'] ?? 0) - (float) ($sums['total_expense'] ?? 0);

if (isset($_GET['added'])) {
    $messages[] = 'Transaksi keuangan berhasil ditambahkan.';
}
if (isset($_GET['updated'])) {
    $messages[] = 'Transaksi keuangan berhasil diperbarui.';
}
if (isset($_GET['cat_updated'])) {
    $messages[] = 'Kategori keuangan berhasil diperbarui.';
}

// Transactions list
$txStmt = $pdo->prepare("
    SELECT 
        t.id, 
        t.title, 
        t.type, 
        t.amount, 
        t.txn_date, 
        t.bank_name,
        t.notes, 
        c.name AS category, 
        u.username AS created_by
    FROM finance_transactions t
    LEFT JOIN finance_categories c ON c.id = t.category_id
    LEFT JOIN users u ON u.id = t.created_by
    WHERE {$where}
    ORDER BY t.txn_date DESC, t.created_at DESC
    LIMIT 200
");
$txStmt->execute($params);
$transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);

$username = $_SESSION['username'] ?? 'Admin';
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

<!-- Summary Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    <div class="glass" style="padding: 1.5rem;">
        <small style="color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 0.75rem;">Total Pemasukan</small>
        <div class="text-gradient" style="font-size: 1.8rem; margin-top: 0.5rem; line-height: 1.2;">
            Rp <?= number_format((float) ($sums['total_income'] ?? 0), 2, ',', '.') ?>
        </div>
    </div>
    <div class="glass" style="padding: 1.5rem;">
        <small style="color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 0.75rem;">Total Pengeluaran</small>
        <div style="font-size: 1.8rem; margin-top: 0.5rem; color: #f87171; line-height: 1.2;">
            Rp <?= number_format((float) ($sums['total_expense'] ?? 0), 2, ',', '.') ?>
        </div>
    </div>
    <div class="glass" style="padding: 1.5rem;">
        <small style="color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 0.75rem;">Selisih Saldo</small>
        <div style="font-size: 1.8rem; margin-top: 0.5rem; color: #4ade80; line-height: 1.2;">
            Rp <?= number_format($balance, 2, ',', '.') ?>
        </div>
    </div>
    <div class="glass flex items-center justify-center p-4">
         <a href="finance-add.php" class="btn btn-primary w-full" style="text-align: center; justify-content: center;">
            ➕ Tambah Transaksi
         </a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    <!-- Categories Module (Left Column) -->
    <div class="glass" style="padding: 2rem;">
        <h3 style="margin-top: 0; font-family: var(--font-display); margin-bottom: 1.5rem;">Kategori</h3>
        
        <form method="post" action="finance.php" class="flex gap-2 mb-6">
            <input type="hidden" name="action" value="add_category">
            <input type="text" name="name" placeholder="Kategori baru..." required style="flex: 1;">
            <button type="submit" class="btn btn-primary" style="padding: 0.7rem;">💾</button>
        </form>

        <div style="max-height: 400px; overflow-y: auto; padding-right: 0.5rem;">
            <table style="width: 100%;">
                <tbody>
                    <?php if (empty($categories)): ?>
                        <tr><td style="color: var(--text-muted); text-align: center; padding: 1rem;">Kosong.</td></tr>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                                <td style="padding: 0.75rem 0;"><?= safe($cat['name']) ?></td>
                                <td style="padding: 0.75rem 0; text-align: right;">
                                    <div class="flex gap-2 justify-end">
                                        <a href="finance-category-edit.php?cat=<?= (int) $cat['id'] ?>" class="btn btn-ghost" style="padding: 0.3rem 0.6rem; font-size: 0.75rem;">✏️</a>
                                        <form method="post" action="finance.php" onsubmit="return confirm('Hapus kategori ini?');" style="margin:0;">
                                            <input type="hidden" name="action" value="delete_category">
                                            <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
                                            <button type="submit" class="btn btn-ghost" style="color: #f87171; border-color: rgba(248,113,113,0.3); padding: 0.3rem 0.6rem; font-size: 0.75rem;">🗑️</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Transactions Module (Right Column - 2 Spans) -->
    <div class="glass lg:col-span-2" style="padding: 2rem;">
        <div class="flex justify-between items-center flex-wrap gap-4 mb-6">
            <div>
                 <h3 style="margin: 0; font-family: var(--font-display);">Riwayat Transaksi</h3>
                 <p style="margin: 0; color: var(--text-muted); font-size: 0.85rem;">Maksimal 200 transaksi terbaru.</p>
            </div>
            
            <div class="flex flex-col items-end gap-2">
                <form method="get" action="finance.php" class="flex gap-2 flex-wrap items-end" style="background: rgba(0,0,0,0.2); padding: 0.5rem; border-radius: 12px; border: 1px solid var(--glass-border);">
                    <div class="flex-col flex gap-1">
                        <label style="font-size: 0.7rem; color: var(--text-muted);">Dari</label>
                        <input type="date" name="start" value="<?= safe($start) ?>" style="padding: 0.3rem; font-size: 0.85rem; width: auto;">
                    </div>
                     <div class="flex-col flex gap-1">
                        <label style="font-size: 0.7rem; color: var(--text-muted);">Sampai</label>
                        <input type="date" name="end" value="<?= safe($end) ?>" style="padding: 0.3rem; font-size: 0.85rem; width: auto;">
                    </div>
                    <div class="flex-col flex gap-1">
                         <label style="font-size: 0.7rem; color: var(--text-muted);">Tipe</label>
                         <select name="type" style="padding: 0.35rem; font-size: 0.85rem; width: auto;">
                            <option value="">Semua</option>
                            <option value="pemasukan" <?= $filterType === 'pemasukan' ? 'selected' : '' ?>>Masuk</option>
                            <option value="pengeluaran" <?= $filterType === 'pengeluaran' ? 'selected' : '' ?>>Keluar</option>
                        </select>
                    </div>
                     <div class="flex-col flex gap-1">
                         <label style="font-size: 0.7rem; color: var(--text-muted);">Kategori</label>
                         <select name="category_id" style="padding: 0.35rem; font-size: 0.85rem; width: 100px;">
                            <option value="0">Semua</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>" <?= $filterCategory === (int) $cat['id'] ? 'selected' : '' ?>><?= safe($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary" style="padding: 0.4rem 0.8rem; font-size: 0.85rem;">Filter</button>
                </form>
                
                <a href="report-finance.php?start=<?= urlencode($start) ?>&end=<?= urlencode($end) ?>" target="_blank" class="btn btn-ghost" style="padding: 0.4rem 0.8rem; font-size: 0.85rem; width: 100%;">
                    🖨️ Cetak Buku Kas
                </a>
                <a href="report-finance-activity.php?start=<?= urlencode($start) ?>&end=<?= urlencode($end) ?>" target="_blank" class="btn btn-ghost" style="padding: 0.4rem 0.8rem; font-size: 0.85rem; width: 100%; color: #e11d48; border-color: rgba(225, 29, 72, 0.3);">
                    📑 Cetak Laporan Kegiatan
                </a>
            </div>
        </div>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: separate; border-spacing: 0 0.5rem;">
                <thead>
                    <tr style="text-align: left; color: var(--text-muted); font-size: 0.8rem; text-transform: uppercase;">
                        <th style="padding: 0.75rem;">Tanggal</th>
                        <th style="padding: 0.75rem;">Judul</th>
                        <th style="padding: 0.75rem;">Nominal</th>
                        <th style="padding: 0.75rem;">Kategori</th>
                        <th style="padding: 0.75rem;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                     <?php if (empty($transactions)): ?>
                        <tr><td colspan="5" style="text-align: center; padding: 2rem; color: var(--text-muted);">Tidak ada data.</td></tr>
                    <?php else: ?>
                        <?php foreach ($transactions as $tx): ?>
                            <tr style="background: rgba(255,255,255,0.02);">
                                <td style="padding: 0.75rem; border-radius: 12px 0 0 12px; font-size: 0.85rem;">
                                    <?= date('d/m/Y', strtotime($tx['txn_date'])) ?>
                                </td>
                                <td style="padding: 0.75rem;">
                                    <div style="font-weight: 600; font-size: 0.9rem;"><?= safe($tx['title']) ?></div>
                                    <div style="font-size: 0.75rem; color: var(--text-muted); text-transform: capitalize;">
                                         <span style="color: <?= $tx['type'] === 'pemasukan' ? '#4ade80' : '#f87171' ?>; font-weight: 700; margin-right: 4px;">•</span> 
                                         <?= safe($tx['type']) ?>
                                         <?php if($tx['bank_name']): ?> | <?= safe($tx['bank_name']) ?> <?php endif; ?>
                                    </div>
                                </td>
                                <td style="padding: 0.75rem; font-weight: 700; color: <?= $tx['type'] === 'pemasukan' ? '#4ade80' : '#f87171' ?>;">
                                    Rp <?= number_format((float) $tx['amount'], 2, ',', '.') ?>
                                </td>
                                <td style="padding: 0.75rem;">
                                    <span style="background: rgba(255,255,255,0.1); padding: 0.2rem 0.5rem; border-radius: 6px; font-size: 0.75rem;">
                                        <?= safe($tx['category'] ?? '-') ?>
                                    </span>
                                </td>
                                <td style="padding: 0.75rem; border-radius: 0 12px 12px 0;">
                                     <div class="flex gap-2">
                                        <a href="finance-edit.php?tx=<?= (int) $tx['id'] ?>" class="btn btn-ghost" style="padding: 0.3rem 0.5rem; font-size: 0.75rem;">✏️</a>
                                        <form method="post" action="finance.php" onsubmit="return confirm('Hapus transaksi ini?');" style="margin:0;">
                                            <input type="hidden" name="action" value="delete_transaction">
                                            <input type="hidden" name="tx_id" value="<?= (int) $tx['id'] ?>">
                                            <button type="submit" class="btn btn-ghost" style="color: #f87171; border-color: rgba(248,113,113,0.3); padding: 0.3rem 0.5rem; font-size: 0.75rem;">🗑️</button>
                                        </form>
                                    </div>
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

