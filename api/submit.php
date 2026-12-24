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
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (($origin !== '' && strcasecmp((string) preg_replace('~^https?://~i', '', $origin), $_SERVER['HTTP_HOST'] ?? '') !== 0)
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') === 'cross-site') {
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
    if (($_POST['website'] ?? '') !== '') {
        reply(200, $thanks); // hidden field filled in: a bot. Say thanks, keep nothing.
    }
    [$clean, $bad] = Leads::validate($form, $_POST);
    if ($bad) {
        $only = ['consent' => 'Please tick the box so we may contact you.', 'email' => 'Please check the email address.'][implode($bad)] ?? 'Please check the form and try again.';
        reply(422, $only, ['fields' => $bad]);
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
    error_log('LexChain form: ' . $e->getMessage());
    $leads?->log('not saved: ' . $e->getMessage());
    reply(503, $down);
}
reply(200, $thanks);
