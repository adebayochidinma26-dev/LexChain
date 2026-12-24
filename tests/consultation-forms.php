<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/leads.php';

function expectValid(string $form, array $input, string $label): void
{
    [, $bad] = Leads::validate($form, $input);
    if ($bad !== []) {
        fwrite(STDERR, "FAIL {$label}: " . implode(', ', $bad) . PHP_EOL);
        exit(1);
    }
    echo "PASS {$label}" . PHP_EOL;
}

function expectInvalid(string $form, array $input, string $field, string $label): void
{
    [, $bad] = Leads::validate($form, $input);
    if (!in_array($field, $bad, true)) {
        fwrite(STDERR, "FAIL {$label}: expected {$field} validation failure" . PHP_EOL);
        exit(1);
    }
    echo "PASS {$label}" . PHP_EOL;
}

expectValid('loi', [
    'name' => 'Test Person',
    'organisation' => 'Example Organisation',
    'email' => 'person@example.com',
    'jurisdictions' => 'India, EU',
    'use' => 'Research or other',
    'consent' => 'yes',
], 'institutional interest accepts schema-aligned data and consent');

expectInvalid('loi', [
    'name' => 'Test Person',
    'organisation' => 'Example Organisation',
    'email' => 'person@example.com',
    'jurisdictions' => 'India, EU',
    'use' => 'Research or other',
], 'consent', 'institutional interest rejects missing consent');

expectValid('loi', [
    'name' => 'Test Person',
    'organisation' => 'Example Organisation',
    'email' => 'person@example.com',
    'consent' => 'yes',
], 'institutional interest accepts omitted optional single-choice field');

expectValid('contributor', [
    'name' => 'Test Person',
    'email' => 'person@example.com',
    'credential' => 'Example professional credential',
    'jurisdictions' => 'India',
    'consent' => 'yes',
], 'contributor interest accepts schema-aligned data and consent');

expectInvalid('contributor', [
    'name' => 'Test Person',
    'email' => 'person@example.com',
    'credential' => 'Example professional credential',
    'jurisdictions' => 'India',
], 'consent', 'contributor interest rejects missing consent');

$surveyWithoutRole = [
    'email' => '',
];
expectValid('survey', $surveyWithoutRole, 'survey accepts omitted optional role');

$survey = [
    'role' => 'Individual digital-asset user / collector',
    'challenges' => ['Finding reliable primary regulatory sources'],
    'interests' => ['Cited jurisdiction research'],
    'jurisdictions' => 'India',
    'priority' => 'Clear primary-source research',
    'email' => '',
];
expectValid('survey', $survey, 'survey accepts response without optional email');

$surveyWithEmail = $survey + ['consent' => 'yes'];
$surveyWithEmail['email'] = 'person@example.com';
expectValid('survey', $surveyWithEmail, 'survey accepts optional email with consent');

$surveyWithoutConsent = $surveyWithEmail;
unset($surveyWithoutConsent['consent']);
expectInvalid('survey', $surveyWithoutConsent, 'consent', 'survey rejects email without consent');

$invalidChoice = $survey;
$invalidChoice['challenges'] = ['Unexpected value'];
expectInvalid('survey', $invalidChoice, 'challenges', 'survey rejects unapproved multi-select values');

$nestedChoice = $survey;
$nestedChoice['challenges'] = [['Finding reliable primary regulatory sources']];
expectInvalid('survey', $nestedChoice, 'challenges', 'survey rejects nested multi-select arrays');

$numericChoice = $survey;
$numericChoice['challenges'] = [7];
expectInvalid('survey', $numericChoice, 'challenges', 'survey rejects non-string multi-select values');

$objectChoice = $survey;
$objectChoice['challenges'] = [(object) ['value' => 'Finding reliable primary regulatory sources']];
expectInvalid('survey', $objectChoice, 'challenges', 'survey rejects object multi-select values');

