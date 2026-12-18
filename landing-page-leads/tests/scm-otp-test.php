<?php
// Isolated adapter tests. SMS, transients and persistence are in-memory; no network.
define('ABSPATH', true);
class WP_Error {
    public $code, $message, $data;
    function __construct($code, $message, $data = []) { $this->code=$code; $this->message=$message; $this->data=$data; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function is_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL); }
function home_url($path='') { return 'https://example.test'.$path; }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function set_transient($key,$value,$ttl) { $GLOBALS['transients'][$key]=$value; return true; }
function delete_transient($key) { unset($GLOBALS['transients'][$key]); return true; }
function delete_option($key) { unset($GLOBALS['locks'][$key]); return true; }
function techleadsit_send_vispl_sms($phone,$code,$name,$international=false) {
    $GLOBALS['sms'][]=compact('phone','code','name','international');
    return ['success'=>empty($GLOBALS['sms_failure'])];
}
require __DIR__.'/../api.php';
require_once __DIR__.'/../../digital-marketing-integration/chat-phone.php';
require __DIR__.'/../scm-otp.php';
class SCM_OTP_Test {
    use TLIT_LP_API, TLIT_LP_SCM_OTP;
    static $rows=[], $ingestCalls=0, $rejectRate=false, $storageFailure=false;
    static function error($message,$status=400) { return new WP_Error('test',$message,['status'=>$status]); }
    static function clean($value,$max=500) { return is_string($value)?substr(sanitize_text_field($value),0,$max):''; }
    static function phone($value) {
        if(!is_string($value)||!preg_match('/^[+0-9 ()-]+$/D',$value)) return '';
        $n=preg_replace('/\D/','',$value);
        if(strlen($n)===12&&str_starts_with($n,'91')) $n=substr($n,2);
        return preg_match('/^[6-9][0-9]{9}$/D',$n)?$n:'';
    }
    static function hash($value) { return hash_hmac('sha256',$value,'local-test-only'); }
    static function rate($value,$maximum,$seconds) { return !self::$rejectRate; }
    static function lock($value) {
        $key=self::hash($value);
        if(isset($GLOBALS['locks'][$key])) return false;
        $GLOBALS['locks'][$key]=true; return $key;
    }
    static function ingest($payload,$context=[]) {
        self::$ingestCalls++;
        if(self::$storageFailure) return self::error('Mock storage unavailable',503);
        $id=$payload['request_id']; $fingerprint=hash('sha256',serialize([$payload,$context]));
        if(isset(self::$rows[$id])) {
            if(self::$rows[$id]['fingerprint']!==$fingerprint) return self::error('Changed request',409);
            return ['success'=>true,'receipt'=>self::$rows[$id]['receipt'],'duplicate'=>true];
        }
        $receipt='LP-'.(count(self::$rows)+1);
        self::$rows[$id]=compact('payload','context','fingerprint','receipt');
        return ['success'=>true,'receipt'=>$receipt,'duplicate'=>false];
    }
}
class SCM_Request {
    private $data;
    function __construct($data) { $this->data=$data; }
    function get_body() { return json_encode($this->data); }
    function get_json_params() { return $this->data; }
    function get_body_params() { return $this->data; }
}
function check($value,$message) { if(!$value) throw new RuntimeException($message); }
function fixture($changes=[]) {
    return array_replace([
        'registrationId'=>'11111111-1111-4111-8111-111111111111','intent'=>'demo','source'=>'inline',
        'name'=>'Synthetic SCM QA','email'=>'qa@example.invalid','countryCode'=>'+91','mobile'=>'9123456789',
        'currentStatus'=>'recent-graduate','highestQualification'=>'engineering','codingComfort'=>'none',
        'careerObjective'=>'first-erp-job','startTimeline'=>'one-month','enrollmentDecision'=>'self',
        'trainingBudget'=>'has-budget','targetPackage'=>'4-8','termsAccepted'=>'true','website'=>'',
        'utm_source'=>'facebook','campaign_name'=>'SCM Campaign QA','ad_name'=>'SCM Video QA','adset_name'=>'SCM Freshers QA','ga_client_id'=>'100.200','session_id'=>'300',
    ],$changes);
}
function register($p) { return SCM_OTP_Test::scm_registration(new SCM_Request($p)); }
function send_code($p) {
    delete_transient('tlit_lp_cool_'.SCM_OTP_Test::hash($p['mobile']));
    return SCM_OTP_Test::scm_otp(new SCM_Request([
        'name'=>$p['name'],'phone'=>$p['countryCode'].$p['mobile'],
        'registrationId'=>$p['registrationId'],'intent'=>$p['intent'],'source'=>$p['source'],
    ]));
}
function state_key($challenge) { return 'tlit_lp_scm_otp_'.SCM_OTP_Test::hash($challenge); }

