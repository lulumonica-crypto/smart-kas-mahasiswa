
<?php
session_start();
require_once __DIR__ . '/config/koneksi.php';

$database = new Database();
$pdo = $database->getConnection();

// Otomatis menyesuaikan folder localhost dan hosting
$folder = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$baseProject = ($folder === '/' || $folder === '.')
    ? '/'
    : rtrim($folder, '/') . '/';

// Jika sudah login, arahkan sesuai role
if (!empty($_SESSION['login'])) {
    if ($_SESSION['role'] === 'admin') {
        header("Location: " . $baseProject . "admin/dashboard.php");
    } else {
        header("Location: " . $baseProject . "mahasiswa/dashboard.php");
    }
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nim = trim($_POST['nim'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($nim === '' || $password === '') {
        $error = 'NIM dan password wajib diisi.';
    } else {
        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM users WHERE nim = :nim LIMIT 1"
            );
            $stmt->execute(['nim' => $nim]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            $valid = false;

            if ($user) {
                $storedPassword = $user['password'];

                if (password_verify($password, $storedPassword)) {
                    $valid = true;
                } elseif (hash_equals($storedPassword, md5($password))) {
                    $valid = true;
                }
            }

            if ($valid) {
                session_regenerate_id(true);

                $_SESSION['login'] = true;
                $_SESSION['id_user'] = $user['id_user'];
                $_SESSION['nama'] = $user['nama_lengkap'];
                $_SESSION['nim'] = $user['nim'];
                $_SESSION['role'] = $user['role'];
                $_SESSION[$user['role']] = true;

                if ($user['role'] === 'admin') {
                    header("Location: " . $baseProject . "admin/dashboard.php");
                } else {
                    header("Location: " . $baseProject . "mahasiswa/dashboard.php");
                }
                exit;
            } else {
                $error = 'NIM atau password salah.';
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = 'Terjadi kesalahan. Silakan coba kembali.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | SMART KAS MAHASISWA</title>

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css">

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.3.0/styles/overlayscrollbars.min.css">

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="<?= htmlspecialchars($baseProject) ?>assets/css/adminlte.css">
</head>

<body class="login-page bg-body-secondary">

<div class="login-box">
    <div class="card card-outline card-primary">

        <div class="card-header text-center">
            <a href="<?= htmlspecialchars($baseProject) ?>"
               class="h1 text-decoration-none">
                <b>SMART KAS</b><br>
                <span class="fw-light">MAHASISWA</span>
            </a>
        </div>

        <div class="card-body login-card-body">

            <p class="login-box-msg">
                Silakan login ke akun Anda
            </p>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <div class="input-group mb-3">
                    <input type="text"
                           name="nim"
                           class="form-control"
                           placeholder="NIM"
                           required>

                    <div class="input-group-text">
                        <span class="bi bi-person"></span>
                    </div>
                </div>

                <div class="input-group mb-3">
                    <input type="password"
                           name="password"
                           class="form-control"
                           placeholder="Password"
                           required>

                    <div class="input-group-text">
                        <span class="bi bi-lock"></span>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <button type="submit"
                                class="btn btn-primary w-100">
                            Login
                        </button>
                    </div>
                </div>

            </form>

            <p class="mt-3 mb-0 text-center">
                Belum punya akun?
                <a href="<?= htmlspecialchars($baseProject) ?>register.php">
                    Register
                </a>
            </p>

        </div>
    </div>

    <p class="text-center mt-3">
        Sistem Informasi Kas Mahasiswa
    </p>
</div>

<script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.3.0/browser/overlayscrollbars.browser.es6.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= htmlspecialchars($baseProject) ?>assets/js/adminlte.js"></script>

</body>
</html>