$duplicateChoice = $survey;
$duplicateChoice['challenges'] = [
    'Finding reliable primary regulatory sources',
    'Finding reliable primary regulatory sources',
];
expectValid('survey', $duplicateChoice, 'survey safely normalises duplicate multi-select values');

$invalidConsent = $survey;
$invalidConsent['consent'] = ['yes'];
expectInvalid('survey', $invalidConsent, 'consent', 'survey rejects array-valued consent');

$consentWithoutEmail = $survey;
$consentWithoutEmail['consent'] = 'no';
expectInvalid('survey', $consentWithoutEmail, 'consent', 'survey rejects invalid consent even without email');

$probeDir = sys_get_temp_dir() . '/lexchain-disabled-probe-' . bin2hex(random_bytes(8));
putenv('LEXCHAIN_PRIVATE=' . $probeDir);
if (Leads::publicSubmissionsEnabled() !== false || file_exists($probeDir)) {
    fwrite(STDERR, "FAIL disabled activation check must not create private storage" . PHP_EOL);
    exit(1);
}
echo "PASS disabled activation check does not create private storage" . PHP_EOL;
putenv('LEXCHAIN_PRIVATE');

// A damaged rate-limit file must not be interpreted as an empty history.
$rateProbe = sys_get_temp_dir() . '/lexchain-rate-probe-' . bin2hex(random_bytes(8));
mkdir($rateProbe, 0700, true);
file_put_contents($rateProbe . '/config.php', "<?php return ['public_submissions_enabled' => true, 'max_per_visitor' => 1, 'max_total' => 300];");
putenv('LEXCHAIN_PRIVATE=' . $rateProbe);
$rateLeads = new Leads();
file_put_contents($rateProbe . '/data/rate.json', '{damaged');
$rateRejected = false;
try {
    $rateLeads->allow('192.0.2.10');
} catch (RuntimeException $e) {
    $rateRejected = true;
}
if (!$rateRejected) {
    fwrite(STDERR, "FAIL damaged rate-limit state must fail closed" . PHP_EOL);
    exit(1);
}
echo "PASS damaged rate-limit state fails closed" . PHP_EOL;
unlink($rateProbe . '/data/rate.json');
$ipv6First = $rateLeads->allow('2001:db8:abcd:12::1');
$ipv6Second = $rateLeads->allow('2001:db8:abcd:12::ffff');
if (!$ipv6First || $ipv6Second) {
    fwrite(STDERR, "FAIL IPv6 addresses in one /64 must share the visitor quota" . PHP_EOL);
    exit(1);
}
echo "PASS IPv6 addresses in the same /64 share a visitor quota" . PHP_EOL;
$ipv4First = $rateLeads->allow('192.0.2.10');
$ipv4Second = $rateLeads->allow('192.0.2.11');
if (!$ipv4First || !$ipv4Second) {
    fwrite(STDERR, "FAIL distinct IPv4 addresses must have independent visitor quotas" . PHP_EOL);
    exit(1);
}
echo "PASS distinct IPv4 addresses have independent visitor quotas" . PHP_EOL;

// If the destination cannot be atomically replaced, the update must fail
// without leaving a partial temporary file or destroying the destination.
$failureProbe = sys_get_temp_dir() . '/lexchain-write-failure-' . bin2hex(random_bytes(8));
mkdir($failureProbe, 0700, true);
file_put_contents($failureProbe . '/config.php', "<?php return ['public_submissions_enabled' => true, 'notify_to' => [], 'retention_days' => 540, 'max_per_visitor' => 10, 'max_total' => 300];");
putenv('LEXCHAIN_PRIVATE=' . $failureProbe);
$failureLeads = new Leads();
$blockedTarget = $failureProbe . '/data/leads.log';
if (!mkdir($blockedTarget, 0700)) {
    fwrite(STDERR, "FAIL could not prepare atomic-write failure fixture" . PHP_EOL);
    exit(1);
}
$writeRejected = false;
try {
    $failureLeads->save('survey', ['email' => '']);
} catch (RuntimeException $e) {
    $writeRejected = true;
}
$tempFiles = glob($failureProbe . '/data/leads.log.*.tmp') ?: [];
if (!$writeRejected || !is_dir($blockedTarget) || $tempFiles !== []) {
    fwrite(STDERR, "FAIL atomic-write failure must preserve destination and remove temporary files" . PHP_EOL);
    exit(1);
}
echo "PASS failed atomic replacement preserves destination and removes temporary files" . PHP_EOL;