$india=fixture();
check(is_wp_error(register($india))&&SCM_OTP_Test::$ingestCalls===0,'Indian submissions must not reach storage without OTP.');
$foreign=fixture(['registrationId'=>'22222222-2222-4222-8222-222222222222','countryCode'=>'+1','mobile'=>'2025550123','otp_verified'=>true]);
check(!is_wp_error(register($foreign))&&empty($GLOBALS['sms']),'International submissions should not request SMS.');
$row=SCM_OTP_Test::$rows[$foreign['registrationId']];
check(($row['payload']['details']['target_package']??'')==='₹4–8 LPA','Target package must be saved in the main Bridge details.');
check(($row['payload']['details']['training_budget']??'')==='Yes, I have a budget of ₹25,000–₹30,000','Budget answer must retain the selected amount.');
foreach(['campaign_name'=>'SCM Campaign QA','ad_name'=>'SCM Video QA','adset_name'=>'SCM Freshers QA','ga_client_id'=>'100.200','session_id'=>'300'] as $key=>$value)check(($row['payload']['tracking'][$key]??'')===$value,'SCM adapter must preserve '.$key.' in the main Bridge payload.');
check($row['context']['otp_verified']===false&&str_contains($row['payload']['details']['phone_verification'],'international'),'Foreign leads must not be labelled verified, even with forged client flags.');
check(is_wp_error(register(fixture(['countryCode'=>'+9','mobile'=>'19123456789']))),'Splitting the +91 prefix must not bypass OTP.');

$sent=send_code($india);
check(!is_wp_error($sent)&&preg_match('/^[a-f0-9]{48}$/D',$sent['challenge']),'An Indian number should receive an opaque challenge.');
check(!isset($sent['otp'])&&!isset($sent['code']),'The response must never disclose the SMS code.');
$challenge=$sent['challenge']; $key=state_key($challenge); $original=get_transient($key);
$smsCount=count($GLOBALS['sms']);
$cooldown=SCM_OTP_Test::scm_otp(new SCM_Request([
    'name'=>$india['name'],'phone'=>'+91'.$india['mobile'],'registrationId'=>$india['registrationId'],'intent'=>'demo','source'=>'inline',
]));
check(is_wp_error($cooldown)&&$cooldown->data['status']===429&&count($GLOBALS['sms'])===$smsCount,'The resend cooldown must prevent another SMS.');
$valid=fixture(['challenge'=>$challenge,'otp'=>end($GLOBALS['sms'])['code']]);
foreach(['scope'=>'other-page','phone'=>'9876543210','registration_id'=>'other-request','intent'=>'brochure','placement'=>'popup'] as $field=>$value) {
    set_transient($key,array_replace($original,[$field=>$value]),300);
    check(is_wp_error(register($valid)),'Challenge binding failed for '.$field);
}
set_transient($key,$original,300);
$wrong=$valid;$wrong['otp']=$valid['otp']==='1234'?'1235':'1234';
for($i=0;$i<5;$i++) check(is_wp_error(register($wrong)),'Wrong codes must be rejected.');
check(is_wp_error(register($valid)),'Five failed attempts must lock out the challenge.');

