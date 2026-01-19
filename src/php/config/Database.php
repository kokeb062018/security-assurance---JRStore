<?php
require_once __DIR__ . '/EnvLoader.php';

class Database
{
    private $host; // Where the database server is located
    private $db; // The name of the database
    private $user; // The database username
    private $pass; // The database password
    private $conn; // The database connection

    public function __construct()
    {
        $this->host = EnvLoader::get('DB_HOST');
        $this->db = EnvLoader::get('DB_NAME');
        $this->user = EnvLoader::get('DB_USER');
        $this->pass = EnvLoader::get('DB_PASS');
    }

    public function getConnection(): mysqli
    {
        if ($this->conn === null) {
            $this->conn = new mysqli(
                $this->host,
                $this->user,
                $this->pass,
                $this->db
            );

            if ($this->conn->connect_error) {
                die("Connection failed: " . $this->conn->connect_error);
            }
            $this->conn->set_charset("utf8mb4");
        }
        return $this->conn;
    }
}