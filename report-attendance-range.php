<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/timezone.php';

require_admin();
$pdo = get_pdo();

$startInput = $_GET['start'] ?? date('Y-m-01');
$endInput = $_GET['end'] ?? date('Y-m-t');

$isValidDate = static function (string $value): bool {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
};

if (!$isValidDate($startInput)) {
    $startInput = date('Y-m-01');
}
if (!$isValidDate($endInput)) {
    $endInput = date('Y-m-t');
}

$startDate = new DateTime($startInput);
$endDate = new DateTime($endInput);
if ($endDate < $startDate) {
    $endDate = clone $startDate;
}

$label = trim($_GET['label'] ?? '');
if ($label === '') {
    $label = 'Periode ' . $startDate->format('d F Y') . ' - ' . $endDate->format('d F Y');
}

$statusOptions = [
    'hadir' => 'Hadir',
    'izin' => 'Izin',
    'sakit' => 'Sakit',
    'alpa' => 'Alpa',
];

$attendanceStmt = $pdo->prepare('
    SELECT a.id,
           u.username,
           u.role,
           a.attendance_date,
           a.status,
           a.notes,
           a.check_in_at,
           a.check_out_at,
           a.location,
           a.verification_status,
           a.verification_notes,
           a.verified_at
    FROM staff_attendance a
    JOIN users u ON u.id = a.user_id
    WHERE a.attendance_date BETWEEN :start AND :end
      AND a.verification_status = \'approved\'
    ORDER BY a.attendance_date ASC, u.username ASC
');
$attendanceStmt->execute([
    ':start' => $startDate->format('Y-m-d'),
    ':end' => $endDate->format('Y-m-d'),
]);
$attendanceRows = $attendanceStmt->fetchAll(PDO::FETCH_ASSOC);

$summaryStmt = $pdo->prepare('
    SELECT u.username, a.status, COUNT(*) AS total
    FROM staff_attendance a
    JOIN users u ON u.id = a.user_id
    WHERE a.attendance_date BETWEEN :start AND :end
      AND a.verification_status = \'approved\'
    GROUP BY u.username, a.status
    ORDER BY u.username ASC
');
$summaryStmt->execute([
    ':start' => $startDate->format('Y-m-d'),
    ':end' => $endDate->format('Y-m-d'),
]);
$summary = [];
while ($row = $summaryStmt->fetch(PDO::FETCH_ASSOC)) {
    $summary[$row['username']][$row['status']] = (int) $row['total'];
}

$timezone = app_timezone();
$timezoneLabel = timezone_label($timezone);
$generatedAt = new DateTime('now', $timezone);

function safe(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Absensi Staff | Rumah BUMN Banjarmasin</title>
    <script src="assets/js/timezone.js" defer></script>
    <style>
        :root { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; }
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
            grid-template-columns: repeat(auto-fit,minmax(220px,1fr));
        }
        .summary-card {
            border: 1px solid #cbd5f5;
            border-radius: 14px;
            padding: 1rem 1.2rem;
            background: #ffffff;
        }
        .summary-card h3 { margin: 0; font-size: 1rem; }
        .summary-card ul { margin: .6rem 0 0; padding: 0; list-style: none; display: grid; gap: .35rem; font-size: .88rem; color: #475569; }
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
        .status-badge {
            display: inline-flex;
            padding: .25rem .6rem;
            border-radius: 999px;
            font-size: .78rem;
            background: rgba(59,130,246,.12);
            color: #1d4ed8;
            text-transform: uppercase;
            letter-spacing: .08em;
        }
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
        @page {
            margin: 16mm;
        }
    </style>
</head>
<body>
    <header>
        <div class="identity">
            <img src="assets/png/rumah-bumn.png" alt="Rumah BUMN Banjarmasin">
            <strong>Rumah BUMN Banjarmasin</strong>
            <span>Laporan Absensi Staff</span>
        </div>
        <div class="print-meta">
            <div>Tanggal Cetak: <?= safe($generatedAt->format('d F Y H:i')) ?> <?= safe($timezoneLabel) ?></div>
            <div>Periode: <?= safe($label) ?></div>
            <div>Total Catatan: <?= number_format(count($attendanceRows)) ?></div>
        </div>
    </header>

    <div class="print-actions">
        <button type="button" onclick="window.print()">Cetak Laporan</button>
        <button type="button" onclick="window.close()">Tutup</button>
    </div>

    <section>
        <h2>Ringkasan Status</h2>
        <div class="summary-grid">
            <?php if (empty($summary)): ?>
                <div class="summary-card">
                    <h3>Belum ada data absensi</h3>
                    <p style="margin:.4rem 0 0;">Tidak ada data pada periode yang dipilih.</p>
                </div>
            <?php else: ?>
                <?php foreach ($summary as $username => $statuses): ?>
                    <div class="summary-card">
                        <h3><?= safe($username) ?></h3>
                        <ul>
                            <?php foreach ($statusOptions as $key => $statusLabel): ?>
                                <li><?= safe($statusLabel) ?>: <?= $statuses[$key] ?? 0 ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <section>
        <h2>Detail Absensi</h2>
        <p style="margin-top:-.5rem;color:#475569;font-size:.9rem;">Data berikut sudah diverifikasi admin pada periode yang dipilih.</p>
        <table>
            <thead>
                <tr>
                    <th style="width:45px;">No</th>
                    <th>Tanggal</th>
                    <th>Nama</th>
                    <th>Status</th>
                    <th>Verifikasi Admin</th>
                    <th>Check-in</th>
                    <th>Check-out</th>
                    <th>Lokasi</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($attendanceRows)): ?>
                    <tr>
                        <td colspan="9" style="text-align:center;padding:1.5rem;">Belum ada data absensi.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($attendanceRows as $index => $row): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= safe($row['attendance_date']) ?></td>
                            <td><?= safe($row['username']) ?></td>
                            <td><span class="status-badge"><?= safe($statusOptions[$row['status']] ?? ucfirst($row['status'])) ?></span></td>
                            <td>
                                <div>Diverifikasi: <?= safe(format_timezone_datetime($row['verified_at'] ?? null, $timezone)) ?></div>
                                <div>Catatan admin: <?= safe($row['verification_notes'] ?? '-') ?></div>
                            </td>
                            <td>
                                <?= safe(format_timezone_datetime($row['check_in_at'] ?? null, $timezone)) ?>
                            </td>
                            <td>
                                <?= safe(format_timezone_datetime($row['check_out_at'] ?? null, $timezone)) ?>
                            </td>
                            <td><?= safe($row['location'] ?? '-') ?></td>
                            <td><?= safe($row['notes'] ?? '-') ?></td>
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
