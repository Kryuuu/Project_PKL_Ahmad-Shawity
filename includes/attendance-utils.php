<?php

declare(strict_types=1);

/**
 * Tandai otomatis status alpa bagi pengguna yang tidak melakukan absensi
 * sampai batas jam yang ditentukan.
 *
 * @param PDO $pdo
 * @param DateTimeZone $timezone
 * @param int $deadlineHour Jam batas absensi dalam format 0-23 (default 22/WITA).
 */
function auto_mark_alpa_for_missed_attendance(PDO $pdo, DateTimeZone $timezone, int $deadlineHour = 17): void
{
    static $hasExecuted = false;
    if ($hasExecuted) {
        return;
    }
    $hasExecuted = true;

    try {
        $now = new DateTime('now', $timezone);
        $todayLabel = $now->format('Y-m-d');

        $candidateDates = [];
        $yesterday = (clone $now)->modify('-1 day')->format('Y-m-d');
        if ($yesterday !== $todayLabel) {
            $candidateDates[] = $yesterday;
        }
        if ((int) $now->format('G') >= $deadlineHour) {
            $candidateDates[] = $todayLabel;
        }

        $candidateDates = array_values(array_unique(array_filter($candidateDates)));
        if (empty($candidateDates)) {
            return;
        }

        $sql = <<<SQL
            INSERT INTO staff_attendance (user_id, attendance_date, status, notes, check_in_at, check_out_at, location, verification_status, verified_by, verified_at, verification_notes)
            SELECT u.id, :attendance_date, 'alpa', :notes, :check_in_at, :check_out_at, NULL, 'approved', NULL, :verified_at, :verification_notes
            FROM users u
            WHERE u.role = 'staff'
              AND NOT EXISTS (
                  SELECT 1
                  FROM staff_attendance s
                  WHERE s.user_id = u.id
                    AND s.attendance_date = :attendance_date
              )
        SQL;

        $stmt = $pdo->prepare($sql);
        foreach ($candidateDates as $dateString) {
            if ($dateString === $todayLabel && (int) $now->format('G') < $deadlineHour) {
                continue;
            }

            $deadlineDateTime = DateTime::createFromFormat(
                'Y-m-d H:i:s',
                sprintf('%s %02d:00:00', $dateString, $deadlineHour),
                $timezone
            );
            if ($deadlineDateTime === false) {
                $deadlineDateTime = new DateTime($dateString . ' 22:00:00', $timezone);
            }
            $deadlineStamp = $deadlineDateTime->format('Y-m-d H:i:s');

            $stmt->execute([
                ':attendance_date' => $dateString,
                ':notes' => 'Otomatis: tidak mengisi absensi sebelum batas waktu',
                ':check_in_at' => $deadlineStamp,
                ':check_out_at' => $deadlineStamp,
                ':verified_at' => $deadlineStamp,
                ':verification_notes' => 'Ditandai alpa otomatis oleh sistem',
            ]);
        }
    } catch (Throwable $autoAttendanceException) {
        error_log('[Attendance] Auto alpa gagal: ' . $autoAttendanceException->getMessage());
    }
}
