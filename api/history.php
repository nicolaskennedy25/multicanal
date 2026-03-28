<?php
// =====================================================
// Endpoint: GET /api/history.php
// Retorna el historial de notificaciones enviadas
// =====================================================

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit(json_encode(['error' => 'Método no permitido']));
}

try {
    $stmt = getDB()->query(
        'SELECT n.id, u.nombre, n.canal, n.asunto, n.estado,
                n.intentos, n.canal_fallback, n.error_msg,
                DATE_FORMAT(n.created_at, "%H:%i:%s") AS created_at
         FROM notificaciones n
         JOIN usuarios u ON u.id = n.usuario_id
         ORDER BY n.created_at DESC
         LIMIT 50'
    );
    echo json_encode($stmt->fetchAll());
} catch (\Exception $e) {
    error_log('history.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error consultando historial']);
}
