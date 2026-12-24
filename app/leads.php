<?php
declare(strict_types=1);

/**
 * Form rules, encrypted storage, rate limiting and notification. No database.
 * Settings, submissions and the encryption key live in "lexchain-private", next to
 * the web folder, because every GitHub deployment wipes files that aren't in the repository.
 */
final class Leads
{
    /** Date of the privacy notice people agree to. Change it when /privacy/ changes. */
    public const NOTICE = '2026-12-24-public-preview';

    public const FORMS = [
        'waitlist' => ['subject' => 'Early access / course waitlist', 'thanks' => 'Thank you. Your waitlist request has been received.', 'fields' => [
            'interest' => ['Interest', 'one' => ['Free community (early access)', 'Safe Crypto & NFT Trading', 'Crypto Compliance', 'DeFi Risk', 'NFT IP Law']],
            'email' => ['Email', 'email' => true, 'required' => true],
        ]],
        'loi' => ['subject' => 'API letter of intent', 'thanks' => 'Thank you. Your institutional proposal has been received.', 'fields' => [
            'name' => ['Name', 'max' => 120, 'required' => true],
            'organisation' => ['Organisation', 'max' => 160, 'required' => true],
            'email' => ['Email', 'email' => true, 'required' => true],
            'jurisdictions' => ['Jurisdictions', 'max' => 300],
            'use' => ['Expected use', 'one' => ['Tax or accounting software', 'Fintech or exchange compliance', 'Law or audit practice', 'Research or other']],
        ]],
        'contributor' => ['subject' => 'Founding contributor application', 'thanks' => 'Thank you. Your contributor application has been received.', 'fields' => [
            'name' => ['Name', 'max' => 120, 'required' => true],
            'email' => ['Email', 'email' => true, 'required' => true],
            'credential' => ['Credential', 'max' => 200, 'required' => true],
            'jurisdictions' => ['Jurisdictions', 'max' => 300, 'required' => true],
        ]],
        'survey' => ['subject' => 'LexChain consultation response', 'thanks' => 'Thank you. Your consultation response has been recorded.', 'fields' => [
            'role' => ['Role', 'one' => ['Crypto or NFT trader / collector', 'Compliance or tax professional', 'Lawyer or chartered accountant', 'Fintech or tax-software team', 'University or professional body', 'Bank, payment or insurance firm', 'Other']],
            'interests' => ['Interests', 'many' => ['Free community and datasets', 'Certification courses', 'Team licences with CLE/CPE credit', 'Professional alerts tier', 'Free scam-prevention training', 'Annual regulation report', 'Curriculum licensing']],
            'monthly' => ['Monthly professional tier budget', 'one' => ['Free only', '$15', '$29', '$49', '$99']],
            'course_price' => ['Course budget', 'one' => ['Under $149', '$149', '$299', '$499']],
            'jurisdictions' => ['Jurisdictions', 'max' => 300],
            'email' => ['Email', 'email' => true],
            'comments' => ['Comments and suggestions', 'max' => 3000],
            'partnership' => ['Partnership proposal', 'max' => 3000],
        ]],
        'contact' => ['subject' => 'Website enquiry / suggestion / partnership proposal', 'thanks' => 'Thank you. Your message has been received.', 'fields' => [
            'name' => ['Name', 'max' => 120],
            'organisation' => ['Organisation', 'max' => 160],
            'email' => ['Email', 'email' => true, 'required' => true],
            'category' => ['Message type', 'one' => ['General enquiry', 'Suggestion', 'Partnership proposal', 'Other']],
            'message' => ['Message', 'max' => 4000, 'required' => true],
        ]],
    ];

    private const DEFAULTS = [
        'notify_to' => ['9a.bhattacharya@gmail.com', 'info@aunetwork.org'],
        'smtp_host' => 'smtp.hostinger.com',
        'smtp_port' => 465,
        'smtp_user' => '',
        'smtp_pass' => '',
        'retention_days' => 540, // provisional fallback only; replace with an approved retention period before activation
        'max_per_visitor' => 10, // submissions an hour
        'max_total' => 300,
        'public_submissions_enabled' => false,
    ];

