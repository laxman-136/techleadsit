<?php
/** Compact alert contract only. No database, webhook or provider request. */
if(PHP_SAPI!=='cli') { http_response_code(404);exit; }
ob_start();require dirname(__DIR__,2).'/run_test.php';ob_end_clean();
require_once dirname(__DIR__).'/includes/teams-notifications.php';
function wp_remote_post(){throw new RuntimeException('No provider calls allowed.');}
function wp_safe_remote_post(){throw new RuntimeException('No webhook calls allowed.');}
function compact_card_check($ok,$label){if(!$ok){throw new RuntimeException($label);}}
$base=['name'=>'Offline Learner','phone'=>'+447700900123','email'=>'private@example.invalid','goal'=>'PRIVATE-GOAL',
    'source'=>'General form','page'=>'https://example.invalid/captured-page','created'=>'2026-12-02 01:00:00','verified'=>true,
    'language'=>'PRIVATE-LANGUAGE','bant'=>['PRIVATE-BUDGET'=>'PRIVATE-ANSWER'],'progress'=>'PRIVATE-PROGRESS','dropoff_status'=>'PRIVATE-STATUS',
    'reference'=>'PRIVATE-REFERENCE','team_expires'=>'PRIVATE-EXPIRY','team_pin'=>'9876','url'=>'https://example.invalid/?private-lead=opaque-link'];
$sources=[
    [['utm_source'=>'google'],'Google Ads'],[['gclid'=>'private-click'],'Google Ads'],
    [['utm_source'=>'facebook'],'Facebook Ads'],[['utm_source'=>'instagram'],'Facebook Ads'],
    [['fbclid'=>'private-click'],'Facebook Ads'],[[],'Website - Direct'],[['utm_source'=>'newsletter'],'newsletter']
];
$checks=0;
foreach(['form','chatbot','dropoff'] as $event) {
    foreach(['oracle_scm'=>'Oracle Fusion SCM','oracle_financials'=>'Oracle Fusion Financials','v1'=>'AI Powered Digital Marketing','v2'=>'AI Powered Digital Marketing','v3'=>'AI Powered Digital Marketing'] as $variant=>$course) {
        foreach($sources as [$tracking,$source]) {
            $tracking+=['campaign_name'=>'SCM Demo Campaign','ad_name'=>'PRIVATE-AD','adset_name'=>'PRIVATE-GROUP','utm_campaign'=>'PRIVATE-UTM'];
            $lead=$base+['event'=>$event,'variant'=>$variant,'tracking'=>$tracking];$before=$lead;
            $payload=TLIT_Teams_Notifications::card($lead,'PRIVATE-NOTIFICATION');$card=$payload['attachments'][0]['content'];
            $blocks=array_column($card['body'],null,'type');$facts=array_column($blocks['FactSet']['facts'],'value','title');
            compact_card_check($facts===['Name'=>'Offline Learner','Campaign name'=>'SCM Demo Campaign','Course'=>$course,'Lead source'=>$source],'Every real alert must show name, campaign, submitted course and normalized lead source.');
            compact_card_check($card['body'][0]['text']==='New lead — Offline Learner — SCM Demo Campaign','Heading includes lead and campaign names.');
            compact_card_check(count($card['body'])===2&&count($card['actions'])===1&&$card['actions'][0]['url']===$lead['url'],'Use one compact card and exactly one Bridge link.');
            $body=json_encode($payload);
            foreach(['PRIVATE-','private@example.invalid','447700900123','9876'] as $hidden) { compact_card_check(!str_contains($body,$hidden),'Private details must not appear in Teams: '.$hidden); }
            compact_card_check($lead===$before,'Formatting an alert must not remove or change the stored lead data.');$checks++;
        }
    }
}

foreach ([
    [[], 'Not recorded'],
    [['utm_campaign'=>'UTM Campaign'], 'UTM Campaign'],
    [['fb_campaign'=>'Meta Campaign','utm_campaign'=>'UTM Campaign'], 'Meta Campaign'],
    [['campaign_name'=>'Explicit Campaign','fb_campaign'=>'Meta Campaign'], 'Explicit Campaign'],
    [['campaign_name'=>['invalid'],'utm_campaign'=>'Fallback Campaign'], 'Fallback Campaign'],
] as [$tracking,$expected]) {
    $card=TLIT_Teams_Notifications::card($base+['tracking'=>$tracking],'offline')['attachments'][0]['content'];
    $facts=array_column($card['body'][1]['facts'],'value','title');
    compact_card_check($facts['Campaign name']===$expected,'Campaign uses captured names and fallback precedence.');
    compact_card_check($card['body'][0]['text']==='New lead — Offline Learner — '.$expected,'Heading uses the same campaign as the facts.');
}
$card=TLIT_Teams_Notifications::card(array_replace($base,['name'=>'**Learner**','tracking'=>['campaign_name'=>'[Campaign](url)']]),'offline')['attachments'][0]['content'];
$facts=array_column($card['body'][1]['facts'],'value','title');
compact_card_check($facts['Name']==='\\*\\*Learner\\*\\*'&&$facts['Campaign name']==='\\[Campaign\\](url)','Visitor-controlled Markdown is escaped.');

$test=TLIT_Teams_Notifications::card($base+['tracking'=>[]],'offline',true)['attachments'][0]['content'];
compact_card_check(str_contains($test['body'][0]['text'],'TEST')&&!isset($test['actions']),'A synthetic connection-test preview remains clearly labelled and has no lead access action.');
echo "PASS: $checks compact Teams cards across form/chat/drop-off, registered courses and lead sources; private details excluded and full input retained. No network.\n";
