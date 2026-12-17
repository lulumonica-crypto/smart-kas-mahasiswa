<?php
session_start();

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$baseProject = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
$baseProject = ($baseProject === '') ? '/' : $baseProject . '/';
$baseAdmin = $baseProject . 'admin/';

if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: " . $baseProject . "index.php");
    exit;
}

require_once __DIR__ . '/../config/koneksi.php';

$db = new Database();

// Token keamanan untuk proses hapus
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fungsi keamanan output
function aman($data)
{
    return htmlspecialchars((string)($data ?? '-'), ENT_QUOTES, 'UTF-8');
}

// Ambil data mahasiswa
try {
    $hasil = $db->sql("
        SELECT *
        FROM users
        WHERE role = 'mahasiswa'
        ORDER BY id_user DESC
    ");

    if ($hasil instanceof PDOStatement) {
        $data_mahasiswa = $hasil->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $data_mahasiswa = is_array($hasil) ? $hasil : [];
    }

} catch (Throwable $e) {
    $data_mahasiswa = [];
    $error_data = "Gagal mengambil data mahasiswa. Periksa koneksi dan struktur tabel users.";
}

$total_mahasiswa = count($data_mahasiswa);

$pesan = $_SESSION['pesan'] ?? '';
$jenis_pesan = $_SESSION['jenis_pesan'] ?? 'info';

unset($_SESSION['pesan'], $_SESSION['jenis_pesan']);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Mahasiswa | SMART KAS MAHASISWA</title>

    <link rel="stylesheet" href="<?= aman($baseProject) ?>assets/css/adminlte.css">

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
                    <a href="<?= aman($baseAdmin) ?>dashboard.php" class="nav-link">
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
                            <a href="<?= aman($baseAdmin) ?>profil.php" class="dropdown-item">
                                <i class="bi bi-person me-2"></i>
                                Profil
                            </a>
                        </li>

                        <li><hr class="dropdown-divider"></li>

                        <li>
                            <a href="<?= aman($baseProject) ?>logout.php" class="dropdown-item">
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
            <a href="<?= aman($baseAdmin) ?>dashboard.php" class="brand-link">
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
                        <a href="<?= aman($baseAdmin) ?>dashboard.php" class="nav-link">
                            <i class="nav-icon bi bi-speedometer2"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>mahasiswa.php" class="nav-link active">
                            <i class="nav-icon bi bi-people"></i>
                            <p>Data Mahasiswa</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>kas_mingguan.php" class="nav-link">
                            <i class="nav-icon bi bi-calendar-check"></i>
                            <p>Kas Mingguan</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>pembayaran.php" class="nav-link">
                            <i class="nav-icon bi bi-cash-stack"></i>
                            <p>Pembayaran</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>pengeluaran.php" class="nav-link">
                            <i class="nav-icon bi bi-wallet2"></i>
                            <p>Pengeluaran Kas</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>laporan.php" class="nav-link">
                            <i class="nav-icon bi bi-file-earmark-bar-graph"></i>
                            <p>Laporan Kas</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>profil.php" class="nav-link">
                            <i class="nav-icon bi bi-person-circle"></i>
                            <p>Profil</p>
                        </a>
                    </li>

                    <li class="nav-header">AKUN</li>

                    <li class="nav-item">
                        <a href="<?= aman($baseProject) ?>logout.php" class="nav-link">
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
                        <h1 class="mb-0 fs-3">Data Mahasiswa</h1>
                    </div>

                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="<?= aman($baseAdmin) ?>dashboard.php">Home</a>
                            </li>
                            <li class="breadcrumb-item active">
                                Data Mahasiswa
                            </li>
                        </ol>
                    </div>
                </div>

            </div>
        </div>


        <div class="app-content">
            <div class="container-fluid">

                <!-- NOTIFIKASI -->
                <?php if ($pesan !== ''): ?>
                    <div class="alert alert-<?= aman($jenis_pesan) ?> alert-dismissible fade show">
                        <?= aman($pesan) ?>

                        <button type="button"
                                class="btn-close"
                                data-bs-dismiss="alert">
                        </button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error_data)): ?>
                    <div class="alert alert-danger">
                        <?= aman($error_data) ?>
                    </div>
                <?php endif; ?>


                <!-- TOTAL MAHASISWA -->
                <div class="row">

                    <div class="col-lg-3 col-6">

                        <div class="small-box text-bg-primary">

                            <div class="inner">
                                <h3><?= $total_mahasiswa ?></h3>
                                <p>Total Mahasiswa</p>
                            </div>

                            <i class="small-box-icon bi bi-people"></i>

                            <a href="#tabelMahasiswa"
                               class="small-box-footer link-light">
                                Lihat Data
                                <i class="bi bi-arrow-right"></i>
                            </a>

                        </div>

                    </div>

                </div>


                <!-- TABEL MAHASISWA -->
                <div class="row">
                    <div class="col-12">

                        <div class="card">

                            <div class="card-header">

                                <h3 class="card-title">
                                    <i class="bi bi-people me-2"></i>
                                    Daftar Mahasiswa
                                </h3>

                                <div class="card-tools">
                                    <a href="<?= aman($baseAdmin) ?>mahasiswa_tambah.php"
                                       class="btn btn-primary btn-sm">
                                        <i class="bi bi-plus-circle"></i>
                                        Tambah Mahasiswa
                                    </a>
                                </div>

                            </div>


                            <div class="card-body">

                                <!-- PENCARIAN -->
                                <div class="row mb-3">
                                    <div class="col-md-4">

                                        <div class="input-group">
                                            <span class="input-group-text">
                                                <i class="bi bi-search"></i>
                                            </span>

                                            <input type="text"
                                                   id="cariMahasiswa"
                                                   class="form-control"
                                                   placeholder="Cari NIM atau nama mahasiswa...">
                                        </div>

                                    </div>
                                </div>


                                <!-- DATA TABEL -->
                                <div class="table-responsive">

                                    <table class="table table-bordered table-striped table-hover align-middle"
                                           id="tabelMahasiswa">

                                        <thead class="table-light">
                                            <tr>
                                                <th width="5%">No</th>
                                                <th>NIM</th>
                                                <th>Nama Mahasiswa</th>
                                                <th>Nomor HP</th>
                                                <th>Role</th>
                                                <th width="15%">Aksi</th>
                                            </tr>
                                        </thead>

                                        <tbody>

                                            <?php if (!empty($data_mahasiswa)): ?>

                                                <?php $no = 1; ?>

                                                <?php foreach ($data_mahasiswa as $mhs): ?>

                                                    <tr>

                                                        <td><?= $no++ ?></td>

                                                        <td>
                                                            <?= aman($mhs['nim'] ?? '-') ?>
                                                        </td>

                                                        <td>
                                                            <?= aman(
                                                                $mhs['nama_lengkap']
                                                                ?? $mhs['nama']
                                                                ?? '-'
                                                            ) ?>
                                                        </td>

                                                        <td>
                                                            <?= aman($mhs['no_hp'] ?? '-') ?>
                                                        </td>

                                                        <td>
                                                            <span class="badge text-bg-success">
                                                                Mahasiswa
                                                            </span>
                                                        </td>

                                                        <td>

                                                            <a href="<?= aman($baseAdmin) ?>mahasiswa_edit.php?id=<?= (int)$mhs['id_user'] ?>"
                                                               class="btn btn-warning btn-sm"
                                                               title="Edit">
                                                                <i class="bi bi-pencil-square"></i>
                                                            </a>

                                                            <form action="<?= aman($baseAdmin) ?>mahasiswa_hapus.php"
                                                                  method="POST"
                                                                  class="d-inline form-hapus-mahasiswa">

                                                                <input type="hidden"
                                                                       name="id_user"
                                                                       value="<?= (int)$mhs['id_user'] ?>">

                                                                <input type="hidden"
                                                                       name="csrf_token"
                                                                       value="<?= aman($_SESSION['csrf_token']) ?>">

                                                                <button type="submit"
                                                                        class="btn btn-danger btn-sm"
                                                                        title="Hapus">
                                                                    <i class="bi bi-trash"></i>
                                                                </button>

                                                            </form>

                                                        </td>

                                                    </tr>

                                                <?php endforeach; ?>

                                            <?php else: ?>

                                                <tr>
                                                    <td colspan="6"
                                                        class="text-center text-muted">
                                                        Belum ada data mahasiswa.
                                                    </td>
                                                </tr>

                                            <?php endif; ?>

                                        </tbody>

                                    </table>

                                </div>

                            </div>


                            <div class="card-footer">
                                <small class="text-muted">
                                    Menampilkan <?= $total_mahasiswa ?> data mahasiswa.
                                </small>
                            </div>

                        </div>

                    </div>
                </div>

            </div>
        </div>

    </main>
    <!-- END MAIN CONTENT -->


    <footer class="app-footer">
        <strong>SMART KAS MAHASISWA</strong>
    </footer>

</div>

<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script src="<?= aman($baseProject) ?>assets/js/adminlte.js"></script>

<script>
// PENCARIAN MAHASISWA
document.getElementById('cariMahasiswa').addEventListener('keyup', function () {

    let keyword = this.value.toLowerCase();

    let baris = document.querySelectorAll('#tabelMahasiswa tbody tr');

    baris.forEach(function (row) {

        let isi = row.textContent.toLowerCase();

        row.style.display = isi.includes(keyword) ? '' : 'none';

    });

});


// KONFIRMASI HAPUS MAHASISWA DENGAN SWEETALERT2
document.querySelectorAll('.form-hapus-mahasiswa').forEach(function (form) {

    form.addEventListener('submit', function (event) {

        event.preventDefault();

        Swal.fire({
            title: 'Yakin ingin menghapus?',
            text: 'Apakah kamu yakin ingin menghapus data mahasiswa ini?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Ya, Hapus',
            cancelButtonText: 'Batal',
            reverseButtons: true
        }).then(function (result) {

            if (result.isConfirmed) {
                form.submit();
            }

        });

    });

});
</script>

</body>
</html>
