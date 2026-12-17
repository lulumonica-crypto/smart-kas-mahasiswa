
<?php
session_start();

require_once __DIR__ . '/../config/koneksi.php';

/* =========================
   BASE URL OTOMATIS
========================= */
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$baseProject = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
$baseProject = ($baseProject === '') ? '/' : $baseProject . '/';
$baseAdmin = $baseProject . 'admin/';

/* =========================
   CEK LOGIN ADMIN
========================= */
if (
    !isset($_SESSION['id_user']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

/* =========================
   KONEKSI DATABASE
========================= */
$db = new Database();

$reflection = new ReflectionClass($db);
$property = $reflection->getProperty('db');
$property->setAccessible(true);
$pdo = $property->getValue($db);

/* =========================
   FUNGSI BANTU
========================= */
if (!function_exists('aman')) {
    function aman($data) {
        return htmlspecialchars((string)($data ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('rupiah')) {
    function rupiah($angka) {
        return 'Rp ' . number_format((float)$angka, 0, ',', '.');
    }
}

function tanggalIndonesia($tanggal) {
    if (!$tanggal) return '-';
    return date('d-m-Y', strtotime($tanggal));
}

/* =========================
   FILTER TANGGAL
========================= */
$tanggalMulai = $_GET['mulai'] ?? '';
$tanggalAkhir = $_GET['akhir'] ?? '';

$whereMasuk = " WHERE p.status_konfirmasi = 'Lunas' ";
$whereKeluar = " WHERE 1=1 ";

$paramsMasuk = [];
$paramsKeluar = [];

if ($tanggalMulai !== '') {
    $whereMasuk .= " AND DATE(p.tanggal_bayar) >= :mulai ";
    $whereKeluar .= " AND DATE(tanggal) >= :mulai ";
    $paramsMasuk[':mulai'] = $tanggalMulai;
    $paramsKeluar[':mulai'] = $tanggalMulai;
}

if ($tanggalAkhir !== '') {
    $whereMasuk .= " AND DATE(p.tanggal_bayar) <= :akhir ";
    $whereKeluar .= " AND DATE(tanggal) <= :akhir ";
    $paramsMasuk[':akhir'] = $tanggalAkhir;
    $paramsKeluar[':akhir'] = $tanggalAkhir;
}

/* =========================
   AMBIL DATA PEMASUKAN
========================= */
$sqlMasuk = "
    SELECT
        p.tanggal_bayar AS tanggal,
        p.total_nominal AS nominal,
        p.metode_bayar AS metode,
        u.nama_lengkap AS keterangan,
        'Pemasukan' AS jenis
    FROM pembayaran p
    LEFT JOIN users u ON p.id_user = u.id_user
    $whereMasuk
    ORDER BY p.tanggal_bayar DESC
";

$stmtMasuk = $pdo->prepare($sqlMasuk);
$stmtMasuk->execute($paramsMasuk);
$dataMasuk = $stmtMasuk->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   AMBIL DATA PENGELUARAN
========================= */
$sqlKeluar = "
    SELECT
        tanggal,
        nominal,
        metode,
        keterangan,
        'Pengeluaran' AS jenis
    FROM pengeluaran
    $whereKeluar
    ORDER BY tanggal DESC
";

$stmtKeluar = $pdo->prepare($sqlKeluar);
$stmtKeluar->execute($paramsKeluar);
$dataKeluar = $stmtKeluar->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   HITUNG TOTAL
========================= */
$totalPemasukan = 0;
$totalPengeluaran = 0;

foreach ($dataMasuk as $row) {
    $totalPemasukan += (float)$row['nominal'];
}

foreach ($dataKeluar as $row) {
    $totalPengeluaran += (float)$row['nominal'];
}

$saldoKas = $totalPemasukan - $totalPengeluaran;

/* =========================
   GABUNG RIWAYAT
========================= */
$riwayat = array_merge($dataMasuk, $dataKeluar);

usort($riwayat, function ($a, $b) {
    return strtotime($b['tanggal']) <=> strtotime($a['tanggal']);
});

/* =========================
   CETAK PDF
========================= */
if (isset($_GET['unduh']) && $_GET['unduh'] === 'pdf') {

    function pdfText($text) {
        $text = (string)$text;

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }

        return str_replace(
            ["\\", "(", ")", "\r"],
            ["\\\\", "\\(", "\\)", ""],
            $text
        );
    }

    $pages = array_chunk($riwayat, 18);
    if (empty($pages)) {
        $pages = [[]];
    }

    $objects = [];
    $pageIds = [];
    $fontId = 3 + (count($pages) * 2);

    $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";

    foreach ($pages as $index => $pageRows) {
        $pageId = 3 + ($index * 2);
        $contentId = $pageId + 1;
        $pageIds[] = $pageId;

        $content = "BT\n/F1 14 Tf\n50 790 Td\n";
        $content .= "(" . pdfText("LAPORAN KAS MAHASISWA") . ") Tj\n";
        $content .= "/F1 9 Tf\n0 -20 Td\n";
        $content .= "(" . pdfText("Tanggal cetak: " . date('d-m-Y H:i')) . ") Tj\n";
        $content .= "0 -18 Td\n";
        $content .= "(" . pdfText("Periode: " . ($tanggalMulai ?: 'Semua') . " s/d " . ($tanggalAkhir ?: 'Semua')) . ") Tj\n";
        $content .= "0 -25 Td\n";
        $content .= "(" . pdfText("Tanggal       Jenis          Keterangan                 Metode       Nominal") . ") Tj\n";
        $content .= "0 -8 Td\n";
        $content .= "(" . str_repeat("-", 90) . ") Tj\n";

        foreach ($pageRows as $row) {
            $tanggal = tanggalIndonesia($row['tanggal']);
            $jenis = $row['jenis'];
            $keterangan = substr((string)$row['keterangan'], 0, 24);
            $metode = substr((string)$row['metode'], 0, 10);
            $nominal = number_format((float)$row['nominal'], 0, ',', '.');

            $line = sprintf(
                "%-13s %-14s %-26s %-12s %s",
                $tanggal,
                $jenis,
                $keterangan,
                $metode,
                $nominal
            );

            $content .= "0 -17 Td\n(" . pdfText($line) . ") Tj\n";
        }

        if ($index === count($pages) - 1) {
            $content .= "0 -28 Td\n";
            $content .= "(" . pdfText("Total Pemasukan : " . rupiah($totalPemasukan)) . ") Tj\n";
            $content .= "0 -16 Td\n";
            $content .= "(" . pdfText("Total Pengeluaran : " . rupiah($totalPengeluaran)) . ") Tj\n";
            $content .= "0 -16 Td\n";
            $content .= "(" . pdfText("Saldo Kas : " . rupiah($saldoKas)) . ") Tj\n";
        }

        $content .= "ET";

        $objects[$pageId] =
            "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] " .
            "/Resources << /Font << /F1 $fontId 0 R >> >> " .
            "/Contents $contentId 0 R >>";

        $objects[$contentId] =
            "<< /Length " . strlen($content) . " >>\nstream\n" .
            $content . "\nendstream";
    }

    $objects[2] = "<< /Type /Pages /Kids [" .
        implode(' ', array_map(fn($id) => "$id 0 R", $pageIds)) .
        "] /Count " . count($pageIds) . " >>";

    $objects[$fontId] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";

    ksort($objects);

    $pdf = "%PDF-1.4\n";
    $offsets = [0];

    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= "$id 0 obj\n$object\nendobj\n";
    }

    $xrefPosition = strlen($pdf);
    $totalObjects = max(array_keys($objects));

    $pdf .= "xref\n0 " . ($totalObjects + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";

    for ($i = 1; $i <= $totalObjects; $i++) {
        $offset = $offsets[$i] ?? 0;
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    $pdf .= "trailer\n<< /Size " . ($totalObjects + 1) . " /Root 1 0 R >>\n";
    $pdf .= "startxref\n$xrefPosition\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="laporan-kas-' . date('Ymd') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));

    echo $pdf;
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Kas - SMART KAS MAHASISWA</title>

    <link rel="stylesheet" href="<?= $baseProject ?>assets/css/adminlte.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free/css/all.min.css">

    <style>
        body {
            background-color: #f4f6f9;
        }

        .content-wrapper {
            min-height: 100vh;
        }

        .small-box {
            border-radius: 10px;
        }

        .table th,
        .table td {
            vertical-align: middle;
        }

        @media print {
            .main-sidebar,
            .main-header,
            .btn,
            form,
            .main-footer {
                display: none !important;
            }

            .content-wrapper {
                margin-left: 0 !important;
            }
        }
    </style>
</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <nav class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button">
                        <i class="fas fa-bars"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <span class="nav-link fw-bold">SMART KAS MAHASISWA</span>
                </li>
            </ul>

            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a href="<?= $baseProject ?>logout.php" class="nav-link">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <aside class="app-sidebar bg-dark shadow" data-bs-theme="dark">
        <div class="sidebar-brand">
            <a href="<?= $baseAdmin ?>dashboard.php" class="brand-link">
                <span class="brand-text fw-light">SMART KAS MAHASISWA</span>
            </a>
        </div>

        <div class="sidebar-wrapper">
            <nav class="mt-2">
                <ul class="nav sidebar-menu flex-column" role="menu">

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>dashboard.php" class="nav-link">
                            <i class="nav-icon fas fa-tachometer-alt"></i>
                            <p>Dashboard</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>mahasiswa.php" class="nav-link">
                            <i class="nav-icon fas fa-users"></i>
                            <p>Data Mahasiswa</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>pembayaran.php" class="nav-link">
                            <i class="nav-icon fas fa-money-bill-wave"></i>
                            <p>Pembayaran Kas</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>pengeluaran.php" class="nav-link">
                            <i class="nav-icon fas fa-wallet"></i>
                            <p>Pengeluaran</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>laporan.php" class="nav-link active">
                            <i class="nav-icon fas fa-file-alt"></i>
                            <p>Laporan</p>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a href="<?= $baseAdmin ?>profil.php" class="nav-link">
                            <i class="nav-icon fas fa-user"></i>
                            <p>Profil</p>
                        </a>
                    </li>

                </ul>
            </nav>
        </div>
    </aside>

    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-sm-6">
                        <h3 class="mb-0">Laporan Kas</h3>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="<?= $baseAdmin ?>dashboard.php">Dashboard</a>
                            </li>
                            <li class="breadcrumb-item active">Laporan</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <div class="row">

                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-success">
                            <div class="inner">
                                <h3><?= rupiah($totalPemasukan) ?></h3>
                                <p>Total Pemasukan</p>
                            </div>
                            <div class="icon">
                                <i class="fas fa-arrow-down"></i>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-danger">
                            <div class="inner">
                                <h3><?= rupiah($totalPengeluaran) ?></h3>
                                <p>Total Pengeluaran</p>
                            </div>
                            <div class="icon">
                                <i class="fas fa-arrow-up"></i>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-primary">
                            <div class="inner">
                                <h3><?= rupiah($saldoKas) ?></h3>
                                <p>Saldo Kas</p>
                            </div>
                            <div class="icon">
                                <i class="fas fa-wallet"></i>
                            </div>
                        </div>
                    </div>

                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-filter me-1"></i>
                            Filter Periode Laporan
                        </h3>
                    </div>

                    <div class="card-body">
                        <form method="GET" action="<?= $baseAdmin ?>laporan.php">
                            <div class="row align-items-end">

                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Tanggal Mulai</label>
                                    <input type="date" name="mulai" class="form-control"
                                        value="<?= aman($tanggalMulai) ?>">
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Tanggal Akhir</label>
                                    <input type="date" name="akhir" class="form-control"
                                        value="<?= aman($tanggalAkhir) ?>">
                                </div>

                                <div class="col-md-4 mb-3">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search"></i> Tampilkan
                                    </button>

                                    <a href="<?= $baseAdmin ?>laporan.php" class="btn btn-secondary">
                                        <i class="fas fa-sync"></i> Reset
                                    </a>
                                </div>

                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-file-invoice me-1"></i>
                            Riwayat Pemasukan dan Pengeluaran
                        </h3>

                        <div class="card-tools">
                            <a href="<?= $baseAdmin ?>laporan.php?<?= http_build_query(array_merge($_GET, ['unduh' => 'pdf'])) ?>"
                               class="btn btn-danger btn-sm">
                                <i class="fas fa-file-pdf"></i> Unduh PDF
                            </a>

                            <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
                                <i class="fas fa-print"></i> Cetak
                            </button>
                        </div>
                    </div>

                    <div class="card-body table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr class="text-center">
                                    <th width="5%">No</th>
                                    <th width="15%">Tanggal</th>
                                    <th>Jenis Transaksi</th>
                                    <th>Keterangan</th>
                                    <th>Metode</th>
                                    <th>Nominal</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (count($riwayat) > 0): ?>
                                    <?php foreach ($riwayat as $index => $row): ?>
                                        <tr>
                                            <td class="text-center"><?= $index + 1 ?></td>

                                            <td>
                                                <?= aman(tanggalIndonesia($row['tanggal'])) ?>
                                            </td>

                                            <td>
                                                <?php if ($row['jenis'] === 'Pemasukan'): ?>
                                                    <span class="badge bg-success">Pemasukan</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Pengeluaran</span>
                                                <?php endif; ?>
                                            </td>

                                            <td><?= aman($row['keterangan']) ?></td>

                                            <td><?= aman($row['metode']) ?></td>

                                            <td class="text-end">
                                                <?= rupiah($row['nominal']) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center">
                                            Belum ada data transaksi.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>

                            <tfoot>
                                <tr>
                                    <th colspan="5" class="text-end">Total Pemasukan</th>
                                    <th class="text-end text-success">
                                        <?= rupiah($totalPemasukan) ?>
                                    </th>
                                </tr>

                                <tr>
                                    <th colspan="5" class="text-end">Total Pengeluaran</th>
                                    <th class="text-end text-danger">
                                        <?= rupiah($totalPengeluaran) ?>
                                    </th>
                                </tr>

                                <tr>
                                    <th colspan="5" class="text-end">Saldo Kas</th>
                                    <th class="text-end text-primary">
                                        <?= rupiah($saldoKas) ?>
                                    </th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="card-footer text-muted">
                        Laporan SMART KAS MAHASISWA
                    </div>
                </div>

            </div>
        </div>
    </main>

    <footer class="app-footer">
        <strong>SMART KAS MAHASISWA</strong>
        <div class="float-end d-none d-sm-inline-block">
            Sistem Kas Kelas Cerdas
        </div>
    </footer>

</div>

<script src="<?= $baseProject ?>assets/js/adminlte.js"></script>

</body>
</html>
