<?php
// =====================================================
// Canal SMS - Integración con Twilio API
// Archivo: src/Channels/SmsChannel.php
// Patrón Adapter: adapta la API externa al contrato
// =====================================================

require_once __DIR__ . '/NotificationChannel.php';

class SmsChannel extends NotificationChannel {

    private string $apiKey;
    private string $apiUrl;

    public function __construct() {
        parent::__construct();
        $this->apiKey = getenv('SMS_API_KEY') ?: 'DEMO_KEY';
        $this->apiUrl = 'https://api.twilio.com/2010-04-01/Accounts/{SID}/Messages';
    }

    protected function getChannelName(): string {
        return 'sms';
    }

    /**
     * Envía SMS vía API REST de Twilio.
     * Valida formato E.164 antes de enviar.
     * Limita mensaje a 160 caracteres (límite SMS estándar).
     *
     * @param array  $dest    Datos del destinatario (requiere 'telefono')
     * @param string $asunto  No usado en SMS (solo cuerpo)
     * @param string $mensaje Texto del SMS (se trunca a 160 chars)
     * @return bool
     * @throws InvalidArgumentException Si el teléfono es inválido
     * @throws RuntimeException Si la API retorna error
     */
    protected function doSend(array $dest, string $asunto, string $mensaje): bool {

        // Validar formato de teléfono E.164 (+521234567890)
        if (!preg_match('/^\+[1-9]\d{7,14}$/', $dest['telefono'] ?? '')) {
            throw new \InvalidArgumentException('Teléfono inválido o no registrado: ' . ($dest['telefono'] ?? 'vacío'));
        }

        // Truncar mensaje: SMS máx 160 caracteres
        $smsTexto = substr(strip_tags($mensaje), 0, 160);

        // Llamada a API vía cURL con timeout de resiliencia
        $ch = curl_init($this->apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST            => true,
            CURLOPT_POSTFIELDS      => http_build_query([
                'To'   => $dest['telefono'],
                'Body' => $smsTexto,
            ]),
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_TIMEOUT         => 10,              // Timeout: máx 10s
            CURLOPT_SSL_VERIFYPEER  => true,            // Verificar SSL
            CURLOPT_HTTPHEADER      => [
                'Authorization: Basic ' . base64_encode($this->apiKey),
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 201) {
            throw new \RuntimeException("SMS API retornó código HTTP $httpCode");
        }

        return true;
    }
}
