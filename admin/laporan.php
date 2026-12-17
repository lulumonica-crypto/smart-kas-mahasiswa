<?php
require_once __DIR__ . '/../config/koneksi.php';

/*
|--------------------------------------------------------------------------
| BASE URL OTOMATIS
|--------------------------------------------------------------------------
| Lokal   : /smart_kas_mahasiswa/
| Hosting : /
*/
$scriptDir = str_replace(
    '\\',
    '/',
    dirname($_SERVER['SCRIPT_NAME'])
);

$baseProject = rtrim(
    str_replace('\\', '/', dirname($scriptDir)),
    '/'
);

$baseProject = ($baseProject === '')
    ? '/'
    : $baseProject . '/';

$baseAdmin = $baseProject . 'admin/';

/*
|--------------------------------------------------------------------------
| KONEKSI DATABASE
|--------------------------------------------------------------------------
*/
$db = new Database();

/*
|--------------------------------------------------------------------------
| FUNGSI BANTU
|--------------------------------------------------------------------------
*/
if (!function_exists('aman')) {
    function aman($data) {
        return htmlspecialchars(
            (string)($data ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('rupiah')) {
    function rupiah($angka) {
        return 'Rp ' . number_format(
            (float)$angka,
            0,
            ',',
            '.'
        );
    }
}
