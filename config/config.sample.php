<?php
/**
 * Salin file ini menjadi config.php lalu sesuaikan.
 * JANGAN commit config.php ke repositori publik.
 */
return [
    'app_name' => 'Sistem Jastip',
    'debug'    => false,
    'base_url' => 'https://maujastipih.com',
    'db' => [
        // Produksi (shared hosting / VPS):
        'driver'   => 'mysql',
        'host'     => 'localhost',
        'port'     => 3306,
        'database' => 'nama_database',
        'username' => 'user_database',
        'password' => 'password_database',

        // Alternatif tanpa MySQL (otomatis dipakai bila driver = sqlite):
        // 'driver' => 'sqlite',
        // 'path'   => __DIR__ . '/../storage/db.sqlite',
    ],
];
