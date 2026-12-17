<?php
session_start();

/*
|--------------------------------------------------------------------------
| BASE URL OTOMATIS
|--------------------------------------------------------------------------
*/
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$baseProject = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');

$baseProject = ($baseProject === '')
    ? '/'
    : $baseProject . '/';

$baseAdmin = $baseProject . 'admin/';

/*
|--------------------------------------------------------------------------
| CEK LOGIN ADMIN
|--------------------------------------------------------------------------
*/
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: " . $baseProject . "index.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| KONEKSI DATABASE HOSTING / LOCALHOST
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../config/koneksi.php';

$db = new Database();

/*
|--------------------------------------------------------------------------
| AMBIL PDO DARI CLASS DATABASE
|--------------------------------------------------------------------------
*/
try {
    $reflection = new ReflectionClass($db);
    $property = $reflection->getProperty('db');
    $property->setAccessible(true);

    $pdo = $property->getValue($db);

    if (!$pdo instanceof PDO) {
        throw new Exception('Koneksi PDO tidak tersedia.');
    }

} catch (Throwable $e) {
    error_log('Mahasiswa edit: ' . $e->getMessage());
    die('Koneksi database tidak dapat digunakan. Periksa config/koneksi.php.');
}

/*
|--------------------------------------------------------------------------
| FUNGSI BANTU
|--------------------------------------------------------------------------
*/
function aman($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| AMBIL ID MAHASISWA
|--------------------------------------------------------------------------
*/
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header("Location: " . $baseAdmin . "mahasiswa.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA MAHASISWA
|--------------------------------------------------------------------------
*/
try {
    $stmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE id_user = :id
          AND role = 'mahasiswa'
        LIMIT 1
    ");

    $stmt->execute([':id' => $id]);

    $mahasiswa = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Ambil data mahasiswa: ' . $e->getMessage());
    die('Gagal mengambil data mahasiswa dari database.');
}

if (!$mahasiswa) {
    header("Location: " . $baseAdmin . "mahasiswa.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| IDENTIFIKASI KOLOM DATABASE
|--------------------------------------------------------------------------
*/
$kolomNim = array_key_exists('nim', $mahasiswa)
    ? 'nim'
    : (array_key_exists('username', $mahasiswa) ? 'username' : null);

$kolomNama = array_key_exists('nama_lengkap', $mahasiswa)
    ? 'nama_lengkap'
    : (array_key_exists('nama', $mahasiswa) ? 'nama' : null);

$kolomHp = array_key_exists('no_hp', $mahasiswa)
    ? 'no_hp'
    : null;

if (!$kolomNama) {
    die('Kolom nama_lengkap atau nama tidak ditemukan pada tabel users.');
}

/*
|--------------------------------------------------------------------------
| PROSES UPDATE MAHASISWA
|--------------------------------------------------------------------------
*/
$error = '';
$berhasil = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nim = trim($_POST['nim'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($nama === '') {

        $error = 'Nama mahasiswa wajib diisi.';

    } elseif ($kolomNim && $nim === '') {

        $error = 'NIM wajib diisi.';

    } elseif ($password !== '' && strlen($password) < 6) {

        $error = 'Password minimal 6 karakter.';

    } else {

        try {

            $dataUpdate = [];
            $parameter = [
                ':id' => $id
            ];

            // Update NIM
            if ($kolomNim) {
                $dataUpdate[] = "`$kolomNim` = :nim";
                $parameter[':nim'] = $nim;
            }

            // Update nama
            $dataUpdate[] = "`$kolomNama` = :nama";
            $parameter[':nama'] = $nama;

            // Update nomor HP
            if ($kolomHp) {
                $dataUpdate[] = "`$kolomHp` = :no_hp";
                $parameter[':no_hp'] = $no_hp;
            }

            // Update password jika diisi
            if ($password !== '') {
                $dataUpdate[] = "`password` = :password";
                $parameter[':password'] = md5($password);
            }

            $sql = "
                UPDATE users
                SET " . implode(', ', $dataUpdate) . "
                WHERE id_user = :id
                  AND role = 'mahasiswa'
            ";

            $update = $pdo->prepare($sql);
            $update->execute($parameter);

            $berhasil = true;

        } catch (PDOException $e) {

            error_log('Update mahasiswa: ' . $e->getMessage());

            if ($e->getCode() === '23000') {
                $error = 'NIM sudah digunakan mahasiswa lain.';
            } else {
                $error = 'Gagal memperbarui data mahasiswa.';
            }
        }
    }

    // Pertahankan input jika validasi gagal
    if (!$berhasil) {

        if ($kolomNim) {
            $mahasiswa[$kolomNim] = $nim;
        }

        $mahasiswa[$kolomNama] = $nama;

        if ($kolomHp) {
            $mahasiswa[$kolomHp] = $no_hp;
        }
    }
}

/*
|--------------------------------------------------------------------------
| NILAI FORM
|--------------------------------------------------------------------------
*/
$nimValue = $kolomNim
    ? ($mahasiswa[$kolomNim] ?? '')
    : '';

$namaValue = $mahasiswa[$kolomNama] ?? '';

$hpValue = $kolomHp
    ? ($mahasiswa[$kolomHp] ?? '')
    : '';

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Edit Mahasiswa | SMART KAS MAHASISWA</title>

    <link rel="stylesheet"
          href="<?= aman($baseProject) ?>assets/css/adminlte.css">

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
                    <a href="<?= aman($baseAdmin) ?>dashboard.php"
                       class="nav-link">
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
                            <a href="<?= aman($baseAdmin) ?>profil.php"
                               class="dropdown-item">
                                <i class="bi bi-person me-2"></i>
                                Profil
                            </a>
                        </li>

                        <li>
                            <hr class="dropdown-divider">
                        </li>

                        <li>
                            <a href="<?= aman($baseProject) ?>logout.php"
                               class="dropdown-item">
                                <i class="bi bi-box-arrow-right me-2"></i>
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
            <a href="<?= aman($baseAdmin) ?>dashboard.php"
               class="brand-link">
                <span class="brand-text fw-light">
                    <b>SMART KAS</b> MAHASISWA
                </span>
            </a>
        </div>

        <div class="sidebar-wrapper">

            <nav class="mt-2">

                <ul class="nav sidebar-menu flex-column"
                    data-lte-toggle="treeview"
                    role="menu"
                    data-accordion="false">

                    <li class="nav-header">MENU ADMIN</li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>dashboard.php"
                           class="nav-link">
                            <i class="nav-icon bi bi-speedometer2"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>mahasiswa.php"
                           class="nav-link active">
                            <i class="nav-icon bi bi-people"></i>
                            <p>Data Mahasiswa</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>iuran.php"
                           class="nav-link">
                            <i class="nav-icon bi bi-calendar-check"></i>
                            <p>Iuran Mingguan</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>pembayaran.php"
                           class="nav-link">
                            <i class="nav-icon bi bi-cash-stack"></i>
                            <p>Pembayaran</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>pengeluaran.php"
                           class="nav-link">
                            <i class="nav-icon bi bi-wallet2"></i>
                            <p>Pengeluaran Kas</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>laporan.php"
                           class="nav-link">
                            <i class="nav-icon bi bi-file-earmark-bar-graph"></i>
                            <p>Laporan Kas</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= aman($baseAdmin) ?>profil.php"
                           class="nav-link">
                            <i class="nav-icon bi bi-person-circle"></i>
                            <p>Profil</p>
                        </a>
                    </li>

                    <li class="nav-header">AKUN</li>

                    <li class="nav-item">
                        <a href="<?= aman($baseProject) ?>logout.php"
                           class="nav-link">
                            <i class="nav-icon bi bi-box-arrow-right"></i>
                            <p>Logout</p>
                        </a>
                    </li>

                </ul>

            </nav>

        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">

                <div class="row">

                    <div class="col-sm-6">
                        <h1 class="mb-0 fs-3">
                            Edit Mahasiswa
                        </h1>
                    </div>

                    <div class="col-sm-6">

                        <ol class="breadcrumb float-sm-end">

                            <li class="breadcrumb-item">
                                <a href="<?= aman($baseAdmin) ?>dashboard.php">
                                    Home
                                </a>
                            </li>

                            <li class="breadcrumb-item">
                                <a href="<?= aman($baseAdmin) ?>mahasiswa.php">
                                    Data Mahasiswa
                                </a>
                            </li>

                            <li class="breadcrumb-item active">
                                Edit Mahasiswa
                            </li>

                        </ol>

                    </div>

                </div>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <div class="row">

                    <div class="col-md-8">

                        <div class="card card-warning card-outline">

                            <div class="card-header">

                                <h3 class="card-title">
                                    <i class="bi bi-pencil-square me-2"></i>
                                    Form Edit Mahasiswa
                                </h3>

                            </div>

                            <form method="POST"
                                  action="<?= aman($baseAdmin) ?>mahasiswa_edit.php?id=<?= (int)$id ?>">

                                <div class="card-body">

                                    <?php if ($error !== ''): ?>
                                        <div class="alert alert-danger">
                                            <?= aman($error) ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($kolomNim): ?>

                                        <div class="mb-3">

                                            <label class="form-label">
                                                NIM
                                            </label>

                                            <input type="text"
                                                   name="nim"
                                                   class="form-control"
                                                   value="<?= aman($nimValue) ?>"
                                                   required>

                                        </div>

                                    <?php endif; ?>

                                    <div class="mb-3">

                                        <label class="form-label">
                                            Nama Mahasiswa
                                        </label>

                                        <input type="text"
                                               name="nama"
                                               class="form-control"
                                               value="<?= aman($namaValue) ?>"
                                               required>

                                    </div>

                                    <?php if ($kolomHp): ?>

                                        <div class="mb-3">

                                            <label class="form-label">
                                                Nomor HP
                                            </label>

                                            <input type="text"
                                                   name="no_hp"
                                                   class="form-control"
                                                   value="<?= aman($hpValue) ?>">

                                        </div>

                                    <?php endif; ?>

                                    <hr>

                                    <div class="mb-3">

                                        <label class="form-label">
                                            Password Baru
                                        </label>

                                        <input type="password"
                                               name="password"
                                               class="form-control"
                                               minlength="6"
                                               placeholder="Kosongkan jika tidak ingin mengganti password">

                                        <small class="text-muted">
                                            Password lama tidak akan berubah
                                            jika kolom ini dikosongkan.
                                        </small>

                                    </div>

                                </div>

                                <div class="card-footer">

                                    <button type="submit"
                                            class="btn btn-warning">

                                        <i class="bi bi-save me-1"></i>
                                        Simpan Perubahan

                                    </button>

                                    <a href="<?= aman($baseAdmin) ?>mahasiswa.php"
                                       class="btn btn-secondary">

                                        <i class="bi bi-arrow-left me-1"></i>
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

        <div class="float-end d-none d-sm-inline">
            Sistem Kas Kelas
        </div>

        <strong>
            Copyright &copy; 2026 SMART KAS MAHASISWA.
        </strong>

        All rights reserved.

    </footer>

</div>

<script src="<?= aman($baseProject) ?>assets/js/adminlte.js"></script>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<?php if ($berhasil): ?>

<script>
Swal.fire({
    icon: 'success',
    title: 'Berhasil!',
    text: 'Data mahasiswa berhasil diperbarui!',
    confirmButtonText: 'OK'
}).then(() => {
    window.location.href = <?= json_encode($baseAdmin . 'mahasiswa.php') ?>;
});
</script>

<?php endif; ?>

</body>
</html>