$resent=send_code($india);
check(get_transient($key)===false,'A successful resend must invalidate the old challenge.');
$valid=fixture(['challenge'=>$resent['challenge'],'otp'=>end($GLOBALS['sms'])['code']]);
$saved=register($valid);
check(!is_wp_error($saved)&&SCM_OTP_Test::$rows[$india['registrationId']]['context']['otp_verified']===true,'A verified Indian lead must be marked verified.');
$retry=register($valid);
check(!is_wp_error($retry)&&$retry['receipt']===$saved['receipt']&&count(SCM_OTP_Test::$rows)===2,'An exact retry must reuse the receipt without duplicating the lead.');
check(is_wp_error(register(array_replace($valid,['email'=>'changed@example.invalid']))),'Changed details must not replay a saved request.');
check(is_wp_error(register(array_replace($valid,['mobile'=>'9876543210']))),'A code must not verify a different phone number.');
check(is_wp_error(register(array_replace($valid,['source'=>'popup']))),'An inline code must not verify the popup.');

$next=fixture(['registrationId'=>'33333333-3333-4333-8333-333333333333']);
$sent=send_code($next);$key=state_key($sent['challenge']);
$p=array_replace($next,['challenge'=>$sent['challenge'],'otp'=>end($GLOBALS['sms'])['code']]);
SCM_OTP_Test::$storageFailure=true;
check(is_wp_error(register($p))&&is_array(get_transient($key)),'A database failure must preserve verification for a legitimate retry.');
SCM_OTP_Test::$storageFailure=false;
check(!is_wp_error(register($p)),'A storage retry with the same code should succeed.');
$expired=get_transient($key);$expired['expires']=time()-1;set_transient($key,$expired,300);
check(is_wp_error(register($p)),'Expired codes must be rejected.');
delete_transient($key);set_transient('tlit_lp_otp_'.SCM_OTP_Test::hash($sent['challenge']),$expired,300);
check(is_wp_error(register($p)),'A generic page challenge must not authorize the SCM adapter.');

SCM_OTP_Test::$rejectRate=true;
check(is_wp_error(send_code($next)),'Rate-limited SMS requests must fail.');
SCM_OTP_Test::$rejectRate=false;
$GLOBALS['sms_failure']=true;
$failed=send_code($next);
check(is_wp_error($failed)&&$failed->data['status']===502,'Gateway failure must not show a usable challenge.');
$option_id=1000;
foreach(['below-4'=>'Below ₹4 LPA','4-8'=>'₹4–8 LPA','job-first'=>'Package isn’t important; I’m looking for a job.'] as $target=>$label) {
    foreach(['no-budget'=>'No budget right now','has-budget'=>'Yes, I have a budget of ₹25,000–₹30,000'] as $budget=>$budget_label) {
        $id=sprintf('%08x-0000-4000-8000-%012x',++$option_id,$option_id);
        $form=fixture(['registrationId'=>$id,'countryCode'=>'+1','mobile'=>'2025550123','targetPackage'=>$target,'trainingBudget'=>$budget,'highestQualification'=>'computer-studies','careerObjective'=>'explore','startTimeline'=>'exploring']);
        check(!is_wp_error(register($form)),'All requested package and budget options must be accepted.');
        $stored=SCM_OTP_Test::$rows[$id]['payload'];
        check($stored['details']['target_package']===$label&&$stored['details']['training_budget']===$budget_label,'Selected package and budget must be retained exactly.');
        check($stored['details']['highest_qualification']==='BCA / MCA / B.Sc (IT/CS)','Education must include MCA.');
        check($stored['goal']==='Casual Exploring Options'&&$stored['timeline']==='Casual Exploring Options','Exploration labels must match the form.');
    }
}
foreach([['targetPackage'=>''],['targetPackage'=>'unknown'],['trainingBudget'=>'fee-first'],['trainingBudget'=>'skills'],['enrollmentDecision'=>'employer']] as $invalid) {
    check(is_wp_error(register(fixture(array_merge(['countryCode'=>'+1','mobile'=>'2025550123'], $invalid)))),'Missing/unknown or removed form options must not reach storage.');
}
echo "PASS: SCM package, budget, MCA and exploration choices; India-only OTP enforcement, international bypass, request binding, resend, expiry, safe retries and SMS failures. No real SMS sent.\n";

$GLOBALS['sms_failure'] = false;
$eventId = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$tracking = array_fill_keys(TLIT_Attribution::keys(), 'offline-test');
$tracking['landing_page'] = 'https://example.test/original';
$tracking['referrer'] = 'https://example.test/referral';
$eventForm = ['registrationId'=>$eventId,'intent'=>'demo','source'=>'inline','name'=>'Event QA',
    'email'=>'event@example.invalid','phone'=>'+919876543210','goal'=>'Land my first SCM or ERP job','tracking'=>$tracking];
