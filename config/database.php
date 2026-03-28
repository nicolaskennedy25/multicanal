<?php
// =====================================================
// Configuración de Base de Datos con PDO
// Archivo: config/database.php
// SEGURIDAD: Usar variables de entorno en producción
// =====================================================

define('DB_HOST',    'localhost');
define('DB_NAME',    'multicanal_db');
define('DB_USER',    'root');
define('DB_PASS',    '');          // En producción: getenv('DB_PASSWORD')
define('DB_CHARSET', 'utf8mb4');

/**
 * Crea y retorna una conexión PDO (Singleton).
 * PDO con ERRMODE_EXCEPTION lanza excepciones en errores de BD.
 * EMULATE_PREPARES=false fuerza prepared statements reales → previene SQL Injection.
 *
 * @return PDO
 * @throws RuntimeException si la conexión falla
 */
function getDB(): PDO {
    static $pdo = null;   // Singleton: reutilizar la misma conexión

    if ($pdo !== null) return $pdo;

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,   // Previene SQL Injection
        PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4',
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Nunca mostrar el error real en producción
        error_log('DB Error: ' . $e->getMessage());
        throw new RuntimeException('Error de conexión a la base de datos.');
    }

    return $pdo;
}
