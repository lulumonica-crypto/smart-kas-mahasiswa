<?php
class Database
{
    private $db = "";
    private $servername;
    private $username;
    private $password;
    private $dbname;
    private $port = "3306";

    public function __construct()
    {
        // DETEKSI OTOMATIS LOKALHOST DAN HOSTING
        $host = strtolower($_SERVER['HTTP_HOST'] ?? 'localhost');
        $host = explode(':', $host)[0];

        if (
            $host === 'localhost' ||
            $host === '127.0.0.1'
        ) {
            // DATABASE XAMPP
            $this->servername = "localhost";
            $this->username = "root";
            $this->password = "";
            $this->dbname = "db_kas_mahasiswa";

        } else {
            // DATABASE INFINITYFREE
            $this->servername = "sql212.infinityfree.com";
            $this->username = "if0_43721320";
            $this->password = "ISI_PASSWORD_BARU_KAMU";
            $this->dbname = "if0_43721320_db_kas_mahasiswa";
        }

        try {
            $this->db = new PDO(
                "mysql:host={$this->servername};port={$this->port};dbname={$this->dbname};charset=utf8mb4",
                $this->username,
                $this->password
            );

            $this->db->setAttribute(
                PDO::ATTR_ERRMODE,
                PDO::ERRMODE_EXCEPTION
            );

            $this->db->setAttribute(
                PDO::ATTR_DEFAULT_FETCH_MODE,
                PDO::FETCH_ASSOC
            );

        } catch (PDOException $e) {
            error_log("Koneksi database gagal: " . $e->getMessage());
            die("Koneksi database gagal. Periksa konfigurasi database.");
        }
    }

    public function show($tabel)
    {
        $query = $this->db->prepare("SELECT * FROM $tabel");
        $query->execute();
        return $query->fetchAll();
    }

    public function getWhere($tabel, $where)
    {
        $a = 0;

        foreach ($where as $key => $value) {
            $setCondition[$a] = $key . "='" . $value . "'";
            $a++;
        }

        $setCondition = implode(" AND ", $setCondition);
        $s = "SELECT * FROM $tabel WHERE $setCondition";

        $query = $this->db->prepare($s);
        $query->execute();

        return $query->fetchAll();
    }

    public function get($tabel, $where)
    {
        $a = 0;

        foreach ($where as $key => $value) {
            $setCondition[$a] = $key . "='" . $value . "'";
            $a++;
        }

        $setCondition = implode(" AND ", $setCondition);
        $s = "SELECT * FROM $tabel WHERE $setCondition LIMIT 1";

        $query = $this->db->prepare($s);
        $query->execute();

        return $query->fetch();
    }

    public function countWhere($tabel, $where)
    {
        $a = 0;

        foreach ($where as $key => $value) {
            $setCondition[$a] = $key . "='" . $value . "'";
            $a++;
        }

        $setCondition = implode(" AND ", $setCondition);

        $query = $this->db->prepare(
            "SELECT * FROM $tabel WHERE $setCondition"
        );

        $query->execute();

        return $query->rowCount();
    }

    public function del($tabel, $where)
    {
        $a = 0;

        foreach ($where as $key => $value) {
            $setCondition[$a] = $key . "='" . $value . "'";
            $a++;
        }

        $setCondition = implode(" AND ", $setCondition);

        $query = $this->db->prepare(
            "DELETE FROM $tabel WHERE $setCondition"
        );

        $query->execute();

        return $query->rowCount();
    }

    public function insert($table, $data = [])
    {
        try {
            $columnsArray = array_keys($data);
            $columnsString = implode(',', $columnsArray);

            $valuesArray = array_values($data);
            $valuesCount = count($valuesArray);

            $valuesPlaceholder = '';

            for ($i = 0; $i < $valuesCount; $i++) {
                $valuesPlaceholder .= '?,';
            }

            $valuesPlaceholder = rtrim($valuesPlaceholder, ',');

            $query = "INSERT INTO $table ($columnsString)
                      VALUES ($valuesPlaceholder)";

            $statement = $this->db->prepare($query);
            $statement->execute($valuesArray);

            return 1;

        } catch (PDOException $e) {
            return 0;
        }
    }

    public function save($tabel, $setvals = [], $condition = [])
    {
        try {
            $i = 0;

            foreach ($setvals as $key => $value) {
                $setExp[$i] = $key . "='" . $value . "'";
                $i++;
            }

            $setExp = implode(", ", $setExp);

            $a = 0;

            foreach ($condition as $key => $value) {
                $setCondition[$a] = $key . "='" . $value . "'";
                $a++;
            }

            $setCondition = implode(" AND ", $setCondition);

            $stmt = $this->db->prepare(
                "UPDATE $tabel SET $setExp WHERE $setCondition"
            );

            $stmt->execute();

            return 1;

        } catch (Exception $e) {
            return 0;
        }
    }

    public function sql($sql)
    {
        $query = $this->db->prepare($sql);
        $query->execute();

        return $query->fetchAll();
    }
}
?>
