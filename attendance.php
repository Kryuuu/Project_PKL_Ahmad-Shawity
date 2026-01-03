<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/attendance-utils.php';

require_admin();
$pdo = get_pdo();
$timezone = new DateTimeZone('Asia/Makassar'); 
auto_mark_alpa_for_missed_attendance($pdo, $timezone);

$verificationOptions = [
    'pending' => 'Menunggu verifikasi',
    'approved' => 'Disetujui',
    'rejected' => 'Ditolak',
];

$statusOptions = [
    'hadir' => 'Hadir',
    'izin' => 'Izin',
    'sakit' => 'Sakit',
    'alpa' => 'Alpa',
];

$sanitizeRedirect = static function (?string $value): string {
    $default = 'attendance.php';
    if (!is_string($value) || $value === '' || !str_starts_with($value, '/')) {
        return $default;
    }
    return $value;
};

$currentUrl = $sanitizeRedirect($_SERVER['REQUEST_URI'] ?? null);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['attendance_action'], $_POST['attendance_id'])) {
    $action = $_POST['attendance_action'];
    $attendanceId = (int) ($_POST['attendance_id'] ?? 0);
    $redirectTarget = $sanitizeRedirect($_POST['redirect'] ?? $currentUrl);

    $flash = [
        'type' => 'error',
        'message' => 'Permintaan verifikasi tidak valid.',
    ];

    if ($attendanceId > 0 && $action === 'update_status') {
        $newStatus = $_POST['new_status'] ?? '';
        $statusNotes = trim((string) ($_POST['status_notes'] ?? ''));

        if (!array_key_exists($newStatus, $statusOptions)) {
            $flash = ['type' => 'error', 'message' => 'Status absensi tidak valid.'];
        } else {
            try {
                $attendanceCheckStmt = $pdo->prepare('SELECT id, user_id FROM staff_attendance WHERE id = :id LIMIT 1');
                $attendanceCheckStmt->execute([':id' => $attendanceId]);
                $attendanceRow = $attendanceCheckStmt->fetch(PDO::FETCH_ASSOC);

                if (!$attendanceRow) {
                    $flash = ['type' => 'error', 'message' => 'Data absensi tidak ditemukan.'];
                } else {
                    $noteValue = $statusNotes !== '' ? $statusNotes : ('Status diperbarui admin menjadi ' . ($statusOptions[$newStatus] ?? $newStatus) . '.');

                    $updateStatusStmt = $pdo->prepare('UPDATE staff_attendance SET status = :status, verification_status = \'approved\', verified_by = :verified_by, verified_at = NOW(), verification_notes = :notes, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
                    $updateStatusStmt->execute([
                        ':status' => $newStatus,
                        ':verified_by' => $_SESSION['user_id'] ?? null,
                        ':notes' => $noteValue,
                        ':id' => $attendanceId,
                    ]);

                    $logStmt = $pdo->prepare('INSERT INTO staff_attendance_logs (user_id, attendance_id, status, notes, location, recorded_at) VALUES (:user_id, :attendance_id, :status, :notes, NULL, NOW())');
                    $logStmt->execute([
                        ':user_id' => (int) $attendanceRow['user_id'],
                        ':attendance_id' => $attendanceId,
                        ':status' => $newStatus,
                        ':notes' => $noteValue,
                    ]);

                    $flash = ['type' => 'success', 'message' => 'Status absensi berhasil diperbarui.'];
                }
            } catch (Throwable $updateStatusException) {
                error_log('[Attendance] Gagal memperbarui status: ' . $updateStatusException->getMessage());
                $flash = ['type' => 'error', 'message' => 'Gagal memperbarui status.'];
            }
        }
    } elseif ($attendanceId > 0 && in_array($action, ['approve', 'reject', 'reset'], true)) {
        $notesInput = trim((string) ($_POST['verification_notes'] ?? ''));
        $newStatus = match($action) {
            'approve' => 'approved',
            'reject' => 'rejected',
            'reset' => 'pending',
        };

        $verifiedBy = null;
        $verifiedAt = null;
        $notesValue = null;

        if ($action === 'approve' || $action === 'reject') {
            $verifiedBy = $_SESSION['user_id'] ?? null;
            $verifiedAt = (new DateTime('now', $timezone))->format('Y-m-d H:i:s');
            $notesValue = $notesInput !== '' ? $notesInput : null;
        }

        $stmt = $pdo->prepare('UPDATE staff_attendance SET verification_status = :status, verified_by = :verified_by, verified_at = :verified_at, verification_notes = :notes, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([
            ':status' => $newStatus,
            ':verified_by' => $verifiedBy,
            ':verified_at' => $verifiedAt,
            ':notes' => $notesValue,
            ':id' => $attendanceId,
        ]);

        if ($stmt->rowCount() > 0) {
            $flash = [
                'type' => 'success',
                'message' => match ($action) {
                    'approve' => 'Absensi berhasil disetujui.',
                    'reject' => 'Absensi telah ditolak.',
                    default => 'Status verifikasi dikembalikan menjadi pending.',
                },
            ];
        } else {
            $flash = ['type' => 'error', 'message' => 'Data absensi tidak ditemukan atau tidak berubah.'];
        }
    }

    $_SESSION['attendance_flash'] = $flash;
    header('Location: ' . $redirectTarget);
    exit;
}

