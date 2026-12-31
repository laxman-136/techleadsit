<?php
/**
 * Plugin Name: Tech Leads IT — Landing Page Leads
 * Description: Bridge-first landing-page lead inbox with counsellor-controlled TeleCRM handoff.
 * Version: 0.5.5
 * Requires PHP: 8.0
 */
if (!defined('ABSPATH')) { exit; }
if (!class_exists('TLIT_LP_Leads')) {
require_once __DIR__.'/lead-schema.php';
require_once __DIR__.'/journey.php';
require_once __DIR__.'/api.php';
require_once __DIR__.'/scm-otp.php';
require_once __DIR__.'/integration.php';
require_once __DIR__.'/sale-leads.php';
require_once __DIR__.'/sale-journey.php';
require_once __DIR__.'/financials-bant.php';
require_once __DIR__.'/dropoff-review.php';
final class TLIT_LP_Leads {
    use TLIT_LP_API, TLIT_LP_Integration, TLIT_LP_SCM_OTP, TLIT_LP_Dropoff_Review, TLIT_LP_Sale_Journey;
    const VERSION = '0.5.6';
    const OPTION = 'tlit_lp_integration';
    static function table() { global $wpdb; return $wpdb->prefix.'tlit_landing_leads'; }
    static function draft_table() { global $wpdb; return $wpdb->prefix.'tlit_form_drafts'; }
    static function install() {
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $table=self::table();
        dbDelta("CREATE TABLE $table (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            request_id varchar(80) NOT NULL,
            fingerprint varchar(64) NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            name varchar(80) NOT NULL,
            phone varchar(20) NOT NULL,
            email varchar(254) NOT NULL,
            source varchar(24) NOT NULL,
            page_variant varchar(80) NOT NULL DEFAULT '',
            submission_url varchar(2000) NOT NULL DEFAULT '',
            payload longtext NOT NULL,
            sale_journey longtext NULL,
            otp_verified tinyint NOT NULL DEFAULT 0,
            lead_status varchar(24) NOT NULL DEFAULT 'new',
            reviewed_by bigint unsigned NOT NULL DEFAULT 0,
            reviewed_at datetime DEFAULT NULL,
            crm_status varchar(20) NOT NULL DEFAULT 'pending',
            crm_updated datetime DEFAULT NULL,
            crm_message varchar(255) NOT NULL DEFAULT '',
            crm_attempts int unsigned NOT NULL DEFAULT 0,
            crm_payload longtext NULL,
            crm_revision varchar(64) NOT NULL DEFAULT '',
            crm_synced_revision varchar(64) NOT NULL DEFAULT '',
            crm_remote_id varchar(100) NOT NULL DEFAULT '',
            advisor_note text NOT NULL,
            review_history longtext NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY request_id (request_id),
            KEY created_at (created_at),
            KEY source (source),
            KEY page_variant (page_variant),
            KEY lead_status (lead_status),
            KEY crm_status (crm_status)
        ) ENGINE=InnoDB ".$wpdb->get_charset_collate().';');
        $drafts=self::draft_table();
        dbDelta("CREATE TABLE $drafts (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            request_id varchar(80) NOT NULL,
            token_hash varchar(64) NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            completed_at datetime DEFAULT NULL,
            name varchar(80) NOT NULL DEFAULT '',
            phone varchar(20) NOT NULL DEFAULT '',
            email varchar(254) NOT NULL DEFAULT '',
            source varchar(24) NOT NULL DEFAULT '',
            page_variant varchar(80) NOT NULL DEFAULT '',
            submission_url varchar(2000) NOT NULL DEFAULT '',
            lifecycle_status varchar(24) NOT NULL DEFAULT 'incomplete',
            current_step smallint unsigned NOT NULL DEFAULT 0,
            total_steps smallint unsigned NOT NULL DEFAULT 0,
            last_field varchar(40) NOT NULL DEFAULT '',
            payload longtext NOT NULL,
            otp_requested_at datetime DEFAULT NULL,
            otp_expires_at datetime DEFAULT NULL,
            otp_failed_at datetime DEFAULT NULL,
            otp_error varchar(255) NOT NULL DEFAULT '',
            otp_attempts smallint unsigned NOT NULL DEFAULT 0,
            lead_id bigint unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY request_id (request_id),
            KEY lifecycle_status (lifecycle_status),
            KEY updated_at (updated_at),
            KEY page_variant (page_variant),
            KEY source (source),
            KEY lead_id (lead_id)
        ) ENGINE=InnoDB ".$wpdb->get_charset_collate().';');
        $columns=$wpdb->get_col("SHOW COLUMNS FROM $table");
        $draft_columns=$wpdb->get_col("SHOW COLUMNS FROM $drafts");
        if (is_array($columns) && !array_diff(['lead_status','page_variant','crm_payload','crm_revision','crm_synced_revision','crm_remote_id','review_history','sale_journey'],$columns) && is_array($draft_columns) && !array_diff(['request_id','token_hash','lifecycle_status','current_step','payload','lead_id'],$draft_columns)) {
            update_option('tlit_lp_version',self::VERSION,false);
        }
    }
    static function boot() {
        if(get_option('tlit_lp_version')!==self::VERSION) { self::install(); }
        add_action('rest_api_init',[__CLASS__,'routes']);
        add_action('admin_menu',[__CLASS__,'menu'],30);
        add_action('admin_post_tlit_lp_action',[__CLASS__,'action']);
        add_action('wp_ajax_tlit_lp_review',[__CLASS__,'ajax_review']);
        add_action('admin_post_tlit_lp_export',[__CLASS__,'export']);
        add_action('tlit_lp_backfill_sources',[__CLASS__,'backfill_sources']);
        if(get_option('tlit_lp_sources_backfill')!=='1'&&!wp_next_scheduled('tlit_lp_backfill_sources')) { wp_schedule_single_event(time()+10,'tlit_lp_backfill_sources'); }
        if (is_file(__DIR__.'/admin.php')) { require_once __DIR__.'/admin.php'; }
    }
    static function error($message,$status=400) { return new WP_Error('tlit_landing_lead',$message,['status'=>$status]); }
    static function hash($value) { return hash_hmac('sha256',$value,wp_salt('auth')); }
    static function clean($value,$length=500) { return is_scalar($value)?substr(sanitize_text_field((string)$value),0,$length):''; }
    static function phone($value) {
        if(!is_string($value)||!preg_match('/^[+0-9 ()-]+$/D',$value)) { return ''; }
        $n=preg_replace('/\D/','',$value);
        if(strlen($n)===12&&str_starts_with($n,'91')) { $n=substr($n,2); }
        return preg_match('/^[6-9][0-9]{9}$/D',$n)?$n:'';
    }
    static function canonical_phone($value) {
        if (!is_string($value)) { return ''; }
        if (function_exists('tlit_dm_chat_phone_international') && str_starts_with(trim($value),'+')) {
            return tlit_dm_chat_phone_international(trim($value));
        }
        $india=self::phone($value);
        if($india) { return '+91'.$india; }
        // Trusted server-side adapters validate international numbers before ingest.
        return preg_match('/^\+[1-9][0-9]{6,14}$/D',$value)?$value:'';
    }
    static function lock($value) {
        global $wpdb;
        $key='tlit_lp_lock_'.self::hash($value);
        $old=get_option($key);
        if($old && (int)$old<time()) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",$key,(string)$old));
            wp_cache_delete($key,'options');
        }
        return add_option($key,time()+90,'','no')?$key:false;
    }
    static function rate($value,$maximum,$seconds) {
        $lock=self::lock('rate'.$value);
        if(!$lock) { return false; }
        try {
            $key='tlit_lp_rate_'.self::hash($value);$count=(int)get_transient($key);
            if($count>=$maximum) { return false; }
            set_transient($key,$count+1,$seconds);return true;
        } finally { delete_option($lock); }
    }
    static function labels() { return ['general'=>'General form','popup'=>'Popup form','brochure'=>'Brochure form','chatbot_brochure'=>'Chatbot brochure','chatbot'=>'Chatbot conversation','website_form'=>'Website form (older page)']; }
    static function draft_statuses() { return ['incomplete'=>'Incomplete form','otp_pending'=>'OTP pending','otp_failed'=>'OTP failed / expired','verified'=>'Verified lead']; }
    static function statuses() {
        // Keep saved keys stable while displaying the account's exact TeleCRM labels.
        return ['new'=>'New','junk'=>'Junk Lead',
            'demo_interested'=>'Interested to join the Demo','intended_to_join'=>'Potential Lead 100',
            'demo_attended'=>'Demo Attended','next_batch'=>'Looking for Next batch',
            'call_not_answered'=>'Call not answered and Shared the Data',
            'number_email'=>'Number is not working and sent an email',
            'wrong_number'=>'Wrong Number &Number Not working','different_course'=>'Different Course',
            'not_interested'=>'Not Interested','potential'=>'50 % Potential',
            'below_50_potential'=>'below 50 % Potential','high_potential'=>'60-80 Potential',
            'become_trainer'=>'Become Trainer','different_requirement'=>'Different Requirement',
            'enrolled'=>'Enrolled','lost'=>'Lost'];
    }
    static function timezone() { return new DateTimeZone('Asia/Kolkata'); }
    static function display_date($utc,$format='M j, Y · g:i a') {
        if(!is_string($utc)||$utc==='') { return '—'; }
        $timestamp=strtotime($utc.' UTC');
        return $timestamp===false?'—':wp_date($format,$timestamp,self::timezone()).' IST';
    }
    static function date_bound($value,$next_day=false) {
        if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)) { return null; }
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,self::timezone());
        $errors=DateTimeImmutable::getLastErrors();
        if(!$date||($errors!==false&&($errors['warning_count']||$errors['error_count']))||$date->format('Y-m-d')!==$value) { return null; }
        if($next_day) { $date=$date->modify('+1 day'); }
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
    static function variants() { return ['v1'=>'Digital Marketing — V1','v2'=>'Digital Marketing — V2','v3'=>'Digital Marketing — V3','oracle_financials'=>'Oracle Fusion Financials','oracle_scm'=>'Oracle Fusion SCM',
        'oracle_hcm'=>'Oracle Fusion HCM', 'oracle_oic'=>'Oracle Fusion Tech + OIC',
        'oracle_manufacturing'=>'Oracle Fusion Manufacturing', 'oracle_ppm'=>'Oracle Fusion PPM', 'full_stack'=>'Full Stack',
        'oracle_wms'=>'Oracle WMS', 'oracle_otm'=>'Oracle OTM',
        'oracle_course_guidance'=>'Oracle Fusion course guidance']; }
    static function course_name($variant) {
        return in_array($variant, self::SCM_SALE_COURSES, true) ? self::variants()[$variant] : 'AI Powered Digital Marketing';
    }
    static function scm_fields($details) {
        return [
            'Target salary package' => $details['target_package'] ?? '',
            'Highest qualification' => $details['highest_qualification'] ?? '',
            'Coding comfort' => $details['coding_comfort'] ?? '',
            'Enrolment decision' => $details['enrollment_decision'] ?? '',
            'Training budget' => $details['training_budget'] ?? '',
            'Terms and Conditions' => ($details['terms_accepted'] ?? '') === 'Yes' ? 'Accepted' : '',
            'Brochure requested' => $details['brochure_name'] ?? '',
        ];
    }
    static function tracking_keys() { return TLIT_Attribution::keys(); }
    static function url($value) {
        $value=self::clean($value,2000);$parts=wp_parse_url($value);
        if(!is_array($parts)||!in_array($parts['scheme']??'',['https','http'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])) { return ''; }
        // Query attribution is stored in dedicated fields, never URL contact parameters.
        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port'])?':'.$parts['port']:'').($parts['path']??'/');
    }
    static function variant($value,$url='') {
        $value=self::clean($value,80);
        if (isset(self::variants()[$value])) { return $value; }
        $path=trim((string)wp_parse_url($url,PHP_URL_PATH),'/');
        if(in_array($path,['oracle-fusion-financials-demo','oracle-fusion-financials-course-online'],true)) { return 'oracle_financials'; }
        if(in_array($path,['oracle-fusion-scm-course-it','oracle-fusion-scm-training-course-it','scm-batch-80','rm-smc-788988'],true)) { return 'oracle_scm'; }
        if($path===self::SCM_SALE_SLUG) { return 'oracle_course_guidance'; }
        if($path==='ai-powered-digital-marketing-course') { return 'v2'; }
        if($path==='ai-powered-digital-marketing-training') { return 'v3'; }
        if(str_contains($path,'digital-marketing-v3')||str_contains($path,'digital-marketing-3')) { return 'v3'; }
        if(str_contains($path,'digital-marketing-v2')||str_contains($path,'digital-marketing-2')) { return 'v2'; }
        if($path==='ai-powered-digital-marketing') { return 'v1'; }
        return $value?:'unknown';
    }
    static function clean_details($details) {
        $clean=[];
        foreach(is_array($details)?array_slice($details,0,40,true):[] as $key=>$value) {
            if(is_string($key)&&is_scalar($value)) { $clean[sanitize_key($key)]=self::clean($value,1000); }
        }
        ksort($clean);return $clean;
    }
    static function draft_token_hash($request_id,$token) { return self::hash('form-draft|'.$request_id.'|'.$token); }
    static function draft_status($row) {
        $status=is_object($row)?($row->lifecycle_status??'incomplete'):($row['lifecycle_status']??'incomplete');
        $requested=is_object($row)?($row->otp_requested_at??''):($row['otp_requested_at']??'');
        $expires = is_object($row) ? ($row->otp_expires_at ?? '') : ($row['otp_expires_at'] ?? '');
        $expires_at = $expires ? strtotime($expires.' UTC') : ($requested ? strtotime($requested.' UTC') + TLIT_LP_OTP_Delivery::SMS_TTL : null);
        if ($status === 'otp_pending' && $expires_at && $expires_at <= time()) { return 'otp_failed'; }
        return isset(self::draft_statuses()[$status])?$status:'incomplete';
    }
    private static function draft_otp_deadline($challenge, $phone, $source, $otp_source) {
        if (!is_string($challenge) || !preg_match('/^[a-f0-9]{48}$/D', $challenge) || !str_starts_with($phone, '+91')) {
            return null;
        }
        $national = substr($phone, 3);
        $modern = $otp_source !== 'dm';
        $active_prefix = $modern ? 'tlit_lp_active_' : 'tlit_dm_active_';
        if (get_transient($active_prefix.self::hash($national)) !== $challenge) { return null; }
        $challenge_prefix = $modern ? 'tlit_lp_otp_' : 'tlit_dm_ch_';
        $state = get_transient($challenge_prefix.self::hash($challenge));
        if (!is_array($state) || ($state['phone'] ?? '') !== $national || ($modern && ($state['intent'] ?? '') !== $source) ||
            !is_int($state['expires'] ?? null)) {
            return null;
        }
        return gmdate('Y-m-d H:i:s', $state['expires']);
    }

    /** Progressively stores a form session. Drafts never trigger TeleCRM. */
    static function save_draft(array $p, $otp_source = 'leads') {
        global $wpdb;
        $request_id=self::clean($p['request_id']??'',80);
        if(!preg_match('/^[a-f0-9-]{36}$/D',$request_id)) { return self::error('A valid form session is required.'); }
        $source=self::clean($p['intent']??($p['source']??''),24);
        if(!in_array($source,['general','popup','brochure'],true)) { return self::error('A valid form type is required.'); }
        $incoming_token=is_string($p['draft_token']??null)?$p['draft_token']:'';
        $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::draft_table().' WHERE request_id=%s',$request_id));
        if($wpdb->last_error!=='') { return self::error('Form progress could not be saved.',503); }
        if($row) {
            if(!preg_match('/^[a-f0-9]{48}$/D',$incoming_token)||!hash_equals($row->token_hash,self::draft_token_hash($request_id,$incoming_token))) { return self::error('This form session cannot be updated.',403); }
            $token=$incoming_token;
        } else {
            if(!self::rate('draft-ip-'.($_SERVER['REMOTE_ADDR']??''),120,3600)) { return self::error('Too many form updates. Please try again later.',429); }
            $token=bin2hex(random_bytes(24));
        }
        $values=is_array($p['values']??null)?$p['values']:[];
        $safe_values=[];
        foreach(array_slice($values,0,20,true) as $key=>$value) {
            if(is_string($key)&&is_scalar($value)&&$key!=='otp'&&$key!=='challenge') { $safe_values[sanitize_key($key)]=self::clean($value,600); }
        }
        $name=self::clean($safe_values['name']??'',80);
        $raw_phone=self::clean($safe_values['phone']??'',20);
        $phone=self::canonical_phone($raw_phone);
        $email=is_string($safe_values['email']??null)?sanitize_email($safe_values['email']):'';
        $tracking=TLIT_Attribution::normalize($p);
        foreach(['landing_page','referrer'] as $key) { $tracking[$key]=self::url($tracking[$key])?:($key==='referrer'?'direct':''); }
        $url=self::url($p['submission_url']??($tracking['landing_page']??''));
        $variant=self::variant($p['page_variant']??'',$url);
        $status=self::clean($p['lifecycle_status']??'incomplete',24);
        if(!in_array($status,['incomplete','otp_pending','otp_failed'],true)) { $status='incomplete'; }
        $total=max(1,min(50,(int)($p['total_steps']??1)));$current=max(0,min($total,(int)($p['current_step']??0)));
        // Reaching an OTP state means the visitor reached the final verification step,
        // even when the browser reports the preceding answer as the last completed field.
        if(in_array($status,['otp_pending','otp_failed'],true)) { $current=$total;$p['last_field']='otp'; }
        $payload=['values'=>$safe_values,'tracking'=>$tracking,'details'=>self::clean_details($p['details']??[]),'last_event'=>self::clean($p['last_event']??'step_saved',40)];
        $journey=tlit_journey_clean($p['journey']??null);if($journey) { $payload['journey']=$journey; }
        $now=current_time('mysql',true);$otp_requested=$row->otp_requested_at??null;$otp_failed=$row->otp_failed_at??null;$otp_error='';$attempts=(int)($row->otp_attempts??0);
        $otp_expires = $row->otp_expires_at ?? null;
        if ($status === 'otp_pending') {
            $deadline = self::draft_otp_deadline($p['otp_challenge'] ?? null, $phone, $source, $otp_source);
            if (!$otp_requested || ($deadline && $deadline !== $otp_expires)) { $otp_requested = $now; }
            $otp_expires = $deadline ?? $otp_expires;
        }
        if($status==='otp_failed') { $otp_failed=$now;$incoming_error=self::clean($p['otp_error']??'',255);$otp_error=$incoming_error!==''?$incoming_error:(string)($row->otp_error??'');if(!$row||$row->lifecycle_status!=='otp_failed'||$incoming_error!==''){$attempts++;} }
        $data=['updated_at'=>$now,'name'=>$name,'phone'=>$phone,'email'=>$email,'source'=>$source,'page_variant'=>$variant,'submission_url'=>$url,'lifecycle_status'=>$status,'current_step'=>$current,'total_steps'=>$total,'last_field'=>self::clean($p['last_field']??'',40),'payload'=>wp_json_encode($payload),'otp_requested_at'=>$otp_requested,'otp_expires_at'=>$otp_expires,'otp_failed_at'=>$otp_failed,'otp_error'=>$otp_error,'otp_attempts'=>$attempts];
        if($row) {
            if($row->lifecycle_status==='verified') { return ['success'=>true,'draft_token'=>$token,'status'=>'verified']; }
            if($wpdb->update(self::draft_table(),$data,['id'=>$row->id])===false) { return self::error('Form progress could not be saved.',503); }
            $draft_id=(int)$row->id;
        } else {
            $data=array_merge(['request_id'=>$request_id,'token_hash'=>self::draft_token_hash($request_id,$token),'created_at'=>$now],$data);
            if($wpdb->insert(self::draft_table(),$data)!==1) { return self::error('Form progress could not be saved.',503); }
            $draft_id=(int)$wpdb->insert_id;
        }
        // Listeners may schedule a delayed abandonment check. They never perform
        // network requests while the visitor's progress request is running.
        try { do_action('tlit_lp_draft_saved',$draft_id); } catch(Throwable $error) { update_option('tlit_teams_queue_error',1,false); }
        return ['success'=>true,'draft_token'=>$token,'status'=>$status,'draft_id'=>$draft_id];
    }
    static function complete_draft($request_id,$lead_id) {
        global $wpdb;$request_id=self::clean($request_id,80);
        if(!preg_match('/^[a-f0-9-]{36}$/D',$request_id)) { return false; }
        $now=current_time('mysql',true);
        return $wpdb->update(self::draft_table(),['lifecycle_status'=>'verified','lead_id'=>absint($lead_id),'completed_at'=>$now,'updated_at'=>$now],['request_id'=>$request_id])!==false;
    }
    static function draft_filters($input=[]) {
        global $wpdb;$input=is_array($input)?$input:[];$sql=' WHERE 1=1';$values=[];
        foreach(['source','page_variant'] as $key) { $value=self::clean($input[$key]??'',80);if($value!==''){$sql.=" AND $key=%s";$values[]=$value;} }
        $status=self::clean($input['lifecycle_status']??'',24);
        if($status==='otp_failed') { $sql.=" AND (lifecycle_status='otp_failed' OR (lifecycle_status='otp_pending' AND COALESCE(otp_expires_at, otp_requested_at + INTERVAL 5 MINUTE) <= UTC_TIMESTAMP()))"; }
        elseif($status==='otp_pending') { $sql.=" AND lifecycle_status='otp_pending' AND COALESCE(otp_expires_at, otp_requested_at + INTERVAL 5 MINUTE) > UTC_TIMESTAMP()"; }
        elseif(isset(self::draft_statuses()[$status])) { $sql.=' AND lifecycle_status=%s';$values[]=$status; }
        foreach(['from'=>'>=','to'=>'<'] as $key=>$op) { $value=self::clean($input[$key]??'',10);if($value!==''){$bound=self::date_bound($value,$key==='to');if($bound===null){$sql.=' AND 1=0';}else{$sql.=" AND created_at $op %s";$values[]=$bound;}} }
        $search=self::clean($input['search']??'',200);if($search!==''){$sql.=' AND (name LIKE %s OR phone LIKE %s OR email LIKE %s OR request_id LIKE %s)';$like='%'.$wpdb->esc_like($search).'%';array_push($values,$like,$like,$like,$like);}
        return $values?$wpdb->prepare($sql,$values):$sql;
    }
    static function query_drafts($filters=[],$page=1,$per_page=25) {
        global $wpdb;$page=max(1,(int)$page);$per_page=max(1,min(100,(int)$per_page));$where=self::draft_filters($filters);
        $rows=$wpdb->get_results('SELECT * FROM '.self::draft_table().$where.' ORDER BY updated_at DESC,id DESC LIMIT '.$per_page.' OFFSET '.(($page-1)*$per_page));
        if($wpdb->last_error!=='') { return self::error('Form sessions could not be loaded.',503); }
        $total=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.self::draft_table().$where);
        return $wpdb->last_error!==''?self::error('Form session count could not be loaded.',503):['rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$per_page];
    }
    static function get_draft($id) { global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::draft_table().' WHERE id=%d',absint($id))); }
    static function draft_counts() {
        global $wpdb;$counts=array_fill_keys(array_keys(self::draft_statuses()),0);
        $rows=$wpdb->get_results("SELECT CASE WHEN lifecycle_status='otp_pending' AND COALESCE(otp_expires_at, otp_requested_at + INTERVAL 5 MINUTE) <= UTC_TIMESTAMP() THEN 'otp_failed' ELSE lifecycle_status END AS state,COUNT(*) AS total FROM ".self::draft_table()." GROUP BY state");
        foreach((array)$rows as $row) { if(isset($counts[$row->state]))$counts[$row->state]=(int)$row->total; }
        return $counts;
    }
    /** Called only after the owning form adapter has validated its verification policy. Never sends to CRM. */
    static function ingest(array $p,array $context=[]) {
        $id=self::clean($p['request_id']??'',80);
        if(!preg_match('/^[A-Za-z0-9_.:-]{8,80}$/D',$id)) { return self::error('A valid form session is required.'); }
        $lock=self::lock('lead-capture-'.$id);
        if(!$lock) { return self::error('This enquiry is being saved. Please retry.',409); }
        try { return self::ingest_locked($p,$context); } finally { delete_option($lock); }
    }
    private static function ingest_locked(array $p,array $context=[]) {
        global $wpdb;
        $id=self::clean($p['request_id']??'',80);
        $name=self::clean($p['name']??'',80);$phone=self::canonical_phone($p['phone']??'');
        $email=is_string($p['email']??null)?sanitize_email($p['email']):'';
        $source=$context['source']??($p['intent']??'');
        $optional_email=in_array($source,['chatbot','website_form'],true)&&$email==='';
        if(!preg_match('/^[A-Za-z0-9_.:-]{8,80}$/D',$id)||strlen($name)<2||!$phone||(!$optional_email&&!is_email($email))||strlen($email)>254||!isset(self::labels()[$source])) { return self::error('Please check the lead contact details.'); }
        $tracking=TLIT_Attribution::normalize($p);
        foreach(['landing_page','referrer'] as $key) { $tracking[$key]=self::url($tracking[$key])?:($key==='referrer'?'direct':''); }
        $url=self::url($p['submission_url']??($p['tracking']['submission_url']??''))?:$tracking['landing_page'];
        $variant=self::variant($context['page_variant']??($p['page_variant']??($p['tracking']['page_variant']??'')),$url);
        $data=['goal'=>self::clean($p['goal']??'',250),'details'=>self::clean_details($p['details']??[]),'status'=>self::clean($p['status']??'',250),'timeline'=>self::clean($p['timeline']??'',250),'question'=>self::clean($p['question']??'',500),'marketingConsent'=>($p['marketingConsent']??false)===true,'consent_text'=>self::clean($p['consent_text']??'Course news and marketing messages on WhatsApp and email; opt out anytime.',500),'request_permission'=>'Contact requested about course enquiry or brochure','tracking'=>$tracking,'page_variant'=>$variant,'submission_url'=>$url,'brochure_downloaded'=>($p['brochure_downloaded']??false)===true];
        $verified=!empty($context['otp_verified']);
        $fingerprint=self::hash(wp_json_encode([$name,$phone,$email,$source,$data,$verified]));
        // Added after the fingerprint: timings differ on a retry of the same registration.
        $journey=tlit_journey_clean($p['journey']??null);if($journey) { $data['journey']=$journey; }
        $previous=$wpdb->suppress_errors(true);
        try {
            $existing=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE request_id=%s',$id));
            if($wpdb->last_error!=='') { return self::error('Your request could not be saved. Please retry.',503); }
            if($existing) {
                if(!hash_equals($existing->fingerprint,$fingerprint)) {
                    $completed=self::complete_managed_draft($existing,[$name,$phone,$email,$source,$data],$fingerprint,$verified);
                    if(is_wp_error($completed)) { return $completed; }
                    if($completed) {
                        self::complete_draft($id,(int)$completed->id);
                        try { do_action('tlit_lp_lead_created',(int)$completed->id); } catch(Throwable $error) { update_option('tlit_teams_queue_error',1,false); }
                        return self::existing($completed,$fingerprint);
                    }
                }
                $result=self::existing($existing,$fingerprint,[$name,$phone,$email,$source,$data,$p]);if(!is_wp_error($result)){self::complete_draft($id,(int)$existing->id);}return $result;
            }
            $now=current_time('mysql',true);$data['captured_at']=gmdate('c');
            $ok=$wpdb->insert(self::table(),['request_id'=>$id,'fingerprint'=>$fingerprint,'created_at'=>$now,'updated_at'=>$now,'name'=>$name,'phone'=>$phone,'email'=>$email,'source'=>$source,'page_variant'=>$variant,'submission_url'=>$url,'payload'=>wp_json_encode($data),'otp_verified'=>$verified?1:0,'advisor_note'=>'','review_history'=>'[]']);
            if($ok===1) {
                $lead_id=(int)$wpdb->insert_id;
                self::complete_draft($id,$lead_id);
                // Alert failures never undo a successfully saved enquiry. Listeners
                // only enqueue; a parent conversation transaction may still be open.
                try { do_action('tlit_lp_lead_created',$lead_id); } catch(Throwable $error) { update_option('tlit_teams_queue_error',1,false); }
                return ['success'=>true,'receipt'=>'LP-'.$lead_id,'lead_id'=>$lead_id,'duplicate'=>false,'download_token'=>self::download_token($lead_id,$id)];
            }
            // A competing request can win the unique request_id insertion.
            $existing=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE request_id=%s',$id));
            if($existing) { $result=self::existing($existing,$fingerprint,[$name,$phone,$email,$source,$data,$p]);if(!is_wp_error($result)){self::complete_draft($id,(int)$existing->id);}return $result; }
            return self::error('Your request could not be saved. Please retry.',503);
        } finally { $wpdb->suppress_errors($previous); }
    }
    static function existing($row,$fingerprint,$incoming=[]) {
        $matches=hash_equals($row->fingerprint,$fingerprint);
        // v0.1 receipts remain replayable after the schema upgrade. Reconstruct only
        // their old field set; never create a second row or send it to TeleCRM.
        if(!$matches && !array_key_exists('details',json_decode($row->payload,true)?:[]) && count($incoming)===6) {
            [$name,$phone,$email,$source,$data,$raw]=$incoming;
            $old=json_decode($row->payload,true)?:[];unset($old['captured_at']);
            $candidate=[];
            foreach($old as $key=>$value) {
                if($key==='tracking') {
                    $candidate[$key]=[];
                    foreach($value as $tracking_key=>$tracking_value) { $candidate[$key][$tracking_key]=self::clean($raw['tracking'][$tracking_key]??'',500); }
                } else { $candidate[$key]=$data[$key]??null; }
            }
            $legacy_phone=str_starts_with($phone,'+91')?substr($phone,3):$phone;
            $matches=hash_equals($row->fingerprint,self::hash(wp_json_encode([$name,$legacy_phone,$email,$source,$candidate])));
        }
        if(!$matches) { return self::error('This request was already saved with different details.',409); }
        try { do_action('tlit_lp_lead_replayed',(int)$row->id); }
        catch(Throwable $error) { update_option('tlit_cb_whatsapp_queue_error',1,false); }
        return ['success'=>true,'receipt'=>'LP-'.$row->id,'lead_id'=>(int)$row->id,'duplicate'=>true,'download_token'=>self::download_token($row->id,$row->request_id)];
    }
    static function download_token($id,$request_id) { return self::hash('brochure-download|'.(int)$id.'|'.$request_id); }
    static function get($id) { global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id=%d',absint($id))); }
    /** Read human answers consistently without rewriting historic capture/fingerprint data. */
    static function read_payload($row) {
        $row = (array) $row;
        $data = json_decode($row['payload'] ?? '{}', true);
        if (!is_array($data)) { return []; }
        // Scope aliases to the actual submitting form, never the acquisition URL
        // or course alone: Financials and the older SCM form use different labels.
        $path = parse_url($row['submission_url'] ?? '', PHP_URL_PATH);
        if (($row['page_variant'] ?? '') === 'oracle_scm' &&
            in_array($row['source'] ?? '', ['general', 'popup'], true) &&
            rtrim((string) $path, '/') === '/rm-smc-788988' && is_string($data['goal'] ?? null)) {
            $data['goal'] = self::scm_event_goal_labels()[$data['goal']] ?? $data['goal'];
        }
        return $data;
    }
    /** Trusted Conversation Bridge adapter. Capturing/enriching a contact never sends to CRM. */
    static function sync_conversation(array $p,$existing_lead_id=0) {
        global $wpdb;
        $request_id=self::clean($p['request_id']??'',80);
        if(!preg_match('/^cb-conversation-([1-9][0-9]*)$/D',$request_id,$match)) { return self::error('A valid conversation reference is required.'); }
        $conversation_id=(int)$match[1];$phone=self::canonical_phone($p['phone']??'');$name=self::clean($p['name']??'',80);
        $email=is_string($p['email']??null)?sanitize_email($p['email']):'';
        $source=($p['source']??'')==='chatbot_brochure'?'chatbot_brochure':'chatbot';
        if(!$phone||strlen($name)<2||($email!==''&&!is_email($email))||strlen($email)>254||($source==='chatbot_brochure'&&$email==='')) { return self::error('A name and valid phone number are needed before this chat can be qualified.'); }
        $conversation_lock=self::lock('conversation-link-'.$conversation_id);if(!$conversation_lock) { return self::error('This conversation contact is being updated. Please retry.',409); }
        $lead_lock=false;
        try {
            $row=$existing_lead_id?self::get($existing_lead_id):$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE request_id=%s',$request_id));
            if($wpdb->last_error!=='') { return self::error('The conversation lead could not be loaded.',503); }
            if($existing_lead_id&&!$row) { return self::error('The linked lead is unavailable. Reload the conversation before retrying.',409); }
            if(!$row) {
                $p['request_id']=$request_id;$p['phone']=$phone;$p['email']=$email;$p['name']=$name;
                $p['details']=array_merge(is_array($p['details']??null)?$p['details']:[],['conversation_reference'=>'CB-'.$conversation_id,'conversation_id'=>(string)$conversation_id]);
                return self::ingest($p,['source'=>$source,'otp_verified'=>!empty($p['otp_verified'])]);
            }
            // A stable, server-owned link is required. Never associate sessions by phone alone.
            if(self::canonical_phone($row->phone)!==$phone) { return self::error('The conversation and linked lead have different phone numbers. Review the contact before syncing.',409); }
            $lead_lock=self::lock('lead-review-'.(int)$row->id);if(!$lead_lock) { return self::error('This lead is being reviewed. Please retry.',409); }
            $row=self::get($row->id);$data=json_decode($row->payload,true)?:[];
            $existing_reference=$data['details']['conversation_reference']??'';
            if($existing_reference!==''&&$existing_reference!=='CB-'.$conversation_id) { return self::error('This lead belongs to another conversation.',409); }
            $data['details']=array_merge($data['details']??[],self::clean_details($p['details']??[]),['conversation_reference'=>'CB-'.$conversation_id,'conversation_id'=>(string)$conversation_id]);
            if(array_key_exists('goal',$p)) { $data['goal']=self::clean($p['goal'],250); }
            if(($p['marketingConsent']??false)===true) { $data['marketingConsent']=true;$data['consent_text']=self::clean($p['consent_text']??($data['consent_text']??''),500); }
            foreach(self::tracking_keys() as $key) {
                if(empty($data['tracking'][$key])&&!empty($p['tracking'][$key])) { $data['tracking'][$key]=self::clean($p['tracking'][$key],500); }
            }
            foreach(['landing_page','referrer'] as $key) { $data['tracking'][$key]=self::url($data['tracking'][$key]??'')?:($key==='referrer'?'direct':''); }
            if(!empty($p['brochure_downloaded'])) { $data['brochure_downloaded']=true;if(empty($data['brochure_downloaded_at'])) { $data['brochure_downloaded_at']=gmdate('c'); } }
            $patch=['name'=>$name,'payload'=>wp_json_encode($data),'updated_at'=>current_time('mysql',true)];
            if($email!=='') { $patch['email']=$email; }
            if($source==='chatbot_brochure'&&$row->source==='chatbot') { $patch['source']='chatbot_brochure'; }
            if(!empty($p['otp_verified'])) { $patch['otp_verified']=1; }
            // Preserve the original form/page attribution when linking a brochure receipt.
            if($row->submission_url==='') { $patch['submission_url']=self::url($p['submission_url']??''); }
            if($row->page_variant===''||$row->page_variant==='unknown') { $patch['page_variant']=self::variant($p['page_variant']??'',$patch['submission_url']??$row->submission_url); }
            if($wpdb->update(self::table(),$patch,['id'=>$row->id])===false) { return self::error('The conversation contact could not be saved.',503); }
            if(isset($patch['source']) && $patch['source']==='chatbot_brochure') {
                try { do_action('tlit_lp_form_completed',(int)$row->id); }
                catch(Throwable $error) { update_option('tlit_cb_whatsapp_queue_error',1,false); }
            }
            return ['success'=>true,'receipt'=>'LP-'.$row->id,'lead_id'=>(int)$row->id,'duplicate'=>true,'download_token'=>self::download_token($row->id,$row->request_id)];
        } finally { if($lead_lock) { delete_option($lead_lock); }delete_option($conversation_lock); }
    }
    /** Called inside the Conversation Bridge privacy transaction; separate brochure records remain. */
    static function erase_conversation_lead($id,$conversation_id) {
        global $wpdb;$row=self::get($id);if(!$row) { return $wpdb->last_error===''; }
        if($row->request_id!=='cb-conversation-'.absint($conversation_id)) { return true; }
        return $wpdb->delete(self::table(),['id'=>(int)$id,'request_id'=>$row->request_id])!==false;
    }
    static function backfill_sources() {
        global $wpdb;$lock=self::lock('source-backfill');if(!$lock) { return ['processed'=>0,'updated'=>0,'complete'=>false]; }
        try {
            $cursor=(int)get_option('tlit_lp_sources_cursor',0);
            $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id>%d ORDER BY id ASC LIMIT 100',$cursor));
            if($wpdb->last_error!=='') { return ['processed'=>0,'updated'=>0,'complete'=>false]; }
            $updated=0;
            foreach($rows as $row) {
                $data=json_decode($row->payload,true)?:[];$patch=[];
                $url=$row->submission_url?:self::url($data['submission_url']??($data['tracking']['submission_url']??($data['tracking']['landing_page']??'')));
                if($row->submission_url===''&&$url!=='') { $patch['submission_url']=$url; }
                if($row->page_variant===''||$row->page_variant==='unknown') {
                    $variant=self::variant($data['page_variant']??($data['tracking']['page_variant']??''),$url);
                    if(in_array($variant,['v1','v2','v3'],true)) { $patch['page_variant']=$variant; }
                }
                if($patch) { if($wpdb->update(self::table(),$patch,['id'=>$row->id])===false) { return ['processed'=>0,'updated'=>$updated,'complete'=>false]; }$updated++; }
                $cursor=(int)$row->id;
            }
            update_option('tlit_lp_sources_cursor',$cursor,false);$complete=count($rows)<100;
            if($complete) { update_option('tlit_lp_sources_backfill','1',false); }
            elseif(!wp_next_scheduled('tlit_lp_backfill_sources')) { wp_schedule_single_event(time()+10,'tlit_lp_backfill_sources'); }
            return ['processed'=>count($rows),'updated'=>$updated,'complete'=>$complete];
        } finally { delete_option($lock); }
    }
    static function update_details($id,array $updates) {
        global $wpdb;$lock=self::lock('lead-review-'.absint($id));if(!$lock) { return self::error('This lead is being updated. Please retry.',409); }
        try {
            $row=self::get($id);if(!$row) { return self::error('Lead not found.',404); }
            $data=json_decode($row->payload,true)?:[];
            $data['details']=array_merge($data['details']??[],self::clean_details($updates['details']??[]));
            if(!empty($updates['brochure_downloaded'])) { $data['brochure_downloaded']=true;$data['brochure_downloaded_at']=gmdate('c'); }
            return $wpdb->update(self::table(),['payload'=>wp_json_encode($data),'updated_at'=>current_time('mysql',true)],['id'=>$row->id])!==false?true:self::error('The details could not be saved.',503);
        } finally { delete_option($lock); }
    }
    static function filters($input=null) {
        global $wpdb;$input=is_array($input)?$input:wp_unslash($_GET);$sql=' WHERE 1=1';$values=[];
        $self_paced = ($input['page'] ?? '') === TLIT_CB_Self_Paced::PAGE;
        $sql .= ($self_paced ? ' AND (' : ' AND NOT (').TLIT_CB_Self_Paced::condition().')';
        foreach(['source','crm_status','lead_status','page_variant'] as $key) {
            $value=self::clean($input[$key]??'',80);if($value!=='') { $sql.=" AND $key=%s";$values[]=$value; }
        }
        foreach(['from'=>'>=','to'=>'<'] as $key=>$op) {
            $value=self::clean($input[$key]??'',10);
            if($value!=='') {
                $bound=self::date_bound($value,$key==='to');
                if($bound===null) { $sql.=' AND 1=0'; }
                else { $sql.=" AND created_at $op %s";$values[]=$bound; }
            }
        }
        foreach(['utm_source','utm_campaign'] as $key) {
            $value=self::clean($input[$key]??'',200);
            if($value!=='') { $sql.=" AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.tracking.$key'))=%s";$values[]=$value; }
        }
        $search=self::clean($input['search']??'',200);
        if($search!=='') { $sql.=' AND (name LIKE %s OR phone LIKE %s OR email LIKE %s)';$value='%'.$wpdb->esc_like($search).'%';array_push($values,$value,$value,$value); }
        return $values?$wpdb->prepare($sql,$values):$sql;
    }
    static function query($filters=[],$page=1,$per_page=25) {
        global $wpdb;$page=max(1,(int)$page);$per_page=max(1,min(100,(int)$per_page));$where=self::filters($filters);
        $rows=$wpdb->get_results('SELECT * FROM '.self::table().$where.' ORDER BY id DESC LIMIT '.$per_page.' OFFSET '.(($page-1)*$per_page));
        if($wpdb->last_error!=='') { return self::error('The lead inbox could not be loaded.',503); }
        $total=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.self::table().$where);
        if($wpdb->last_error!=='') { return self::error('The lead count could not be loaded.',503); }
        return ['rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$per_page];
    }
    static function counts($filters=[]) { global $wpdb;$rows=$wpdb->get_results('SELECT lead_status,COUNT(*) AS total FROM '.self::table().self::filters($filters).' GROUP BY lead_status');$counts=array_fill_keys(array_keys(self::statuses()),0);foreach($rows as $row) { $counts[$row->lead_status]=(int)$row->total; }return $counts; }
    static function save_note($id,$note,$deliver=false) {
        if($deliver && trim(sanitize_textarea_field((string)$note))==='') { return self::error('Enter call notes before syncing Remarks.'); }
        return self::save_review($id,null,$note,get_current_user_id(),$deliver);
    }
    static function save_status($id,$status,$note,$actor=0,$deliver=true,$review_context=[]) {
        if(!isset(self::statuses()[$status])) { return self::error('Choose a valid counsellor status.'); }
        return self::save_review($id,$status,$note,$actor,$deliver,$review_context);
    }
    private static function save_review($id,$status,$note,$actor,$deliver,$review_context=[]) {
        global $wpdb;
        $lock=self::lock('lead-review-'.absint($id));if(!$lock) { return self::error('This lead is being reviewed. Please retry.',409); }
        try {
            $row=self::get($id);if(!$row) { return self::error('Lead not found.',404); }
            // Notes-only saves read the current qualification while holding the review lock.
            $status=$status??$row->lead_status;
            if(!isset(self::statuses()[$status])) { return self::error('Choose a valid counsellor status.'); }
            $history=json_decode($row->review_history??'[]',true)?:[];$now=current_time('mysql',true);
            $history[]=['from'=>$row->lead_status,'to'=>$status,'actor'=>(int)$actor,'at'=>$now];$history=array_slice($history,-100);
            $patch=['lead_status'=>$status,'advisor_note'=>substr(sanitize_textarea_field((string)$note),0,5000),'reviewed_by'=>absint($actor),'reviewed_at'=>$now,'updated_at'=>$now,'review_history'=>wp_json_encode($history)];
            if(($review_context['remarks_mode']??'')==='call_notes_only') {
                $data=json_decode($row->payload,true)?:[];
                $reviewer=self::clean($review_context['reviewer']??'',80);
                $data['team_review']=['remarks_mode'=>'call_notes_only','reviewer'=>$reviewer];
                $history[count($history)-1]['reviewer']=$reviewer;
                $history[count($history)-1]['origin']='private_team';
                $patch['payload']=wp_json_encode($data);$patch['review_history']=wp_json_encode($history);
            }
            $saved=$wpdb->update(self::table(),$patch,['id'=>$row->id]);
            if($saved===false) { return self::error('The review could not be saved. TeleCRM was not contacted.',503); }
            // Year-End Sale leads are pushed only with the explicit Push to TeleCRM button.
            if($deliver && !TLIT_CB_Self_Paced::matches($row) && isset(self::crm_statuses()[$status])) { self::push_locked($row->id); }
            do_action('tlit_lp_review_saved',$row->id,$status,(int)$actor);
            return self::get($row->id);
        } finally { delete_option($lock); }
    }
    /** Year-End Sale: mark a lead paid (TeleCRM status Enrolled) or back to New. Never contacts TeleCRM. */
    static function sale_mark($id,$paid,$actor) {
        $row=self::get($id);
        if(!$row||!TLIT_CB_Self_Paced::matches($row)) { return self::error('This action is only for Year-End Sale leads.',404); }
        if(!$paid&&$row->crm_status!=='pending') { return self::error('This lead has already been sent to TeleCRM, so it cannot be marked unpaid here.',409); }
        $lines=array_values(array_filter(preg_split('/\R/',(string)$row->advisor_note),function($l){ return strpos($l,'Year-end sale: marked paid')!==0; }));
        if($paid) { $user=get_userdata((int)$actor);$lines[]='Year-end sale: marked paid by '.($user?$user->display_name:'team').' on '.self::display_date(current_time('mysql',true)); }
        $result=self::save_review($row->id,$paid?'enrolled':'new',implode("\n",$lines),$actor,false);
        return is_wp_error($result)?$result:true;
    }
    /** Year-End Sale: push one paid lead to TeleCRM, only when the switch is on. */
    static function sale_push($id) {
        $row=self::get($id);
        if(!$row||!TLIT_CB_Self_Paced::matches($row)) { return self::error('This action is only for Year-End Sale leads.',404); }
        if(!TLIT_Sale_Leads::telecrm_on()) { return self::error('Pushing to TeleCRM is switched off in Integrations → Year-End Sale leads.',403); }
        if($row->lead_status!=='enrolled') { return self::error('Mark the lead as paid before pushing it to TeleCRM.',409); }
        $ok=self::push($row->id);$fresh=self::get($row->id);
        return $ok?true:self::error(($fresh&&$fresh->crm_message!=='')?$fresh->crm_message:'The lead could not be pushed to TeleCRM.',502);
    }
    static function sale_delete($id) {
        global $wpdb;
        $lock = self::lock('lead-review-'.(int)$id);
        if (!$lock) { return self::error('This lead is being reviewed. Try again shortly.', 409); }
        $failure = self::error('The lead could not be deleted. Please try again.', 503);
        $committed = false;
        $teams_jobs = [];
        try {
            if ($wpdb->query('START TRANSACTION') === false) { return $failure; }
            $leads = self::table();
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $leads WHERE id=%d FOR UPDATE", $id));
            if ($wpdb->last_error !== '') { return $failure; }
            if (!TLIT_CB_Self_Paced::matches($row)) {
                return self::error('Only Self-Paced Leads can be deleted here.', 404);
            }
            if ($row->crm_status === 'sending') {
                return self::error('A TeleCRM sync is in progress. Try again after it finishes.', 409);
            }
            $reference = 'LP-'.(int)$id;
            $records = [self::draft_table()=>['lead_id'=>(int)$id]];
            if (class_exists('TLIT_CB_Lead_Ops') && get_option('tlit_cb_ops_schema') === TLIT_CB_Lead_Ops::SCHEMA) {
                $records[TLIT_CB_Lead_Ops::table()] = ['reference'=>$reference];
                $records[TLIT_CB_Lead_Ops::table(true)] = ['reference'=>$reference];
            }
            if (class_exists('TLIT_CB_Team_Access') && get_option('tlit_cb_team_schema') === '1') {
                $records[TLIT_CB_Team_Access::table()] = ['identity_key'=>$reference];
            }
            if (class_exists('TLIT_Teams_Notifications') && get_option('tlit_teams_schema') === TLIT_Teams_Notifications::SCHEMA) {
                $teams = TLIT_Teams_Notifications::table();
                $teams_jobs = $wpdb->get_results($wpdb->prepare("SELECT id,state FROM $teams WHERE identity_key=%s FOR UPDATE", $reference));
                if ($wpdb->last_error !== '') { return $failure; }
                foreach ($teams_jobs as $job) {
                    if ($job->state === 'sending') { return self::error('A Teams alert is being sent. Try again shortly.', 409); }
                }
                $records[$teams] = ['identity_key'=>$reference];
            }
            if (class_exists('TLIT_CB_WhatsApp_Registration') && get_option('tlit_cb_whatsapp_schema') === TLIT_CB_WhatsApp_Registration::SCHEMA) {
                $records[TLIT_CB_WhatsApp_Registration::table()] = ['lead_id'=>(int)$id];
            }
            foreach ($records as $table=>$where) {
                if ($wpdb->delete($table, $where) === false) { return $failure; }
            }
            if ($wpdb->delete($leads, ['id'=>(int)$id]) !== 1 || $wpdb->query('COMMIT') === false) { return $failure; }
            $committed = true;
        } finally {
            if (!$committed) { $wpdb->query('ROLLBACK'); }
            delete_option($lock);
        }
        foreach ($teams_jobs as $job) {
            wp_clear_scheduled_hook('tlit_teams_deliver', [(int)$job->id]);
        }
        wp_clear_scheduled_hook('tlit_cb_whatsapp_send', [(int)$id]);
        return true;
    }
    static function menu() {
        add_submenu_page('tlit-chat-bridge','Landing Page Leads','Landing Page Leads','manage_options','tlit-landing-leads',[__CLASS__,'render']);
        add_submenu_page('tlit-chat-bridge','Self-Paced Leads','Self-Paced Leads','manage_options',TLIT_CB_Self_Paced::PAGE,[__CLASS__,'render']);
        if(!class_exists('TLIT_CB_Admin')) { add_menu_page('Landing Page Leads','Landing Page Leads','manage_options','tlit-landing-leads',[__CLASS__,'render'],'dashicons-forms',59); }
    }
    static function admin() { if(!current_user_can('manage_options')) { wp_die('Access denied.','',['response'=>403]); } }
    static function render() { self::admin();if(class_exists('TLIT_LP_Admin')) { TLIT_LP_Admin::render(); }else { echo '<div class="wrap"><h1>Landing Page Leads</h1><p>The lead inbox interface is unavailable.</p></div>'; } }
    static function form_start($operation,$id=0) { echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"'.(in_array($operation,['status','draft_review'],true)?' data-lp-review-form data-ajax-url="'.esc_url(admin_url('admin-ajax.php')).'"':'').'><input type="hidden" name="action" value="tlit_lp_action"><input type="hidden" name="operation" value="'.esc_attr($operation).'"><input type="hidden" name="id" value="'.(int)$id.'">';wp_nonce_field('tlit_lp_action'); }
    static function review_submission($id,array $input) {
        $note=$input['note']??'';
        if(!is_string($note)) { return self::error('Enter valid call notes.'); }
        $notes_only=$input['sync_call_notes']??'';
        if(!is_string($notes_only) || !in_array($notes_only,['','1'],true)) { return self::error('Choose a valid review action.'); }
        $draft_review=($input['operation']??'status')==='draft_review';
        if($notes_only==='1') { return $draft_review?self::error('Use the single review save button.'):self::save_note($id,$note,true); }
        $status=$input['lead_status']??($input['status']??'');
        if(!is_string($status)) { return self::error('Choose a valid counsellor status.'); }
        return $draft_review?self::save_draft_review($id,sanitize_key($status),$note,get_current_user_id()):self::save_status($id,sanitize_key($status),$note,get_current_user_id());
    }
    static function ajax_review() {
        if(!current_user_can('manage_options')) { wp_send_json_error(['message'=>'Access denied.'],403); }
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST') { wp_send_json_error(['message'=>'Use the review form.'],405); }
        if(!check_ajax_referer('tlit_lp_action','_wpnonce',false)) { wp_send_json_error(['message'=>'Your session has expired. Refresh this page before saving.'],403); }
        $input=wp_unslash($_POST);
        $id=$input['id']??'';
        if(!is_scalar($id) || !ctype_digit((string)$id) || (int)$id<1 || !in_array($input['operation']??'status',['status','draft_review'],true)) { wp_send_json_error(['message'=>'Use a valid lead review form.'],400); }
        $result=self::review_submission(absint($id),$input);
        if(is_wp_error($result)) {
            $data=$result->get_error_data();$status=is_array($data)?(int)($data['status']??400):400;
            wp_send_json_error(['message'=>$result->get_error_message()],$status>=400&&$status<=599?$status:400);
        }
        wp_send_json_success(self::review_result($result));
    }
    static function action() {
        self::admin();if(($_SERVER['REQUEST_METHOD']??'')!=='POST') { wp_die('Use the review form.','',['response'=>405]); }check_admin_referer('tlit_lp_action');
        $p=wp_unslash($_POST);$operation=sanitize_key($p['operation']??'');$id=absint($p['id']??0);$result=true;
        if($operation==='settings') { $result=self::save_settings($p); }
        elseif($operation==='test_connection') { $result=self::test_connection(); }
        elseif(in_array($operation,['status','draft_review'],true)) { $result=self::review_submission($id,$p); }
        elseif($operation==='note') { $result=self::save_note($id,$p['note']??''); }
        elseif($operation==='resolve' && !empty($p['confirmed'])) { $result=self::reconcile($id,($p['resolution']??'')==='received'); }
        elseif($operation==='sale_paid'||$operation==='sale_unpaid') { $result=self::sale_mark($id,$operation==='sale_paid',get_current_user_id()); }
        elseif($operation==='sale_push') { $result=self::sale_push($id); }
        elseif($operation==='sale_delete') {
            $result = ($p['confirm_delete'] ?? '') === '1'
                ? self::sale_delete($id)
                : self::error('Confirm that you want to permanently delete this lead.');
            if (!is_wp_error($result)) {
                wp_safe_redirect(admin_url('admin.php?page='.TLIT_CB_Self_Paced::PAGE.'&notice=sale_deleted'));
                exit;
            }
        }
        elseif($operation==='push') { $row=self::get($id);$result=$row?self::save_status($id,$row->lead_status,$row->advisor_note,get_current_user_id()):self::error('Lead not found.',404); }
        else { $result=self::error('Unknown action.'); }
        if(is_wp_error($result)) { wp_die(esc_html($result->get_error_message())); }
        $notice=$operation==='test_connection'?'configuration_checked':'saved';
        $page=$id && $operation!=='draft_review' && TLIT_CB_Self_Paced::matches(self::get($id)) ? TLIT_CB_Self_Paced::PAGE : 'tlit-landing-leads';
        wp_safe_redirect(admin_url('admin.php?page='.$page.($operation==='draft_review'?'&view=dropoffs&draft='.$id:($id?'&lead='.$id:'')).($operation==='settings'||$operation==='test_connection'?'&view=integrations':'').'&notice='.$notice));exit;
    }
    static function export() {
        self::admin();check_admin_referer('tlit_lp_export');global $wpdb;$id=absint($_GET['lead']??0);$where=$id?$wpdb->prepare(' WHERE id=%d',$id):self::filters();
        $filename=($_GET['page']??'')===TLIT_CB_Self_Paced::PAGE?'self-paced-leads':'landing-page-leads';
        nocache_headers();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="'.$filename.'-'.gmdate('Ymd').'.csv"');
        $out=fopen('php://output','w');fputcsv($out,array_merge(['Reference','Received IST','Name','Phone','Email','Form','Page version','Submission URL','Goal','Profile','Timeline','Question','Brochure downloaded','Marketing consent','OTP verified','Counsellor status','TeleCRM status','Counsellor note'],self::tracking_keys(),['Details JSON']));$last=0;
        do { $rows=$wpdb->get_results('SELECT * FROM '.self::table().$where.' AND id>'.(int)$last.' ORDER BY id ASC LIMIT 500');foreach($rows as $row) { $data=self::read_payload($row);$cells=['LP-'.$row->id,self::display_date($row->created_at,'Y-m-d H:i:s'),$row->name,$row->phone,$row->email,self::labels()[$row->source]??$row->source,$row->page_variant,$row->submission_url,$data['goal']??'',$data['status']??'',$data['timeline']??'',$data['question']??'',!empty($data['brochure_downloaded'])?'Yes':'No',!empty($data['marketingConsent'])?'Yes':'No',$row->otp_verified?'Yes':'No',self::statuses()[$row->lead_status]??$row->lead_status,$row->crm_status,$row->advisor_note];foreach(self::tracking_keys() as $tracking_key) { $cells[]=$data['tracking'][$tracking_key]??''; }$cells[]=wp_json_encode($data['details']??[]);fputcsv($out,array_map(function($v){$v=(string)$v;return preg_match('/^[\s]*[=+@-]/',$v)?"'".$v:$v;},$cells));$last=$row->id; } }while(count($rows)===500);fclose($out);exit;
    }
}
if(function_exists('register_activation_hook')) { register_activation_hook(__FILE__,['TLIT_LP_Leads','install']); }
add_action('plugins_loaded',['TLIT_LP_Leads','boot'],20);
}
