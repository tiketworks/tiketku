<?php
/**
 * Email to the student when an order becomes Confirmed (US-14).
 * Sends through Gmail SMTP (PHPMailer) when helpers/mail_config.php exists, else PHP mail().
 * Sending is best effort: if the server has no mail setup, the failure is
 * logged and the order flow carries on (the order is already confirmed in the database).
 * Optional environment variable MAIL_FROM sets the sender address.
 */
class Mailer {
    /** Removes line breaks so a value can never inject extra mail headers. */
    public static function clean($text): string {
        return trim(preg_replace('/[\r\n]+/', ' ', (string) $text));
    }

    /** Builds subject and plain-text body. Pure function, easy to test. */
    public static function buildConfirmation(array $o): array {
        $name  = self::clean($o['user_name'] ?? '');
        $event = self::clean($o['event_name'] ?? '');
        $lines = [
            "Hi $name,",
            '',
            'Your payment has been confirmed. Your ticket is ready!',
            '',
            "Event    : $event",
            'Date     : ' . (!empty($o['event_date']) ? date('d M Y, H:i', strtotime($o['event_date'])) . ' WIB' : '-'),
            'Venue    : ' . self::clean($o['venue'] ?? '-'),
            'Category : ' . self::clean($o['category_name'] ?? '-'),
            'Tickets  : ' . (int) ($o['qty'] ?? 1),
            'Code     : ' . self::clean($o['ticket_code'] ?? ''),
            '',
            'Show the QR code in "My Ticket" at the entrance.',
            '',
            'tiket.ku',
        ];
        return [
            'subject' => 'Your ticket for ' . $event . ' is confirmed',
            'body'    => implode("\r\n", $lines),
        ];
    }

    public static $lastError = '';

    /**
     * Reads the sender account: helpers/mail_config.php (not in git) or the environment
     * variables MAIL_USER and MAIL_PASS. Returns null when nothing is set up.
     */
    private static function config(): ?array {
        $file = __DIR__ . '/mail_config.php';
        if (is_file($file)) {
            $c = require $file;
            if (is_array($c) && !empty($c['user']) && !empty($c['pass'])) {
                return $c;
            }
        }
        if (getenv('MAIL_USER') && getenv('MAIL_PASS')) {
            return ['user' => getenv('MAIL_USER'), 'pass' => getenv('MAIL_PASS')];
        }
        return null;
    }

    /**
     * Sends the message. With a mail account set up it goes through Gmail SMTP (PHPMailer),
     * otherwise through PHP mail(). Returns true on success. Never throws.
     */
    public static function send(string $to, string $subject, string $body): bool {
        $to = self::clean($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $config = self::config();
        if ($config === null) {
            $from = self::clean(getenv('MAIL_FROM') ?: 'no-reply@tiketku.local');
            $headers = "From: tiket.ku <$from>\r\n"
                     . "MIME-Version: 1.0\r\n"
                     . "Content-Type: text/plain; charset=UTF-8\r\n";
            $encodedSubject = '=?UTF-8?B?' . base64_encode(self::clean($subject)) . '?=';
            try {
                return (bool) @mail($to, $encodedSubject, $body, $headers);
            } catch (Throwable $e) {
                self::$lastError = $e->getMessage();
                return false;
            }
        }
        try {
            require_once __DIR__ . '/PHPMailer/Exception.php';
            require_once __DIR__ . '/PHPMailer/PHPMailer.php';
            require_once __DIR__ . '/PHPMailer/SMTP.php';

            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = $config['user'];
            $mail->Password   = $config['pass'];
            $mail->SMTPSecure = 'tls';
            $mail->Port       = 587;
            $mail->Timeout    = 15;
            $mail->CharSet    = 'UTF-8';
            $mail->setFrom($config['user'], 'tiket.ku');
            $mail->addAddress($to);
            $mail->Subject = self::clean($subject);
            $mail->Body    = $body;
            return $mail->send();
        } catch (Throwable $e) {
            self::$lastError = $e->getMessage();
            error_log('Mailer: ' . $e->getMessage());
            return false;
        }
    }

    /** Looks up the order and mails its owner. Call it after the confirmation was committed. */
    public static function sendTicketConfirmed(PDO $db, $ticketId): bool {
        try {
            $stmt = $db->prepare(
                "SELECT t.ticket_code, t.qty, u.name AS user_name, u.email,
                        e.name AS event_name, e.event_date, e.venue, c.name AS category_name
                 FROM tickets t
                 JOIN users u ON t.user_id = u.id
                 JOIN events e ON t.event_id = e.id
                 LEFT JOIN ticket_categories c ON t.category_id = c.id
                 WHERE t.id = :id AND t.status = 'confirmed'");
            $stmt->bindValue(':id', (int) $ticketId, PDO::PARAM_INT);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return false;
            }
            $msg = self::buildConfirmation($row);
            $ok  = self::send($row['email'], $msg['subject'], $msg['body']);
            if (!$ok) {
                error_log('Mailer: confirmation email for ticket ' . $row['ticket_code'] . ' was not sent');
            }
            return $ok;
        } catch (Throwable $e) {
            error_log('Mailer: ' . $e->getMessage());
            return false;
        }
    }
}
