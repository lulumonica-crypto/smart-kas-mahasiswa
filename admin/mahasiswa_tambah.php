
<?php
session_start();

if (!isset($_SESSION['login']) || $_SESSION['login'] !== true || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit;
}

require_once '../config/koneksi.php';
$db = new Database();

function aman($data) {
    return htmlspecialchars((string)$data, ENT_QUOTES, 'UTF-8');
}

$pesan = '';
$jenis_pesan = 'danger';

$nim = '';
$nama_lengkap = '';
$no_hp = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nim = trim($_POST['nim'] ?? '');
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi_password = $_POST['konfirmasi_password'] ?? '';

    if ($nim === '' || $nama_lengkap === '' || $password === '') {
        $pesan = 'NIM, nama lengkap, dan password wajib diisi.';
    } elseif ($password !== $konfirmasi_password) {
        $pesan = 'Konfirmasi password tidak sama.';
    } elseif (strlen($password) < 6) {
        $pesan = 'Password minimal 6 karakter.';
    } else {
        try {
            // Periksa NIM agar tidak duplikat
            $cek = $db->sql(
                "SELECT id_user FROM users WHERE nim = " . $db->sql("SELECT 1") // placeholder
            );
        } catch (Throwable $e) {
            // Pemeriksaan dan penyimpanan dilakukan dengan PDO di bawah.
        }

        try {
            // Sesuaikan koneksi dengan konfigurasi Database yang digunakan.
            $pdo = new PDO(
                "mysql:host=localhost;port=3306;dbname=db_kas_mahasiswa;charset=utf8mb4",
                "root",
                "",
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                ]
            );

            $cek = $pdo->prepare("SELECT id_user FROM users WHERE nim = :nim LIMIT 1");
            $cek->execute(['nim' => $nim]);

            if ($cek->fetch()) {
                $pesan = 'NIM sudah terdaftar. Gunakan NIM yang lain.';
            } else {
                $query = $pdo->prepare("
                    INSERT INTO users (nim, nama_lengkap, no_hp, password, role)
                    VALUES (:nim, :nama_lengkap, :no_hp, :password, 'mahasiswa')
                ");

                $query->execute([
                    'nim' => $nim,
                    'nama_lengkap' => $nama_lengkap,
                    'no_hp' => $no_hp,
                    'password' => md5($password)
                ]);

                $_SESSION['pesan'] = 'Mahasiswa berhasil ditambahkan.';
                $_SESSION['jenis_pesan'] = 'success';

                header("Location: mahasiswa.php");
                exit;
            }
        } catch (PDOException $e) {
            $pesan = 'Gagal menambahkan mahasiswa: ' . $e->getMessage();
        }
    }
}
?>

