
<?php
session_start();

$baseProject = '/smart_kas_mahasiswa/';
$baseAdmin = $baseProject . 'admin/';

// CEK LOGIN
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true ||
    ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: " . $baseProject . "index.php");
    exit;
}

// KONEKSI DATABASE
require_once __DIR__ . '/../config/koneksi.php';
$db = new Database();

// FUNGSI UMUM
function aman($data)
{
    return htmlspecialchars((string)($data ?? '-'), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function namaBulan($bulan)
{
    $nama = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
        4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September',
        10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];

    return $nama[(int)$bulan] ?? '';
}

// =====================================================
// FUNGSI PDF SEDERHANA
// =====================================================

function pdfEncode($teks)
{
    $teks = (string)$teks;

    if (function_exists('iconv')) {
        $hasil = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $teks);
        if ($hasil !== false) {
            $teks = $hasil;
        }
    }

    return str_replace(
        ['\\', '(', ')', "\r", "\n"],
        ['\\\\', '\\(', '\\)', '', ''],
        $teks
    );
}

function pdfTeks($x, $y, $teks, $ukuran = 9, $font = 'F1')
{
    return "BT /$font $ukuran Tf 1 0 0 1 $x $y Tm (" .
        pdfEncode($teks) . ") Tj ET\n";
}

function pdfGaris($x1, $y1, $x2, $y2)
{
    return "0 G 0.5 w $x1 $y1 m $x2 $y2 l S\n";
}

// MEMBUAT KOTAK TABEL DENGAN ALL BORDER
function pdfBorderTabel($kolom, $atas, $bawah)
{
    $kanan = $kolom[count($kolom) - 1];

    $hasil = pdfGaris($kolom[0], $atas, $kanan, $atas);
    $hasil .= pdfGaris($kolom[0], $bawah, $kanan, $bawah);

    foreach ($kolom as $x) {
        $hasil .= pdfGaris($x, $atas, $x, $bawah);
    }

    return $hasil;
}

