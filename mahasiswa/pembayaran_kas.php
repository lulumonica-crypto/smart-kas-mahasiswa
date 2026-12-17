
<?php
session_start();

require_once "../config/koneksi.php";
$database = new Database();

if (!isset($_SESSION['login']) || $_SESSION['role'] !== 'mahasiswa') {
    header("Location: ../index.php");
    exit;
}

$pesan = "";
$nama = $_SESSION['nama'] ?? '';
$id_user = (int) $_SESSION['id_user'];

// Fungsi format rupiah
function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

// Koneksi database
$pdo = new PDO(
    "mysql:host=localhost;port=3306;dbname=db_kas_mahasiswa;charset=utf8mb4",
    "root",
    ""
);

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// =====================================
// SINKRONISASI TAGIHAN MAHASISWA
// =====================================

$stmt = $pdo->prepare("
    INSERT IGNORE INTO pembayaran_tagihan
    (id_user, id_tagihan, status)
    SELECT ?, tm.id_tagihan, 'Belum Bayar'
    FROM tagihan_mingguan tm
");

$stmt->execute([$id_user]);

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
        $folder = "../uploads/pembayaran/";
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
            $data_tagihan = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
                    mkdir($folder, 0755, true);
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

            header("Location: pembayaran_kas.php?status=berhasil");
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
$data_tagihan = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pembayaran Kas - SMART KAS MAHASISWA</title>

    <link rel="stylesheet" href="../assets/css/adminlte.css">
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
        }
    </style>
</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <?php include "sidebar.php"; ?>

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

                        <form method="POST"
                              action=""
                              enctype="multipart/form-data">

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

                                                                    <span class="badge bg-success">
                                                                        Lunas
                                                                    </span>

                                                                <?php elseif ($tagihan['status_tampilan'] === 'Menunggu'): ?>

                                                                    <span class="badge bg-warning text-dark">
                                                                        Menunggu
                                                                    </span>

                                                                <?php elseif ($tagihan['status_tampilan'] === 'Ditolak'): ?>

                                                                    <span class="badge bg-danger">
                                                                        Ditolak - Bisa Bayar Ulang
                                                                    </span>

                                                                <?php elseif ($tagihan['status_tampilan'] === 'Tunggakan'): ?>

                                                                    <span class="badge bg-danger">
                                                                        Tunggakan
                                                                    </span>

                                                                <?php else: ?>

                                                                    <span class="badge bg-secondary">
                                                                        Belum Bayar
                                                                    </span>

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

                                        <!-- Total Kewajiban Belum Lunas sudah dihapus -->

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

                                                <option value="">
                                                    -- Pilih Metode --
                                                </option>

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

                                    <div class="col-md-6">

                                        <div id="tampilan_qris"
                                             class="text-center"
                                             style="display:none;">

                                            <h5 class="fw-bold">
                                                QRIS Pembayaran Kas
                                            </h5>

                                            <img
                                                src="../assets/Qris%20Kas.png"
                                                alt="QRIS Kas"
                                                class="img-fluid qris-image">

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

<script src="../assets/js/adminlte.js"></script>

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

document.getElementById('metode_bayar').addEventListener('change', function () {

    const qris = document.getElementById('tampilan_qris');
    const upload = document.getElementById('upload_bukti');
    const bukti = document.getElementById('bukti_transfer');

    if (this.value === 'QRIS') {
        qris.style.display = 'block';
        upload.style.display = 'block';
        bukti.required = true;
    } else {
        qris.style.display = 'none';
        upload.style.display = 'none';
        bukti.required = false;
        bukti.value = '';
    }
});
</script>

</body>
</html>
