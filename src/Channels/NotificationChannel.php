<?php
// =====================================================
// Interfaz Abstracta: Canal de Notificación
// Archivo: src/Channels/NotificationChannel.php
//
// Principio SOLID Abierto/Cerrado (Open/Closed):
// Todos los canales implementan el mismo contrato.
// El código de negocio no conoce el canal específico.
// =====================================================

require_once __DIR__ . '/../../src/Core/CircuitBreaker.php';
require_once __DIR__ . '/../../src/Core/RetryHandler.php';

abstract class NotificationChannel {

    protected CircuitBreaker $circuitBreaker;
    protected RetryHandler   $retryHandler;

    public function __construct() {
        // Cada canal tiene su propio Circuit Breaker en BD
        $this->circuitBreaker = new CircuitBreaker($this->getChannelName());
        $this->retryHandler   = new RetryHandler(maxRetries: 3, baseDelayMs: 500);
    }

    /**
     * Envía la notificación con protección de resiliencia.
     * Implementa: CircuitBreaker → Retry → doSend
     *
     * @param array  $destinatario Datos del usuario (email, telefono, push_token)
     * @param string $asunto       Asunto del mensaje
     * @param string $mensaje      Cuerpo del mensaje
     * @return bool true si el envío fue exitoso
     * @throws Exception Si falla después de todos los reintentos
     */
    public function send(array $destinatario, string $asunto, string $mensaje): bool {
        return $this->circuitBreaker->call(function () use ($destinatario, $asunto, $mensaje) {
            return $this->retryHandler->execute(function () use ($destinatario, $asunto, $mensaje) {
                return $this->doSend($destinatario, $asunto, $mensaje);
            });
        });
    }

    /**
     * Retorna el identificador único del canal.
     * Usado por CircuitBreaker para persistir estado en BD.
     */
    abstract protected function getChannelName(): string;

    /**
     * Implementación específica del envío.
     * Debe lanzar Exception en caso de fallo para que
     * RetryHandler y CircuitBreaker puedan actuar.
     *
     * @param array  $destinatario Datos del usuario
     * @param string $asunto       Asunto
     * @param string $mensaje      Cuerpo
     * @return bool true si fue exitoso
     */
    abstract protected function doSend(array $destinatario, string $asunto, string $mensaje): bool;
}
