<?php
/** Local WordPress/DB integration. Every provider request is intercepted. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$completed = false;
register_shutdown_function(static function () use (&$completed) { if (!$completed) { fwrite(STDERR, "FAIL: drop-off checks did not complete.\n"); exit(1); } });
$bootstrap = $argv[1] ?? '';
if (!is_file($bootstrap)) { throw new RuntimeException('Pass an isolated localhost WordPress bootstrap.'); }
require $bootstrap;
if (!defined('WP_HTTP_BLOCK_EXTERNAL') || !WP_HTTP_BLOCK_EXTERNAL || !in_array(explode(':', DB_HOST)[0], ['localhost','127.0.0.1'], true) || !in_array(wp_parse_url(home_url(), PHP_URL_HOST), ['localhost','127.0.0.1'], true)) { throw new RuntimeException('Only an isolated local database with HTTP blocked is permitted.'); }
if (realpath((new ReflectionClass('TLIT_LP_Leads'))->getFileName()) !== realpath(dirname(__DIR__).'/landing-page-leads.php')) { throw new RuntimeException('Load the current checkout.'); }
$checks = 0; $drafts = []; $leads = []; $requests = []; $mode = 'success'; $attempt = null;
function dropoff_assert($ok, $message) { global $checks; if (!$ok) { throw new RuntimeException($message); } $checks++; }
function dropoff_fixture($changes = []) {
    $tracking = array_fill_keys(TLIT_LP_Leads::tracking_keys(), '');
    foreach (array_slice(TLIT_Attribution::keys(), 0, 16) as $key) { $tracking[$key] = 'offline-'.$key; }
    $tracking['landing_page'] = 'https://example.invalid/original-entry'; $tracking['referrer'] = 'https://example.invalid/referral';
    $tracking['campaign_name'] = 'Offline campaign'; $tracking['ad_name'] = 'Offline ad'; $tracking['adset_name'] = 'Offline group';
    return array_replace(['request_id'=>wp_generate_uuid4(), 'intent'=>'general', 'page_variant'=>'oracle_financials',
        'submission_url'=>'https://example.invalid/course', 'current_step'=>3, 'total_steps'=>8, 'last_field'=>'phone',
        'values'=>['name'=>'Synthetic Dropoff', 'phone'=>'+447700900123', 'goal'=>'Move into finance', 'training_budget'=>'Discuss on call', 'otp'=>'do-not-copy'],
        'tracking'=>$tracking, 'details'=>['preferred_call_time'=>'Evening', 'api_key'=>'do-not-copy']], $changes);
}
$http = static function ($pre, $args, $url) use (&$requests, &$mode, &$attempt) {
    if (!str_contains($url, 'next.telecrm.in')) { return new WP_Error('blocked', 'No external network allowed.'); }
    $requests[] = json_decode($args['body'], true);
    if (is_callable($attempt)) { $call = $attempt; $attempt = null; $call(); }
    if ($mode === 'timeout') { return new WP_Error('timeout', 'Offline simulated timeout'); }
    if ($mode === 'failed') { return ['response'=>['code'=>400], 'body'=>'{"success":false}']; }
    return ['response'=>['code'=>200], 'body'=>'{"status":"Updated","modifiedLeadIds":["offline-same-lead"]}'];
};
add_filter('pre_http_request', $http, PHP_INT_MAX, 3);
global $wpdb;
$detail = new ReflectionMethod('TLIT_LP_Admin', 'dropoff_detail'); $detail->setAccessible(true);
try {
    $p = dropoff_fixture(); $saved = TLIT_LP_Leads::save_draft($p);
    dropoff_assert(!is_wp_error($saved), 'Create a protected local form journey.');
    $id = $drafts[] = $saved['draft_id']; $draft = TLIT_LP_Leads::get_draft($id);
    ob_start(); $detail->invoke(null, $id); $html = ob_get_clean();
    dropoff_assert(str_contains($html, 'name="operation" value="draft_review"') && str_contains($html, 'data-lp-sync-dialog'), 'A drop-off has the combined review form and rocket component.');
    $dom = new DOMDocument(); $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING); $xpath = new DOMXPath($dom);
    dropoff_assert($xpath->query('//form[@data-lp-review-form]//button[@type="submit"]')->length === 1 && $xpath->query('//select[@name="lead_status"]/option')->length === 18, 'Exactly one review button and all 18 qualification choices.');
    dropoff_assert(!(int)TLIT_LP_Leads::get_draft($id)->lead_id && count($requests) === 0, 'Opening Manage lead never creates or syncs a lead.');
    $lead = TLIT_LP_Leads::save_draft_review($id, 'potential', 'Offline first call', 1, false);
    dropoff_assert(!is_wp_error($lead), 'Save qualification and notes locally before delivery.');
    $lead_id = $leads[] = (int)$lead->id;
    $linked = TLIT_LP_Leads::get_draft($id);
    dropoff_assert((int)$linked->lead_id === $lead_id && $linked->lifecycle_status === $draft->lifecycle_status && $linked->updated_at === $draft->updated_at && !(int)$lead->otp_verified && !$linked->completed_at, 'A managed drop-off stays unverified with its original journey activity.');
    dropoff_assert($lead->email === '' && $lead->lead_status === 'potential' && $lead->advisor_note === 'Offline first call', 'Email is optional and both review fields are stored.');
    $payload = TLIT_LP_Leads::crm_payload($lead); $remarks = $payload['fields']['Remarks'];
    dropoff_assert(str_starts_with($remarks, "Call notes:\nOffline first call") && str_contains($remarks, 'FD-'.$id) && str_contains($remarks, 'Phone verified: No') && str_contains($remarks, 'Discuss on call') && !str_contains($remarks, 'do-not-copy'), 'Remarks retain notes, original journey, verification state and answers without secrets.');
    $data = json_decode($lead->payload, true);
    foreach (array_slice(TLIT_Attribution::keys(), 0, 16) as $key) { dropoff_assert($data['tracking'][$key] === $p['tracking'][$key], 'Preserve original attribution '.$key); }
    $lead = TLIT_LP_Leads::save_draft_review($id, 'potential', 'Offline first call', 1);
    dropoff_assert(count($requests) === 1 && $lead->crm_status === 'sent' && $lead->crm_remote_id === 'offline-same-lead', 'An explicit eligible review uses the existing TeleCRM service and acknowledgement.');
    $same = TLIT_LP_Leads::save_draft_review($id, 'potential', 'Offline first call', 1);
    dropoff_assert(count($requests) === 1 && (int)$same->id === $lead_id, 'An unchanged repeated save sends no second request.');
    $notes = TLIT_LP_Leads::save_draft_review($id, 'potential', 'Offline changed notes', 1);
    dropoff_assert(count($requests) === 2 && (int)$notes->id === $lead_id && $notes->crm_remote_id === 'offline-same-lead', 'A notes-only change updates the same managed and remote identity.');
    dropoff_assert(array_diff(array_keys($requests[1]['fields']), ['phone','status','Remarks','remarks']) === [] && str_starts_with($requests[1]['fields']['remarks'], "Call notes:\nOffline changed notes"), 'Updates preserve remote contact fields and update Remarks.');
    foreach (['new','junk'] as $status) {
        $local = TLIT_LP_Leads::save_draft_review($id, $status, 'Local '.$status, 1);
        dropoff_assert(!is_wp_error($local) && count($requests) === 2 && TLIT_LP_Leads::review_result($local)['state'] === 'local', $status.' stays local.');
    }
    $attempt = static function () use ($id) {
        $blocked = TLIT_LP_Leads::save_draft_review($id, 'high_potential', 'Competing call', 2);
        dropoff_assert(is_wp_error($blocked) && $blocked->get_error_data()['status'] === 409, 'An overlapping review cannot create a competing delivery.');
    };
    $progress = $p; $progress['draft_token'] = $saved['draft_token']; $progress['values']['new_answer'] = 'More captured information';
    $progress['tracking']['utm_campaign'] = 'later-acquisition';
    TLIT_LP_Leads::save_draft($progress);
    $lead = TLIT_LP_Leads::save_draft_review($id, 'high_potential', 'Latest review', 1);
    $latest_capture = json_decode($lead->payload, true);
    dropoff_assert($latest_capture['details']['new_answer'] === 'More captured information' && $latest_capture['tracking']['utm_campaign'] === $p['tracking']['utm_campaign'], 'A manual review includes newly captured answers without replacing original attribution.');
    $count = count($requests);
    $final = ['request_id'=>$p['request_id'], 'name'=>'Synthetic Completed', 'phone'=>'+447700900123', 'email'=>'completed@example.invalid',
        'intent'=>'general', 'goal'=>'Completed goal', 'page_variant'=>'oracle_financials', 'submission_url'=>$p['submission_url'],
        'details'=>['training_budget'=>'New full answer'], 'tracking'=>array_replace($p['tracking'], ['utm_campaign'=>'different-later-campaign'])];
    $receipt = TLIT_LP_Leads::ingest($final, ['otp_verified'=>true]);
    dropoff_assert(!is_wp_error($receipt) && $receipt['lead_id'] === $lead_id && count($requests) === $count, 'Later verified completion reuses the same lead without an automatic sync.');
    $full = TLIT_LP_Leads::get($lead_id); $full_data = json_decode($full->payload, true); $journey = TLIT_LP_Leads::get_draft($id);
    dropoff_assert($journey->lifecycle_status === 'verified' && (int)$full->otp_verified === 1 && $full->lead_status === 'high_potential' && $full->advisor_note === 'Latest review' && $full->crm_remote_id === 'offline-same-lead', 'Completion preserves counsellor review, remote identity and true OTP history.');
    dropoff_assert($full_data['tracking']['utm_campaign'] === $p['tracking']['utm_campaign'] && $full_data['details']['training_budget'] === 'New full answer', 'Completion enriches answers and keeps the original acquisition.');
    $repeat = TLIT_LP_Leads::ingest($final, ['otp_verified'=>true]);
    dropoff_assert(!is_wp_error($repeat) && $repeat['lead_id'] === $lead_id && (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.TLIT_LP_Leads::table().' WHERE request_id=%s', $p['request_id'])) === 1, 'Verified retries remain idempotent after drop-off management.');
    $missing = TLIT_LP_Leads::save_draft(dropoff_fixture(['values'=>['name'=>'No Phone']])); $drafts[] = $missing['draft_id'];
    dropoff_assert(is_wp_error(TLIT_LP_Leads::save_draft_review($missing['draft_id'], 'potential', 'No phone', 1)) && !(int)TLIT_LP_Leads::get_draft($missing['draft_id'])->lead_id, 'Missing contact details cannot create or sync a lead.');
    $other = TLIT_LP_Leads::save_draft(dropoff_fixture()); $drafts[] = $other['draft_id'];
    $second = TLIT_LP_Leads::save_draft_review($other['draft_id'], 'new', 'Another journey', 1, false); $leads[] = (int)$second->id;
    dropoff_assert($second->id !== $full->id, 'Separate sessions are never merged by phone alone.');
    $wpdb->update(TLIT_LP_Leads::draft_table(), ['lead_id'=>0], ['id'=>$other['draft_id']]);
    $recovered = TLIT_LP_Leads::save_draft_review($other['draft_id'], 'potential', 'Recover stable link', 1, false);
    dropoff_assert($recovered->id === $second->id, 'A lost link recovers the same request identity without a duplicate.');
    $mode = 'timeout'; $uncertain = TLIT_LP_Leads::save_draft_review($other['draft_id'], 'potential', 'Timeout check', 1);
    $count = count($requests);
    TLIT_LP_Leads::save_draft_review($other['draft_id'], 'potential', 'Do not retry uncertain delivery', 1);
    dropoff_assert($uncertain->crm_status === 'uncertain' && count($requests) === $count, 'An uncertain sync never silently retries.');
    $other_row = TLIT_LP_Leads::get_draft($other['draft_id']);
    $changed_identity = $final; $changed_identity['request_id'] = $other_row->request_id; $changed_identity['phone'] = '+447700900124';
    dropoff_assert(is_wp_error(TLIT_LP_Leads::ingest($changed_identity, ['otp_verified'=>true])) && count($requests) === $count, 'A changed phone cannot silently create or reassign a previously managed lead.');
    $wpdb->update(TLIT_LP_Leads::draft_table(), ['lead_id'=>$lead_id], ['id'=>$other['draft_id']]);
    dropoff_assert(is_wp_error(TLIT_LP_Leads::save_draft_review($other['draft_id'], 'potential', 'Mismatched link', 1)), 'Reject an unrelated linked lead.');
    $india = dropoff_fixture(['intent'=>'popup','page_variant'=>'v2','values'=>['name'=>'Offline OTP','phone'=>'+916000000001','email'=>'otp@example.invalid']]);
    $india_draft = TLIT_LP_Leads::save_draft($india); $drafts[] = $india_draft['draft_id'];
    $india_lead = TLIT_LP_Leads::save_draft_review($india_draft['draft_id'], 'new', 'Awaiting visitor verification', 1, false); $leads[] = (int)$india_lead->id;
    $form = ['request_id'=>$india['request_id'],'name'=>'Offline OTP','phone'=>'+916000000001','email'=>'otp@example.invalid','intent'=>'popup','goal'=>'Grow my business','page_variant'=>'v2','tracking'=>$india['tracking']];
    $request = static function ($form) { $request=new WP_REST_Request('POST','/tlit-leads/v1/submit'); $request->set_header('Content-Type','application/json'); $request->set_body(wp_json_encode($form)); return $request; };
    dropoff_assert(is_wp_error(TLIT_LP_Leads::submit($request($form))) && !(int)TLIT_LP_Leads::get($india_lead->id)->otp_verified, 'A managed row never bypasses the public form OTP requirement.');
    $challenge=bin2hex(random_bytes(24));$otp_key='tlit_lp_otp_'.TLIT_LP_Leads::hash($challenge);
    set_transient($otp_key,['phone'=>'6000000001','intent'=>'popup','hash'=>TLIT_LP_Leads::hash($challenge.'|1234'),'tries'=>0,'expires'=>time()+300],300);
    $form['challenge']=$challenge;$form['otp']='1234';
    $capture_lock=TLIT_LP_Leads::lock('lead-capture-'.$india['request_id']);
    try { $busy=TLIT_LP_Leads::submit($request($form)); dropoff_assert(is_wp_error($busy) && get_transient($otp_key), 'A concurrent review does not consume the visitor OTP.'); }
    finally { delete_option($capture_lock); }
    $verified=TLIT_LP_Leads::submit($request($form));
    dropoff_assert(!is_wp_error($verified) && $verified['lead_id']===(int)$india_lead->id && (int)TLIT_LP_Leads::get($india_lead->id)->otp_verified===1 && !get_transient($otp_key), 'Actual OTP validation completes the same managed lead.');
    $verified_again=TLIT_LP_Leads::submit($request($form));
    dropoff_assert(!is_wp_error($verified_again) && $verified_again['lead_id']===(int)$india_lead->id, 'The completed public receipt remains replayable.');
    echo "PASS: $checks drop-off review checks; all HTTP mocked.\n";
    $completed = true;
} finally {
    foreach ($leads as $id) { $wpdb->delete(TLIT_LP_Leads::table(), ['id'=>$id]); }
    foreach ($drafts as $id) { $wpdb->delete(TLIT_LP_Leads::draft_table(), ['id'=>$id]); }
    remove_filter('pre_http_request', $http, PHP_INT_MAX);
}
