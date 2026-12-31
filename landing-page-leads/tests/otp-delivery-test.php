<?php
/** Offline integration checks. Both provider HTTP calls are replaced by fixtures. */
define('ABSPATH', true);
define('TLIT_WATI_API_HOST', 'https://live-mt-server.wati.io');
define('TLIT_WATI_API_TOKEN', 'offline-fixture');

class WP_Error {
    public function __construct(public $code, public $message, public $data = array()) {}
    public function add_data($data) { $this->data = $data; }
}
class WP_REST_Request {
    public function __construct(private $params) {}
    public function get_params() { return $this->params; }
    public function get_json_params() { return $this->params; }
    public function get_body() { return json_encode($this->params); }
}
class WP_REST_Response {
    public function __construct(public $data, public $status) {}
}
function add_action(...$args) {}
function add_filter(...$args) {}
function register_setting($group, $option, $args) { $GLOBALS['registered'][$option] = array($group, $args); }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function admin_url($file) { return 'https://example.test/wp-admin/' . $file; }
function esc_attr($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function settings_fields($group) { echo '<input type="hidden" name="option_page" value="' . esc_attr($group) . '">'; }
function settings_errors() {}
function checked($value, $expected) { if ($value === $expected) { echo 'checked'; } }
function submit_button($text, ...$args) { echo '<button type="submit">' . $text . '</button>'; }
function plugin_dir_url($file) { return 'https://example.test/'; }
function sanitize_text_field($value) { return is_string($value) ? trim($value) : ''; }
function wp_salt($context) { return 'offline-salt'; }
function wp_generate_uuid4() { return 'offline-message-id'; }
function wp_json_encode($value) { return json_encode($value); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function add_option($key, $value, ...$args) {
    if (isset($GLOBALS['options'][$key])) { return false; }
    $GLOBALS['options'][$key] = $value;
    return true;
}
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function set_transient($key, $value, $ttl) {
    $GLOBALS['transients'][$key] = array('value' => $value, 'ttl' => $ttl, 'until' => $GLOBALS['now'] + $ttl);
    return true;
}
function get_transient($key) {
    $entry = $GLOBALS['transients'][$key] ?? null;
    return $entry && $entry['until'] > $GLOBALS['now'] ? $entry['value'] : false;
}
function delete_transient($key) { unset($GLOBALS['transients'][$key]); }
function wp_remote_retrieve_response_code($response) { return $response['status']; }
function wp_remote_retrieve_body($response) { return json_encode($response['body']); }
function wp_remote_get($url, $args) {
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    preg_match('/login OTP is (\d{4})/', $query['text'], $match);
    $GLOBALS['calls'][] = array('channel' => 'sms', 'code' => $match[1] ?? '');
    if ($GLOBALS['vispl'] === 'timeout') { return new WP_Error('timeout', 'provider timeout'); }
    if ($GLOBALS['vispl'] === 'rejected') {
        return array('status' => 200, 'body' => array('submitResponses' => array(array('state' => 'SUBMIT_REJECTED', 'description' => 'Not accepted'))));
    }
    return array('status' => 200, 'body' => array('submitResponses' => array(array('state' => 'SUBMIT_ACCEPTED', 'statusCode' => 200))));
}
function wp_safe_remote_post($url, $args) {
    $payload = json_decode($args['body'], true);
    $recipient = $payload['recipients'][0];
    $GLOBALS['calls'][] = array('channel' => 'whatsapp', 'url' => $url, 'payload' => $payload, 'code' => $recipient['custom_params'][0]['value']);
    return array('status' => 200, 'body' => array('success' => true, 'recipients' => array(array(
        'local_message_id' => $recipient['local_message_id'],
        'errors' => $GLOBALS['wati'] === 'rejected' ? array('recipient error') : array(),
    ))));
}

require dirname(__DIR__, 2) . '/techleadsit.php';

$checks = 0;
function check($condition, $name) {
    if (!$condition) { throw new RuntimeException($name); }
    $GLOBALS['checks']++;
}
function fixtures($settings = array(), $vispl = 'submitted', $wati = 'submitted') {
    $GLOBALS['options'] = array(TLIT_LP_OTP_Delivery::OPTION => $settings);
    $GLOBALS['transients'] = array();
    $GLOBALS['now'] = time();
    $GLOBALS['calls'] = array();
    $GLOBALS['vispl'] = $vispl;
    $GLOBALS['wati'] = $wati;
}
function otp_request($route, $channel = 'sms') {
    $request = new WP_REST_Request(array('phone' => '9000000000', 'name' => 'Offline Test', 'intent' => 'general', 'channel' => $channel));
    $result = $route($request);
    return $result instanceof WP_REST_Response ? $result->data : $result;
}
function verify_legacy($code) {
    return techleadsit_handle_verify_otp(new WP_REST_Request(array('phone' => '9000000000', 'otp' => $code)));
}

fixtures(array('automatic' => '1', 'manual' => '0'));
techleadsit_register_multi_course_settings();
check($GLOBALS['registered'][TLIT_LP_OTP_Delivery::OPTION][0] === TLIT_LP_OTP_Delivery::GROUP, 'Integrations uses a dedicated settings group');
check(TLIT_LP_OTP_Delivery::sanitize_settings(array('automatic' => array('1'), 'manual' => '1')) === array('automatic' => 0, 'manual' => 1), 'Settings accept only valid checkbox values');
ob_start();
TLIT_LP_OTP_Delivery::render_settings('hcm');
$settings_html = ob_get_clean();
check(strpos($settings_html, '>Integrations</h2>') !== false && strpos($settings_html, '[automatic]') !== false && strpos($settings_html, '[manual]') !== false, 'Integrations displays both controls');
check(strpos($settings_html, TLIT_WATI_API_TOKEN) === false, 'The admin form keeps the Wati credential private');

$routes = array('techleadsit_handle_send_otp', array('TLIT_LP_Leads', 'otp'), 'tlit_dm_send');
foreach ($routes as $route) {
    fixtures();
    $sms = otp_request($route);
    check($sms['channel'] === 'sms' && $sms['expires_in'] === 300 && !$sms['whatsapp_available'], 'SMS by default');
    check(count($GLOBALS['calls']) === 1, 'No Wati call for regular SMS');

    fixtures(array('automatic' => 1), 'rejected');
    $whatsapp = otp_request($route);
    check($whatsapp['channel'] === 'whatsapp' && $whatsapp['expires_in'] === 600, 'Fallback WhatsApp has a ten-minute lifetime');
    $calls = $GLOBALS['calls'];
    check(count($calls) === 2 && $calls[0]['code'] === $calls[1]['code'] && preg_match('/^\d{4}$/D', $calls[1]['code']), 'Fallback sends the same generated code');
    $payload = $calls[1]['payload'];
    check($calls[1]['url'] === TLIT_WATI_API_HOST . '/api/ext/v3/messageTemplates/send', 'Wati V3 endpoint');
    check($payload['template_name'] === 'ads_otp' && $payload['channel'] === '918499977721', 'Approved template and sender');
    check($payload['recipients'][0]['target'] === '919000000000' && $payload['recipients'][0]['custom_params'][0]['name'] === '1', 'Recipient and OTP variable');

    fixtures(array('automatic' => 1, 'manual' => 1), 'timeout');
    $unknown = otp_request($route);
    check(is_wp_error($unknown) && $unknown->data['whatsapp_available'] && count($GLOBALS['calls']) === 1, 'Timeout does not send twice');
    $blocked = otp_request($route, 'whatsapp');
    check((is_wp_error($blocked) || ($blocked['success'] ?? true) === false) && count($GLOBALS['calls']) === 1, 'Cooldown holds across channels');
    $GLOBALS['now'] += 30;
    $manual = otp_request($route, 'whatsapp');
    check($manual['channel'] === 'whatsapp' && count($GLOBALS['calls']) === 2, 'Customer can switch after cooldown');

    fixtures(array('manual' => 1));
    check(is_wp_error(otp_request($route, 'whatsapp')) && !$GLOBALS['calls'], 'Manual WhatsApp requires a preceding SMS attempt');

    fixtures(array('automatic' => 1), 'rejected', 'rejected');
    check(is_wp_error(otp_request($route)), 'Wati recipient rejection is surfaced as a failed send');
}

fixtures(array('manual' => 1));
otp_request('techleadsit_handle_send_otp');
$GLOBALS['now'] += 30;
otp_request('techleadsit_handle_send_otp', 'whatsapp');
$code = $GLOBALS['calls'][1]['code'];
$GLOBALS['now'] += 599;
check(verify_legacy($code)->data['success'], 'WhatsApp code is valid through 599 seconds');
check(!verify_legacy($code)->data['success'], 'Successful verification consumes the WhatsApp code');

fixtures(array('automatic' => 1), 'rejected');
otp_request('techleadsit_handle_send_otp');
$code = $GLOBALS['calls'][1]['code'];
$GLOBALS['now'] += 600;
check(!verify_legacy($code)->data['success'], 'WhatsApp code is rejected at 600 seconds');

foreach (array(array('TLIT_LP_Leads', 'otp'), 'tlit_dm_send') as $route) {
    fixtures(array('manual' => 1));
    $first = otp_request($route);
    $prefix = is_array($route) ? 'tlit_lp_otp_' : 'tlit_dm_ch_';
    $old_key = $prefix . TLIT_LP_Leads::hash($first['challenge']);
    $GLOBALS['now'] += 30;
    $replacement = otp_request($route, 'whatsapp');
    $key = $prefix . TLIT_LP_Leads::hash($replacement['challenge']);
    check(!get_transient($old_key), 'WhatsApp replacement invalidates the SMS challenge');
    check($GLOBALS['transients'][$key]['ttl'] === 600 && get_transient($key)['expires'] >= time() + 599, 'The verification challenge stores the ten-minute deadline');
}
check(TLIT_LP_Leads::draft_status(array('lifecycle_status'=>'otp_pending','otp_requested_at'=>gmdate('Y-m-d H:i:s',time()-360),'otp_expires_at'=>gmdate('Y-m-d H:i:s',time()+240))) === 'otp_pending', 'A six-minute-old WhatsApp draft is still pending');
echo "OTP integration checks passed ($checks assertions).\n";
