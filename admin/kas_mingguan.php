
<?php
session_start();

if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: ../index.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once __DIR__ . '/../config/koneksi.php';

$db = new Database();
$pdo = $db->getConnection();

function aman($data)
{
    return htmlspecialchars((string)$data, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka)
{
    return "Rp " . number_format((float)$angka, 0, ',', '.');
}

$pesan = '';
$jenis_pesan = 'success';

// ======================================
// PROSES SIMPAN KAS MINGGUAN
// ======================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan'])) {

    $nama_kas = trim($_POST['nama_kas'] ?? '');
    $nominal = 3000;
    $tanggal_mulai = $_POST['tanggal_mulai'] ?? '';
    $tanggal_jatuh_tempo = $_POST['tanggal_jatuh_tempo'] ?? '';
    $keterangan = trim($_POST['keterangan'] ?? '');

    if (
        $nama_kas === '' ||
        $tanggal_mulai === '' ||
        $tanggal_jatuh_tempo === ''
    ) {
        $pesan = "Lengkapi semua data dengan benar.";
        $jenis_pesan = "danger";

    } elseif ($tanggal_jatuh_tempo < $tanggal_mulai) {

        $pesan = "Tanggal jatuh tempo tidak boleh sebelum tanggal mulai.";
        $jenis_pesan = "danger";

    } else {

        try {

            $pdo->beginTransaction();

            // 1. SIMPAN DATA KAS MINGGUAN
            $stmt = $pdo->prepare("
                INSERT INTO kas_mingguan
                (
                    nama_kas,
                    nominal,
                    tanggal_mulai,
                    tanggal_jatuh_tempo,
                    keterangan
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $nama_kas,
                $nominal,
                $tanggal_mulai,
                $tanggal_jatuh_tempo,
                $keterangan
            ]);

            $id_kas = $pdo->lastInsertId();

            if (!$id_kas) {
                throw new Exception("ID kas mingguan gagal dibuat.");
            }

            // 2. TENTUKAN BULAN DAN MINGGU
            $bulan = date('F Y', strtotime($tanggal_mulai));

            $minggu_ke = (int) ceil(
                (int)date('j', strtotime($tanggal_mulai)) / 7
            );

            // 3. SIMPAN TAGIHAN MINGGUAN
            $stmt = $pdo->prepare("
                INSERT INTO tagihan_mingguan
                (
                    id_kas,
                    bulan,
                    minggu_ke,
                    nominal,
                    batas_tanggal
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $id_kas,
                $bulan,
                $minggu_ke,
                $nominal,
                $tanggal_jatuh_tempo
            ]);

            $id_tagihan = $pdo->lastInsertId();

            if (!$id_tagihan) {
                throw new Exception("ID tagihan mingguan gagal dibuat.");
            }

            // 4. BUAT TAGIHAN UNTUK SEMUA MAHASISWA
            $stmt = $pdo->prepare("
                INSERT INTO pembayaran_tagihan
                (
                    id_user,
                    id_tagihan,
                    status
                )
                SELECT
                    id_user,
                    ?,
                    'Belum Bayar'
                FROM users
                WHERE role = 'mahasiswa'
            ");

            $stmt->execute([$id_tagihan]);

            // 5. SIMPAN SEMUA PROSES
            $pdo->commit();

            header("Location: kas_mingguan.php?status=berhasil");
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Gagal menyimpan kas mingguan: " . $e->getMessage());

            // Pesan sementara untuk mengetahui penyebab error
            $pesan = "Gagal menyimpan: " . $e->getMessage();
            $jenis_pesan = "danger";
        }
    }
}

// ======================================
// PESAN BERHASIL
// ======================================

if (($_GET['status'] ?? '') === 'berhasil') {
    $pesan = "Kas mingguan dan tagihan mahasiswa berhasil dibuat.";
    $jenis_pesan = "success";
}

// ======================================
// AMBIL DATA KAS MINGGUAN
// ======================================

try {

    $data_kas = $db->sql("
        SELECT *
        FROM kas_mingguan
        ORDER BY tanggal_mulai DESC, id_kas DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    $data_kas = [];
    error_log("Gagal mengambil data kas mingguan: " . $e->getMessage());

    $pesan = "Gagal mengambil data kas mingguan: " . $e->getMessage();
    $jenis_pesan = "danger";
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Kas Mingguan | SMART KAS MAHASISWA</title>

    <link rel="stylesheet" href="../assets/css/adminlte.css">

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
                    <a href="dashboard.php" class="nav-link">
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
                            <a href="profil.php" class="dropdown-item">
                                Profil
                            </a>
                        </li>

                        <li>
                            <a href="../logout.php" class="dropdown-item">
                                Logout
                            </a>
                        </li>

                    </ul>

                </li>

            </ul>

        </div>

    </nav>

    <!-- SIDEBAR -->
    <aside class="app-sidebar bg-body-secondary shadow"
        data-bs-theme="dark">

        <div class="sidebar-brand">

            <a href="dashboard.php" class="brand-link">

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

        <div class="sidebar-wrapper">

            <nav class="mt-2">

                <ul class="nav sidebar-menu flex-column"
                    data-lte-toggle="treeview"
                    role="menu"
                    data-accordion="false">

                    <li class="nav-header">MENU ADMIN</li>

                    <li class="nav-item">
                        <a href="dashboard.php" class="nav-link">
                            <i class="nav-icon bi bi-speedometer2"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="mahasiswa.php" class="nav-link">
                            <i class="nav-icon bi bi-people"></i>
                            <p>Data Mahasiswa</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="kas_mingguan.php" class="nav-link active">
                            <i class="nav-icon bi bi-calendar-check"></i>
                            <p>Kas Mingguan</p>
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
                            <i class="nav-icon bi bi-wallet2"></i>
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
                            <i class="nav-icon bi bi-person-circle"></i>
                            <p>Profil</p>
                        </a>
                    </li>

                    <li class="nav-header">AKUN</li>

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

    <!-- MAIN -->
    <main class="app-main">

        <div class="app-content-header">

            <div class="container-fluid">

                <h1 class="fs-3">Kas Mingguan</h1>

            </div>

        </div>

        <div class="app-content">

            <div class="container-fluid">

                <!-- PESAN -->
                <?php if ($pesan !== ''): ?>

                    <div class="alert alert-<?= aman($jenis_pesan) ?> alert-dismissible fade show">

                        <?= aman($pesan) ?>

                        <button type="button"
                            class="btn-close"
                            data-bs-dismiss="alert">
                        </button>

                    </div>

                <?php endif; ?>

                <!-- FORM TAMBAH KAS -->
                <div class="card card-primary card-outline">

                    <div class="card-header">

                        <h3 class="card-title">

                            <i class="bi bi-plus-circle me-2"></i>
                            Tambah Kas Mingguan

                        </h3>

                    </div>

                    <form method="POST">

                        <div class="card-body">

                            <div class="row">

                                <div class="col-md-6 mb-3">

                                    <label class="form-label">
                                        Nama Kas
                                    </label>

                                    <input type="text"
                                        name="nama_kas"
                                        class="form-control"
                                        placeholder="Contoh: Minggu Ke"
                                        required>

                                </div>

                                <div class="col-md-6 mb-3">

                                    <label class="form-label">
                                        Nominal (Rp)
                                    </label>

                                    <input type="text"
                                        class="form-control"
                                        value="Rp3.000"
                                        readonly>

                                </div>

                                <div class="col-md-6 mb-3">

                                    <label class="form-label">
                                        Tanggal Mulai
                                    </label>

                                    <input type="date"
                                        name="tanggal_mulai"
                                        class="form-control"
                                        required>

                                </div>

                                <div class="col-md-6 mb-3">

                                    <label class="form-label">
                                        Tanggal Jatuh Tempo
                                    </label>

                                    <input type="date"
                                        name="tanggal_jatuh_tempo"
                                        class="form-control"
                                        required>

                                </div>

                                <div class="col-12 mb-3">

                                    <label class="form-label">
                                        Keterangan
                                    </label>

                                    <textarea name="keterangan"
                                        class="form-control"
                                        rows="3"
                                        placeholder="Keterangan kas..."></textarea>

                                </div>

                            </div>

                        </div>

                        <div class="card-footer">

                            <button type="submit"
                                name="simpan"
                                class="btn btn-primary">

                                <i class="bi bi-save me-1"></i>
                                Simpan Kas

                            </button>

                        </div>

                    </form>

                </div>

                <!-- TABEL DATA KAS -->
                <div class="card">

                    <div class="card-header">

                        <h3 class="card-title">
                            Data Kas Mingguan
                        </h3>

                    </div>

                    <div class="card-body table-responsive">

                        <table class="table table-bordered table-striped align-middle">

                            <thead>

                                <tr>
                                    <th>No</th>
                                    <th>Nama Kas</th>
                                    <th>Nominal</th>
                                    <th>Tanggal Mulai</th>
                                    <th>Jatuh Tempo</th>
                                    <th>Keterangan</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php if (!empty($data_kas)): ?>

                                    <?php $no = 1; ?>

                                    <?php foreach ($data_kas as $kas): ?>

                                        <tr>

                                            <td><?= $no++ ?></td>

                                            <td>
                                                <?= aman($kas['nama_kas']) ?>
                                            </td>

                                            <td class="text-success fw-bold">
                                                <?= rupiah($kas['nominal']) ?>
                                            </td>

                                            <td>
                                                <?= date(
                                                    'd-m-Y',
                                                    strtotime($kas['tanggal_mulai'])
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= date(
                                                    'd-m-Y',
                                                    strtotime($kas['tanggal_jatuh_tempo'])
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= aman($kas['keterangan'] ?? '-') ?>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>

                                        <td colspan="6" class="text-center">
                                            Belum ada data kas mingguan.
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

    </footer>

</div>

<script src="../assets/js/adminlte.js"></script>

</body>

</html>
