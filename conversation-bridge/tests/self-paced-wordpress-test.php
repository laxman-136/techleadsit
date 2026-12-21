<?php
/** Run only against disposable local WordPress with provider requests blocked. */
if (PHP_SAPI !== 'cli') { exit; }
require $argv[1];
set_exception_handler(static function ($error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
});
if (!defined('WP_HTTP_BLOCK_EXTERNAL') || !WP_HTTP_BLOCK_EXTERNAL ||
    !in_array(wp_parse_url(home_url(), PHP_URL_HOST), ['localhost','127.0.0.1'], true)) {
    throw new RuntimeException('Requires isolated WordPress with external HTTP blocked.');
}
function sp_check($ok, $label) {
    if (!$ok) { throw new RuntimeException("FAIL $label"); }
    echo "PASS $label\n";
}

wp_set_current_user(1);
$calls = 0;
add_filter('pre_http_request', static function () use (&$calls) {
    ++$calls;
    return new WP_Error('blocked', 'No external HTTP.');
}, PHP_INT_MAX);
remove_action('shutdown', ['TLIT_CB_WhatsApp_Registration','wake']);
TLIT_CB_WhatsApp_Registration::install();
global $wpdb;
$teams = TLIT_Teams_Notifications::table();
$whatsapp = TLIT_CB_WhatsApp_Registration::table();
$leads = TLIT_LP_Leads::table();
$run = 'sp-'.bin2hex(random_bytes(5));
$section = ['page'=>'tlit-self-paced-leads','utm_campaign'=>$run];
$wpdb->query('START TRANSACTION');
try {
    update_option('techleadsit_course_settings_offer', ['sms_verification_enabled'=>0]);
    update_option(TLIT_Teams_Notifications::OPTION, ['enabled'=>0]);
    sp_check(true === TLIT_Teams_Notifications::save_settings([
        'enabled'=>1, 'forms'=>1,
        'webhook_url'=>'https://prod-01.westus.logic.azure.com/workflows/qaOnlyWorkflow/triggers/manual/paths/invoke?api-version=2016-10-01&sig=synthetic-only',
    ]), 'Local Teams queue enabled');
    sp_check(true === TLIT_CB_WhatsApp_Registration::save_settings([
        'enabled'=>1, 'approved'=>1, 'template'=>'registration_completion',
        'api_host'=>'https://live-mt-server.wati.io/123456', 'api_token'=>'synthetic-wordpress-only',
    ]), 'Local WhatsApp queue enabled');

    $ids = [];
    $journey_tokens = [];
    foreach (['inline'=>'SCM','popup'=>'HCM'] as $source=>$course) {
        $request = new WP_REST_Request('POST', '/tlit-leads/v1/scm-sale-registration');
        $request->set_header('Content-Type','application/json');
        $request->set_body(wp_json_encode([
            'pageSlug'=>'oracle-fusion-courses-year-end-sale', 'intent'=>'sale', 'source'=>$source,
            'name'=>'Sample '.$source, 'phone'=>'+919123456789', 'country'=>'IN', 'email'=>$run.'@example.invalid',
            'consent'=>true, 'course'=>$course, 'registrationId'=>wp_generate_uuid4(), 'recordJourney'=>true,
            'tracking'=>['utm_campaign'=>$run,'gclid'=>'mock-google-click','landing_page'=>home_url('/other/') ],
        ]));
        $result = TLIT_LP_Leads::scm_sale_registration($request);
        sp_check(!is_wp_error($result) && $result === TLIT_LP_Leads::scm_sale_registration($request), "$source retry retains the same receipt");
        $id = (int)substr($result['receipt'],3);
        $ids[] = $id;
        $journey_tokens[$id] = $result['journeyToken'] ?? '';
        $row = TLIT_LP_Leads::get($id);
        sp_check(!$row->otp_verified && TLIT_CB_Self_Paced::matches($row) &&
            TLIT_LP_Leads::read_payload($row)['details']['course_of_interest'] === $course, "$source saves the course without OTP");
        TLIT_CB_WhatsApp_Registration::replay($id);
    }
    $wpdb->update($leads, ['submission_url'=>home_url('/oracle-fusion-courses-year-end-sale/'),'otp_verified'=>1], ['id'=>$ids[1]]);
    do_action('tlit_lp_lead_created', $ids[1]);
    $regular = TLIT_LP_Leads::ingest([
        'request_id'=>wp_generate_uuid4(), 'name'=>'Regular sample', 'phone'=>'+447700900123',
        'email'=>$run.'@example.invalid', 'page_variant'=>'oracle_scm', 'intent'=>'general',
        'submission_url'=>home_url('/oracle-fusion-scm-course-it/'),
        'tracking'=>['utm_campaign'=>$run, 'landing_page'=>home_url('/oracle-fusion-courses-year-end-sale/')],
    ]);
    $other = $regular['lead_id'];
    $job = (int)$wpdb->get_var("SELECT id FROM $teams WHERE identity_key='LP-$other'");
    sp_check($job && $wpdb->get_var("SELECT state FROM $whatsapp WHERE lead_id=$other")==='pending', 'Same course on another page still queues both integrations');
    TLIT_Teams_Notifications::repair_queue();
    $list = implode(',', $ids);
    sp_check(!$wpdb->last_error && !$wpdb->get_var("SELECT COUNT(*) FROM $teams WHERE entity_type='form' AND entity_id IN ($list)") &&
        !$wpdb->get_var("SELECT COUNT(*) FROM $whatsapp WHERE lead_id IN ($list)"), 'No self-paced jobs on capture, replay or repair');
    $all = TLIT_LP_Leads::query($section);
    $standard = TLIT_LP_Leads::query(['utm_campaign'=>$run]);
    sp_check($all['total']===2 && $standard['total']===1 && (int)$standard['rows'][0]->id===$other, 'Separate inboxes preserve campaign attribution');
    sp_check(TLIT_LP_Leads::query($section+['page_variant'=>'oracle_scm'])['total']===1 &&
        (int)TLIT_LP_Leads::query($section,2,1)['rows'][0]->id===$ids[0], 'Course filter and pagination stay scoped');
    $_GET = $section;
    ob_start(); TLIT_LP_Admin::render(); $html = html_entity_decode(ob_get_clean());
    sp_check(str_contains($html, 'Sample inline') && str_contains($html, 'Sample popup') && !str_contains($html, 'Regular sample') &&
        str_contains($html, 'page=tlit-self-paced-leads&lead=') && str_contains($html,'name="page" value="tlit-self-paced-leads"'), 'Self-paced inbox and review links');
    sp_check((int)$wpdb->get_var("SELECT COUNT(*) FROM $leads".TLIT_LP_Leads::filters())===2 &&
        preg_match('~href="[^"]*page=tlit-self-paced-leads[^"]*action=tlit_lp_export~',$html), 'Filtered CSV includes only self-paced records');
    $_GET = ['page'=>'tlit-landing-leads', 'lead'=>(string)$ids[0]];
    ob_start(); TLIT_LP_Admin::render(); $html = ob_get_clean();
    sp_check(str_contains($html,'Back to self-paced leads'), 'Existing direct lead links return to the correct section');
    sp_check(str_contains($html,'Only the saved submission is available') && str_contains($html,'Google Ads'), 'Historical lead and source are visible without invented journey steps');

    $journey = new WP_REST_Request('POST', '/tlit-leads/v1/scm-sale-journey');
    $journey->set_header('Content-Type','application/json');
    $set_journey = static function ($receipt, $token, array $events) use ($journey) {
        $journey->set_body(wp_json_encode(['receipt'=>$receipt,'token'=>$token,'events'=>$events]));
        return TLIT_LP_Leads::scm_sale_journey($journey);
    };
    $events = [];
    foreach ([['form_started','hero'],['field','email'],['details_saved',''],['plans_viewed',''],['checkout_clicked','premium']] as [$type,$value]) {
        $events[] = ['event'=>$type,'value'=>$value,'at'=>time()];
    }
    $id = $ids[0];
    $token = $journey_tokens[$id];
    sp_check(is_wp_error($set_journey('LP-'.$id, $journey_tokens[$ids[1]], $events)), 'Journey token is limited to its own lead');
    sp_check(is_wp_error($set_journey('LP-'.$id, $token, [['event'=>'field','value'=>'someone@example.invalid','at'=>time()]])), 'Journey rejects form values');
    sp_check(is_wp_error($set_journey('LP-'.$other, $token, $events)), 'Journey endpoint excludes standard leads');
    sp_check($set_journey('LP-'.$id, $token, $events) === ['success'=>true] &&
        $set_journey('LP-'.$id, $token, array_slice($events,0,3)) === ['success'=>true], 'A later-arriving short snapshot cannot replace a newer journey');
    $history = json_decode(TLIT_LP_Leads::get($id)->sale_journey,true);
    sp_check(count($history)===5 && $history[4]['event']==='checkout_clicked', 'Journey stores typed milestones in order');
    ob_start(); TLIT_LP_Admin::render(); $html = ob_get_clean();
    sp_check(str_contains($html,'Continued to payment with the Premium plan') && str_contains($html,'Last recorded') &&
        str_contains($html,'value="sale_delete"') && !str_contains($html,$token), 'Journey and delete button render together without exposing the write token');

    // Simulate jobs queued before the exclusion was installed.
    $wpdb->update($leads, ['submission_url'=>home_url('/oracle-fusion-courses-year-end-sale')], ['id'=>$other]);
    TLIT_Teams_Notifications::deliver($job);
    TLIT_CB_WhatsApp_Registration::send($other);
    sp_check($wpdb->get_var("SELECT state FROM $teams WHERE id=$job")==='cancelled' &&
        $wpdb->get_var("SELECT state FROM $whatsapp WHERE lead_id=$other")==='cancelled' && $calls===0, 'Pending jobs cancelled before any HTTP request');

    // Self-paced Teams alerts are opt-in and fire when step 1 is saved.
    sp_check(true === TLIT_Teams_Notifications::save_settings(['enabled'=>1, 'forms'=>0, 'self_paced'=>1]), 'Self-paced Teams alerts enabled on their own');
    $before = (int)$wpdb->get_var("SELECT COUNT(*) FROM $teams WHERE identity_key='LP-{$ids[0]}'");
    do_action('tlit_lp_lead_created', $ids[0]);
    $queued = (int)$wpdb->get_var("SELECT COUNT(*) FROM $teams WHERE identity_key='LP-{$ids[0]}'");
    $lead = TLIT_Teams_Notifications::lead('form', $ids[0]);
    $card = $lead ? wp_json_encode(TLIT_Teams_Notifications::card($lead, 'sp-test')) : '';
    sp_check($before===0 && $queued===1 && $lead && !str_contains($card,'+919123456789') && !str_contains($card,'Sample') && !str_contains($card,'FactSet') && str_contains($card,'New Year-End Sale lead'), 'Year-End Sale lead queues one alert with no learner details');
    sp_check(true === TLIT_Teams_Notifications::save_settings(['enabled'=>1, 'forms'=>1, 'self_paced'=>0]) && TLIT_Teams_Notifications::lead('form', $ids[0]) === null, 'Turning self-paced alerts off stops them');

    // Year-End Sale: paid status and TeleCRM push are manual and switch-controlled.
    update_option(TLIT_Sale_Leads::OPTION, ['telecrm'=>0, 'label'=>'Year End Sale']);
    $uid = get_current_user_id();
    $paid = TLIT_LP_Leads::sale_mark($ids[0], true, $uid);
    $paid_row = TLIT_LP_Leads::get($ids[0]);
    sp_check($paid===true && $paid_row->lead_status==='enrolled' && $paid_row->crm_status==='pending' && str_contains($paid_row->advisor_note,'marked paid'), 'Mark as paid sets Enrolled without contacting TeleCRM');
    $blocked = TLIT_LP_Leads::sale_push($ids[0]);
    sp_check(is_wp_error($blocked) && TLIT_LP_Leads::get($ids[0])->crm_status==='pending', 'Push is refused while the switch is off');
    $not_paid = TLIT_LP_Leads::sale_push($ids[1]);
    update_option(TLIT_Sale_Leads::OPTION, ['telecrm'=>1, 'label'=>'Year End Sale']);
    $unpaid_push = TLIT_LP_Leads::sale_push($ids[1]);
    sp_check(is_wp_error($unpaid_push) && TLIT_LP_Leads::get($ids[1])->crm_status==='pending', 'An unpaid lead cannot be pushed');
    $payload = TLIT_LP_Leads::crm_payload(TLIT_LP_Leads::get($ids[0]));
    sp_check(str_contains($payload['actions'][0]['text'],'Year End Sale lead — payment confirmed') && ($payload['fields']['Mode of Training']??'')==='Self-paced training', 'TeleCRM payload carries the Year End Sale label');
    sp_check(true===TLIT_LP_Leads::sale_mark($ids[0], false, $uid) && TLIT_LP_Leads::get($ids[0])->lead_status==='new', 'Paid can be undone before a push');
} finally {
    $wpdb->query('ROLLBACK');
    wp_cache_flush();
}

