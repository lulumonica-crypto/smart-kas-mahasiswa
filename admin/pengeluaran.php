<?php
session_start();

// BASE URL OTOMATIS UNTUK LOCALHOST DAN HOSTING
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$baseProject = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
$baseProject = ($baseProject === '') ? '/' : $baseProject . '/';
$baseAdmin = $baseProject . 'admin/';

// CEK LOGIN DAN ROLE ADMIN
if (
    !isset($_SESSION['login']) ||
    $_SESSION['login'] !== true ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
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
function rupiah($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// =========================
// HITUNG SALDO KAS
// =========================
function hitungSaldoKas($pdo)
{
    $stmt = $pdo->query("
        SELECT COALESCE(SUM(total_nominal), 0)
        FROM pembayaran
        WHERE status_konfirmasi = 'Lunas'
    ");

    $totalPemasukan = (float)$stmt->fetchColumn();

    $stmt = $pdo->query("
        SELECT COALESCE(SUM(nominal), 0)
        FROM pengeluaran
        WHERE sumber_dana = 'Kas Kelas'
    ");

    $totalPengeluaran = (float)$stmt->fetchColumn();

    return [
        'pemasukan' => $totalPemasukan,
        'pengeluaran' => $totalPengeluaran,
        'saldo' => $totalPemasukan - $totalPengeluaran
    ];
}

$error = '';
$success = '';

// =========================
// TOKEN KEAMANAN
// =========================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// =========================
// PROSES TAMBAH DAN HAPUS
// =========================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (!hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )) {
            throw new Exception('Permintaan tidak valid. Silakan muat ulang halaman.');
        }

        $aksi = $_POST['aksi'] ?? '';

        // =========================
        // TAMBAH PENGELUARAN
        // =========================
        if ($aksi === 'tambah') {

            $nominal = (float)($_POST['nominal'] ?? 0);
            $keterangan = trim($_POST['keterangan'] ?? '');
            $tanggal = $_POST['tanggal'] ?? '';
            $metode = $_POST['metode'] ?? 'Cash';

            $idAdmin = (int)($_SESSION['id_user'] ?? 0);

            if ($nominal <= 0 || $keterangan === '' || $tanggal === '') {
                throw new Exception('Lengkapi semua data pengeluaran dengan benar.');
            }

            if (!in_array($metode, ['Cash', 'QRIS'], true)) {
                throw new Exception('Metode pembayaran tidak valid.');
            }

            $tanggalObj = DateTime::createFromFormat('Y-m-d', $tanggal);

            if (!$tanggalObj || $tanggalObj->format('Y-m-d') !== $tanggal) {
                throw new Exception('Tanggal pengeluaran tidak valid.');
            }

            if ($idAdmin <= 0) {
                throw new Exception('ID admin tidak ditemukan dalam session. Silakan login ulang.');
            }

            // PASTIKAN ADMIN TERDAFTAR
            $cekAdmin = $pdo->prepare("
                SELECT id_user
                FROM users
                WHERE id_user = ?
                AND role = 'admin'
            ");

            $cekAdmin->execute([$idAdmin]);

            if (!$cekAdmin->fetch()) {
                throw new Exception('ID admin tidak ditemukan di database users.');
            }

            // HITUNG SALDO TERBARU
            $saldoKas = hitungSaldoKas($pdo);

            if ($saldoKas['saldo'] <= 0) {
                throw new Exception(
                    'Pengeluaran tidak dapat ditambahkan karena saldo kas masih kosong.'
                );
            }

            if ($nominal > $saldoKas['saldo']) {
                throw new Exception(
                    'Saldo kas tidak mencukupi. Saldo tersedia: ' .
                    rupiah($saldoKas['saldo'])
                );
            }

            // SIMPAN PENGELUARAN DARI KAS KELAS
            $stmt = $pdo->prepare("
                INSERT INTO pengeluaran
                (tanggal, keterangan, nominal, metode, dicatat_oleh, sumber_dana)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $tanggal,
                $keterangan,
                $nominal,
                $metode,
                $idAdmin,
                'Kas Kelas'
            ]);

            $success = 'Pengeluaran berhasil disimpan!';
        }

        // =========================
        // HAPUS PENGELUARAN
        // =========================
        elseif ($aksi === 'hapus') {

            $id = (int)($_POST['id_pengeluaran'] ?? 0);

            if ($id <= 0) {
                throw new Exception('ID pengeluaran tidak valid.');
            }

            $stmt = $pdo->prepare("
                DELETE FROM pengeluaran
                WHERE id_pengeluaran = ?
            ");

            $stmt->execute([$id]);

            if ($stmt->rowCount() > 0) {
                $success = 'Pengeluaran berhasil dihapus!';
            } else {
                throw new Exception('Data pengeluaran tidak ditemukan.');
            }
        }

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// =========================
// AMBIL SALDO DAN DATA
// =========================
$saldoKas = hitungSaldoKas($pdo);

$stmt = $pdo->query("
    SELECT *
    FROM pengeluaran
    ORDER BY tanggal DESC, id_pengeluaran DESC
");

$dataPengeluaran = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalPengeluaran = $saldoKas['pengeluaran'];
$totalPemasukan = $saldoKas['pemasukan'];
$saldoTersedia = $saldoKas['saldo'];
$jumlahPengeluaran = count($dataPengeluaran);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Pengeluaran Kas - SMART KAS MAHASISWA</title>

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
                       href="#"
                       role="button">
                        <i class="bi bi-list"></i>
                    </a>
                </li>

                <li class="nav-item">
                    <a href="<?= $baseAdmin ?>dashboard.php" class="nav-link">
                        SMART KAS MAHASISWA
                    </a>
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
                <?= e($_SESSION['nama'] ?? 'Pengguna') ?>
            </span>

            <small class="text-white-50">
                / <?= ucfirst(e($_SESSION['role'] ?? 'mahasiswa')) ?>
            </small>

        </div>

        <div class="sidebar-wrapper">

            <nav class="mt-2">

                <ul class="nav sidebar-menu flex-column" role="menu">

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
                        <a href="<?= $baseAdmin ?>pengeluaran.php" class="nav-link active">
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
                <h3 class="mb-0">Pengeluaran Kas</h3>
            </div>
        </div>

        <div class="app-content">

            <div class="container-fluid">

                <!-- PESAN -->
                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <?= e($success) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <!-- RINGKASAN SALDO -->
                <div class="row">

                    <div class="col-md-4">
                        <div class="card text-bg-success">
                            <div class="card-body">
                                <h5>Total Pemasukan</h5>
                                <h3><?= rupiah($totalPemasukan) ?></h3>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="card text-bg-danger">
                            <div class="card-body">
                                <h5>Total Pengeluaran</h5>
                                <h3><?= rupiah($totalPengeluaran) ?></h3>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="card text-bg-primary">
                            <div class="card-body">
                                <h5>Saldo Kas Tersedia</h5>
                                <h3><?= rupiah($saldoTersedia) ?></h3>
                            </div>
                        </div>
                    </div>

                </div>
                <!-- END RINGKASAN -->

                <!-- FORM TAMBAH PENGELUARAN -->
                <div class="row">

                    <div class="col-md-6">

                        <div class="card card-primary card-outline">

                            <div class="card-header">
                                <h3 class="card-title">
                                    <i class="bi bi-plus-circle me-1"></i>
                                    Tambah Pengeluaran
                                </h3>
                            </div>

                            <form method="POST">

                                <input type="hidden" name="csrf_token"
                                       value="<?= e($_SESSION['csrf_token']) ?>">

                                <input type="hidden" name="aksi" value="tambah">

                                <div class="card-body">

                                    <div class="mb-3">

                                        <label class="form-label">
                                            Nominal Pengeluaran
                                        </label>

                                        <input type="number"
                                               name="nominal"
                                               class="form-control"
                                               min="1"
                                               step="1"
                                               max="<?= max(0, $saldoTersedia) ?>"
                                               placeholder="Masukkan nominal"
                                               required>

                                        <small class="text-muted">
                                            Saldo tersedia: <?= rupiah($saldoTersedia) ?>
                                        </small>

                                    </div>

                                    <div class="mb-3">

                                        <label class="form-label">
                                            Keterangan
                                        </label>

                                        <textarea name="keterangan"
                                                  class="form-control"
                                                  rows="3"
                                                  placeholder="Contoh: Membeli alat kebersihan"
                                                  required></textarea>

                                    </div>

                                    <div class="mb-3">

                                        <label class="form-label">
                                            Tanggal
                                        </label>

                                        <input type="date"
                                               name="tanggal"
                                               class="form-control"
                                               value="<?= date('Y-m-d') ?>"
                                               required>

                                    </div>

                                    <div class="mb-3">

                                        <label class="form-label">
                                            Metode Pembayaran
                                        </label>

                                        <select name="metode"
                                                class="form-select"
                                                required>

                                            <option value="Cash">Cash</option>
                                            <option value="QRIS">QRIS</option>

                                        </select>

                                    </div>

                                    <div class="mb-3">

                                        <label class="form-label">
                                            Sumber Dana
                                        </label>

                                        <input type="text"
                                               class="form-control"
                                               value="Kas Kelas"
                                               readonly>

                                    </div>

                                </div>

                                <div class="card-footer">

                                    <button type="submit"
                                            class="btn btn-primary"
                                            <?= $saldoTersedia <= 0 ? 'disabled' : '' ?>>

                                        <i class="bi bi-save me-1"></i>
                                        Simpan Pengeluaran

                                    </button>

                                    <?php if ($saldoTersedia <= 0): ?>

                                        <small class="d-block text-danger mt-2">
                                            Pengeluaran belum bisa ditambahkan karena saldo kas kosong.
                                        </small>

                                    <?php endif; ?>

                                </div>

                            </form>

                        </div>

                    </div>

                </div>
                <!-- END FORM -->

                <!-- DAFTAR PENGELUARAN -->
                <div class="card">

                    <div class="card-header">
                        <h3 class="card-title">
                            Daftar Pengeluaran Kas
                        </h3>
                    </div>

                    <div class="card-body table-responsive">

                        <table class="table table-bordered table-striped align-middle">

                            <thead>
                                <tr>
                                    <th width="50">No</th>
                                    <th>Tanggal</th>
                                    <th>Keterangan</th>
                                    <th>Nominal</th>
                                    <th>Metode</th>
                                    <th>Sumber Dana</th>
                                    <th>Dicatat Oleh</th>
                                    <th width="170">Aksi</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (empty($dataPengeluaran)): ?>

                                <tr>
                                    <td colspan="8" class="text-center">
                                        Belum ada data pengeluaran.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($dataPengeluaran as $i => $row): ?>

                                    <tr>

                                        <td><?= $i + 1 ?></td>

                                        <td>
                                            <?= date('d-m-Y', strtotime($row['tanggal'])) ?>
                                        </td>

                                        <td>
                                            <?= e($row['keterangan']) ?>
                                        </td>

                                        <td>
                                            <?= rupiah($row['nominal']) ?>
                                        </td>

                                        <td>
                                            <?= e($row['metode']) ?>
                                        </td>

                                        <td>
                                            <?= e($row['sumber_dana']) ?>
                                        </td>

                                        <td>
                                            <?= e($row['dicatat_oleh']) ?>
                                        </td>

                                        <td>

                                            <form method="POST"
                                                  class="d-inline"
                                                  onsubmit="return confirm('Yakin ingin menghapus pengeluaran ini?')">

                                                <input type="hidden"
                                                       name="csrf_token"
                                                       value="<?= e($_SESSION['csrf_token']) ?>">

                                                <input type="hidden"
                                                       name="aksi"
                                                       value="hapus">

                                                <input type="hidden"
                                                       name="id_pengeluaran"
                                                       value="<?= (int)$row['id_pengeluaran'] ?>">

                                                <button type="submit"
                                                        class="btn btn-danger btn-sm">

                                                    <i class="bi bi-trash"></i>
                                                    Hapus

                                                </button>

                                            </form>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </div>
                <!-- END DAFTAR PENGELUARAN -->

            </div>

        </div>

    </main>
    <!-- END MAIN CONTENT -->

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