
<?php
session_start();

if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Koneksi PDO
try {
    $pdo = new PDO(
        "mysql:host=localhost;port=3306;dbname=db_kas_mahasiswa;charset=utf8mb4",
        "root",
        ""
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (PDOException $e) {
    die("Koneksi database gagal: " . htmlspecialchars($e->getMessage()));
}

// Ambil ID mahasiswa
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header("Location: mahasiswa.php");
    exit;
}

// Ambil data mahasiswa
$stmt = $pdo->prepare("
    SELECT *
    FROM users
    WHERE id_user = :id AND role = 'mahasiswa'
    LIMIT 1
");

$stmt->execute([':id' => $id]);
$mahasiswa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mahasiswa) {
    echo "<script>
        alert('Data mahasiswa tidak ditemukan!');
        window.location='mahasiswa.php';
    </script>";
    exit;
}

// Sesuaikan nama kolom dengan tabel users
$kolomNim = array_key_exists('nim', $mahasiswa)
    ? 'nim'
    : (array_key_exists('username', $mahasiswa) ? 'username' : null);

$kolomNama = array_key_exists('nama_lengkap', $mahasiswa)
    ? 'nama_lengkap'
    : (array_key_exists('nama', $mahasiswa) ? 'nama' : null);

$kolomHp = array_key_exists('no_hp', $mahasiswa) ? 'no_hp' : null;

if (!$kolomNama) {
    die("Kolom nama mahasiswa tidak ditemukan pada tabel users.");
}

$error = '';
$berhasil = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nim = trim($_POST['nim'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($nama === '') {
        $error = "Nama mahasiswa wajib diisi.";
    } else {
        try {
            $dataUpdate = [];
            $parameter = [':id' => $id];

            if ($kolomNim) {
                $dataUpdate[] = "`$kolomNim` = :nim";
                $parameter[':nim'] = $nim;
            }

            $dataUpdate[] = "`$kolomNama` = :nama";
            $parameter[':nama'] = $nama;

            if ($kolomHp) {
                $dataUpdate[] = "`$kolomHp` = :no_hp";
                $parameter[':no_hp'] = $no_hp;
            }

            // Password hanya diubah jika diisi
            if ($password !== '') {
                if (strlen($password) < 6) {
                    throw new Exception("Password minimal 6 karakter.");
                }

                $dataUpdate[] = "`password` = :password";
                $parameter[':password'] = md5($password);
            }

            $sql = "
                UPDATE users
                SET " . implode(', ', $dataUpdate) . "
                WHERE id_user = :id AND role = 'mahasiswa'
            ";

            $update = $pdo->prepare($sql);
            $update->execute($parameter);

            $berhasil = true;

        } catch (PDOException $e) {
            $error = "Gagal memperbarui data. Periksa apakah NIM sudah digunakan.";
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }

    // Pertahankan nilai input jika validasi gagal
    $mahasiswa[$kolomNim ?? 'nim'] = $nim;
    $mahasiswa[$kolomNama] = $nama;

    if ($kolomHp) {
        $mahasiswa[$kolomHp] = $no_hp;
    }
}

function aman($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$nimValue = $kolomNim ? ($mahasiswa[$kolomNim] ?? '') : '';
$namaValue = $mahasiswa[$kolomNama] ?? '';
$hpValue = $kolomHp ? ($mahasiswa[$kolomHp] ?? '') : '';

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Mahasiswa | SMART KAS MAHASISWA</title>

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
                                <i class="bi bi-person me-2"></i> Profil
                            </a>
                        </li>

                        <li><hr class="dropdown-divider"></li>

                        <li>
                            <a href="../logout.php" class="dropdown-item">
                                <i class="bi bi-box-arrow-right me-2"></i> Logout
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
            <a href="dashboard.php" class="brand-link">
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
                            <i class="nav-icon bi bi-calendar-check"></i>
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
    <!-- END SIDEBAR -->


    <!-- MAIN CONTENT -->
    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">

                <div class="row">
                    <div class="col-sm-6">
                        <h1 class="mb-0 fs-3">Edit Mahasiswa</h1>
                    </div>

                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="dashboard.php">Home</a>
                            </li>

                            <li class="breadcrumb-item">
                                <a href="mahasiswa.php">Data Mahasiswa</a>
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

                            <form method="POST">

                                <div class="card-body">

                                    <?php if ($error !== ''): ?>
                                        <div class="alert alert-danger">
                                            <?= aman($error) ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($kolomNim): ?>
                                        <div class="mb-3">
                                            <label class="form-label">NIM</label>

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

                                    <a href="mahasiswa.php"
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
    <!-- END MAIN CONTENT -->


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

<script src="../assets/js/adminlte.js"></script>

<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<?php if ($berhasil): ?>
<script>
Swal.fire({
    icon: 'success',
    title: 'Berhasil!',
    text: 'Data mahasiswa berhasil diperbarui!',
    confirmButtonText: 'OK'
}).then(() => {
    window.location.href = 'mahasiswa.php';
});
</script>
<?php endif; ?>

</body>
</html>