$eventSend = static function ($p) {
    delete_transient('tlit_lp_cool_'.SCM_OTP_Test::hash(SCM_OTP_Test::phone($p['phone'])));
    return SCM_OTP_Test::scm_event_otp(new SCM_Request($p));
};
$eventSave = static function ($p) { return SCM_OTP_Test::scm_event_registration(new SCM_Request($p)); };
$before = SCM_OTP_Test::$ingestCalls;
check(is_wp_error($eventSave($eventForm)), 'Event requires OTP before capture.');
check(is_wp_error($eventSend(array_replace($eventForm,['phone'=>'+65','country'=>'SG']))), 'The event rejects an incomplete international number.');
$issued = $eventSend($eventForm);
$eventForm['challenge'] = $issued['challenge'];
$eventForm['otp'] = end($GLOBALS['sms'])['code'];
$otherCode = $eventForm['otp'] === '1111' ? '2222' : '1111';
check(is_wp_error($eventSave(array_replace($eventForm,['otp'=>$otherCode]))), 'An incorrect event code cannot save.');
check(is_wp_error($eventSave(array_replace($eventForm,['source'=>'popup']))), 'Event code is bound to the form placement.');
$courseForm = fixture(['registrationId'=>$eventId,'mobile'=>'9876543210','challenge'=>$issued['challenge'],'otp'=>$eventForm['otp']]);
check(is_wp_error(register($courseForm)), 'Event challenge cannot authorize course registration.');
check(SCM_OTP_Test::$ingestCalls===$before, 'Invalid event attempts never reach storage.');
$stored = $eventSave($eventForm);
check(!is_wp_error($stored) && $stored['registrationId']===$eventId && $eventSave($eventForm)===$stored, 'Verified event retries return the same Bridge receipt.');
$row = SCM_OTP_Test::$rows[$eventId];
check($row['context']===['source'=>'general','otp_verified'=>true] && $row['payload']['tracking']===$tracking &&
    $row['payload']['goal']===$eventForm['goal'] && $row['payload']['page_variant']==='oracle_scm' &&
    $row['payload']['submission_url']===home_url('/rm-smc-788988'), 'Verified event capture retains all fields and the actual acquisition context.');

// Every current and cached choice is accepted and stored verbatim after OTP.
foreach (array_merge(array_keys(SCM_OTP_Test::scm_event_goal_labels()), array_values(SCM_OTP_Test::scm_event_goal_labels())) as $index => $goal) {
    $choice = array_replace($eventForm, ['registrationId'=>sprintf('dddddddd-dddd-4ddd-8ddd-%012d', $index), 'goal'=>$goal]);
    $issuedChoice = $eventSend($choice);
    $choice['challenge'] = $issuedChoice['challenge'];
    $choice['otp'] = end($GLOBALS['sms'])['code'];
    $receipt = $eventSave($choice);
    check(!is_wp_error($receipt) && $eventSave($choice) === $receipt, 'Both new and cached goal choices retain idempotent OTP retries.');
    check(SCM_OTP_Test::$rows[$choice['registrationId']]['payload']['goal'] === $goal, 'Save the submitted goal without relabelling its fingerprint.');
    check(is_wp_error($eventSave(array_replace($choice,['goal'=>'Unrecognized goal']))), 'Unknown choices must be rejected.');
}

// A Singapore number (including its calling code) can look like a ten-digit Indian mobile.
$international = array_replace($eventForm, [
    'registrationId'=>'cccccccc-cccc-4ccc-8ccc-cccccccccccc', 'source'=>'popup',
    'country'=>'SG', 'phone'=>'+6581234567',
]);
unset($international['challenge'], $international['otp']);
check(is_wp_error($eventSave($international)), 'International event registration still requires verification.');
check(is_wp_error($eventSend(array_replace($international,['country'=>'IN']))), 'Country selection must agree with the submitted calling code.');
$issued = $eventSend($international);
$message = end($GLOBALS['sms']);
check(!is_wp_error($issued) && $message['phone']===$international['phone'] && $message['international'],
    'Mock SMS must target the exact international phone in international mode.');
