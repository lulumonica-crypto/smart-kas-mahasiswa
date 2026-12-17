
<?php
session_start();

$baseProject = '/smart_kas_mahasiswa/';

require_once __DIR__ . '/config/koneksi.php';

$database = new Database();
$pesan = '';
$registrasiBerhasil = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nim = trim($_POST['nim'] ?? '');
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi_password = $_POST['konfirmasi_password'] ?? '';

    if (
        $nim === '' ||
        $nama_lengkap === '' ||
        $no_hp === '' ||
        $password === '' ||
        $konfirmasi_password === ''
    ) {
        $pesan = "Semua kolom wajib diisi!";

    } elseif ($password !== $konfirmasi_password) {
        $pesan = "Konfirmasi password tidak sesuai!";

    } elseif (strlen($nim) > 20) {
        $pesan = "NIM maksimal 20 karakter!";

    } elseif (strlen($nama_lengkap) > 100) {
        $pesan = "Nama maksimal 100 karakter!";

    } elseif (strlen($no_hp) > 15) {
        $pesan = "Nomor HP maksimal 15 karakter!";

    } else {

        try {

            $cek = $database->get("users", [
                "nim" => $nim
            ]);

            if ($cek) {

                $pesan = "NIM sudah terdaftar!";

            } else {

                $data = [
                    "nim" => $nim,
                    "nama_lengkap" => $nama_lengkap,
                    "password" => md5($password),
                    "role" => "mahasiswa",
                    "no_hp" => $no_hp
                ];

                if ($database->insert("users", $data)) {

                    // Ambil data mahasiswa yang baru didaftarkan
                    $mahasiswa = $database->get("users", [
                        "nim" => $nim
                    ]);

                    if (!$mahasiswa) {
                        throw new Exception(
                            "Data mahasiswa berhasil dibuat tetapi tidak ditemukan."
                        );
                    }

                    // Koneksi database PDO
                    $pdo = new PDO(
                        "mysql:host=localhost;port=3306;dbname=db_kas_mahasiswa;charset=utf8mb4",
                        "root",
                        ""
                    );

                    $pdo->setAttribute(
                        PDO::ATTR_ERRMODE,
                        PDO::ERRMODE_EXCEPTION
                    );

                    $pdo->beginTransaction();

                    // Berikan seluruh tagihan yang sudah dibuat Admin
                    // kepada mahasiswa yang baru mendaftar
                    $stmt = $pdo->prepare("
                        INSERT IGNORE INTO pembayaran_tagihan
                        (id_user, id_tagihan, status)
                        SELECT
                            ?,
                            id_tagihan,
                            'Belum Bayar'
                        FROM tagihan_mingguan
                    ");

                    $stmt->execute([
                        $mahasiswa['id_user']
                    ]);

                    $pdo->commit();

                    // Tandai registrasi berhasil
                    $registrasiBerhasil = true;

                } else {

                    $pesan = "Registrasi gagal! Coba lagi.";

                }
            }

        } catch (Throwable $e) {

            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pesan = "Terjadi kesalahan saat registrasi: " .
                htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        }
    }
}
?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Register | SMART KAS MAHASISWA</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css"
        crossorigin="anonymous">

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/styles/overlayscrollbars.min.css"
        crossorigin="anonymous">

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        crossorigin="anonymous">

    <link rel="stylesheet"
        href="<?= $baseProject ?>assets/css/adminlte.css">
</head>

