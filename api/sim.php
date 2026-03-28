<?php
// =====================================================
// Endpoint: POST /api/sim.php
// Simulador para pruebas: fuerza apertura/cierre de
// Circuit Breakers sin necesidad de fallos reales.
// SOLO para entornos de desarrollo/demostración.
// =====================================================

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['error' => 'Método no permitido']));
}

$body  = json_decode(file_get_contents('php://input'), true);
$accion = $body['accion'] ?? '';
$canal  = $body['canal']  ?? '';

$canalesValidos = ['email', 'sms', 'push'];

try {
    $db = getDB();

    if ($accion === 'fail' && in_array($canal, $canalesValidos)) {
        // Forzar estado OPEN en el canal indicado
        $stmt = $db->prepare(
            'UPDATE circuit_breakers
             SET estado = "OPEN", failure_count = 10, last_failure = NOW()
             WHERE canal = ?'
        );
        $stmt->execute([$canal]);
        echo json_encode(['ok' => true, 'mensaje' => "Circuit Breaker '{$canal}' forzado a OPEN"]);

    } elseif ($accion === 'reset') {
        // Restablecer todos los circuitos a CLOSED
        $db->exec(
            'UPDATE circuit_breakers
             SET estado = "CLOSED", failure_count = 0, last_failure = NULL'
        );
        echo json_encode(['ok' => true, 'mensaje' => 'Todos los circuitos restablecidos a CLOSED']);

    } else {
        http_response_code(422);
        echo json_encode(['error' => 'Acción inválida. Use: fail (con canal) o reset']);
    }

} catch (\Exception $e) {
    error_log('sim.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error interno']);
}