check(is_wp_error(SCM_OTP_Test::scm_event_otp(new SCM_Request($international))), 'International requests retain the SMS cooldown.');
$international['challenge'] = $issued['challenge'];
$international['otp'] = $message['code'];
check(is_wp_error($eventSave(array_replace($international,['country'=>'IN','phone'=>'+916581234567']))),
    'A code for +65 cannot verify a +91 number with the same ten trailing digits.');
$result = $eventSave($international);
check(!is_wp_error($result) && $eventSave($international)===$result, 'Verified international retries must return the same receipt.');
$row = SCM_OTP_Test::$rows[$international['registrationId']];
check($row['payload']['phone']===$international['phone'] && $row['context']===['source'=>'popup','otp_verified'=>true] &&
    $row['payload']['tracking']===$tracking, 'The Bridge must receive the verified number, popup source and original attribution.');
echo "PASS: Batch 80 event OTP for Indian and international numbers, country binding, receipt retries, course isolation and all hidden tracking fields.\n";

$trainingSave = static fn($p) => SCM_OTP_Test::scm_training_registration(new SCM_Request($p));
foreach (['inline'=>'+919123456789','popup'=>'+6581234567'] as $source=>$number) {
    $request = [
        'registrationId'=>($source==='inline'?'abcde123':'abcde456').'-1111-4111-8111-111111111111',
        'intent'=>'demo', 'source'=>$source, 'name'=>'Synthetic QA', 'phone'=>$number, 'email'=>'qa@example.invalid',
        'question'=>'Fees and upcoming batches', 'goal'=>$source==='inline'?'Switch careers':'', 'tracking'=>$tracking,
    ];
    delete_transient('tlit_lp_cool_'.SCM_OTP_Test::hash($source==='inline'?'9123456789':$number));
    $india = str_starts_with($number, '+91');
    $smsCount = count($GLOBALS['sms']);
    $missingEmail = $request;
    unset($missingEmail['email']);
    check(is_wp_error(SCM_OTP_Test::scm_training_otp(new SCM_Request($missingEmail))) && count($GLOBALS['sms']) === $smsCount,
        'Missing email must be caught before an SMS is sent.');
    $issued = SCM_OTP_Test::scm_training_otp(new SCM_Request($request));
    if ($india) {
        check(!is_wp_error($issued), 'Indian numbers can request a code.');
        check(is_wp_error($trainingSave($request)), 'Indian registrations require OTP.');
        $request['challenge'] = $issued['challenge'];
        $request['otp'] = end($GLOBALS['sms'])['code'];
        check(is_wp_error($eventSave($request)), 'Training codes cannot verify an event.');
    } else {
        check(is_wp_error($issued) && count($GLOBALS['sms']) === $smsCount, 'International numbers cannot trigger an SMS.');
        check(is_wp_error($trainingSave(array_replace($request, ['registrationId'=>'invalid']))), 'Require a valid request ID.');
        check(is_wp_error($trainingSave(array_replace($request, ['phone'=>'+658']))), 'Reject incomplete foreign numbers.');
        SCM_OTP_Test::$rejectRate = true;
        check(is_wp_error($trainingSave($request)), 'International forms retain registration rate limits.');
        SCM_OTP_Test::$rejectRate = false;
    }
    check(is_wp_error($trainingSave(array_replace($request,['email'=>'invalid']))), 'Reject invalid training email.');
    check(is_wp_error($trainingSave(array_replace($request,['question'=>'Other']))), 'Reject unknown topics.');
    $saved = $trainingSave($request);
    check(!is_wp_error($saved) && $saved===$trainingSave($request), 'Exact retry returns the same training receipt.');
    $row = SCM_OTP_Test::$rows[$request['registrationId']];
    check($row['payload']['email'] === $request['email'], 'Training registration saves the email supplied on the initial form.');
    check($row['context']['otp_verified'] === $india && $row['payload']['submission_url']===home_url('/oracle-fusion-scm-training-course-it') &&
        $row['payload']['goal']===$request['goal'] && $row['payload']['question']===$request['question'] &&
        $row['payload']['tracking']===$tracking, 'Training answers and attribution reach the Bridge.');
}
echo "PASS: SCM training India-only OTP, direct international requests, receipts and tracking.\n";

