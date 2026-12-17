
<?php

class Database
{
    private $db;

    public function __construct()
    {
        $host = strtolower($_SERVER['HTTP_HOST'] ?? 'localhost');
        $host = explode(':', $host)[0];

        if ($host === 'localhost' || $host === '127.0.0.1') {
            $server = 'localhost';
            $username = 'root';
            $password = '';
            $database = 'db_kas_mahasiswa';
        } else {
            $server = 'sql212.infinityfree.com';
            $username = 'if0_43721320';
            $password = 'fPQO6B5vyK';
            $database = 'if0_43721320_db_kas_mahasiswa';
        }

        try {
            $this->db = new PDO(
                "mysql:host={$server};port=3306;dbname={$database};charset=utf8mb4",
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        } catch (PDOException $e) {
            error_log("Koneksi database gagal: " . $e->getMessage());
            die("Koneksi database gagal. Periksa pengaturan database.");
        }
    }

    public function getConnection()
    {
        return $this->db;
    }

    public function show($table)
    {
        return $this->db->query("SELECT * FROM `$table`")->fetchAll();
    }

    public function getWhere($table, $where)
    {
        $column = array_key_first($where);

        $stmt = $this->db->prepare(
            "SELECT * FROM `$table` WHERE `$column` = :value LIMIT 1"
        );

        $stmt->execute(['value' => $where[$column]]);

        return $stmt->fetch();
    }

    public function get($table, $where)
    {
        return $this->getWhere($table, $where);
    }

    public function countWhere($table, $where)
    {
        $column = array_key_first($where);

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM `$table` WHERE `$column` = :value"
        );

        $stmt->execute(['value' => $where[$column]]);

        return $stmt->fetchColumn();
    }

    public function del($table, $where)
    {
        $column = array_key_first($where);

        $stmt = $this->db->prepare(
            "DELETE FROM `$table` WHERE `$column` = :value"
        );

        return $stmt->execute(['value' => $where[$column]]);
    }

    public function insert($table, $data)
    {
        $columns = array_keys($data);

        $fields = implode(',', array_map(
            fn($value) => "`$value`",
            $columns
        ));

        $params = ':' . implode(',:', $columns);

        $stmt = $this->db->prepare(
            "INSERT INTO `$table` ($fields) VALUES ($params)"
        );

        return $stmt->execute($data);
    }

    public function save($table, $data, $where)
    {
        $column = array_key_first($where);
        $sets = [];

        foreach ($data as $key => $value) {
            $sets[] = "`$key` = :$key";
        }

        $sql = "UPDATE `$table` SET " . implode(',', $sets)
             . " WHERE `$column` = :where_value";

        $data['where_value'] = $where[$column];

        $stmt = $this->db->prepare($sql);

        return $stmt->execute($data);
    }

    public function sql($query, $params = [])
    {
        $stmt = $this->db->prepare($query);
        $stmt->execute($params);

        return $stmt;
    }
}
