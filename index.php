
<?php
session_start();

require_once __DIR__ . '/config/koneksi.php';

$database = new Database();
$error = '';

// BASE URL OTOMATIS LOCALHOST DAN HOSTING
$baseProject = rtrim(
    str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])),
    '/'
);

$baseProject = ($baseProject === '' || $baseProject === '/')
    ? '/'
    : $baseProject . '/';

$base = htmlspecialchars($baseProject, ENT_QUOTES, 'UTF-8');

// CEK SESSION
if (isset($_SESSION['login']) && $_SESSION['login'] === true) {

    if (($_SESSION['role'] ?? '') === 'admin') {
        header('Location: ' . $baseProject . 'admin/dashboard.php');
        exit;
    }

    if (($_SESSION['role'] ?? '') === 'mahasiswa') {
        header('Location: ' . $baseProject . 'mahasiswa/dashboard.php');
        exit;
    }
}

// PROSES LOGIN
if (isset($_POST['login'])) {

    $nim = trim($_POST['nim'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($nim === '' || $password === '') {

        $error = 'NIM dan password wajib diisi!';

    } else {

        try {

            // Menggunakan koneksi dari Database
            $pdo = $database->getConnection();

            $stmt = $pdo->prepare(
                "SELECT * FROM users WHERE nim = :nim LIMIT 1"
            );

            $stmt->execute([
                ':nim' => $nim
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && hash_equals($user['password'], md5($password))) {

                $role = strtolower($user['role']);

                if (!in_array($role, ['admin', 'mahasiswa'], true)) {

                    $error = 'Role pengguna tidak dikenali!';

                } else {

                    session_regenerate_id(true);

                    $_SESSION['login'] = true;
                    $_SESSION['id_user'] = $user['id_user'];
                    $_SESSION['nama'] = $user['nama_lengkap'];
                    $_SESSION['nim'] = $user['nim'];
                    $_SESSION['role'] = $role;
                    $_SESSION[$role] = true;

                    if ($role === 'admin') {
                        header('Location: ' . $baseProject . 'admin/dashboard.php');
                    } else {
                        header('Location: ' . $baseProject . 'mahasiswa/dashboard.php');
                    }

                    exit;
                }

            } else {

                $error = 'NIM atau password salah!';

            }

        } catch (Throwable $e) {

            error_log($e->getMessage());

            $error = 'Terjadi kesalahan saat login. Silakan coba lagi.';
        }
    }
}
?>

<!doctype html>
<html lang="id">

<head>

    <meta charset="utf-8">

    <title>Login | SMART KAS MAHASISWA</title>

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta
        name="description"
        content="Sistem Informasi Kas Mahasiswa"
    >

    <!-- FONT ADMINLTE -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css"
        crossorigin="anonymous"
    >

    <!-- OVERLAY SCROLLBARS -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css"
        crossorigin="anonymous"
    >

    <!-- BOOTSTRAP ICONS -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        crossorigin="anonymous"
    >

    <!-- ADMINLTE CSS -->
    <link
        rel="stylesheet"
        href="<?= $base ?>assets/css/adminlte.css"
    >

</head>

<body class="login-page bg-body-secondary">

    <div class="login-box">

        <div class="card card-outline card-primary">

            <div class="card-header">

                <a
                    href="<?= $base ?>index.php"
                    class="link-dark text-center link-offset-2 link-opacity-100 link-opacity-50-hover"
                >

                    <h1 class="mb-0">
                        <b>SMART KAS</b>
                        <br>
                        <span class="fs-4">MAHASISWA</span>
                    </h1>

                </a>

            </div>

            <div class="card-body login-card-body">

                <p class="login-box-msg">
                    Silakan login untuk masuk ke sistem kas mahasiswa
                </p>

                <?php if ($error !== '') : ?>

                    <div class="alert alert-danger" role="alert">

                        <i class="bi bi-exclamation-circle-fill"></i>

                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>

                    </div>

                <?php endif; ?>


                <form action="" method="post">

                    <!-- INPUT NIM -->
                    <div class="input-group mb-3">

                        <div class="form-floating">

                            <input
                                id="loginNim"
                                type="text"
                                name="nim"
                                class="form-control"
                                placeholder="NIM"
                                value="<?= htmlspecialchars($_POST['nim'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >

                            <label for="loginNim">
                                NIM
                            </label>

                        </div>

                        <div class="input-group-text">
                            <span class="bi bi-person"></span>
                        </div>

                    </div>


                    <!-- INPUT PASSWORD -->
                    <div class="input-group mb-3">

                        <div class="form-floating">

                            <input
                                id="loginPassword"
                                type="password"
                                name="password"
                                class="form-control"
                                placeholder="Password"
                                required
                            >

                            <label for="loginPassword">
                                Password
                            </label>

                        </div>

                        <div class="input-group-text">
                            <span class="bi bi-lock-fill"></span>
                        </div>

                    </div>


                    <!-- TOMBOL LOGIN -->
                    <div class="row">

                        <div class="col-8 d-inline-flex align-items-center">

                            <div class="form-check">

                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    value="1"
                                    id="remember"
                                >

                                <label
                                    class="form-check-label"
                                    for="remember"
                                >
                                    Ingat saya
                                </label>

                            </div>

                        </div>

                        <div class="col-4">

                            <div class="d-grid gap-2">

                                <button
                                    type="submit"
                                    name="login"
                                    value="1"
                                    class="btn btn-primary"
                                >
                                    Login
                                </button>

                            </div>

                        </div>

                    </div>

                </form>


                <!-- LINK REGISTER -->
                <p class="mb-0 mt-3 text-center">

                    Belum punya akun?

                    <a href="<?= $base ?>register.php">
                        Register
                    </a>

                </p>


                <p class="mb-0 mt-3 text-center">

                    <small>
                        Sistem Informasi Kas Mahasiswa
                    </small>

                </p>

            </div>

        </div>

    </div>


    <!-- JAVASCRIPT ADMINLTE -->

    <script
        src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js"
        crossorigin="anonymous"
    ></script>

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        crossorigin="anonymous"
    ></script>

    <script src="<?= $base ?>assets/js/adminlte.js"></script>

</body>

</html>
