
<?php
session_start();

// BASE URL LOCAL DAN HOSTING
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

// KONEKSI DATABASE
require_once __DIR__ . '/../config/koneksi.php';
$db = new Database();

// FUNGSI
function aman($data)
{
    return htmlspecialchars((string)($data ?? ''), ENT_QUOTES, 'UTF-8');
}

$pesan = '';
$jenis_pesan = 'success';
$id_user = (int)($_SESSION['id_user'] ?? 0);

if ($id_user <= 0) {
    die("ID pengguna tidak ditemukan di session. Silakan logout dan login kembali.");
}

// AMBIL DATA ADMIN
try {
    $data_admin = $db->sql("
        SELECT id_user, nim, nama_lengkap, no_hp
        FROM users
        WHERE id_user = :id_user AND role = 'admin'
        LIMIT 1
    ", ['id_user' => $id_user]);

    $admin = $data_admin->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        die("Data admin tidak ditemukan. Periksa ID pengguna dan role akun.");
    }

} catch (Throwable $e) {
    die("Gagal mengambil data profil: " . aman($e->getMessage()));
}

// PROSES UPDATE PROFIL
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama = trim($_POST['nama_lengkap'] ?? '');
    $nim = trim($_POST['nim'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $password_baru = $_POST['password_baru'] ?? '';

    if ($nama === '' || $nim === '') {
        $pesan = 'Nama lengkap dan NIM wajib diisi.';
        $jenis_pesan = 'danger';

    } else {

        try {
            // CEK NIM SUDAH DIGUNAKAN
            $cek_nim = $db->sql("
                SELECT id_user
                FROM users
                WHERE nim = :nim
                AND id_user != :id_user
                LIMIT 1
            ", [
                'nim' => $nim,
                'id_user' => $id_user
            ]);

            if ($cek_nim->fetch(PDO::FETCH_ASSOC)) {
                $pesan = 'NIM sudah digunakan akun lain.';
                $jenis_pesan = 'danger';

            } else {

                // VALIDASI PASSWORD
                if ($password_baru !== '' && strlen($password_baru) < 6) {
                    throw new Exception("Password minimal 6 karakter.");
                }

                // UPDATE DATA PROFIL
                $db->sql("
                    UPDATE users
                    SET nama_lengkap = :nama,
                        nim = :nim,
                        no_hp = :no_hp
                    WHERE id_user = :id_user
                    AND role = 'admin'
                ", [
                    'nama' => $nama,
                    'nim' => $nim,
                    'no_hp' => $no_hp,
                    'id_user' => $id_user
                ]);

                // UPDATE PASSWORD JIKA DIISI
                if ($password_baru !== '') {
                    $password_sql = md5($password_baru);

                    $db->sql("
                        UPDATE users
                        SET password = :password
                        WHERE id_user = :id_user
                        AND role = 'admin'
                    ", [
                        'password' => $password_sql,
                        'id_user' => $id_user
                    ]);
                }

                // UPDATE SESSION
                $_SESSION['nama'] = $nama;

                $pesan = 'Profil berhasil diperbarui.';
                $jenis_pesan = 'success';

                // AMBIL ULANG DATA
                $data_admin = $db->sql("
                    SELECT id_user, nim, nama_lengkap, no_hp
                    FROM users
                    WHERE id_user = :id_user
                    LIMIT 1
                ", ['id_user' => $id_user]);

                $admin = $data_admin->fetch(PDO::FETCH_ASSOC) ?: $admin;
            }

        } catch (Throwable $e) {
            $pesan = 'Gagal memperbarui profil: ' . $e->getMessage();
            $jenis_pesan = 'danger';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Profil Admin | SMART KAS MAHASISWA</title>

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
                    <a class="nav-link" data-lte-toggle="sidebar" href="#">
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
                        <?= aman($admin['nama_lengkap'] ?? 'Admin') ?>
                    </a>

                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a href="<?= $baseAdmin ?>profil.php" class="dropdown-item">
                                <i class="bi bi-person me-2"></i> Profil
                            </a>
                        </li>

                        <li><hr class="dropdown-divider"></li>

                        <li>
                            <a href="<?= $baseProject ?>logout.php" class="dropdown-item">
                                <i class="bi bi-box-arrow-right me-2"></i> Logout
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
            <a href="<?= $baseAdmin ?>dashboard.php" class="brand-link">
                <span class="brand-text fw-light">
                    <b>SMART KAS</b> MAHASISWA
                </span>
            </a>
        </div>

        <!-- NAMA DAN ROLE PENGGUNA -->
        <div class="px-3 py-2 text-white">
            <span class="fw-semibold">
                <?= aman($admin['nama_lengkap'] ?? 'Pengguna') ?>
            </span>
            <small class="text-white-50">
                / <?= ucfirst(aman($_SESSION['role'] ?? 'admin')) ?>
            </small>
        </div>

        <!-- MENU SIDEBAR -->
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
                        <a href="<?= $baseAdmin ?>profil.php" class="nav-link active">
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
                        <h1 class="mb-0 fs-3">Profil Admin</h1>
                    </div>

                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="<?= $baseAdmin ?>dashboard.php">Home</a>
                            </li>
                            <li class="breadcrumb-item active">Profil</li>
                        </ol>
                    </div>
                </div>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <?php if ($pesan !== ''): ?>
                    <div class="alert alert-<?= aman($jenis_pesan) ?> alert-dismissible fade show">
                        <?= aman($pesan) ?>
                        <button type="button" class="btn-close"
                                data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row">

                    <!-- INFORMASI PROFIL -->
                    <div class="col-lg-4">

                        <div class="card card-primary card-outline">

                            <div class="card-body box-profile text-center">

                                <div class="mb-3">
                                    <i class="bi bi-person-circle"
                                       style="font-size: 90px;"></i>
                                </div>

                                <h3 class="profile-username text-center">
                                    <?= aman($admin['nama_lengkap']) ?>
                                </h3>

                                <p class="text-muted text-center">
                                    Administrator
                                </p>

                                <hr>

                                <strong>
                                    <i class="bi bi-card-text me-1"></i>
                                    NIM
                                </strong>

                                <p class="text-muted">
                                    <?= aman($admin['nim']) ?>
                                </p>

                                <hr>

                                <strong>
                                    <i class="bi bi-telephone me-1"></i>
                                    Nomor HP
                                </strong>

                                <p class="text-muted">
                                    <?= aman($admin['no_hp'] ?: '-') ?>
                                </p>

                            </div>
                        </div>

                    </div>

                    <!-- FORM EDIT PROFIL -->
                    <div class="col-lg-8">

                        <div class="card card-primary card-outline">

                            <div class="card-header">
                                <h3 class="card-title">
                                    <i class="bi bi-pencil-square me-2"></i>
                                    Edit Profil Admin
                                </h3>
                            </div>

                            <form method="POST">

                                <div class="card-body">

                                    <div class="mb-3">
                                        <label class="form-label">
                                            Nama Lengkap
                                        </label>

                                        <input type="text"
                                               name="nama_lengkap"
                                               class="form-control"
                                               value="<?= aman($admin['nama_lengkap']) ?>"
                                               required>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">
                                            NIM
                                        </label>

                                        <input type="text"
                                               name="nim"
                                               class="form-control"
                                               value="<?= aman($admin['nim']) ?>"
                                               required>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">
                                            Nomor HP
                                        </label>

                                        <input type="text"
                                               name="no_hp"
                                               class="form-control"
                                               value="<?= aman($admin['no_hp']) ?>">
                                    </div>

                                    <hr>

                                    <h5 class="mb-3">
                                        <i class="bi bi-lock me-2"></i>
                                        Ubah Password
                                    </h5>

                                    <div class="mb-3">
                                        <label class="form-label">
                                            Password Baru
                                        </label>

                                        <input type="password"
                                               name="password_baru"
                                               class="form-control"
                                               placeholder="Kosongkan jika tidak ingin mengubah password">

                                        <small class="text-muted">
                                            Password minimal 6 karakter.
                                        </small>
                                    </div>

                                </div>

                                <div class="card-footer">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-save me-1"></i>
                                        Simpan Perubahan
                                    </button>

                                    <a href="<?= $baseAdmin ?>dashboard.php"
                                       class="btn btn-secondary">
                                        Kembali
                                    </a>
                                </div>

                            </form>

                        </div>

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

<script src="<?= $baseProject ?>assets/js/adminlte.js"></script>

</body>
</html>
