<?php
/** Registration receipts through Wati. No CRM qualification or historical sends. */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/self-paced.php';

final class TLIT_CB_WhatsApp_Registration {
    const OPTION = 'tlit_cb_whatsapp_registration';
    const CHANNEL = '918499977721';
    const TEMPLATE = 'registration_completion';
    const SCHEMA = '2';
    const MESSAGE = "Hi {{name}},\n\nThank you for registering with *Tech Leads IT.*\n\nWe have successfully received your registration. Our team will review your details and contact you shortly with the next steps.\n\nThank you for your interest in Tech Leads IT.";
    private static $queued = false;

    public static function register() {
        add_action('tlit_lp_lead_created', array(__CLASS__, 'queue'));
        add_action('tlit_lp_form_completed', array(__CLASS__, 'queue'));
        add_action('tlit_lp_lead_replayed', array(__CLASS__, 'replay'));
        add_filter('cron_schedules', array(__CLASS__, 'intervals'));
        add_action('tlit_cb_whatsapp_send', array(__CLASS__, 'send'));
        add_action('tlit_cb_whatsapp_sweep', array(__CLASS__, 'sweep'));
        add_action('init', array(__CLASS__, 'schedule'), 12);
        add_action('shutdown', array(__CLASS__, 'wake'));
        add_action('admin_post_tlit_cb_whatsapp_settings', array(__CLASS__, 'save'));
        add_action('wp_ajax_tlit_cb_wati_copy_token', array(__CLASS__, 'copy_token'));
    }
    public static function table() { global $wpdb; return $wpdb->prefix . 'tlit_cb_whatsapp_receipts'; }
    public static function intervals($items) { $items['tlit_whatsapp_minute']=array('interval'=>60,'display'=>'WhatsApp queue every minute'); return $items; }
    public static function install() {
        if (get_option('tlit_cb_whatsapp_schema') === self::SCHEMA) { return; }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::table() . " (
            lead_id bigint(20) unsigned NOT NULL,
            state varchar(24) NOT NULL DEFAULT 'pending',
            template varchar(128) NOT NULL,
            correlation varchar(64) NOT NULL,
            response_code int NOT NULL DEFAULT 0,
            attempts int NOT NULL DEFAULT 0,
            next_attempt datetime NOT NULL,
            phone_hash varchar(64) NOT NULL DEFAULT '',
            broadcast_id varchar(128) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (lead_id),
            KEY queue_state (state,updated_at)
        ) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';');
        $columns = $wpdb->get_col('SHOW COLUMNS FROM ' . self::table());
        if (is_array($columns) && !array_diff(array('lead_id','state','template','correlation','response_code','attempts','next_attempt','phone_hash','broadcast_id','created_at','updated_at'), $columns)) {
            update_option('tlit_cb_whatsapp_schema', self::SCHEMA, false);
        }
    }
    public static function options() {
        $saved=get_option(self::OPTION,array());
        return wp_parse_args(is_array($saved)?$saved:array(), array('enabled'=>0, 'template'=>self::TEMPLATE, 'approved'=>0, 'enabled_since'=>'', 'enabled_after_id'=>0));
    }
    // Server credentials remain an atomic pair and take precedence over the settings.
    private static function server_connection() {
        $host = defined('TLIT_WATI_API_HOST') ? TLIT_WATI_API_HOST : getenv('TLIT_WATI_API_HOST');
        $token = defined('TLIT_WATI_API_TOKEN') ? TLIT_WATI_API_TOKEN : getenv('TLIT_WATI_API_TOKEN');
        return ($host !== false && $host !== '') || ($token !== false && $token !== '')
            ? array('host'=>$host, 'token'=>$token) : null;
    }
    private static function normalize_host($value) {
        if (!is_string($value)) { return ''; }
        // Accept the API endpoint copied from Wati, including its optional tenant ID.
        if (!preg_match('~\Ahttps://((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+wati\.io)(?:/[0-9]+)?/?\z~iD', trim($value), $match)) { return ''; }
        return 'https://' . strtolower($match[1]);
    }
    private static function valid_token($value) {
        return is_string($value) && preg_match('/\A[\x21-\x7e]{1,8192}\z/D', $value) === 1;
    }
    private static function seal_token($token, $host) {
        if (!function_exists('openssl_encrypt')) { return ''; }
        try {
            $iv=random_bytes(12); $tag='';
            $cipher=openssl_encrypt($token,'aes-256-gcm',hash('sha256',wp_salt('auth').'wati-registration',true),OPENSSL_RAW_DATA,$iv,$tag,$host);
            return $cipher===false ? '' : base64_encode($iv.$tag.$cipher);
        } catch (Throwable $error) { return ''; }
    }
    private static function unseal_token($settings) {
        if (!function_exists('openssl_decrypt') || !is_string($settings['token_sealed']??null)) { return ''; }
        $raw=base64_decode($settings['token_sealed'],true);
        if (!$raw || strlen($raw)<29) { return ''; }
        try {
            $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',hash('sha256',wp_salt('auth').'wati-registration',true),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),(string)($settings['api_host']??''));
            return self::valid_token($plain) ? $plain : '';
        } catch (Throwable $error) { return ''; }
    }
    public static function connection($settings=null) {
        $server=self::server_connection();
        $settings=$settings??self::options();
        $host=self::normalize_host($server!==null ? $server['host'] : ($settings['api_host']??''));
        $token=$server!==null ? $server['token'] : self::unseal_token($settings);
        if (is_string($token)) { $token=trim($token); }
        return $host!=='' && self::valid_token($token) ? array('host'=>$host,'token'=>$token) : false;
    }
    private static function prepare_connection(array $input, array $old) {
        $next=array('api_host'=>$old['api_host']??'', 'token_sealed'=>$old['token_sealed']??'');
        if (self::server_connection()!==null) {
            if (!empty($input['api_host']) || !empty($input['api_token']) || !empty($input['remove_connection'])) {
                return new WP_Error('tlit_whatsapp_managed','This connection is managed by your server configuration.');
            }
            return $next;
        }
        if (!empty($input['remove_connection'])) { return array('api_host'=>'','token_sealed'=>''); }
        $host=array_key_exists('api_host',$input) ? self::normalize_host($input['api_host']) : $next['api_host'];
        $token=$input['api_token']??'';
        if (!is_string($token)) { return new WP_Error('tlit_whatsapp_token','Enter a valid Wati API token.'); }
        $token=trim($token);
        if ($host==='' && (!empty($input['api_host']) || $token!=='' || $next['token_sealed']!=='')) {
            return new WP_Error('tlit_whatsapp_host','Enter the HTTPS API endpoint from Wati. Only wati.io subdomains are supported.');
        }
        if ($host!==$next['api_host'] && $next['token_sealed']!=='' && $token==='') {
            return new WP_Error('tlit_whatsapp_token','Enter the API token again when changing the Wati API host.');
        }
        if ($token!=='') {
            if (!self::valid_token($token)) { return new WP_Error('tlit_whatsapp_token','Enter the Wati API token without spaces or an Authorization header.'); }
            $sealed=self::seal_token($token,$host);
            if ($sealed==='') { return new WP_Error('tlit_whatsapp_encryption','The server could not securely store the token. Settings were not changed.'); }
            $next['token_sealed']=$sealed;
        }
        $next['api_host']=$host;
        return $next;
    }
    public static function eligible($lead) {
        return is_object($lead) && !TLIT_CB_Self_Paced::matches($lead)
            && in_array($lead->source ?? '', array('general','popup','brochure','chatbot_brochure'), true)
            && trim((string)$lead->name)!=='' && TLIT_LP_Leads::canonical_phone($lead->phone)!=='';
    }
    private static function phone_hash($lead) { return hash_hmac('sha256',TLIT_LP_Leads::canonical_phone($lead->phone),wp_salt('auth')); }
    public static function replay($id) {
        $options=self::options(); $since=$options['enabled_since'];
        if ($since==='' || !is_callable(array('TLIT_LP_Leads','get'))) { return; }
        if ((int)$id <= (int)$options['enabled_after_id']) { return; }
        $lead=TLIT_LP_Leads::get((int)$id);
        if ($lead && ($lead->created_at??'') >= $since) { self::queue($id); }
    }
    public static function queue($id) {
        try {
            $o = self::options();
            if (empty($o['enabled']) || empty($o['approved']) || $o['template']!==self::TEMPLATE || get_option('tlit_cb_whatsapp_schema')!==self::SCHEMA || !is_callable(array('TLIT_LP_Leads','get'))) { return; }
            $lead = TLIT_LP_Leads::get((int)$id);
            if (!self::eligible($lead)) { return; }
            global $wpdb;
            $now = gmdate('Y-m-d H:i:s');
            // A database unique key prevents two requests from scheduling the same receipt.
            $inserted = $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . self::table() . ' (lead_id,state,template,correlation,created_at,updated_at,next_attempt,phone_hash) VALUES (%d,%s,%s,%s,%s,%s,%s,%s)', (int)$id, 'pending', $o['template'], wp_generate_uuid4(), $now, $now, $now, self::phone_hash($lead)));
            if ($inserted === 1) {
                if (!wp_schedule_single_event(time(), 'tlit_cb_whatsapp_send', array((int)$id))) { update_option('tlit_cb_whatsapp_queue_error', 1, false); }
                self::$queued = true;
            } elseif ($inserted === false) { update_option('tlit_cb_whatsapp_queue_error', 1, false); }
        } catch (Throwable $error) { update_option('tlit_cb_whatsapp_queue_error', 1, false); }
    }
    public static function wake() { if (self::$queued && function_exists('spawn_cron')) { spawn_cron(); } }
    public static function schedule() {
        if (get_option('tlit_cb_whatsapp_schema')!==self::SCHEMA) { return; }
        $event=wp_get_scheduled_event('tlit_cb_whatsapp_sweep');
        if ($event && $event->schedule!=='tlit_whatsapp_minute') { wp_clear_scheduled_hook('tlit_cb_whatsapp_sweep'); }
        if (!empty(self::options()['enabled']) && !wp_next_scheduled('tlit_cb_whatsapp_sweep')) {
            if (!wp_schedule_event(time()+60, 'tlit_whatsapp_minute', 'tlit_cb_whatsapp_sweep')) { update_option('tlit_cb_whatsapp_queue_error',1,false); }
        }
    }
    public static function sweep() {
        if (get_option('tlit_cb_whatsapp_schema')!==self::SCHEMA) { return; }
        global $wpdb;
        // A crashed worker might already have sent. Never automatically resend it.
        $wpdb->query("UPDATE " . self::table() . " SET state='unknown' WHERE state='sending' AND updated_at < UTC_TIMESTAMP() - INTERVAL 10 MINUTE");
        if (empty(self::options()['enabled'])) { return; }
        foreach ((array)$wpdb->get_col("SELECT lead_id FROM " . self::table() . " WHERE state='pending' AND next_attempt<=UTC_TIMESTAMP() ORDER BY created_at LIMIT 10") as $id) { self::send((int)$id); }
    }
    public static function payload($lead, $job) {
        return array('channel'=>self::CHANNEL, 'template_name'=>$job['template'], 'broadcast_name'=>'bridge-registration-' . (int)$lead->id,
            'recipients'=>array(array('target'=>ltrim(TLIT_LP_Leads::canonical_phone($lead->phone), '+'), 'local_message_id'=>$job['correlation'],
                'custom_params'=>array(array('name'=>'name', 'value'=>(string)$lead->name)))));
    }
    public static function outcome($response, $correlation) {
        if (is_wp_error($response)) { return 'unknown'; }
        $code = (int)wp_remote_retrieve_response_code($response);
        if ($code === 408) { return 'unknown'; }
        if ($code >= 400 && $code < 500) { return 'failed'; }
        if ($code < 200 || $code >= 300) { return 'unknown'; }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (is_array($body) && ($body['success'] ?? null) === false) { return 'failed'; }
        if (!is_array($body) || ($body['success'] ?? null) !== true || !empty($body['error'])) { return 'unknown'; }
        if (!is_array($body['recipients'] ?? null)) { return 'unknown'; }
        foreach ($body['recipients'] as $recipient) {
            if (!is_array($recipient)) { continue; }
            if (($recipient['local_message_id'] ?? '') === $correlation) {
                if (!empty($recipient['errors'])) { return 'failed'; }
                return array_key_exists('errors', $recipient) && is_array($recipient['errors']) ? 'submitted' : 'unknown';
            }
        }
        return 'unknown';
    }
    public static function send($id) {
        $o = self::options(); $connection = self::connection();
        if (empty($o['enabled']) || empty($o['approved']) || $o['template']!==self::TEMPLATE || get_option('tlit_cb_whatsapp_schema')!==self::SCHEMA || !$connection || !is_callable(array('TLIT_LP_Leads','get'))) { return; }
        global $wpdb;
        $job = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE lead_id=%d', (int)$id), ARRAY_A);
        if (!$job || $job['state'] !== 'pending') { return; }
        if (($job['next_attempt']??'')>gmdate('Y-m-d H:i:s')) { return; }
        $lead = TLIT_LP_Leads::get((int)$id);
        if (!self::eligible($lead) || $job['template'] !== $o['template'] || !hash_equals($job['phone_hash']??'',self::phone_hash($lead))) {
            $wpdb->update(self::table(), array('state'=>'cancelled'), array('lead_id'=>(int)$id, 'state'=>'pending')); return;
        }
        $attempt=(int)($job['attempts']??0)+1;
        if ($wpdb->update(self::table(), array('state'=>'sending','attempts'=>$attempt,'updated_at'=>gmdate('Y-m-d H:i:s')), array('lead_id'=>(int)$id,'state'=>'pending')) !== 1) { return; }
        try {
            $response = wp_safe_remote_post($connection['host'] . '/api/ext/v3/messageTemplates/send', array(
                'timeout'=>20, 'redirection'=>0, 'headers'=>array('Authorization'=>'Bearer ' . $connection['token'], 'Content-Type'=>'application/json'),
                'body'=>wp_json_encode(self::payload($lead, $job))));
            $state = self::outcome($response, $job['correlation']);
            $code = is_wp_error($response) ? 0 : (int)wp_remote_retrieve_response_code($response);
        } catch (Throwable $error) { $state='unknown'; $code=0; }
        $patch=array('state'=>$state,'response_code'=>$code,'updated_at'=>gmdate('Y-m-d H:i:s'));
        if (isset($response) && !is_wp_error($response)) {
            $body=json_decode(wp_remote_retrieve_body($response),true);
            $broadcast=is_array($body)?($body['broadcast_id']??''):'';
            if (is_string($broadcast) && preg_match('/^[a-zA-Z0-9_.:-]{1,128}$/D',$broadcast)) { $patch['broadcast_id']=$broadcast; }
        }
        // Only an explicit rate-limit rejection is safe to retry automatically.
        if ($code===429 && $attempt<4) {
            $retry=wp_remote_retrieve_header($response,'retry-after');
            $delay=is_numeric($retry)?(int)$retry:(strtotime((string)$retry)-time());
            $delay=max(60,min(86400,$delay));
            $patch['state']='pending'; $patch['next_attempt']=gmdate('Y-m-d H:i:s',time()+$delay);
        }
        if ($wpdb->update(self::table(),$patch,array('lead_id'=>(int)$id,'state'=>'sending'))===false) { update_option('tlit_cb_whatsapp_queue_error',1,false); }
    }
    public static function save_settings(array $input) {
        $template=is_string($input['template']??null)?trim($input['template']):'';
        $enabled=!empty($input['enabled']); $approved=!empty($input['approved']);
        if ($template!==self::TEMPLATE) { return new WP_Error('tlit_whatsapp_template','Use the registration_completion template.'); }
        if (get_option('tlit_cb_whatsapp_schema')!==self::SCHEMA) { return new WP_Error('tlit_whatsapp_storage','The WhatsApp queue is unavailable. Check the database installation.'); }
        $old=self::options();
        $credentials=self::prepare_connection($input,$old);
        if (is_wp_error($credentials)) { return $credentials; }
        if (!empty($input['remove_connection'])) { $enabled=false; }
        if ($enabled && (!$approved || !self::connection($credentials))) {
            return new WP_Error('tlit_whatsapp_connection','Enter your Wati API host and token, then confirm the approved template before enabling WhatsApp.');
        }
        if (!$enabled || empty($old['enabled'])) {
            global $wpdb;
            if ($wpdb->query("UPDATE " . self::table() . " SET state='cancelled',updated_at=UTC_TIMESTAMP() WHERE state='pending'")===false) {
                return new WP_Error('tlit_whatsapp_storage','Pending messages could not be cancelled. Settings were not changed.');
            }
        }
        $since=$enabled && empty($old['enabled']) ? gmdate('Y-m-d H:i:s') : $old['enabled_since'];
        $after=(int)$old['enabled_after_id'];
        if ($enabled && empty($old['enabled'])) {
            global $wpdb;
            if (!is_callable(array('TLIT_LP_Leads','table'))) { return new WP_Error('tlit_whatsapp_storage','Registration storage is unavailable.'); }
            $after=(int)$wpdb->get_var('SELECT COALESCE(MAX(id),0) FROM '.TLIT_LP_Leads::table());
            if ($wpdb->last_error!=='') { return new WP_Error('tlit_whatsapp_storage','Registration storage is unavailable.'); }
        }
        $next=array_merge($credentials,array('enabled'=>(int)$enabled,'template'=>$template,'approved'=>(int)$approved,'enabled_since'=>$since,'enabled_after_id'=>$after));
        if (update_option(self::OPTION,$next,false)===false && self::options()!==$next) { return new WP_Error('tlit_whatsapp_settings','WhatsApp settings could not be saved.'); }
        if (!$enabled) { wp_clear_scheduled_hook('tlit_cb_whatsapp_sweep'); wp_clear_scheduled_hook('tlit_cb_whatsapp_send'); }
        else { self::schedule(); }
        return true;
    }
    public static function save() {
        if (!current_user_can('manage_options')) { wp_die('Administrator access required.','',array('response'=>403)); }
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { wp_die('Use the WhatsApp settings form.','',array('response'=>405)); }
        check_admin_referer('tlit_cb_whatsapp_settings');
        $result=self::save_settings(wp_unslash($_POST));
        if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message()),'',array('response'=>400)); }
        wp_safe_redirect(admin_url('admin.php?page=tlit-chat-bridge&view=integrations&whatsapp_saved=1')); exit;
    }
    // The saved token is sent only when an administrator presses Copy; the page itself never contains it.
    public static function copy_token() {
        nocache_headers();
        if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD']??'')!=='POST' || !check_ajax_referer('tlit_cb_wati_copy_token','nonce',false)) {
            wp_send_json_error(array('message'=>'Administrator access required. Reload the page and try again.'),403);
        }
        // Credentials set in server configuration stay there.
        $connection=self::server_connection()===null ? self::connection() : false;
        if (!$connection) { wp_send_json_error(array('message'=>'No saved token can be copied.'),404); }
        wp_send_json_success(array('token'=>$connection['token']));
    }
    private static function copy_button() {
        echo '<p><button type="button" class="button" id="tlit-wa-copy" data-url="'.esc_url(admin_url('admin-ajax.php')).'" data-nonce="'.esc_attr(wp_create_nonce('tlit_cb_wati_copy_token')).'">Copy saved token</button> <span id="tlit-wa-copy-status" role="status"></span></p>';
        echo <<<'HTML'
<script>
(function () {
  var button = document.getElementById('tlit-wa-copy'), status = document.getElementById('tlit-wa-copy-status');
  button.addEventListener('click', function () {
    status.textContent = 'Copying…';
    var form = new URLSearchParams({ action: 'tlit_cb_wati_copy_token', nonce: button.dataset.nonce });
    fetch(button.dataset.url, { method: 'POST', credentials: 'same-origin', body: form })
      .then(function (response) { return response.json(); })
      .then(function (result) {
        if (!result.success) { status.textContent = result.data.message; return; }
        var token = result.data.token;
        var manual = function () { status.textContent = ''; window.prompt('Press Ctrl+C to copy the token, then close this box.', token); };
        if (!navigator.clipboard) { manual(); return; }
        navigator.clipboard.writeText(token).then(function () { status.textContent = 'Copied. Paste it only where Wati access is needed.'; }, manual);
      })
      .catch(function () { status.textContent = 'Could not copy. Reload the page and try again.'; });
  });
})();
</script>
HTML;
    }
    public static function render() {
        $o = self::options();
        echo '<section class="tlit-cb-side-panel tlit-integration-card"><header class="tlit-integration-heading"><div><p class="tlit-cb-eyebrow">WHATSAPP</p><h2>Registration confirmation</h2></div><span class="tlit-integration-badge">' . (!empty($o['enabled']) ? 'On' : 'Off') . '</span></header><p class="tlit-integration-description">Send a confirmation after a completed form is saved, with or without OTP verification. Form drop-offs are excluded.</p><p class="tlit-integration-sender">Sending number <strong>+91 84999 77721</strong></p>';
        if (!self::connection()) { echo '<p class="tlit-integration-notice">'.(self::server_connection()!==null?'The server-managed Wati connection is incomplete or invalid.':'Enter your Wati API host and token below to enable confirmations.').'</p>'; }
        if (isset($_GET['whatsapp_saved'])) { echo '<p role="status">WhatsApp settings saved.</p>'; }
        if (get_option('tlit_cb_whatsapp_queue_error')) { echo '<p class="tlit-integration-notice" role="alert">The delivery queue needs attention. Registrations are saved. Check the queue and WordPress Cron.</p>'; }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="tlit_cb_whatsapp_settings">';
        wp_nonce_field('tlit_cb_whatsapp_settings');
        $managed=self::server_connection()!==null;
        if ($managed) {
            echo '<p class="tlit-integration-notice">Wati credentials are managed by your server configuration. These take precedence over saved settings.</p>';
        } else {
            $stored=!empty($o['token_sealed']);
            echo '<label class="tlit-integration-field" for="tlit-wa-host">Wati API host<input type="url" id="tlit-wa-host" name="api_host" value="'.esc_attr($o['api_host']??'').'" maxlength="255" placeholder="https://your-api-host.wati.io" autocomplete="off" spellcheck="false" aria-describedby="tlit-wa-host-help"></label>';
            echo '<p id="tlit-wa-host-help" class="tlit-integration-caption">Copy your API endpoint from Wati. A trailing workspace ID is removed automatically.</p>';
            echo '<label class="tlit-integration-field" for="tlit-wa-token">Wati API token<input type="password" id="tlit-wa-token" name="api_token" value="" maxlength="8192" autocomplete="new-password" spellcheck="false" placeholder="'.($stored?'Saved — leave blank to keep':'Paste your Wati API token').'" aria-describedby="tlit-wa-token-help"></label>';
            echo '<p id="tlit-wa-token-help" class="tlit-integration-caption">The token is encrypted when saved and is not shown here. Leave it blank to keep the saved token. Saving settings does not send a test message.</p>';
            if ($stored) {
                if (self::connection()) { self::copy_button(); }
                echo '<label class="tlit-integration-check"><input type="checkbox" name="remove_connection" value="1"><span>Remove saved Wati connection and turn off confirmations</span></label>';
                if (!self::connection()) { echo '<p class="tlit-integration-notice" role="alert">The saved connection is unavailable. Enter your token again and save.</p>'; }
            }
        }

        echo '<label class="tlit-integration-field" for="tlit-wa-template">Wati template<input type="text" id="tlit-wa-template" name="template" value="' . esc_attr($o['template']) . '" maxlength="128" placeholder="registration_completion"></label><label class="tlit-integration-check"><input type="checkbox" name="approved" value="1" ' . checked(!empty($o['approved']),true,false) . '><span>Template approved in Wati</span></label><label class="tlit-integration-check"><input type="checkbox" name="enabled" value="1" ' . checked(!empty($o['enabled']),true,false) . '><span>Send registration confirmations</span></label><div class="tlit-integration-actions"><button class="button button-primary">Save WhatsApp settings</button></div></form>';
        $message = str_replace('*Tech Leads IT.*', '<strong>Tech Leads IT.</strong>', esc_html(self::MESSAGE));
        echo '<details class="tlit-integration-help"><summary>Message preview</summary><blockquote class="tlit-whatsapp-message">' . $message . '</blockquote><p class="tlit-integration-caption">Name is filled from the registration. One message per saved form.</p></details>';
        if (get_option('tlit_cb_whatsapp_schema') === self::SCHEMA) {
            global $wpdb;
            $jobs = $wpdb->get_results('SELECT lead_id,state,response_code,updated_at,correlation,broadcast_id FROM ' . self::table() . ' ORDER BY created_at DESC LIMIT 20', ARRAY_A);
            $read_failed=$wpdb->last_error!=='';
            echo '<details class="tlit-integration-help"><summary>Recent confirmations</summary><p>Submitted means accepted by Wati. Check delivery there before resending an uncertain message.</p><div class="tlit-integration-table"><table class="widefat"><thead><tr><th>Registration</th><th>Status</th><th>HTTP result</th><th>Updated (IST)</th><th>Wati reference</th></tr></thead><tbody>';
            foreach ((array)$jobs as $job) {
                $stamp=strtotime($job['updated_at'].' UTC');
                $date=$stamp===false?'—':wp_date('d M Y, g:i a',$stamp,new DateTimeZone('Asia/Kolkata'));
                echo '<tr><td>LP-' . (int)$job['lead_id'] . '</td><td>' . esc_html($job['state']) . '</td><td>' . (int)$job['response_code'] . '</td><td>' . esc_html($date) . '</td><td>' . esc_html($job['broadcast_id'] ?: $job['correlation']) . '</td></tr>';
            }
            if (!$jobs) { echo '<tr><td colspan="5">'.($read_failed?'Delivery history is unavailable.':'No confirmations yet.').'</td></tr>'; }
            echo '</tbody></table></div></details>';
        }
        echo '</section>';
    }
}