$saleSave = static fn($p) => SCM_OTP_Test::scm_sale_registration(new SCM_Request($p));
$sale = [
    'registrationId'=>'abcd1234-1111-4111-8111-111111111111',
    'intent'=>'sale', 'source'=>'popup', 'name'=>'Synthetic QA', 'phone'=>'+919123456789',
    'email'=>'qa@example.invalid', 'course'=>'HCM', 'consent'=>true, 'tracking'=>$tracking,
];
delete_transient('tlit_lp_cool_'.SCM_OTP_Test::hash('9123456789'));
check(is_wp_error($saleSave($sale)), 'Indian sale enquiries require OTP.');
$issued = SCM_OTP_Test::scm_sale_otp(new SCM_Request($sale));
check(!is_wp_error($issued), 'Sale enquiries can request their own OTP.');
$sale['challenge'] = $issued['challenge'];
$sale['otp'] = end($GLOBALS['sms'])['code'];
$training = array_replace($sale, ['intent'=>'demo','question'=>'Fees and upcoming batches']);
check(is_wp_error($trainingSave($training)), 'Sale challenges cannot verify training requests.');
check(is_wp_error($saleSave(array_replace($sale,['consent'=>false]))), 'Sale enquiries require contact permission.');
check(is_wp_error($saleSave(array_replace($sale,['course'=>'Unknown']))), 'Sale enquiries only accept listed courses.');
$saved = $saleSave($sale);
check(!is_wp_error($saved) && $saved===$saleSave($sale), 'Verified sale retries return the same receipt.');
$row = SCM_OTP_Test::$rows[$sale['registrationId']];
check($row['context']===['source'=>'popup','otp_verified'=>true] &&
    $row['payload']['submission_url']===home_url('/oracle-fusion-scm-sale') &&
    $row['payload']['page_variant']==='oracle_hcm' && $row['payload']['tracking']===$tracking &&
    $row['payload']['details']['course_of_interest']==='HCM' &&
    $row['payload']['details']['contact_permission']==='Granted for this enquiry',
    'The Bridge receives the selected course, permissions, verification state and original attribution.');
$international = array_replace($sale, [
    'registrationId'=>'abcd5678-1111-4111-8111-111111111111', 'phone'=>'+6581234567',
    'source'=>'inline', 'course'=>'WMS',
]);
unset($international['challenge'],$international['otp']);
$smsCount = count($GLOBALS['sms']);
check(is_wp_error(SCM_OTP_Test::scm_sale_otp(new SCM_Request($international))), 'International sale enquiries do not request OTP.');
check(!is_wp_error($saleSave($international)) && count($GLOBALS['sms'])===$smsCount, 'International enquiries save without SMS.');
$row = SCM_OTP_Test::$rows[$international['registrationId']];
check($row['context']===['source'=>'general','otp_verified'=>false] && $row['payload']['page_variant']==='oracle_wms', 'International leads retain their selected course and unverified status.');
function techleadsit_get_course_options($course) {
    check($course === 'offer', 'Only the offer settings control offer SMS.');
    return ['sms_verification_enabled' => $GLOBALS['offer_sms_required'] ?? false];
}
$public = array_replace($international, [
    'registrationId'=>'abcd9999-1111-4111-8111-111111111111', 'phone'=>'+919123456789',
    'pageSlug'=>SCM_OTP_Test::SCM_SALE_PUBLIC_SLUG, 'course'=>'Manufacturing',
]);
$GLOBALS['offer_sms_required'] = true;
check(is_wp_error($saleSave($public)), 'The offer-specific setting can require SMS verification.');
$GLOBALS['offer_sms_required'] = false;
SCM_OTP_Test::$rejectRate = true;
check(is_wp_error($saleSave($public)), 'Direct offer enquiries retain registration rate limits.');
SCM_OTP_Test::$rejectRate = false;
$saved = $saleSave($public);
check(!is_wp_error($saved) && $saved === $saleSave($public), 'Direct offer enquiries save once and retain the receipt.');
$row = SCM_OTP_Test::$rows[$public['registrationId']];
check($row['context']===['source'=>'general','otp_verified'=>false] &&
    $row['payload']['submission_url']===home_url('/'.SCM_OTP_Test::SCM_SALE_PUBLIC_SLUG) &&
    $row['payload']['page_variant']==='oracle_manufacturing' &&
    $row['payload']['tracking']===$tracking &&
    count($GLOBALS['sms'])===$smsCount, 'The direct offer path preserves lead attribution and does not mark an Indian number as verified.');
