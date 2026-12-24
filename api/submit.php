<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$app = dirname(__DIR__) . '/app';

function reply(int $status, string $message, array $extra = []): never
{
    http_response_code($status);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $status === 200, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
    } else { // browsers with JavaScript off
        header('Content-Type: text/html; charset=utf-8');
        $m = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $h = $status === 200 ? 'Thank you' : 'That didn’t go through';
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>' . $h . ' — LexChain</title><style>body{max-width:38em;margin:15vh auto;padding:0 22px;font:18px/1.6 Georgia,serif}</style></head>'
            . '<body><main><h1>' . $h . '</h1><p>' . $m . '</p><p><a href="/">Back to LexChain</a></p></main></body></html>';
    }
    if ($status !== 200) {
        exit;
    }
    // Let the visitor go before talking to the mail server.
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    finish();
}

/** Visitor address. Hostinger already restores it behind its own CDN; Cloudflare needs this. */
function visitor_ip(string $app): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $cf = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
    if ($cf === '' || filter_var($cf, FILTER_VALIDATE_IP) === false || ($bin = @inet_pton($ip)) === false) {
        return $ip;
    }
    foreach (require $app . '/cloudflare-ips.php' as $range) {
        [$net, $bits] = explode('/', $range);
        $net = inet_pton($net);
        if (strlen($net) !== strlen($bin)) {
            continue;
        }
        $mask = str_pad(str_repeat("\xff", intdiv((int) $bits, 8)) . ((int) $bits % 8 ? chr(0xff << (8 - (int) $bits % 8) & 0xff) : ''), strlen($net), "\0");
        if (($bin & $mask) === ($net & $mask)) {
            return $cf;
        }
    }
    return $ip;
}

$leads = null;

function finish(): never
{
    global $leads;
    try {
        $leads?->deliver();
    } catch (Throwable $e) {
        error_log('LexChain mail: ' . $e->getMessage());
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    reply(405, 'Please use the forms on the LexChain page.');
}
/**
 * Compare a browser Origin against an explicit allowlist, never against the
 * client-controlled Host header. Configure LEXCHAIN_ALLOWED_ORIGINS as a
 * comma-separated list of complete origins when deploying behind a proxy.
 */
function origin_is_allowed(string $origin): bool
{
    $configured = getenv('LEXCHAIN_ALLOWED_ORIGINS');
    $allowed = $configured === false || trim($configured) === ''
        ? ['https://lexchain.org', 'https://www.lexchain.org']
        : array_values(array_filter(array_map('trim', explode(',', $configured))));
    $parts = parse_url($origin);
    if (!is_array($parts)
        || !isset($parts['scheme'], $parts['host'])
        || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
        || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['path']) && $parts['path'] !== ''
        || isset($parts['query']) || isset($parts['fragment'])) {
        return false;
    }
    $candidate = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
    if (isset($parts['port'])) {
        $candidate .= ':' . $parts['port'];
    }
    foreach ($allowed as $entry) {
        $expected = parse_url($entry);
        if (!is_array($expected) || !isset($expected['scheme'], $expected['host'])
            || isset($expected['user']) || isset($expected['pass'])
            || isset($expected['path']) && $expected['path'] !== ''
            || isset($expected['query']) || isset($expected['fragment'])) {
            continue;
        }
        $normal = strtolower($expected['scheme']) . '://' . strtolower($expected['host']);
        if (isset($expected['port'])) {
            $normal .= ':' . $expected['port'];
        }
        if (hash_equals($normal, $candidate)) {
            return true;
        }
    }
    return false;
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (($origin !== '' && !origin_is_allowed($origin))
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
    reply(403, 'Please send this from the LexChain website.');
}
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384 || $_FILES) {
    reply(413, 'That was too large to send.');
}
$form = $_POST['form'] ?? '';
$down = 'The public consultation submission channel is not yet open. No information has been sent or stored.';

try {
    require $app . '/leads.php';
    if (!is_string($form) || !isset(Leads::FORMS[$form])) {
        reply(400, 'Please use the forms on the LexChain page.');
    }
    $thanks = Leads::FORMS[$form]['thanks'];

    // Fail closed before constructing Leads: the disabled path must not create
    // a private directory, encryption key, rate file, log or consultation record.
    if (!Leads::publicSubmissionsEnabled()) {
        reply(503, $down);
    }

    $allowedKeys = array_fill_keys(
        array_merge(array_keys(Leads::FORMS[$form]['fields']), ['form', 'website', 'consent']),
        true
    );
    foreach (array_keys($_POST) as $key) {
        if (!is_string($key) || !isset($allowedKeys[$key])) {
            reply(422, 'Please check the form and try again.');
        }
    }
    if (array_key_exists('website', $_POST) && !is_string($_POST['website'])) {
        reply(422, 'Please check the form and try again.');
    }
    if (($_POST['website'] ?? '') !== '') {
        reply(200, $thanks); // hidden field filled in: a bot. Say thanks, keep nothing.
    }
    [$clean, $bad] = Leads::validate($form, $_POST);
    if ($bad) {
        $only = ['consent' => 'Please tick the box so we may contact you.', 'email' => 'Please check the email address.'][implode($bad)] ?? 'Please check the form and try again.';
        reply(422, $only, ['fields' => array_values(array_unique($bad))]);
    }
    $leads = new Leads();
    if (!$leads->submissionsEnabled()) {
        reply(503, $down);
    }
    if (!$leads->allow(visitor_ip($app))) {
        header('Retry-After: 3600');
        reply(429, 'The submission limit has been reached. Please wait and try again later.');
    }
    $leads->save($form, $clean);
} catch (Throwable $e) {
    // Keep exception text, request values, paths and configuration out of logs.
    // A recoverable cross-file transaction may already contain durable encrypted
    // data, so never tell a visitor that nothing was stored after an internal error.
    error_log('LexChain form processing failed; details withheld');
    reply(503, 'We could not confirm whether your submission was recorded. Please do not submit it again until the service has been checked.');
}
reply(200, $thanks);
