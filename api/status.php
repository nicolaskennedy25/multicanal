<?php
// =====================================================
// Endpoint: GET /api/status.php
// Retorna el estado actual de todos los Circuit Breakers
// =====================================================

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-cache');

require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit(json_encode(['error' => 'Método no permitido']));
}

try {
    $stmt = getDB()->query(
        'SELECT canal, estado, failure_count, last_failure, updated_at
         FROM circuit_breakers ORDER BY canal ASC'
    );
    echo json_encode($stmt->fetchAll());
} catch (\Exception $e) {
    error_log('status.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error consultando estado']);
}
