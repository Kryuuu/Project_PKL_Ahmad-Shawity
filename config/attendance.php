<?php
declare(strict_types=1);

/**
 * Konfigurasi geofencing untuk absensi staff.
 * Gunakan radius dalam meter. Jika radius tidak ditentukan pada suatu zona,
 * nilai default_radius akan digunakan.
 */
return [
    'default_radius' => 200,
    'zones' => [
        [
            'name' => 'Rumah BUMN Banjarmasin',
            'latitude' => -3.320618,
            'longitude' => 114.590927,
            'radius' => 150,
        ],
        [
            'name' => 'Workshop & Training Center',
            'latitude' => -3.321845,
            'longitude' => 114.592104,
            'radius' => 120,
        ],
    ],
];
