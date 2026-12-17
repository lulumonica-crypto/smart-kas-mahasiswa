<?php
session_start();

// BASE URL OTOMATIS UNTUK LOCALHOST DAN HOSTING
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$baseProject = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
$baseProject = ($baseProject === '') ? '/' : $baseProject . '/';
$baseAdmin = $baseProject . 'admin/';

// CEK LOGIN
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

// CEK ROLE ADMIN
if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: " . $baseProject . "index.php");
    exit;
}

// KONEKSI DATABASE LOCALHOST DAN HOSTING
require_once __DIR__ . '/../config/koneksi.php';

$db = new Database();

$reflection = new ReflectionClass($db);
$property = $reflection->getProperty('db');
$property->setAccessible(true);
$pdo = $property->getValue($db);

// FUNGSI
function aman($data)
{
    return htmlspecialchars((string)($data ?? '-'), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka)
{
    return "Rp " . number_format((float)$angka, 0, ',', '.');
}

// URL BUKTI TRANSFER
function urlBukti($path)
{
    global $baseProject;

    $path = trim((string)$path);

    if ($path === '') {
        return '';
    }

    $path = str_replace('\\', '/', $path);
    $path = preg_replace('#^(?:\.\./)+#', '', $path);
    $path = ltrim($path, '/');

    if (strpos($path, 'uploads/pembayaran/') !== 0) {
        $path = 'uploads/pembayaran/' . basename($path);
    }

    return $baseProject . $path;
}

// TOKEN KEAMANAN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// CEK STRUKTUR TABEL
$kolomPembayaran = $pdo->query("SHOW COLUMNS FROM pembayaran")
    ->fetchAll(PDO::FETCH_COLUMN);

$kolomUsers = $pdo->query("SHOW COLUMNS FROM users")
    ->fetchAll(PDO::FETCH_COLUMN);

$kolomWajib = [
    'id_pembayaran',
    'id_user',
    'total_nominal',
    'status_konfirmasi'
];

foreach ($kolomWajib as $kolom) {
    if (!in_array($kolom, $kolomPembayaran, true)) {
        die("Kolom " . aman($kolom) . " belum tersedia pada tabel pembayaran.");
    }
}

// MENENTUKAN KOLOM METODE PEMBAYARAN
$kolomMetode = null;

foreach (['metode_pembayaran', 'metode_bayar'] as $kolom) {
    if (in_array($kolom, $kolomPembayaran, true)) {
        $kolomMetode = $kolom;
        break;
    }
}

if ($kolomMetode === null) {
    die("Kolom metode pembayaran belum tersedia pada tabel pembayaran.");
}

// MENENTUKAN KOLOM BUKTI TRANSFER
$kolomBukti = null;

foreach (['bukti_transfer', 'bukti_pembayaran', 'bukti'] as $kolom) {
    if (in_array($kolom, $kolomPembayaran, true)) {
        $kolomBukti = $kolom;
        break;
    }
}

// MENENTUKAN KOLOM NAMA MAHASISWA
$kolomNama = null;

if (in_array('nama_lengkap', $kolomUsers, true)) {
    $kolomNama = 'nama_lengkap';
} elseif (in_array('nama', $kolomUsers, true)) {
    $kolomNama = 'nama';
}

// MENENTUKAN KOLOM TANGGAL
$kolomTanggal = null;

foreach (['tanggal_pembayaran', 'tanggal_bayar', 'created_at'] as $kolom) {
    if (in_array($kolom, $kolomPembayaran, true)) {
        $kolomTanggal = $kolom;
        break;
    }
}

// PROSES KONFIRMASI DAN PENOLAKAN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        die('Permintaan tidak valid.');
    }

    $id = (int)($_POST['id_pembayaran'] ?? 0);
    $aksi = $_POST['aksi'] ?? '';

    if ($id > 0 && in_array($aksi, ['Lunas', 'Ditolak'], true)) {

        $stmt = $pdo->prepare("
            UPDATE pembayaran
            SET status_konfirmasi = ?
            WHERE id_pembayaran = ?
            AND status_konfirmasi = 'Menunggu'
        ");

        $stmt->execute([$aksi, $id]);

        // SINKRONISASI STATUS TAGIHAN MAHASISWA
        if ($stmt->rowCount() > 0) {

            if ($aksi === 'Lunas') {

                $stmtTagihan = $pdo->prepare("
                    UPDATE pembayaran_tagihan
                    SET status = 'Lunas'
                    WHERE id_pembayaran = ?
                ");

                $stmtTagihan->execute([$id]);

            } elseif ($aksi === 'Ditolak') {

                $stmtTagihan = $pdo->prepare("
                    UPDATE pembayaran_tagihan
                    SET status = 'Ditolak',
                        id_pembayaran = NULL
                    WHERE id_pembayaran = ?
                ");

                $stmtTagihan->execute([$id]);
            }
        }
    }

    header("Location: " . $baseAdmin . "pembayaran.php");
    exit;
}

// FILTER PEMBAYARAN
$metode = $_GET['metode'] ?? '';
$status = $_GET['status'] ?? '';

$where = [];
$params = [];

if (in_array($metode, ['Cash', 'QRIS'], true)) {
    $where[] = "p.`$kolomMetode` = ?";
    $params[] = $metode;
}

if (in_array($status, ['Lunas', 'Menunggu', 'Ditolak'], true)) {
    $where[] = "p.status_konfirmasi = ?";
    $params[] = $status;
}

$sqlWhere = !empty($where)
    ? "WHERE " . implode(" AND ", $where)
    : "";

// JOIN DATA MAHASISWA
if ($kolomNama !== null) {
    $joinUsers = "LEFT JOIN users u ON p.id_user = u.id_user";
    $selectNama = "u.`$kolomNama` AS nama_mahasiswa";
} else {
    $joinUsers = "";
    $selectNama = "p.id_user AS nama_mahasiswa";
}

// KOLOM TANGGAL
$selectTanggal = $kolomTanggal !== null
    ? "p.`$kolomTanggal` AS tanggal_pembayaran"
    : "NULL AS tanggal_pembayaran";

// KOLOM METODE
$selectMetode = "p.`$kolomMetode` AS metode_tampil";

// KOLOM BUKTI
$selectBukti = $kolomBukti !== null
    ? "p.`$kolomBukti` AS bukti_tampil"
    : "NULL AS bukti_tampil";

// AMBIL DATA PEMBAYARAN
$sql = "
    SELECT
        p.*,
        $selectNama,
        $selectTanggal,
        $selectMetode,
        $selectBukti
    FROM pembayaran p
    $joinUsers
    $sqlWhere
    ORDER BY p.id_pembayaran DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data_pembayaran = $stmt->fetchAll(PDO::FETCH_ASSOC);

// REKAP PEMBAYARAN
$rekap = $pdo->query("
    SELECT
        COALESCE(SUM(
            CASE
                WHEN `$kolomMetode` = 'Cash'
                AND status_konfirmasi = 'Lunas'
                THEN total_nominal ELSE 0
            END
        ), 0) AS total_cash,

        COALESCE(SUM(
            CASE
                WHEN `$kolomMetode` = 'QRIS'
                AND status_konfirmasi = 'Lunas'
                THEN total_nominal ELSE 0
            END
        ), 0) AS total_qris,

        COALESCE(SUM(
            CASE
                WHEN status_konfirmasi = 'Lunas'
                THEN total_nominal ELSE 0
            END
        ), 0) AS total_pemasukan,

        COALESCE(SUM(
            CASE
                WHEN status_konfirmasi = 'Menunggu'
                THEN 1 ELSE 0
            END
        ), 0) AS menunggu,

        COALESCE(SUM(
            CASE
                WHEN status_konfirmasi = 'Ditolak'
                THEN 1 ELSE 0
            END
        ), 0) AS ditolak

    FROM pembayaran
")->fetch(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pembayaran | SMART KAS MAHASISWA</title>

    <link rel="stylesheet" href="<?= $baseProject ?>assets/css/adminlte.css">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <!-- NAVBAR -->
    <nav class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">

            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link"
                       data-lte-toggle="sidebar"
                       href="#">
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

                    <a class="nav-link dropdown-toggle"
                       href="#"
                       data-bs-toggle="dropdown">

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

                        <li><hr class="dropdown-divider"></li>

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
    <aside class="app-sidebar bg-body-secondary shadow"
           data-bs-theme="dark">

        <div class="sidebar-brand">
            <a href="<?= $baseAdmin ?>dashboard.php" class="brand-link">
                <span class="brand-text fw-light">
                    <b>SMART KAS</b> MAHASISWA
                </span>
            </a>
        </div>

        <div class="px-3 py-2 text-white">
            <span class="fw-semibold">
                <?= aman($_SESSION['nama'] ?? 'Pengguna') ?>
            </span>
            <small class="text-white-50">
                / <?= ucfirst(aman($_SESSION['role'] ?? 'mahasiswa')) ?>
            </small>
        </div>

        <div class="sidebar-wrapper">
            <nav class="mt-2">

                <ul class="nav sidebar-menu flex-column"
                    data-lte-toggle="treeview"
                    role="menu"
                    data-accordion="false">

                    <li class="nav-header">MENU ADMIN</li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>dashboard.php" class="nav-link">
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
                        <a href="<?= $baseAdmin ?>pembayaran.php" class="nav-link active">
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
                        <h1 class="mb-0 fs-3">Pembayaran</h1>
                    </div>

                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="<?= $baseAdmin ?>dashboard.php">Home</a>
                            </li>
                            <li class="breadcrumb-item active">
                                Pembayaran
                            </li>
                        </ol>
                    </div>
                </div>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- RINGKASAN PEMBAYARAN -->
                <div class="row">

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-success">
                            <div class="inner">
                                <h3><?= rupiah($rekap['total_cash']) ?></h3>
                                <p>Total Pembayaran Cash</p>
                            </div>
                            <i class="small-box-icon bi bi-wallet"></i>
                        </div>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-primary">
                            <div class="inner">
                                <h3><?= rupiah($rekap['total_qris']) ?></h3>
                                <p>Total Pembayaran QRIS</p>
                            </div>
                            <i class="small-box-icon bi bi-qr-code"></i>
                        </div>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-info">
                            <div class="inner">
                                <h3><?= rupiah($rekap['total_pemasukan']) ?></h3>
                                <p>Total Pemasukan Lunas</p>
                            </div>
                            <i class="small-box-icon bi bi-cash-stack"></i>
                        </div>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-warning">
                            <div class="inner">
                                <h3><?= (int)$rekap['menunggu'] ?></h3>
                                <p>Menunggu Konfirmasi</p>
                                <small>Ditolak: <?= (int)$rekap['ditolak'] ?></small>
                            </div>
                            <i class="small-box-icon bi bi-clock-history"></i>
                        </div>
                    </div>

                </div>

                <!-- FILTER PEMBAYARAN -->
                <div class="card mb-4">

                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-funnel me-2"></i>
                            Filter Pembayaran
                        </h3>
                    </div>

                    <div class="card-body">
                        <form method="GET" class="row g-3">

                            <div class="col-md-4">
                                <label class="form-label">Metode Pembayaran</label>

                                <select name="metode" class="form-select">
                                    <option value="">Semua Metode</option>

                                    <option value="Cash"
                                        <?= $metode === 'Cash' ? 'selected' : '' ?>>
                                        Cash
                                    </option>

                                    <option value="QRIS"
                                        <?= $metode === 'QRIS' ? 'selected' : '' ?>>
                                        QRIS
                                    </option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Status Pembayaran</label>

                                <select name="status" class="form-select">
                                    <option value="">Semua Status</option>

                                    <option value="Lunas"
                                        <?= $status === 'Lunas' ? 'selected' : '' ?>>
                                        Lunas
                                    </option>

                                    <option value="Menunggu"
                                        <?= $status === 'Menunggu' ? 'selected' : '' ?>>
                                        Menunggu
                                    </option>

                                    <option value="Ditolak"
                                        <?= $status === 'Ditolak' ? 'selected' : '' ?>>
                                        Ditolak
                                    </option>
                                </select>
                            </div>

                            <div class="col-md-4 d-flex align-items-end gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-search"></i>
                                    Terapkan
                                </button>

                                <a href="<?= $baseAdmin ?>pembayaran.php"
                                   class="btn btn-secondary">
                                    Reset
                                </a>
                            </div>

                        </form>
                    </div>

                </div>

                <!-- TABEL PEMBAYARAN -->
                <div class="card">

                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-table me-2"></i>
                            Riwayat Pembayaran Mahasiswa
                        </h3>
                    </div>

                    <div class="card-body table-responsive">

                        <table class="table table-bordered table-striped table-hover">

                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>Mahasiswa</th>
                                    <th>Nominal</th>
                                    <th>Metode Pembayaran</th>
                                    <th>Bukti Transfer</th>
                                    <th>Tanggal</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (!empty($data_pembayaran)): ?>

                                <?php $no = 1; ?>

                                <?php foreach ($data_pembayaran as $p): ?>

                                    <tr>

                                        <td><?= $no++ ?></td>

                                        <td><?= aman($p['nama_mahasiswa']) ?></td>

                                        <td><?= rupiah($p['total_nominal']) ?></td>

                                        <td>
                                            <?php if ($p['metode_tampil'] === 'Cash'): ?>

                                                <span class="badge bg-success">
                                                    <i class="bi bi-wallet"></i>
                                                    Cash
                                                </span>

                                            <?php elseif ($p['metode_tampil'] === 'QRIS'): ?>

                                                <span class="badge bg-primary">
                                                    <i class="bi bi-qr-code"></i>
                                                    QRIS
                                                </span>

                                            <?php else: ?>

                                                <span class="badge bg-secondary">
                                                    Tidak diketahui
                                                </span>

                                            <?php endif; ?>
                                        </td>

                                        <!-- BUKTI TRANSFER -->
                                        <td>
                                            <?php
                                            $fileBukti = $p['bukti_tampil'] ?? '';
                                            $urlFile = urlBukti($fileBukti);
                                            $ekstensi = strtolower(pathinfo($fileBukti, PATHINFO_EXTENSION));
                                            ?>

                                            <?php if ($p['metode_tampil'] === 'QRIS' && $urlFile !== ''): ?>

                                                <?php if (in_array($ekstensi, ['jpg', 'jpeg', 'png', 'webp'], true)): ?>

                                                    <a href="<?= aman($urlFile) ?>"
                                                       target="_blank"
                                                       rel="noopener noreferrer"
                                                       title="Klik untuk melihat bukti transfer">

                                                        <img src="<?= aman($urlFile) ?>"
                                                             alt="Bukti Transfer QRIS"
                                                             style="width: 80px; height: 65px; object-fit: cover; border-radius: 5px; border: 1px solid #ddd;">

                                                        <div>
                                                            <small class="text-primary">
                                                                Lihat bukti
                                                            </small>
                                                        </div>
                                                    </a>

                                                <?php elseif ($ekstensi === 'pdf'): ?>

                                                    <a href="<?= aman($urlFile) ?>"
                                                       target="_blank"
                                                       rel="noopener noreferrer"
                                                       class="btn btn-danger btn-sm">
                                                        <i class="bi bi-file-earmark-pdf"></i>
                                                        Lihat PDF
                                                    </a>

                                                <?php else: ?>

                                                    <a href="<?= aman($urlFile) ?>"
                                                       target="_blank"
                                                       rel="noopener noreferrer"
                                                       class="btn btn-primary btn-sm">
                                                        <i class="bi bi-eye"></i>
                                                        Lihat Bukti
                                                    </a>

                                                <?php endif; ?>

                                            <?php else: ?>

                                                <span class="text-secondary">-</span>

                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?= aman($p['tanggal_pembayaran'] ?? '-') ?>
                                        </td>

                                        <td>
                                            <?php if ($p['status_konfirmasi'] === 'Lunas'): ?>

                                                <span class="badge bg-success">
                                                    Lunas
                                                </span>

                                            <?php elseif ($p['status_konfirmasi'] === 'Ditolak'): ?>

                                                <span class="badge bg-danger">
                                                    Ditolak
                                                </span>

                                            <?php else: ?>

                                                <span class="badge bg-warning text-dark">
                                                    Menunggu
                                                </span>

                                            <?php endif; ?>
                                        </td>

                                        <!-- AKSI PEMBAYARAN -->
                                        <td>
                                            <?php if ($p['status_konfirmasi'] === 'Menunggu'): ?>

                                                <div class="d-flex gap-1">

                                                    <form method="POST" class="form-konfirmasi">

                                                        <input type="hidden"
                                                               name="csrf_token"
                                                               value="<?= aman($_SESSION['csrf_token']) ?>">

                                                        <input type="hidden"
                                                               name="id_pembayaran"
                                                               value="<?= (int)$p['id_pembayaran'] ?>">

                                                        <input type="hidden"
                                                               name="aksi"
                                                               value="Lunas">

                                                        <button type="submit"
                                                                class="btn btn-success btn-sm"
                                                                title="Konfirmasi Lunas">
                                                            <i class="bi bi-check-lg"></i>
                                                        </button>

                                                    </form>

                                                    <form method="POST" class="form-konfirmasi">

                                                        <input type="hidden"
                                                               name="csrf_token"
                                                               value="<?= aman($_SESSION['csrf_token']) ?>">

                                                        <input type="hidden"
                                                               name="id_pembayaran"
                                                               value="<?= (int)$p['id_pembayaran'] ?>">

                                                        <input type="hidden"
                                                               name="aksi"
                                                               value="Ditolak">

                                                        <button type="submit"
                                                                class="btn btn-danger btn-sm"
                                                                title="Tolak Pembayaran">
                                                            <i class="bi bi-x-lg"></i>
                                                        </button>

                                                    </form>

                                                </div>

                                            <?php else: ?>

                                                <span class="text-secondary">
                                                    Sudah diproses
                                                </span>

                                            <?php endif; ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="8" class="text-center py-4">
                                        Belum ada data pembayaran.
                                    </td>
                                </tr>

                            <?php endif; ?>

                            </tbody>

                        </table>

                    </div>
                </div>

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

<!-- DIALOG KONFIRMASI -->
<dialog id="dialogKonfirmasi"
        style="border: none; border-radius: 10px; padding: 25px; width: 350px; max-width: 90%; box-shadow: 0 5px 25px rgba(0,0,0,0.2);">

    <h5 id="judulKonfirmasi" class="mb-3">
        Konfirmasi Pembayaran?
    </h5>

    <p id="pesanKonfirmasi">
        Apakah kamu yakin?
    </p>

    <div class="d-flex justify-content-end gap-2">

        <button type="button"
                id="btnTidak"
                class="btn btn-secondary btn-sm">
            Tidak
        </button>

        <button type="button"
                id="btnIya"
                class="btn btn-primary btn-sm">
            Iya
        </button>

    </div>

</dialog>

<script src="<?= $baseProject ?>assets/js/adminlte.js"></script>

<!-- JAVASCRIPT KONFIRMASI -->
<script>
    const dialog = document.getElementById('dialogKonfirmasi');
    const judul = document.getElementById('judulKonfirmasi');
    const pesan = document.getElementById('pesanKonfirmasi');
    const btnIya = document.getElementById('btnIya');
    const btnTidak = document.getElementById('btnTidak');

    let formAktif = null;

    document.querySelectorAll('.form-konfirmasi').forEach(form => {

        form.addEventListener('submit', function(e) {
            e.preventDefault();

            formAktif = this;

            const aksi = form.querySelector('[name="aksi"]').value;

            if (aksi === 'Lunas') {
                judul.textContent = 'Konfirmasi Pembayaran?';
                pesan.textContent = 'Apakah pembayaran ini ingin diterima?';
            } else {
                judul.textContent = 'Tolak Pembayaran?';
                pesan.textContent = 'Apakah pembayaran ini ingin ditolak?';
            }

            dialog.showModal();
        });

    });

    btnIya.addEventListener('click', function() {
        if (formAktif) {
            formAktif.submit();
        }
    });

    btnTidak.addEventListener('click', function() {
        dialog.close();
        formAktif = null;
    });
</script>

</body>
</html>