<?php
// =====================================================
// Endpoint: POST /api/send.php
// Archivo: api/send.php
//
// Seguridad: Sanitización de inputs + headers HTTP
// Recibe JSON: { usuario_id, asunto, mensaje, canales[] }
// =====================================================

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

// Solo permitir POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['error' => 'Método no permitido. Use POST.']));
}

// Cargar todas las dependencias
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/Core/CircuitBreaker.php';
require_once __DIR__ . '/../src/Core/RetryHandler.php';
require_once __DIR__ . '/../src/Core/EventEmitter.php';
require_once __DIR__ . '/../src/Channels/NotificationChannel.php';
require_once __DIR__ . '/../src/Channels/EmailChannel.php';
require_once __DIR__ . '/../src/Channels/SmsChannel.php';
require_once __DIR__ . '/../src/Channels/PushChannel.php';
require_once __DIR__ . '/../src/Factory/NotificationFactory.php';
require_once __DIR__ . '/../src/Services/NotificationService.php';

// Leer y validar JSON del body
$body = json_decode(file_get_contents('php://input'), true);
if (!$body) {
    http_response_code(400);
    exit(json_encode(['error' => 'JSON inválido o body vacío.']));
}

// ── Sanitizar y validar entradas ─────────────────────
// SEGURIDAD: filter_var y htmlspecialchars previenen XSS e inyección

$usuarioId = filter_var($body['usuario_id'] ?? 0, FILTER_VALIDATE_INT);
$asunto    = htmlspecialchars(trim($body['asunto']  ?? ''), ENT_QUOTES, 'UTF-8');
$mensaje   = htmlspecialchars(trim($body['mensaje'] ?? ''), ENT_QUOTES, 'UTF-8');

// Solo permitir canales válidos (whitelist)
$canalesPermitidos = ['email', 'sms', 'push'];
$canales = array_values(
    array_intersect($body['canales'] ?? ['email'], $canalesPermitidos)
);

// Validar campos requeridos
if (!$usuarioId || empty($asunto) || empty($mensaje) || empty($canales)) {
    http_response_code(422);
    exit(json_encode(['error' => 'Campos requeridos faltantes o inválidos. Necesarios: usuario_id, asunto, mensaje, canales.']));
}

// ── Ejecutar el servicio con Observer para logging ───
$service = new NotificationService();

// Suscribir Observer para logging automático
$service->on('sent', function (array $d): void {
    $fallbackInfo = $d['fallback'] ? ' [FALLBACK]' : '';
    error_log("[MULTICANAL] ENVIADO via {$d['canal']}{$fallbackInfo} a {$d['usuario']}");
});

$service->on('failed', function (array $d): void {
    error_log("[MULTICANAL] FALLO en {$d['canal']}: {$d['error']}");
});

// ── Enviar y responder ───────────────────────────────
try {
    $resultado = $service->send($usuarioId, $asunto, $mensaje, $canales);
    $code      = $resultado['ok'] ? 200 : 503;
    http_response_code($code);
    echo json_encode($resultado);

} catch (\Exception $e) {
    error_log('[MULTICANAL] Error crítico: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Error interno del servidor.']);
}