<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tambah Mahasiswa | SMART KAS MAHASISWA</title>

    <link rel="stylesheet" href="../assets/css/adminlte.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <nav class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button">
                        <i class="bi bi-list"></i>
                    </a>
                </li>
                <li class="nav-item d-none d-md-block">
                    <span class="nav-link">SMART KAS MAHASISWA</span>
                </li>
            </ul>

            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <span class="nav-link">
                        <i class="bi bi-person-circle"></i>
                        <?= aman($_SESSION['nama'] ?? 'Admin') ?>
                    </span>
                </li>
            </ul>
        </div>
    </nav>

    <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
        <div class="sidebar-brand">
            <a href="dashboard.php" class="brand-link">
                <span class="brand-text fw-light">SMART KAS MAHASISWA</span>
            </a>
        </div>

        <div class="sidebar-wrapper">
            <nav class="mt-2">
                <ul class="nav sidebar-menu flex-column" role="menu">

                    <li class="nav-item">
                        <a href="dashboard.php" class="nav-link">
                            <i class="nav-icon bi bi-speedometer2"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="mahasiswa.php" class="nav-link active">
                            <i class="nav-icon bi bi-people"></i>
                            <p>Data Mahasiswa</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="iuran.php" class="nav-link">
                            <i class="nav-icon bi bi-wallet2"></i>
                            <p>Iuran Mingguan</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="pembayaran.php" class="nav-link">
                            <i class="nav-icon bi bi-cash-stack"></i>
                            <p>Pembayaran</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="pengeluaran.php" class="nav-link">
                            <i class="nav-icon bi bi-receipt"></i>
                            <p>Pengeluaran Kas</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="laporan.php" class="nav-link">
                            <i class="nav-icon bi bi-file-earmark-bar-graph"></i>
                            <p>Laporan Kas</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="profil.php" class="nav-link">
                            <i class="nav-icon bi bi-person"></i>
                            <p>Profil</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="../logout.php" class="nav-link">
                            <i class="nav-icon bi bi-box-arrow-right"></i>
                            <p>Logout</p>
                        </a>
                    </li>

                </ul>
            </nav>
        </div>
    </aside>

    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-sm-6">
                        <h3 class="mb-0">Tambah Mahasiswa</h3>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="dashboard.php">Dashboard</a>
                            </li>
                            <li class="breadcrumb-item">
                                <a href="mahasiswa.php">Data Mahasiswa</a>
                            </li>
                            <li class="breadcrumb-item active">Tambah Mahasiswa</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <div class="card card-primary card-outline">

                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-person-plus me-1"></i>
                            Form Tambah Mahasiswa
                        </h3>
                    </div>

                    <form method="POST" action="">
                        <div class="card-body">

                            <?php if ($pesan !== ''): ?>
                                <div class="alert alert-<?= aman($jenis_pesan) ?> alert-dismissible fade show">
                                    <?= aman($pesan) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="nim" class="form-label">NIM</label>
                                <input
                                    type="text"
                                    name="nim"
                                    id="nim"
                                    class="form-control"
                                    placeholder="Masukkan NIM mahasiswa"
                                    value="<?= aman($nim) ?>"
                                    required
                                >
                            </div>

                            <div class="mb-3">
                                <label for="nama_lengkap" class="form-label">Nama Lengkap</label>
                                <input
                                    type="text"
                                    name="nama_lengkap"
                                    id="nama_lengkap"
                                    class="form-control"
                                    placeholder="Masukkan nama lengkap"
                                    value="<?= aman($nama_lengkap) ?>"
                                    required
                                >
                            </div>

                            <div class="mb-3">
                                <label for="no_hp" class="form-label">Nomor HP</label>
                                <input
                                    type="text"
                                    name="no_hp"
                                    id="no_hp"
                                    class="form-control"
                                    placeholder="Masukkan nomor HP"
                                    value="<?= aman($no_hp) ?>"
                                >
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input
                                    type="password"
                                    name="password"
                                    id="password"
                                    class="form-control"
                                    placeholder="Minimal 6 karakter"
                                    required
                                >
                            </div>

                            <div class="mb-3">
                                <label for="konfirmasi_password" class="form-label">
                                    Konfirmasi Password
                                </label>
                                <input
                                    type="password"
                                    name="konfirmasi_password"
                                    id="konfirmasi_password"
                                    class="form-control"
                                    placeholder="Ulangi password"
                                    required
                                >
                            </div>

                            <div class="alert alert-info mb-0">
                                <i class="bi bi-info-circle me-1"></i>
                                Role akun akan otomatis diatur sebagai <strong>Mahasiswa</strong>.
                            </div>

                        </div>

                        <div class="card-footer">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save me-1"></i>
                                Simpan Mahasiswa
                            </button>

                            <a href="mahasiswa.php" class="btn btn-secondary">
                                <i class="bi bi-arrow-left me-1"></i>
                                Kembali
                            </a>
                        </div>
                    </form>

                </div>

            </div>
        </div>

    </main>

    <footer class="app-footer">
        <strong>SMART KAS MAHASISWA</strong>
        <div class="float-end d-none d-sm-inline">
            Sistem Kas Kelas
        </div>
    </footer>

</div>

<script src="../assets/js/adminlte.js"></script>
</body>
</html>
