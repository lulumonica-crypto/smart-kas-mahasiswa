<?php
session_start();

require_once __DIR__ . '/../config/koneksi.php';

// Deteksi otomatis alamat proyek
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

// Proteksi halaman mahasiswa
if (
    !isset($_SESSION['login']) ||
    $_SESSION['login'] !== true ||
    ($_SESSION['role'] ?? '') !== 'mahasiswa'
) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

$pesan = "";
$nama = $_SESSION['nama'] ?? '';
$id_user = (int) ($_SESSION['id_user'] ?? 0);

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

// Gunakan koneksi database dari config/koneksi.php
$database = new Database();

$reflection = new ReflectionClass($database);
$property = $reflection->getProperty('db');
$property->setAccessible(true);
$pdo = $property->getValue($database);

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

// Lokasi folder upload
$folder = __DIR__ . '/../uploads/pembayaran/';

// =====================================
// PROSES PEMBAYARAN
// =====================================

if (isset($_POST['bayar'])) {

    $pilihan = $_POST['tagihan'] ?? [];
    $metode = $_POST['metode_bayar'] ?? '';

    if (!is_array($pilihan) || count($pilihan) == 0) {
        $pesan = "Silakan pilih tagihan yang ingin dibayar.";

    } elseif (!in_array($metode, ['Cash', 'QRIS'], true)) {
        $pesan = "Metode pembayaran tidak valid.";

    } else {

        $bukti = null;
        $namaFile = null;

        try {

            $pdo->beginTransaction();

            $pilihan = array_values(
                array_unique(array_map('intval', $pilihan))
            );

            if (in_array(0, $pilihan, true)) {
                throw new Exception("Pilihan tagihan tidak valid.");
            }

            $placeholder = implode(',', array_fill(0, count($pilihan), '?'));

            // Periksa tagihan mahasiswa
            $stmt = $pdo->prepare("
                SELECT
                    pt.id_tagihan,
                    pt.status,
                    tm.nominal
                FROM pembayaran_tagihan pt
                JOIN tagihan_mingguan tm
                    ON tm.id_tagihan = pt.id_tagihan
                WHERE pt.id_user = ?
                AND pt.id_tagihan IN ($placeholder)
                FOR UPDATE
            ");

            $stmt->execute(array_merge([$id_user], $pilihan));
            $data_tagihan = $stmt->fetchAll();

            if (count($data_tagihan) !== count($pilihan)) {
                throw new Exception("Tagihan tidak ditemukan.");
            }

            $total_nominal = 0;

            foreach ($data_tagihan as $tagihan) {

                if (!in_array(
                    $tagihan['status'],
                    ['Belum Bayar', 'Ditolak'],
                    true
                )) {
                    throw new Exception(
                        "Tagihan Menunggu atau Lunas tidak bisa dibayar kembali."
                    );
                }

                $total_nominal += (float)$tagihan['nominal'];
            }

            // Upload bukti QRIS
            if ($metode === 'QRIS') {

                if (
                    !isset($_FILES['bukti_transfer']) ||
                    $_FILES['bukti_transfer']['error'] !== UPLOAD_ERR_OK
                ) {
                    throw new Exception(
                        "Silakan upload bukti pembayaran QRIS."
                    );
                }

                $ekstensi = strtolower(
                    pathinfo(
                        $_FILES['bukti_transfer']['name'],
                        PATHINFO_EXTENSION
                    )
                );

                $ekstensiDiizinkan = ['jpg', 'jpeg', 'png', 'pdf'];

                if (
                    !in_array($ekstensi, $ekstensiDiizinkan, true) ||
                    $_FILES['bukti_transfer']['size'] > 2 * 1024 * 1024
                ) {
                    throw new Exception(
                        "File harus JPG, PNG, atau PDF maksimal 2 MB."
                    );
                }

                $mime = (new finfo(FILEINFO_MIME_TYPE))->file(
                    $_FILES['bukti_transfer']['tmp_name']
                );

                if (!in_array(
                    $mime,
                    ['image/jpeg', 'image/png', 'application/pdf'],
                    true
                )) {
                    throw new Exception("Jenis file tidak valid.");
                }

                if (!is_dir($folder)) {
                    if (!mkdir($folder, 0755, true) && !is_dir($folder)) {
                        throw new Exception(
                            "Folder upload tidak dapat dibuat."
                        );
                    }
                }

                $namaFile = uniqid('bukti_') . '.' . $ekstensi;

                if (!move_uploaded_file(
                    $_FILES['bukti_transfer']['tmp_name'],
                    $folder . $namaFile
                )) {
                    throw new Exception(
                        "Gagal mengupload bukti pembayaran."
                    );
                }

                $bukti = $namaFile;
            }

            // Simpan pembayaran
            $stmt = $pdo->prepare("
                INSERT INTO pembayaran
                (
                    id_user,
                    total_nominal,
                    metode_bayar,
                    bukti_transfer,
                    bukti_qris,
                    status_konfirmasi,
                    metode_pembayaran
                )
                VALUES (?, ?, ?, ?, NULL, 'Menunggu', ?)
            ");

            $stmt->execute([
                $id_user,
                $total_nominal,
                $metode,
                $bukti,
                $metode
            ]);

            $id_pembayaran = $pdo->lastInsertId();

            // Simpan detail pembayaran
            $stmtDetail = $pdo->prepare("
                INSERT INTO detail_pembayaran
                (id_pembayaran, id_tagihan)
                VALUES (?, ?)
            ");

            // Update status tagihan
            $stmtUpdate = $pdo->prepare("
                UPDATE pembayaran_tagihan
                SET id_pembayaran = ?, status = 'Menunggu'
                WHERE id_user = ? AND id_tagihan = ?
            ");

            foreach ($pilihan as $id_tagihan) {

                $stmtDetail->execute([
                    $id_pembayaran,
                    $id_tagihan
                ]);

                $stmtUpdate->execute([
                    $id_pembayaran,
                    $id_user,
                    $id_tagihan
                ]);
            }

            $pdo->commit();

            header(
                "Location: " . $baseMahasiswa .
                "pembayaran_kas.php?status=berhasil"
            );
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if (
                $namaFile !== null &&
                is_file($folder . $namaFile)
            ) {
                unlink($folder . $namaFile);
            }

            error_log("Pembayaran gagal: " . $e->getMessage());

            $pesan = "Pembayaran gagal: " . $e->getMessage();
        }
    }
}

if (($_GET['status'] ?? '') === 'berhasil') {
    $pesan = "Pembayaran berhasil dikirim dan menunggu konfirmasi admin.";
}

// =====================================
// AMBIL DATA TAGIHAN MAHASISWA
// =====================================

$stmt = $pdo->prepare("
    SELECT
        pt.id_tagihan,
        pt.status,
        tm.bulan,
        tm.minggu_ke,
        tm.nominal,
        tm.batas_tanggal,
        km.nama_kas,

        CASE
            WHEN pt.status = 'Belum Bayar'
                 AND CURDATE() > tm.batas_tanggal
            THEN 'Tunggakan'
            ELSE pt.status
        END AS status_tampilan

    FROM pembayaran_tagihan pt

    JOIN tagihan_mingguan tm
        ON tm.id_tagihan = pt.id_tagihan

    LEFT JOIN kas_mingguan km
        ON km.id_kas = tm.id_kas

    WHERE pt.id_user = ?

    ORDER BY tm.id_tagihan DESC
");

$stmt->execute([$id_user]);
$data_tagihan = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Pembayaran Kas - SMART KAS MAHASISWA</title>

    <link rel="stylesheet"
          href="<?= $baseProject ?>assets/css/adminlte.css">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        .form-pembayaran {
            width: 100%;
            max-width: 1050px;
            margin: 0 auto;
        }

        .qris-image {
            width: 300px;
            max-width: 100%;
            height: auto;
            display: block;
            margin: 15px auto;
            border-radius: 8px;
        }
    </style>
</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <?php include __DIR__ . '/sidebar.php'; ?>

    <main class="app-main">

        <div class="app-content-header">
            <div class="container-fluid">
                <h3 class="mb-0">Pembayaran Kas</h3>
            </div>
        </div>

        <div class="app-content">
            <div class="container-fluid">

                <div class="form-pembayaran">

                    <?php if ($pesan !== ""): ?>
                        <div class="alert alert-info">
                            <?= htmlspecialchars($pesan); ?>
                        </div>
                    <?php endif; ?>

                    <div class="card card-primary card-outline">

                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="bi bi-credit-card me-2"></i>
                                Form Pembayaran Kas
                            </h3>
                        </div>

                        <form method="POST" action="" enctype="multipart/form-data">

                            <div class="card-body">

                                <div class="row">

                                    <div class="col-md-6">

                                        <div class="mb-3">
                                            <label class="form-label">
                                                Nama Mahasiswa
                                            </label>

                                            <input type="text"
                                                   class="form-control"
                                                   value="<?= htmlspecialchars($nama); ?>"
                                                   readonly>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">
                                                Pilih Tagihan Mingguan
                                            </label>

                                            <div class="border rounded p-3">

                                                <?php if (!empty($data_tagihan)): ?>

                                                    <?php foreach ($data_tagihan as $tagihan): ?>

                                                        <div class="form-check mb-3">

                                                            <?php if (in_array(
                                                                $tagihan['status'],
                                                                ['Belum Bayar', 'Ditolak'],
                                                                true
                                                            )): ?>

                                                                <input
                                                                    class="form-check-input pilih-tagihan"
                                                                    type="checkbox"
                                                                    name="tagihan[]"
                                                                    value="<?= (int)$tagihan['id_tagihan']; ?>"
                                                                    data-nominal="<?= (float)$tagihan['nominal']; ?>"
                                                                    id="tagihan<?= (int)$tagihan['id_tagihan']; ?>">

                                                            <?php else: ?>

                                                                <input
                                                                    class="form-check-input"
                                                                    type="checkbox"
                                                                    disabled>

                                                            <?php endif; ?>

                                                            <label class="form-check-label"
                                                                   for="tagihan<?= (int)$tagihan['id_tagihan']; ?>">

                                                                <strong>
                                                                    <?= htmlspecialchars(
                                                                        $tagihan['nama_kas'] ?? 'Kas Mingguan'
                                                                    ); ?>
                                                                </strong>

                                                                <br>

                                                                <?= htmlspecialchars($tagihan['bulan']); ?>
                                                                - Minggu <?= (int)$tagihan['minggu_ke']; ?>

                                                                <br>

                                                                <?= rupiah($tagihan['nominal']); ?>

                                                                | Jatuh tempo:

                                                                <?= date(
                                                                    'd-m-Y',
                                                                    strtotime($tagihan['batas_tanggal'])
                                                                ); ?>

                                                                <br>

                                                                <?php if ($tagihan['status_tampilan'] === 'Lunas'): ?>

                                                                    <span class="badge bg-success">Lunas</span>

                                                                <?php elseif ($tagihan['status_tampilan'] === 'Menunggu'): ?>

                                                                    <span class="badge bg-warning text-dark">Menunggu</span>

                                                                <?php elseif ($tagihan['status_tampilan'] === 'Ditolak'): ?>

                                                                    <span class="badge bg-danger">
                                                                        Ditolak - Bisa Bayar Ulang
                                                                    </span>

                                                                <?php elseif ($tagihan['status_tampilan'] === 'Tunggakan'): ?>

                                                                    <span class="badge bg-danger">Tunggakan</span>

                                                                <?php else: ?>

                                                                    <span class="badge bg-secondary">Belum Bayar</span>

                                                                <?php endif; ?>

                                                            </label>

                                                        </div>

                                                        <hr>

                                                    <?php endforeach; ?>

                                                <?php else: ?>

                                                    <p class="text-muted mb-0">
                                                        Belum ada tagihan mingguan.
                                                    </p>

                                                <?php endif; ?>

                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">
                                                Total Pembayaran Dipilih
                                            </label>

                                            <input type="text"
                                                   id="total_tampil"
                                                   class="form-control"
                                                   value="Rp 0"
                                                   readonly>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">
                                                Metode Pembayaran
                                            </label>

                                            <select name="metode_bayar"
                                                    id="metode_bayar"
                                                    class="form-select"
                                                    required>

                                                <option value="">-- Pilih Metode --</option>
                                                <option value="Cash">Cash</option>
                                                <option value="QRIS">QRIS</option>

                                            </select>
                                        </div>

                                        <div class="mb-3"
                                             id="upload_bukti"
                                             style="display:none;">

                                            <label class="form-label">
                                                Upload Bukti Pembayaran
                                            </label>

                                            <input type="file"
                                                   name="bukti_transfer"
                                                   id="bukti_transfer"
                                                   class="form-control"
                                                   accept=".jpg,.jpeg,.png,.pdf">

                                            <small class="text-muted">
                                                Format JPG, PNG, atau PDF. Maksimal 2 MB.
                                            </small>

                                        </div>

                                    </div>

                                    <!-- GAMBAR QRIS -->
                                    <div class="col-md-6">

                                        <div id="tampilan_qris"
                                             class="text-center"
                                             style="display:none;">

                                            <h5 class="fw-bold">
                                                QRIS Pembayaran Kas
                                            </h5>

                                            <img
                                                src="<?= $baseProject ?>assets/Qris%20Kas.png"
                                                alt="Qris Kas"
                                                class="qris-image">

                                            <p class="text-muted mt-2">
                                                Silakan scan QRIS di atas untuk melakukan pembayaran.
                                            </p>

                                        </div>

                                    </div>

                                </div>

                            </div>

                            <div class="card-footer">
                                <button type="submit"
                                        name="bayar"
                                        class="btn btn-primary">
                                    <i class="bi bi-send me-1"></i>
                                    Kirim Pembayaran
                                </button>
                            </div>

                        </form>

                    </div>

                </div>

            </div>
        </div>

    </main>

    <footer class="app-footer">
        <strong>SMART KAS MAHASISWA</strong>
    </footer>

</div>

<script src="<?= $baseProject ?>assets/js/adminlte.js"></script>

<script>
const pilihanTagihan = document.querySelectorAll('.pilih-tagihan');
const totalTampil = document.getElementById('total_tampil');

function hitungTotal() {
    let total = 0;

    pilihanTagihan.forEach(function(item) {
        if (item.checked) {
            total += Number(item.dataset.nominal);
        }
    });

    totalTampil.value = 'Rp ' + total.toLocaleString('id-ID');
}

pilihanTagihan.forEach(function(item) {
    item.addEventListener('change', hitungTotal);
});

// Tampilkan gambar QRIS ketika metode QRIS dipilih
const metodeBayar = document.getElementById('metode_bayar');
const tampilanQris = document.getElementById('tampilan_qris');
const uploadBukti = document.getElementById('upload_bukti');
const buktiTransfer = document.getElementById('bukti_transfer');

metodeBayar.addEventListener('change', function() {

    if (this.value === 'QRIS') {
        tampilanQris.style.display = 'block';
        uploadBukti.style.display = 'block';
        buktiTransfer.required = true;
    } else {
        tampilanQris.style.display = 'none';
        uploadBukti.style.display = 'none';
        buktiTransfer.required = false;
        buktiTransfer.value = '';
    }

});
</script>

</body>
</html>
