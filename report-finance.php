<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/timezone.php';

require_admin();
$pdo = get_pdo();

// --- Filter Handling ---
$selectedMonth = isset($_GET['month']) ? max(1, min(12, (int) $_GET['month'])) : (int) date('n');
$selectedYear = isset($_GET['year']) ? max(2000, (int) $_GET['year']) : (int) date('Y');

$startDate = sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);
$endDate = date('Y-m-t', strtotime($startDate));

// --- Fetch Transactions ---
// Join with categories to get category names
$stmt = $pdo->prepare('
    SELECT t.id,
           t.txn_date,
           t.type,
           t.amount,
           t.title,
           t.created_at,
           c.name as category_name,
           u.username as creator_name
    FROM finance_transactions t
    LEFT JOIN finance_categories c ON t.category_id = c.id
    LEFT JOIN users u ON t.created_by = u.id
    WHERE t.txn_date BETWEEN :start AND :end
    ORDER BY t.txn_date ASC, t.created_at ASC
');
$stmt->execute([
    ':start' => $startDate,
    ':end'   => $endDate,
]);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- Calculate Summary ---
$totalIncome = 0;
$totalExpense = 0;

foreach ($transactions as $t) {
    if ($t['type'] === 'pemasukan') {
        $totalIncome += (float) $t['amount'];
    } elseif ($t['type'] === 'pengeluaran') {
        $totalExpense += (float) $t['amount'];
    }
}
$balance = $totalIncome - $totalExpense;

// --- Setup Display Data ---
$timezone = app_timezone();
$timezoneLabel = timezone_label($timezone);
$generatedAt = new DateTime('now', $timezone);
$monthLabel = DateTime::createFromFormat('!m', (string) $selectedMonth)->format('F');

function safe(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
function fmt_rupiah(float $amount): string {
    return 'Rp ' . number_format($amount, 0, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Keuangan | Rumah BUMN Banjarmasin</title>
    <script src="assets/js/timezone.js" defer></script>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Outfit:wght@400;500;700;800&display=swap" rel="stylesheet">
    <style>
        :root { font-family: 'Manrope', sans-serif; color: #0f172a; }
        h1, h2, h3, h4, h5, h6, th, .identity strong { font-family: 'Outfit', sans-serif; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24mm;
            background: #f8fafc;
            color: #0f172a;
        }
        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1.5rem;
            border-bottom: 2px solid #cbd5f5;
            padding-bottom: 1.25rem;
        }
        header img { width: 72px; height: 72px; }
        .identity { display: grid; gap: .25rem; }
        .identity span { font-size: .95rem; color: #475569; }
        .print-meta { text-align: right; font-size: .9rem; color: #475569; }
        h1 { margin: .25rem 0; font-size: 1.85rem; letter-spacing: .01em; }
        
        .print-actions {
            display: flex;
            gap: .75rem;
            margin-top: 1.5rem;
        }
        .print-actions button {
            padding: .55rem 1.15rem;
            border-radius: 999px;
            border: 1px solid rgba(15,23,42,.2);
            background: linear-gradient(135deg,#38bdf8,#1ba0db);
            color: #0f172a;
            font-weight: 600;
            cursor: pointer;
        }
        .print-actions button:nth-child(2) {
            background: #e2e8f0;
        }

        section { margin-top: 2rem; }
        section h2 { margin: 0 0 1rem; font-size: 1.35rem; }
        
        .summary-grid {
            display: grid;
            gap: .9rem;
            grid-template-columns: repeat(auto-fit,minmax(200px,1fr));
        }
        .summary-card {
            border: 1px solid #cbd5f5;
            border-radius: 14px;
            padding: 1rem 1.2rem;
            background: #ffffff;
        }
        .summary-card h3 { margin: 0; font-size: .9rem; color: #64748b; text-transform: uppercase; letter-spacing: .05em; }
        .summary-card .value { font-size: 1.5rem; font-weight: 700; margin-top: .5rem; }
        .text-success { color: #16a34a; }
        .text-danger { color: #dc2626; }
        .text-primary { color: #2563eb; }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1.6rem;
        }
        th, td {
            border: 1px solid #cbd5f5;
            padding: .65rem .85rem;
            font-size: .9rem;
            vertical-align: top;
        }
        th {
            background: #e2e8f0;
            text-align: left;
            font-size: .92rem;
            letter-spacing: .04em;
            text-transform: uppercase;
        }
        tbody tr:nth-child(even) { background: #f8fafc; }
        
        .type-badge {
            display: inline-flex;
            padding: .25rem .6rem;
            border-radius: 999px;
            font-size: .78rem;
            text-transform: uppercase;
            font-weight: 600;
        }
        .badge-in { background: rgba(34,197,94,.12); color: #15803d; }
        .badge-out { background: rgba(239,68,68,.12); color: #b91c1c; }

        footer {
            margin-top: 2.5rem;
            font-size: .82rem;
            color: #64748b;
            text-align: right;
        }
        
        @media print {
            body { padding: 12mm; background: #fff; }
            .print-actions { display: none; }
            header { border-bottom-width: 1px; }
        }
        @page { margin: 16mm; }
    </style>
</head>
<body>
    <header>
        <div class="identity">
            <img src="assets/png/rumah-bumn.png" alt="Rumah BUMN Banjarmasin">
            <strong>Rumah BUMN Banjarmasin</strong>
            <span>Laporan Keuangan - <?= safe($monthLabel) ?> <?= $selectedYear ?></span>
        </div>
        <div class="print-meta">
            <div>Tanggal Cetak: <?= safe($generatedAt->format('d F Y H:i')) ?> <?= safe($timezoneLabel) ?></div>
            <div>Total Transaksi: <?= number_format(count($transactions)) ?></div>
        </div>
    </header>

    <div class="print-actions">
        <button type="button" onclick="window.print()">Cetak Laporan</button>
        <button type="button" onclick="window.close()">Tutup</button>
    </div>

    <section>
        <h2>Ringkasan Bulan Ini</h2>
        <div class="summary-grid">
            <div class="summary-card">
                <h3>Total Pemasukan</h3>
                <div class="value text-success"><?= fmt_rupiah($totalIncome) ?></div>
            </div>
            <div class="summary-card">
                <h3>Total Pengeluaran</h3>
                <div class="value text-danger"><?= fmt_rupiah($totalExpense) ?></div>
            </div>
            <div class="summary-card">
                <h3>Saldo Bersih</h3>
                <div class="value text-primary"><?= fmt_rupiah($balance) ?></div>
            </div>
        </div>
    </section>

    <section>
        <h2>Rincian Transaksi</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:40px;">No</th>
                    <th style="width:120px;">Tanggal</th>
                    <th>Kategori</th>
                    <th>Keterangan</th>
                    <th>Jenis</th>
                    <th style="text-align:right;">Jumlah</th>
                    <th style="width:120px;">PIC</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="7" style="text-align:center;padding:1.5rem;">Belum ada transaksi pada periode ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($transactions as $index => $row): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= safe(date('d/m/Y', strtotime($row['txn_date']))) ?></td>
                            <td><?= safe($row['category_name'] ?? '-') ?></td>
                            <td><?= safe($row['title']) ?></td>
                            <td>
                                <span class="type-badge <?= $row['type'] === 'pemasukan' ? 'badge-in' : 'badge-out' ?>">
                                    <?= safe(ucfirst($row['type'])) ?>
                                </span>
                            </td>
                            <td style="text-align:right; font-family: monospace; font-size: 1rem;">
                                <?= fmt_rupiah((float)$row['amount']) ?>
                            </td>
                            <td><?= safe($row['creator_name'] ?? 'System') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

    <footer>
        Dicetak oleh sistem dashboard admin Rumah BUMN Banjarmasin.
    </footer>
</body>
</html>
