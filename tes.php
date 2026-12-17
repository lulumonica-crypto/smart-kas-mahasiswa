<?php
require_once 'config/koneksi.php';

try {
    $db = new Database();

    echo "<h2 style='color:green'>Koneksi Berhasil!</h2>";
    echo "Database db_kas_mahasiswa berhasil terhubung menggunakan PDO.";

} catch (PDOException $e) {
    echo "<h2 style='color:red'>Koneksi Gagal!</h2>";
    echo $e->getMessage();
}
?>
