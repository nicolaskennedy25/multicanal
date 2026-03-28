<?php
// =====================================================
// Canal Email
// Archivo: src/Channels/EmailChannel.php
// En producción integrar: SendGrid, Mailgun, AWS SES
// =====================================================

require_once __DIR__ . '/NotificationChannel.php';

class EmailChannel extends NotificationChannel {

    protected function getChannelName(): string {
        return 'email';
    }

    /**
     * Envía email con headers de seguridad.
     * Valida y sanitiza el email antes de intentar envío
     * para prevenir header injection.
     *
     * @param array  $dest    Datos del destinatario (requiere 'email')
     * @param string $asunto  Asunto del mensaje
     * @param string $mensaje Cuerpo del mensaje
     * @return bool
     * @throws InvalidArgumentException Si el email es inválido
     * @throws RuntimeException Si el envío falla
     */
    protected function doSend(array $dest, string $asunto, string $mensaje): bool {

        // Validar formato email (prevenir header injection)
        if (!filter_var($dest['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Email inválido: ' . ($dest['email'] ?? 'vacío'));
        }

        // Sanitizar entradas para prevenir header injection
        $emailLimpio  = filter_var($dest['email'], FILTER_SANITIZE_EMAIL);
        $asuntoLimpio = substr(preg_replace('/[\r\n]/', '', $asunto), 0, 255);

        // Headers de seguridad
        $headers = implode("\r\n", [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: Sistema Multicanal <noreply@miapp.com>',
            'X-Mailer: PHP/' . PHP_VERSION,
        ]);

        // Contenido HTML escapado (prevenir XSS en emails)
        $cuerpo = '<html><body>'
            . '<h2>' . htmlspecialchars($asuntoLimpio, ENT_QUOTES, 'UTF-8') . '</h2>'
            . '<p>'  . nl2br(htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8')) . '</p>'
            . '</body></html>';

        // Intentar envío vía mail() nativo
        // En producción reemplazar con PHPMailer / SendGrid SDK
        $resultado = mail($emailLimpio, $asuntoLimpio, $cuerpo, $headers);

        if (!$resultado) {
            throw new \RuntimeException('Fallo al enviar email a ' . $emailLimpio);
        }

        return true;
    }
}
