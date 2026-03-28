<?php
// =====================================================
// Patrón Observer: EventEmitter
// Archivo: src/Core/EventEmitter.php
//
// Define una dependencia uno-a-muchos: cuando un objeto
// cambia de estado, todos sus dependientes son notificados.
// Usado para logging, métricas y auditoría de envíos.
// =====================================================

class EventEmitter {

    /** @var array<string, callable[]> Mapa evento → lista de callbacks */
    private array $listeners = [];

    /**
     * Suscribe un callback a un evento.
     *
     * @param string   $event    Nombre del evento (ej: 'sent', 'failed')
     * @param callable $callback Función que se ejecutará cuando se emita el evento
     */
    public function on(string $event, callable $callback): void {
        if (!isset($this->listeners[$event])) {
            $this->listeners[$event] = [];
        }
        $this->listeners[$event][] = $callback;
    }

    /**
     * Emite un evento notificando a todos los suscriptores.
     *
     * @param string $event Nombre del evento
     * @param array  $data  Datos del evento pasados al callback
     */
    public function emit(string $event, array $data = []): void {
        foreach ($this->listeners[$event] ?? [] as $callback) {
            $callback($data);
        }
    }

    /**
     * Elimina todos los listeners de un evento específico.
     *
     * @param string $event Nombre del evento a limpiar
     */
    public function off(string $event): void {
        unset($this->listeners[$event]);
    }
}