    public readonly array $config;
    private string $dir;
    private string $data;
    private string $key;

    /**
     * Public collection remains disabled unless explicitly enabled in private config
     * or explicitly overridden with LEXCHAIN_PUBLIC_SUBMISSIONS_ENABLED=1.
     */
    public static function publicSubmissionsEnabled(): bool
    {
        $override = getenv('LEXCHAIN_PUBLIC_SUBMISSIONS_ENABLED');
        if ($override !== false && $override !== '') {
            return $override === '1';
        }

        $private = getenv('LEXCHAIN_PRIVATE') ?: dirname(__DIR__, 2) . '/lexchain-private';
        $file = $private . '/config.php';
        if (is_file($file)) {
            $config = (array) require $file;
            if (array_key_exists('public_submissions_enabled', $config)) {
                return $config['public_submissions_enabled'] === true;
            }
        }

        return self::DEFAULTS['public_submissions_enabled'] === true;
    }

    public function __construct()
    {
        $this->dir = getenv('LEXCHAIN_PRIVATE') ?: dirname(__DIR__, 2) . '/lexchain-private';
        $this->data = $this->dir . '/data';
        if (!is_dir($this->data) && !@mkdir($this->data, 0700, true)) {
            throw new RuntimeException('cannot create ' . $this->data);
        }
        if (!is_file($this->dir . '/.htaccess')) { // in case it ever ends up somewhere public
            @file_put_contents($this->dir . '/.htaccess', "Require all denied\n");
        }
        $file = $this->dir . '/config.php';
        $config = (is_file($file) ? (array) require $file : []) + self::DEFAULTS;
        $enabled = getenv('LEXCHAIN_PUBLIC_SUBMISSIONS_ENABLED');
        if ($enabled !== false && $enabled !== '') {
            $config['public_submissions_enabled'] = $enabled === '1';
        }
        if (empty($config['notify_to'])) {
            $config['notify_to'] = ['9a.bhattacharya@gmail.com', 'info@aunetwork.org'];
        }
        $notify = getenv('LEXCHAIN_NOTIFY_TO');
        if (is_string($notify) && trim($notify) !== '') {
            $config['notify_to'] = array_values(array_filter(array_map('trim', explode(',', $notify))));
        }
        foreach (['smtp_host' => 'LEXCHAIN_SMTP_HOST', 'smtp_user' => 'LEXCHAIN_SMTP_USER', 'smtp_pass' => 'LEXCHAIN_SMTP_PASS', 'smtp_port' => 'LEXCHAIN_SMTP_PORT'] as $key => $env) {
            $value = getenv($env);
            if ($value !== false && $value !== '') {
                $config[$key] = $key === 'smtp_port' ? (int) $value : $value;
            }
        }
        $this->config = $config;
        $this->key = $this->loadKey();
    }

    public function dir(): string
    {
        return $this->dir;
    }

    /** Public collection is disabled until the operator and privacy arrangements are approved. */
    public function submissionsEnabled(): bool
    {
        return ($this->config['public_submissions_enabled'] ?? false) === true;
    }