// Deletion owns a transaction, so exercise it outside the preceding rollback fixture.
$make_deletion_row = static function ($slug) use ($wpdb, $leads) {
    $request_id = wp_generate_uuid4();
    $now = gmdate('Y-m-d H:i:s');
    $ok = $wpdb->insert($leads, [
        'request_id'=>$request_id,'fingerprint'=>str_repeat('a',64),'created_at'=>$now,'updated_at'=>$now,
        'name'=>'Deletion fixture','phone'=>'+447700900123','email'=>'delete-test@example.invalid',
        'source'=>'general','submission_url'=>home_url('/'.$slug),'payload'=>'{}','advisor_note'=>'',
    ]);
    sp_check($ok === 1, 'Created isolated deletion fixture');
    return (int)$wpdb->insert_id;
};
$test_lead = $make_deletion_row('oracle-fusion-courses-year-end-sale');
$other_lead = $make_deletion_row('oracle-fusion-scm-course-it');
try {
    $wpdb->update($leads, ['crm_status'=>'sending'], ['id'=>$test_lead]);
    sp_check(is_wp_error(TLIT_LP_Leads::sale_delete($test_lead)) && TLIT_LP_Leads::get($test_lead), 'Lead cannot be deleted during sync');
    $wpdb->update($leads, ['crm_status'=>'pending'], ['id'=>$test_lead]);
    sp_check(is_wp_error(TLIT_LP_Leads::sale_delete($other_lead)) && TLIT_LP_Leads::get($other_lead), 'Deletion excludes standard landing page leads');
    $wpdb->insert(TLIT_CB_Lead_Ops::table(), ['reference'=>'LP-'.$test_lead]);
    sp_check(TLIT_LP_Leads::sale_delete($test_lead) === true && !TLIT_LP_Leads::get($test_lead) &&
        !$wpdb->get_var($wpdb->prepare('SELECT reference FROM '.TLIT_CB_Lead_Ops::table().' WHERE reference=%s', 'LP-'.$test_lead)) &&
        $calls===0, 'Delete removes the local lead and related Bridge record with zero outbound requests');
} finally {
    $wpdb->delete(TLIT_CB_Lead_Ops::table(), ['reference'=>'LP-'.$test_lead]);
    $wpdb->delete($leads, ['id'=>$test_lead]);
    $wpdb->delete($leads, ['id'=>$other_lead]);
}
