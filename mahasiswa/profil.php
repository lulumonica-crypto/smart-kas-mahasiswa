
<?php
session_start();

// DETEKSI OTOMATIS ALAMAT PROYEK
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

$baseMahasiswa = $baseProject . 'mahasiswa/';

// CEK LOGIN
if (
    !isset($_SESSION['login']) ||
    $_SESSION['login'] !== true
) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

// CEK ROLE MAHASISWA
if (($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header("Location: " . $baseProject . "index.php");
    exit;
}

// KONEKSI DATABASE
require_once __DIR__ . '/../config/koneksi.php';
$db = new Database();

// FUNGSI
function aman($data)
{
    return htmlspecialchars(
        (string)($data ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$pesan = '';
$jenis_pesan = 'success';
$id_user = (int)($_SESSION['id_user'] ?? 0);

// CEK ID USER
if ($id_user <= 0) {
    die("ID pengguna tidak ditemukan. Silakan login kembali.");
}

// AMBIL DATA MAHASISWA
try {
    $data_mahasiswa = $db->sql("
        SELECT id_user, nim, nama_lengkap, no_hp
        FROM users
        WHERE id_user = :id_user
        AND role = 'mahasiswa'
        LIMIT 1
    ", [
        'id_user' => $id_user
    ]);

    $mahasiswa = $data_mahasiswa->fetch(PDO::FETCH_ASSOC);

    if (!$mahasiswa) {
        die("Data mahasiswa tidak ditemukan.");
    }

} catch (Throwable $e) {
    error_log("Gagal mengambil data profil: " . $e->getMessage());
    die("Gagal mengambil data profil.");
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

    } elseif ($password_baru !== '' && strlen($password_baru) < 6) {

        $pesan = 'Password minimal 6 karakter.';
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

                // UPDATE DATA PROFIL
                $db->sql("
                    UPDATE users
                    SET nama_lengkap = :nama,
                        nim = :nim,
                        no_hp = :no_hp
                    WHERE id_user = :id_user
                    AND role = 'mahasiswa'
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
                        AND role = 'mahasiswa'
                    ", [
                        'password' => $password_sql,
                        'id_user' => $id_user
                    ]);
                }

                // UPDATE SESSION
                $_SESSION['nama'] = $nama;
                $_SESSION['nim'] = $nim;

                $pesan = 'Profil berhasil diperbarui.';
                $jenis_pesan = 'success';

                // AMBIL ULANG DATA
                $data_mahasiswa = $db->sql("
                    SELECT id_user, nim, nama_lengkap, no_hp
                    FROM users
                    WHERE id_user = :id_user
                    AND role = 'mahasiswa'
                    LIMIT 1
                ", [
                    'id_user' => $id_user
                ]);

                $mahasiswa = $data_mahasiswa->fetch(PDO::FETCH_ASSOC) ?: $mahasiswa;
            }

        } catch (Throwable $e) {

            error_log("Gagal memperbarui profil: " . $e->getMessage());

            $pesan = 'Gagal memperbarui profil. Silakan coba kembali.';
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

    <title>Profil Mahasiswa | SMART KAS MAHASISWA</title>

    <link rel="stylesheet"
          href="<?= $baseProject ?>assets/css/adminlte.css">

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
                    <a href="<?= $baseMahasiswa ?>dashboard.php"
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
                        <?= aman($mahasiswa['nama_lengkap'] ?? 'Mahasiswa') ?>

                    </a>

                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a href="<?= $baseMahasiswa ?>profil.php"
                               class="dropdown-item">
                                <i class="bi bi-person me-2"></i>
                                Profil Saya
                            </a>
                        </li>

                        <li><hr class="dropdown-divider"></li>

                        <li>
                            <a href="<?= $baseProject ?>logout.php"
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
    <?php include __DIR__ . '/sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">

                <div class="row">
                    <div class="col-sm-6">
                        <h1 class="mb-0 fs-3">Profil Mahasiswa</h1>
                    </div>

                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="<?= $baseMahasiswa ?>dashboard.php">
                                    Home
                                </a>
                            </li>

                            <li class="breadcrumb-item active">
                                Profil Saya
                            </li>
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

                        <button type="button"
                                class="btn-close"
                                data-bs-dismiss="alert">
                        </button>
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
                                    <?= aman($mahasiswa['nama_lengkap']) ?>
                                </h3>

                                <p class="text-muted text-center">
                                    Mahasiswa
                                </p>

                                <hr>

                                <strong>
                                    <i class="bi bi-card-text me-1"></i>
                                    NIM
                                </strong>

                                <p class="text-muted">
                                    <?= aman($mahasiswa['nim']) ?>
                                </p>

                                <hr>

                                <strong>
                                    <i class="bi bi-telephone me-1"></i>
                                    Nomor HP
                                </strong>

                                <p class="text-muted">
                                    <?= aman($mahasiswa['no_hp'] ?: '-') ?>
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
                                    Edit Profil Mahasiswa
                                </h3>
                            </div>

                            <form method="POST"
                                  action="<?= $baseMahasiswa ?>profil.php">

                                <div class="card-body">

                                    <div class="mb-3">
                                        <label class="form-label">
                                            Nama Lengkap
                                        </label>

                                        <input type="text"
                                               name="nama_lengkap"
                                               class="form-control"
                                               value="<?= aman($mahasiswa['nama_lengkap']) ?>"
                                               required>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">
                                            NIM
                                        </label>

                                        <input type="text"
                                               name="nim"
                                               class="form-control"
                                               value="<?= aman($mahasiswa['nim']) ?>"
                                               required>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">
                                            Nomor HP
                                        </label>

                                        <input type="text"
                                               name="no_hp"
                                               class="form-control"
                                               value="<?= aman($mahasiswa['no_hp']) ?>">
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
                                    <button type="submit"
                                            class="btn btn-primary">
                                        <i class="bi bi-save me-1"></i>
                                        Simpan Perubahan
                                    </button>

                                    <a href="<?= $baseMahasiswa ?>dashboard.php"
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