// A failed outbox commit must leave an encrypted journal that repairs both
// destinations exactly once on the next transaction-aware read.
$transactionProbe = sys_get_temp_dir() . '/lexchain-transaction-probe-' . bin2hex(random_bytes(8));
mkdir($transactionProbe, 0700, true);
file_put_contents($transactionProbe . '/config.php', "<?php return ['public_submissions_enabled' => true, 'notify_to' => ['one@example.com', 'two@example.com'], 'retention_days' => 540, 'max_per_visitor' => 10, 'max_total' => 300];");
putenv('LEXCHAIN_PRIVATE=' . $transactionProbe);
$transactionLeads = new Leads();
if (!mkdir($transactionProbe . '/data/outbox.log', 0700)) {
    fwrite(STDERR, "FAIL could not prepare outbox transaction failure fixture" . PHP_EOL);
    exit(1);
}
$transactionRejected = false;
try {
    $transactionLeads->save('survey', ['email' => '']);
} catch (RuntimeException $e) {
    $transactionRejected = true;
}
if (!$transactionRejected || !is_file($transactionProbe . '/data/transaction.json')) {
    fwrite(STDERR, "FAIL failed outbox commit must retain its recovery journal" . PHP_EOL);
    exit(1);
}
rmdir($transactionProbe . '/data/outbox.log');
$recoveredWaiting = $transactionLeads->waiting();
$recoveredRows = $transactionLeads->all();
$recoveredAgain = $transactionLeads->waiting();
if (count($recoveredRows) !== 1 || $recoveredWaiting !== 2 || $recoveredAgain !== 2
    || file_get_contents($transactionProbe . '/data/transaction.json') !== '') {
    fwrite(STDERR, "FAIL transaction recovery must restore one lead and both notifications exactly once" . PHP_EOL);
    exit(1);
}
echo "PASS interrupted submission transaction recovers one lead and all recipient notifications exactly once" . PHP_EOL;
$erasedCount = $transactionLeads->erase('');
if ($erasedCount !== 1 || $transactionLeads->all() !== [] || $transactionLeads->waiting() !== 0) {
    fwrite(STDERR, "FAIL erasure must remove the recovered lead and its queued notifications together" . PHP_EOL);
    exit(1);
}
echo "PASS erasure removes recovered lead and all associated notifications" . PHP_EOL;
foreach (glob($transactionProbe . '/data/*') ?: [] as $file) {
    if (is_file($file)) unlink($file);
}
foreach (glob($transactionProbe . '/data/.*') ?: [] as $file) {
    if (is_file($file)) unlink($file);
}
if (is_dir($transactionProbe . '/data')) rmdir($transactionProbe . '/data');
foreach ([$transactionProbe . '/.htaccess', $transactionProbe . '/secret.key', $transactionProbe . '/config.php'] as $file) {
    if (is_file($file)) unlink($file);
}
if (is_dir($transactionProbe)) rmdir($transactionProbe);
putenv('LEXCHAIN_PRIVATE');

