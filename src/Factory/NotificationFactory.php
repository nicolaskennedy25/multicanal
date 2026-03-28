<?php
// =====================================================
// Patrón Factory Method: Fábrica de Canales
// Archivo: src/Factory/NotificationFactory.php
//
// Crea instancias de canales sin que el código
// cliente conozca la clase concreta. Principio
// SOLID de Inversión de Dependencias.
// =====================================================

require_once __DIR__ . '/../Channels/EmailChannel.php';
require_once __DIR__ . '/../Channels/SmsChannel.php';
require_once __DIR__ . '/../Channels/PushChannel.php';

class NotificationFactory {

    /**
     * Crea y retorna el canal de notificación apropiado.
     *
     * Patrón Factory: el caller solo conoce la interfaz
     * NotificationChannel, no la implementación concreta.
     *
     * @param string $type Tipo de canal: 'email' | 'sms' | 'push'
     * @return NotificationChannel Instancia del canal solicitado
     * @throws InvalidArgumentException Si el tipo no está registrado
     */
    public static function create(string $type): NotificationChannel {
        $channels = [
            'email' => EmailChannel::class,
            'sms'   => SmsChannel::class,
            'push'  => PushChannel::class,
        ];

        if (!array_key_exists($type, $channels)) {
            throw new \InvalidArgumentException(
                "Canal desconocido: '{$type}'. Canales disponibles: " . implode(', ', array_keys($channels))
            );
        }

        $className = $channels[$type];
        return new $className();
    }

    /**
     * Retorna la lista de canales disponibles.
     *
     * @return string[]
     */
    public static function getAvailableChannels(): array {
        return ['email', 'sms', 'push'];
    }
}
