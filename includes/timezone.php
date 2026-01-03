<?php
declare(strict_types=1);

/**
 * Resolve the most appropriate timezone based on client hints.
 *
 * Priority order:
 * 1. Explicit ?tz= query parameter (if valid)
 * 2. rb_timezone cookie populated via browser detection
 * 3. Cloudflare header (HTTP_CF_TIMEZONE) when available
 * 4. Session cache from previous resolution
 * 5. Default Asia/Makassar
 */
function app_timezone(): DateTimeZone
{
    static $resolvedTz = null;
    if ($resolvedTz instanceof DateTimeZone) {
        return $resolvedTz;
    }

    $candidates = [];

    if (!empty($_GET['tz']) && is_string($_GET['tz'])) {
        $candidates[] = $_GET['tz'];
    }

    if (!empty($_COOKIE['rb_timezone'])) {
        $candidates[] = $_COOKIE['rb_timezone'];
    }

    if (!empty($_SERVER['HTTP_CF_TIMEZONE'])) {
        $candidates[] = $_SERVER['HTTP_CF_TIMEZONE'];
    }

    if (!empty($_SESSION['app_timezone'])) {
        $candidates[] = $_SESSION['app_timezone'];
    }

    foreach ($candidates as $candidate) {
        if (!is_string($candidate)) {
            continue;
        }
        $candidate = trim($candidate);
        if ($candidate === '') {
            continue;
        }
        if (in_array($candidate, timezone_identifiers_list(), true)) {
            $_SESSION['app_timezone'] = $candidate;
            $resolvedTz = new DateTimeZone($candidate);
            return $resolvedTz;
        }
    }

    $_SESSION['app_timezone'] = 'Asia/Makassar';
    $resolvedTz = new DateTimeZone('Asia/Makassar');
    return $resolvedTz;
}

/**
 * Determine the timezone used when storing timestamps in the database.
 * Can be overridden via RB_STORAGE_TZ env/server variables.
 */
function app_storage_timezone(): DateTimeZone
{
    static $storageTz = null;
    if ($storageTz instanceof DateTimeZone) {
        return $storageTz;
    }

    $candidates = [];

    if (!empty($_ENV['RB_STORAGE_TZ'])) {
        $candidates[] = $_ENV['RB_STORAGE_TZ'];
    }

    if (!empty($_SERVER['RB_STORAGE_TZ'])) {
        $candidates[] = $_SERVER['RB_STORAGE_TZ'];
    }

    // Server default is assumed to be WIB/Jakarta when nothing else is provided.
    $candidates[] = 'Asia/Jakarta';

    $iniTimezone = ini_get('date.timezone');
    if (is_string($iniTimezone) && $iniTimezone !== '') {
        $candidates[] = $iniTimezone;
    }

    $defaultTimezone = date_default_timezone_get();
    if (is_string($defaultTimezone) && $defaultTimezone !== '') {
        $candidates[] = $defaultTimezone;
    }

    $candidates[] = 'UTC';

    foreach ($candidates as $candidate) {
        if (!is_string($candidate)) {
            continue;
        }
        $candidate = trim($candidate);
        if ($candidate === '') {
            continue;
        }
        try {
            $storageTz = new DateTimeZone($candidate);
            return $storageTz;
        } catch (Throwable) {
            continue;
        }
    }

    return new DateTimeZone('UTC');
}

function timezone_label(DateTimeZone $timezone): string
{
    return match ($timezone->getName()) {
        'Asia/Makassar' => 'WITA',
        'Asia/Jakarta' => 'WIB',
        'Asia/Jayapura' => 'WIT',
        default => $timezone->getName(),
    };
}

/**
 * Format a timestamp coming from the storage timezone into the target timezone.
 */
function format_timezone_datetime(
    ?string $value,
    DateTimeZone $displayTimezone,
    string $format = 'd M Y H:i',
    bool $appendLabel = true
): string {
    if ($value === null || $value === '') {
        return '-';
    }

    try {
        $storageTimezone = app_storage_timezone();
        $dt = DateTime::createFromFormat('Y-m-d H:i:s', $value, $storageTimezone);
        if (!$dt) {
            $dt = new DateTime($value, $storageTimezone);
        }
        if ($displayTimezone->getName() !== $storageTimezone->getName()) {
            $dt->setTimezone($displayTimezone);
        }
        $formatted = $dt->format($format);
        if ($appendLabel) {
            $formatted .= ' ' . timezone_label($displayTimezone);
        }
        return $formatted;
    } catch (Throwable) {
        return $value;
    }
}
