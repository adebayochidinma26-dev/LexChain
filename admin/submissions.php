<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');

$private = getenv('LEXCHAIN_PRIVATE') ?: dirname(__DIR__, 2) . '/lexchain-private';
$configFile = $private . '/config.php';
$config = is_file($configFile) ? (array) require $configFile : [];
$user = getenv('LEXCHAIN_ADMIN_USER') ?: (string) ($config['admin_user'] ?? '');
$pass = getenv('LEXCHAIN_ADMIN_PASSWORD') ?: (string) ($config['admin_password'] ?? '');
if ($user === '' || $pass === '') {
    http_response_code(503);
    exit('Submission dashboard is not configured.');
}
$givenUser = $_SERVER['PHP_AUTH_USER'] ?? '';
$givenPass = $_SERVER['PHP_AUTH_PW'] ?? '';
if (!hash_equals($user, $givenUser) || !hash_equals($pass, $givenPass)) {
    header('WWW-Authenticate: Basic realm="LexChain submissions"');
    http_response_code(401);
    exit('Authentication required.');
}

require dirname(__DIR__) . '/app/leads.php';
try {
    $leads = new Leads();
    $rows = array_reverse($leads->all());
} catch (Throwable $e) {
    http_response_code(503);
    exit('Submissions are temporarily unavailable.');
}
function h(mixed $value): string {
    if (is_array($value)) $value = implode(', ', array_map('strval', $value));
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>LexChain submissions</title>
<style>body{font:15px/1.5 system-ui,sans-serif;margin:30px auto;padding:0 18px;max-width:1100px;color:#14283f}h1{font-size:26px}.entry{border:1px solid #ccd8e5;border-radius:10px;padding:16px;margin:14px 0}.meta{color:#526b83;font-size:13px}dl{display:grid;grid-template-columns:minmax(130px,220px) 1fr;gap:6px 16px}dt{font-weight:650}dd{margin:0;white-space:pre-wrap;overflow-wrap:anywhere}</style></head><body>
<h1>LexChain submissions</h1><p><?= count($rows) ?> recorded submission(s), newest first.</p>
<?php foreach ($rows as $row): ?><article class="entry"><div class="meta"><?= h($row['at'] ?? '') ?> · <?= h($row['form'] ?? '') ?></div><dl>
<?php foreach (($row['fields'] ?? []) as $key => $value): ?><dt><?= h(ucwords(str_replace('_', ' ', (string) $key))) ?></dt><dd><?= h($value) ?></dd><?php endforeach; ?>
</dl></article><?php endforeach; ?>
</body></html>