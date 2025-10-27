<?php
class Database {
    private static $instance = null;
    private $pdo;
    
    private function __construct() {
        try {
            $this->pdo = new PDO(
                "mysql:host=" . SecurityConfig::DB_HOST . ";dbname=" . SecurityConfig::DB_NAME . ";charset=utf8mb4",
                SecurityConfig::DB_USER,
                SecurityConfig::DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
                ]
            );
        } catch (PDOException $e) {
            // More detailed error message for debugging
            $error_msg = "Database connection failed: " . $e->getMessage() . 
                        " | Host: " . SecurityConfig::DB_HOST . 
                        " | DB: " . SecurityConfig::DB_HOST .
                        " | User: " . SecurityConfig::DB_USER;
            error_log($error_msg);
            
            // Check if it's a connection error and provide helpful message
            if ($e->getCode() == 1045) {
                throw new Exception("Database access denied. Please check your database credentials in config.php");
            } elseif ($e->getCode() == 1049) {
                throw new Exception("Database not found. Please create the database first using the provided SQL file.");
            } else {
                throw new Exception("Database connection failed. Please check your database configuration.");
            }
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance->pdo;
    }
    
    // Secure query execution with prepared statements
    public static function executeQuery($sql, $params = []) {
        try {
            $pdo = self::getInstance();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            error_log("Database query error: " . $e->getMessage() . " | SQL: " . $sql);
            throw new Exception("Database error occurred: " . $e->getMessage());
        }
    }
    
    // Test database connection
    public static function testConnection() {
        try {
            $pdo = self::getInstance();
            $pdo->query("SELECT 1");
            return true;
        } catch (Exception $e) {
            return false;
        }
    }
}
?>