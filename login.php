
<?php
session_start();

require_once __DIR__ . '/config/koneksi.php';

$database = new Database();
$error = '';

// Jika sudah login, arahkan ke dashboard sesuai role
if (
    isset($_SESSION['login']) &&
    $_SESSION['login'] === true
) {
    if (($_SESSION['role'] ?? '') === 'admin') {
        header('Location: admin/dashboard.php');
        exit;
    }

    if (($_SESSION['role'] ?? '') === 'mahasiswa') {
        header('Location: mahasiswa/dashboard.php');
        exit;
    }
}

// Proses login
if (isset($_POST['login'])) {

    $nim = trim($_POST['nim'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($nim === '' || $password === '') {

        $error = 'NIM dan password wajib diisi!';

    } else {

        try {

            // Mengambil koneksi PDO
            $reflection = new ReflectionClass($database);
            $property = $reflection->getProperty('db');
            $property->setAccessible(true);
            $pdo = $property->getValue($database);

            // Login hanya berdasarkan NIM
            $stmt = $pdo->prepare(
                "SELECT * FROM users WHERE nim = :nim LIMIT 1"
            );

            $stmt->execute([
                ':nim' => $nim
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Memeriksa NIM dan password
            if ($user && md5($password) === $user['password']) {

                $role = strtolower($user['role']);

                if (!in_array($role, ['admin', 'mahasiswa'], true)) {

                    $error = 'Role pengguna tidak dikenali!';

                } else {

                    // Membuat session baru
                    session_regenerate_id(true);

                    $_SESSION['login'] = true;
                    $_SESSION['id_user'] = $user['id_user'];
                    $_SESSION['nama'] = $user['nama_lengkap'];
                    $_SESSION['nim'] = $user['nim'];
                    $_SESSION['role'] = $role;
                    $_SESSION[$role] = true;

                    // Redirect sesuai role
                    if ($role === 'admin') {

                        header('Location: admin/dashboard.php');
                        exit;

                    } else {

                        header('Location: mahasiswa/dashboard.php');
                        exit;

                    }
                }

            } else {

                $error = 'NIM atau password salah!';

            }

        } catch (PDOException $e) {

            $error = 'Terjadi kesalahan database!';

        } catch (Throwable $e) {

            $error = 'Terjadi kesalahan sistem!';

        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | SMART KAS MAHASISWA</title>

    <!-- ADMINLTE CSS -->
    <link rel="stylesheet" href="assets/css/adminlte.css">

    <!-- BOOTSTRAP ICONS -->
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

</head>

<body class="login-page bg-body-secondary">

<div class="login-box">

    <div class="card card-outline card-primary">

        <!-- HEADER -->
        <div class="card-header text-center">

            <a href="#" class="h1 text-decoration-none">
                <b>SMART KAS</b> MAHASISWA
            </a>

        </div>

        <!-- BODY -->
        <div class="card-body">

            <p class="login-box-msg">
                Silakan login untuk masuk ke sistem
            </p>

            <!-- PESAN ERROR -->
            <?php if ($error !== ''): ?>

                <div class="alert alert-danger">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>

            <?php endif; ?>

            <!-- FORM LOGIN -->
            <form action="" method="POST">

                <!-- INPUT NIM -->
                <div class="input-group mb-3">

                    <input
                        type="text"
                        name="nim"
                        class="form-control"
                        placeholder="Masukkan NIM"
                        value="<?= htmlspecialchars($_POST['nim'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        required
                        autofocus
                    >

                    <div class="input-group-text">
                        <span class="bi bi-person"></span>
                    </div>

                </div>

                <!-- INPUT PASSWORD -->
                <div class="input-group mb-3">

                    <input
                        type="password"
                        name="password"
                        class="form-control"
                        placeholder="Masukkan Password"
                        required
                    >

                    <div class="input-group-text">
                        <span class="bi bi-lock"></span>
                    </div>

                </div>

                <!-- BUTTON LOGIN -->
                <div class="row">

                    <div class="col-12">

                        <button
                            type="submit"
                            name="login"
                            class="btn btn-primary w-100"
                        >
                            <i class="bi bi-box-arrow-in-right me-1"></i>
                            Login
                        </button>

                    </div>

                </div>

            </form>

            <!-- LINK REGISTER -->
            <p class="mt-3 mb-0 text-center">
                Belum punya akun?
                <a href="register.php">Daftar sekarang</a>
            </p>

        </div>

    </div>

</div>

<!-- ADMINLTE JS -->
<script src="assets/js/adminlte.js"></script>

</body>
</html>
