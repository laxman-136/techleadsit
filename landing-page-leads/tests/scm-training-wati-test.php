<?php
/** Provider and enquiry storage fixtures. This test makes no network calls. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ABSPATH', true);
putenv('TLIT_WATI_API_HOST=https://live-mt-server.wati.io');
putenv('TLIT_WATI_API_TOKEN=offline-test-fixture');
$GLOBALS['expected_wati_token'] = 'offline-test-fixture';

class WP_Error {
    public function __construct(public $code, public $message, public $data = []) {}
}
class WP_REST_Response {
    public function __construct(public $data, public $status) {}
}
function add_action(...$args) {}
function add_option($key, $value, $deprecated = '', $autoload = null) {
    if (isset($GLOBALS['locks'][$key])) { return false; }
    $GLOBALS['locks'][$key] = $value;
    return true;
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function is_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL); }
function home_url($path = '') { return 'https://example.test'.$path; }
function wp_json_encode($value) { return json_encode($value); }
function get_option($key, $default = false) { return $GLOBALS['bridge_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['bridge_options'][$key] = $value; return true; }
function wp_parse_args($value, $defaults) { return array_replace($defaults, $value); }
function wp_salt($scheme) { return 'offline-credential-encryption-fixture'; }
function wp_clear_scheduled_hook($hook) {}
function wp_generate_uuid4() { return '6bbe6eff-0123-4abc-8bde-765f12cfe492'; }
function get_transient($key) { return $GLOBALS['cache'][$key]['value'] ?? false; }
function set_transient($key, $value, $ttl) { $GLOBALS['cache'][$key] = compact('value', 'ttl'); return true; }
function delete_transient($key) { unset($GLOBALS['cache'][$key]); }
function delete_option($key) { unset($GLOBALS['locks'][$key]); }
function wp_remote_retrieve_response_code($response) { return $response['status']; }
function wp_remote_retrieve_body($response) { return json_encode($response['body']); }

function techleadsit_send_vispl_sms($phone, $code, $name, $international = false) {
    $GLOBALS['calls'][] = ['channel' => 'sms', 'code' => $code, 'international' => $international];
    $outcome = $GLOBALS['sms_outcome'];
    return ['success' => $outcome === 'submitted', 'outcome' => $outcome];
}
function wp_safe_remote_post($url, $args) {
    check($args['headers']['Authorization'] === 'Bearer '.$GLOBALS['expected_wati_token'], 'Use the configured Wati credential.');
    $payload = json_decode($args['body'], true);
    $GLOBALS['calls'][] = ['channel' => 'whatsapp', 'url' => $url, 'payload' => $payload];
    return ['status' => 200, 'body' => ['success' => true, 'recipients' => [[
        'local_message_id' => $payload['recipients'][0]['local_message_id'],
        'errors' => $GLOBALS['wati_outcome'] === 'submitted' ? [] : ['provider rejection'],
    ]]]];
}

require dirname(__DIR__).'/api.php';
require_once dirname(__DIR__, 2).'/digital-marketing-integration/techleadsit-digital-marketing.php';
require dirname(__DIR__).'/scm-otp.php';

final class SCM_Wati_Test {
    use TLIT_LP_API, TLIT_LP_SCM_OTP;
    public static $saved = [];
    public static function error($message, $status = 400) { return new WP_Error('test', $message, ['status' => $status]); }
    public static function clean($value, $length) { return is_string($value) ? substr(sanitize_text_field($value), 0, $length) : ''; }
    public static function phone($value) {
        return is_string($value) && preg_match('/\A(?:\+91)?([6-9][0-9]{9})\z/', $value, $matches) ? $matches[1] : '';
    }
    public static function hash($value) { return hash_hmac('sha256', $value, 'test-only'); }
    public static function rate($id, $maximum, $seconds) { return true; }
    public static function lock($id) {
        if (!empty($GLOBALS['locks'][$id])) { return false; }
        $GLOBALS['locks'][$id] = true;
        return $id;
    }
    public static function ingest($payload, $context) {
        $id = $payload['request_id'];
        self::$saved[$id] ??= compact('payload', 'context');
        return ['receipt' => 'LP-1'];
    }
}
final class SCM_Wati_Request {
    public function __construct(private array $data, private string $referer = '') {}
    public function get_header($name) { return $name === 'referer' ? $this->referer : ''; }
    public function get_body() { return json_encode($this->data); }
    public function get_json_params() { return $this->data; }
}

function check($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
    $GLOBALS['assertions'] = ($GLOBALS['assertions'] ?? 0) + 1;
}
function fixtures($sms = 'failed', $wati = 'submitted') {
    unset($GLOBALS['bridge_options'][TLIT_LP_OTP_Delivery::OPTION]);
    $GLOBALS['sms_outcome'] = $sms;
    $GLOBALS['wati_outcome'] = $wati;
    $GLOBALS['cache'] = $GLOBALS['locks'] = $GLOBALS['calls'] = SCM_Wati_Test::$saved = [];
}
function scm_wati_request($changes = []) {
    return new SCM_Wati_Request(array_replace([
        'registrationId' => '6bbe6eff-0123-4abc-8bde-765f12cfe493',
        'intent' => 'demo', 'source' => 'inline', 'website' => '',
        'phone' => '+919876543210', 'name' => 'Offline SCM Test', 'email' => 'offline@example.test',
        'question' => 'Fees and upcoming batches', 'goal' => 'Switch careers',
    ], $changes));
}

fixtures();
check(is_wp_error(SCM_Wati_Test::scm_training_registration(scm_wati_request())) && !SCM_Wati_Test::$saved, 'Missing OTP must not save an enquiry.');
$issued = SCM_Wati_Test::scm_training_otp(scm_wati_request());
$calls = $GLOBALS['calls'];
check($issued['channel'] === 'whatsapp' && $issued['expiresIn'] === 600 && count($calls) === 2, 'Definite SMS rejection falls back to WhatsApp for 600 seconds.');
check($calls[0]['channel'] === 'sms' && $calls[1]['url'] === 'https://live-mt-server.wati.io/api/ext/v3/messageTemplates/send', 'Use VISPL first, then the Wati V3 endpoint.');
$recipient = $calls[1]['payload']['recipients'][0];
check($calls[1]['payload']['template_name'] === 'ads_otp' && $calls[1]['payload']['channel'] === '918499977721'
    && $recipient['target'] === '919876543210' && $recipient['custom_params'] === [['name' => '1', 'value' => $calls[0]['code']]], 'Wati uses the approved template, sender, recipient and fresh OTP parameter.');
$challenge = $issued['challenge'];
$key = 'tlit_lp_scm_otp_'.SCM_Wati_Test::hash($challenge);
check($GLOBALS['cache'][$key]['ttl'] === 600 && get_transient($key)['expires'] >= time() + 599, 'WordPress persists the WhatsApp expiry.');
check(!SCM_Wati_Test::$saved && is_wp_error(SCM_Wati_Test::scm_training_registration(scm_wati_request(['challenge'=>$challenge, 'otp'=>'0000']))), 'Delivery and a wrong code cannot save an enquiry.');
$valid = scm_wati_request(['challenge'=>$challenge, 'otp'=>$calls[0]['code']]);
check(is_wp_error(SCM_Wati_Test::scm_training_registration(scm_wati_request(['challenge'=>$challenge, 'otp'=>$calls[0]['code'], 'phone'=>'+919876543211']))) && !SCM_Wati_Test::$saved, 'Phone mismatch must not save.');
$result = SCM_Wati_Test::scm_training_registration($valid);
check(($result['success'] ?? false) && count(SCM_Wati_Test::$saved) === 1, 'Correct WhatsApp code saves one enquiry.');
$saved = array_values(SCM_Wati_Test::$saved)[0];
check($saved['context']['otp_verified'] && $saved['payload']['details']['phone_verification'] === 'OTP verified via four-digit WhatsApp code', 'The saved enquiry records verified WhatsApp delivery.');
check(SCM_Wati_Test::scm_training_registration($valid) === $result && count(SCM_Wati_Test::$saved) === 1, 'Retry returns the same enquiry without creating another.');

fixtures();
$issued = SCM_Wati_Test::scm_training_otp(scm_wati_request());
$key = 'tlit_lp_scm_otp_'.SCM_Wati_Test::hash($issued['challenge']);
$GLOBALS['cache'][$key]['value']['expires'] = time();
check(is_wp_error(SCM_Wati_Test::scm_training_registration(scm_wati_request(['challenge'=>$issued['challenge'],'otp'=>$GLOBALS['calls'][0]['code']])))
    && !SCM_Wati_Test::$saved, 'Expired WhatsApp code must not save.');

fixtures('submitted');
$issued = SCM_Wati_Test::scm_training_otp(scm_wati_request());
check($issued['channel'] === 'sms' && $issued['expiresIn'] === 300 && count($GLOBALS['calls']) === 1, 'Successful VISPL keeps the SMS path.');
fixtures('unknown');
check(is_wp_error(SCM_Wati_Test::scm_training_otp(scm_wati_request())) && count($GLOBALS['calls']) === 1, 'Uncertain VISPL outcome does not send twice.');
fixtures('failed', 'rejected');
check(is_wp_error(SCM_Wati_Test::scm_training_otp(scm_wati_request())) && count($GLOBALS['calls']) === 2 && !SCM_Wati_Test::$saved, 'Wati rejection does not allow an enquiry.');
fixtures();
$issued = SCM_Wati_Test::scm_otp(scm_wati_request());
check(($issued['channel'] ?? '') === 'whatsapp' && count($GLOBALS['calls']) === 2, 'SCM course OTP shares SMS-first fallback.');

fixtures();
$event = scm_wati_request(['phone'=>'+6581234567']);
$issued = SCM_Wati_Test::scm_event_otp($event);
check(($issued['channel'] ?? '') === 'whatsapp' && $GLOBALS['calls'][0]['international'] &&
    $GLOBALS['calls'][1]['payload']['recipients'][0]['target'] === '6581234567', 'SCM event fallback preserves the international calling code.');

fixtures();
$GLOBALS['bridge_options'][TLIT_LP_OTP_Delivery::OPTION] = [
    'default'=>'mixed', 'pages'=>['oracle-fusion-financials-course-online'=>'sms'],
];
$financials = new SCM_Wati_Request(['phone'=>'9876543210','name'=>'Offline QA','intent'=>'general','otp_page'=>'/ai-powered-digital-marketing-course'],
    'https://example.test/oracle-fusion-financials-course-online/');
check(is_wp_error(SCM_Wati_Test::otp($financials)) && count($GLOBALS['calls']) === 1, 'A known Financials referer uses its SMS-only override.');
fixtures();
$digital = new SCM_Wati_Request(['phone'=>'9876543210','name'=>'Offline QA','intent'=>'brochure','otp_page'=>'/ai-powered-digital-marketing-course/'],
    'https://example.test/');
$issued = SCM_Wati_Test::otp($digital);
$key = 'tlit_lp_otp_'.SCM_Wati_Test::hash($issued['challenge']);
check($issued['channel'] === 'whatsapp' && $issued['expires_in'] === 600 && $GLOBALS['cache'][$key]['ttl'] === 600 &&
    count($GLOBALS['calls']) === 2, 'Modern Digital Marketing forms use the site default and persist the WhatsApp expiry.');
fixtures();
$GLOBALS['bridge_options'][TLIT_LP_OTP_Delivery::OPTION] = [
    'default'=>'sms', 'pages'=>['ai-powered-digital-marketing'=>'whatsapp'],
];
$digital = new SCM_Wati_Request(['phone'=>'9876543210','name'=>'Offline QA'], 'https://example.test/ai-powered-digital-marketing/');
$issued = tlit_dm_send($digital);
$key = 'tlit_dm_ch_'.tlit_dm_hash($issued->data['challenge']);
check($issued->data['channel'] === 'whatsapp' && $issued->data['expires_in'] === 600 && $GLOBALS['cache'][$key]['ttl'] === 600 &&
    array_column($GLOBALS['calls'], 'channel') === ['whatsapp'], 'WhatsApp-only Digital Marketing never calls VISPL.');

fixtures();
$GLOBALS['bridge_options'][TLIT_LP_OTP_Delivery::OPTION] = ['default'=>'whatsapp'];
$unmanaged = new SCM_Wati_Request(['phone'=>'9876543210','name'=>'Offline QA','intent'=>'general','otp_page'=>'/free-sql-training-44819/']);
check(is_wp_error(SCM_Wati_Test::otp($unmanaged)) && array_column($GLOBALS['calls'], 'channel') === ['sms'], 'Unmanaged callers keep their existing SMS policy.');

$sanitized = TLIT_LP_OTP_Delivery::sanitize(['default'=>['invalid'], 'pages'=>[
    'oracle-fusion-scm-course-it'=>'sms', 'oracle-fusion-scm-training-course-it'=>'',
    'ai-powered-digital-marketing'=>['invalid'], 'free-sql-training-44819'=>'whatsapp',
]]);
check($sanitized === ['default'=>'mixed','pages'=>['oracle-fusion-scm-course-it'=>'sms']], 'Only known page overrides and delivery modes can be saved.');
putenv('TLIT_WATI_API_HOST');
putenv('TLIT_WATI_API_TOKEN');
require_once dirname(__DIR__, 2).'/conversation-bridge/includes/whatsapp-registration.php';
$GLOBALS['wpdb'] = new class {
    public $prefix = 'offline_';
    public function query($statement) { return 0; }
};
$GLOBALS['bridge_options']['tlit_cb_whatsapp_schema'] = TLIT_CB_WhatsApp_Registration::SCHEMA;
$GLOBALS['expected_wati_token'] = 'offline-saved-wati-fixture';
check(TLIT_CB_WhatsApp_Registration::save_settings([
    'template' => TLIT_CB_WhatsApp_Registration::TEMPLATE,
    'api_host' => 'https://live-mt-server.wati.io/10247878',
    'api_token' => $GLOBALS['expected_wati_token'],
]) === true, 'Store a Wati connection without enabling registration receipts.');
fixtures('failed');
$issued = SCM_Wati_Test::scm_training_otp(scm_wati_request());
check(($issued['channel'] ?? '') === 'whatsapp' && !SCM_Wati_Test::$saved, 'The saved Bridge credential powers the SCM fallback before any enquiry is saved.');
echo 'SCM Training Wati fallback checks passed ('.$GLOBALS['assertions']." assertions).\n";
