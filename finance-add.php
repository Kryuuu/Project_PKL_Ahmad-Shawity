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
    'BRI', 'BCA', 'Mandiri', 'BNI', 'BSI', 'BTN', 
    'CIMB Niaga', 'Danamon', 'Permata', 'Lainnya',
];

$messages = [];
$errors = [];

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
            $stmt = $pdo->prepare('
                INSERT INTO finance_transactions 
                    (category_id, type, title, amount, txn_date, bank_name, notes, created_by)
                VALUES
                    (:category_id, :type, :title, :amount, :txn_date, :bank_name, :notes, :created_by)
            ');
            $stmt->execute([
                ':category_id' => $categoryId ?: null,
                ':type'        => $type,
                ':title'       => $title,
                ':amount'      => $amount,
                ':txn_date'    => $txnDate,
                ':bank_name'   => $bankName !== '' ? $bankName : null,
                ':notes'       => $notes !== '' ? $notes : null,
                ':created_by'  => $_SESSION['user_id'] ?? null,
            ]);
            header('Location: finance.php?added=1');
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Gagal menyimpan transaksi: ' . $e->getMessage();
        }
    }
}
?>
<?php require_once __DIR__ . '/includes/view-header.php'; ?>

<!-- Top Navigation -->
<div class="flex flex-col md:flex-row justify-between items-center gap-4 mb-8 px-4">
    <div>
        <h1 class="text-3xl font-bold bg-clip-text text-transparent bg-gradient-to-r from-blue-400 to-purple-400">
            Transaksi Baru
        </h1>
        <p class="text-gray-400 mt-1">Buat tiket transaksi pemasukan atau pengeluaran</p>
    </div>
    <a href="finance.php" class="px-5 py-2.5 rounded-xl bg-white/5 border border-white/10 hover:bg-white/10 transition-all flex items-center gap-2 text-sm font-semibold">
        <span>⬅️</span> Kembali
    </a>
</div>

<?php if (!empty($messages)): ?>
    <div class="mx-4 mb-6 p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 flex items-center gap-3">
        <span class="text-xl">✅</span>
        <span class="font-medium"><?= safe(implode('<br>', $messages)) ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="mx-4 mb-6 p-4 rounded-2xl bg-rose-500/10 border border-rose-500/20 text-rose-400 flex items-center gap-3">
        <span class="text-xl">⚠️</span>
        <span class="font-medium"><?= safe(implode('<br>', $errors)) ?></span>
    </div>
<?php endif; ?>

