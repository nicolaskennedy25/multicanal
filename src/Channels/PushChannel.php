<?php
// =====================================================
// Canal Push - Firebase Cloud Messaging (FCM)
// Archivo: src/Channels/PushChannel.php
// Protocolo HTTP v1 con autenticación por Server Key
// =====================================================

require_once __DIR__ . '/NotificationChannel.php';

class PushChannel extends NotificationChannel {

    private string $fcmServerKey;

    public function __construct() {
        parent::__construct();
        $this->fcmServerKey = getenv('FCM_SERVER_KEY') ?: 'DEMO_FCM_KEY';
    }

    protected function getChannelName(): string {
        return 'push';
    }

    /**
     * Envía notificación Push vía Firebase Cloud Messaging.
     * Requiere push_token registrado para el usuario.
     *
     * @param array  $dest    Datos del destinatario (requiere 'push_token')
     * @param string $asunto  Título de la notificación (máx 50 chars)
     * @param string $mensaje Cuerpo de la notificación (máx 200 chars)
     * @return bool
     * @throws InvalidArgumentException Si no hay push_token registrado
     * @throws RuntimeException Si FCM retorna error
     */
    protected function doSend(array $dest, string $asunto, string $mensaje): bool {

        if (empty($dest['push_token'])) {
            throw new \InvalidArgumentException('Push token no registrado para el usuario.');
        }

        // Payload FCM estándar
        $payload = json_encode([
            'to'           => $dest['push_token'],
            'notification' => [
                'title' => substr($asunto, 0, 50),
                'body'  => substr(strip_tags($mensaje), 0, 200),
                'sound' => 'default',
            ],
            'data'         => [
                'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                'timestamp'    => time(),
            ],
        ]);

        $ch = curl_init('https://fcm.googleapis.com/fcm/send');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => [
                'Authorization: key=' . $this->fcmServerKey,
                'Content-Type: application/json',
            ],
        ]);

        $response = json_decode(curl_exec($ch), true);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || ($response['failure'] ?? 1) > 0) {
            $error = $response['results'][0]['error'] ?? 'Error desconocido';
            throw new \RuntimeException("FCM falló: $error");
        }

        return true;
    }
}
