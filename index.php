<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/attendance-utils.php';

require_login();
$pdo = get_pdo();

$datasets = [
  'users' => ['label' => 'User Terdaftar', 'suffix' => 'akun', 'icon' => '👤'],
  'staff_attendance' => ['label' => 'Catatan Absensi', 'suffix' => 'entri', 'icon' => '🗓️'],
  'staff_attendance_logs' => ['label' => 'Log Absensi', 'suffix' => 'log', 'icon' => '🧾'],
  'user_login_logs' => ['label' => 'Log Login', 'suffix' => 'log', 'icon' => '🔐'],
  'finance_transactions' => ['label' => 'Transaksi Keuangan', 'suffix' => 'transaksi', 'icon' => '💸'],
  'finance_categories' => ['label' => 'Kategori Keuangan', 'suffix' => 'kategori', 'icon' => '🏷️'],
];

$totals = [];
$datasetErrors = [];
foreach ($datasets as $table => $meta) {
  try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM {$table}");
    $totals[$table] = (int) $stmt->fetchColumn();
  } catch (Throwable $datasetException) {
    $totals[$table] = 0;
    $datasetErrors[$table] = $datasetException->getMessage();
    error_log('[RumahBUMN] Gagal menghitung data ' . $table . ': ' . $datasetException->getMessage());
  }
}

$statusLabels = [
  'hadir' => 'Hadir',
  'izin' => 'Izin',
  'sakit' => 'Sakit',
  'alpa' => 'Alpa',
];

$verificationLabels = [
  'pending' => 'Menunggu verifikasi',
  'approved' => 'Disetujui admin',
  'rejected' => 'Ditolak admin',
];

$timezone = new DateTimeZone('Asia/Makassar');
auto_mark_alpa_for_missed_attendance($pdo, $timezone);
$today = new DateTime('now', $timezone);
$todayDate = $today->format('Y-m-d');
$weekStartDate = (clone $today)->modify('monday this week')->format('Y-m-d');
$weekEndDate = (clone $today)->modify('sunday this week')->format('Y-m-d');

$todayStatusCounts = array_fill_keys(array_keys($statusLabels), 0);
$todayTotalAttendance = 0;
$weekAttendanceCount = 0;
$todayPendingVerifications = 0;
$recentAttendanceLogs = [];
$attendanceDataError = null;

try {
  $todayStmt = $pdo->prepare("SELECT status, COUNT(*) AS total FROM staff_attendance WHERE attendance_date = :date AND verification_status = 'approved' GROUP BY status");
  $todayStmt->execute([':date' => $todayDate]);
  while ($row = $todayStmt->fetch(PDO::FETCH_ASSOC)) {
    $status = $row['status'];
    $count = (int) $row['total'];
    if (array_key_exists($status, $todayStatusCounts)) {
      $todayStatusCounts[$status] = $count;
      $todayTotalAttendance += $count;
    }
  }

  $weekStmt = $pdo->prepare("SELECT COUNT(*) FROM staff_attendance WHERE attendance_date BETWEEN :start AND :end AND verification_status = 'approved'");
  $weekStmt->execute([
    ':start' => $weekStartDate,
    ':end' => $weekEndDate,
  ]);
  $weekAttendanceCount = (int) $weekStmt->fetchColumn();

  $pendingTodayStmt = $pdo->prepare("SELECT COUNT(*) FROM staff_attendance WHERE attendance_date = :date AND verification_status = 'pending'");
  $pendingTodayStmt->execute([':date' => $todayDate]);
  $todayPendingVerifications = (int) $pendingTodayStmt->fetchColumn();

  $recentAttendanceStmt = $pdo->query(
    "SELECT a.attendance_date, a.status, a.notes, a.check_in_at, a.verification_status, a.verification_notes, a.verified_at, u.username
     FROM staff_attendance a
     JOIN users u ON u.id = a.user_id
     ORDER BY a.attendance_date DESC, a.updated_at DESC
     LIMIT 6"
  );
  $recentAttendanceLogs = $recentAttendanceStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $attendanceException) {
  $attendanceDataError = $attendanceException->getMessage();
  error_log('[RumahBUMN] Gagal memuat data absensi: ' . $attendanceException->getMessage());
}