<body class="login-page bg-body-secondary">

    <div class="login-box">

        <div class="card card-outline card-primary">

            <div class="card-header">

                <a href="<?= $baseProject ?>index.php"
                    class="link-dark text-center link-offset-2 link-opacity-100 link-opacity-50-hover">

                    <h1 class="mb-0">
                        <b>SMART KAS</b>
                        <br>
                        <span class="fs-4">MAHASISWA</span>
                    </h1>

                </a>

            </div>

            <div class="card-body login-card-body">

                <p class="login-box-msg">
                    Silakan daftar akun mahasiswa baru
                </p>

                <!-- Notifikasi registrasi berhasil -->
                <?php if ($registrasiBerhasil) : ?>

                    <div class="alert alert-success" role="alert">
                        <i class="bi bi-check-circle-fill"></i>
                        Registrasi berhasil! Silakan login menggunakan akun yang sudah dibuat.
                    </div>

                    <script>
                        setTimeout(function () {
                            window.location.href = '<?= $baseProject ?>index.php';
                        }, 3000);
                    </script>

                <?php endif; ?>

                <!-- Notifikasi kesalahan -->
                <?php if ($pesan !== '') : ?>

                    <div class="alert alert-danger" role="alert">
                        <?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?>
                    </div>

                <?php endif; ?>

                <form action="" method="POST">

                    <div class="input-group mb-3">

                        <div class="form-floating">
                            <input
                                type="text"
                                name="nim"
                                id="registerNim"
                                class="form-control"
                                placeholder="NIM"
                                maxlength="20"
                                value="<?= htmlspecialchars($_POST['nim'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                required>
                            <label for="registerNim">NIM</label>
                        </div>

                        <div class="input-group-text">
                            <span class="bi bi-person-badge"></span>
                        </div>

                    </div>

                    <div class="input-group mb-3">

                        <div class="form-floating">
                            <input
                                type="text"
                                name="nama_lengkap"
                                id="registerNama"
                                class="form-control"
                                placeholder="Nama Lengkap"
                                maxlength="100"
                                value="<?= htmlspecialchars($_POST['nama_lengkap'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                required>
                            <label for="registerNama">Nama Lengkap</label>
                        </div>

                        <div class="input-group-text">
                            <span class="bi bi-person"></span>
                        </div>

                    </div>

                    <div class="input-group mb-3">

                        <div class="form-floating">
                            <input
                                type="text"
                                name="no_hp"
                                id="registerHp"
                                class="form-control"
                                placeholder="Nomor HP"
                                maxlength="15"
                                value="<?= htmlspecialchars($_POST['no_hp'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                required>
                            <label for="registerHp">Nomor HP</label>
                        </div>

                        <div class="input-group-text">
                            <span class="bi bi-telephone"></span>
                        </div>

                    </div>

                    <div class="input-group mb-3">

                        <div class="form-floating">
                            <input
                                type="password"
                                name="password"
                                id="registerPassword"
                                class="form-control"
                                placeholder="Password"
                                required>
                            <label for="registerPassword">Password</label>
                        </div>

                        <div class="input-group-text">
                            <span class="bi bi-lock-fill"></span>
                        </div>

                    </div>

                    <div class="input-group mb-3">

                        <div class="form-floating">
                            <input
                                type="password"
                                name="konfirmasi_password"
                                id="registerKonfirmasi"
                                class="form-control"
                                placeholder="Konfirmasi Password"
                                required>
                            <label for="registerKonfirmasi">Konfirmasi Password</label>
                        </div>

                        <div class="input-group-text">
                            <span class="bi bi-lock"></span>
                        </div>

                    </div>

                    <div class="row">

                        <div class="col-8 d-inline-flex align-items-center">

                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    value="1"
                                    id="agreeTerms"
                                    required>

                                <label class="form-check-label" for="agreeTerms">
                                    Saya setuju dengan ketentuan
                                </label>
                            </div>

                        </div>

                        <div class="col-4">

                            <div class="d-grid gap-2">
                                <button
                                    type="submit"
                                    class="btn btn-primary"
                                    <?= $registrasiBerhasil ? 'disabled' : '' ?>>
                                    Register
                                </button>
                            </div>

                        </div>

                    </div>

                </form>

                <p class="mb-0 mt-3 text-center">
                    Sudah punya akun?
                    <a href="<?= $baseProject ?>index.php">
                        Login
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

    <script
        src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.10.1/browser/overlayscrollbars.browser.es6.min.js"
        crossorigin="anonymous"></script>

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        crossorigin="anonymous"></script>

    <script src="<?= $baseProject ?>assets/js/adminlte.js"></script>

</body>
</html>