echo "PASS: Sale enquiries preserve legacy OTP, offer settings, selected course and tracking. No real messages sent.\n";
class_alias(SCM_OTP_Test::class, 'TLIT_LP_Leads');
$checkoutSave = static fn($p) => SCM_OTP_Test::scm_sale_checkout(new SCM_Request($p));
$checkoutLead = array_replace($international, [
    'registrationId'=>'abcd9876-1111-4111-8111-111111111111', 'course'=>'Full Stack',
    'phone'=>'+919123456789', 'instanceMonths'=>5, 'amountPaise'=>1, 'payment_page_url'=>'https://example.invalid/',
]);
putenv('TEST_RAZORPAY_KEY_ID=rzp_test_Synthetic123');
putenv('TEST_RAZORPAY_SECRET_KEY=OfflineFixtureOnly');
check(!TLIT_Sale_Payments::test_ready() && is_wp_error($checkoutSave($checkoutLead)),
    'Production cannot use the Test Mode enquiry endpoint.');
$GLOBALS['sale_test_environment']='staging';
check(is_wp_error($checkoutSave(array_replace($checkoutLead,['course'=>'HCM']))), 'The checkout endpoint is restricted to the three supported courses.');
check(is_wp_error($saleSave($checkoutLead)), 'The original Indian enquiry endpoint still requires OTP.');
$smsBeforeCheckout = count($GLOBALS['sms']);
SCM_OTP_Test::$storageFailure = true;
check(is_wp_error($checkoutSave($checkoutLead)), 'Do not return checkout if saving the enquiry fails.');
SCM_OTP_Test::$storageFailure = false;
foreach (['PPM'=>'oracle_ppm','Manufacturing'=>'oracle_manufacturing','Full Stack'=>'full_stack'] as $course=>$variant) {
    $candidate = array_replace($checkoutLead, [
        'course'=>$course, 'registrationId'=>sprintf('ecba1234-1111-4111-8111-%012d', count(SCM_OTP_Test::$rows)),
    ]);
    $beforeCapture = count(SCM_OTP_Test::$rows);
    $saved = $checkoutSave($candidate);
    check($saved['checkout']['url']===home_url('/oracle-fusion-scm-sale?checkout='.$variant) &&
        is_string($saved['checkout']['test_context']) &&
        $saved===$checkoutSave($candidate) && count(SCM_OTP_Test::$rows)===$beforeCapture+1,
        'Return the matching checkout after a deduplicated save.');
    $row = SCM_OTP_Test::$rows[$candidate['registrationId']];
    check($row['payload']['page_variant']===$variant && !isset($row['payload']['details']['instance_duration']) &&
        $row['payload']['submission_url']===home_url('/'.SCM_OTP_Test::SCM_SALE_PUBLIC_SLUG) &&
        $row['payload']['tracking']===$tracking && $row['context']['otp_verified']===false &&
        count($GLOBALS['sms'])===$smsBeforeCheckout,
        'Checkout captures the course and attribution without accepting a front-end duration or sending SMS.');
    check(TLIT_Sale_Payments::prices($variant)===[3=>1199900,5=>1399900], 'Use both confirmed base prices for the selected course.');
}
check(TLIT_Sale_Payments::prices('oracle_hcm')===[], 'Do not show checkout prices for unsupported courses.');
$billing = ['country'=>'IN','months'=>5,'address'=>'123 Synthetic Lane','city'=>'Hyderabad','state'=>'Telangana','postal_code'=>'500081'];
$buyer = array_replace($checkoutLead,['registrationId'=>'ecba4321-1111-4111-8111-111111111111','billing'=>$billing]);
check(is_wp_error($checkoutSave(array_replace($buyer,['billing'=>array_replace($billing,['postal_code'=>'wrong'])]))), 'Invalid billing details cannot create a checkout lead.');
check(!is_wp_error($checkoutSave($buyer)), 'Checkout captures valid Indian billing details before payment.');
$details = SCM_OTP_Test::$rows[$buyer['registrationId']]['payload']['details'];
check($details['billing_postal_code']==='500081' && $details['billing_address']==='123 Synthetic Lane' &&
    $details['billing_country']==='India' && $details['instance_duration']==='5 months',
    'The saved lead retains the actual checkout answers.');