$sortedStatusPreview = $todayStatusCounts;
arsort($sortedStatusPreview);
$topStatusKey = key($sortedStatusPreview);
$topStatusLabel = $topStatusKey !== null ? ($statusLabels[$topStatusKey] ?? ucfirst((string) $topStatusKey)) : null;

$weekRangeLabel = sprintf(
  '%s - %s',
  (new DateTime($weekStartDate, $timezone))->format('d M'),
  (new DateTime($weekEndDate, $timezone))->format('d M Y')
);

function format_wita_datetime(?string $value, DateTimeZone $tz): string
{
  if (!$value) return '-';
  try {
    $dt = new DateTime($value);
    $dt->setTimezone($tz);
    return $dt->format('d M Y H:i');
  } catch (Throwable $e) {
    return $value;
  }
}

$username = $_SESSION['username'] ?? 'Administrator';
$role = current_user_role();

// START VIEW
require_once __DIR__ . '/includes/view-header.php'; 
?>

<!-- Stats Grid -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
  <?php foreach ($datasets as $key => $data): ?>
    <div class="glass" style="padding: 1.5rem; position: relative; overflow: hidden;">
        <div style="position: absolute; right: -10px; top: -10px; font-size: 5rem; opacity: 0.1; transform: rotate(15deg);">
            <?= $data['icon'] ?>
        </div>
        <div class="flex items-center gap-4">
            <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(255,255,255,0.1); display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                <?= $data['icon'] ?>
            </div>
            <div>
                <small style="color: var(--text-muted); text-transform: uppercase; letter-spacing: 1px; font-size: 0.7rem; font-weight: 700;"><?= $data['label'] ?></small>
                <div class="text-gradient" style="font-size: 1.8rem; line-height: 1.2;">
                    <?= number_format($totals[$key] ?? 0) ?>
                </div>
            </div>
        </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Main Dashboard Content -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    
    <!-- Attendance Overview (Left Column - 2 Spans) -->
    <div style="grid-column: span 2;" class="flex-col flex gap-4">
        
        <!-- Today's Attendance -->
        <div class="glass" style="padding: 2rem;">
            <div class="flex justify-between items-center mb-6">
                <div>
                    <h3 style="margin:0; font-family: var(--font-display);">Today's Attendance</h3>
                    <p style="margin:0; font-size: 0.9rem; color: var(--text-muted);"><?= (new DateTime($todayDate))->format('l, d F Y') ?></p>
                </div>
                <div style="background: rgba(59, 130, 246, 0.15); color: #60a5fa; padding: 0.5rem 1rem; border-radius: 20px; font-weight: 700;">
                    <?= $todayTotalAttendance ?> Checked In
                </div>
            </div>

            <!-- Attendance Status Pills -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <?php foreach ($todayStatusCounts as $status => $count): ?>
                    <div style="background: rgba(255,255,255,0.03); border-radius: 16px; padding: 1rem; border: 1px solid var(--glass-border);">
                        <span style="display: block; font-size: 0.8rem; color: var(--text-muted); text-transform: uppercase; margin-bottom: 0.25rem;"><?= $statusLabels[$status] ?? $status ?></span>
                        <strong style="font-size: 1.5rem; color: white;"><?= $count ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Recent Logs Table -->
        <div class="glass" style="padding: 2rem;">
            <div class="flex justify-between items-center mb-6">
                 <h3 style="margin:0; font-family: var(--font-display);">Recent Live Logs</h3>
                 <a href="attendance.php" class="btn btn-ghost" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;">View All</a>
            </div>
            
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: separate; border-spacing: 0 0.5rem;">
                    <thead>
                        <tr style="text-align: left; color: var(--text-muted); font-size: 0.85rem; text-transform: uppercase;">
                            <th style="padding: 0.5rem 1rem;">Time</th>
                            <th style="padding: 0.5rem 1rem;">User</th>
                            <th style="padding: 0.5rem 1rem;">Status</th>
                            <th style="padding: 0.5rem 1rem;">Verification</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentAttendanceLogs)): ?>
                            <tr><td colspan="4" style="text-align: center; padding: 2rem; color: var(--text-muted);">No logs available yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentAttendanceLogs as $log): ?>
                                <tr style="background: rgba(255,255,255,0.02); transition: background 0.2s;">
                                    <td style="padding: 1rem; border-radius: 12px 0 0 12px;">
                                        <?= format_wita_datetime($log['check_in_at'] ?? $log['attendance_date'], $timezone) ?>
                                    </td>
                                    <td style="padding: 1rem; font-weight: 600;">
                                        <div class="flex items-center gap-2">
                                            <div style="width: 24px; height: 24px; background: linear-gradient(135deg, #a855f7, #ec4899); border-radius: 50%;"></div>
                                            <?= htmlspecialchars($log['username']) ?>
                                        </div>
                                    </td>
                                    <td style="padding: 1rem;">
                                        <span style="padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.75rem; font-weight: 700; background: rgba(255,255,255,0.1);">
                                            <?= $statusLabels[$log['status']] ?? $log['status'] ?>
                                        </span>
                                    </td>
                                    <td style="padding: 1rem; border-radius: 0 12px 12px 0;">
                                         <?php 
                                            $vStatus = $log['verification_status'];
                                            $vColor = match($vStatus) {
                                                'approved' => '#4ade80',
                                                'rejected' => '#f87171',
                                                default => '#facc15'
                                            };
                                         ?>
                                         <span style="color: <?= $vColor ?>; font-size: 0.8rem; font-weight: 600;">
                                            <?= ucfirst($vStatus) ?>
                                         </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Quick Actions & Warnings (Right Column) -->
    <div class="flex-col flex gap-4">
        
        <!-- Quick Actions Panel -->
        <div class="glass" style="padding: 2rem; background: linear-gradient(160deg, rgba(20,20,25,0.8), rgba(168, 85, 247, 0.05));">
            <h3 style="margin-top: 0; font-family: var(--font-display);">Quick Actions</h3>
            <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1.5rem;">Shortcuts for common management tasks.</p>
            
            <div class="flex-col flex gap-2">
                <a href="attendance.php" class="btn btn-ghost w-full" style="justify-content: flex-start; background: rgba(255,255,255,0.03);">
                    📝 Verifikasi Absensi
                    <?php if ($todayPendingVerifications > 0): ?>
                        <span style="margin-left: auto; background: #eab308; color: black; padding: 2px 8px; border-radius: 10px; font-size: 0.7rem; font-weight: 800;"><?= $todayPendingVerifications ?></span>
                    <?php endif; ?>
                </a>
                <a href="report-attendance.php" class="btn btn-ghost w-full" style="justify-content: flex-start; background: rgba(255,255,255,0.03);">
                    🖨️ Cetak Laporan Bulanan
                </a>
                <a href="manage.php" class="btn btn-ghost w-full" style="justify-content: flex-start; background: rgba(255,255,255,0.03);">
                    🔧 Kelola Sistem
                </a>
            </div>
        </div>

        <!-- Weekly Summary -->
        <div class="glass" style="padding: 2rem; text-align: center;">
            <div style="font-size: 3rem; font-weight: 800; line-height: 1;" class="text-gradient animate-float">
                <?= $weekAttendanceCount ?>
            </div>
            <p style="margin: 0.5rem 0 0; color: white; font-weight: 600;">Total Kehadiran Minggu Ini</p>
            <p style="margin: 0; font-size: 0.8rem; color: var(--text-muted);"><?= $weekRangeLabel ?></p>
        </div>

        <!-- System Status -->
        <div style="padding: 1.5rem; border-radius: 20px; border: 1px dashed var(--glass-border); color: var(--text-muted); font-size: 0.85rem; text-align: center;">
             <p style="margin:0;">System Online • v2.0 Gen Z</p>
             <p style="margin:0.2rem 0 0; opacity: 0.6;">Server Time: <?= date('H:i') ?> WITA</p>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>
