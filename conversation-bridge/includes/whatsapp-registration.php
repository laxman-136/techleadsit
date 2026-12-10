<?php
/** Registration receipts through Wati. No CRM qualification or historical sends. */
if (!defined('ABSPATH')) { exit; }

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
    public static function connection() {
        $host = defined('TLIT_WATI_API_HOST') ? TLIT_WATI_API_HOST : getenv('TLIT_WATI_API_HOST');
        $token = defined('TLIT_WATI_API_TOKEN') ? TLIT_WATI_API_TOKEN : getenv('TLIT_WATI_API_TOKEN');
        if (!is_string($host) || !is_string($token)) { return false; }
        $host=rtrim(trim($host),'/'); $token=trim($token);
        if (!preg_match('~\Ahttps://[a-z0-9.-]+\.wati\.io\z~iD', $host) || $token==='' || preg_match('/[\r\n]/', $token)) { return false; }
        return array('host'=>$host, 'token'=>$token);
    }
    public static function eligible($lead) {
        return is_object($lead) && in_array($lead->source ?? '', array('general','popup','brochure','chatbot_brochure'), true)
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
        if ($enabled && (!$approved || !self::connection())) {
            return new WP_Error('tlit_whatsapp_connection','Configure the server connection and confirm the approved template before enabling WhatsApp.');
        }
        $old=self::options();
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
        $next=array('enabled'=>(int)$enabled,'template'=>$template,'approved'=>(int)$approved,'enabled_since'=>$since,'enabled_after_id'=>$after);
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
    public static function render() {
        $o = self::options();
        echo '<section class="tlit-cb-side-panel tlit-integration-card"><header class="tlit-integration-heading"><div><p class="tlit-cb-eyebrow">WHATSAPP</p><h2>Registration confirmation</h2></div><span class="tlit-integration-badge">' . (!empty($o['enabled']) ? 'On' : 'Off') . '</span></header><p class="tlit-integration-description">Thank registrants after a completed form.</p><p class="tlit-integration-sender">Sending number <strong>+91 84999 77721</strong></p>';
        if (!self::connection()) { echo '<p class="tlit-integration-notice">Connect Wati on your server to enable sending.</p>'; }
        if (isset($_GET['whatsapp_saved'])) { echo '<p role="status">WhatsApp settings saved.</p>'; }
        if (get_option('tlit_cb_whatsapp_queue_error')) { echo '<p class="tlit-integration-notice" role="alert">The delivery queue needs attention. Registrations are saved. Check the queue and WordPress Cron.</p>'; }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="tlit_cb_whatsapp_settings">';
        wp_nonce_field('tlit_cb_whatsapp_settings');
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
