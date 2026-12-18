<?php
session_start();

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$baseProject = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
$baseProject = ($baseProject === '') ? '/' : $baseProject . '/';
$baseAdmin = $baseProject . 'admin/';

if (!isset($_SESSION['login']) || $_SESSION['login'] !== true) {
    header("Location: " . $baseProject . "index.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: " . $baseProject . "index.php");
    exit;
}

require_once __DIR__ . '/../config/koneksi.php';

try {
    $db = new Database();
    $pdo = $db->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Throwable $e) {
    die('Koneksi database gagal: ' . htmlspecialchars($e->getMessage()));
}

function aman($data) {
    return htmlspecialchars((string)($data ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pesan = '';
$jenis_pesan = 'danger';
$nim = '';
$nama_lengkap = '';
$no_hp = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nim = trim($_POST['nim'] ?? '');
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi_password = $_POST['konfirmasi_password'] ?? '';

    if (
        !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $pesan = 'Permintaan tidak valid. Muat ulang halaman.';
    } elseif ($nim === '' || $nama_lengkap === '' || $password === '') {
        $pesan = 'NIM, nama lengkap, dan password wajib diisi.';
    } elseif (strlen($nim) > 20 || strlen($nama_lengkap) > 100 || strlen($no_hp) > 15) {
        $pesan = 'NIM maksimal 20 karakter, nama 100 karakter, dan nomor HP 15 karakter.';
    } elseif ($password !== $konfirmasi_password) {
        $pesan = 'Konfirmasi password tidak sama.';
    } elseif (strlen($password) < 6) {
        $pesan = 'Password minimal 6 karakter.';
    } else {
        try {
            $cek = $pdo->prepare(
                "SELECT id_user FROM users WHERE nim = :nim LIMIT 1"
            );
            $cek->execute([':nim' => $nim]);

            if ($cek->fetch(PDO::FETCH_ASSOC)) {
                $pesan = 'NIM sudah terdaftar. Gunakan NIM lain.';
            } else {
                $simpan = $pdo->prepare("
                    INSERT INTO users
                    (nim, nama_lengkap, no_hp, password, role)
                    VALUES
                    (:nim, :nama, :hp, :password, 'mahasiswa')
                ");

                $simpan->execute([
                    ':nim' => $nim,
                    ':nama' => $nama_lengkap,
                    ':hp' => $no_hp,
                    ':password' => md5($password)
                ]);

                if ($simpan->rowCount() === 1) {
                    $_SESSION['pesan'] = 'Mahasiswa berhasil ditambahkan.';
                    $_SESSION['jenis_pesan'] = 'success';
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header("Location: " . $baseAdmin . "mahasiswa.php");
                    exit;
                }

                $pesan = 'Data mahasiswa belum berhasil disimpan.';
            }
        } catch (Throwable $e) {
            error_log('Tambah mahasiswa: ' . $e->getMessage());
            $pesan = 'Gagal menyimpan ke database: ' . $e->getMessage();
        }
    }
}
?>
