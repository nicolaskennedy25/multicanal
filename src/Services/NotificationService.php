<?php
// =====================================================
// NotificationService - Orquestador del Sistema
// Archivo: src/Services/NotificationService.php
//
// Implementa: Factory + Observer (EventEmitter) + Fallback
// Coordina el envío por múltiples canales con fallback
// automático al siguiente canal si el principal falla.
// =====================================================

require_once __DIR__ . '/../Factory/NotificationFactory.php';
require_once __DIR__ . '/../Core/EventEmitter.php';
require_once __DIR__ . '/../../config/database.php';

class NotificationService {

    private EventEmitter $emitter;

    public function __construct() {
        $this->emitter = new EventEmitter();
    }

    /**
     * Suscribe un callback a eventos del sistema (Patrón Observer).
     *
     * Eventos disponibles:
     *   'sent'   → ['usuario', 'canal', 'fallback']
     *   'failed' → ['canal', 'error']
     *
     * @param string   $event    Nombre del evento
     * @param callable $callback Función suscriptora
     */
    public function on(string $event, callable $callback): void {
        $this->emitter->on($event, $callback);
    }

    /**
     * Envía notificación por múltiples canales con Fallback automático.
     *
     * Flujo:
     * 1. Obtener datos del destinatario desde BD
     * 2. Intentar canal 1 → si falla, intentar canal 2 → canal 3…
     * 3. Registrar resultado en BD para auditoría
     * 4. Emitir evento Observer con el resultado
     *
     * @param int    $usuarioId ID del destinatario en BD
     * @param string $asunto    Asunto del mensaje
     * @param string $mensaje   Cuerpo del mensaje
     * @param array  $canales   Canales en orden de prioridad, ej: ['email','sms','push']
     * @return array Resultado: ['ok', 'canal_usado', 'fallback', 'intentos']
     */
    public function send(int $usuarioId, string $asunto, string $mensaje, array $canales): array {

        // 1. Obtener datos del destinatario
        $dest = $this->getUsuario($usuarioId);
        if (!$dest) {
            return ['ok' => false, 'error' => 'Usuario no encontrado'];
        }

        $resultado = [
            'ok'          => false,
            'canal_usado' => null,
            'fallback'    => false,
            'intentos'    => [],
        ];

        // 2. Intentar cada canal en orden (Patrón Fallback)
        foreach ($canales as $index => $tipoCanalPref) {
            try {
                $canal = NotificationFactory::create($tipoCanalPref);
                $canal->send($dest, $asunto, $mensaje);

                // ¡Éxito!
                $esFallback = $index > 0;
                $canalOriginal = $esFallback ? $canales[0] : null;

                $this->registrar(
                    $usuarioId, $tipoCanalPref, $asunto, $mensaje,
                    'enviado', null, $canalOriginal
                );

                $this->emitter->emit('sent', [
                    'usuario'  => $dest['nombre'],
                    'canal'    => $tipoCanalPref,
                    'fallback' => $esFallback,
                ]);

                $resultado['ok']          = true;
                $resultado['canal_usado'] = $tipoCanalPref;
                $resultado['fallback']    = $esFallback;

                return $resultado;

            } catch (\Exception $e) {
                // Registrar fallo y pasar al siguiente canal
                $resultado['intentos'][$tipoCanalPref] = $e->getMessage();

                $this->registrar(
                    $usuarioId, $tipoCanalPref, $asunto, $mensaje,
                    'fallido', $e->getMessage(), null
                );

                $this->emitter->emit('failed', [
                    'canal' => $tipoCanalPref,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Todos los canales fallaron
        return $resultado;
    }

    /**
     * Obtiene los datos del usuario desde BD (query segura con PDO).
     *
     * @param int $id ID del usuario
     * @return array|null Datos del usuario o null si no existe
     */
    private function getUsuario(int $id): ?array {
        $stmt = getDB()->prepare(
            'SELECT id, nombre, email, telefono, push_token
             FROM usuarios WHERE id = ? AND activo = 1'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Registra el resultado del envío en la tabla notificaciones.
     *
     * @param int         $uid         ID del usuario
     * @param string      $canal       Canal usado
     * @param string      $asunto      Asunto del mensaje
     * @param string      $msg         Cuerpo del mensaje
     * @param string      $estado      Estado: 'enviado'|'fallido'
     * @param string|null $error       Mensaje de error (si falló)
     * @param string|null $fallbackDe  Canal original que falló (si es fallback)
     */
    private function registrar(
        int $uid, string $canal, string $asunto, string $msg,
        string $estado, ?string $error, ?string $fallbackDe
    ): void {
        $stmt = getDB()->prepare(
            'INSERT INTO notificaciones
             (usuario_id, canal, asunto, mensaje, estado, error_msg, canal_fallback, sent_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$uid, $canal, $asunto, $msg, $estado, $error, $fallbackDe]);
    }
}
