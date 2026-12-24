<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/leads.php';

function check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL {$label}\n");
        exit(1);
    }
    echo "PASS {$label}\n";
}

$valid = [
    'waitlist' => ['interest' => 'Free community (early access)', 'email' => 'visitor@example.com'],
    'loi' => ['name' => 'Test Person', 'organisation' => 'Example Organisation', 'email' => 'institution@example.com', 'jurisdictions' => 'India, EU', 'use' => 'Research or other'],
    'contributor' => ['name' => 'Test Person', 'email' => 'professional@example.com', 'credential' => 'ICAI', 'jurisdictions' => 'India'],
    'survey' => ['role' => 'Other', 'interests' => ['Free community and datasets', 'Certification courses'], 'monthly' => '$29', 'course_price' => '$149', 'jurisdictions' => 'India', 'email' => 'visitor@example.com', 'comments' => 'A useful suggestion', 'partnership' => 'Potential institutional collaboration'],
    'contact' => ['name' => 'Test Person', 'organisation' => 'Example Organisation', 'email' => 'visitor@example.com', 'category' => 'Partnership proposal', 'message' => 'Please contact us about a partnership.'],
];

foreach ($valid as $form => $fields) {
    [$clean, $bad] = Leads::validate($form, $fields);
    check($bad === [] && $clean !== [], "{$form} accepts its public form fields");
}

[$cleanSurvey, $badSurvey] = Leads::validate('survey', ['role' => 'Other', 'interests' => [], 'monthly' => 'Free only', 'course_price' => 'Under $149', 'jurisdictions' => '', 'email' => '', 'comments' => '', 'partnership' => '']);
check($badSurvey === [], 'survey accepts optional email, comments and partnership fields');

[, $badEmail] = Leads::validate('contact', ['email' => 'not-an-email', 'category' => 'Other', 'message' => 'Hello']);
check(in_array('email', $badEmail, true), 'invalid contact email is rejected');

[, $badChoice] = Leads::validate('survey', ['role' => 'Unexpected role', 'interests' => ['Unexpected interest'], 'monthly' => '$29', 'course_price' => '$149']);
check(in_array('role', $badChoice, true) && in_array('interests', $badChoice, true), 'unapproved survey choices are rejected');

[, $badRequired] = Leads::validate('loi', ['name' => '', 'organisation' => 'Example Organisation', 'email' => 'bad']);
check(in_array('name', $badRequired, true) && in_array('email', $badRequired, true), 'required name and valid email are enforced');

echo "All LexChain form schema checks passed.\n";
