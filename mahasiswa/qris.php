
<?php
session_start();

require_once "../config/koneksi.php";

$database = new Database();

// Proteksi halaman mahasiswa
if (
    !isset($_SESSION['login']) ||
    ($_SESSION['role'] ?? '') !== 'mahasiswa'
) {
    header("Location: ../login.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Mahasiswa';

$pesan = "";
$jenis_pesan = "";

// PROSES PEMBAYARAN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nominal = (int) ($_POST['total_nominal'] ?? 0);
    $metode = $_POST['metode_bayar'] ?? '';

    if ($nominal <= 0) {

        $pesan = "Nominal pembayaran harus lebih dari 0.";
        $jenis_pesan = "danger";

    } elseif (!in_array($metode, ['Cash', 'QRIS'], true)) {

        $pesan = "Silakan pilih metode pembayaran.";
        $jenis_pesan = "danger";

    } else {

        $bukti_qris = null;
        $upload_error = "";

        // UPLOAD BUKTI QRIS
        if ($metode === 'QRIS') {

            if (
                !isset($_FILES['bukti_qris']) ||
                $_FILES['bukti_qris']['error'] !== UPLOAD_ERR_OK
            ) {

                $upload_error = "Silakan upload bukti pembayaran QRIS.";

            } else {

                $file = $_FILES['bukti_qris'];

                if ($file['size'] > 2 * 1024 * 1024) {

                    $upload_error = "Ukuran file maksimal 2 MB.";

                } else {

                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($file['tmp_name']);

                    $allowed = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'application/pdf' => 'pdf'
                    ];

                    if (!isset($allowed[$mime])) {

                        $upload_error = "File harus JPG, PNG, atau PDF.";

                    } else {

                        $folder = "../uploads/pembayaran/";

                        if (
                            !is_dir($folder) &&
                            !mkdir($folder, 0755, true)
                        ) {
                            $upload_error = "Folder upload gagal dibuat.";

                        } else {

                            $nama_file = bin2hex(random_bytes(16))
                                . "." . $allowed[$mime];

                            if (
                                move_uploaded_file(
                                    $file['tmp_name'],
                                    $folder . $nama_file
                                )
                            ) {

                                $bukti_qris =
                                    "uploads/pembayaran/" . $nama_file;

                            } else {

                                $upload_error = "Gagal mengupload bukti pembayaran.";
                            }
                        }
                    }
                }
            }
        }

        if ($upload_error !== "") {

            $pesan = $upload_error;
            $jenis_pesan = "danger";

        } else {

            $data = [
                "id_user" => $id_user,
                "total_nominal" => $nominal,
                "metode_bayar" => $metode,
                "bukti_transfer" => null,
                "bukti_qris" => $bukti_qris,
                "status_konfirmasi" => "Menunggu",
                "metode_pembayaran" => $metode
            ];

            $simpan = $database->insert("pembayaran", $data);

            if ($simpan) {

                header("Location: riwayat_pembayaran.php?pesan=berhasil");
                exit;

            } else {

                if ($bukti_qris !== null) {
                    $lokasi = "../" . $bukti_qris;

                    if (is_file($lokasi)) {
                        unlink($lokasi);
                    }
                }

                $pesan = "Pembayaran gagal disimpan. Periksa kembali database.";
                $jenis_pesan = "danger";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Pembayaran Kas | SMART KAS MAHASISWA</title>

    <link rel="stylesheet" href="../assets/css/adminlte.css">

    <link rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">

    <style>
        .form-pembayaran {
            width: 100%;
            max-width: 1050px;
            margin: 0 auto;
        }

        .qris-image {
            width: 100%;
            max-width: 320px;
            height: auto;
            object-fit: contain;
        }

        .card-pembayaran {
            border-radius: 10px;
        }

        .form-label {
            font-weight: 600;
        }
    </style>

</head>

<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">

<div class="app-wrapper">

    <!-- SIDEBAR -->
    <?php include "sidebar.php"; ?>

    <!-- KONTEN UTAMA -->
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

                        <div class="alert alert-<?= htmlspecialchars($jenis_pesan) ?> alert-dismissible fade show">

                            <?= htmlspecialchars($pesan) ?>

                            <button type="button"
                                class="btn-close"
                                data-bs-dismiss="alert">
                            </button>

                        </div>

                    <?php endif; ?>

                    <div class="card card-primary card-outline card-pembayaran">

                        <div class="card-header">

                            <h3 class="card-title">
                                <i class="bi bi-wallet2 me-2"></i>
                                Form Pembayaran Kas
                            </h3>

                        </div>

                        <form method="POST"
                            enctype="multipart/form-data">

                            <div class="card-body">

                                <div class="row">

                                    <!-- KOLOM KIRI -->
                                    <div class="col-lg-6">

                                        <div class="mb-3">

                                            <label class="form-label">
                                                Nama Mahasiswa
                                            </label>

                                            <input type="text"
                                                class="form-control"
                                                value="<?= htmlspecialchars($nama) ?>"
                                                readonly>

                                        </div>

                                        <div class="mb-3">

                                            <label class="form-label">
                                                Nominal Pembayaran
                                            </label>

                                            <div class="input-group">

                                                <span class="input-group-text">
                                                    Rp
                                                </span>

                                                <input type="number"
                                                    name="total_nominal"
                                                    class="form-control"
                                                    min="1"
                                                    placeholder="Masukkan nominal pembayaran"
                                                    required>

                                            </div>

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
                                                    Pilih metode pembayaran
                                                </option>

                                                <option value="Cash">
                                                    Cash
                                                </option>

                                                <option value="QRIS">
                                                    QRIS
                                                </option>

                                            </select>

                                        </div>

                                    </div>

                                    <!-- KOLOM KANAN -->
                                    <div class="col-lg-6">

                                        <!-- GAMBAR QRIS -->
                                        <div id="tampilan_qris"
                                            class="mb-3 text-center"
                                            style="display:none;">

                                            <label class="form-label d-block">
                                                Scan QRIS untuk Pembayaran
                                            </label>

                                            <div class="border rounded p-4 bg-body-tertiary">

                                                <img
                                                    src="../assets/images/qris.png"
                                                    alt="QRIS Pembayaran Kas"
                                                    class="img-fluid qris-image">

                                                <p class="text-secondary mt-3 mb-0">
                                                    Scan kode QRIS di atas
                                                    untuk melakukan pembayaran.
                                                </p>

                                            </div>

                                        </div>

                                        <!-- UPLOAD BUKTI -->
                                        <div id="upload_qris"
                                            class="mb-3"
                                            style="display:none;">

                                            <label class="form-label">
                                                Upload Bukti Pembayaran
                                            </label>

                                            <input type="file"
                                                name="bukti_qris"
                                                id="bukti_qris"
                                                class="form-control"
                                                accept=".jpg,.jpeg,.png,.pdf">

                                            <small class="text-secondary">
                                                Format JPG, PNG, PDF.
                                                Maksimal 2 MB.
                                            </small>

                                        </div>

                                        <div class="alert alert-info small">
                                            <i class="bi bi-info-circle me-1"></i>
                                            Pembayaran akan diperiksa admin
                                            sebelum dinyatakan lunas.
                                        </div>

                                    </div>

                                </div>

                            </div>

                            <div class="card-footer d-flex justify-content-between">

                                <a href="dashboard.php"
                                    class="btn btn-secondary">

                                    <i class="bi bi-arrow-left me-1"></i>
                                    Kembali

                                </a>

                                <button type="submit"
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

        <div class="float-end d-none d-sm-inline">
            Sistem Kas Kelas
        </div>

    </footer>

</div>

<script src="../assets/js/adminlte.js"></script>

<script>

// PILIH METODE PEMBAYARAN
const metode = document.getElementById('metode_bayar');

const upload = document.getElementById('upload_qris');

const bukti = document.getElementById('bukti_qris');

const tampilanQris = document.getElementById('tampilan_qris');

metode.addEventListener('change', function () {

    if (this.value === 'QRIS') {

        tampilanQris.style.display = 'block';

        upload.style.display = 'block';

        bukti.required = true;

    } else {

        tampilanQris.style.display = 'none';

        upload.style.display = 'none';

        bukti.required = false;

        bukti.value = '';

    }

});

</script>

</body>
</html>
