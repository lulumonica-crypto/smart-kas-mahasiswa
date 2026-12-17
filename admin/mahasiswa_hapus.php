
<?php
session_start();

// Cek login
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: ../login.php");
    exit;
}

// Cek role admin
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Koneksi database PDO
try {
    $pdo = new PDO(
        "mysql:host=localhost;port=3306;dbname=db_kas_mahasiswa;charset=utf8mb4",
        "root",
        ""
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (PDOException $e) {
    die("Koneksi database gagal.");
}

// Proses hapus hanya melalui POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: mahasiswa.php");
    exit;
}

// Validasi token keamanan
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    die("Permintaan tidak valid. Silakan kembali dan coba lagi.");
}

// Ambil ID mahasiswa
$id = filter_input(INPUT_POST, 'id_user', FILTER_VALIDATE_INT);

if (!$id) {
    header("Location: mahasiswa.php");
    exit;
}

try {

    // Pastikan data adalah mahasiswa
    $cek = $pdo->prepare("
        SELECT id_user
        FROM users
        WHERE id_user = :id
        AND role = 'mahasiswa'
        LIMIT 1
    ");

    $cek->execute([':id' => $id]);

    if (!$cek->fetch()) {
        $_SESSION['pesan'] = "Data mahasiswa tidak ditemukan.";
        $_SESSION['jenis_pesan'] = "warning";

        header("Location: mahasiswa.php");
        exit;
    }

    // Cek apakah mahasiswa memiliki riwayat pembayaran
    $cekPembayaran = $pdo->prepare("
        SELECT COUNT(*)
        FROM pembayaran
        WHERE id_user = :id
    ");

    $cekPembayaran->execute([':id' => $id]);

    if ((int)$cekPembayaran->fetchColumn() > 0) {
        $_SESSION['pesan'] =
            "Mahasiswa memiliki riwayat pembayaran. Data tidak dihapus agar riwayat keuangan tetap terjaga.";

        $_SESSION['jenis_pesan'] = "danger";

        header("Location: mahasiswa.php");
        exit;
    }

    // Hapus data mahasiswa
    $hapus = $pdo->prepare("
        DELETE FROM users
        WHERE id_user = :id
        AND role = 'mahasiswa'
    ");

    $hapus->execute([':id' => $id]);

    $_SESSION['pesan'] = "Data mahasiswa berhasil dihapus.";
    $_SESSION['jenis_pesan'] = "success";

} catch (PDOException $e) {

    $_SESSION['pesan'] =
        "Data mahasiswa gagal dihapus karena masih memiliki relasi dengan data lain.";

    $_SESSION['jenis_pesan'] = "danger";
}

header("Location: mahasiswa.php");
exit;
