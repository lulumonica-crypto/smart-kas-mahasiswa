
<?php
session_start();

require_once "../config/koneksi.php";
$database = new Database();

if (!isset($_SESSION['login']) || $_SESSION['role'] !== 'mahasiswa') {
    header("Location: ../login.php");
    exit;
}

$id_user = $_SESSION['id_user'];

// Mengambil riwayat pembayaran mahasiswa yang sedang login
$riwayat = $database->sql(
    "SELECT *
     FROM pembayaran
     WHERE id_user = '$id_user'
     ORDER BY tanggal_bayar DESC"
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Riwayat Pembayaran - SMART KAS MAHASISWA</title>

    <link rel="stylesheet" href="../assets/css/adminlte.css">
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <?php include "sidebar.php"; ?>

    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">
                <h3 class="mb-0">Riwayat Pembayaran</h3>
            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <div class="card card-primary card-outline">

                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-receipt me-2"></i>
                            Daftar Riwayat Pembayaran Kas
                        </h3>
                    </div>

                    <div class="card-body table-responsive">

                        <table class="table table-bordered table-striped align-middle">

                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tanggal Pembayaran</th>
                                    <th>Nominal</th>
                                    <th>Metode Pembayaran</th>
                                    <th>Status Konfirmasi</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if (!empty($riwayat)): ?>

                                    <?php $no = 1; ?>

                                    <?php foreach ($riwayat as $row): ?>

                                        <tr>
                                            <td><?= $no++; ?></td>

                                            <td>
                                                <?= date(
                                                    'd-m-Y H:i',
                                                    strtotime($row['tanggal_bayar'])
                                                ); ?>
                                            </td>

                                            <td>
                                                Rp <?= number_format(
                                                    $row['total_nominal'],
                                                    0,
                                                    ',',
                                                    '.'
                                                ); ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($row['metode_bayar']); ?>
                                            </td>

                                            <td>
                                                <?php if ($row['status_konfirmasi'] == 'Lunas'): ?>

                                                    <span class="badge text-bg-success">
                                                        Lunas
                                                    </span>

                                                <?php elseif ($row['status_konfirmasi'] == 'Ditolak'): ?>

                                                    <span class="badge text-bg-danger">
                                                        Ditolak
                                                    </span>

                                                <?php else: ?>

                                                    <span class="badge text-bg-warning">
                                                        Menunggu
                                                    </span>

                                                <?php endif; ?>
                                            </td>
                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="5" class="text-center">
                                            Belum ada riwayat pembayaran.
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

    <footer class="app-footer">
        <strong>SMART KAS MAHASISWA</strong>
    </footer>

</div>

<script src="../assets/js/adminlte.js"></script>

</body>
</html>
