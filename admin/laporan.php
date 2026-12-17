
<?php
session_start();

/* =========================
   BASE URL LOCAL DAN HOSTING
========================= */
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$baseProject = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
$baseProject = ($baseProject === '') ? '/' : $baseProject . '/';
$baseAdmin = $baseProject . 'admin/';

/* =========================
   CEK LOGIN DAN ROLE
========================= */
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: " . $baseProject . "index.php");
    exit;
}

/* =========================
   KONEKSI DATABASE
========================= */
require_once __DIR__ . '/../config/koneksi.php';

$db = new Database();

$reflection = new ReflectionClass($db);
$property = $reflection->getProperty('db');
$property->setAccessible(true);
$pdo = $property->getValue($db);

/* =========================
   FUNGSI BANTU
========================= */
function aman($data)
{
    return htmlspecialchars((string)($data ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function tanggalIndonesia($tanggal)
{
    if (!$tanggal) {
        return '-';
    }

    return date('d-m-Y', strtotime($tanggal));
}

/* =========================
   FILTER BULAN DAN TAHUN
========================= */
$bulan = isset($_GET['bulan']) ? (int)$_GET['bulan'] : (int)date('m');
$tahun = isset($_GET['tahun']) ? (int)$_GET['tahun'] : (int)date('Y');

if ($bulan < 1 || $bulan > 12) {
    $bulan = (int)date('m');
}

if ($tahun < 2000 || $tahun > 2100) {
    $tahun = (int)date('Y');
}

$namaBulan = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
];

$periode = $namaBulan[$bulan] . ' ' . $tahun;

$tanggalAwal = sprintf('%04d-%02d-01', $tahun, $bulan);
$tanggalAkhir = date('Y-m-d', strtotime($tanggalAwal . ' +1 month'));

/* =========================
   AMBIL DATA PEMASUKAN
   SESUAI PERIODE
========================= */
$sqlMasuk = "
    SELECT
        p.tanggal_bayar AS tanggal,
        p.total_nominal AS nominal,
        p.metode_bayar AS metode,
        u.nama_lengkap AS nama_mahasiswa,
        'Pembayaran Kas' AS keterangan,
        'Pemasukan' AS jenis
    FROM pembayaran p
    LEFT JOIN users u ON p.id_user = u.id_user
    WHERE p.status_konfirmasi = 'Lunas'
      AND p.tanggal_bayar >= :tanggal_awal
      AND p.tanggal_bayar < :tanggal_akhir
    ORDER BY p.tanggal_bayar ASC
";

$stmtMasuk = $pdo->prepare($sqlMasuk);
$stmtMasuk->execute([
    ':tanggal_awal' => $tanggalAwal,
    ':tanggal_akhir' => $tanggalAkhir
]);

$dataMasuk = $stmtMasuk->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   AMBIL DATA PENGELUARAN
   SESUAI PERIODE
========================= */
$sqlKeluar = "
    SELECT
        tanggal,
        nominal,
        metode,
        keterangan,
        'Pengeluaran' AS jenis
    FROM pengeluaran
    WHERE tanggal >= :tanggal_awal
      AND tanggal < :tanggal_akhir
      AND sumber_dana = 'Kas Kelas'
    ORDER BY tanggal ASC
";

$stmtKeluar = $pdo->prepare($sqlKeluar);
$stmtKeluar->execute([
    ':tanggal_awal' => $tanggalAwal,
    ':tanggal_akhir' => $tanggalAkhir
]);

$dataKeluar = $stmtKeluar->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   TOTAL PEMASUKAN PERIODE
========================= */
$totalPemasukan = 0;

foreach ($dataMasuk as $row) {
    $totalPemasukan += (float)$row['nominal'];
}

/* =========================
   TOTAL PENGELUARAN
   SAMA DENGAN HALAMAN PENGELUARAN
========================= */
$stmtTotalKeluar = $pdo->query("
    SELECT COALESCE(SUM(nominal), 0)
    FROM pengeluaran
    WHERE sumber_dana = 'Kas Kelas'
");

$totalPengeluaran = (float)$stmtTotalKeluar->fetchColumn();

/* =========================
   HITUNG SALDO
========================= */
$saldoKas = $totalPemasukan - $totalPengeluaran;

/* =========================
   GABUNG DATA LAPORAN
========================= */
$riwayat = [];

foreach ($dataMasuk as $row) {
    $riwayat[] = [
        'tanggal' => $row['tanggal'],
        'nama' => $row['nama_mahasiswa'] ?: '-',
        'jenis' => 'Pemasukan',
        'keterangan' => $row['keterangan'],
        'metode' => $row['metode'] ?: '-',
        'nominal' => (float)$row['nominal']
    ];
}

foreach ($dataKeluar as $row) {
    $riwayat[] = [
        'tanggal' => $row['tanggal'],
        'nama' => '-',
        'jenis' => 'Pengeluaran',
        'keterangan' => $row['keterangan'],
        'metode' => $row['metode'] ?: '-',
        'nominal' => (float)$row['nominal']
    ];
}

usort($riwayat, function ($a, $b) {
    return strtotime($a['tanggal']) <=> strtotime($b['tanggal']);
});

/* =========================
   DATA ADMIN
========================= */
$idAdmin = (int)($_SESSION['id_user'] ?? 0);

$stmtAdmin = $pdo->prepare("
    SELECT nama_lengkap
    FROM users
    WHERE id_user = :id
      AND role = 'admin'
    LIMIT 1
");

$stmtAdmin->execute([':id' => $idAdmin]);
$admin = $stmtAdmin->fetch(PDO::FETCH_ASSOC);

$namaAdmin = $admin['nama_lengkap'] ?? ($_SESSION['nama'] ?? 'Admin');

/* =========================
   CETAK PDF
========================= */
if (isset($_GET['unduh']) && $_GET['unduh'] === 'pdf') {

    function pdfEncode($text)
    {
        $text = (string)$text;

        if (function_exists('iconv')) {
            $hasil = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);

            if ($hasil !== false) {
                $text = $hasil;
            }
        }

        return str_replace(
            ["\\", "(", ")", "\r"],
            ["\\\\", "\\(", "\\)", ""],
            $text
        );
    }

    function pdfText($x, $y, $text, $size = 9, $bold = false)
    {
        $font = $bold ? 'F2' : 'F1';

        return "BT /$font $size Tf $x $y Td (" .
            pdfEncode($text) .
            ") Tj ET\n";
    }

    function pdfCell($x, $y, $width, $height, $text, $size = 8, $align = 'left', $bold = false)
    {
        $text = (string)$text;

        $maxChars = max(1, (int)floor(($width - 8) / ($size * 0.52)));

        if (strlen($text) > $maxChars) {
            $text = substr($text, 0, max(1, $maxChars - 3)) . '...';
        }

        $textWidth = strlen($text) * $size * 0.48;

        if ($align === 'center') {
            $textX = $x + (($width - $textWidth) / 2);
        } elseif ($align === 'right') {
            $textX = $x + $width - $textWidth - 5;
        } else {
            $textX = $x + 5;
        }

        $textY = $y + (($height - $size) / 2) + 2;

        return "0 G 0.6 w $x $y $width $height re S\n" .
            pdfText($textX, $textY, $text, $size, $bold);
    }

    $pages = array_chunk($riwayat, 18);

    if (empty($pages)) {
        $pages = [[]];
    }

    $objects = [];
    $pageIds = [];
    $fontRegularId = 3 + (count($pages) * 2);
    $fontBoldId = $fontRegularId + 1;

    $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";

    foreach ($pages as $pageIndex => $rows) {

        $pageId = 3 + ($pageIndex * 2);
        $contentId = $pageId + 1;

        $pageIds[] = $pageId;

        $content = '';

        $content .= pdfText(270, 565, 'LAPORAN KAS MAHASISWA', 16, true);
        $content .= pdfText(340, 548, 'SMART KAS MAHASISWA', 10, true);
        $content .= pdfText(35, 525, 'Periode: ' . $periode, 10, true);
        $content .= pdfText(35, 510, 'Dicetak: ' . date('d-m-Y H:i'), 8);

        $x = [35, 95, 225, 315, 455, 525];
        $width = [60, 130, 90, 140, 70, 110];
        $headerY = 475;
        $headerHeight = 25;

        $headers = [
            'Tanggal',
            'Nama Mahasiswa',
            'Jenis',
            'Keterangan',
            'Metode',
            'Nominal'
        ];

        foreach ($headers as $i => $header) {
            $content .= pdfCell(
                $x[$i],
                $headerY,
                $width[$i],
                $headerHeight,
                $header,
                8,
                'center',
                true
            );
        }

        $rowY = $headerY - 22;
        $rowHeight = 22;

        foreach ($rows as $row) {

            $values = [
                tanggalIndonesia($row['tanggal']),
                $row['nama'],
                $row['jenis'],
                $row['keterangan'],
                $row['metode'],
                rupiah($row['nominal'])
            ];

            foreach ($values as $i => $value) {
                $align = ($i === 5) ? 'right' : 'left';

                $content .= pdfCell(
                    $x[$i],
                    $rowY,
                    $width[$i],
                    $rowHeight,
                    $value,
                    7,
                    $align
                );
            }

            $rowY -= $rowHeight;
        }

        if ($pageIndex === count($pages) - 1) {

            $summaryY = 65;

            $content .= pdfText(390, $summaryY + 45, 'REKAPITULASI KAS', 10, true);
            $content .= pdfText(390, $summaryY + 28, 'Total Pemasukan : ' . rupiah($totalPemasukan), 9);
            $content .= pdfText(390, $summaryY + 13, 'Total Pengeluaran : ' . rupiah($totalPengeluaran), 9);
            $content .= pdfText(390, $summaryY - 2, 'Saldo Kas : ' . rupiah($saldoKas), 10, true);

            $content .= pdfText(70, $summaryY + 25, 'Mengetahui,', 9);
            $content .= pdfText(70, $summaryY + 10, 'Admin Kas Kelas', 9);
            $content .= pdfText(70, $summaryY - 40, $namaAdmin, 9, true);
        }

        $content .= pdfText(390, 25, 'Halaman ' . ($pageIndex + 1) . ' dari ' . count($pages), 8);

        $objects[$pageId] =
            "<< /Type /Page /Parent 2 0 R " .
            "/MediaBox [0 0 842 595] " .
            "/Resources << /Font << /F1 $fontRegularId 0 R /F2 $fontBoldId 0 R >> >> " .
            "/Contents $contentId 0 R >>";

        $objects[$contentId] =
            "<< /Length " . strlen($content) . " >>\nstream\n" .
            $content .
            "\nendstream";
    }

    $objects[2] = "<< /Type /Pages /Kids [" .
        implode(' ', array_map(function ($id) {
            return $id . ' 0 R';
        }, $pageIds)) .
        "] /Count " . count($pageIds) . " >>";

    $objects[$fontRegularId] =
        "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";

    $objects[$fontBoldId] =
        "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";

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
        $pdf .= sprintf(
            "%010d 00000 n \n",
            $offsets[$i] ?? 0
        );
    }

    $pdf .= "trailer\n<< /Size " . ($totalObjects + 1) . " /Root 1 0 R >>\n";
    $pdf .= "startxref\n$xrefPosition\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="laporan-kas-' . $bulan . '-' . $tahun . '.pdf"');
    header('Content-Length: ' . strlen($pdf));

    echo $pdf;
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan Kas | SMART KAS MAHASISWA</title>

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
                        <?= aman($_SESSION['nama'] ?? 'Admin') ?>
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
                        <a href="<?= $baseAdmin ?>laporan.php" class="nav-link active">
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

    <!-- MAIN CONTENT -->
    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">

                <div class="row">
                    <div class="col-sm-6">
                        <h1 class="mb-0 fs-3">Laporan Kas</h1>
                    </div>

                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="<?= $baseAdmin ?>dashboard.php">Home</a>
                            </li>
                            <li class="breadcrumb-item active">Laporan Kas</li>
                        </ol>
                    </div>
                </div>

            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <!-- FILTER BULAN DAN TAHUN -->
                <div class="card card-primary card-outline">

                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-calendar-month me-2"></i>
                            Rekap Laporan Bulanan
                        </h3>
                    </div>

                    <div class="card-body">

                        <form method="GET" action="<?= $baseAdmin ?>laporan.php">

                            <div class="row align-items-end">

                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Pilih Bulan</label>

                                    <select name="bulan" class="form-select" required>
                                        <?php foreach ($namaBulan as $nomor => $nama): ?>
                                            <option value="<?= $nomor ?>"
                                                <?= $bulan === $nomor ? 'selected' : '' ?>>
                                                <?= aman($nama) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Pilih Tahun</label>

                                    <select name="tahun" class="form-select" required>
                                        <?php for ($y = (int)date('Y') - 5; $y <= (int)date('Y') + 1; $y++): ?>
                                            <option value="<?= $y ?>"
                                                <?= $tahun === $y ? 'selected' : '' ?>>
                                                <?= $y ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-search me-1"></i>
                                        Tampilkan Rekap
                                    </button>

                                    <a href="<?= $baseAdmin ?>laporan.php"
                                       class="btn btn-secondary">
                                        <i class="bi bi-arrow-clockwise me-1"></i>
                                        Reset
                                    </a>
                                </div>

                            </div>

                        </form>

                    </div>
                </div>

                <!-- RINGKASAN -->
                <div class="row">

                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-success">
                            <div class="inner">
                                <h3><?= rupiah($totalPemasukan) ?></h3>
                                <p>Total Pemasukan</p>
                                <small><?= aman($periode) ?></small>
                            </div>
                            <div class="icon">
                                <i class="bi bi-cash-stack"></i>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-danger">
                            <div class="inner">
                                <h3><?= rupiah($totalPengeluaran) ?></h3>
                                <p>Total Pengeluaran</p>
                                <small>Seluruh Kas Kelas</small>
                            </div>
                            <div class="icon">
                                <i class="bi bi-wallet2"></i>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-primary">
                            <div class="inner">
                                <h3><?= rupiah($saldoKas) ?></h3>
                                <p>Saldo Kas</p>
                                <small>Total Pemasukan Periode Dikurangi Seluruh Pengeluaran</small>
                            </div>
                            <div class="icon">
                                <i class="bi bi-piggy-bank"></i>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- TABEL LAPORAN -->
                <div class="card card-primary card-outline">

                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-file-earmark-bar-graph me-2"></i>
                            Rincian Laporan Kas - <?= aman($periode) ?>
                        </h3>

                        <div class="card-tools">
                            <a href="<?= $baseAdmin ?>laporan.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&unduh=pdf"
                               class="btn btn-danger btn-sm">
                                <i class="bi bi-file-earmark-pdf me-1"></i>
                                Unduh PDF
                            </a>

                            <button type="button"
                                    onclick="window.print()"
                                    class="btn btn-secondary btn-sm">
                                <i class="bi bi-printer me-1"></i>
                                Cetak
                            </button>
                        </div>
                    </div>

                    <div class="card-body table-responsive">

                        <table class="table table-bordered table-striped align-middle">

                            <thead>
                                <tr class="text-center">
                                    <th width="5%">No</th>
                                    <th>Tanggal</th>
                                    <th>Nama Mahasiswa</th>
                                    <th>Jenis Transaksi</th>
                                    <th>Keterangan</th>
                                    <th>Metode</th>
                                    <th>Nominal</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if (!empty($riwayat)): ?>

                                    <?php foreach ($riwayat as $index => $row): ?>

                                        <tr>
                                            <td class="text-center">
                                                <?= $index + 1 ?>
                                            </td>

                                            <td>
                                                <?= aman(tanggalIndonesia($row['tanggal'])) ?>
                                            </td>

                                            <td>
                                                <?= aman($row['nama']) ?>
                                            </td>

                                            <td class="text-center">
                                                <?php if ($row['jenis'] === 'Pemasukan'): ?>
                                                    <span class="badge text-bg-success">
                                                        Pemasukan
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge text-bg-danger">
                                                        Pengeluaran
                                                    </span>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <?= aman($row['keterangan']) ?>
                                            </td>

                                            <td class="text-center">
                                                <?= aman($row['metode']) ?>
                                            </td>

                                            <td class="text-end">
                                                <?= rupiah($row['nominal']) ?>
                                            </td>
                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="7" class="text-center py-4">
                                            <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                            Belum ada transaksi pada periode <?= aman($periode) ?>.
                                        </td>
                                    </tr>

                                <?php endif; ?>

                            </tbody>

                            <tfoot>

                                <tr>
                                    <th colspan="6" class="text-end">
                                        Total Pemasukan
                                    </th>
                                    <th class="text-end text-success">
                                        <?= rupiah($totalPemasukan) ?>
                                    </th>
                                </tr>

                                <tr>
                                    <th colspan="6" class="text-end">
                                        Total Pengeluaran Seluruh Kas Kelas
                                    </th>
                                    <th class="text-end text-danger">
                                        <?= rupiah($totalPengeluaran) ?>
                                    </th>
                                </tr>

                                <tr>
                                    <th colspan="6" class="text-end">
                                        Saldo Kas
                                    </th>
                                    <th class="text-end text-primary">
                                        <?= rupiah($saldoKas) ?>
                                    </th>
                                </tr>

                            </tfoot>

                        </table>

                    </div>

                    <div class="card-footer">
                        <span class="text-muted">
                            Periode laporan: <?= aman($periode) ?>
                        </span>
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
