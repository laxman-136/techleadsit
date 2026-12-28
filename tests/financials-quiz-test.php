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
require __DIR__ . '/../landing-page-leads/journey.php';
$j = tlit_journey_clean(array('device'=>'Mobile','seconds'=>90,'scroll'=>140,'sections'=>array('faq'=>5,'x'=>9),'steps'=>array(4,'6'),'events'=>array(array(1,'cta:call:bar'),array(2,'<script>'),array(3,'submit')),'name'=>'private'));
check($j['scroll']===100 && $j['sections']===array('faq'=>5) && count($j['events'])===2 && !isset($j['name']), 'behaviour data is limited to known timings and codes');
check(tlit_journey_clean('x')===null, 'no behaviour data is fine');
$f = tlit_journey_clean(array('events'=>array(array(1,'faq:10'),array(2,'faq:11'))));
check($f['events']===array(array(1,'faq:10')), 'all ten FAQs are recorded');
echo "PASS: Financials registration questions.\n";
