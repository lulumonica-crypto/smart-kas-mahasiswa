
<?php
session_start();

/*
|--------------------------------------------------------------------------
| BASE URL OTOMATIS
|--------------------------------------------------------------------------
*/
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));

$baseProject = rtrim(
    str_replace('\\', '/', dirname($scriptDir)),
    '/'
);

$baseProject = ($baseProject === '')
    ? '/'
    : $baseProject . '/';

$baseAdmin = $baseProject . 'admin/';

/*
|--------------------------------------------------------------------------
| CEK LOGIN
|--------------------------------------------------------------------------
*/
if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| CEK ROLE ADMIN
|--------------------------------------------------------------------------
*/
if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: " . $baseProject . "index.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| KONEKSI DATABASE
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../config/koneksi.php';

$db = new Database();

/*
|--------------------------------------------------------------------------
| AMBIL KONEKSI PDO
|--------------------------------------------------------------------------
*/
try {
    $reflection = new ReflectionClass($db);
    $property = $reflection->getProperty('db');
    $property->setAccessible(true);

    $pdo = $property->getValue($db);

    if (!$pdo instanceof PDO) {
        throw new Exception('Koneksi database tidak valid.');
    }

} catch (Throwable $e) {
    error_log('Hapus mahasiswa: ' . $e->getMessage());
    die('Koneksi database tidak dapat digunakan.');
}

/*
|--------------------------------------------------------------------------
| PROSES HAPUS HANYA MELALUI POST
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . $baseAdmin . "mahasiswa.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDASI CSRF TOKEN
|--------------------------------------------------------------------------
*/
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals(
        (string) $_SESSION['csrf_token'],
        (string) $_POST['csrf_token']
    )
) {
    die('Permintaan tidak valid. Silakan kembali dan coba lagi.');
}

/*
|--------------------------------------------------------------------------
| AMBIL ID MAHASISWA
|--------------------------------------------------------------------------
*/
$id = filter_input(INPUT_POST, 'id_user', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    $_SESSION['pesan'] = 'ID mahasiswa tidak valid.';
    $_SESSION['jenis_pesan'] = 'warning';

    header("Location: " . $baseAdmin . "mahasiswa.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| PROSES PENGHAPUSAN
|--------------------------------------------------------------------------
*/
try {

    $pdo->beginTransaction();

    /*
    | Pastikan data merupakan mahasiswa
    */
    $cek = $pdo->prepare("
        SELECT id_user
        FROM users
        WHERE id_user = :id
          AND role = 'mahasiswa'
        LIMIT 1
        FOR UPDATE
    ");

    $cek->execute([
        ':id' => $id
    ]);

    if (!$cek->fetch(PDO::FETCH_ASSOC)) {

        $pdo->rollBack();

        $_SESSION['pesan'] = 'Data mahasiswa tidak ditemukan.';
        $_SESSION['jenis_pesan'] = 'warning';

        header("Location: " . $baseAdmin . "mahasiswa.php");
        exit;
    }

    /*
    | Cek riwayat pembayaran
    */
    $cekPembayaran = $pdo->prepare("
        SELECT COUNT(*)
        FROM pembayaran
        WHERE id_user = :id
    ");

    $cekPembayaran->execute([
        ':id' => $id
    ]);

    if ((int) $cekPembayaran->fetchColumn() > 0) {

        $pdo->rollBack();

        $_SESSION['pesan'] =
            'Mahasiswa memiliki riwayat pembayaran. Data tidak dihapus agar riwayat keuangan tetap terjaga.';

        $_SESSION['jenis_pesan'] = 'danger';

        header("Location: " . $baseAdmin . "mahasiswa.php");
        exit;
    }

    /*
    | Hapus mahasiswa
    */
    $hapus = $pdo->prepare("
        DELETE FROM users
        WHERE id_user = :id
          AND role = 'mahasiswa'
    ");

    $hapus->execute([
        ':id' => $id
    ]);

    if ($hapus->rowCount() > 0) {

        $pdo->commit();

        $_SESSION['pesan'] = 'Data mahasiswa berhasil dihapus.';
        $_SESSION['jenis_pesan'] = 'success';

    } else {

        $pdo->rollBack();

        $_SESSION['pesan'] = 'Data mahasiswa gagal dihapus.';
        $_SESSION['jenis_pesan'] = 'warning';
    }

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Gagal hapus mahasiswa: ' . $e->getMessage());

    $_SESSION['pesan'] =
        'Data mahasiswa gagal dihapus karena masih memiliki relasi dengan data lain.';

    $_SESSION['jenis_pesan'] = 'danger';

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Kesalahan hapus mahasiswa: ' . $e->getMessage());

    $_SESSION['pesan'] = 'Terjadi kesalahan saat menghapus mahasiswa.';
    $_SESSION['jenis_pesan'] = 'danger';
}

/*
|--------------------------------------------------------------------------
| KEMBALI KE DATA MAHASISWA
|--------------------------------------------------------------------------
*/
header("Location: " . $baseAdmin . "mahasiswa.php");
exit;
