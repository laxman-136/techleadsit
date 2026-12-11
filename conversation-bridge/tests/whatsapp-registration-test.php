<?php
/** Offline queue and Wati response tests. No HTTP requests or real contacts. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
define('TLIT_WATI_API_HOST', 'https://live-mt-server.wati.io');
define('TLIT_WATI_API_TOKEN', 'offline-fixture');
$options = array(); $hooks = array(); $scheduled = array(); $calls = array(); $checks = 0;
class WP_Error { public function __construct(...$args) {} }
function is_wp_error($value) { return $value instanceof WP_Error; }
function get_option($key, $default=false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload=false) { $GLOBALS['options'][$key]=$value; return true; }
function wp_salt($type) { return 'offline-test-only-salt'; }
function add_filter($name,$callback,...$rest) { $GLOBALS['hooks'][$name]=$callback; }
function wp_get_scheduled_event($hook) { return false; }
function wp_next_scheduled($hook) { return false; }
function wp_schedule_event(...$args) { return true; }
function wp_clear_scheduled_hook(...$args) { return true; }
function wp_parse_args($value, $defaults) { return array_merge($defaults,$value); }
function add_action($name, $callback, ...$rest) { $GLOBALS['hooks'][$name]=$callback; }
function wp_generate_uuid4() { static $n=0; return 'fixture-' . ++$n; }
function wp_schedule_single_event($time,$hook,$args) { $GLOBALS['scheduled'][]=array($hook,$args); return true; }
function wp_remote_retrieve_header($value,$name) { return $value['headers'][$name]??''; }
function wp_json_encode($value) { return json_encode($value); }
function wp_remote_retrieve_response_code($value) { return $value['code']; }
function wp_remote_retrieve_body($value) { return $value['body']; }
function wp_safe_remote_post($url,$args) {
    $GLOBALS['calls'][]=array($url,$args);
    if (isset($GLOBALS['response'])) { return $GLOBALS['response']; }
    $body=json_decode($args['body'],true);
    return response(200,array('success'=>true,'recipients'=>array(array('local_message_id'=>$body['recipients'][0]['local_message_id'],'errors'=>array()))));
}
function response($code,$body) { return array('code'=>$code,'body'=>json_encode($body)); }
function check($condition,$message) { $GLOBALS['checks']++; if (!$condition) { throw new RuntimeException($message); } }
class TLIT_LP_Leads {
    public static $rows=array();
    public static function get($id) { return self::$rows[$id]??null; }
    public static function canonical_phone($phone) { return preg_match('/^\+[1-9][0-9]{7,14}$/D',$phone)?$phone:''; }
}
class FixtureDatabase {
    public $prefix='wp_'; public $jobs=array(); public $deny_claim=false;
    public function prepare($sql,...$args) { return array($sql,$args); }
    public function query($query) {
        if (is_string($query) && strpos($query,"SET state='cancelled'")!==false) {
            foreach($this->jobs as &$row) { if($row['state']==='pending') $row['state']='cancelled'; } return 1;
        }
        list($sql,$a)=$query;
        if (strpos($sql,'INSERT IGNORE')===0) {
            if (isset($this->jobs[$a[0]])) return 0;
            $this->jobs[$a[0]]=array('lead_id'=>$a[0],'state'=>$a[1],'template'=>$a[2],'correlation'=>$a[3],'next_attempt'=>$a[6],'phone_hash'=>$a[7]); return 1;
        }
        throw new RuntimeException('Unexpected fixture query');
    }
    public function get_row($query,$format) { return $this->jobs[$query[1][0]]??null; }
    public function update($table,$patch,$where) {
        $id=$where['lead_id']; $row=$this->jobs[$id]??null;
        if (!$row || ($row['state']??'')!==($where['state']??'')) return 0;
        if ($this->deny_claim && ($patch['state']??'')==='sending') return 0;
        $this->jobs[$id]=array_merge($row,$patch); return 1;
    }
}
$wpdb=new FixtureDatabase();
require dirname(__DIR__) . '/includes/whatsapp-registration.php';
$options['tlit_cb_whatsapp_schema']=TLIT_CB_WhatsApp_Registration::SCHEMA;
TLIT_CB_WhatsApp_Registration::register();
check(isset($hooks['tlit_lp_lead_created']), 'Hook completed registration capture');
check(!isset($hooks['tlit_lp_draft_saved'])&&!isset($hooks['tlit_lp_review_saved']), 'Do not depend on drafts or qualification');
$lead=(object)array('id'=>1,'source'=>'general','otp_verified'=>1,'name'=>'Sample Learner','phone'=>'+919000000001');
TLIT_LP_Leads::$rows[1]=$lead;
TLIT_CB_WhatsApp_Registration::queue(1);
check(count($wpdb->jobs)===0, 'Disabled by default');
$options[TLIT_CB_WhatsApp_Registration::OPTION]=array('enabled'=>1,'approved'=>1,'template'=>'registration_completion');
TLIT_CB_WhatsApp_Registration::queue(1); TLIT_CB_WhatsApp_Registration::queue(1);
check(count($wpdb->jobs)===1 && count($scheduled)===1, 'Repeated save queues only once');
check(count($calls)===0, 'Saving never performs synchronous HTTP');
check(!isset($wpdb->jobs[1]['phone'])&&!isset($wpdb->jobs[1]['name']), 'Queue stores no contact snapshot');
$wpdb->deny_claim=true; TLIT_CB_WhatsApp_Registration::send(1);
check(count($calls)===0, 'Worker must own atomic claim');
$wpdb->deny_claim=false; TLIT_CB_WhatsApp_Registration::send(1);
check(count($calls)===1 && $wpdb->jobs[1]['state']==='submitted', 'Accepted recipient becomes submitted');
$sent=json_decode($calls[0][1]['body'],true);
check($sent['channel']==='918499977721'&&$sent['recipients'][0]['target']==='919000000001', 'Correct sender and normalized recipient');
check($sent['recipients'][0]['custom_params']===array(array('name'=>'name','value'=>'Sample Learner')), 'Only approved name parameter sent');
check($calls[0][1]['redirection']===0, 'Credentials never follow redirects');
TLIT_CB_WhatsApp_Registration::send(1);
check(count($calls)===1, 'Submitted job never sends twice');
foreach (array('general','popup','brochure','chatbot_brochure') as $source) {
    $lead->source=$source;
    foreach (array(true, 1, '1') as $verified) {
        $lead->otp_verified=$verified;
        check(TLIT_CB_WhatsApp_Registration::eligible($lead), 'OTP-verified completed form eligible');
    }
    foreach (array(false, 0, '0', null, '', 'true', 'yes', 2) as $unverified) {
        $lead->otp_verified=$unverified;
        check(!TLIT_CB_WhatsApp_Registration::eligible($lead), 'Unverified or invalid verification flag excluded');
    }
    unset($lead->otp_verified);
    check(!TLIT_CB_WhatsApp_Registration::eligible($lead), 'Missing saved verification flag excluded');
}
$lead->otp_verified=1;
foreach (array('dropoff','form_dropoff','chatbot') as $source) {
    $lead->source=$source;
    check(!TLIT_CB_WhatsApp_Registration::eligible($lead), 'Non-form source excluded even with verification flag');
}
$lead->source='chatbot'; check(!TLIT_CB_WhatsApp_Registration::eligible($lead), 'Chat-only contact excluded');
$lead->source='general'; $lead->phone='bad'; check(!TLIT_CB_WhatsApp_Registration::eligible($lead), 'Invalid phone excluded');
check(TLIT_CB_WhatsApp_Registration::outcome(new WP_Error(),'x')==='unknown','Timeout is uncertain');
check(TLIT_CB_WhatsApp_Registration::outcome(response(500,array()),'x')==='unknown','Server failure is uncertain');
check(TLIT_CB_WhatsApp_Registration::outcome(response(403,array()),'x')==='failed','Auth failure tracked');
check(TLIT_CB_WhatsApp_Registration::outcome(response(200,array('success'=>false)),'x')==='failed','HTTP 200 can report failure');
check(TLIT_CB_WhatsApp_Registration::outcome(response(200,array('success'=>true,'recipients'=>array())),'x')==='unknown','Missing recipient is uncertain');
check(TLIT_CB_WhatsApp_Registration::outcome(response(200,array('success'=>true,'recipients'=>array(array('local_message_id'=>'x','errors'=>array('blocked'))))),'x')==='failed','Per-recipient rejection tracked');
$lead->phone='+919000000001'; $lead->id=2; TLIT_LP_Leads::$rows[2]=clone $lead;
TLIT_CB_WhatsApp_Registration::queue(2); $response=new WP_Error(); TLIT_CB_WhatsApp_Registration::send(2); TLIT_CB_WhatsApp_Registration::send(2);
check(count($calls)===2 && $wpdb->jobs[2]['state']==='unknown','Timeout never automatically retries');
$lead->id=3; TLIT_LP_Leads::$rows[3]=clone $lead; TLIT_CB_WhatsApp_Registration::queue(3); unset(TLIT_LP_Leads::$rows[3]); TLIT_CB_WhatsApp_Registration::send(3);
check($wpdb->jobs[3]['state']==='cancelled'&&count($calls)===2,'Deleted lead cancels queued send');
$lead->id=4; $lead->otp_verified=0;
$lead->payload=json_encode(array('otp_verified'=>true));
TLIT_LP_Leads::$rows[4]=clone $lead;
TLIT_CB_WhatsApp_Registration::queue(4);
check(!isset($wpdb->jobs[4]), 'Unverified saved registration never queues even with claimed payload verification');
$lead->id=5; $lead->otp_verified=1; TLIT_LP_Leads::$rows[5]=clone $lead;
TLIT_CB_WhatsApp_Registration::queue(5);
TLIT_LP_Leads::$rows[5]->otp_verified=0;
TLIT_CB_WhatsApp_Registration::send(5);
check($wpdb->jobs[5]['state']==='cancelled'&&count($calls)===2, 'Worker rechecks saved OTP verification before any HTTP');

echo 'WhatsApp registration checks passed (' . $checks . " assertions).\n";