// MEMBUAT PDF
function pdfBuat(
    $riwayat,
    $periode,
    $totalPemasukan,
    $totalPengeluaran,
    $saldo,
    $namaFile,
    $namaAdmin
) {
    $halamanData = array_chunk($riwayat, 18);

    if (empty($halamanData)) {
        $halamanData = [[]];
    }

    $jumlahHalaman = count($halamanData);
    $kontenHalaman = [];

    // BATAS KOLOM:
    // No, Tanggal, Mahasiswa, Jenis, Keterangan, Metode, Nominal
    $kolom = [40, 62, 115, 220, 280, 400, 455, 555];

    foreach ($halamanData as $index => $transaksi) {
        $nomorHalaman = $index + 1;
        $konten = '';

        // JUDUL
        $konten .= pdfTeks(40, 800, 'SMART KAS MAHASISWA', 14, 'F2');
        $konten .= pdfTeks(40, 780, 'LAPORAN KEUANGAN KAS', 11, 'F2');
        $konten .= pdfTeks(40, 758, 'Periode: ' . $periode, 9);
        $konten .= pdfTeks(40, 743, 'Tanggal Unduh: ' . date('d-m-Y'), 9);
        $konten .= pdfGaris(40, 730, 555, 730);

        // RINGKASAN
        if ($index === 0) {
            $konten .= pdfTeks(40, 708, 'RINGKASAN KEUANGAN', 10, 'F2');
            $konten .= pdfTeks(40, 687, 'Total Pemasukan: ' . rupiah($totalPemasukan), 9);
            $konten .= pdfTeks(40, 670, 'Total Pengeluaran: ' . rupiah($totalPengeluaran), 9);
            $konten .= pdfTeks(40, 653, 'Saldo Akhir: ' . rupiah($saldo), 9, 'F2');
            $atasTabel = 632;
        } else {
            $konten .= pdfTeks(40, 708, 'RINCIAN TRANSAKSI (LANJUTAN)', 10, 'F2');
            $atasTabel = 687;
        }

        // HEADER TABEL
        $bawahHeader = $atasTabel - 26;
        $konten .= pdfBorderTabel($kolom, $atasTabel, $bawahHeader);

        $posisiHeader = $bawahHeader + 9;

        $judulKolom = [
            [43, 'No'],
            [65, 'Tanggal'],
            [118, 'Mahasiswa'],
            [223, 'Jenis'],
            [283, 'Keterangan'],
            [403, 'Metode'],
            [458, 'Nominal']
        ];

        foreach ($judulKolom as $judul) {
            $konten .= pdfTeks($judul[0], $posisiHeader, $judul[1], 8, 'F2');
        }

        // ISI TABEL
        $yAtas = $bawahHeader;
        $nomor = ($index * 18) + 1;

        foreach ($transaksi as $data) {
            $yBawah = $yAtas - 21;

            $tanggal = !empty($data['tanggal'])
                ? date('d-m-Y', strtotime($data['tanggal']))
                : '-';

            $jenis = $data['jenis'] ?? '-';
            $namaMahasiswa = $data['nama_mahasiswa'] ?? '-';
            $keterangan = $data['keterangan'] ?? '-';
            $metode = $data['metode'] ?? '-';
            $nominal = rupiah($data['nominal'] ?? 0);

            if (function_exists('mb_strimwidth')) {
                $namaMahasiswa = mb_strimwidth($namaMahasiswa, 0, 17, '...', 'UTF-8');
                $keterangan = mb_strimwidth($keterangan, 0, 19, '...', 'UTF-8');
                $metode = mb_strimwidth($metode, 0, 8, '...', 'UTF-8');
            } else {
                $namaMahasiswa = substr($namaMahasiswa, 0, 17);
                $keterangan = substr($keterangan, 0, 19);
                $metode = substr($metode, 0, 8);
            }

            // GARIS ALL BORDER SETIAP BARIS
            $konten .= pdfBorderTabel($kolom, $yAtas, $yBawah);

            $yTeks = $yBawah + 7;

            $konten .= pdfTeks(43, $yTeks, $nomor, 8);
            $konten .= pdfTeks(65, $yTeks, $tanggal, 8);
            $konten .= pdfTeks(118, $yTeks, $namaMahasiswa, 8);
            $konten .= pdfTeks(223, $yTeks, $jenis, 8);
            $konten .= pdfTeks(283, $yTeks, $keterangan, 8);
            $konten .= pdfTeks(403, $yTeks, $metode, 8);
            $konten .= pdfTeks(458, $yTeks, $nominal, 8);

            $yAtas = $yBawah;
            $nomor++;
        }

        // JIKA DATA KOSONG
        if (empty($transaksi) && $index === 0) {
            $yBawah = $yAtas - 21;
            $konten .= pdfBorderTabel($kolom, $yAtas, $yBawah);
            $konten .= pdfTeks(190, $yBawah + 7, 'Belum ada data transaksi.', 8);
            $yAtas = $yBawah;
        }

        // TOTAL DAN TANDA TANGAN DI HALAMAN TERAKHIR
        if ($index === $jumlahHalaman - 1) {
            $y = $yAtas - 25;

            $konten .= pdfTeks(330, $y, 'Total Pemasukan:', 9);
            $konten .= pdfTeks(445, $y, rupiah($totalPemasukan), 9);

            $y -= 18;
            $konten .= pdfTeks(330, $y, 'Total Pengeluaran:', 9);
            $konten .= pdfTeks(445, $y, rupiah($totalPengeluaran), 9);

            $y -= 18;
            $konten .= pdfGaris(325, $y + 10, 555, $y + 10);
            $konten .= pdfTeks(330, $y - 5, 'Saldo Akhir:', 9, 'F2');
            $konten .= pdfTeks(445, $y - 5, rupiah($saldo), 9, 'F2');

            // BAGIAN TANDA TANGAN ADMIN
            $konten .= pdfTeks(385, 130, 'Mengetahui,', 9);
            $konten .= pdfTeks(385, 113, 'Admin / Bendahara', 9);
            $konten .= pdfTeks(385, 75, 'Nama: ' . $namaAdmin, 9, 'F2');
            $konten .= pdfTeks(385, 48, '(................................)', 9);
        }

        // FOOTER
        $konten .= pdfGaris(40, 35, 555, 35);
        $konten .= pdfTeks(40, 20, 'SMART KAS MAHASISWA', 7);
        $konten .= pdfTeks(475, 20, 'Halaman ' . $nomorHalaman . ' / ' . $jumlahHalaman, 7);

        $kontenHalaman[] = $konten;
    }

    // SUSUN OBJEK PDF
    $objek = [];

    $objek[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objek[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objek[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

    $daftarHalaman = [];

    foreach ($kontenHalaman as $index => $konten) {
        $idHalaman = 5 + ($index * 2);
        $idKonten = $idHalaman + 1;

        $daftarHalaman[] = $idHalaman . ' 0 R';

        $objek[$idHalaman] =
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] ' .
            '/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> ' .
            '/Contents ' . $idKonten . ' 0 R >>';

        $objek[$idKonten] =
            '<< /Length ' . strlen($konten) . " >>\n" .
            "stream\n" . $konten . "\nendstream";
    }

    $objek[2] = '<< /Type /Pages /Kids [' .
        implode(' ', $daftarHalaman) .
        '] /Count ' . count($daftarHalaman) . ' >>';

    ksort($objek);

    // GENERATE FILE PDF
    $pdf = "%PDF-1.4\n";
    $offset = [];
    $jumlahObjek = max(array_keys($objek)) + 1;

    for ($i = 1; $i < $jumlahObjek; $i++) {
        if (!isset($objek[$i])) {
            continue;
        }

        $offset[$i] = strlen($pdf);
        $pdf .= $i . " 0 obj\n" . $objek[$i] . "\nendobj\n";
    }

    $posisiXref = strlen($pdf);
    $pdf .= "xref\n0 " . $jumlahObjek . "\n";
    $pdf .= "0000000000 65535 f \n";

    for ($i = 1; $i < $jumlahObjek; $i++) {
        $pdf .= isset($offset[$i])
            ? sprintf("%010d 00000 n \n", $offset[$i])
            : "0000000000 00000 f \n";
    }

    $pdf .= "trailer\n";
    $pdf .= "<< /Size $jumlahObjek /Root 1 0 R >>\n";
    $pdf .= "startxref\n$posisiXref\n%%EOF";

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $namaFile . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, max-age=0, must-revalidate');

    echo $pdf;
    exit;
}

// =====================================================
// FILTER BULAN DAN TAHUN
// =====================================================

$bulan = $_GET['bulan'] ?? '';
$tahun = $_GET['tahun'] ?? '';

$bulanValid = $bulan !== '' && ctype_digit((string)$bulan)
    && (int)$bulan >= 1 && (int)$bulan <= 12;

$tahunValid = $tahun !== '' && ctype_digit((string)$tahun)
    && (int)$tahun >= 2000 && (int)$tahun <= 2100;

if ($bulanValid && $tahunValid) {
    $bulan = (int)$bulan;
    $tahun = (int)$tahun;

    $tanggal_mulai = sprintf('%04d-%02d-01', $tahun, $bulan);
    $tanggal_akhir = date('Y-m-t', strtotime($tanggal_mulai));
} else {
    $bulan = '';
    $tahun = '';
    $tanggal_mulai = '';
    $tanggal_akhir = '';
}

// =====================================================
// AMBIL DATA LAPORAN
// =====================================================

$pemasukan = [];
$pengeluaran = [];
$riwayat = [];

$total_pemasukan = 0;
$total_pengeluaran = 0;
$saldo = 0;
$error_database = '';

try {
    $filterPembayaran = '';
    $filterPengeluaran = '';

    if ($tanggal_mulai !== '' && $tanggal_akhir !== '') {
        $filterPembayaran = "
            AND DATE(tanggal_bayar) >= '$tanggal_mulai'
            AND DATE(tanggal_bayar) <= '$tanggal_akhir'
        ";

        $filterPengeluaran = "
            AND DATE(tanggal) >= '$tanggal_mulai'
            AND DATE(tanggal) <= '$tanggal_akhir'
        ";
    }

    // PEMASUKAN: AMBIL NAMA MAHASISWA DARI TABEL USERS
    $pemasukan = $db->sql("
        SELECT
            pembayaran.tanggal_bayar AS tanggal,
            pembayaran.total_nominal AS nominal,
            'Pemasukan' AS jenis,
            'Pembayaran Kas' AS keterangan,
            pembayaran.metode_bayar AS metode,
            users.nama_lengkap AS nama_mahasiswa
        FROM pembayaran
        LEFT JOIN users
            ON pembayaran.id_user = users.id_user
        WHERE pembayaran.status_konfirmasi = 'Lunas'
        $filterPembayaran
        ORDER BY pembayaran.tanggal_bayar DESC
    ");

    // PENGELUARAN
    $pengeluaran = $db->sql("
        SELECT
            tanggal,
            nominal,
            'Pengeluaran' AS jenis,
            keterangan,
            metode
        FROM pengeluaran
        WHERE 1=1
        $filterPengeluaran
        ORDER BY tanggal DESC
    ");

    // TOTAL PEMASUKAN
    $hasilPemasukan = $db->sql("
        SELECT COALESCE(SUM(total_nominal), 0) AS total
        FROM pembayaran
        WHERE status_konfirmasi = 'Lunas'
        $filterPembayaran
    ");

    $total_pemasukan = $hasilPemasukan[0]['total'] ?? 0;

    // TOTAL PENGELUARAN
    $hasilPengeluaran = $db->sql("
        SELECT COALESCE(SUM(nominal), 0) AS total
        FROM pengeluaran
        WHERE 1=1
        $filterPengeluaran
    ");

    $total_pengeluaran = $hasilPengeluaran[0]['total'] ?? 0;

    $riwayat = array_merge(
        is_array($pemasukan) ? $pemasukan : [],
        is_array($pengeluaran) ? $pengeluaran : []
    );

    usort($riwayat, function ($a, $b) {
        return strtotime($b['tanggal']) <=> strtotime($a['tanggal']);
    });

} catch (Throwable $e) {
    $error_database = 'Gagal mengambil laporan keuangan: ' . $e->getMessage();
}

$saldo = (float)$total_pemasukan - (float)$total_pengeluaran;

$periode = ($bulan !== '' && $tahun !== '')
    ? namaBulan($bulan) . ' ' . $tahun
    : 'Seluruh Periode';

// =====================================================
// UNDUH PDF
// =====================================================

if (isset($_GET['unduh_pdf']) && $_GET['unduh_pdf'] === '1') {
    if ($error_database !== '') {
        die(aman($error_database));
    }

    $namaFile = ($bulan !== '' && $tahun !== '')
        ? 'rekap-kas-' . $tahun . '-' . sprintf('%02d', $bulan) . '.pdf'
        : 'laporan-kas-' . date('Ymd') . '.pdf';

    // AMBIL NAMA ADMIN DARI SESSION
    $namaAdmin = $_SESSION['nama'] ?? 'Admin';

    pdfBuat(
        $riwayat,
        $periode,
        $total_pemasukan,
        $total_pengeluaran,
        $saldo,
        $namaFile,
        $namaAdmin
    );
}

$queryUnduh = [];

if ($bulan !== '' && $tahun !== '') {
    $queryUnduh['bulan'] = $bulan;
    $queryUnduh['tahun'] = $tahun;
}

$queryUnduh['unduh_pdf'] = '1';

$urlUnduhPDF = $baseAdmin . 'laporan.php?' . http_build_query($queryUnduh);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Keuangan | SMART KAS MAHASISWA</title>

    <link rel="stylesheet" href="<?= $baseProject ?>assets/css/adminlte.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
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
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-person-circle"></i>
                        <?= aman($_SESSION['nama'] ?? 'Admin') ?>
                    </a>

                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a href="<?= $baseAdmin ?>profil.php" class="dropdown-item">
                                <i class="bi bi-person me-2"></i>Profil
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a href="<?= $baseProject ?>logout.php" class="dropdown-item">
                                <i class="bi bi-box-arrow-right me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </nav>

    <!-- SIDEBAR -->
    <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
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
                <?= aman($_SESSION['nama'] ?? 'Pengguna') ?>
            </span>
            <small class="text-white-50">
                / <?= ucfirst(aman($_SESSION['role'] ?? 'mahasiswa')) ?>
            </small>
        </div>

        <div class="sidebar-wrapper">
            <nav class="mt-2">
                <ul class="nav sidebar-menu flex-column"
                    data-lte-toggle="treeview" role="menu" data-accordion="false">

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
                        <h1 class="mb-0 fs-3">Laporan Keuangan</h1>
                    </div>

                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-end">
                            <li class="breadcrumb-item">
                                <a href="<?= $baseAdmin ?>dashboard.php">Home</a>
                            </li>
                            <li class="breadcrumb-item active">Laporan Keuangan</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <?php if ($error_database !== ''): ?>
                    <div class="alert alert-danger">
                        <?= aman($error_database) ?>
                    </div>
                <?php endif; ?>

                <!-- RINGKASAN -->
                <div class="row">
                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-success">
                            <div class="inner">
                                <h3><?= rupiah($total_pemasukan) ?></h3>
                                <p>Total Pemasukan</p>
                            </div>
                            <i class="small-box-icon bi bi-cash-stack"></i>
                        </div>
                    </div>

                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-danger">
                            <div class="inner">
                                <h3><?= rupiah($total_pengeluaran) ?></h3>
                                <p>Total Pengeluaran</p>
                            </div>
                            <i class="small-box-icon bi bi-wallet2"></i>
                        </div>
                    </div>

                    <div class="col-lg-4 col-12">
                        <div class="small-box text-bg-primary">
                            <div class="inner">
                                <h3><?= rupiah($saldo) ?></h3>
                                <p>Saldo Akhir</p>
                            </div>
                            <i class="small-box-icon bi bi-bank"></i>
                        </div>
                    </div>
                </div>

                <!-- FILTER BULANAN -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-calendar-month me-2"></i>
                            Rekap Laporan Bulanan
                        </h3>
                    </div>

                    <div class="card-body">
                        <form method="GET" action="">
                            <div class="row align-items-end">

                                <div class="col-md-4 mb-2">
                                    <label class="form-label">Pilih Bulan</label>
                                    <select name="bulan" class="form-select" required>
                                        <option value="">-- Pilih Bulan --</option>
                                        <?php for ($i = 1; $i <= 12; $i++): ?>
                                            <option value="<?= $i ?>"
                                                <?= (string)$bulan === (string)$i ? 'selected' : '' ?>>
                                                <?= namaBulan($i) ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>

                                <div class="col-md-4 mb-2">
                                    <label class="form-label">Pilih Tahun</label>
                                    <select name="tahun" class="form-select" required>
                                        <option value="">-- Pilih Tahun --</option>
                                        <?php for ($i = (int)date('Y') + 2; $i >= 2020; $i--): ?>
                                            <option value="<?= $i ?>"
                                                <?= (string)$tahun === (string)$i ? 'selected' : '' ?>>
                                                <?= $i ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>

                                <div class="col-md-4 mb-2">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-search"></i>
                                        Tampilkan Rekap
                                    </button>

                                    <a href="<?= $baseAdmin ?>laporan.php" class="btn btn-secondary">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                        Reset
                                    </a>
                                </div>

                            </div>
                        </form>

                        <hr>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <strong>Periode laporan:</strong>
                                <?= aman($periode) ?>
                            </div>

                            <a href="<?= aman($urlUnduhPDF) ?>" class="btn btn-danger">
                                <i class="bi bi-file-earmark-pdf me-1"></i>
                                Unduh PDF
                            </a>
                        </div>
                    </div>
                </div>

                <!-- RIWAYAT KEUANGAN -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-table me-2"></i>
                            Riwayat Keuangan Kas
                        </h3>
                    </div>

                    <div class="card-body table-responsive">
                        <table class="table table-bordered table-striped align-middle">
                            <thead>
                                <tr>
                                    <th width="50">No</th>
                                    <th>Tanggal</th>
                                    <th>Jenis Transaksi</th>
                                    <th>Keterangan</th>
                                    <th>Metode</th>
                                    <th class="text-end">Nominal</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php if (!empty($riwayat)): ?>
                                    <?php $no = 1; ?>
                                    <?php foreach ($riwayat as $data): ?>
                                        <tr>
                                            <td><?= $no++ ?></td>
                                            <td>
                                                <?= !empty($data['tanggal'])
                                                    ? date('d-m-Y', strtotime($data['tanggal']))
                                                    : '-' ?>
                                            </td>
                                            <td>
                                                <?php if ($data['jenis'] === 'Pemasukan'): ?>
                                                    <span class="badge text-bg-success">Pemasukan</span>
                                                <?php else: ?>
                                                    <span class="badge text-bg-danger">Pengeluaran</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= aman($data['keterangan']) ?></td>
                                            <td><?= aman($data['metode']) ?></td>
                                            <td class="text-end fw-bold">
                                                <?= rupiah($data['nominal']) ?>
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
                                        <?= rupiah($total_pemasukan) ?>
                                    </th>
                                </tr>
                                <tr>
                                    <th colspan="5" class="text-end">Total Pengeluaran</th>
                                    <th class="text-end text-danger">
                                        <?= rupiah($total_pengeluaran) ?>
                                    </th>
                                </tr>
                                <tr>
                                    <th colspan="5" class="text-end">Saldo Akhir</th>
                                    <th class="text-end"><?= rupiah($saldo) ?></th>
                                </tr>
                            </tfoot>
                        </table>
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
