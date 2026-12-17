
<?php
session_start();

// Hapus semua data session
$_SESSION = [];

// Hapus cookie session
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Hapus session
session_destroy();

// Redirect otomatis ke halaman login
$baseProject = rtrim(
    str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])),
    '/'
);

$baseProject = ($baseProject === '') ? '/' : $baseProject . '/';

header("Location: " . $baseProject . "index.php");
exit;
