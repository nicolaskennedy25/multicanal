<?php
// =====================================================
// Patrón Retry con Backoff Exponencial
// Archivo: src/Core/RetryHandler.php
//
// Reintenta operaciones fallidas con esperas que
// aumentan exponencialmente: 1s → 2s → 4s → 8s…
// Evita sobrecargar el servicio externo.
// =====================================================

class RetryHandler {

    private int $maxRetries;
    private int $baseDelayMs;   // Delay base en milisegundos

    /**
     * @param int $maxRetries  Número máximo de reintentos (sin contar el intento inicial)
     * @param int $baseDelayMs Delay base en ms; se duplica con cada intento (backoff exponencial)
     */
    public function __construct(int $maxRetries = 3, int $baseDelayMs = 1000) {
        $this->maxRetries  = $maxRetries;
        $this->baseDelayMs = $baseDelayMs;
    }

    /**
     * Ejecuta $operation con reintentos automáticos y backoff exponencial.
     *
     * Diagrama de intentos (maxRetries=3, baseDelay=500ms):
     *   Intento 0 → falla → espera 500ms
     *   Intento 1 → falla → espera 1000ms
     *   Intento 2 → falla → espera 2000ms
     *   Intento 3 → falla → lanza excepción
     *
     * @param callable $operation Operación a reintentar
     * @return mixed Resultado de la operación si tiene éxito
     * @throws RuntimeException Si se agotan todos los intentos
     */
    public function execute(callable $operation): mixed {
        $lastException = null;

        for ($attempt = 0; $attempt <= $this->maxRetries; $attempt++) {
            try {
                return $operation();   // Intentar la operación
            } catch (\Exception $e) {
                $lastException = $e;

                if ($attempt < $this->maxRetries) {
                    // Backoff exponencial: baseDelay * 2^intento
                    $waitMs = $this->baseDelayMs * (int) pow(2, $attempt);
                    error_log("[RetryHandler] Intento {$attempt} fallido para operación. Esperando {$waitMs}ms. Error: " . $e->getMessage());
                    usleep($waitMs * 1000);   // usleep trabaja en microsegundos
                }
            }
        }

        // Todos los intentos agotados
        throw new \RuntimeException(
            "Operación falló después de {$this->maxRetries} reintentos: " . $lastException->getMessage(),
            0,
            $lastException
        );
    }
}
