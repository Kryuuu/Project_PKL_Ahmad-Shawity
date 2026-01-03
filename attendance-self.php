<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/attendance-utils.php';
require_once __DIR__ . '/includes/timezone.php';

require_login();
$pdo = get_pdo();
$geofenceConfig = require __DIR__ . '/config/attendance.php';

$userId = $_SESSION['user_id'] ?? 0;
$username = current_username();
$role = current_user_role();

$statusOptions = [
    'hadir' => 'Hadir',
    'izin' => 'Izin',
    'sakit' => 'Sakit',
    'alpa' => 'Alpa',
];

$verificationLabels = [
    'pending' => 'Menunggu verifikasi admin',
    'approved' => 'Sudah disetujui',
    'rejected' => 'Ditolak admin',
];

$messages = [];
$errors = [];

$timezone = app_timezone();
$timezoneLabel = timezone_label($timezone);
auto_mark_alpa_for_missed_attendance($pdo, $timezone);
$now = new DateTime('now', $timezone);
$today = $now->format('Y-m-d');

$geofenceZones = [];
if (isset($geofenceConfig['zones']) && is_array($geofenceConfig['zones'])) {
    foreach ($geofenceConfig['zones'] as $zone) {
        if (!isset($zone['latitude'], $zone['longitude'])) {
            continue;
        }
        $lat = filter_var($zone['latitude'], FILTER_VALIDATE_FLOAT);
        $lon = filter_var($zone['longitude'], FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lon === false) {
            continue;
        }
        $zone['latitude'] = (float) $lat;
        $zone['longitude'] = (float) $lon;
        $zone['radius'] = isset($zone['radius']) ? (float) $zone['radius'] : null;
        $geofenceZones[] = $zone;
    }
}
$defaultRadius = isset($geofenceConfig['default_radius'])
    ? max(1.0, (float) $geofenceConfig['default_radius'])
    : 200.0;

/**
 * Hitung jarak Haversine dalam meter antara dua koordinat.
 */
function calculateDistanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $earthRadius = 6371000.0;
    $lat1Rad = deg2rad($lat1);
    $lat2Rad = deg2rad($lat2);
    $deltaLat = deg2rad($lat2 - $lat1);
    $deltaLon = deg2rad($lon2 - $lon1);

    $a = sin($deltaLat / 2) ** 2 + cos($lat1Rad) * cos($lat2Rad) * sin($deltaLon / 2) ** 2;
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

    return $earthRadius * $c;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formAction = $_POST['attendance_action'] ?? 'checkin';

    if ($formAction === 'checkout') {
        $todayCheckStmt = $pdo->prepare('SELECT id, status, check_out_at FROM staff_attendance WHERE user_id = :user_id AND attendance_date = :date LIMIT 1');
        $todayCheckStmt->execute([
            ':user_id' => $userId,
            ':date' => $today,
        ]);
        $todayCheck = $todayCheckStmt->fetch(PDO::FETCH_ASSOC);

        if (!$todayCheck) {
            $errors[] = 'Belum ada absensi hari ini. Catat kehadiran sebelum checkout.';
        } elseif (!in_array($todayCheck['status'], ['hadir', 'izin', 'sakit', 'alpa'], true)) {
            $errors[] = 'Data absensi hari ini tidak valid.';
        } elseif (!empty($todayCheck['check_out_at'])) {
            $errors[] = 'Jam pulang sudah tercatat sebelumnya.';
        }

        $checkoutLocationRaw = trim((string) ($_POST['checkout_location'] ?? ''));
        $checkoutLocation = null;
        $checkoutLat = null;
        $checkoutLon = null;
        $matchedZone = null;
        $requiresPresence = false;

        if ($checkoutLocationRaw !== '') {
            $coords = array_map('trim', explode(',', $checkoutLocationRaw));
            if (count($coords) === 2) {
                $lat = filter_var($coords[0], FILTER_VALIDATE_FLOAT);
                $lon = filter_var($coords[1], FILTER_VALIDATE_FLOAT);
                if ($lat !== false && $lon !== false && $lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180) {
                    $checkoutLat = (float) $lat;
                    $checkoutLon = (float) $lon;
                    $checkoutLocation = sprintf('%.6f,%.6f', $checkoutLat, $checkoutLon);
                }
            }
        }

        if ($requiresPresence && $checkoutLocation !== null) {
            if (empty($geofenceZones)) {
                $errors[] = 'Konfigurasi lokasi kantor tidak tersedia. Hubungi admin sebelum checkout.';
            } else {
                $nearestDistance = null;
                foreach ($geofenceZones as $zone) {
                    $radius = $zone['radius'] ?? $defaultRadius;
                    $distance = calculateDistanceMeters(
                        $zone['latitude'],
                        $zone['longitude'],
                        (float) $checkoutLat,
                        (float) $checkoutLon
                    );
                    if ($nearestDistance === null || $distance < $nearestDistance) {
                        $nearestDistance = $distance;
                    }
                    if ($distance <= $radius) {
                        $matchedZone = $zone;
                        break;
                    }
                }
                if ($matchedZone === null) {
                    $errors[] = 'Checkout gagal: lokasi Anda berada di luar area kantor (jarak sekitar ' . number_format((float) ($nearestDistance ?? 0), 0) . ' m).';
                }
            }
        }

        if (empty($errors)) {
            $updateCheckout = $pdo->prepare('UPDATE staff_attendance SET check_out_at = NOW(), updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $updateCheckout->execute([':id' => $todayCheck['id']]);

            $logStmt = $pdo->prepare('INSERT INTO staff_attendance_logs (user_id, attendance_id, status, notes, location, recorded_at)
                VALUES (:user_id, :attendance_id, :status, :notes, :location, NOW())');
            $logStmt->execute([
                ':user_id' => $userId,
                ':attendance_id' => $todayCheck['id'],
                ':status' => $todayCheck['status'],
                ':notes' => 'Checkout dicatat otomatis pada ' . $now->format('d F Y H:i') . ' ' . $timezoneLabel . '.',
                ':location' => $checkoutLocation,
            ]);

            $messages[] = 'Jam pulang berhasil dicatat pada ' . $now->format('d F Y H:i') . ' ' . $timezoneLabel . '.';
        }
    } else {
        $status = $_POST['status'] ?? 'hadir';
        $notes = trim($_POST['notes'] ?? '');
        $location = trim($_POST['location'] ?? '');

        if (!in_array($status, array_keys($statusOptions), true)) {
            $errors[] = 'Status absensi tidak valid.';
        }

        $requiresPresenceValidation = false;

        $hour = (int) $now->format('G');
        if ($hour < 5 || $hour > 22) {
            $errors[] = 'Absensi hanya dapat dicatat antara pukul 05.00 hingga 22.00 ' . $timezoneLabel . '.';
        }

        $matchedZone = null;
        $normalizedLocation = null;
        $locationLatitude = null;
        $locationLongitude = null;

        if ($location !== '') {
            $coords = array_map('trim', explode(',', $location));
            if (count($coords) === 2) {
                $lat = filter_var($coords[0], FILTER_VALIDATE_FLOAT);
                $lon = filter_var($coords[1], FILTER_VALIDATE_FLOAT);
                if ($lat !== false && $lon !== false && $lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180) {
                    $locationLatitude = (float) $lat;
                    $locationLongitude = (float) $lon;
                    $normalizedLocation = sprintf('%.6f,%.6f', $locationLatitude, $locationLongitude);
                }
            }
        }

        // Geofence validation nonaktif

        if (empty($errors)) {
            $lastLogStmt = $pdo->prepare('SELECT recorded_at FROM staff_attendance_logs WHERE user_id = :user_id ORDER BY recorded_at DESC LIMIT 1');
            $lastLogStmt->execute([':user_id' => $userId]);
            $lastLog = $lastLogStmt->fetch(PDO::FETCH_ASSOC);
            if ($lastLog) {
                $lastTime = new DateTime($lastLog['recorded_at'], $timezone);
                $diff = $now->getTimestamp() - $lastTime->getTimestamp();
                if ($diff < 60) {
                    $errors[] = 'Absensi hanya dapat dilakukan satu kali setiap 1 menit untuk mencegah kecurangan.';
                }
            }
        }

        if (empty($errors)) {
            $locationToStore = $normalizedLocation;

            $stmt = $pdo->prepare('INSERT INTO staff_attendance (user_id, attendance_date, status, notes, check_in_at, location)
                VALUES (:user_id, :date, :status, :notes, NOW(), :location)
                ON DUPLICATE KEY UPDATE 
                    status = VALUES(status),
                    notes = VALUES(notes),
                    check_in_at = NOW(),
                    location = VALUES(location),
                    verification_status = \'pending\',
                    verified_by = NULL,
                    verified_at = NULL,
                    verification_notes = NULL,
                    updated_at = CURRENT_TIMESTAMP');
            $stmt->execute([
                ':user_id' => $userId,
                ':date' => $today,
                ':status' => $status,
                ':notes' => $notes !== '' ? $notes : null,
                ':location' => $locationToStore ?? null,
            ]);

            $attendanceIdStmt = $pdo->prepare('SELECT id FROM staff_attendance WHERE user_id = :user_id AND attendance_date = :date LIMIT 1');
            $attendanceIdStmt->execute([
                ':user_id' => $userId,
                ':date' => $today,
            ]);
            $attendanceId = (int) ($attendanceIdStmt->fetchColumn() ?: 0);

            $logStmt = $pdo->prepare('INSERT INTO staff_attendance_logs (user_id, attendance_id, status, notes, location, recorded_at)
                VALUES (:user_id, :attendance_id, :status, :notes, :location, NOW())');
            $logStmt->execute([
                ':user_id' => $userId,
                ':attendance_id' => $attendanceId ?: null,
                ':status' => $status,
                ':notes' => $notes !== '' ? $notes : null,
                ':location' => $locationToStore ?? null,
            ]);

            $successMessage = 'Absensi "' . ($statusOptions[$status] ?? ucfirst($status)) . '" berhasil disimpan pada ' . $now->format('d F Y H:i') . ' ' . $timezoneLabel . '.';
            // Geofence verifikasi dinonaktifkan
            $successMessage .= ' Status absensi menunggu verifikasi admin.';
            $messages[] = $successMessage;
        }
    }
}

$todayStmt = $pdo->prepare('SELECT status, notes, check_in_at, check_out_at, location, updated_at, verification_status, verification_notes, verified_at FROM staff_attendance WHERE user_id = :user_id AND attendance_date = :date LIMIT 1');
$todayStmt->execute([
    ':user_id' => $userId,
    ':date' => $today,
]);
$todayRecord = $todayStmt->fetch(PDO::FETCH_ASSOC);

$historyStmt = $pdo->prepare('SELECT attendance_date, status, notes, check_in_at, check_out_at, location, verification_status, verification_notes, verified_at FROM staff_attendance WHERE user_id = :user_id ORDER BY attendance_date DESC LIMIT 14');
$historyStmt->execute([':user_id' => $userId]);
$history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

function safe(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

?>
<?php require_once __DIR__ . '/includes/view-header.php'; ?>

<?php if (!empty($messages)): ?>
    <div class="flex-col flex gap-2 mb-4">
        <?php foreach ($messages as $message): ?>
            <div style="background: rgba(34,197,94,0.15); color: #4ade80; border: 1px solid rgba(34,197,94,0.3); padding: 1rem; border-radius: 12px;">
                <?= safe($message) ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="flex-col flex gap-2 mb-4">
        <?php foreach ($errors as $error): ?>
            <div style="background: rgba(248,113,113,0.15); color: #f87171; border: 1px solid rgba(248,113,113,0.3); padding: 1rem; border-radius: 12px;">
                <?= safe($error) ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    
    <!-- Form Absensi -->
    <div class="glass" style="padding: 2rem;">
        <h2 style="margin-top: 0; font-family: var(--font-display);">Form Absensi</h2>
        <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1.5rem;">
            Tanggal: <strong style="color: var(--color-primary);"><?= safe($now->format('d F Y')) ?></strong>
        </p>

        <form method="post" action="attendance-self.php" id="absen-form" class="flex-col flex gap-4">
            <input type="hidden" name="attendance_action" value="checkin">
            <div>
                <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Status Kehadiran</label>
                <select name="status" required style="width: 100%;">
                    <?php foreach ($statusOptions as $key => $label): ?>
                        <option value="<?= safe($key) ?>" <?= $todayRecord && $todayRecord['status'] === $key ? 'selected' : '' ?>><?= safe($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="display: block; margin-bottom: 0.5rem; font-size: 0.9rem;">Catatan (Opsional)</label>
                <textarea name="notes" placeholder="Contoh: Izin terlambat karena hujan..." rows="3" style="width: 100%;"><?= safe($todayRecord['notes'] ?? '') ?></textarea>
            </div>
            <input type="hidden" name="location" id="location">
            
            <button type="submit" class="btn btn-primary w-full" style="justify-content: center; margin-top: 0.5rem;">
                📍 Simpan Absensi
            </button>
            <small style="display: block; text-align: center; color: var(--text-muted); font-size: 0.75rem; margin-top: 0.5rem;">
                Koordinat lokasi Anda akan dicatat otomatis.
            </small>
        </form>
    </div>

    <!-- Status Hari Ini -->
    <div>
    <?php if ($todayRecord): ?>
        <?php
            $todayVerificationStatus = $todayRecord['verification_status'] ?? 'pending';
            $todayVerificationLabel = $verificationLabels[$todayVerificationStatus] ?? 'Menunggu verifikasi';
            $statusLabel = $statusOptions[$todayRecord['status']] ?? ucfirst($todayRecord['status']);
        ?>
        <div class="glass" style="padding: 2rem; border-left: 4px solid var(--color-primary);">
             <div class="flex justify-between items-start mb-4">
                <div>
                    <h3 style="margin: 0; font-family: var(--font-display); font-size: 1.2rem;">Status Hari Ini</h3>
                    <div style="font-size: 0.85rem; color: var(--text-muted); margin-top: 0.3rem;">Check-in: <?= safe(format_timezone_datetime($todayRecord['check_in_at'] ?? null, $timezone)) ?></div>
                </div>
                <span style="padding: 0.3rem 0.8rem; border-radius: 99px; font-weight: 700; font-size: 0.8rem; background: rgba(59,130,246,0.2); color: #60a5fa;">
                    <?= safe($statusLabel) ?>
                </span>
             </div>

             <div style="background: rgba(0,0,0,0.2); padding: 1rem; border-radius: 12px; margin-bottom: 1.5rem;">
                <div class="flex justify-between mb-2">
                    <span style="font-size: 0.85rem; color: var(--text-muted);">Verifikasi:</span>
                    <span style="font-size: 0.85rem; font-weight: 600; color: <?= $todayVerificationStatus === 'approved' ? '#4ade80' : ($todayVerificationStatus === 'rejected' ? '#f87171' : '#fbbf24') ?>">
                        <?= safe($todayVerificationLabel) ?>
                    </span>
                </div>
                <div class="flex justify-between mb-2">
                    <span style="font-size: 0.85rem; color: var(--text-muted);">Lokasi:</span>
                    <span style="font-size: 0.85rem;"><?= safe($todayRecord['location'] ?? '-') ?></span>
                </div>
                <div class="flex justify-between">
                    <span style="font-size: 0.85rem; color: var(--text-muted);">Jam Pulang:</span>
                    <span style="font-size: 0.85rem;"><?= safe(format_timezone_datetime($todayRecord['check_out_at'] ?? null, $timezone)) ?></span>
                </div>
             </div>

             <?php if (($todayRecord['status'] ?? '') === 'hadir' && empty($todayRecord['check_out_at'])): ?>
                <form method="post" action="attendance-self.php">
                    <input type="hidden" name="attendance_action" value="checkout">
                    <input type="hidden" name="checkout_location" id="checkout-location">
                    <button type="submit" class="btn btn-ghost w-full" style="justify-content: center; border: 1px solid #fbbf24; color: #fbbf24;">
                        👋 Catat Jam Pulang (Checkout)
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="glass flex items-center justify-center" style="padding: 2rem; height: 100%; min-height: 200px; text-align: center;">
            <div>
                <div style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;">📅</div>
                <p style="color: var(--text-muted);">Anda belum melakukan absensi hari ini.</p>
            </div>
        </div>
    <?php endif; ?>
    </div>
</div>

<!-- Riwayat Absensi -->
<div class="glass" style="padding: 2rem; margin-top: 2rem;">
    <h2 style="margin-top: 0; font-family: var(--font-display); margin-bottom: 1.5rem;">Riwayat Absensi Terakhir</h2>
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: separate; border-spacing: 0 0.5rem;">
            <thead>
                <tr style="text-align: left; color: var(--text-muted); font-size: 0.8rem; text-transform: uppercase;">
                    <th style="padding: 0.75rem;">Tanggal</th>
                    <th style="padding: 0.75rem;">Status</th>
                    <th style="padding: 0.75rem;">Verifikasi</th>
                    <th style="padding: 0.75rem;">Check-in / Out</th>
                    <th style="padding: 0.75rem;">Ket</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($history)): ?>
                    <tr><td colspan="5" style="text-align: center; padding: 2rem; color: var(--text-muted);">Belum ada riwayat.</td></tr>
                <?php else: ?>
                    <?php foreach ($history as $row): ?>
                        <tr style="background: rgba(255,255,255,0.02);">
                            <td style="padding: 0.75rem; border-radius: 12px 0 0 12px; font-weight: 600;">
                                <?= safe($row['attendance_date']) ?>
                            </td>
                            <td style="padding: 0.75rem;">
                                <span style="font-size: 0.8rem; padding: 0.2rem 0.6rem; border-radius: 99px; background: rgba(255,255,255,0.1);">
                                    <?= safe($statusOptions[$row['status']] ?? ucfirst($row['status'])) ?>
                                </span>
                            </td>
                            <td style="padding: 0.75rem; font-size: 0.85rem;">
                                <?php 
                                    $rStatus = $row['verification_status'] ?? 'pending';
                                    $rColor = $rStatus === 'approved' ? '#4ade80' : ($rStatus === 'rejected' ? '#f87171' : '#fbbf24');
                                ?>
                                <span style="color: <?= $rColor ?>; font-weight: 600;">
                                    <?= safe($verificationLabels[$rStatus] ?? $rStatus) ?>
                                </span>
                            </td>
                            <td style="padding: 0.75rem; font-size: 0.85rem;">
                                <div>In: <?= safe(format_timezone_datetime($row['check_in_at'] ?? null, $timezone)) ?></div>
                                <div style="color: var(--text-muted);">Out: <?= safe(format_timezone_datetime($row['check_out_at'] ?? null, $timezone)) ?></div>
                            </td>
                            <td style="padding: 0.75rem; border-radius: 0 12px 12px 0; color: var(--text-muted); font-size: 0.85rem;">
                                <?= safe($row['notes'] ?? '-') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function captureLocation() {
    const locationInput = document.getElementById('location');
    const checkoutLocationInput = document.getElementById('checkout-location');
    
    if (!navigator.geolocation || (!locationInput && !checkoutLocationInput)) {
        return;
    }

    const applyCoords = (lat, lon) => {
        const formatted = lat.toFixed(6) + ',' + lon.toFixed(6);
        if (locationInput) locationInput.value = formatted;
        if (checkoutLocationInput) checkoutLocationInput.value = formatted;
    };

    navigator.geolocation.getCurrentPosition(
        (position) => {
            const { latitude, longitude } = position.coords;
            applyCoords(latitude, longitude);
        },
        (err) => {
            console.warn('Geolocation failed:', err);
            // Optional: Notify user they need to enable location
        },
        { enableHighAccuracy: true, timeout: 5000, maximumAge: 300000 }
    );
})();
</script>

<?php require_once __DIR__ . '/includes/view-footer.php'; ?>
