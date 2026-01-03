<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/timezone.php';

require_admin();
$pdo = get_pdo();

// --- Filter Handling ---
$timezone = app_timezone();
$defaultStart = (new DateTime('first day of this month', $timezone))->format('Y-m-d');
$defaultEnd   = (new DateTime('last day of this month', $timezone))->format('Y-m-d');

$startDate = isset($_GET['start']) && $_GET['start'] !== '' ? $_GET['start'] : $defaultStart;
$endDate   = isset($_GET['end']) && $_GET['end'] !== '' ? $_GET['end'] : $defaultEnd;

// --- Fetch Expense Transactions ---
// Only type = 'pengeluaran'
// Join with categories to get category names
$stmt = $pdo->prepare('
    SELECT t.id,
           t.txn_date,
           t.amount,
           t.title,
           t.created_at,
           c.name as category_name,
           u.username as creator_name
    FROM finance_transactions t
    LEFT JOIN finance_categories c ON t.category_id = c.id
    LEFT JOIN users u ON t.created_by = u.id
    WHERE t.type = :type 
      AND t.txn_date BETWEEN :start AND :end
    ORDER BY c.name ASC, t.txn_date ASC
');
$stmt->execute([
    ':type'  => 'pengeluaran',
    ':start' => $startDate,
    ':end'   => $endDate,
]);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- Group Data by Category ---
$groupedData = [];
$totalExpense = 0;

foreach ($transactions as $t) {
    $catName = $t['category_name'] ?? 'Lainnya';
    if (!isset($groupedData[$catName])) {
        $groupedData[$catName] = [
            'items' => [],
            'subtotal' => 0
        ];
    }
    $groupedData[$catName]['items'][] = $t;
    $groupedData[$catName]['subtotal'] += (float) $t['amount'];
    $totalExpense += (float) $t['amount'];
}

// --- Setup Display Data ---
$timezoneLabel = timezone_label($timezone);
$generatedAt = new DateTime('now', $timezone);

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
    <title>Laporan Pengeluaran Per Kegiatan | Rumah BUMN Banjarmasin</title>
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
            background: linear-gradient(135deg,#f43f5e,#e11d48);
            color: #fff;
            font-weight: 600;
            cursor: pointer;
        }
        .print-actions button:nth-child(2) {
            background: #e2e8f0;
            color: #0f172a;
        }

        section { margin-top: 2.5rem; break-inside: avoid; }
        section h2 { 
            margin: 0 0 1rem; 
            font-size: 1.25rem; 
            color: #e11d48; 
            border-bottom: 2px solid #fecdd3; 
            padding-bottom: 0.5rem;
            display: flex;
            justify-content: space-between;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0.5rem;
        }
        th, td {
            border: 1px solid #cbd5f5;
            padding: .65rem .85rem;
            font-size: .9rem;
            vertical-align: top;
        }
        th {
            background: #f1f5f9;
            text-align: left;
            font-size: .85rem;
            text-transform: uppercase;
        }
        tbody tr:nth-child(even) { background: #f8fafc; }

        .summary-box {
            margin-top: 2rem;
            background: #fff1f2;
            border: 1px solid #fda4af;
            padding: 1.5rem;
            border-radius: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .summary-box h3 { margin: 0; color: #be123c; font-size: 1.1rem; }
        .summary-box .total { font-size: 1.8rem; font-weight: 700; color: #be123c; font-family: 'Outfit', sans-serif; }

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
            section { page-break-inside: avoid; }
        }
        @page { margin: 16mm; }
    </style>
</head>
<body>
    <header>
        <div class="identity">
            <img src="assets/png/rumah-bumn.png" alt="Rumah BUMN Banjarmasin">
            <strong>Rumah BUMN Banjarmasin</strong>
            <span>Laporan Pengeluaran Per Kegiatan</span>
        </div>
        <div class="print-meta">
            <div>Periode: <?= safe(date('d/m/Y', strtotime($startDate))) ?> - <?= safe(date('d/m/Y', strtotime($endDate))) ?></div>
            <div>Dicetak: <?= safe($generatedAt->format('d F Y H:i')) ?></div>
        </div>
    </header>

    <div class="print-actions">
        <button type="button" onclick="window.print()">Cetak Laporan</button>
        <button type="button" onclick="window.close()">Tutup</button>
    </div>

    <!-- Summary Box -->
    <div class="summary-box">
        <h3>Total Pengeluaran Periode Ini</h3>
        <div class="total"><?= fmt_rupiah($totalExpense) ?></div>
    </div>

    <?php if (empty($groupedData)): ?>
        <div style="text-align: center; padding: 3rem; color: #64748b;">
            Tidak ada pengeluaran pada periode ini.
        </div>
    <?php else: ?>
        <?php foreach ($groupedData as $category => $data): ?>
            <section>
                <h2>
                    <span><?= safe($category) ?></span>
                    <span style="font-size: 1rem; color: #475569;">Subtotal: <?= fmt_rupiah($data['subtotal']) ?></span>
                </h2>
                <table>
                    <thead>
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th style="width: 120px;">Tanggal</th>
                            <th>Keterangan Transaksi</th>
                            <th style="width: 150px; text-align: right;">Jumlah</th>
                            <th style="width: 150px;">PIC</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['items'] as $idx => $item): ?>
                            <tr>
                                <td><?= $idx + 1 ?></td>
                                <td><?= safe(date('d/m/Y', strtotime($item['txn_date']))) ?></td>
                                <td><?= safe($item['title']) ?></td>
                                <td style="text-align: right; font-family: monospace; font-size: 1rem;">
                                    <?= fmt_rupiah((float)$item['amount']) ?>
                                </td>
                                <td><?= safe($item['creator_name'] ?? 'System') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>

    <footer>
        Dicetak oleh sistem dashboard admin Rumah BUMN Banjarmasin.
    </footer>
</body>
</html>
