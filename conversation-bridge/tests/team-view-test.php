<?php
/** Private view and exact-Remarks contract: no DB, session or network requests. */
if(PHP_SAPI!=='cli') { http_response_code(404);exit; }
ob_start();require dirname(__DIR__,2).'/run_test.php';ob_end_clean();
function selected($a,$b,$echo=false) { return $a===$b?' selected="selected"':''; }
function esc_textarea($value) { return htmlspecialchars($value,ENT_QUOTES,'UTF-8'); }
function wp_date($format,$time=null,$zone=null) { return gmdate($format,$time??time()); }
function wp_remote_post() { throw new RuntimeException('External requests are forbidden.'); }
require_once dirname(__DIR__).'/includes/qualification.php';
require_once dirname(__DIR__).'/includes/team-view.php';
function private_view_check($ok,$message) { if(!$ok) { throw new RuntimeException($message); } }
$details=['target_package'=>'Salary answer','highest_qualification'=>'Qualification answer','coding_comfort'=>'Coding answer','enrollment_decision'=>'Decision answer','training_budget'=>'Budget answer','terms_accepted'=>'Yes','phone_verification'=>'OTP verified via four-digit SMS','practice_hours'=>'Weekend hours','api_key'=>'private-secret'];
$data=['goal'=>'ERP career','status'=>'Working professional','timeline'=>'Within one month','details'=>$details,
    'tracking'=>['utm_source'=>'facebook','utm_campaign'=>'123456789','campaign_name'=>'Actual campaign','fb_campaign'=>'Actual campaign','ad_name'=>'Actual ad'],
    'team_review'=>['remarks_mode'=>'call_notes_only','reviewer'=>'Offline counsellor']];
$row=['id'=>25,'name'=>'Offline Learner','phone'=>'+447700900123','email'=>'offline@example.invalid','source'=>'general','page_variant'=>'oracle_scm','submission_url'=>'https://example.invalid/course',
    'created_at'=>'2026-11-30 01:00:00','lead_status'=>'high_potential','advisor_note'=>"Only typed notes.\nFollow up tomorrow.",'payload'=>json_encode($data),'otp_verified'=>1,'crm_status'=>'pending','crm_message'=>'','crm_updated'=>'','crm_payload'=>'','crm_synced_revision'=>''];
$fields=TLIT_CB_Team_View::learner_fields($row,$data,false,'oracle_scm');
foreach(['Salary answer','Qualification answer','Coding answer','Decision answer','Budget answer','OTP verified via four-digit SMS'] as $value) { private_view_check(count(array_filter($fields,static function($v)use($value){return $v===$value;}))===1,'Render each captured answer once: '.$value); }
private_view_check(($fields['Practice Hours']??'')==='Weekend hours'&&!str_contains(json_encode($fields),'private-secret'),'Retain extra answers and exclude authentication fields.');
$attribution=TLIT_CB_Team_View::attribution_fields($data['tracking'],$row['submission_url']);
private_view_check(count(array_filter($attribution,static function($v){return $v==='Actual campaign';}))===1,'Render campaign aliases once.');
$ids=TLIT_CB_Team_View::attribution_fields(['utm_campaign'=>'123456789'],'https://example.invalid/course');
private_view_check(!isset($ids['Campaign Name'])&&($ids['UTM Campaign']??'')==='123456789','Do not label a numeric UTM value as an advertising name.');
$payload=TLIT_LP_Leads::crm_payload((object)$row);
private_view_check($payload['fields']['Remarks']===$row['advisor_note']&&$payload['fields']['remarks']===$row['advisor_note'],'Both Remarks fields contain exactly the typed notes.');
private_view_check(str_contains($payload['actions'][0]['text'],'Actual campaign')&&str_contains($payload['actions'][0]['text'],'Coding answer'),'Keep captured context separately in system notes.');
$grant=['entity_type'=>'form','entity_id'=>25,'identity_key'=>'LP-25','expires_at'=>'2026-12-07 01:00:00'];
$session=['csrf'=>str_repeat('a',64)];
ob_start();TLIT_CB_Team_View::reopen('https://example.invalid/private-lead','Session expired.');$reopen=ob_get_clean();
private_view_check(!str_contains($reopen,'name="pin"')&&str_contains($reopen,'Reopen lead')&&!str_contains($reopen,'offline@example.invalid'),'Expired sessions reopen without a PIN or exposed contact data.');
ob_start();TLIT_CB_Team_View::closed('https://example.invalid/private-lead');$closed=ob_get_clean();
private_view_check(str_contains($closed,'Lead closed')&&!str_contains($closed,'name="pin"'),'Closing offers a direct reopen link without a PIN gate.');
ob_start();TLIT_CB_Team_View::detail($grant,$row,$session,'https://example.invalid/private-lead','',false);$html=ob_get_clean();
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xpath=new DOMXPath($dom);
private_view_check($xpath->query('//form[@data-lp-team-review]//button[@type="submit"]')->length===1&&$xpath->query('//select[@name="lead_status"]/option')->length===18,'One combined private review button and all 18 qualifications.');
private_view_check($xpath->query('//img[contains(@src,"tech-leads-it-mark.png")]')->length===1&&str_contains($html,'data-lp-sync-dialog')&&str_contains($html,'sync-feedback.js?v=1.0.3'),'Load the supplied logo and actual shared rocket feedback.');
private_view_check($xpath->query('//details[contains(@class,"team-attribution") and @open]')->length===0,'Campaign details are compact and expandable.');
private_view_check(strpos($html,'id="team-review"')<strpos($html,'class="team-content"'),'Review comes first in the mobile document order.');
private_view_check($xpath->query('//textarea[@name="note"]')->item(0)->textContent===$row['advisor_note'],'Notes reload without generated prefixes.');
$row['advisor_note']="[Team Bridge — text I typed]\nKeep this literal line.";
ob_start();TLIT_CB_Team_View::detail($grant,$row,$session,'https://example.invalid/private-lead','',false);$literal=ob_get_clean();
private_view_check(str_contains($literal,htmlspecialchars($row['advisor_note'],ENT_QUOTES,'UTF-8')),'Do not strip a user-typed legacy-looking prefix in notes-only mode.');
echo "PASS: private view displays unique answers, honest attribution labels, supplied logo, shared animation and exact call-note Remarks; no network.\n";

// Previously saved SCM event values must match the selected form option in the private view.
$row['submission_url']='https://example.invalid/rm-smc-788988';
foreach (TLIT_LP_Leads::scm_event_goal_labels() as $legacy=>$label) {
    $data['goal']=$legacy; $row['payload']=json_encode($data);
    ob_start(); TLIT_CB_Team_View::detail($grant,$row,$session,'https://example.invalid/private-lead','',false); $goal_html=ob_get_clean();
    private_view_check(str_contains($goal_html,'<h3>'.esc_html($label).'</h3>')&&!str_contains($goal_html,esc_html($legacy)), 'Private view uses the actual SCM option: '.$label);
}
echo "PASS: all five historic SCM event goals match the form in the private consultant view.\n";