echo "PASS: all three course checkout destinations and both base prices. No SMS or payment requests sent.\n";

// Use synthetic credentials and intercept the Razorpay transport.
function wp_get_environment_type() { return $GLOBALS['sale_test_environment'] ?? 'production'; }
function get_option($name, $default = false) { return $default; }
function wp_json_encode($data) { return json_encode($data); }
function wp_remote_retrieve_response_code($response) { return 200; }
function wp_remote_retrieve_body($response) { return json_encode($response); }
function wp_safe_remote_request($url, $args) {
    $GLOBALS['sale_payment_calls'][] = [$url,$args['method']];
    if ($url==='https://api.razorpay.com/v1/orders' && $args['method']==='POST') {
        $order = json_decode($args['body'], true);
        check($order['currency']==='INR' && $order['amount']===1415882, 'Server calculates the 3-month amount with 18% GST.');
        return ['id'=>'order_Synthetic123','amount'=>$order['amount'],'currency'=>'INR'];
    }
    if ($url==='https://api.razorpay.com/v1/payments/pay_Synthetic123' && $args['method']==='GET') {
        return $GLOBALS['sale_mock_capture'];
    }
    throw new RuntimeException('Unmocked payment endpoint');
}
check(TLIT_Sale_Payments::india_quote(1399900)===['base'=>1399900,'gst'=>251982,'total'=>1651882], 'Calculate GST in integer paise.');
$context = TLIT_Sale_Payments::test_context('PPM','LP-12345');
$request = ['context'=>$context,'months'=>3,'billing_country'=>'IN','amount'=>1];
check(is_wp_error(TLIT_Sale_Payments::test_order(array_replace($request,['billing_country'=>'US']))), 'Only Indian billing can use the configured GST checkout.');
check(is_wp_error(TLIT_Sale_Payments::test_order(array_replace($request,['context'=>$context.'x']))), 'Reject an altered context.');
$bound = TLIT_Sale_Payments::test_context('PPM','LP-12346',5);
check(is_wp_error(TLIT_Sale_Payments::test_order(array_replace($request,['context'=>$bound]))),
    'A signed five-month checkout cannot create a three-month order.');
$order = TLIT_Sale_Payments::test_order($request);
check($order===TLIT_Sale_Payments::test_order($request) && count($GLOBALS['sale_payment_calls'])===1 &&
    $order['order_id']==='order_Synthetic123' && $order['amount']===1415882 && !isset($order['secret']),
    'Reuse test orders and return only public Checkout fields.');
$verification = ['context'=>$context,'razorpay_order_id'=>$order['order_id'],'razorpay_payment_id'=>'pay_Synthetic123','razorpay_signature'=>'wrong'];
check(is_wp_error(TLIT_Sale_Payments::verify_test_payment($verification)) && count($GLOBALS['sale_payment_calls'])===1,
    'Reject a bad signature before requesting payment status.');
$verification['razorpay_signature']=hash_hmac('sha256','order_Synthetic123|pay_Synthetic123','OfflineFixtureOnly');
$GLOBALS['sale_mock_capture']=['id'=>'pay_Synthetic123','order_id'=>'order_Synthetic123','amount'=>1415882,'currency'=>'INR','status'=>'authorized'];
check(is_wp_error(TLIT_Sale_Payments::verify_test_payment($verification)), 'Authorized is different from captured.');
$GLOBALS['sale_mock_capture']['status']='captured';
check(TLIT_Sale_Payments::verify_test_payment($verification)===['success'=>true] &&
    TLIT_Sale_Payments::verify_test_payment($verification)===['success'=>true] && count($GLOBALS['sale_payment_calls'])===3,
    'Verify a matching captured test payment once.');
putenv('TEST_RAZORPAY_KEY_ID');
putenv('TEST_RAZORPAY_SECRET_KEY');
echo "PASS: test-only order creation, GST, retries, signature and capture checks with mocked Razorpay.\n";
