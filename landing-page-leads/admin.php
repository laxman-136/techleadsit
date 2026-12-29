<?php
/** Private, server-rendered counsellor workspace. */
if (!defined('ABSPATH')) { exit; }
final class TLIT_LP_Admin {
    private static function value($row, $key, $default = '') {
        $row = (array) $row;
        return isset($row[$key]) && is_scalar($row[$key]) ? (string) $row[$key] : $default;
    }
    private static function url($args = array()) {
        return add_query_arg(array_merge(array('page'=>'tlit-landing-leads'), $args), admin_url('admin.php'));
    }
    private static function input($key) {
        return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
    }
    private static function filters() {
        $filters = array();
        foreach (array('from','to','page_variant','source','lead_status','crm_status','search','utm_source','utm_campaign') as $key) {
            $value = self::input($key); if ($value !== '') { $filters[$key] = $value; }
        }
        return $filters;
    }
    private static function draft_filters() {
        $filters = array();
        foreach (array('from','to','page_variant','source','lifecycle_status','search') as $key) {
            $value = self::input($key); if ($value !== '') { $filters[$key] = $value; }
        }
        return $filters;
    }
    private static function date($utc) {
        return TLIT_LP_Leads::display_date($utc);
    }
    private static function badge($value, $label = '') {
        return '<span class="lp-badge lp-badge--'.esc_attr(sanitize_key($value)).'">'.esc_html($label ?: ucwords(str_replace('_',' ',$value))).'</span>';
    }
    private static function form($operation, $id = 0) {
        TLIT_LP_Leads::form_start($operation, $id);
    }
    private static function select($name, $label, $options, $selected = '', $empty = null) {
        echo '<label>'.esc_html($label).'<select name="'.esc_attr($name).'">';
        if ($empty !== null) { echo '<option value="">'.esc_html($empty).'</option>'; }
        foreach ($options as $key=>$value) { echo '<option value="'.esc_attr($key).'" '.selected($selected,$key,false).'>'.esc_html($value).'</option>'; }
        echo '</select></label>';
    }
    private static function variants() { return TLIT_LP_Leads::variants(); }
    private static function crm_states() { return array('pending'=>'Not synced','sending'=>'Syncing','sent'=>'Synced to TeleCRM','failed'=>'Action needed','uncertain'=>'Check TeleCRM'); }
    private static function export_url($args) {
        return wp_nonce_url(add_query_arg(array_merge($args,array('action'=>'tlit_lp_export')),admin_url('admin-post.php')),'tlit_lp_export');
    }
    public static function render() {
        TLIT_LP_Leads::admin();
        wp_enqueue_style('tlit-lp-admin',plugin_dir_url(__FILE__).'admin.css',array(),TLIT_LP_Leads::VERSION.'-workspace8');
        wp_enqueue_script('tlit-lp-theme',plugins_url('../conversation-bridge/assets/admin.js',__FILE__),array(),'1.5.3-workspace6',true);
        if(absint(self::input('lead')) || (self::input('view')==='dropoffs' && absint(self::input('draft')))) {
            wp_enqueue_style('tlit-lp-sync',plugin_dir_url(__FILE__).'sync-feedback.css',array(),'1.0.0');
            wp_enqueue_script('tlit-lp-sync',plugin_dir_url(__FILE__).'sync-feedback.js',array(),'1.0.4',true);
        }
        $dropoffs = self::input('view') === 'dropoffs';
        $id = $dropoffs ? 0 : absint(self::input('lead'));
        $lead = $id ? TLIT_LP_Leads::get($id) : null;
        $self_paced = !$dropoffs && ($lead ? TLIT_CB_Self_Paced::matches($lead) : self::input('page') === TLIT_CB_Self_Paced::PAGE);
        $section = $self_paced ? array('page'=>TLIT_CB_Self_Paced::PAGE) : array();
        $title = $self_paced ? 'Self-paced leads' : 'Landing page leads';
        $description = $self_paced
            ? 'Oracle Fusion year-end sale enquiries. Teams alerts and WhatsApp confirmations are disabled for these submissions.'
            : 'Review, call and qualify enquiries before syncing with TeleCRM.';
        $is_light_theme=isset($_COOKIE['tlit_bridge_theme'])&&$_COOKIE['tlit_bridge_theme']==='light';
        echo '<div class="wrap lp-workspace'.($is_light_theme?' is-light':'').'" data-tlit-theme-root><script>(function(r){try{if(localStorage.getItem("tlit_bridge_theme")==="light"){r.classList.add("is-light");r.dataset.theme="light";}}catch(e){}})(document.currentScript.parentElement);</script><header class="lp-header"><div><p class="lp-eyebrow">TECH LEADS IT / COUNSELLOR WORKSPACE</p><h1>'.($dropoffs?'Form progress &amp; drop-offs':$title).'</h1><p>'.($dropoffs?'See every saved form journey, its latest completed step and OTP outcome.':$description).'</p></div><div class="lp-header-tools"><span class="lp-private"><span class="dashicons dashicons-lock" aria-hidden="true"></span> Private workspace</span><button type="button" class="tlit-cb-theme-toggle" data-tlit-theme-toggle aria-pressed="false" aria-label="Switch to light theme" title="Switch to light theme"><span aria-hidden="true"></span></button></div></header>';
        echo '<nav class="lp-tabs" data-tlit-tabbar aria-label="Bridge sections"><span class="tlit-tab-indicator" data-tlit-tab-indicator aria-hidden="true"></span><a href="'.esc_url(admin_url('admin.php?page=tlit-chat-bridge&view=dashboard')).'">Dashboard</a><a href="'.esc_url(admin_url('admin.php?page=tlit-chat-bridge')).'">Conversations</a><a class="'.(!$dropoffs && !$self_paced?'is-active':'').'" href="'.esc_url(self::url()).'"'.(!$dropoffs && !$self_paced?' aria-current="page"':'').'>Landing page leads</a><a class="'.($dropoffs?'is-active':'').'" href="'.esc_url(self::url(array('view'=>'dropoffs'))).'"'.($dropoffs?' aria-current="page"':'').'>Form drop-offs</a><a href="'.esc_url(admin_url('admin.php?page=tlit-chat-bridge&view=integrations')).'">Integrations</a><a class="'.($self_paced?'is-active':'').'" href="'.esc_url(self::url(array('page'=>TLIT_CB_Self_Paced::PAGE))).'"'.($self_paced?' aria-current="page"':'').'>Self-paced leads</a></nav>';
        $notice = self::input('notice');
        $notices = array('saved'=>'Your review has been saved. Check the TeleCRM sync status for the result.','configuration_checked'=>'The existing connection is available. Authentication is confirmed during an actual qualified lead sync.','sale_deleted'=>'The lead was deleted from Conversion Bridge.');
        if (isset($notices[$notice])) { echo '<div class="lp-notice" role="status">'.esc_html($notices[$notice]).'</div>'; }
        if (!$dropoffs && TLIT_LP_Leads::existing_connection() === null) {
            echo '<div class="lp-notice" role="status">The existing landing-page TeleCRM connection is unavailable. Leads remain saved here; restore that connection before syncing a qualified review.</div>';
        } elseif(!$dropoffs) {
            echo '<p class="lp-help">TeleCRM uses your existing landing-page connection automatically. Save a counsellor review to sync the lead and later status changes. New and Junk leads stay in WordPress.</p>';
        }
        // Old bookmarks continue to open the inbox; there is no second CRM setup.
        if($dropoffs) {
            if($draft_id=absint(self::input('draft'))) { self::dropoff_detail($draft_id); }
            else {
                wp_enqueue_script('tlit-lp-dropoffs-live',plugin_dir_url(__FILE__).'dropoffs-live.js',array(),'1.0.0',true);
                echo '<p class="lp-help"><button type="button" class="button" id="lp-live-toggle" aria-pressed="true">Pause live updates</button> <span id="lp-live-status" role="status">Updates every 5 seconds while this tab is visible.</span></p><div id="lp-live-content">';
                self::dropoffs();
                echo '</div>';
            }
        } elseif ($id) { self::detail($id, $lead, $section); }
        else { if ($self_paced) { self::refused(); } self::inbox($section); }
        echo '</div>';
    }
    private static function refused() {
        $rows = get_option(TLIT_LP_Leads::REFUSED_OPTION, []);
        if (!is_array($rows) || !$rows) { return; }
        echo '<details class="lp-panel"><summary><strong>Refused submissions ('.count($rows).')</strong> — people who tried to submit but were not saved. Call them if they have no lead below.</summary><div class="lp-table-scroll"><table class="lp-table"><thead><tr><th>Name</th><th>Phone</th><th>Course</th><th>Why it was refused</th><th>Tried (IST)</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr><td>'.esc_html($row['name'] ?? '').'</td><td>'.esc_html($row['phone'] ?? '').'</td><td>'.esc_html($row['course'] ?? '').'</td><td>'.esc_html($row['reason'] ?? '').'</td><td>'.esc_html(self::date($row['at'] ?? '')).'</td></tr>';
        }
        echo '</tbody></table></div></details>';
    }
    private static function inbox($section) {
        $self_paced = !empty($section);
        $filters = $section + self::filters(); $page = max(1,absint(self::input('paged')));
        $result = TLIT_LP_Leads::query($filters,$page,25);
        if (is_wp_error($result)) { echo '<div class="lp-panel"><h2>Leads could not be loaded</h2><p>Please refresh or check the database connection.</p></div>'; return; }
        $rows = $result['rows']; $total = (int)$result['total'];
        echo '<section class="lp-panel lp-inbox"><div class="lp-panel-header"><div><h2>Lead inbox <span class="lp-count">'.(int)$total.'</span></h2><p>Newest enquiries first. Page and form source stay attached to every lead.</p></div><a class="button" href="'.esc_url(self::export_url($filters)).'">Download filtered leads ↓</a></div>';
        echo '<form method="get" class="lp-filters"><input type="hidden" name="page" value="'.esc_attr($section['page'] ?? 'tlit-landing-leads').'"><label class="lp-search">Search leads<input type="search" name="search" placeholder="Name, email or phone" value="'.esc_attr($filters['search']??'').'"></label>';
        $variants = $self_paced ? array_intersect_key(self::variants(), array_flip(TLIT_LP_Leads::SCM_SALE_COURSES)) : self::variants();
        self::select('page_variant',$self_paced?'Course':'Landing page',$variants,$filters['page_variant']??'',$self_paced?'All courses':'All versions');
        self::select('source','Form type',TLIT_LP_Leads::labels(),$filters['source']??'','All forms');
        self::select('lead_status','Qualification',TLIT_LP_Leads::statuses(),$filters['lead_status']??'','All leads');
        self::select('crm_status','TeleCRM',self::crm_states(),$filters['crm_status']??'','All deliveries');
        echo '<label>From (IST)<input type="date" name="from" value="'.esc_attr($filters['from']??'').'"></label><label>To (IST)<input type="date" name="to" value="'.esc_attr($filters['to']??'').'"></label><label>UTM source<input name="utm_source" placeholder="e.g. google" value="'.esc_attr($filters['utm_source']??'').'"></label><label>UTM campaign<input name="utm_campaign" placeholder="Campaign name" value="'.esc_attr($filters['utm_campaign']??'').'"></label><div class="lp-filter-actions"><button class="button button-primary">Apply filters</button><a href="'.esc_url(self::url($section)).'">Reset</a></div></form>';
        echo '<div class="lp-table-scroll"><table class="lp-table"><thead><tr><th>Learner</th><th>'.($self_paced?'Course':'Page').' &amp; form</th><th>Campaign</th><th>Qualification</th><th>TeleCRM</th><th>Received (IST)</th><th><span class="screen-reader-text">Actions</span></th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $row = (array)$row; $data = json_decode($row['payload'],true) ?: array(); $tracking = $data['tracking']??array();
            echo '<tr><td><a class="lp-name" href="'.esc_url(self::url($section + array('lead'=>$row['id']))).'">'.esc_html($row['name']).'</a><span>'.esc_html($row['phone']).'</span><span>'.esc_html($row['email']).'</span></td><td><strong>'.esc_html(self::variants()[$row['page_variant']??'']??'Page not recorded').'</strong><span>'.esc_html(TLIT_LP_Leads::labels()[$row['source']]??$row['source']).'</span><small>LP-'.(int)$row['id'].'</small></td><td><strong>'.esc_html($self_paced ? self::sale_source($tracking) : ($tracking['utm_source']??'')).'</strong><span>'.esc_html($self_paced ? TLIT_Attribution::summary($tracking)['Campaign name'] : (($tracking['utm_campaign']??'') ?: 'No campaign recorded')).'</span><small>'.esc_html($tracking['utm_medium']??'').'</small></td><td>'.self::badge($row['lead_status']??'new',($self_paced&&($row['lead_status']??'')==='enrolled')?'Paid':(TLIT_LP_Leads::statuses()[$row['lead_status']??'new']??'New')).'</td><td>'.self::badge($row['crm_status'],self::crm_states()[$row['crm_status']]??$row['crm_status']).'</td><td><time>'.esc_html(self::date($row['created_at'])).'</time></td><td><a class="button" href="'.esc_url(self::url($section + array('lead'=>$row['id']))).'">Review →</a></td></tr>';
        }
        if (!$rows) { echo '<tr><td colspan="7" class="lp-empty"><h3>No leads found</h3><p>Try another date range or clear the filters. New form submissions will appear here automatically.</p></td></tr>'; }
        echo '</tbody></table></div><footer class="lp-pagination"><span>'.esc_html(number_format_i18n($total)).' matching leads · 25 per page</span><nav aria-label="Lead pages">';
        $pages = (int)ceil($total/25);
        for ($i=max(1,$page-2);$i<=min($pages,$page+2);$i++) { echo '<a class="button '.($i===$page?'button-primary':'').'" href="'.esc_url(self::url(array_merge($filters,array('paged'=>$i)))).'"'.($i===$page?' aria-current="page"':'').'>'.$i.'</a> '; }
        echo '</nav></footer></section>';
    }
    private static function dropoffs() {
        $filters=self::draft_filters();$page=max(1,absint(self::input('paged')));$result=TLIT_LP_Leads::query_drafts($filters,$page,25);
        if(is_wp_error($result)){echo '<div class="lp-panel"><h2>Form sessions could not be loaded</h2><p>Please refresh or check the database connection.</p></div>';return;}
        $counts=TLIT_LP_Leads::draft_counts();
        echo '<section class="lp-dropoff-stats" aria-label="Form completion summary">';
        foreach(TLIT_LP_Leads::draft_statuses() as $status=>$label){
            $notes=array('incomplete'=>'Left before OTP','otp_pending'=>'Code sent; awaiting verification','otp_failed'=>'Failed or expired verification','verified'=>'Completed and saved as a lead');
            echo '<a class="lp-dropoff-stat" href="'.esc_url(self::url(array('view'=>'dropoffs','lifecycle_status'=>$status))).'"><span>'.esc_html($label).'</span><strong>'.esc_html(number_format_i18n($counts[$status]??0)).'</strong><small>'.esc_html($notes[$status]).'</small></a>';
        }
        echo '</section>';
        echo '<section class="lp-panel lp-inbox"><div class="lp-panel-header"><div><h2>Saved form journeys <span class="lp-count">'.(int)$result['total'].'</span></h2><p>Open Manage lead to review a saved journey, add call notes and sync a qualifying review to TeleCRM. A name and valid mobile number are required; OTP status stays recorded.</p></div></div>';
        echo '<form method="get" class="lp-filters lp-dropoff-filters"><input type="hidden" name="page" value="tlit-landing-leads"><input type="hidden" name="view" value="dropoffs"><label class="lp-search">Search sessions<input type="search" name="search" placeholder="Name, phone, email or session" value="'.esc_attr($filters['search']??'').'"></label>';
        self::select('lifecycle_status','Classification',TLIT_LP_Leads::draft_statuses(),$filters['lifecycle_status']??'','All states');
        self::select('page_variant','Landing page',self::variants(),$filters['page_variant']??'','All versions');
        self::select('source','Form type',array_intersect_key(TLIT_LP_Leads::labels(),array_flip(array('general','popup','brochure'))),$filters['source']??'','All forms');
        echo '<label>From (IST)<input type="date" name="from" value="'.esc_attr($filters['from']??'').'"></label><label>To (IST)<input type="date" name="to" value="'.esc_attr($filters['to']??'').'"></label><div class="lp-filter-actions"><button class="button button-primary">Apply filters</button><a href="'.esc_url(self::url(array('view'=>'dropoffs'))).'">Reset</a></div></form>';
        echo '<div class="lp-table-scroll"><table class="lp-table lp-dropoff-table"><thead><tr><th>Visitor</th><th>Page &amp; form</th><th>Progress</th><th>Classification</th><th>Last activity (IST)</th><th><span class="screen-reader-text">Actions</span></th></tr></thead><tbody>';
        foreach($result['rows'] as $row){$data=json_decode($row->payload,true)?:array();$status=TLIT_LP_Leads::draft_status($row);$current=max(0,(int)$row->current_step);$total=max(1,(int)$row->total_steps);$percent=min(100,(int)round($current/$total*100));
            echo '<tr><td><a class="lp-name" href="'.esc_url(self::url(array('view'=>'dropoffs','draft'=>$row->id))).'">'.esc_html($row->name?:'Anonymous visitor').'</a><span>'.esc_html($row->phone?:'Phone not reached').'</span><span>'.esc_html($row->email?:'Email not reached').'</span></td><td><strong>'.esc_html(self::variants()[$row->page_variant]??'Page not recorded').'</strong><span>'.esc_html(TLIT_LP_Leads::labels()[$row->source]??$row->source).'</span><small>FD-'.(int)$row->id.'</small></td><td><div class="lp-progress"><span style="width:'.$percent.'%"></span></div><strong>Step '.$current.' of '.$total.'</strong><small>'.esc_html($row->last_field?ucwords(str_replace('_',' ',$row->last_field)):'Started').'</small></td><td>'.self::badge($status,TLIT_LP_Leads::draft_statuses()[$status]).($row->lead_id?'<small><a href="'.esc_url(self::url(array('lead'=>$row->lead_id))).'">Open LP-'.(int)$row->lead_id.'</a></small>':'').'</td><td><time>'.esc_html(self::date($row->updated_at)).'</time></td><td><a class="button" href="'.esc_url(self::url(array('view'=>'dropoffs','draft'=>$row->id))).'">Manage lead →</a></td></tr>';
        }
        if(!$result['rows'])echo '<tr><td colspan="6" class="lp-empty"><h3>No form sessions found</h3><p>Try another filter. Financials demo journeys appear after a name and valid email are entered.</p></td></tr>';
        echo '</tbody></table></div><footer class="lp-pagination"><span>'.esc_html(number_format_i18n($result['total'])).' matching sessions · 25 per page</span><nav aria-label="Form journey pages">';
        $pages=(int)ceil($result['total']/25);for($i=max(1,$page-2);$i<=min($pages,$page+2);$i++){echo '<a class="button '.($i===$page?'button-primary':'').'" href="'.esc_url(self::url(array_merge(array('view'=>'dropoffs'),$filters,array('paged'=>$i)))).'"'.($i===$page?' aria-current="page"':'').'>'.$i.'</a> ';}
        echo '</nav></footer></section>';
    }
    private static function dropoff_detail($id) {
        $row=TLIT_LP_Leads::get_draft($id);if(!$row){echo '<div class="lp-panel"><h2>Form session not found</h2></div>';return;}
        $data=json_decode($row->payload,true)?:array();$values=is_array($data['values']??null)?$data['values']:array();$tracking=is_array($data['tracking']??null)?$data['tracking']:array();$status=TLIT_LP_Leads::draft_status($row);
        echo '<p><a href="'.esc_url(self::url(array('view'=>'dropoffs'))).'">← Back to form drop-offs</a></p><div class="lp-detail-heading"><div><p class="lp-eyebrow">FORM JOURNEY / FD-'.(int)$id.'</p><h2>'.esc_html($row->name?:'Anonymous visitor').'</h2><p>Last activity '.esc_html(self::date($row->updated_at)).'</p></div>'.self::badge($status,TLIT_LP_Leads::draft_statuses()[$status]).'</div>';
        echo '<div class="lp-review-grid"><div><section class="lp-panel"><h3>Captured form data</h3>';
        $captured=array('Name'=>$row->name,'Mobile number'=>$row->phone,'Email'=>$row->email);
        foreach($values as $key=>$value){if(in_array($key,array('name','phone','email'),true)||!is_scalar($value)||$value==='')continue;$captured[ucwords(str_replace('_',' ',$key))]=(string)$value;}
        self::fields($captured);echo '</section><section class="lp-panel"><h3>Page and campaign attribution</h3>';
        $attribution=array('Submitted from'=>$row->submission_url);foreach($tracking as $key=>$value){if(is_scalar($value)&&$value!=='')$attribution[ucwords(str_replace('_',' ',$key))]=(string)$value;}self::fields($attribution);echo '</section><section class="lp-panel"><h3>Journey status</h3>';
        self::fields(array('Classification'=>TLIT_LP_Leads::draft_statuses()[$status],'Progress'=>'Step '.(int)$row->current_step.' of '.max(1,(int)$row->total_steps),'Last updated field'=>ucwords(str_replace('_',' ',$row->last_field)),'Form type'=>TLIT_LP_Leads::labels()[$row->source]??$row->source,'Page version'=>self::variants()[$row->page_variant]??'Not recorded','First activity'=>self::date($row->created_at),'Last activity'=>self::date($row->updated_at),'OTP requested'=>$row->otp_requested_at?self::date($row->otp_requested_at):'Not requested','OTP issue'=>$row->otp_error,'Managed lead'=>$row->lead_id?'LP-'.$row->lead_id:'Not created'));
        if($row->lead_id)echo '<p><a class="button lp-full" href="'.esc_url(self::url(array('lead'=>$row->lead_id))).'">Open managed lead →</a></p>';
        echo '<p class="lp-help">Saving a counsellor review does not verify an OTP or mark the visitor’s form complete. New and Junk Lead stay in Bridge.</p></section></div>';
        $lead=TLIT_LP_Leads::draft_review_lead($row);
        if(!$lead) { $lead=TLIT_LP_Leads::draft_review_candidate($row); }
        if(is_wp_error($lead)) {
            echo '<aside><section class="lp-panel"><h3>Manage lead</h3><p>'.esc_html($lead->get_error_message()).'</p><p class="lp-help">Captured form data and the journey remain saved here.</p></section></aside>';
        } else { self::review_sidebar($lead,$id); }
        echo '</div>';
    }
    private static function fields($values) {
        echo '<dl class="lp-fields">';
        foreach ($values as $label=>$value) { echo '<div><dt>'.esc_html($label).'</dt><dd>'.esc_html($value !== '' ? $value : 'Not provided').'</dd></div>'; }
        echo '</dl>';
    }
    public static function qualification_field($current_qualification) {
        // Use the same status keys and labels as storage, reporting and TeleCRM.
        $qualifications = TLIT_LP_Leads::statuses();
        echo '<label for="lp-lead-status">Lead qualification</label><select id="lp-lead-status" name="lead_status" aria-describedby="lp-status-help" required>';
        if (!isset($qualifications[$current_qualification])) {
            echo '<option value="" disabled selected>Choose qualification</option>';
        }
        foreach ($qualifications as $key=>$label) {
            echo '<option value="'.esc_attr($key).'" '.selected($current_qualification,$key,false).'>'.esc_html($label).'</option>';
        }
        echo '</select><p id="lp-status-help" class="lp-help">'.count($qualifications).' lead statuses available. New and Junk Lead stay in WordPress. Saving another status sends or updates this lead in TeleCRM.</p>';
    }
    public static function call_notes_field($note,$saved_status) {
        $can_sync=isset(TLIT_LP_Leads::crm_statuses()[$saved_status]);
        echo '<label for="lp-call-notes">Call notes</label><textarea id="lp-call-notes" name="note" rows="6" maxlength="5000" aria-describedby="lp-notes-help" placeholder="What did you discuss? What should happen next?">'.esc_textarea($note).'</textarea>';
        echo '<p id="lp-notes-help" class="lp-help">'.($can_sync?'Save the selected qualification and call notes together. Call notes appear first in TeleCRM Remarks.':'Save the selected qualification and call notes together. New and Junk Lead stay in WordPress.').'</p>';
        echo '<div class="lp-review-actions"><button type="submit" class="button button-primary lp-full">'.($can_sync?'Save review &amp; sync lead':'Save review').'</button></div>';
    }
    private static function detail($id, $lead = null, $section = array()) {
        $lead = $lead ?? TLIT_LP_Leads::get($id);
        $self_paced = !empty($section);
        if (!$lead || is_wp_error($lead)) { echo '<div class="lp-panel"><h2>Lead not found</h2></div>'; return; }
        $lead = (array)$lead; $data = TLIT_LP_Leads::read_payload($lead);
        echo '<p><a href="'.esc_url(self::url($section)).'">← Back to '.($self_paced?'self-paced leads':'leads').'</a></p><div class="lp-detail-heading"><div><p class="lp-eyebrow">'.($self_paced?'SELF-PACED LEAD':'LANDING PAGE LEAD').' / LP-'.(int)$id.'</p><h2>'.esc_html($lead['name']).'</h2><p>Received '.esc_html(self::date($lead['created_at'])).'</p></div><a class="button" href="'.esc_url(self::export_url($section + array('lead'=>$id))).'">Download lead CSV ↓</a></div><div class="lp-review-grid"><div><section class="lp-panel"><h3>Contact details</h3><div class="lp-contact"><a href="tel:'.esc_attr($lead['phone']).'">'.esc_html($lead['phone']).' ↗</a>';
        if ($lead['email'] !== '') { echo '<a href="mailto:'.esc_attr($lead['email']).'">'.esc_html($lead['email']).'</a>'; }
        echo '</div>';
        $conversation_id = absint($data['details']['conversation_id']??0);
        if ($conversation_id && in_array($lead['source'],array('chatbot','chatbot_brochure'),true)) {
            echo '<p><a href="'.esc_url(add_query_arg(array('page'=>'tlit-chat-bridge','conversation'=>$conversation_id),admin_url('admin.php'))).'">Open chatbot conversation →</a></p>';
        }
        self::fields(array('Page version'=>self::variants()[$lead['page_variant']??'']??'Not recorded','Form type'=>TLIT_LP_Leads::labels()[$lead['source']]??$lead['source'],'Brochure'=>!empty($data['brochure_downloaded'])?'Download recorded':(in_array($lead['source'],array('brochure','chatbot_brochure'),true)?'Requested':'Not requested'),'Mobile verification'=>!empty($lead['otp_verified'])?'OTP verified':'Not verified','Learning goal'=>$data['goal']??'','Current profile'=>(($data['status']??'') ?: ($data['details']['student_status']??'')),'Joining timeline'=>(($data['timeline']??'') ?: ($data['details']['start_timeline']??'')),'Question or interest'=>(($data['question']??'') ?: ($data['details']['main_question']??'')),'Preferred time to call'=>$data['details']['preferred_call_time']??'','Marketing consent'=>!empty($data['marketingConsent'])?'Given':'Not given'));
        if(($lead['page_variant']??'')==='oracle_financials') self::fields(tlit_financials_bant_fields($data['details']??array()));
        if(($lead['page_variant']??'')==='oracle_scm') self::fields(TLIT_LP_Leads::scm_fields($data['details']??array()));
        self::fields(TLIT_Attribution::answers($data['details']??array()));
        echo '</section>';
        if ($self_paced) { self::sale_journey($lead); }
        echo '<section class="lp-panel"><h3>'.($self_paced?'Lead source and campaign':'Page and campaign attribution').'</h3>';
        $values = $self_paced ? ['Acquisition source'=>self::sale_source($data['tracking']??[])] : [];
        $values['Submitted from'] = $lead['submission_url']??'';
        $values=array_merge($values,TLIT_Attribution::display($data['tracking']??array()));
        self::fields($values); echo '</section></div>';
        self::review_sidebar((object)$lead);
        echo '</div>';
    }
    public static function sale_source($tracking) {
        $tracking = TLIT_Attribution::normalize($tracking);
        if ($tracking['gclid'] || $tracking['gbraid'] || $tracking['wbraid']) { return 'Google Ads'; }
        $source = trim($tracking['utm_source']);
        $medium = trim($tracking['utm_medium']);
        if ($source !== '' && strtolower($source) !== 'direct') {
            return $medium !== '' ? "$source / $medium" : $source;
        }
        if ($tracking['fbclid']) { return 'Meta link (Facebook click ID)'; }
        $host = wp_parse_url($tracking['referrer'], PHP_URL_HOST);
        if ($host && strtolower($host) !== strtolower((string)wp_parse_url(home_url(), PHP_URL_HOST))) {
            return 'Referral from '.$host;
        }
        if ($tracking['fbc']) { return 'Earlier Meta ad click'; }
        return 'Direct or untracked';
    }
    public static function sale_journey_steps(array $lead) {
        $events = json_decode($lead['sale_journey'] ?? '[]', true) ?: [];
        if (!$events) { $events = [['event'=>'details_saved','value'=>'','at'=>0]]; }
        $fields = ['name'=>'Name','phone'=>'Mobile number','dial'=>'Country code','email'=>'Email','course'=>'Course','consent'=>'Contact permission'];
        $labels = [
            'form_started'=>'Opened the form', 'details_saved'=>'Step 1 submitted and lead saved',
            'plans_viewed'=>'Viewed plans and pricing', 'decide_later'=>'Asked for details instead of paying',
            'details_reopened'=>'Returned to the contact form', 'enquiry_confirmed'=>'Saw the enquiry confirmation',
            'dialog_closed'=>'Closed the form popup',
        ];
        $steps = [];
        foreach ($events as $entry) {
            $event = $entry['event'] ?? '';
            $value = $entry['value'] ?? '';
            $at = $entry['at'] ?? 0;
            $label = match ($event) {
                'cta'=>'Clicked a button in '.ucwords(str_replace(['_','-'],' ',$value)),
                'field'=>'Filled in '.($fields[$value]??'a form field'),
                'plan_selected'=>'Selected the '.ucfirst($value).' plan',
                'checkout_clicked'=>'Continued to payment with the '.ucfirst($value).' plan',
                default=>$labels[$event]??'',
            };
            if ($label === '') { continue; }
            $place = match (true) {
                $event === 'form_started' || $event === 'details_saved' =>
                    $lead['source'] === 'popup' ? 'Year-End Sale popup' : 'Year-End Sale page',
                $event === 'checkout_clicked'=>'External checkout',
                default=>'',
            };
            $date = $event === 'details_saved' ? $lead['created_at'] : ($at ? gmdate('Y-m-d H:i:s', $at) : '');
            $steps[] = ['label'=>$label, 'detail'=>implode(' · ',array_filter([$place,$date !== '' ? self::date($date).' IST' : '']))];
        }
        return $steps;
    }
    private static function sale_journey(array $lead) {
        $steps = self::sale_journey_steps($lead);
        $recorded = !empty(json_decode($lead['sale_journey'] ?? '[]', true));
        echo '<section class="lp-panel"><h3>Visitor journey</h3>';
        echo '<p class="lp-help">'.($recorded
            ? 'The last entry is the latest action recorded on the sale page.'
            : 'Only the saved submission is available for this lead.').'</p>';
        echo '<ol class="lp-sale-journey">';
        foreach ($steps as $index=>$step) {
            $latest = $index === array_key_last($steps);
            echo '<li'.($latest?' aria-current="step"':'').'><strong>'.esc_html($step['label']).'</strong>';
            if ($latest && $recorded) { echo ' <span class="lp-journey-current">Last recorded</span>'; }
            if ($step['detail'] !== '') { echo '<small>'.esc_html($step['detail']).'</small>'; }
            echo '</li>';
        }
        echo '</ol></section>';
    }
    private static function sale_panel($row,$sync) {
        $id=(int)$row->id;$paid=$row->lead_status==='enrolled';$synced=$sync['state']==='synced';
        $push_on=class_exists('TLIT_Sale_Leads')&&TLIT_Sale_Leads::telecrm_on();
        echo '<section class="lp-panel lp-review"><h3>Year-End Sale</h3><p>Status: '.self::badge($paid?'enrolled':'new',$paid?'Paid':'New — step 1 completed').'</p>';
        if($synced) { echo '<p class="lp-help">Pushed to TeleCRM as Enrolled.</p>'; }
        elseif(!$paid) { echo '<p class="lp-help">When the learner has paid, mark the lead as paid. Then you can push it to TeleCRM.</p>'; self::form('sale_paid',$id);echo '<button class="button button-primary lp-full" onclick="return confirm(\'Mark this lead as paid?\')">Mark as paid</button></form>'; }
        else {
            echo '<p class="lp-help">'.esc_html($push_on?'Ready to push to TeleCRM. Nothing is sent until you press the button.':'Pushing is switched off. Turn it on in Integrations → Year-End Sale leads.').'</p>';
            self::form('sale_push',$id);echo '<button class="button button-primary lp-full"'.($push_on?'':' disabled').'>'.($row->crm_status==='failed'||$sync['state']==='uncertain'?'Retry push to TeleCRM':'Push to TeleCRM').'</button></form>';
            if($row->crm_status==='pending') { self::form('sale_unpaid',$id);echo '<button class="button lp-full" onclick="return confirm(\'Mark this lead as not paid?\')">Mark as not paid</button></form>'; }
        }
        if(!$synced&&$row->crm_message) { echo '<p class="lp-help">'.esc_html($row->crm_message).'</p>'; }
        echo '</section>';
        echo '<section class="lp-panel"><h3>Delete test lead</h3><p class="lp-help">Permanently removes this lead and its journey from Conversion Bridge. Any existing TeleCRM record or Teams message stays in that service.</p>';
        self::form('sale_delete', $id);
        echo '<label class="lp-check"><input type="checkbox" name="confirm_delete" value="1" required> I want to permanently delete this lead.</label>';
        echo '<button type="submit" class="button lp-sale-delete">Delete lead</button></form></section>';
    }
    private static function review_sidebar($row,$draft_id=0) {
        $sync=TLIT_LP_Leads::review_result($row);
        $lead=(array)$row;$id=(int)$row->id;
        $sale_lead=!$draft_id&&TLIT_CB_Self_Paced::matches($row);
        echo '<aside>';
        if($sale_lead) { self::sale_panel($row,$sync); }
        echo '<section class="lp-panel lp-review"><h3>Manage lead</h3><p>Call the learner, then choose their lead status.</p>';
        self::form($draft_id?'draft_review':'status',$draft_id?:$id);
        self::qualification_field($lead['lead_status']??'new');
        self::call_notes_field($lead['advisor_note'],$lead['lead_status']??'new');
        echo '</form><details class="lp-help lp-advanced lp-guide" aria-label="Lead qualification guide"><summary>How to qualify a lead <span class="lp-read-more">— Read more</span><span class="lp-read-less">— Read less</span></summary><div class="lp-guide-content"><p><strong>below 50 % Potential:</strong> Interested, but not ready yet. Share useful course details and follow up later.</p><p><strong>50 % Potential:</strong> Exploring the course and asking questions. Understand their needs and offer a demo.</p><p><strong>60-80 Potential:</strong> Strong interest and planning to join soon. Confirm the batch, fees and next step.</p><p><strong>Potential Lead 100:</strong> A good course fit with clear intent to enrol. Confirm their requirements, budget and joining timeline.</p><p><strong>Junk Lead:</strong> Spam, invalid contact details or an irrelevant enquiry. No further sales follow-up needed.</p><p>Use the demo, next batch, contact outcome, course or requirement, trainer, Enrolled or Lost statuses when they match the review. Update the status as circumstances change. A missed call alone does not make a lead Junk Lead.</p></div></details></section><section class="lp-panel lp-sync-panel"><h3>TeleCRM sync</h3>'.self::badge($sync['badge_status'],$sync['crm_label']).'<p data-lp-sync-message>'.esc_html($sync['message']).'</p>';
        echo '<p class="lp-help" data-lp-sync-updated'.($sync['updated_label']===''?' hidden':'').'>Last update: '.esc_html($sync['updated_label']).'</p>';
        echo '<p class="lp-help" data-lp-sync-refresh'.(in_array($sync['state'],array('uncertain','sending'),true)?'':' hidden').'><a href="'.esc_url(self::url($draft_id?array('view'=>'dropoffs','draft'=>$draft_id):array('lead'=>$id))).'">Refresh delivery status</a></p>';
        $target_status = TLIT_LP_Leads::crm_statuses()[$lead['lead_status']]??'';
        echo '<p class="lp-help" data-lp-target-status'.($target_status===''?' hidden':'').'>TeleCRM status for this qualification: <strong>'.esc_html($target_status).'</strong>.</p>';
        if (in_array($lead['crm_status'],array('sending','uncertain'),true)) {
            self::form('resolve',$id);
            echo '<p class="lp-help">Check the latest attempted qualification and notes in TeleCRM before resolving this sync. An older copy of the lead does not confirm the latest update.</p><label class="lp-check"><input type="checkbox" name="confirmed" value="1" required> I checked the latest update in TeleCRM.</label>';
            self::select('resolution','Result',array('received'=>'Latest update is present in TeleCRM','not_received'=>'Latest update was not applied'),'received');
            echo '<button class="button lp-full">Save delivery result</button></form>';
        }
        echo '<details class="lp-help lp-advanced lp-guide"><summary>About CRM sync <span class="lp-read-more">— Read more</span><span class="lp-read-less">— Read less</span></summary><div class="lp-guide-content"><p>Uses the existing landing-page connection. Marking an already synced lead New or Junk stops further updates; it does not delete its existing TeleCRM record. Payment amounts and enrolment dates remain manual.</p></div></details></section></aside>';
        require __DIR__.'/sync-feedback.php';
    }
}
