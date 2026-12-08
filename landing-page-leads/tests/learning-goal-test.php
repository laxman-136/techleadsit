<?php
/** Offline form-answer regression: no database writes or external requests. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ob_start(); require_once dirname(__DIR__, 2).'/run_test.php'; ob_end_clean();
function goal_check($ok, $message) { if (!$ok) { throw new RuntimeException($message); } }
function wp_remote_post() { throw new RuntimeException('External requests are forbidden.'); }
function absint($value) { return abs((int)$value); }
function selected($a,$b,$echo=false) { return $a===$b?' selected="selected"':''; }
function esc_textarea($value) { return htmlspecialchars($value,ENT_QUOTES,'UTF-8'); }
if (!function_exists('wp_date')) {
    function wp_date($format,$time,$zone=null) { return (new DateTimeImmutable('@'.$time))->setTimezone($zone??new DateTimeZone('UTC'))->format($format); }
}
function wp_nonce_url($url,$action) { return $url; }
function wp_nonce_field($action) {}
require_once dirname(__DIR__).'/admin.php';
$wpdb = new class {
    public $prefix='offline_', $row;
    function prepare($sql,...$args) { return $sql; }
    function get_row($sql) { return $this->row; }
};
$expected = [
    'I want to get my first job in finance or ERP.' => 'Land my first SCM or ERP job',
    'I want to increase my salary.' => 'Increase my salary',
    'I want to switch to a new career.' => 'Switch careers',
    'I want to grow into a consultant or lead role.' => 'Move into a consultant or lead role',
    'I want a skill that keeps my career secure.' => 'Build skills for long-term job security',
];
$dom = new DOMDocument();
@$dom->loadHTML(file_get_contents(dirname(__DIR__,2).'/oracle-fusion-scm-live-demo/verified.html'));
$xpath = new DOMXPath($dom);
foreach (['inline-demo-form','demo-form'] as $form) {
    $choices = $xpath->query('//form[@id="'.$form.'"]//input[@name="careerObjective"]');
    goal_check($choices->length === 5, 'Both forms must retain all five choices.');
    foreach ($choices as $index => $input) {
        $label = trim($input->parentNode->textContent);
        goal_check($input->getAttribute('value') === $label && $label === array_values($expected)[$index], 'Submit the exact visible option on '.$form);
    }
}
$row = (object) ['id'=>67, 'page_variant'=>'oracle_scm', 'source'=>'general',
    'submission_url'=>'https://example.invalid/rm-smc-788988/?utm_source=google',
    'created_at'=>'2026-12-07 18:38:00', 'name'=>'Offline Learner', 'phone'=>'+447700900123',
    'email'=>'offline@example.invalid', 'advisor_note'=>'', 'lead_status'=>'potential', 'otp_verified'=>1, 'crm_status'=>'pending', 'crm_message'=>'', 'crm_updated'=>''];
foreach ($expected as $old => $label) {
    foreach (['general','popup'] as $source) {
        $row->source = $source;
        $captured = ['goal'=>$old, 'tracking'=>['campaign_name'=>'Captured campaign'], 'details'=>['event'=>'SCM Batch 80 live demo']];
        $row->payload = json_encode($captured); $original = $row->payload;
        $read = TLIT_LP_Leads::read_payload($row);
        goal_check($read === array_replace($captured,['goal'=>$label]), 'Resolve the selected option without changing tracking or answers.');
        goal_check($row->payload === $original, 'Keep historical payloads and retry fingerprints intact.');
        $wpdb->row = $row;
        ob_start(); (new ReflectionMethod('TLIT_LP_Admin','detail'))->invoke(null,67); $admin_html = ob_get_clean();
        goal_check(str_contains($admin_html,esc_html($label)) && !str_contains($admin_html,esc_html($old)), 'Admin lead details show the exact selected option.');
        $crm = TLIT_LP_Leads::crm_payload($row);
        goal_check(str_contains($crm['fields']['Remarks'], "Goal: $label\n") && str_contains($crm['actions'][0]['text'], "Goal: $label\n"), 'Both CRM Remarks and system note must use the same selected option.');
    }
}
foreach ([
    ['page_variant'=>'oracle_financials'],
    ['submission_url'=>'https://example.invalid/scm-batch-80'],
    ['submission_url'=>'https://example.invalid/oracle-fusion-scm-course-it'],
    ['submission_url'=>''], ['source'=>'chatbot'], ['source'=>'brochure'],
] as $override) {
    $other = (object) array_replace((array)$row, $override);
    goal_check(TLIT_LP_Leads::read_payload($other) === json_decode($other->payload,true), 'Do not reinterpret another form or a record with an unknown route.');
}
foreach (array_merge(array_values($expected),['Custom learner answer','']) as $goal) {
    $row->payload = json_encode(['goal'=>$goal]);
    goal_check(TLIT_LP_Leads::read_payload($row)['goal'] === $goal, 'Keep new, custom and missing answers unchanged.');
}
echo "PASS: exact labels on both SCM forms, all five legacy choices, course isolation, preserved capture data and CRM answers; no network.\n";
