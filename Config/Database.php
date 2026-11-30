<?php
class Database
{
    public $conn;

    public function getConnection()
    {
        $this->conn = null;
        $host = getenv('DB_HOST') ?: '';
        $port = getenv('DB_PORT') ?: '5432';
        $db   = getenv('DB_NAME') ?: 'postgres';
        $user = getenv('DB_USER') ?: '';
        $pass = getenv('DB_PASS') ?: '';

        try {
            $dsn = "pgsql:host={$host};port={$port};dbname={$db}";
            $this->conn = new PDO($dsn, $user, $pass);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (PDOException $exception) {
            error_log('[Database] Koneksi gagal: ' . $exception->getMessage());
            http_response_code(500);
            echo "Terjadi gangguan koneksi ke database.";
        }
        return $this->conn;
    }
}
?>