<?php
/** Requires the isolated, HTTP-blocked WordPress fixture. */
if (PHP_SAPI !== 'cli' || empty($argv[1])) { exit(1); }
require $argv[1];
if (!defined('WP_HTTP_BLOCK_EXTERNAL') || !WP_HTTP_BLOCK_EXTERNAL ||
    !in_array(wp_parse_url(home_url(), PHP_URL_HOST), ['localhost','127.0.0.1'], true)) { exit(1); }
require_once dirname(__DIR__).'/includes/workspace-view.php';
set_exception_handler(static function ($error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
});
function workspace_check($ok, $label) {
    if (!$ok) { throw new RuntimeException("FAIL $label"); }
    echo "PASS $label\n";
}

global $wpdb;
$wpdb->query('START TRANSACTION');
try {
    wp_set_current_user(1);
    workspace_check(current_user_can('manage_options'), 'Test admin can manage link settings');
    workspace_check(TLIT_CB_Workspace_Access::new_grant(), 'Admin can create a shared grant');
    ob_start(); TLIT_CB_Workspace_Access::settings_view(); $settings = ob_get_clean();
    preg_match('/id="tlit-workspace-link"[^>]+value="([^"]+)"/', $settings, $match);
    $url = html_entity_decode($match[1] ?? '');
    $token = wp_parse_url($url, PHP_URL_FRAGMENT);
    workspace_check(is_string($token) && strlen($token) === 64 && !str_contains((string)wp_parse_url($url, PHP_URL_QUERY), $token), 'Shared link keeps its token outside the request URL');

    wp_set_current_user(0);
    ob_start(); TLIT_CB_Workspace_Access::settings_view(); $guest_settings = ob_get_clean();
    workspace_check($guest_settings === '', 'Guest cannot see shared-link settings');
    workspace_check(!TLIT_CB_Workspace_Access::exchange(str_repeat('f',64)), 'Invalid invite is denied');
    workspace_check(!TLIT_CB_Workspace_Access::authorized($token), 'Invite is not a workspace session cookie');
    $session_a = TLIT_CB_Workspace_Access::exchange($token);
    $session_b = TLIT_CB_Workspace_Access::exchange($token);
    workspace_check($session_a && $session_b && $session_a['token'] !== $session_b['token'], 'One invite gives separate browser sessions');
    $_COOKIE[TLIT_CB_Workspace_Access::COOKIE] = $session_a['token'];
    workspace_check(TLIT_CB_Workspace_Access::authorized($session_a['token']) && !current_user_can('manage_options'), 'Workspace session does not grant WordPress admin capabilities');

    $table = TLIT_LP_Leads::table();
    $now = gmdate('Y-m-d H:i:s');
    $fields = [
        'fingerprint'=>str_repeat('a',64),'created_at'=>$now,'updated_at'=>$now,
        'name'=>'=Workspace CSV test','email'=>'workspace-test@example.invalid','phone'=>'+447700900123',
        'page_variant'=>'oracle_scm','source'=>'general','advisor_note'=>'Offline note','lead_status'=>'new',
        'payload'=>wp_json_encode(['goal'=>'Learn SCM','tracking'=>['utm_source'=>'google','gclid'=>'synthetic-click']]),
    ];
    $wpdb->insert($table, $fields + ['request_id'=>wp_generate_uuid4(),'submission_url'=>home_url('/oracle-fusion-scm-course-it/')]);
    $regular = (int)$wpdb->insert_id;
    $journey = [['event'=>'details_saved','value'=>'','at'=>time()],['event'=>'checkout_clicked','value'=>'premium','at'=>time()]];
    $wpdb->insert($table, $fields + ['request_id'=>wp_generate_uuid4(),'submission_url'=>home_url('/oracle-fusion-courses-year-end-sale/'),'sale_journey'=>wp_json_encode($journey)]);
    $sale = (int)$wpdb->insert_id;
    workspace_check($sale > $regular && $regular > 0, 'Fixtures are local synthetic records');
    workspace_check(TLIT_CB_Workspace_Data::record('leads', $regular) && !TLIT_CB_Workspace_Data::record('leads', $sale) &&
        TLIT_CB_Workspace_Data::record('self-paced', $sale) && !TLIT_CB_Workspace_Data::record('self-paced', $regular), 'Lead links respect the Self-Paced Leads section');

    $_GET = ['view'=>'self-paced','lead'=>(string)$sale];
    $_COOKIE['tlit_bridge_theme'] = 'dark';
    ob_start(); TLIT_CB_Workspace_View::show(); $html = ob_get_clean();
    unset($_COOKIE['tlit_bridge_theme']);
    workspace_check(str_contains($html,'workspace tlit-cb is-light') && str_contains($html,'workspace.css?v=4') &&
        !str_contains($html,'assets/admin.js'), 'Shared workspace stays light independent of the admin theme preference');
    workspace_check(str_contains($html,'Google Ads') && str_contains($html,'Continued to payment with the Premium plan') &&
        str_contains($html,'Download lead CSV') && !str_contains($html,$token), 'Sale lead details show source and journey without emitting the invite');
    workspace_check(!str_contains($html,'Integrations') && !str_contains($html,'Delete lead') &&
        !str_contains($html,'Push to TeleCRM') && !str_contains($html,'admin-post.php'), 'Team workspace exposes no admin links or mutation forms');
    workspace_check(str_contains($html,'data-workspace-live') && str_contains($html,'assets/workspace-live.js'),
        'The visitor journey subscribes to refresh in the read-only workspace');
    $_GET = ['view'=>'self-paced','search'=>'workspace-test@example.invalid'];
    ob_start(); TLIT_CB_Workspace_View::show(); $inbox = ob_get_clean();
    workspace_check(strpos($inbox,'id="bridge-search"') < strpos($inbox,'data-workspace-live') &&
        str_contains($inbox,'Continued to payment with the Premium plan'), 'The inbox shows the latest journey milestone and leaves search outside refreshable content');
    $_GET = ['view'=>'integrations'];
    ob_start(); TLIT_CB_Workspace_View::show(); $unavailable = ob_get_clean();
    workspace_check(str_contains($unavailable,'unavailable') && !str_contains($unavailable,'Webhook'), 'Integration URLs are unavailable in the workspace');

    $_GET = ['view'=>'self-paced','search'=>'workspace-test@example.invalid','download'=>'csv'];
    ob_start(); TLIT_CB_Workspace_View::show(); $csv = ob_get_clean();
    $lines = preg_split('/\R/', trim($csv));
    workspace_check(count($lines) === 2 && str_contains($csv,'LP-'.$sale.',') &&
        !str_contains($csv,'LP-'.$regular.',') && str_contains($csv,"'=Workspace CSV test") &&
        str_contains($csv,'Continued to payment with the Premium plan'), 'Filtered CSV includes the journey and protects spreadsheet cells');

    $filtered_ids = [];
    $fixtures = [
        'Before day'=>['2026-12-18 18:29:59', ['gclid'=>'test-click']],
        'Start of day'=>['2026-12-18 18:30:00', ['gclid'=>'test-click']],
        'End of day'=>['2026-12-19 18:29:59', ['utm_source'=>'google','utm_medium'=>'cpc']],
        'After day'=>['2026-12-19 18:30:00', ['gclid'=>'test-click']],
        'Meta same day'=>['2026-12-19 04:00:00', ['utm_source'=>'instagram']],
    ];
    foreach ($fixtures as $name=>[$utc,$attribution]) {
        $created = $wpdb->insert($table, array_replace($fields, [
            'request_id'=>wp_generate_uuid4(), 'name'=>$name, 'email'=>'workspace-traffic-filter@example.invalid',
            'created_at'=>$utc, 'updated_at'=>$utc, 'submission_url'=>home_url('/oracle-fusion-scm-course-it/'),
            'payload'=>wp_json_encode(['tracking'=>$attribution]),
        ]));
        workspace_check($created===1, 'Seeded channel and IST boundary fixture');
        $filtered_ids[$name] = (int)$wpdb->insert_id;
    }
    $filters = ['search'=>'workspace-traffic-filter@example.invalid','from'=>'2026-12-19','to'=>'2026-12-19','traffic'=>'google_ads'];
    $list = TLIT_CB_Workspace_Data::inbox('leads', $filters, 1);
    workspace_check($list['total'] === 2 && array_map('intval', array_column($list['rows'],'id')) === [$filtered_ids['End of day'],$filtered_ids['Start of day']],
        'Inbox filters use Google acquisition evidence and include the full IST day');
    $_GET = ['view'=>'leads']+$filters;
    ob_start(); TLIT_CB_Workspace_View::show(); $filtered = html_entity_decode(ob_get_clean());
    workspace_check(str_contains($filtered,'assets/admin.css') && str_contains($filtered,'Download filtered CSV') &&
        str_contains($filtered,'from=2026-12-19&to=2026-12-19&traffic=google_ads&download=csv'),
        'Bridge theme and CSV action keep the displayed filter selection');
    $_GET = ['view'=>'leads','download'=>'csv']+$filters;
    ob_start(); TLIT_CB_Workspace_View::show(); $date_csv = ob_get_clean();
    workspace_check(count(preg_split('/\R/',trim($date_csv))) === 3 && str_contains($date_csv,'Start of day') &&
        str_contains($date_csv,'End of day') && !str_contains($date_csv,'Meta same day') &&
        !str_contains($date_csv,'Before day') && !str_contains($date_csv,'After day'),
        'Date and channel CSV matches the inbox, including both date boundaries');
    $exact = $filters;
    unset($exact['traffic']);
    $exact['acquisition_source'] = 'google / cpc';
    $options = TLIT_CB_Workspace_Data::source_options('leads', $exact);
    $list = TLIT_CB_Workspace_Data::inbox('leads', $exact, 1);
    workspace_check(in_array('Google Ads',$options,true) && in_array('google / cpc',$options,true) &&
        in_array('instagram',$options,true) && !in_array('Meta / Facebook / Instagram',$options,true) &&
        $list['total'] === 1 && (int)$list['rows'][0]->id === $filtered_ids['End of day'] &&
        TLIT_CB_Workspace_Data::project('leads', $list['rows'][0])['source'] === 'google / cpc',
        'Source choices are the actual labels in the date range, and an exact source narrows the inbox');
    $_GET = ['view'=>'leads']+$exact;
    ob_start(); TLIT_CB_Workspace_View::show(); $exact_html = html_entity_decode(ob_get_clean());
    preg_match('~href="([^"]+)"[^>]*>Download filtered CSV</a>~', $exact_html, $csv_link);
    parse_str(wp_parse_url($csv_link[1] ?? '', PHP_URL_QUERY) ?: '', $csv_args);
    workspace_check(str_contains($exact_html,'value="google / cpc" selected') &&
        ($csv_args['acquisition_source'] ?? '') === $exact['acquisition_source'],
        'The selected recorded source remains visible and reaches the CSV link');
    $special = 'partner & affiliate / email';
    $encoded_url = TLIT_CB_Workspace_Access::url(['acquisition_source'=>$special,'download'=>'csv']);
    parse_str(wp_parse_url($encoded_url, PHP_URL_QUERY) ?: '', $encoded_args);
    workspace_check(($encoded_args['acquisition_source'] ?? '') === $special && ($encoded_args['download'] ?? '') === 'csv',
        'Ampersands and slashes survive in source-filter export links');
    $_GET = ['view'=>'leads','download'=>'csv']+$exact;
    ob_start(); TLIT_CB_Workspace_View::show(); $exact_csv = ob_get_clean();
    workspace_check(count(preg_split('/\R/',trim($exact_csv))) === 2 && str_contains($exact_csv,'End of day') &&
        str_contains($exact_csv,'google / cpc') && !str_contains($exact_csv,'Start of day') &&
        !str_contains($exact_csv,'Meta same day'), 'Exact source CSV contains the same single lead as the inbox');
    $_GET['from'] = '2026-12-20';
    ob_start(); TLIT_CB_Workspace_View::show(); $invalid = ob_get_clean();
    workspace_check(str_contains($invalid,'start date must be on or before') && !str_contains($invalid,'Start of day'),
        'Reversed dates cannot produce an unfiltered CSV');

    $draft = TLIT_LP_Leads::save_draft([
        'request_id'=>wp_generate_uuid4(), 'intent'=>'general', 'page_variant'=>'oracle_scm',
        'submission_url'=>home_url('/oracle-fusion-scm-course-it/'), 'current_step'=>2, 'total_steps'=>7,
        'last_field'=>'phone', 'values'=>['name'=>'Workspace drop-off fixture','phone'=>'+447700900123'],
    ]);
    workspace_check(!is_wp_error($draft), 'Saved an isolated form-progress fixture');
    $_GET = ['view'=>'dropoffs','lead'=>(string)$draft['draft_id']];
    ob_start(); TLIT_CB_Workspace_View::show(); $progress = ob_get_clean();
    workspace_check(str_contains($progress,'Step 2 of 7') && str_contains($progress,'Last updated field: Phone') &&
        !str_contains($progress,'Manage lead'), 'Drop-offs expose recorded progress without review actions');

    $wpdb->insert($wpdb->prefix.'tlit_cb_conversations', [
        'session_hash'=>bin2hex(random_bytes(32)), 'created_at'=>$now, 'updated_at'=>$now, 'name'=>'Workspace chat fixture',
        'goal'=>'Learn more', 'goal_analysis_json'=>'{}', 'tracking_json'=>'{}', 'qualification_note'=>'',
    ]);
    $chat = (int)$wpdb->insert_id;
    workspace_check($chat > 0 && $wpdb->insert($wpdb->prefix.'tlit_cb_messages', [
        'conversation_id'=>$chat,'event_key'=>bin2hex(random_bytes(32)), 'created_at'=>$now,
        'role'=>'visitor','content'=>'Synthetic conversation transcript',
    ]) === 1, 'Saved an isolated chatbot fixture');
    $_GET = ['view'=>'conversations','search'=>'Workspace chat fixture','download'=>'csv'];
    ob_start(); TLIT_CB_Workspace_View::show(); $chat_csv = ob_get_clean();
    workspace_check(str_contains($chat_csv,'CB-'.$chat.',') && str_contains($chat_csv,'Synthetic conversation transcript'),
        'Conversation CSV includes the recorded transcript');
    $today = wp_date('Y-m-d', time(), new DateTimeZone('Asia/Kolkata'));
    $other_views = ['dropoffs'=>'Workspace drop-off fixture', 'conversations'=>'Workspace chat fixture'];
    foreach ($other_views as $section=>$search) {
        $query = TLIT_CB_Workspace_Data::inbox($section, ['search'=>$search,'from'=>$today,'to'=>$today,'traffic'=>'direct_unknown'], 1);
        workspace_check($query['total']===1, 'Date and acquisition channel filters also work for '.$section);
    }

    workspace_check(TLIT_CB_Workspace_Access::new_grant() &&
        !TLIT_CB_Workspace_Access::authorized($session_a['token']) &&
        !TLIT_CB_Workspace_Access::authorized($session_b['token']) &&
        !TLIT_CB_Workspace_Access::exchange($token), 'Replacing the link invalidates both team sessions');
    $grant = get_option(TLIT_CB_Workspace_Access::OPTION);
    $fresh = hash_hmac('sha256', 'bridge-workspace-link|'.$grant['generation'], wp_salt('auth'));
    $fresh_session = TLIT_CB_Workspace_Access::exchange($fresh);
    $grant['expires'] = time()-1;
    update_option(TLIT_CB_Workspace_Access::OPTION, $grant, false);
    workspace_check($fresh_session && !TLIT_CB_Workspace_Access::authorized($fresh_session['token']) &&
        !TLIT_CB_Workspace_Access::exchange($fresh), 'Expiry blocks old links and open sessions');
} finally {
    unset($_COOKIE[TLIT_CB_Workspace_Access::COOKIE]);
    $wpdb->query('ROLLBACK');
    wp_cache_flush();
}
