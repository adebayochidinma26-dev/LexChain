<?php
declare(strict_types=1);
// Run over SSH from the web folder (public_html):
//   php app/manage.php check                 is everything set up? sends a test email
//   php app/manage.php export > ../leads.csv all submissions as a spreadsheet
//   php app/manage.php erase a@b.com         delete one person's submissions
//   php app/manage.php daily                 send waiting emails, delete submissions past
//                                            their time limit (run this from a daily cron job)
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/leads.php';

try {
    $leads = new Leads();
    switch ($argv[1] ?? '') {
        case 'check':
            $rows = $leads->all();
            echo 'PHP ' . PHP_VERSION . (PHP_VERSION_ID >= 80200 ? " OK\n" : " is too old; choose 8.2 or newer\n");
            echo 'Storage OK, ' . count($rows) . " submission(s) saved\n";
            echo 'Private folder: ' . $leads->dir() . (is_file($leads->dir() . '/config.php') ? " OK\n" : "\n  config.php is missing there, so no emails will be sent\n");
            if (!$leads->mailOn()) {
                echo "Email is off: smtp_pass in config.php is empty\n";
                break;
            }
            foreach ((array) $leads->config['notify_to'] as $to) {
                $leads->send('waitlist', ['interest' => 'Test message from manage.php check'], $to);
                echo "Test email sent to $to\n";
            }
            $leads->deliver(true);
            echo $leads->waiting() . " notification(s) waiting to be sent\n";
            break;
        case 'export':
            $rows = $leads->all();
            $cols = [];
            foreach (Leads::FORMS as $f) {
                $cols += array_fill_keys(array_keys($f['fields']), true);
            }
            $out = fopen('php://stdout', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads accents correctly
            fputcsv($out, ['received_utc', 'form', 'privacy_notice', ...array_keys($cols)], ',', '"', '');
            foreach ($rows as $r) {
                $line = [$r['at'], $r['form'], $r['notice']];
                foreach ($cols as $c => $_) {
                    $v = $r['fields'][$c] ?? '';
                    $v = is_array($v) ? implode('; ', $v) : $v;
                    $line[] = preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; // stop Excel running it as a formula
                }
                fputcsv($out, $line, ',', '"', '');
            }
            break;
        case 'erase':
            filter_var($argv[2] ?? '', FILTER_VALIDATE_EMAIL) || throw new RuntimeException('give the email address to erase');
            echo $leads->erase($argv[2]) . " submission(s) deleted. Delete the matching emails from your mailbox too.\n";
            break;
        case 'daily':
            $leads->deliver(true);
            echo $leads->waiting() . " notification(s) waiting to be sent\n";
            echo $leads->purge((int) $leads->config['retention_days']) . " submission(s) deleted\n";
            break;
        default:
            fwrite(STDERR, "Use: check | export | erase <email> | daily\n");
            exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Problem: ' . $e->getMessage() . "\n");
    exit(1);
}
