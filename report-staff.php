<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/timezone.php';

require_admin();
$pdo = get_pdo();

// --- Fetch Staff Data ---
$staffStmt = $pdo->query("SELECT username, role, created_at FROM users ORDER BY role DESC, username ASC");
$staffMembers = $staffStmt->fetchAll(PDO::FETCH_ASSOC);

// --- Fetch Intern Data ---
// Order by newest applications first
$internStmt = $pdo->query("SELECT full_name, university, major, start_date, end_date, created_at FROM intern_applicants ORDER BY created_at DESC");
$interns = $internStmt->fetchAll(PDO::FETCH_ASSOC);


// --- Setup Display Data ---
$timezone = app_timezone();
$timezoneLabel = timezone_label($timezone);
$generatedAt = new DateTime('now', $timezone);

function safe(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Data Staff & Magang | Rumah BUMN Banjarmasin</title>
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
        .text-right { text-align: right; }
        .identity { display: grid; gap: .25rem; }
        .identity span { font-size: .95rem; color: #475569; }
        .print-meta { font-size: .9rem; color: #475569; }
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
            background: linear-gradient(135deg,#6366f1,#8b5cf6);
            color: #fff;
            font-weight: 600;
            cursor: pointer;
        }
        .print-actions button:nth-child(2) {
            background: #e2e8f0;
            color: #0f172a;
        }

        section { margin-top: 3rem; break-inside: avoid; }
        section h2 { 
            margin: 0 0 1rem; 
            font-size: 1.35rem; 
            border-left: 5px solid #6366f1;
            padding-left: 1rem;
            line-height: 1.2;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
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
        
        .role-badge {
            display: inline-flex;
            padding: .2rem .5rem;
            border-radius: 4px;
            font-size: .75rem;
            text-transform: uppercase;
            font-weight: 700;
            background: #e0e7ff;
            color: #4338ca;
        }
        .role-admin { background: #fce7f3; color: #be185d; }

        footer {
            margin-top: 2.5rem;
            font-size: .82rem;
            color: #64748b;
            text-align: right;
            border-top: 1px solid #e2e8f0;
            padding-top: 1rem;
        }
        
        @media print {
            body { padding: 12mm; background: #fff; }
            .print-actions { display: none; }
            header { border-bottom-width: 1px; }
            section { margin-top: 2rem; }
        }
        @page { margin: 16mm; }
    </style>
</head>
<body>
    <header>
        <div class="identity">
            <img src="assets/png/rumah-bumn.png" alt="Rumah BUMN Banjarmasin">
            <strong>Rumah BUMN Banjarmasin</strong>
            <span>Laporan Data Sumber Daya Manusia</span>
        </div>
        <div class="print-meta text-right">
            <div>Tanggal Cetak: <?= safe($generatedAt->format('d F Y H:i')) ?> <?= safe($timezoneLabel) ?></div>
            <div>Total Staff: <?= count($staffMembers) ?> | Total Magang: <?= count($interns) ?></div>
        </div>
    </header>

    <div class="print-actions">
        <button type="button" onclick="window.print()">Cetak Laporan</button>
        <button type="button" onclick="window.close()">Tutup</button>
    </div>

    <!-- STAFF SECTION -->
    <section>
        <h2>Staff & Administrator</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:40px;">No</th>
                    <th>Username / Nama</th>
                    <th style="width:120px;">Role</th>
                    <th style="width:180px;">Terdaftar Sejak</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($staffMembers as $index => $row): ?>
                    <tr>
                        <td><?= $index + 1 ?></td>
                        <td style="font-weight: 600;"><?= safe($row['username']) ?></td>
                        <td>
                            <span class="role-badge <?= $row['role'] === 'admin' ? 'role-admin' : '' ?>">
                                <?= safe($row['role']) ?>
                            </span>
                        </td>
                        <td><?= safe(date('d F Y', strtotime($row['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <!-- INTERN SECTION -->
    <section>
        <h2>Peserta Magang & Pendaftar</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:40px;">No</th>
                    <th>Nama Lengkap</th>
                    <th>Universitas / Institusi</th>
                    <th>Jurusan</th>
                    <th>Periode Magang</th>
                    <th style="width:140px;">Tanggal Daftar</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($interns)): ?>
                    <tr><td colspan="6" style="text-align:center;padding:1.5rem;">Belum ada data magang.</td></tr>
                <?php else: ?>
                    <?php foreach ($interns as $index => $row): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td style="font-weight: 600;"><?= safe($row['full_name']) ?></td>
                            <td><?= safe($row['university']) ?></td>
                            <td><?= safe($row['major']) ?></td>
                            <td>
                                <?php if ($row['start_date'] && $row['end_date']): ?>
                                    <?= safe(date('d/m/y', strtotime($row['start_date']))) ?> - <?= safe(date('d/m/y', strtotime($row['end_date']))) ?>
                                <?php else: ?>
                                    <span style="color: #94a3b8; font-style: italic;">Belum ditentukan</span>
                                <?php endif; ?>
                            </td>
                            <td><?= safe(date('d/m/Y', strtotime($row['created_at']))) ?></td>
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
