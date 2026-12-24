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

echo "All consultation form validation checks passed." . PHP_EOL;