<form method="post" action="finance-add.php" class="px-4 pb-12">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 items-start max-w-6xl mx-auto">
        
        <!-- LEFT COLUMN: INPUT FORM -->
        <div class="space-y-6">
            
            <!-- Type Selector (Pill Style) -->
            <div class="bg-white/5 p-1.5 rounded-2xl border border-white/10 flex relative">
                <div id="pill-bg" class="absolute top-1.5 bottom-1.5 left-1.5 w-[calc(50%-0.375rem)] bg-emerald-500 rounded-xl shadow-lg shadow-emerald-500/20 transition-all duration-300"></div>
                
                <label class="flex-1 relative z-10 cursor-pointer text-center py-3 select-none">
                    <input type="radio" name="type" value="pemasukan" checked class="sr-only" onchange="updatePreview('pemasukan')">
                    <span class="font-bold text-white transition-colors duration-300" id="label-masuk">Pemasukan</span>
                </label>
                <label class="flex-1 relative z-10 cursor-pointer text-center py-3 select-none">
                    <input type="radio" name="type" value="pengeluaran" class="sr-only" onchange="updatePreview('pengeluaran')">
                    <span class="font-bold text-gray-400 transition-colors duration-300" id="label-keluar">Pengeluaran</span>
                </label>
            </div>

            <!-- Amount Input (Floating Style) -->
            <div class="group bg-white/5 border border-white/10 rounded-2xl p-6 transition-all hover:bg-white/10 hover:border-white/20">
                <label class="block text-xs uppercase tracking-wider text-gray-500 font-bold mb-2">Nominal (IDR)</label>
                <div class="flex items-baseline gap-2">
                    <span class="text-2xl text-gray-500 font-semibold">Rp</span>
                    <input type="number" id="inputAmount" name="amount" required step="0.01" min="0" 
                           class="bg-transparent border-none outline-none text-4xl w-full font-bold font-mono text-emerald-400 placeholder-white/10 transition-colors duration-300" 
                           placeholder="0" oninput="updateAmount(this.value)">
                </div>
            </div>

            <!-- Detail Inputs -->
            <div class="bg-white/5 border border-white/10 rounded-2xl p-6 space-y-6">
                <div>
                    <label class="block text-xs uppercase tracking-wider text-gray-500 font-bold mb-2">Judul Transaksi</label>
                    <input type="text" name="title" required placeholder="Contoh: Dana Sponsor..." 
                           class="w-full bg-black/20 border border-white/10 rounded-xl px-4 py-3 text-white outline-none focus:border-blue-500/50 transition-all"
                           oninput="updateTitle(this.value)">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs uppercase tracking-wider text-gray-500 font-bold mb-2">Tanggal</label>
                        <input type="date" name="txn_date" value="<?= safe($defaultDate) ?>" required 
                               class="w-full bg-black/20 border border-white/10 rounded-xl px-4 py-3 text-white outline-none focus:border-blue-500/50 transition-all"
                               oninput="updateDate(this.value)">
                    </div>
                    <div>
                        <label class="block text-xs uppercase tracking-wider text-gray-500 font-bold mb-2">Kategori</label>
                        <select name="category_id" class="w-full bg-black/20 border border-white/10 rounded-xl px-4 py-3 text-white outline-none focus:border-blue-500/50 transition-all cursor-pointer" oninput="updateCategory(this)">
                            <option value="">-- Pilih --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>"><?= safe($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                         <label class="block text-xs uppercase tracking-wider text-gray-500 font-bold mb-2">Bank / Wallet</label>
                         <select name="bank_name" class="w-full bg-black/20 border border-white/10 rounded-xl px-4 py-3 text-white outline-none focus:border-blue-500/50 transition-all cursor-pointer" oninput="updateBank(this.value)">
                            <option value="">-- Pilih --</option>
                            <?php foreach ($banks as $bank): ?>
                                <option value="<?= safe($bank) ?>"><?= safe($bank) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                     <div>
                         <label class="block text-xs uppercase tracking-wider text-gray-500 font-bold mb-2">Bank Lain</label>
                         <input type="text" name="bank_name_other" placeholder="..." 
                                class="w-full bg-black/20 border border-white/10 rounded-xl px-4 py-3 text-white outline-none focus:border-blue-500/50 transition-all" oninput="updateBank(this.value)">
                    </div>
                </div>

                <div>
                    <label class="block text-xs uppercase tracking-wider text-gray-500 font-bold mb-2">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full bg-black/20 border border-white/10 rounded-xl px-4 py-3 text-white outline-none focus:border-blue-500/50 transition-all resize-none"></textarea>
                </div>
            </div>

            <button type="submit" id="submitBtn" class="w-full py-4 rounded-2xl font-bold text-lg shadow-xl shadow-emerald-500/20 bg-gradient-to-r from-emerald-500 to-teal-500 text-white transition-all transform hover:scale-[1.02] active:scale-[0.98]">
                Konfirmasi Pemasukan
            </button>

        </div>

        <!-- RIGHT COLUMN: LIVE PREVIEW TICKET -->
        <div class="hidden lg:block sticky top-8">
            <div class="text-center mb-4">
                <span class="text-xs font-bold tracking-[0.2em] text-gray-500 uppercase">Live Preview</span>
            </div>

            <!-- The Ticket -->
            <div class="relative w-full max-w-md mx-auto">
                <!-- Top Half -->
                <div class="bg-gradient-to-br from-gray-800 to-gray-900 rounded-t-3xl p-8 border border-white/10 border-b-0 relative overflow-hidden">
                    <!-- Dynamic Glow Background -->
                    <div id="ticket-glow" class="absolute -top-20 -right-20 w-40 h-40 bg-emerald-500/30 blur-3xl rounded-full transition-colors duration-500"></div>

                    <!-- Header -->
                    <div class="relative z-10 flex justify-between items-start mb-8">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-white/5 flex items-center justify-center border border-white/10">
                                🧾
                            </div>
                            <div>
                                <div class="text-xs text-gray-400 font-bold uppercase tracking-wider">Tiket Transaksi</div>
                                <div class="text-sm font-semibold text-white">Rumah BUMN</div>
                            </div>
                        </div>
                        <div id="preview-badge" class="px-3 py-1 rounded-full text-xs font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/20 uppercase tracking-widest transition-colors duration-300">
                            PEMASUKAN
                        </div>
                    </div>

                    <!-- Main Amount -->
                    <div class="text-center py-6 relative z-10">
                        <div class="text-gray-500 text-sm font-medium mb-1">Total Nominal</div>
                        <div class="flex items-start justify-center gap-1">
                            <span class="text-xl text-gray-400 font-bold mt-1">Rp</span>
                            <span id="preview-amount" class="text-5xl font-black text-white tracking-tight">0</span>
                        </div>
                    </div>

                    <!-- Dashed Divider -->
                    <div class="absolute bottom-0 left-0 w-full flex justify-between px-2 translate-y-1/2 z-20">
                        <div class="w-6 h-6 rounded-full bg-[#0f172a]"></div> <!-- Left notch -->
                         <!-- Dashed Line -->
                        <div class="flex-1 border-b-2 border-dashed border-gray-700 h-3 mx-2"></div>
                        <div class="w-6 h-6 rounded-full bg-[#0f172a]"></div> <!-- Right notch -->
                    </div>
                </div>

                <!-- Bottom Half -->
                <div class="bg-gray-800/50 backdrop-blur-xl rounded-b-3xl p-8 border border-white/5 border-t-0 space-y-4 pt-8">
                    
                    <div class="flex justify-between items-center pb-4 border-b border-white/5">
                        <span class="text-sm text-gray-400">Judul</span>
                        <span id="preview-title" class="text-sm font-bold text-white max-w-[200px] truncate">...</span>
                    </div>
                    <div class="flex justify-between items-center pb-4 border-b border-white/5">
                        <span class="text-sm text-gray-400">Tanggal</span>
                        <span id="preview-date" class="text-sm font-medium text-gray-300"><?= safe($defaultDate) ?></span>
                    </div>
                     <div class="flex justify-between items-center pb-4 border-b border-white/5">
                        <span class="text-sm text-gray-400">Kategori</span>
                        <span id="preview-category" class="text-sm font-medium text-gray-300">-</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-sm text-gray-400">Metode</span>
                        <div class="flex items-center gap-2">
                             <span class="w-2 h-2 rounded-full bg-blue-400"></span>
                             <span id="preview-bank" class="text-sm font-bold text-white">-</span>
                        </div>
                    </div>

                    <!-- Barcode Fake -->
                    <div class="mt-8 pt-4 opacity-30 flex justify-between items-end h-10 gap-1">
                        <?php for($i=0; $i<25; $i++): ?>
                            <div class="bg-white w-[<?= rand(2,6) ?>px] h-[<?= rand(40,100) ?>%]"></div>
                        <?php endfor; ?>
                    </div>
                    <div class="text-center text-[10px] text-gray-600 font-mono tracking-[0.2em] mt-2">
                        ID: <?= strtoupper(uniqid()) ?>
                    </div>

                </div>
            </div>
        </div>

    </div>
