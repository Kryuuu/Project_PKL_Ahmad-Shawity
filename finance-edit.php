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

$messages = [];
$errors = [];

$txId = isset($_GET['tx']) ? (int) $_GET['tx'] : 0;
if ($txId <= 0) {
    header('Location: finance.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM finance_transactions WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $txId]);
$tx = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$tx) {
    header('Location: finance.php');
    exit;
}

$categories = $pdo->query('SELECT id, name FROM finance_categories ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
$defaultDate = (new DateTime('today', $timezone))->format('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'] ?? 'pemasukan';
    $categoryId = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int) $_POST['category_id'] : null;
    $title = trim((string) ($_POST['title'] ?? ''));
    $amount = (float) ($_POST['amount'] ?? 0);
    $txnDate = trim((string) ($_POST['txn_date'] ?? ''));
    $bankName = trim((string) ($_POST['bank_name'] ?? ''));
    if ($bankName === 'Lainnya') {
        $bankName = trim((string) ($_POST['bank_name_other'] ?? ''));
    }
    $notes = trim((string) ($_POST['notes'] ?? ''));

    if (!in_array($type, ['pemasukan','pengeluaran'], true)) {
        $errors[] = 'Tipe transaksi tidak valid.';
    }
    if ($title === '') {
        $errors[] = 'Judul transaksi wajib diisi.';
    }
    if ($amount <= 0) {
        $errors[] = 'Nominal harus lebih besar dari 0.';
    }

    $dateObj = DateTime::createFromFormat('Y-m-d', $txnDate, $timezone) ?: null;
    if ($dateObj === null) {
        $errors[] = 'Tanggal transaksi tidak valid.';
    } else {
        $txnDate = $dateObj->format('Y-m-d');
    }

    if (empty($errors)) {
        try {
            $update = $pdo->prepare('
                UPDATE finance_transactions
                SET category_id = :category_id,
                    type        = :type,
                    title       = :title,
                    amount      = :amount,
                    txn_date    = :txn_date,
                    bank_name   = :bank_name,
                    notes       = :notes,
                    updated_at  = CURRENT_TIMESTAMP
                WHERE id       = :id
            ');
            $update->execute([
                ':category_id' => $categoryId ?: null,
                ':type'        => $type,
                ':title'       => $title,
                ':amount'      => $amount,
                ':txn_date'    => $txnDate,
                ':bank_name'   => $bankName !== '' ? $bankName : null,
                ':notes'       => $notes !== '' ? $notes : null,
                ':id'          => $txId,
            ]);
            header('Location: finance.php?updated=1');
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Gagal memperbarui transaksi: ' . $e->getMessage();
        }
    }
}

?>
<?php require_once __DIR__ . '/includes/view-header.php'; ?>

<div class="flex justify-center">
    <div class="glass" style="padding: 2.5rem; width: 100%; max-width: 600px;">
        <h1 style="margin-top: 0; font-family: var(--font-display); text-align: center;">Edit Transaksi</h1>
        <p style="text-align: center; color: var(--text-muted); margin-bottom: 2rem;">Perbarui detail transaksi keuangan.</p>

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

        <form method="post" action="finance-edit.php?tx=<?= (int) $txId ?>" class="flex-col flex gap-5">
            <div>
                 <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Jenis Transaksi</label>
                <div class="flex gap-4">
                    <label class="flex items-center gap-2" style="cursor: pointer;">
                        <input type="radio" name="type" value="pemasukan" <?= ($tx['type'] ?? '') === 'pemasukan' ? 'checked' : '' ?> style="width: auto;"> 
                        <span style="color: #4ade80; font-weight: 600;">Pemasukan (In)</span>
                    </label>
                    <label class="flex items-center gap-2" style="cursor: pointer;">
                         <input type="radio" name="type" value="pengeluaran" <?= ($tx['type'] ?? '') === 'pengeluaran' ? 'checked' : '' ?> style="width: auto;"> 
                        <span style="color: #f87171; font-weight: 600;">Pengeluaran (Out)</span>
                    </label>
                </div>
            </div>

            <div>
                 <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Kategori</label>
                <select name="category_id" style="width: 100%;">
                    <option value="">-- Pilih Kategori --</option>
                    <?php foreach ($categories as $cat): ?>
                         <option value="<?= (int) $cat['id'] ?>" <?= ((int) ($tx['category_id'] ?? 0) === (int) $cat['id']) ? 'selected' : '' ?>>
                            <?= safe($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                     <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Bank / Wallet</label>
                    <select name="bank_name" id="bank_name" style="width: 100%;">
                        <option value="">-- Pilih Bank --</option>
                        <?php foreach ($banks as $bank): ?>
                             <option value="<?= safe($bank) ?>" <?= ($tx['bank_name'] ?? '') === $bank ? 'selected' : '' ?>>
                                <?= safe($bank) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                     <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Atau Lainnya</label>
                    <input type="text" name="bank_name_other" id="bank_name_other" placeholder="Ketikan nama bank..." value="<?= safe(($tx['bank_name'] ?? '') && !in_array($tx['bank_name'], $banks, true) ? $tx['bank_name'] : '') ?>" style="width: 100%;">
                </div>
            </div>

            <div>
                 <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Judul Transaksi</label>
                <input type="text" name="title" required placeholder="Contoh: Pembelian ATK" value="<?= safe($tx['title'] ?? '') ?>" style="width: 100%;">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                     <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Nominal (Rp)</label>
                    <input type="number" name="amount" min="0" step="0.01" required value="<?= safe((string) ($tx['amount'] ?? '')) ?>" style="width: 100%;">
                </div>
                <div>
                     <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Tanggal</label>
                    <input type="date" name="txn_date" required value="<?= safe($tx['txn_date'] ?? $defaultDate) ?>" style="width: 100%;">
                </div>
            </div>

            <div>
                 <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Catatan</label>
                <textarea name="notes" rows="3" style="width: 100%;"><?= safe($tx['notes'] ?? '') ?></textarea>
            </div>

            <div class="flex gap-4 mt-4">
                <button type="submit" class="btn btn-primary flex-1" style="justify-content: center;">Simpan Perubahan</button>
                <a href="finance.php" class="btn btn-ghost flex-1" style="justify-content: center; text-align: center;">Batal</a>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const bankSelect = document.getElementById('bank_name');
        const bankOther  = document.getElementById('bank_name_other');

        function toggleBankOther() {
            if (!bankSelect || !bankOther) return;
            const isOther = bankSelect.value === 'Lainnya';
            bankOther.disabled = !isOther;
            bankOther.style.opacity = isOther ? '1' : '0.5';
        }

        toggleBankOther();
        if (bankSelect) {
            bankSelect.addEventListener('change', toggleBankOther);
        }
    })();
</script>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>