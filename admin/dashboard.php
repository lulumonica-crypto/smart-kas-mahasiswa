<?php
session_start();

/* =====================================
   BASE URL OTOMATIS
   LOCALHOST: /smart_kas_mahasiswa/
   HOSTING:   /
===================================== */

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

/* =====================================
   CEK LOGIN
===================================== */

if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

/* =====================================
   CEK ROLE ADMIN
===================================== */

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: " . $baseProject . "index.php");
    exit;
}

/* =====================================
   KONEKSI DATABASE
===================================== */

require_once __DIR__ . '/../config/koneksi.php';

$db = new Database();

/* =====================================
   FUNGSI
===================================== */

function aman($data)
{
    return htmlspecialchars(
        (string)($data ?? '-'),
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka)
{
    return "Rp " . number_format((float)$angka, 0, ',', '.');
}

/* =====================================
   FUNGSI AMBIL SATU NILAI QUERY
===================================== */

function ambilTotal($db, $sql)
{
    $hasil = $db->sql($sql);

    if (is_array($hasil)) {
        $data = $hasil[0] ?? [];
    } else {
        $data = [];
    }

    return $data['total'] ?? 0;
}

/* =====================================
   INISIALISASI DATA
===================================== */

$mahasiswa = 0;
$total_pembayaran = 0;
$total_pengeluaran = 0;
$menunggu = 0;
$ditolak = 0;
$saldo = 0;
$error_database = '';

/* =====================================
   AMBIL DATA DASHBOARD
===================================== */

try {

    $mahasiswa = ambilTotal($db, "
        SELECT COUNT(*) AS total
        FROM users
        WHERE role = 'mahasiswa'
    ");

    $total_pembayaran = ambilTotal($db, "
        SELECT COALESCE(SUM(total_nominal), 0) AS total
        FROM pembayaran
        WHERE status_konfirmasi = 'Lunas'
    ");

    $total_pengeluaran = ambilTotal($db, "
        SELECT COALESCE(SUM(nominal), 0) AS total
        FROM pengeluaran
    ");

    $menunggu = ambilTotal($db, "
        SELECT COUNT(*) AS total
        FROM pembayaran
        WHERE status_konfirmasi = 'Menunggu'
    ");

    $ditolak = ambilTotal($db, "
        SELECT COUNT(*) AS total
        FROM pembayaran
        WHERE status_konfirmasi = 'Ditolak'
    ");

} catch (Throwable $e) {

    $error_database = "Gagal mengambil data dashboard. Periksa koneksi dan struktur tabel database.";

}

/* =====================================
   SALDO KAS
===================================== */

$saldo = (float)$total_pembayaran - (float)$total_pengeluaran;

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Admin | SMART KAS MAHASISWA</title>

    <!-- ADMINLTE CSS -->
    <link
        rel="stylesheet"
        href="<?= htmlspecialchars($baseProject, ENT_QUOTES, 'UTF-8') ?>assets/css/adminlte.css"
    >

    <!-- BOOTSTRAP ICONS -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"
    >

</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <!-- NAVBAR -->
    <nav class="app-header navbar navbar-expand bg-body">

        <div class="container-fluid">

            <ul class="navbar-nav">

                <li class="nav-item">
                    <a
                        class="nav-link"
                        data-lte-toggle="sidebar"
                        href="#"
                    >
                        <i class="bi bi-list"></i>
                    </a>
                </li>

                <li class="nav-item d-none d-md-block">
                    <a href="<?= $baseAdmin ?>dashboard.php" class="nav-link">
                        SMART KAS MAHASISWA
                    </a>
                </li>

            </ul>

            <ul class="navbar-nav ms-auto">

                <li class="nav-item dropdown">

                    <a
                        class="nav-link dropdown-toggle"
                        href="#"
                        data-bs-toggle="dropdown"
                    >

                        <i class="bi bi-person-circle"></i>
                        <?= aman($_SESSION['nama'] ?? 'Admin') ?>

                    </a>

                    <ul class="dropdown-menu dropdown-menu-end">

                        <li>
                            <a href="<?= $baseAdmin ?>profil.php" class="dropdown-item">
                                <i class="bi bi-person me-2"></i>
                                Profil
                            </a>
                        </li>

                        <li>
                            <hr class="dropdown-divider">
                        </li>

                        <li>
                            <a href="<?= $baseProject ?>logout.php" class="dropdown-item">
                                <i class="bi bi-box-arrow-right me-2"></i>
                                Logout
                            </a>
                        </li>

                    </ul>

                </li>

            </ul>

        </div>

    </nav>
    <!-- END NAVBAR -->


    <!-- SIDEBAR -->
    <aside
        class="app-sidebar bg-body-secondary shadow"
        data-bs-theme="dark"
    >

        <div class="sidebar-brand">

            <a href="<?= $baseAdmin ?>dashboard.php" class="brand-link">

                <span class="brand-text fw-light">
                    <b>SMART KAS</b> MAHASISWA
                </span>

            </a>

        </div>

        <!-- NAMA DAN ROLE PENGGUNA -->
        <div class="px-3 py-2 text-white">

            <span class="fw-semibold">
                <?= aman($_SESSION['nama'] ?? 'Pengguna') ?>
            </span>

            <small class="text-white-50">
                / <?= ucfirst(aman($_SESSION['role'] ?? 'mahasiswa')) ?>
            </small>

        </div>
        <!-- END NAMA DAN ROLE PENGGUNA -->

        <div class="sidebar-wrapper">

            <nav class="mt-2">

                <ul
                    class="nav sidebar-menu flex-column"
                    data-lte-toggle="treeview"
                    role="menu"
                    data-accordion="false"
                >

                    <li class="nav-header">MENU ADMIN</li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>dashboard.php" class="nav-link active">
                            <i class="nav-icon bi bi-speedometer2"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>mahasiswa.php" class="nav-link">
                            <i class="nav-icon bi bi-people"></i>
                            <p>Data Mahasiswa</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>kas_mingguan.php" class="nav-link">
                            <i class="nav-icon bi bi-calendar-check"></i>
                            <p>Kas Mingguan</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>pembayaran.php" class="nav-link">
                            <i class="nav-icon bi bi-cash-stack"></i>
                            <p>Pembayaran</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>pengeluaran.php" class="nav-link">
                            <i class="nav-icon bi bi-wallet2"></i>
                            <p>Pengeluaran Kas</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>laporan.php" class="nav-link">
                            <i class="nav-icon bi bi-file-earmark-bar-graph"></i>
                            <p>Laporan Kas</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>profil.php" class="nav-link">
                            <i class="nav-icon bi bi-person-circle"></i>
                            <p>Profil</p>
                        </a>
                    </li>

                    <li class="nav-header">AKUN</li>

                    <li class="nav-item">
                        <a href="<?= $baseProject ?>logout.php" class="nav-link">
                            <i class="nav-icon bi bi-box-arrow-right"></i>
                            <p>Logout</p>
                        </a>
                    </li>

                </ul>

            </nav>

        </div>

    </aside>
    <!-- END SIDEBAR -->


    <!-- MAIN CONTENT -->
    <main class="app-main">

        <div class="app-content-header">

            <div class="container-fluid">

                <div class="row">

                    <div class="col-sm-6">

                        <h1 class="mb-0 fs-3">
                            Selamat Datang,
                            <?= aman($_SESSION['nama'] ?? 'Admin') ?>!
                        </h1>

                    </div>

                    <div class="col-sm-6">

                        <ol class="breadcrumb float-sm-end">

                            <li class="breadcrumb-item">
                                <a href="<?= $baseAdmin ?>dashboard.php">Home</a>
                            </li>

                            <li class="breadcrumb-item active">
                                Dashboard Admin
                            </li>

                        </ol>

                    </div>

                </div>

            </div>

        </div>


        <!-- CONTENT -->
        <div class="app-content">

            <div class="container-fluid">

                <?php if ($error_database !== ''): ?>

                    <div class="alert alert-danger">
                        <?= aman($error_database) ?>
                    </div>

                <?php endif; ?>


                <!-- STATISTIK -->
                <div class="row">

                    <div class="col-lg-3 col-6">

                        <div class="small-box text-bg-primary">

                            <div class="inner">

                                <h3><?= aman($mahasiswa) ?></h3>
                                <p>Total Mahasiswa</p>

                            </div>

                            <i class="small-box-icon bi bi-people"></i>

                            <a
                                href="<?= $baseAdmin ?>mahasiswa.php"
                                class="small-box-footer link-light"
                            >
                                Selengkapnya
                                <i class="bi bi-arrow-right"></i>
                            </a>

                        </div>

                    </div>


                    <div class="col-lg-3 col-6">

                        <div class="small-box text-bg-success">

                            <div class="inner">

                                <h3><?= rupiah($total_pembayaran) ?></h3>
                                <p>Total Pemasukan</p>

                            </div>

                            <i class="small-box-icon bi bi-cash-stack"></i>

                            <a
                                href="<?= $baseAdmin ?>pembayaran.php"
                                class="small-box-footer link-light"
                            >
                                Selengkapnya
                                <i class="bi bi-arrow-right"></i>
                            </a>

                        </div>

                    </div>


                    <div class="col-lg-3 col-6">

                        <div class="small-box text-bg-danger">

                            <div class="inner">

                                <h3><?= rupiah($total_pengeluaran) ?></h3>
                                <p>Total Pengeluaran</p>

                            </div>

                            <i class="small-box-icon bi bi-wallet2"></i>

                            <a
                                href="<?= $baseAdmin ?>pengeluaran.php"
                                class="small-box-footer link-light"
                            >
                                Selengkapnya
                                <i class="bi bi-arrow-right"></i>
                            </a>

                        </div>

                    </div>


                    <div class="col-lg-3 col-6">

                        <div class="small-box text-bg-warning">

                            <div class="inner">

                                <h3><?= aman($menunggu) ?></h3>
                                <p>Menunggu Konfirmasi</p>

                            </div>

                            <i class="small-box-icon bi bi-clock-history"></i>

                            <a
                                href="<?= $baseAdmin ?>pembayaran.php"
                                class="small-box-footer link-dark"
                            >
                                Selengkapnya
                                <i class="bi bi-arrow-right"></i>
                            </a>

                        </div>

                    </div>

                </div>
                <!-- END STATISTIK -->


                <!-- INFORMASI KAS DAN MENU CEPAT -->
                <div class="row">

                    <div class="col-lg-6">

                        <div class="card">

                            <div class="card-header">

                                <h3 class="card-title">
                                    <i class="bi bi-bank me-2"></i>
                                    Informasi Kas
                                </h3>

                            </div>

                            <div class="card-body">

                                <h6>Saldo Kas Saat Ini</h6>

                                <h2 class="text-success fw-bold">
                                    <?= rupiah($saldo) ?>
                                </h2>

                                <hr>

                                <div class="d-flex justify-content-between mb-2">

                                    <span>Total Pemasukan</span>

                                    <strong class="text-success">
                                        <?= rupiah($total_pembayaran) ?>
                                    </strong>

                                </div>

                                <div class="d-flex justify-content-between mb-2">

                                    <span>Total Pengeluaran</span>

                                    <strong class="text-danger">
                                        <?= rupiah($total_pengeluaran) ?>
                                    </strong>

                                </div>

                                <div class="d-flex justify-content-between">

                                    <span>Pembayaran Ditolak</span>

                                    <strong class="text-danger">
                                        <?= aman($ditolak) ?>
                                    </strong>

                                </div>

                            </div>

                            <div class="card-footer">

                                <a
                                    href="<?= $baseAdmin ?>laporan.php"
                                    class="btn btn-primary btn-sm"
                                >
                                    <i class="bi bi-file-earmark-bar-graph"></i>
                                    Lihat Laporan Kas
                                </a>

                            </div>

                        </div>

                    </div>


                    <div class="col-lg-6">

                        <div class="card">

                            <div class="card-header">

                                <h3 class="card-title">
                                    <i class="bi bi-lightning-charge me-2"></i>
                                    Menu Cepat
                                </h3>

                            </div>

                            <div class="card-body">

                                <div class="row">

                                    <div class="col-6 mb-3">

                                        <a
                                            href="<?= $baseAdmin ?>mahasiswa.php"
                                            class="btn btn-outline-primary w-100"
                                        >
                                            <i class="bi bi-people"></i>
                                            <br>
                                            Data Mahasiswa
                                        </a>

                                    </div>

                                    <div class="col-6 mb-3">

                                        <a
                                            href="<?= $baseAdmin ?>kas_mingguan.php"
                                            class="btn btn-outline-success w-100"
                                        >
                                            <i class="bi bi-calendar-check"></i>
                                            <br>
                                            Kas Mingguan
                                        </a>

                                    </div>

                                    <div class="col-6">

                                        <a
                                            href="<?= $baseAdmin ?>pembayaran.php"
                                            class="btn btn-outline-warning w-100"
                                        >
                                            <i class="bi bi-cash-stack"></i>
                                            <br>
                                            Pembayaran
                                        </a>

                                    </div>

                                    <div class="col-6">

                                        <a
                                            href="<?= $baseAdmin ?>pengeluaran.php"
                                            class="btn btn-outline-danger w-100"
                                        >
                                            <i class="bi bi-wallet2"></i>
                                            <br>
                                            Pengeluaran
                                        </a>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>
                <!-- END INFORMASI KAS DAN MENU CEPAT -->

            </div>

        </div>

    </main>


    <!-- FOOTER -->
    <footer class="app-footer">

        <strong>SMART KAS MAHASISWA</strong>

        <div class="float-end d-none d-sm-inline">
            Sistem Informasi Kas Kelas
        </div>

    </footer>

</div>

<!-- ADMINLTE JS -->
<script src="<?= htmlspecialchars($baseProject, ENT_QUOTES, 'UTF-8') ?>assets/js/adminlte.js"></script>

</body>
</html>
