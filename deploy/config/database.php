<?php
// config/database.php — Conexión Railway MySQL

define('DB_HOST',    'mysql.railway.internal');
define('DB_NAME',    'railway');
define('DB_USER',    'root');
define('DB_PASS',    'xsmwAPcQfZUjTsXEgddVFOHKhQNQDhtc');
define('DB_CHARSET', 'utf8mb4');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $opciones = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opciones);
        } catch (PDOException $e) {
            error_log('Error de conexión: ' . $e->getMessage());
            die('No se pudo conectar a la base de datos.');
        }
    }
    return $pdo;
}