</form>

<script>
function updatePreview(type) {
    const isIncome = type === 'pemasukan';
    
    // Elements
    const pillBg = document.getElementById('pill-bg');
    const labelMasuk = document.getElementById('label-masuk');
    const labelKeluar = document.getElementById('label-keluar');
    const inputAmount = document.getElementById('inputAmount');
    const previewBadge = document.getElementById('preview-badge');
    const ticketGlow = document.getElementById('ticket-glow');
    const submitBtn = document.getElementById('submitBtn');

    if (isIncome) {
        // Switch to Green/Income
        pillBg.style.transform = 'translateX(0)';
        pillBg.className = 'absolute top-1.5 bottom-1.5 left-1.5 w-[calc(50%-0.375rem)] bg-emerald-500 rounded-xl shadow-lg shadow-emerald-500/20 transition-all duration-300';
        
        labelMasuk.className = 'font-bold text-white transition-colors duration-300';
        labelKeluar.className = 'font-bold text-gray-400 transition-colors duration-300';

        inputAmount.className = inputAmount.className.replace('text-rose-400', 'text-emerald-400');
        
        previewBadge.textContent = 'PEMASUKAN';
        previewBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/20 uppercase tracking-widest transition-colors duration-300';
        
        ticketGlow.className = 'absolute -top-20 -right-20 w-40 h-40 bg-emerald-500/30 blur-3xl rounded-full transition-colors duration-500';
        
        submitBtn.className = 'w-full py-4 rounded-2xl font-bold text-lg shadow-xl shadow-emerald-500/20 bg-gradient-to-r from-emerald-500 to-teal-500 text-white transition-all transform hover:scale-[1.02] active:scale-[0.98]';
        submitBtn.textContent = 'Konfirmasi Pemasukan';

    } else {
        // Switch to Red/Expense
        pillBg.style.transform = 'translateX(100%) translateX(0.5rem)'; 
        // Note: 100% of width. Since width is calc(50% - ...), we need careful calc.
        // Actually simpler: 
        pillBg.style.left = 'auto';
        pillBg.style.right = '0.375rem'; // 1.5 left padding = 0.375rem 
        // Wait, left/right switching via CSS classes is risky with inline style.
        // Let's use simple translateX logic assuming 50% width parent.
        pillBg.style.transform = 'translateX(100%)'; 
        // Resetting left/right approach
        pillBg.style.left = '0.375rem';
        pillBg.style.right = 'auto'; // Default
        
        // Actually best way for pill toggle:
        pillBg.style.transform = 'translateX(calc(100% + 0.5rem))'; // Shift right
        
        pillBg.className = 'absolute top-1.5 bottom-1.5 left-1.5 w-[calc(50%-0.375rem)] bg-rose-500 rounded-xl shadow-lg shadow-rose-500/20 transition-all duration-300';

        labelMasuk.className = 'font-bold text-gray-400 transition-colors duration-300';
        labelKeluar.className = 'font-bold text-white transition-colors duration-300';

        inputAmount.className = inputAmount.className.replace('text-emerald-400', 'text-rose-400');
        
        previewBadge.textContent = 'PENGELUARAN';
        previewBadge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-rose-500/20 text-rose-400 border border-rose-500/20 uppercase tracking-widest transition-colors duration-300';
        
        ticketGlow.className = 'absolute -top-20 -right-20 w-40 h-40 bg-rose-500/30 blur-3xl rounded-full transition-colors duration-500';
        
        submitBtn.className = 'w-full py-4 rounded-2xl font-bold text-lg shadow-xl shadow-rose-500/20 bg-gradient-to-r from-rose-500 to-pink-500 text-white transition-all transform hover:scale-[1.02] active:scale-[0.98]';
        submitBtn.textContent = 'Konfirmasi Pengeluaran';
    }
}

function updateAmount(val) {
    document.getElementById('preview-amount').textContent = val ? parseInt(val).toLocaleString('id-ID') : '0';
}
function updateTitle(val) {
    document.getElementById('preview-title').textContent = val || '...';
}
function updateDate(val) {
    document.getElementById('preview-date').textContent = val;
}
function updateCategory(el) {
    const text = el.options[el.selectedIndex].text;
    document.getElementById('preview-category').textContent = text !== '-- Pilih --' ? text : '-';
}
function updateBank(val) {
    document.getElementById('preview-bank').textContent = val || '-';
}
</script>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>