    /** The key is made on first use and kept apart from the data it protects. */
    private function loadKey(): string
    {
        $file = $this->dir . '/secret.key';
        if (!is_file($file)) {
            // Never replace a lost key while there are submissions it should open.
            if (is_file($this->data . '/leads.log') && filesize($this->data . '/leads.log') > 0) {
                throw new RuntimeException('secret.key is missing; restore it from backup');
            }
            $tmp = $file . '.' . bin2hex(random_bytes(6));
            if (@file_put_contents($tmp, bin2hex(random_bytes(32))) === false) {
                throw new RuntimeException('private folder is not writable');
            }
            chmod($tmp, 0600);
            @link($tmp, $file) || is_file($file) || @rename($tmp, $file); // first writer wins
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
        $hex = trim((string) file_get_contents($file));
        if (!preg_match('/^[0-9a-f]{64}$/', $hex)) {
            throw new RuntimeException('secret.key is damaged');
        }
        return hex2bin($hex);
    }

    /** @return array{0: array<string,string|array>, 1: list<string>} clean values, names of bad fields */
    public static function validate(string $form, array $in): array
    {
        $out = $bad = [];
        foreach (self::FORMS[$form]['fields'] as $name => $rule) {
            $v = $in[$name] ?? (isset($rule['many']) ? [] : '');
            if (isset($rule['many'])) {
                $valid = is_array($v) && array_is_list($v) && count($v) <= count($rule['many']);
                if ($valid) {
                    foreach ($v as $item) {
                        if (!is_string($item) || !preg_match('//u', $item) || !in_array($item, $rule['many'], true)) {
                            $valid = false;
                            break;
                        }
                    }
                }
                if (!$valid) {
                    $bad[] = $name;
                } else {
                    $out[$name] = array_values(array_unique($v));
                }
                continue;
            }
            if (!is_string($v) || !preg_match('//u', $v)) {
                $bad[] = $name;
                continue;
            }
            $v = trim((string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\s]+/u', ' ', $v));
            $ok = match (true) {
                // Optional fields may be omitted; required fields still reject empty values.
                $v === '' => empty($rule['required']),
                isset($rule['one']) => in_array($v, $rule['one'], true),
                isset($rule['email']) => strlen($v) <= 254 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false,
                default => (function_exists('mb_strlen') ? mb_strlen($v, 'UTF-8') : strlen($v)) <= $rule['max'],
            };
            $ok ? $out[$name] = $v : $bad[] = $name;
        }
        if (array_key_exists('consent', $in)
            && (!is_string($in['consent']) || $in['consent'] !== 'yes')) {
            $bad[] = 'consent';
        }
        return [$out, $bad];
    }

    /** False when this visitor, or the site as a whole, has sent too much in the last hour. */
    public function allow(string $ip): bool
    {
        if (str_contains($ip, ':') && ($bin = @inet_pton($ip)) !== false) {
            $ip = bin2hex(substr($bin, 0, 8)); // one IPv6 household = one visitor
        }
        $who = substr(hash_hmac('sha256', $ip, $this->key), 0, 24);
        return $this->locked('rate.json', function (string $raw) use ($who): array {
            $now = time();
            $decoded = $raw === '' ? [] : json_decode($raw, true);
            if (!is_array($decoded) || !array_is_list($decoded)) {
                throw new RuntimeException('rate-limit state is damaged');
            }
            foreach ($decoded as $hit) {
                if (!is_array($hit) || !array_is_list($hit) || count($hit) !== 2
                    || !is_int($hit[0]) || !is_string($hit[1])
                    || !preg_match('/^[0-9a-f]{24}$/', $hit[1])) {
                    throw new RuntimeException('rate-limit state is damaged');
                }
            }
            $hits = array_values(array_filter($decoded, fn(array $h) => $h[0] > $now - 3600));
            $mine = count(array_filter($hits, fn(array $h) => hash_equals($h[1], $who)));
            $perVisitor = filter_var($this->config['max_per_visitor'], FILTER_VALIDATE_INT);
            $total = filter_var($this->config['max_total'], FILTER_VALIDATE_INT);
            if ($perVisitor === false || $perVisitor < 1 || $total === false || $total < 1) {
                throw new RuntimeException('rate-limit configuration is invalid');
            }
            $ok = $mine < $perVisitor && count($hits) < $total;
            if ($ok) {
                $hits[] = [$now, $who];
            }
            return [json_encode($hits, JSON_THROW_ON_ERROR), $ok];
        });
    }

    public function save(string $form, array $fields): void
    {
        $this->transaction(function () use ($form, $fields): void {
            $id = bin2hex(random_bytes(16));
            $row = ['id' => $id, 'at' => gmdate('c'), 'form' => $form, 'notice' => self::NOTICE, 'fields' => $fields];
            $lead = $this->seal($row);
            $mail = [];
            foreach ((array) $this->config['notify_to'] as $to) {
                if (!is_string($to) || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
                    throw new RuntimeException('notification recipient configuration is invalid');
                }
                $mail[] = $this->seal($row + ['to' => $to]);
            }

            // The journal contains ciphertext only. Once durable, replay is safe:
            // each destination is checked for this transaction ID before appending.
            $journal = json_encode(['id' => $id, 'lead' => $lead, 'mail' => $mail], JSON_THROW_ON_ERROR);
            $this->locked('transaction.json', fn(string $raw): array => [$journal, null]);
            $this->appendTransactionRecord('leads.log', $lead, $id);
            foreach ($mail as $entry) {
                $notification = $this->open($entry);
                $this->appendTransactionRecord('outbox.log', $entry, $id, $notification['to']);
            }
            $this->locked('transaction.json', fn(string $raw): array => ['', null]);
        });

        $stamp = $this->data . '/purged';
        if (!is_file($stamp) || filemtime($stamp) < time() - 86400) {
            touch($stamp);
            $this->purge((int) $this->config['retention_days']);
        }
    }

    /** @return list<array> oldest first */
    public function all(): array
    {
        return $this->transaction(function (): array {
            $file = $this->data . '/leads.log';
            $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
            return array_map(fn($l) => $this->open($l), $lines);
        });
    }

    public function purge(int $days): int
    {
        $cut = time() - $days * 86400;
        return $this->keep(fn($r) => strtotime($r['at']) >= $cut);
    }

    public function erase(string $email): int
    {
        return $this->keep(fn($r) => strcasecmp($r['fields']['email'] ?? '', $email) !== 0);
    }

    private function keep(callable $want): int
    {
        return $this->transaction(function () use ($want): int {
            $sift = function (string $raw) use ($want): array {
                $lines = array_filter(explode("\n", $raw));
                $kept = array_filter($lines, fn($l) => $want($this->open($l)));
                return [$kept ? implode("\n", $kept) . "\n" : '', count($lines) - count($kept)];
            };
            $this->locked('outbox.log', $sift);
            return $this->locked('leads.log', $sift);
        });
    }

    /**
     * Serialise cross-file submission operations. The write-ahead journal is
     * encrypted at rest (it contains sealed records only) and replayed before
     * any subsequent read, append, retention or erasure operation.
     */
    private function transaction(callable $work): mixed
    {
        $lock = @fopen($this->data . '/transaction.lock', 'c');
        if (!$lock) {
            throw new RuntimeException('could not open submission transaction lock');
        }
        @chmod($this->data . '/transaction.lock', 0600);
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('could not lock submission transaction');
            }
            $this->recoverTransaction();
            return $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function recoverTransaction(): void
    {
        $journal = $this->locked('transaction.json', fn(string $raw): array => [$raw, $raw]);
        if ($journal === '') {
            return;
        }
        try {
            $tx = json_decode($journal, true, 8, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new RuntimeException('submission transaction journal is damaged');
        }
        if (!is_array($tx) || !isset($tx['id'], $tx['lead'], $tx['mail'])
            || !is_string($tx['id']) || !preg_match('/^[0-9a-f]{32}$/', $tx['id'])
            || !is_string($tx['lead']) || !is_array($tx['mail'])) {
            throw new RuntimeException('submission transaction journal is damaged');
        }
        $lead = $this->open($tx['lead']);
        if (($lead['id'] ?? null) !== $tx['id']) {
            throw new RuntimeException('submission transaction journal does not match its lead');
        }
        $this->appendTransactionRecord('leads.log', $tx['lead'], $tx['id']);
        foreach ($tx['mail'] as $entry) {
            if (!is_string($entry)) {
                throw new RuntimeException('submission transaction journal is damaged');
            }
            $mail = $this->open($entry);
            if (($mail['id'] ?? null) !== $tx['id'] || !isset($mail['to'])) {
                throw new RuntimeException('submission transaction journal does not match its notification');
            }
            $this->appendTransactionRecord('outbox.log', $entry, $tx['id'], $mail['to']);
        }
        $this->locked('transaction.json', fn(string $raw): array => ['', null]);
    }

    private function appendTransactionRecord(string $name, string $line, string $id, ?string $recipient = null): void
    {
        $this->locked($name, function (string $raw) use ($line, $id, $recipient): array {
            foreach (array_filter(explode("\n", $raw)) as $existing) {
                $row = $this->open($existing);
                if (($row['id'] ?? null) === $id && ($recipient === null || ($row['to'] ?? null) === $recipient)) {
                    return [$raw, null];
                }
            }
            return [$raw . $line . "\n", null];
        });
    }

    private function locked(string $name, callable $fn): mixed
    {
        // Lock a stable sidecar inode; the data file itself is replaced atomically.
        $path = $this->data . '/' . $name;
        $lock = @fopen($path . '.lock', 'c');
        if (!$lock) {
            throw new RuntimeException('could not open protected storage lock');
        }
        @chmod($path . '.lock', 0600);
        $locked = false;
        $tmp = null;
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('could not lock protected storage');
            }
            $locked = true;
            $raw = is_file($path) ? file_get_contents($path) : '';
            if ($raw === false) {
                throw new RuntimeException('could not read protected storage');
            }
            [$new, $result] = $fn($raw);
            if (!is_string($new)) {
                throw new RuntimeException('invalid protected storage update');
            }

            $tmp = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
            $out = @fopen($tmp, 'x');
            if (!$out) {
                throw new RuntimeException('could not create protected storage update');
            }
            try {
                @chmod($tmp, 0600);
                $length = strlen($new);
                $written = 0;
                while ($written < $length) {
                    $n = fwrite($out, substr($new, $written));
                    if ($n === false || $n === 0) {
                        throw new RuntimeException('could not complete protected storage update');
                    }
                    $written += $n;
                }
                if (!fflush($out)) {
                    throw new RuntimeException('could not flush protected storage update');
                }
                if (function_exists('fsync') && !fsync($out)) {
                    throw new RuntimeException('could not sync protected storage update');
                }
            } finally {
                fclose($out);
            }
            if (!@rename($tmp, $path)) {
                throw new RuntimeException('could not install protected storage update');
            }
            $tmp = null;
            @chmod($path, 0600);
            return $result;
        } finally {
            if ($tmp !== null && is_file($tmp)) {
                @unlink($tmp);
            }
            if ($locked) {
                flock($lock, LOCK_UN);
            }
            fclose($lock);
        }
    }

    private function seal(array $row): string
    {
        $iv = random_bytes(12);
        $ct = openssl_encrypt(json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $ct);
    }

    private function open(string $line): array
    {
        $b = (string) base64_decode($line, true);
        $json = openssl_decrypt(substr($b, 28), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
        if ($json === false) {
            throw new RuntimeException('a saved record could not be opened: wrong secret.key or damaged file');
        }
        return json_decode($json, true, 16, JSON_THROW_ON_ERROR);
    }

    public function mailOn(): bool
    {
        $host = trim((string) ($this->config['smtp_host'] ?? ''));
        $user = trim((string) ($this->config['smtp_user'] ?? ''));
        $pass = (string) ($this->config['smtp_pass'] ?? '');
        $port = (int) ($this->config['smtp_port'] ?? 0);
        $recipients = array_values(array_filter((array) ($this->config['notify_to'] ?? []), 'is_string'));

        if ($host === '' || $port < 1 || $port > 65535 || $pass === ''
            || filter_var($user, FILTER_VALIDATE_EMAIL) === false || $recipients === []) {
            return false;
        }

        foreach ($recipients as $recipient) {
            if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                return false;
            }
        }
        return true;
    }

    public function waiting(): int
    {
        return $this->transaction(function (): int {
            $file = $this->data . '/outbox.log';
            return is_file($file) ? count(file($file, FILE_SKIP_EMPTY_LINES)) : 0;
        });
    }

    /**
     * Email everything in the outbox. Only one process sends at a time, and after a
     * failure nobody tries again for five minutes, so a mail outage can't slow the site.
     */
    public function deliver(bool $now = false): void
    {
        $pause = $this->data . '/mail-paused';
        do {
            clearstatcache();
            if (!$this->mailOn() || (!$now && is_file($pause) && filemtime($pause) > time() - 300)) {
                return;
            }
            $lock = fopen($this->data . '/mail.lock', 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                return; // whoever holds the lock will send ours too
            }
            $failed = [];
            foreach ($this->outbox() as $line) {
                $row = $this->open($line);
                if (isset($failed[$row['to']])) {
                    continue;
                }
                if (strtotime($row['at']) < time() - 14 * 86400) {
                    $this->log('gave up emailing a submission after 14 days; it is still saved');
                } else {
                    try {
                        $this->send($row['form'], $row['fields'], $row['to']);
                    } catch (Throwable $e) {
                        $failed[$row['to']] = true;
                        touch($pause);
                        $this->log('email waiting to be sent: ' . $e->getMessage());
                        continue;
                    }
                }
                $this->transaction(fn() =>
                    $this->locked('outbox.log', fn(string $raw): array => [str_replace($line . "\n", '', $raw), null])
                );
            }
            flock($lock, LOCK_UN);
        } while (!$failed && $this->waiting() > 0);
    }

    /** @return list<string> */
    private function outbox(): array
    {
        return $this->transaction(fn(): array =>
            $this->locked('outbox.log', fn(string $raw): array => [$raw, array_values(array_filter(explode("\n", $raw)))])
        );
    }

    /** Send one notification. Throws on failure. */
    public function send(string $form, array $fields, string $to): void
    {
        $c = $this->config;
        foreach (['Exception', 'PHPMailer', 'SMTP'] as $f) {
            require_once __DIR__ . "/PHPMailer/$f.php";
        }
        $body = '';
        foreach ($fields as $name => $v) {
            $body .= self::FORMS[$form]['fields'][$name][0] . ': ' . (is_array($v) ? implode(', ', $v) : $v) . "\n";
        }
        $m = new PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP();
        $m->Host = $c['smtp_host'];
        $m->Port = (int) $c['smtp_port'];
        $m->SMTPAuth = true;
        $m->SMTPSecure = $m->Port === 465 ? $m::ENCRYPTION_SMTPS : $m::ENCRYPTION_STARTTLS;
        $m->Username = $c['smtp_user'];
        $m->Password = $c['smtp_pass'];
        $m->Timeout = 10;
        $m->getSMTPInstance()->Timelimit = 15;
        $m->CharSet = 'UTF-8';
        $m->setFrom($c['smtp_user'], 'LexChain website');
        $m->addAddress($to);
        if (!empty($fields['email'])) {
            $m->addReplyTo($fields['email']);
        }
        $m->Subject = '[LexChain] ' . self::FORMS[$form]['subject'];
        $m->Body = $body . "\nSent from https://lexchain.org";
        $m->send();
    }

    /** Problems only. Never write a visitor's details here. */
    public function log(string $what): void
    {
        $file = $this->data . '/errors.log';
        @file_put_contents($file, gmdate('c') . ' ' . substr(preg_replace('/\s+/', ' ', $what), 0, 300) . "\n", FILE_APPEND | LOCK_EX);
        @chmod($file, 0600);
    }
}
