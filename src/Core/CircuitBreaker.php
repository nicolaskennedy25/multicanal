<?php
// =====================================================
// Patrón de Resiliencia: Circuit Breaker
// Archivo: src/Core/CircuitBreaker.php
//
// Persiste estado en MySQL para sobrevivir reinicios.
// Estados:
//   CLOSED   → operando normalmente, las llamadas pasan
//   OPEN     → demasiados fallos, rechaza llamadas
//   HALF_OPEN→ período de prueba, permite llamadas de test
// =====================================================

require_once __DIR__ . '/../../config/database.php';

class CircuitBreaker {

    private string $canal;
    private int    $threshold;       // Nº de fallos para abrir el circuito
    private int    $timeout;         // Segundos hasta intentar recuperación
    private array  $state;           // Cache local del estado

    /**
     * @param string $canal     Nombre del canal (email|sms|push)
     * @param int    $threshold Fallos antes de abrir el circuito
     * @param int    $timeout   Segundos en estado OPEN antes de HALF_OPEN
     */
    public function __construct(string $canal, int $threshold = 5, int $timeout = 60) {
        $this->canal     = $canal;
        $this->threshold = $threshold;
        $this->timeout   = $timeout;
        $this->state     = $this->loadState();
    }

    /**
     * Ejecuta $call protegida por el cortacircuitos.
     *
     * @param callable $call Operación a proteger
     * @return mixed Resultado de $call si tiene éxito
     * @throws RuntimeException Si el circuito está OPEN
     * @throws Exception Propaga la excepción de $call para que RetryHandler la maneje
     */
    public function call(callable $call): mixed {

        $estado = $this->state['estado'];

        // Si está OPEN verificar si ya expiró el timeout
        if ($estado === 'OPEN') {
            $elapsed = time() - strtotime($this->state['last_failure'] ?? 'now');
            if ($elapsed < $this->timeout) {
                $resta = $this->timeout - $elapsed;
                throw new \RuntimeException(
                    "Canal {$this->canal} no disponible (Circuit OPEN). Reintente en {$resta}s."
                );
            }
            // Timeout expirado → permitir llamada de prueba
            $this->updateState('HALF_OPEN', $this->state['failure_count']);
        }

        try {
            $result = $call();           // Ejecutar la operación protegida
            $this->onSuccess();
            return $result;
        } catch (\Exception $e) {
            $this->onFailure();
            throw $e;                    // Propagar para que RetryHandler actúe
        }
    }

    /** Carga el estado del circuito desde MySQL */
    private function loadState(): array {
        $stmt = getDB()->prepare(
            'SELECT estado, failure_count, last_failure
             FROM circuit_breakers WHERE canal = ?'
        );
        $stmt->execute([$this->canal]);
        return $stmt->fetch() ?: ['estado' => 'CLOSED', 'failure_count' => 0, 'last_failure' => null];
    }

    /** Registra éxito: cierra el circuito y resetea contador */
    private function onSuccess(): void {
        $this->updateState('CLOSED', 0);
    }

    /** Registra fallo: incrementa contador y abre el circuito si supera umbral */
    private function onFailure(): void {
        $newCount = $this->state['failure_count'] + 1;
        $newState = ($newCount >= $this->threshold) ? 'OPEN' : $this->state['estado'];
        $this->updateState($newState, $newCount);
    }

    /** Persiste el nuevo estado en MySQL y actualiza cache local */
    private function updateState(string $estado, int $count): void {
        $stmt = getDB()->prepare(
            'UPDATE circuit_breakers
             SET estado = ?, failure_count = ?, last_failure = NOW()
             WHERE canal = ?'
        );
        $stmt->execute([$estado, $count, $this->canal]);

        $this->state['estado']        = $estado;
        $this->state['failure_count'] = $count;
    }

    /** Retorna el estado actual (para el endpoint status.php) */
    public function getState(): array {
        return $this->loadState();
    }
}
