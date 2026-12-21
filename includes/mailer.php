<?php
/**
 * Lightweight SMTP mailer (no composer / PHPMailer required).
 * Works on Hostinger shared hosting + XAMPP (Gmail SMTP with app password).
 */
if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

class SmtpMailer
{
    private array $cfg;
    private $socket = null;
    public array $log = [];

    public function __construct(array $config)
    {
        $this->cfg = $config;
    }

    public static function fromSettings(): self
    {
        return new self([
            'host'      => (string)setting('smtp_host', ''),
            'port'      => (int)setting('smtp_port', '587'),
            'secure'    => (string)setting('smtp_secure', 'tls'),
            'username'  => (string)setting('smtp_username', ''),
            'password'  => (string)setting('smtp_password', ''),
            'from'      => (string)setting('smtp_from', 'no-reply@localhost'),
            'from_name' => (string)setting('smtp_from_name', 'RP Master CRM'),
            'enabled'   => (string)setting('smtp_enabled', '0') === '1',
        ]);
    }

    public function send(string $to, string $subject, string $htmlBody, ?string $replyTo = null): bool
    {
        if (!$this->cfg['enabled'] || $this->cfg['host'] === '') {
            $this->log[] = 'SMTP disabled or host empty';
            return false;
        }

        try {
            $this->connect();
            $this->ehlo();
            if (strtolower($this->cfg['secure']) === 'tls') {
                $this->cmd('STARTTLS', 220);
                if (!stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('TLS handshake failed');
                }
                $this->ehlo();
            }
            if ($this->cfg['username'] !== '') {
                $this->cmd('AUTH LOGIN', 334);
                $this->cmd(base64_encode($this->cfg['username']), 334);
                $this->cmd(base64_encode($this->cfg['password']), 235);
            }
            $fromEmail = $this->cfg['from'] ?: ('no-reply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $this->cmd('MAIL FROM:<' . $fromEmail . '>', 250);
            $this->cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $this->cmd('DATA', 354);

            $fromName = $this->cfg['from_name'] ?: 'RP Master CRM';
            $boundary = 'b_' . bin2hex(random_bytes(12));
            $headers = [
                'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromEmail . '>',
                'To: <' . $to . '>',
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
                'Date: ' . date('r'),
                'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '>',
                'X-Mailer: RP-Master-CRM',
            ];
            if ($replyTo) $headers[] = 'Reply-To: <' . $replyTo . '>';

            $data = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody), 76, "\r\n") . "\r\n.";
            $this->socketWrite($data . "\r\n");
            $this->readResponse([250]);
            $this->cmd('QUIT', [221, 250]);
            $this->close();
            $this->log[] = 'Mail sent to ' . $to;
            return true;
        } catch (Throwable $e) {
            $this->log[] = 'SMTP error: ' . $e->getMessage();
            $this->close();
            return false;
        }
    }

    private function connect(): void
    {
        $host = $this->cfg['host'];
        $port = (int)$this->cfg['port'];
        $secure = strtolower($this->cfg['secure']);
        $target = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;

        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);
        $errno = 0; $errstr = '';
        $socket = @stream_socket_client($target, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            throw new RuntimeException("Connect failed ({$errno}): {$errstr}");
        }
        $this->socket = $socket;
        stream_set_timeout($this->socket, 15);
        $this->readResponse([220]);
    }

    private function ehlo(): void
    {
        $hostname = gethostname() ?: 'localhost';
        $this->socketWrite("EHLO {$hostname}\r\n");
        $this->readResponse([250]);
    }

    private function cmd(string $command, $expect): void
    {
        $this->socketWrite($command . "\r\n");
        $this->readResponse($expect);
    }

    private function readResponse($expect): string
    {
        $expect = (array)$expect;
        $data = '';
        $lines = [];
        while (($line = fgets($this->socket, 515)) !== false) {
            $data .= $line;
            $lines[] = rtrim($line, "\r\n");
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        if ($data === '') throw new RuntimeException('No response from SMTP server');
        $code = (int)substr(trim($lines[0] ?? '0'), 0, 3);
        if (!in_array($code, $expect, true)) {
            throw new RuntimeException('SMTP unexpected response: ' . ($lines[count($lines) - 1] ?? ''));
        }
        return $data;
    }

    private function socketWrite(string $data): void
    {
        if (!@fwrite($this->socket, $data)) {
            throw new RuntimeException('Failed to write to SMTP socket');
        }
    }

    private function close(): void
    {
        if (is_resource($this->socket)) {
            @fclose($this->socket);
        }
        $this->socket = null;
    }
}

function mailer(): SmtpMailer
{
    return SmtpMailer::fromSettings();
}

/** Simple mail — SMTP fail ho to PHP mail() try karta hai. */
function send_mail(string $to, string $subject, string $htmlBody): bool
{
    $sender = mailer();
    if ($sender->send($to, $subject, $htmlBody)) {
        return true;
    }
    if (!function_exists('mail')) return false;
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=UTF-8',
        'From: ' . (setting('smtp_from_name', 'RP Master CRM')) . ' <' . (setting('smtp_from', 'no-reply@localhost')) . '>',
    ];
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $htmlBody, implode("\r\n", $headers));
}

function otp_email_template(string $name, string $otp, int $minutes): string
{
    $app = e(setting('app_name', 'RP Master CRM'));
    $safeName = e($name);
    return '<!DOCTYPE html><html><body style="margin:0;background:#eef2f7;font-family:Segoe UI,Arial,sans-serif;padding:30px 12px;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #e2e8f0;">
      <div style="background:linear-gradient(135deg,#4f46e5,#7c3aed 55%,#0ea5e9);padding:28px 30px;color:#fff;">
        <div style="font-size:12px;letter-spacing:2px;text-transform:uppercase;opacity:.85;">' . $app . '</div>
        <div style="font-size:22px;font-weight:700;margin-top:6px;">Login verification code</div>
      </div>
      <div style="padding:30px;">
        <p style="margin:0 0 12px;color:#0f172a;font-size:15px;">Hi <b>' . $safeName . '</b>,</p>
        <p style="margin:0 0 22px;color:#475569;font-size:14px;line-height:1.6;">Aapke account me login karne ke liye ye OTP use karein. Ye code <b>' . $minutes . ' minutes</b> tak valid hai.</p>
        <div style="background:#f1f5ff;border:1px dashed #c7d2fe;border-radius:14px;padding:18px;text-align:center;">
          <div style="font-size:34px;letter-spacing:10px;font-weight:800;color:#4f46e5;font-family:Consolas,monospace;">' . e($otp) . '</div>
        </div>
        <p style="margin:22px 0 0;color:#94a3b8;font-size:12px;line-height:1.6;">Agar aapne login request nahi ki, to is mail ko ignore karein aur apna password turant badlein.</p>
      </div>
      <div style="padding:16px 30px;background:#f8fafc;border-top:1px solid #eef2f7;color:#94a3b8;font-size:11px;">
        ' . $app . ' &middot; Automated security email &middot; Please do not reply
      </div>
    </div></body></html>';
}
