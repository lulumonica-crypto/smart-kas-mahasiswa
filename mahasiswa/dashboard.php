
<?php
session_start();

require_once __DIR__ . '/../config/koneksi.php';

// Deteksi alamat dasar proyek
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));

$baseProject = rtrim(
    str_replace('\\', '/', dirname($scriptDir)),
    '/'
);

$baseProject = ($baseProject === '')
    ? '/'
    : $baseProject . '/';

$baseMahasiswa = $baseProject . 'mahasiswa/';

// Proteksi halaman mahasiswa
if (
    !isset($_SESSION['login']) ||
    $_SESSION['login'] !== true ||
    ($_SESSION['role'] ?? '') !== 'mahasiswa'
) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

// Nilai awal
$total_tagihan = 0;
$total_dibayar = 0;
$sisa_tagihan = 0;

try {
    // Koneksi database
    $database = new Database();
    $pdo = $database->getConnection();

    // AMBIL ID USER DARI SESSION LOGIN
    $id_user = (int)($_SESSION['id_user'] ?? 0);

    if ($id_user <= 0) {
        die("ID pengguna tidak ditemukan. Silakan logout dan login kembali.");
    }

    // Ambil data profil berdasarkan ID USER
    $stmt = $pdo->prepare("
        SELECT id_user, nim, nama_lengkap, no_hp
        FROM users
        WHERE id_user = :id_user
        AND role = 'mahasiswa'
        LIMIT 1
    ");

    $stmt->execute([
        'id_user' => $id_user
    ]);

    $mahasiswa = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$mahasiswa) {
        die("Data mahasiswa tidak ditemukan. Periksa akun yang digunakan untuk login.");
    }

    $nama = $mahasiswa['nama_lengkap'];
    $id_user = $mahasiswa['id_user'];

    // Ambil ringkasan pembayaran
    $query = "
        SELECT
            COALESCE(SUM(tm.nominal), 0) AS total_tagihan,

            COALESCE(
                SUM(
                    CASE
                        WHEN LOWER(TRIM(pt.status)) = 'lunas'
                        THEN tm.nominal
                        ELSE 0
                    END
                ),
                0
            ) AS total_dibayar,

            COALESCE(
                SUM(
                    CASE
                        WHEN (
                            pt.status IS NULL
                            OR LOWER(TRIM(pt.status)) <> 'lunas'
                        )
                        AND tm.batas_tanggal < CURDATE()
                        THEN tm.nominal
                        ELSE 0
                    END
                ),
                0
            ) AS sisa_tunggakan

        FROM pembayaran_tagihan pt

        INNER JOIN tagihan_mingguan tm
            ON pt.id_tagihan = tm.id_tagihan

        WHERE pt.id_user = :id_user
    ";

    $stmt = $pdo->prepare($query);

    $stmt->execute([
        'id_user' => $id_user
    ]);

    $ringkasan = $stmt->fetch(PDO::FETCH_ASSOC);

    $total_tagihan = (int)$ringkasan['total_tagihan'];
    $total_dibayar = (int)$ringkasan['total_dibayar'];
    $sisa_tagihan = (int)$ringkasan['sisa_tunggakan'];

} catch (PDOException $e) {
    error_log("Gagal mengambil data dashboard: " . $e->getMessage());
    die("Gagal mengambil data dari database. Periksa tabel dan koneksi database.");
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Mahasiswa | SMART KAS</title>

    <link rel="stylesheet"
          href="<?= htmlspecialchars($baseProject) ?>assets/css/adminlte.css">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <!-- Navbar -->
    <nav class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">

            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link"
                       data-lte-toggle="sidebar"
                       href="#"
                       role="button">
                        <i class="bi bi-list"></i>
                    </a>
                </li>
            </ul>

            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <span class="nav-link">
                        <i class="bi bi-person-circle"></i>
                        <?= htmlspecialchars($nama) ?>
                    </span>
                </li>
            </ul>

        </div>
    </nav>

    <!-- Sidebar -->
    <?php include __DIR__ . '/sidebar.php'; ?>

    <!-- Content -->
    <main class="app-main">

        <!-- Content Header -->
        <div class="app-content-header">
            <div class="container-fluid">

                <div class="row">

                    <div class="col-sm-6">
                        <h3 class="mb-0">Dashboard Mahasiswa</h3>
                    </div>

                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="<?= htmlspecialchars($baseMahasiswa) ?>dashboard.php">
                                    Home
                                </a>
                            </li>

                            <li class="breadcrumb-item active">
                                Dashboard
                            </li>
                        </ol>
                    </div>

                </div>
            </div>
        </div>

        <!-- Content Body -->
        <div class="app-content">
            <div class="container-fluid">

                <!-- Selamat Datang -->
                <div class="card mb-4">
                    <div class="card-body">

                        <h4>
                            Selamat Datang,
                            <?= htmlspecialchars($nama) ?>!
                        </h4>

                        <p class="mb-0">
                            Selamat datang di Sistem Informasi Kas Mahasiswa.
                        </p>

                    </div>
                </div>

                <!-- Ringkasan Pembayaran -->
                <div class="row">

                    <!-- Total Tagihan -->
                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-primary">

                            <div class="inner">
                                <h3>
                                    Rp <?= number_format(
                                        $total_tagihan,
                                        0,
                                        ',',
                                        '.'
                                    ) ?>
                                </h3>

                                <p>Total Tagihan Kas</p>
                            </div>

                            <div class="small-box-icon">
                                <i class="bi bi-wallet2"></i>
                            </div>

                        </div>
                    </div>

                    <!-- Sudah Dibayar -->
                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-success">

                            <div class="inner">
                                <h3>
                                    Rp <?= number_format(
                                        $total_dibayar,
                                        0,
                                        ',',
                                        '.'
                                    ) ?>
                                </h3>

                                <p>Total Sudah Dibayar</p>
                            </div>

                            <div class="small-box-icon">
                                <i class="bi bi-check-circle"></i>
                            </div>

                        </div>
                    </div>

                    <!-- Tunggakan -->
                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-danger">

                            <div class="inner">
                                <h3>
                                    Rp <?= number_format(
                                        $sisa_tagihan,
                                        0,
                                        ',',
                                        '.'
                                    ) ?>
                                </h3>

                                <p>Sisa Tunggakan</p>
                            </div>

                            <div class="small-box-icon">
                                <i class="bi bi-exclamation-circle"></i>
                            </div>

                        </div>
                    </div>

                </div>

                <!-- Informasi Pembayaran -->
                <div class="card">

                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-info-circle me-2"></i>
                            Informasi Pembayaran Kas
                        </h3>
                    </div>

                    <div class="card-body">

                        <p>
                            Silakan lakukan pembayaran kas sesuai
                            ketentuan kelas dan periksa status
                            pembayaran secara berkala.
                        </p>

                        <a href="<?= htmlspecialchars($baseMahasiswa) ?>pembayaran_kas.php"
                           class="btn btn-primary">

                            <i class="bi bi-credit-card me-1"></i>
                            Bayar Kas Sekarang

                        </a>

                        <a href="<?= htmlspecialchars($baseMahasiswa) ?>riwayat_pembayaran.php"
                           class="btn btn-secondary">

                            <i class="bi bi-clock-history me-1"></i>
                            Lihat Riwayat

                        </a>

                    </div>
                </div>

            </div>
        </div>

    </main>

    <!-- Footer -->
    <footer class="app-footer">

        <strong>
            Copyright &copy; <?= date('Y') ?>
            SMART KAS MAHASISWA.
        </strong>

        All rights reserved.

    </footer>

</div>

<script src="<?= htmlspecialchars($baseProject) ?>assets/js/adminlte.js"></script>

</body>
</html>
