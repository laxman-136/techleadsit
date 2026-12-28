<?php
// Server rules for the current Financials registration questions.
define('ABSPATH', __DIR__);
require __DIR__ . '/../landing-page-leads/financials-bant.php';
function check($ok, $label) { if (!$ok) { fwrite(STDERR, "FAIL: $label\n"); exit(1); } }
$goal = 'To start my career in IT';
$d = array('student_status'=>'Student','fin_english'=>'Yes, comfortably','fin_investment'=>'Yes, I prefer EMI options','fin_attendance'=>'Yes, I will attend','fin_state'=>'Telangana');
check(tlit_financials_quiz_validate($goal, $d), 'complete answers register');
check(!tlit_financials_quiz_validate('Get my first marketing job', $d), 'unknown goal rejected');
foreach (array('fin_english'=>'I can understand but cannot speak','fin_investment'=>'I am looking for a free course only','fin_state'=>'','student_status'=>'') as $k=>$v) check(!tlit_financials_quiz_validate($goal, array_merge($d, array($k=>$v))), "rejects $k");
check(str_starts_with(tlit_financials_quiz_priority($d), 'High'), 'EMI is high priority');
check(str_starts_with(tlit_financials_quiz_priority(array_merge($d, array('fin_investment'=>'I would like to know the course fee first'))), 'Medium'), 'fee enquiry is medium');
$fields = tlit_financials_bant_fields($d);
check($fields['State'] === 'Telangana' && $fields['Demo attendance'] === 'Yes, I will attend', 'answers are visible to staff');
check(tlit_financials_bant_fields(array()) === array(), 'no fields without answers');
echo "PASS: Financials registration questions.\n";
