<?php
/** Drop-off contact/payload contract without a database or network. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
class WP_Error {
    private $message; private $data;
    function __construct($code, $message, $data = null) { $this->message=$message; $this->data=$data; }
    function get_error_message() { return $this->message; }
    function get_error_data() { return $this->data; }
}
function sanitize_email($value) { return filter_var($value, FILTER_SANITIZE_EMAIL); }
function is_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL); }
function wp_salt($scheme) { return 'offline-only-dropoff-test'; }
function current_time($type, $gmt = false) { return gmdate('Y-m-d H:i:s'); }
function wp_remote_post() { throw new RuntimeException('No network request is allowed.'); }
ob_start(); require dirname(__DIR__, 2).'/run_test.php'; ob_end_clean();
function draft_contract($ok, $message) { if (!$ok) { throw new RuntimeException($message); } }
$tracking = array_fill_keys(TLIT_Attribution::keys(), 'offline');
$tracking['landing_page']='https://example.invalid/course?private=remove'; $tracking['referrer']='https://example.invalid/origin?private=remove';
$draft=(object)['id'=>8, 'request_id'=>'01234567-89ab-cdef-0123-456789abcdef', 'name'=>'Offline Learner', 'phone'=>'+447700900123',
    'email'=>'', 'source'=>'general', 'page_variant'=>'oracle_financials', 'submission_url'=>'https://example.invalid/course',
    'created_at'=>'2026-11-30 01:00:00', 'lifecycle_status'=>'otp_failed', 'otp_requested_at'=>null, 'current_step'=>5, 'total_steps'=>8,
    'payload'=>json_encode(['tracking'=>$tracking, 'values'=>['goal'=>'Finance career','name'=>'Offline Learner','phone'=>'+447700900123','otp'=>'private-code','challenge'=>'private-challenge'],
        'details'=>['preferred_call_time'=>'Evening','password'=>'private-password']])];
$row=TLIT_LP_Leads::draft_review_candidate($draft);
draft_contract(!$row instanceof WP_Error && $row->email==='' && $row->phone===$draft->phone && !(int)$row->otp_verified, 'A valid phone permits an unverified drop-off with optional email.');
draft_contract($row->id===0 && $row->lead_status==='new' && $row->crm_status==='pending' && $row->crm_attempts===0, 'Preparing a review does not imply storage, qualification or delivery.');
$payload=json_decode($row->payload,true);
draft_contract($payload['dropoff_reference']==='FD-8' && $payload['details']['form_completion']==='OTP failed / expired' && $payload['details']['form_progress']==='Step 5 of 8', 'Preserve the original journey and verification state.');
foreach (TLIT_Attribution::keys() as $key) {
    $expected=in_array($key,['landing_page','referrer'],true)?explode('?', $tracking[$key])[0]:$tracking[$key];
    draft_contract($payload['tracking'][$key]===$expected, 'Retain captured attribution '.$key);
}
draft_contract($payload['goal']==='Finance career' && $payload['details']['preferred_call_time']==='Evening' && !str_contains($row->payload,'private-'), 'Keep captured answers and exclude authentication fields.');
foreach (['phone'=>'', 'name'=>'', 'email'=>'invalid', 'source'=>'unsupported'] as $key=>$value) {
    $invalid=clone $draft; $invalid->$key=$value;
    draft_contract(TLIT_LP_Leads::draft_review_candidate($invalid) instanceof WP_Error, 'Reject invalid '.$key.' before a handoff.');
}
$pending = ['lifecycle_status'=>'otp_pending', 'otp_requested_at'=>gmdate('Y-m-d H:i:s', time()-360)];
draft_contract(TLIT_LP_Leads::draft_status($pending) === 'otp_failed', 'Existing drafts keep their five-minute expiry.');
$pending['otp_expires_at'] = gmdate('Y-m-d H:i:s', time()+240);
draft_contract(TLIT_LP_Leads::draft_status($pending) === 'otp_pending', 'A WhatsApp challenge is still pending at six minutes.');
$pending['otp_expires_at'] = gmdate('Y-m-d H:i:s', time()-1);
draft_contract(TLIT_LP_Leads::draft_status($pending) === 'otp_failed', 'The server-recorded deadline expires the draft.');

echo "PASS: drop-off candidate preserves contact, OTP state, answers and all attribution; no database or network.\n";