// Exercise concurrent append and retention operations using independent PHP CLI workers.
if (function_exists('proc_open')) {
    $concurrentProbe = sys_get_temp_dir() . '/lexchain-concurrent-' . bin2hex(random_bytes(8));
    mkdir($concurrentProbe, 0700, true);
    file_put_contents($concurrentProbe . '/config.php', "<?php return ['public_submissions_enabled' => true, 'notify_to' => [], 'retention_days' => 540, 'max_per_visitor' => 10, 'max_total' => 300];");
    putenv('LEXCHAIN_PRIVATE=' . $concurrentProbe);
    $workerCode = 'require ' . var_export(dirname(__DIR__) . '/app/leads.php', true) . ';'
        . 'try { $l = new Leads();'
        . 'for ($n = 0; $n < 8; $n++) {'
        . '$l->save("survey", ["email" => "", "worker" => ' . 'WORKER_ID' . ', "sequence" => (string) $n]);'
        . '} echo "WORKER_OK";'
        . '} catch (Throwable $e) { fwrite(STDERR, get_class($e) . ": " . $e->getMessage()); exit(2); }';
    $workers = [];
    for ($worker = 0; $worker < 6; $worker++) {
        $code = str_replace('WORKER_ID', var_export((string) $worker, true), $workerCode);
        $stdoutPath = $concurrentProbe . '/worker-' . $worker . '.out';
        $stderrPath = $concurrentProbe . '/worker-' . $worker . '.err';
        $pipes = [];
        $process = proc_open([PHP_BINARY, '-r', $code], [
            0 => ['pipe', 'r'],
            1 => ['file', $stdoutPath, 'w'],
            2 => ['file', $stderrPath, 'w'],
        ], $pipes);
        if (!is_resource($process)) {
            fwrite(STDERR, "FAIL could not start concurrent storage worker " . $worker . PHP_EOL);
            exit(1);
        }
        fclose($pipes[0]);
        $workers[] = [$worker, $process, $stdoutPath, $stderrPath];
    }
    $childrenOk = true;
    foreach ($workers as [$worker, $process, $stdoutPath, $stderrPath]) {
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            $childrenOk = false;
            fwrite(STDERR, "WORKER " . $worker . " EXIT " . $exitCode . PHP_EOL);
            if (is_file($stderrPath)) {
                fwrite(STDERR, "WORKER " . $worker . " STDERR: " . file_get_contents($stderrPath) . PHP_EOL);
            }
        }
    }
    $storedRows = (new Leads())->all();
    if (!$childrenOk || count($storedRows) !== 48) {
        $counts = [];
        foreach ($storedRows as $row) {
            $id = (string) ($row['fields']['worker'] ?? 'missing');
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
        fwrite(STDERR, "FAIL concurrent appends lost or failed to persist records; expected 48, got " . count($storedRows) . "; per-worker=" . json_encode($counts) . PHP_EOL);
        exit(1);
    }
    echo "PASS concurrent submissions preserve all 48 records alongside retention" . PHP_EOL;
    foreach (glob($concurrentProbe . '/data/*') ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach (glob($concurrentProbe . '/data/.*') ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    if (is_dir($concurrentProbe . '/data')) {
        rmdir($concurrentProbe . '/data');
    }
    foreach (glob($concurrentProbe . '/worker-*.out') ?: [] as $file) {
        if (is_file($file) && !unlink($file)) {
            fwrite(STDERR, "FAIL could not clean concurrency worker output" . PHP_EOL);
            exit(1);
        }
    }
    foreach (glob($concurrentProbe . '/worker-*.err') ?: [] as $file) {
        if (is_file($file) && !unlink($file)) {
            fwrite(STDERR, "FAIL could not clean concurrency worker error output" . PHP_EOL);
            exit(1);
        }
    }
    foreach ([$concurrentProbe . '/.htaccess', $concurrentProbe . '/secret.key', $concurrentProbe . '/config.php'] as $file) {
        if (is_file($file) && !unlink($file)) {
            fwrite(STDERR, "FAIL could not clean concurrency test file" . PHP_EOL);
            exit(1);
        }
    }
    if (is_dir($concurrentProbe) && !rmdir($concurrentProbe)) {
        fwrite(STDERR, "FAIL could not clean concurrency test directory" . PHP_EOL);
        exit(1);
    }
    putenv('LEXCHAIN_PRIVATE');
} else {
    echo "SKIP concurrent storage test: proc_open is unavailable in this PHP runtime" . PHP_EOL;
}
foreach (glob($failureProbe . '/data/*') ?: [] as $file) {
    if (is_file($file)) {
        unlink($file);
    } elseif (is_dir($file)) {
        rmdir($file);
    }
}
foreach (glob($failureProbe . '/data/.*') ?: [] as $file) {
    if (is_file($file)) {
        unlink($file);
    }
}
if (is_dir($failureProbe . '/data')) {
    rmdir($failureProbe . '/data');
}
foreach ([
    $failureProbe . '/.htaccess',
    $failureProbe . '/secret.key',
    $failureProbe . '/config.php',
] as $file) {
    if (is_file($file) && !unlink($file)) {
        fwrite(STDERR, "FAIL could not clean atomic-write test file" . PHP_EOL);
        exit(1);
    }
}
if (is_dir($failureProbe) && !rmdir($failureProbe)) {
    fwrite(STDERR, "FAIL could not clean atomic-write test directory" . PHP_EOL);
    exit(1);
}
putenv('LEXCHAIN_PRIVATE');
// Remove known generated files explicitly, including hidden private files.
foreach ([
    $rateProbe . '/data/rate.json',
    $rateProbe . '/data/rate.json.lock',
    $rateProbe . '/.htaccess',
    $rateProbe . '/secret.key',
    $rateProbe . '/config.php',
] as $file) {
    if (is_file($file) && !unlink($file)) {
        fwrite(STDERR, "FAIL could not clean rate-limit test file" . PHP_EOL);
        exit(1);
    }
}
if (is_dir($rateProbe . '/data') && !rmdir($rateProbe . '/data')) {
    fwrite(STDERR, "FAIL could not clean rate-limit test data directory" . PHP_EOL);
    exit(1);
}
if (is_dir($rateProbe) && !rmdir($rateProbe)) {
    fwrite(STDERR, "FAIL could not clean rate-limit test directory" . PHP_EOL);
    exit(1);
}
putenv('LEXCHAIN_PRIVATE');

$html = file_get_contents(dirname(__DIR__) . '/index.html');
if ($html === false) {
    fwrite(STDERR, "FAIL could not read public form markup" . PHP_EOL);
    exit(1);
}
$contracts = [
    'f1' => ['loi', ['name="name"', 'name="organisation"', 'name="email"', 'name="jurisdictions"', 'name="use"']],
    'f2' => ['contributor', ['name="name"', 'name="email"', 'name="credential"', 'name="jurisdictions"']],
    'f3' => ['survey', ['name="role"', 'name="challenges[]"', 'name="interests[]"', 'name="jurisdictions"', 'name="priority"', 'name="email"']],
];
foreach ($contracts as $id => [$kind, $fields]) {
    if (!preg_match('/<form\\b(?=[^>]*\\bid="' . preg_quote($id, '/') . '")(?=[^>]*\\bdata-submissions-enabled="false")[^>]*>(.*?)<\\/form>/s', $html, $match)) {
        fwrite(STDERR, "FAIL {$id} form is missing or not held behind the frontend activation gate" . PHP_EOL);
        exit(1);
    }
    $markup = $match[1];
    if (!str_contains($markup, 'name="form" value="' . $kind . '"') || !str_contains($markup, 'name="website"')) {
        fwrite(STDERR, "FAIL {$id} form is missing its backend identifier or honeypot" . PHP_EOL);
        exit(1);
    }
    foreach ($fields as $field) {
        if (!str_contains($markup, $field)) {
            fwrite(STDERR, "FAIL {$id} form is missing {$field}" . PHP_EOL);
            exit(1);
        }
    }
    echo "PASS {$id} markup matches backend contract and remains gated" . PHP_EOL;
}

echo "All consultation form validation and markup checks passed." . PHP_EOL;