$flashMessage = $_SESSION['attendance_flash'] ?? null;
unset($_SESSION['attendance_flash']);

$view = $_GET['view'] ?? 'month';
$view = in_array($view, ['day', 'week', 'month'], true) ? $view : 'month';

$today = new DateTime('now', $timezone);
$rangeLabel = '';
$printActions = [];

if ($view === 'day') {
    $selectedDay = $_GET['day'] ?? $today->format('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDay)) $selectedDay = $today->format('Y-m-d');
    $startDate = $selectedDay;
    $endDate = $selectedDay;
    $selectedDayDate = DateTime::createFromFormat('Y-m-d', $selectedDay, $timezone) ?: clone $today;
    $dayLabel = 'Harian ' . $selectedDayDate->format('d F Y');
    
    $weekStartDate = (clone $selectedDayDate)->modify('monday this week');
    $weekEndDate = (clone $weekStartDate)->modify('+6 days');
    
    $printActions[] = ['label' => 'Cetak Harian', 'href' => 'report-attendance-range.php?start=' . urlencode($startDate) . '&end=' . urlencode($endDate) . '&label=' . urlencode($dayLabel)];
} elseif ($view === 'week') {
    $weekStartInput = $_GET['week_start'] ?? $today->format('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStartInput)) $weekStartInput = $today->format('Y-m-d');
    $weekStartDate = new DateTime($weekStartInput, $timezone);
    $weekStartDate->modify('monday this week');
    $startDate = $weekStartDate->format('Y-m-d');
    $weekEndDate = (clone $weekStartDate)->modify('+6 days');
    $endDate = $weekEndDate->format('Y-m-d');
    $rangeLabel = 'Minggu ' . $weekStartDate->format('d F Y') . ' - ' . $weekEndDate->format('d F Y');
    $printActions[] = ['label' => 'Cetak Mingguan', 'href' => 'report-attendance-range.php?start=' . urlencode($startDate) . '&end=' . urlencode($endDate) . '&label=' . urlencode($rangeLabel)];
} else {
    $selectedMonth = isset($_GET['month']) ? max(1, min(12, (int) $_GET['month'])) : (int) $today->format('n');
    $selectedYear = isset($_GET['year']) ? max(2000, (int) $_GET['year']) : (int) $today->format('Y');
    $startDate = sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);
    $endDate = date('Y-m-t', strtotime($startDate));
    $printActions[] = ['label' => 'Cetak Bulanan', 'href' => 'report-attendance.php?month=' . $selectedMonth . '&year=' . $selectedYear];
}

$selectedMonth = $selectedMonth ?? (int)$today->format('n');
$selectedYear = $selectedYear ?? (int)$today->format('Y');
$weekStartString = ($weekStartDate ?? (clone $today)->modify('monday this week'))->format('Y-m-d');
$selectedDay = $selectedDay ?? $today->format('Y-m-d');

$attendanceStmt = $pdo->prepare('
    SELECT a.id, a.user_id, u.username, u.role, a.attendance_date, a.status, a.notes, a.check_in_at, a.check_out_at, a.location, a.updated_at,
        a.verification_status, a.verified_by, a.verified_at, a.verification_notes
    FROM staff_attendance a
    JOIN users u ON u.id = a.user_id
    WHERE a.attendance_date BETWEEN :start AND :end
    ORDER BY a.attendance_date DESC, u.username ASC
');
$attendanceStmt->execute([':start' => $startDate, ':end' => $endDate]);
$attendanceRows = $attendanceStmt->fetchAll(PDO::FETCH_ASSOC);

$summaryStmt = $pdo->prepare('
    SELECT u.username, a.status, COUNT(*) AS total
    FROM staff_attendance a
    JOIN users u ON u.id = a.user_id
    WHERE a.attendance_date BETWEEN :start AND :end AND a.verification_status = \'approved\'
    GROUP BY u.username, a.status
    ORDER BY u.username ASC
');
$summaryStmt->execute([':start' => $startDate, ':end' => $endDate]);
$summary = [];
while ($row = $summaryStmt->fetch(PDO::FETCH_ASSOC)) {
    $summary[$row['username']][$row['status']] = (int) $row['total'];
}

$currentUsername = current_username();
$currentRole = current_user_role();

require_once __DIR__ . '/includes/view-header.php'; 
?>

<div class="glass" style="padding: 2rem; margin-bottom: 2rem;">
    <div class="flex-col md:flex-row flex justify-between items-start md:items-center gap-4">
        <div>
            <h2 class="text-gradient" style="font-size: 2rem; margin: 0;">Kelola Absensi</h2>
            <p style="margin: 0.5rem 0 0; color: var(--text-muted); font-size: 0.95rem;">
                Verifikasi dan pantau kehadiran staff.
            </p>
        </div>
        
        <div class="flex flex-wrap gap-3 items-center">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <div class="p-1 rounded-lg" style="background: rgba(255,255,255,0.05); border: 1px solid var(--glass-border);">
                    <select name="view" onchange="this.form.submit()" style="background: transparent; border: none; padding: 0.5rem; color: #fff; cursor: pointer;">
                        <option value="month" <?= $view === 'month' ? 'selected' : '' ?>>Bulanan</option>
                        <option value="week" <?= $view === 'week' ? 'selected' : '' ?>>Mingguan</option>
                        <option value="day" <?= $view === 'day' ? 'selected' : '' ?>>Harian</option>
                    </select>
                </div>
                
                <?php if ($view === 'month'): ?>
                     <div class="flex gap-2">
                        <select name="month" onchange="this.form.submit()">
                            <?php for($m=1; $m<=12; $m++): ?>
                                <option value="<?= $m ?>" <?= $m === $selectedMonth ? 'selected' : '' ?>><?= DateTime::createFromFormat('!m', (string)$m)->format('F') ?></option>
                            <?php endfor; ?>
                        </select>
                        <select name="year" onchange="this.form.submit()">
                             <?php for($y=2024; $y<=date('Y'); $y++): ?>
                                 <option value="<?= $y ?>" <?= $y === $selectedYear ? 'selected' : '' ?>><?= $y ?></option>
                             <?php endfor; ?>
                        </select>
                     </div>
                <?php elseif ($view === 'week'): ?>
                    <input type="date" name="week_start" value="<?= $weekStartString ?>" onchange="this.form.submit()">
                <?php else: ?>
                    <input type="date" name="day" value="<?= $selectedDay ?>" onchange="this.form.submit()">
                <?php endif; ?>
            </form>

            <?php foreach ($printActions as $action): ?>
                <a href="<?= htmlspecialchars($action['href']) ?>" target="_blank" class="btn btn-ghost" style="padding: 0.6rem 1rem; gap: 0.5rem;">
                    🖨️ <span class="hidden md:inline"><?= htmlspecialchars($action['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if ($flashMessage): ?>
    <div style="padding: 1rem; border-radius: var(--radius-sm); margin-bottom: 2rem; font-weight: 500; border: 1px solid <?= $flashMessage['type'] === 'success' ? 'rgba(34,197,94,0.3)' : 'rgba(239,68,68,0.3)' ?>;
        <?= $flashMessage['type'] === 'success' ? 'background: rgba(34,197,94,0.1); color: #4ade80;' : 'background: rgba(239,68,68,0.1); color: #f87171;' ?>">
        <?= htmlspecialchars($flashMessage['message']) ?>
    </div>
<?php endif; ?>

<div class="glass" style="padding: 0;">
    <div style="padding: 1.5rem; border-bottom: 1px solid var(--glass-border);">
        <h3 style="margin: 0; font-family: var(--font-display); font-size: 1.25rem;">Data Absensi</h3>
    </div>
    
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr style="text-align: left; background: rgba(255,255,255,0.02); color: var(--text-muted); font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.05em;">
                    <th style="padding: 1rem 1.5rem;">Waktu</th>
                    <th style="padding: 1rem 1.5rem;">Staff</th>
                    <th style="padding: 1rem 1.5rem;">Status</th>
                    <th style="padding: 1rem 1.5rem;">Verifikasi</th>
                    <th style="padding: 1rem 1.5rem;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($attendanceRows)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 4rem; color: var(--text-muted);">
                            <div style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;">📅</div>
                            Tidak ada data absensi untuk periode ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($attendanceRows as $row): ?>
                        <tr style="border-bottom: 1px solid var(--glass-border); transition: background 0.2s;">
                            <td style="padding: 1rem 1.5rem; vertical-align: top;">
                                <div style="font-weight: 600; color: var(--text-main);"><?= (new DateTime($row['attendance_date']))->format('d M Y') ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.25rem; display: flex; align-items: center; gap: 0.5rem;">
                                    <span style="background: rgba(255,255,255,0.1); padding: 2px 6px; border-radius: 4px;">In: <?= $row['check_in_at'] ? (new DateTime($row['check_in_at']))->format('H:i') : '-' ?></span>
                                    <?php if($row['check_out_at']): ?>
                                        <span style="background: rgba(255,255,255,0.1); padding: 2px 6px; border-radius: 4px;">Out: <?= (new DateTime($row['check_out_at']))->format('H:i') ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="padding: 1rem 1.5rem; vertical-align: top;">
                                <div class="flex items-center gap-3">
                                    <div style="min-width: 36px; height: 36px; background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary)); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; color: white; font-size: 0.9rem; box-shadow: 0 2px 8px rgba(0,0,0,0.2);">
                                        <?= strtoupper(substr($row['username'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div style="font-weight: 600;"><?= htmlspecialchars($row['username']) ?></div>
                                        <div style="font-size: 0.75rem; color: var(--text-muted); letter-spacing: 0.02em;"><?= strtoupper($row['role']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td style="padding: 1rem 1.5rem; vertical-align: top;">
                                <?php
                                $statusColors = [
                                    'hadir' => ['bg' => 'rgba(59,130,246,0.15)', 'text' => '#60a5fa'],
                                    'izin' => ['bg' => 'rgba(245,158,11,0.15)', 'text' => '#fbbf24'],
                                    'sakit' => ['bg' => 'rgba(236,72,153,0.15)', 'text' => '#f472b6'],
                                    'alpa' => ['bg' => 'rgba(239,68,68,0.15)', 'text' => '#f87171'],
                                ];
                                $sc = $statusColors[$row['status']] ?? ['bg' => 'rgba(255,255,255,0.1)', 'text' => '#cbd5e1'];
                                ?>
                                <span style="display: inline-block; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 700; background: <?= $sc['bg'] ?>; color: <?= $sc['text'] ?>;">
                                    <?= $statusOptions[$row['status']] ?? $row['status'] ?>
                                </span>
                                <?php if ($row['notes']): ?>
                                    <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.5rem; font-style: italic; background: rgba(0,0,0,0.2); padding: 0.5rem; border-radius: 8px;">
                                        "<?= htmlspecialchars($row['notes']) ?>"
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 1rem 1.5rem; vertical-align: top;">
                                <?php
                                $vStatus = $row['verification_status'];
                                $vConfig = match($vStatus) {
                                    'approved' => ['icon' => '✅', 'color' => '#4ade80', 'text' => 'Disetujui'],
                                    'rejected' => ['icon' => '❌', 'color' => '#f87171', 'text' => 'Ditolak'],
                                    default    => ['icon' => '⏳', 'color' => '#facc15', 'text' => 'Pending']
                                };
                                ?>
                                <div style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.9rem; font-weight: 600; color: <?= $vConfig['color'] ?>">
                                    <span><?= $vConfig['icon'] ?></span>
                                    <span><?= $vConfig['text'] ?></span>
                                </div>
                                <?php if ($row['verified_by']): ?>
                                    <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.25rem; padding-left: 1.5rem;">
                                        by Admin #<?= $row['verified_by'] ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 1rem 1.5rem; vertical-align: top;">
                                <form method="post" class="flex flex-wrap gap-2 items-start">
                                    <input type="hidden" name="attendance_id" value="<?= $row['id'] ?>">
                                    <input type="hidden" name="redirect" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
                                    
                                    <?php if ($vStatus === 'pending'): ?>
                                        <button type="submit" name="attendance_action" value="approve" class="btn" style="padding: 0.4rem 0.8rem; font-size: 0.8rem; background: rgba(74, 222, 128, 0.1); color: #4ade80; border: 1px solid rgba(74, 222, 128, 0.2);">
                                            Terima
                                        </button>
                                        <button type="submit" name="attendance_action" value="reject" class="btn" style="padding: 0.4rem 0.8rem; font-size: 0.8rem; background: rgba(248, 113, 113, 0.1); color: #f87171; border: 1px solid rgba(248, 113, 113, 0.2);">
                                            Tolak
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" name="attendance_action" value="reset" class="btn btn-ghost" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">
                                            Reset
                                        </button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="glass" style="padding: 0; margin-top: 2rem;">
    <div style="padding: 1.5rem; border-bottom: 1px solid var(--glass-border);">
        <h3 style="font-family: var(--font-display); margin: 0; font-size: 1.25rem;">Ringkasan Periode Ini</h3>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4" style="padding: 1.5rem;">
        <?php foreach ($summary as $user => $stats): ?>
            <div style="background: rgba(255,255,255,0.03); border-radius: var(--radius-sm); padding: 1.25rem; border: 1px solid var(--glass-border); transition: transform 0.2s; position: relative; overflow: hidden;">
                <div style="position: absolute; top: 0; left: 0; width: 100%; height: 4px; background: linear-gradient(90deg, var(--accent-primary), var(--accent-secondary));"></div>
                
                <strong style="display: block; font-size: 1.1rem; margin-bottom: 1rem; color: white;"><?= htmlspecialchars((string) $user) ?></strong>
                <div class="flex flex-col gap-2">
                    <?php 
                    $totalUser = 0;
                    foreach ($stats as $s => $c) {
                        $totalUser += $c;
                        echo "<div class='flex justify-between text-muted' style='font-size: 0.9rem;'><span>" . ($statusOptions[$s]??$s) . "</span> <span style='color: white; font-weight: 600;'>$c</span></div>";
                    }
                    ?>
                    <div style="height: 1px; background: rgba(255,255,255,0.1); margin: 0.5rem 0;"></div>
                    <div class="flex justify-between" style="font-weight: 700; color: var(--accent-secondary);"><span>Total</span> <span><?= $totalUser ?></span></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>
