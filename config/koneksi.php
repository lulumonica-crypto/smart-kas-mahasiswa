
<?php

class Database
{
    private $db;
    private $servername;
    private $username;
    private $password;
    private $dbname;
    private $port = "3306";

    public function __construct()
    {
        // Deteksi localhost atau hosting
        $host = strtolower($_SERVER['HTTP_HOST'] ?? 'localhost');
        $host = explode(':', $host)[0];

        $isLocal = in_array($host, [
            'localhost',
            '127.0.0.1'
        ], true);

        if ($isLocal) {

            // DATABASE XAMPP
            $this->servername = "localhost";
            $this->username = "root";
            $this->password = "";
            $this->dbname = "db_kas_mahasiswa";

        } else {

            // DATABASE INFINITYFREE
            // Isi dengan data terbaru dari panel hosting

            $this->servername = "ISI_HOST_DATABASE";
            $this->username = "ISI_USERNAME_DATABASE";
            $this->password = "ISI_PASSWORD_DATABASE";
            $this->dbname = "ISI_NAMA_DATABASE";
        }

        try {

            $this->db = new PDO(
                "mysql:host={$this->servername};port={$this->port};dbname={$this->dbname};charset=utf8mb4",
                $this->username,
                $this->password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );

        } catch (PDOException $e) {

            error_log("Koneksi database gagal: " . $e->getMessage());

            die("Koneksi database gagal. Periksa konfigurasi database.");
        }
    }

    // Mengambil koneksi PDO
    public function getConnection()
    {
        return $this->db;
    }

    // MENAMPILKAN SEMUA DATA
    public function show($tabel)
    {
        $query = $this->db->prepare("SELECT * FROM $tabel");
        $query->execute();

        return $query->fetchAll();
    }

    // MENAMPILKAN DATA BERDASARKAN KONDISI
    public function getWhere($tabel, $where)
    {
        $conditions = [];
        $values = [];

        foreach ($where as $key => $value) {
            $conditions[] = "$key = ?";
            $values[] = $value;
        }

        $sql = "SELECT * FROM $tabel WHERE " .
               implode(" AND ", $conditions);

        $query = $this->db->prepare($sql);
        $query->execute($values);

        return $query->fetchAll();
    }

    // MENGAMBIL SATU DATA
    public function get($tabel, $where)
    {
        $conditions = [];
        $values = [];

        foreach ($where as $key => $value) {
            $conditions[] = "$key = ?";
            $values[] = $value;
        }

        $sql = "SELECT * FROM $tabel WHERE " .
               implode(" AND ", $conditions) . " LIMIT 1";

        $query = $this->db->prepare($sql);
        $query->execute($values);

        return $query->fetch();
    }

    // MENGHITUNG DATA
    public function countWhere($tabel, $where)
    {
        $conditions = [];
        $values = [];

        foreach ($where as $key => $value) {
            $conditions[] = "$key = ?";
            $values[] = $value;
        }

        $sql = "SELECT COUNT(*) FROM $tabel WHERE " .
               implode(" AND ", $conditions);

        $query = $this->db->prepare($sql);
        $query->execute($values);

        return (int) $query->fetchColumn();
    }

    // MENGHAPUS DATA
    public function del($tabel, $where)
    {
        $conditions = [];
        $values = [];

        foreach ($where as $key => $value) {
            $conditions[] = "$key = ?";
            $values[] = $value;
        }

        $sql = "DELETE FROM $tabel WHERE " .
               implode(" AND ", $conditions);

        $query = $this->db->prepare($sql);
        $query->execute($values);

        return $query->rowCount();
    }

    // MENAMBAHKAN DATA
    public function insert($table, $data = [])
    {
        try {

            $columns = array_keys($data);
            $columnNames = implode(',', $columns);

            $placeholders = implode(
                ',',
                array_fill(0, count($data), '?')
            );

            $sql = "INSERT INTO $table ($columnNames)
                    VALUES ($placeholders)";

            $statement = $this->db->prepare($sql);
            $statement->execute(array_values($data));

            return 1;

        } catch (PDOException $e) {

            error_log("Insert gagal: " . $e->getMessage());

            return 0;
        }
    }

    // MEMPERBARUI DATA
    public function save($tabel, $setvals = [], $condition = [])
    {
        try {

            $set = [];
            $where = [];
            $values = [];

            foreach ($setvals as $key => $value) {
                $set[] = "$key = ?";
                $values[] = $value;
            }

            foreach ($condition as $key => $value) {
                $where[] = "$key = ?";
                $values[] = $value;
            }

            $sql = "UPDATE $tabel SET " .
                   implode(", ", $set) .
                   " WHERE " . implode(" AND ", $where);

            $stmt = $this->db->prepare($sql);
            $stmt->execute($values);

            return 1;

        } catch (PDOException $e) {

            error_log("Update gagal: " . $e->getMessage());

            return 0;
        }
    }

    // MENJALANKAN QUERY SQL
    public function sql($sql)
    {
        $query = $this->db->prepare($sql);
        $query->execute();

        return $query->fetchAll();
    }
}
?>
