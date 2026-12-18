<?php
declare(strict_types=1);

/** Actual SMTP delivery. Tokens are sent only to the account mailbox; never to API clients. */
final class AuthMailService
{
    /** Allow a deliberately configured loopback mail catcher for local testing only. */
    private static function transport(array $c): ?string
    {
        $host = (string) ($c['host'] ?? '');
        $port = filter_var($c['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $security = $c['security'] ?? '';
        if (!$port || !preg_match('/^[A-Za-z0-9.-]+$/D', $host)) {
            return null;
        }
        if ($security === 'local' && in_array($host, ['localhost', '127.0.0.1'], true)
            && empty($c['username']) && empty($c['password'])) {
            return 'smtp://' . $host . ':' . $port;
        }
        if (!in_array($security, ['starttls', 'tls'], true) || empty($c['username']) || empty($c['password'])) {
            return null;
        }
        return ($security === 'tls' ? 'smtps://' : 'smtp://') . $host . ':' . $port;
    }

    /** Use configured base URL, not the request Host header. Fragments keep tokens out of URL logs. */
    public static function link(string $type, string $token, ?string $base = null): string
    {
        $base = rtrim($base ?? (string) cfg('mail.base_url', ''), '/');
        $parts = parse_url($base);
        if (!$parts || !isset($parts['scheme'], $parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f]/', $base)
            || !($parts['scheme'] === 'https' ||
                ($parts['scheme'] === 'http' && in_array($parts['host'], ['localhost', '127.0.0.1'], true)))) {
            throw new InvalidArgumentException('Set a valid public HTTPS base URL (HTTP only on localhost).');
        }
        if (!in_array($type, ['verify', 'reset'], true) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new InvalidArgumentException('Invalid email token.');
        }
        return $base . '/html/' . $type . '.html#token=' . rawurlencode($token);
    }

    public function configured(): bool
    {
        $c = (array) cfg('mail', []);
        if (!function_exists('curl_init') || !filter_var($c['from'] ?? '', FILTER_VALIDATE_EMAIL)
            || self::transport($c) === null) {
            return false;
        }
        try {
            self::link('verify', str_repeat('a', 64));
            return true;
        } catch (InvalidArgumentException $e) {
            return false;
        }
    }

    /** Returns true when the configured SMTP server accepts the message, not a proof of inbox delivery. */
    public function send(string $email, string $type, string $token): bool
    {
        if (!$this->configured() || !valid_email($email)) {
            return false;
        }
        $c = (array) cfg('mail');
        $url = self::transport($c);
        $from = (string) $c['from'];
        $subject = $type === 'verify' ? 'Verify your MIU Performance Predictor account' : 'Reset your MIU Performance Predictor password';
        $message = ($type === 'verify' ? 'Confirm your university email within 24 hours:' : 'Reset your password within 30 minutes:')
            . "\r\n\r\n" . self::link($type, $token)
            . "\r\n\r\nIf you did not request this, ignore this message. Do not share this link.\r\n";
        $mime = 'From: MIU Performance Predictor <' . $from . ">\r\n"
            . 'To: <' . $email . ">\r\n"
            . 'Date: ' . date(DATE_RFC2822) . "\r\n"
            . 'Subject: ' . $subject . "\r\n"
            . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $message;

        $stream = fopen('php://temp', 'w+b');
        if (!$stream) {
            return false;
        }
        fwrite($stream, $mime);
        rewind($stream);
        $ch = curl_init($url);
        if ($ch === false) {
            fclose($stream);
            return false;
        }
        try {
            $opts = [
                CURLOPT_MAIL_FROM => '<' . $from . '>',
                CURLOPT_MAIL_RCPT => ['<' . $email . '>'],
                CURLOPT_UPLOAD => true,
                CURLOPT_INFILE => $stream,
                CURLOPT_INFILESIZE => strlen($mime),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ];
            if ($c['security'] !== 'local') {
                $opts[CURLOPT_USE_SSL] = CURLUSESSL_ALL;
                $opts[CURLOPT_USERNAME] = (string) $c['username'];
                $opts[CURLOPT_PASSWORD] = (string) $c['password'];
                if (!empty($c['ca_file'])) {
                    $opts[CURLOPT_CAINFO] = (string) $c['ca_file'];
                }
            }
            if (!curl_setopt_array($ch, $opts)) {
                return false;
            }
            $result = curl_exec($ch);
            if ($result === false) {
                // No SMTP transcript, password, email address, or token in the log.
                error_log('[MIU mail] SMTP delivery failed; cURL error ' . curl_errno($ch));
                return false;
            }
            return true;
        } catch (Throwable $e) {
            error_log('[MIU mail] SMTP transport unavailable.');
            return false;
        } finally {
            unset($ch);
            fclose($stream);
        }
    }

    /** Serialize issue/redeem through the user row. Commit before contacting the mail server. */
    public function request(int $id, string $email, string $type, bool $newAccountOrEmail = false): bool
    {
        if (!$this->configured() || !in_array($type, ['verify', 'reset'], true)) {
            return false;
        }
        $model = new UserModel();
        $db = db();
        $db->beginTransaction();
        try {
            $user = $model->lockUser($id);
            // Public resets never activate an unverified or suspended account.
            if (!$user || strcasecmp($user['email'], $email) !== 0 ||
                ($type === 'verify' && ((int) $user['email_verified'] || $user['status'] === 'suspended')) ||
                ($type === 'reset' && (!(int) $user['email_verified'] || $user['status'] === 'suspended')) ||
                (!$newAccountOrEmail && !$model->canIssueToken($id, $type))) {
                $db->rollBack();
                return false;
            }
            $model->invalidateTokens($id, $type);
            $token = $model->createToken($id, $type, $type === 'verify' ? 1440 : 30);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
        // Even if address changes during SMTP, the outstanding token is invalidated by that change.
        return $this->send($email, $type, $token);
    }
}
