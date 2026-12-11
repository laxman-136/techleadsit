<?php
/** Real WordPress/MariaDB queue tests, with all outbound HTTP intercepted. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$bootstrap=$argv[1]??'';
if(!is_file($bootstrap)){fwrite(STDERR,"Pass isolated WordPress wp-load.php.\n");exit(1);}
require $bootstrap;
if(!defined('WP_HTTP_BLOCK_EXTERNAL')||!WP_HTTP_BLOCK_EXTERNAL||!in_array(wp_parse_url(home_url(),PHP_URL_HOST),array('localhost','127.0.0.1'),true))throw new RuntimeException('Use isolated localhost WordPress with external HTTP blocked.');
if(!class_exists('TLIT_CB_WhatsApp_Registration'))throw new RuntimeException('Load the current plugin in the isolated site.');
set_exception_handler(function($error){fwrite(STDERR,$error->getMessage()."\n");exit(1);});
wp_set_current_user(1);
$checks=0;$ids=array();$calls=0;$mode='accepted';$request=array();$run=bin2hex(random_bytes(5));
$old=get_option(TLIT_CB_WhatsApp_Registration::OPTION,array());
$table=TLIT_CB_WhatsApp_Registration::table();
function wa_check($ok,$message){if(!$ok)throw new RuntimeException('FAIL '.$message);++$GLOBALS['checks'];echo "PASS $message\n";}
function wa_job($id){global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.TLIT_CB_WhatsApp_Registration::table().' WHERE lead_id=%d',$id),ARRAY_A);}
function wa_form($source='general',$verified=true){
    $p=array('request_id'=>wp_generate_uuid4(),'name'=>'Sample Registration','phone'=>'+447700900123','email'=>'qa-'.$GLOBALS['run'].'@example.invalid','intent'=>$source,'page_variant'=>'v1','submission_url'=>home_url('/ai-powered-digital-marketing/'));
    $r=TLIT_LP_Leads::ingest($p,array('source'=>$source,'otp_verified'=>$verified));
    if(is_wp_error($r))throw new RuntimeException($r->get_error_message());
    $GLOBALS['ids'][]=$r['lead_id'];return array($r,$p);
}
$http=function($pre,$args,$url)use(&$calls,&$mode,&$request){
    if(strpos($url,'/api/ext/v3/messageTemplates/send')===false)return new WP_Error('qa_blocked','No other HTTP allowed.');
    global $wpdb;++$calls;$request=json_decode($args['body'],true);
    wa_check((int)$wpdb->get_var('SELECT @@in_transaction')===0,'HTTP runs outside storage transaction');
    if($mode==='timeout')return new WP_Error('http_request_failed','Synthetic timeout');
    $recipient=array('local_message_id'=>$request['recipients'][0]['local_message_id'],'errors'=>array());
    if($mode==='rejected')$recipient['errors']=array('Synthetic recipient rejection');
    $code=$mode==='throttle'?429:($mode==='server'?503:200);
    $body=array('success'=>true,'broadcast_id'=>'qa-broadcast','recipients'=>$mode==='missing'?array():array($recipient));
    return array('response'=>array('code'=>$code),'headers'=>array('retry-after'=>'120'),'body'=>wp_json_encode($body));
};
add_filter('pre_http_request',$http,PHP_INT_MAX,3);
try{
    TLIT_CB_WhatsApp_Registration::install();TLIT_CB_WhatsApp_Registration::install();
    wa_check(get_option('tlit_cb_whatsapp_schema')===TLIT_CB_WhatsApp_Registration::SCHEMA,'Queue schema installed idempotently');
    $engine=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$table));
    wa_check($engine&&strtolower($engine->Engine)==='innodb','Queue supports transactions');
    update_option(TLIT_CB_WhatsApp_Registration::OPTION,array('enabled'=>0));
    list($past)=wa_form();wa_check(!wa_job($past['lead_id']),'Disabled integration does not queue');
    $settings=array('enabled'=>1,'approved'=>1,'template'=>'registration_completion');
    // Exercise the settings-backed connection when no server credentials override it.
    $settingsConnection=!TLIT_CB_WhatsApp_Registration::connection();
    if($settingsConnection){$settings['api_host']='https://live-mt-server.wati.io/10247878';$settings['api_token']='synthetic-wordpress-wati-token';}

    wa_check(TLIT_CB_WhatsApp_Registration::save_settings($settings)===true,'Enable confirmed template');
    if($settingsConnection){
        $savedConnection=get_option(TLIT_CB_WhatsApp_Registration::OPTION);
        wa_check(!empty($savedConnection['token_sealed'])&&!str_contains(wp_json_encode($savedConnection),'synthetic-wordpress-wati-token'),'Database stores encrypted token only');
        wa_check(TLIT_CB_WhatsApp_Registration::connection()['host']==='https://live-mt-server.wati.io','Saved endpoint normalized for worker');
        unset($settings['api_token']); // All later saves retain the saved token.
    }

    wa_check(wp_get_scheduled_event('tlit_cb_whatsapp_sweep')->schedule==='tlit_whatsapp_minute','Recovery scheduled every minute');
    wa_check(!wa_job($past['lead_id']),'Enabling does not backfill old registrations');
    $wpdb->update(TLIT_LP_Leads::table(),array('created_at'=>TLIT_CB_WhatsApp_Registration::options()['enabled_since']),array('id'=>$past['lead_id']));
    do_action('tlit_lp_lead_replayed',$past['lead_id']);wa_check(!wa_job($past['lead_id']),'Historical retries remain excluded');
    foreach(array('general','popup','brochure','chatbot_brochure') as $source){
        list($unverified,$unverifiedPayload)=wa_form($source,false);
        $unverifiedId=$unverified['lead_id'];
        wa_check(TLIT_LP_Leads::get($unverifiedId)&&!wa_job($unverifiedId),'Unverified '.$source.' saved without a confirmation');
        $unverifiedPayload['otp_verified']=true;
        TLIT_LP_Leads::ingest($unverifiedPayload,array('source'=>$source,'otp_verified'=>false));
        do_action('tlit_lp_lead_created',$unverifiedId);
        do_action('tlit_lp_form_completed',$unverifiedId);
        do_action('tlit_lp_lead_replayed',$unverifiedId);
        wa_check(!wa_job($unverifiedId),'Payload claims and repeated hooks cannot bypass saved OTP verification');
    }
    wa_check($calls===0,'Unverified registrations perform no provider HTTP');
    list($form,$payload)=wa_form();$id=$form['lead_id'];
    wa_check(wa_job($id)['state']==='pending'&&$calls===0,'Capture queues without blocking form on HTTP');
    $repeat=TLIT_LP_Leads::ingest($payload,array('source'=>'general','otp_verified'=>true));
    do_action('tlit_lp_lead_created',$id);
    wa_check($repeat['duplicate']&&(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE lead_id=%d",$id))===1,'Duplicate requests and hooks produce one receipt');
    $wpdb->delete($table,array('lead_id'=>$id));
    TLIT_LP_Leads::ingest($payload,array('source'=>'general','otp_verified'=>true));
    wa_check(wa_job($id)['state']==='pending','Registration retry recovers a missing queue record');
    TLIT_CB_WhatsApp_Registration::send($id);TLIT_CB_WhatsApp_Registration::send($id);
    wa_check($calls===1&&wa_job($id)['state']==='submitted','Repeated workers send once');
    wa_check($request['channel']==='918499977721'&&$request['template_name']==='registration_completion'&&$request['recipients'][0]['custom_params'][0]===array('name'=>'name','value'=>'Sample Registration'),'Sender, template and name mapping correct');
    wa_check(wa_job($id)['broadcast_id']==='qa-broadcast','Provider reference retained for reconciliation');
    $chat=array('request_id'=>'cb-conversation-987654321','name'=>'Sample Chat','phone'=>'+447700900124','email'=>'chat@example.invalid','source'=>'chatbot');
    $r=TLIT_LP_Leads::sync_conversation($chat);if(is_wp_error($r))throw new RuntimeException($r->get_error_message());$chatId=$r['lead_id'];$ids[]=$chatId;
    wa_check(!wa_job($chatId),'Chat capture does not queue a registration');
    $unverifiedChat=$chat;$unverifiedChat['request_id']='cb-conversation-987654322';
    $r=TLIT_LP_Leads::sync_conversation($unverifiedChat);if(is_wp_error($r))throw new RuntimeException($r->get_error_message());$unverifiedChatId=$r['lead_id'];$ids[]=$unverifiedChatId;
    $unverifiedChat['source']='chatbot_brochure';$r=TLIT_LP_Leads::sync_conversation($unverifiedChat,$unverifiedChatId);
    wa_check(!is_wp_error($r)&&!wa_job($unverifiedChatId),'Unverified brochure completion does not queue acknowledgement');
    $chat['source']='chatbot_brochure';$chat['otp_verified']=true;$r=TLIT_LP_Leads::sync_conversation($chat,$chatId);
    wa_check(!is_wp_error($r)&&wa_job($chatId)['state']==='pending','Later OTP-verified brochure completion queues acknowledgement');
    $wpdb->query('START TRANSACTION');list($rolled)=wa_form();$wpdb->query('ROLLBACK');
    wa_check(!TLIT_LP_Leads::get($rolled['lead_id'])&&!wa_job($rolled['lead_id']),'Rolled-back form also rolls back queue');
    $before=$calls;TLIT_CB_WhatsApp_Registration::send($rolled['lead_id']);wa_check($calls===$before,'Stale cron cannot send rolled-back lead');
    list($revoked)=wa_form();$wpdb->update(TLIT_LP_Leads::table(),array('otp_verified'=>0),array('id'=>$revoked['lead_id']));TLIT_CB_WhatsApp_Registration::send($revoked['lead_id']);
    wa_check(wa_job($revoked['lead_id'])['state']==='cancelled'&&$calls===$before,'Pending unverified receipt cancelled without provider HTTP');
    list($changed)=wa_form();$wpdb->update(TLIT_LP_Leads::table(),array('phone'=>'+447700900125'),array('id'=>$changed['lead_id']));TLIT_CB_WhatsApp_Registration::send($changed['lead_id']);
    wa_check(wa_job($changed['lead_id'])['state']==='cancelled'&&$calls===$before,'Phone change cancels original receipt');
    list($deleted)=wa_form();$wpdb->delete(TLIT_LP_Leads::table(),array('id'=>$deleted['lead_id']));TLIT_CB_WhatsApp_Registration::send($deleted['lead_id']);
    wa_check(wa_job($deleted['lead_id'])['state']==='cancelled','Erased lead cannot receive queued message');
    foreach(array('timeout'=>'unknown','server'=>'unknown','rejected'=>'failed','missing'=>'unknown') as $testMode=>$expected){
        $mode=$testMode;list($test)=wa_form();$before=$calls;TLIT_CB_WhatsApp_Registration::send($test['lead_id']);TLIT_CB_WhatsApp_Registration::send($test['lead_id']);
        wa_check(wa_job($test['lead_id'])['state']===$expected&&$calls===$before+1,$testMode.' handled without duplicate resend');
    }
    $mode='throttle';list($limited)=wa_form();$before=$calls;
    for($i=1;$i<=4;$i++){
        TLIT_CB_WhatsApp_Registration::send($limited['lead_id']);$job=wa_job($limited['lead_id']);
        if($i<4){wa_check($job['state']==='pending'&&strtotime($job['next_attempt'].' UTC')>=time()+110,'Respect Retry-After');TLIT_CB_WhatsApp_Registration::send($limited['lead_id']);wa_check($calls===$before+$i,'Early retry prevented');$wpdb->update($table,array('next_attempt'=>gmdate('Y-m-d H:i:s',time()-1)),array('lead_id'=>$limited['lead_id']));}
    }
    wa_check(wa_job($limited['lead_id'])['state']==='failed'&&wa_job($limited['lead_id'])['attempts']==4,'Rate-limit retries bounded');
    wa_check(is_wp_error(TLIT_CB_WhatsApp_Registration::save_settings(array_merge($settings,array('template'=>'other_template')))),'Unknown template cannot be enabled with wrong mapping');
    wa_check(is_wp_error(TLIT_CB_WhatsApp_Registration::save_settings(array_merge($settings,array('approved'=>0)))),'Unconfirmed template cannot be enabled');
    class WhatsAppSettingsDenied extends RuntimeException {}
    $die=function(){return function($message){throw new WhatsAppSettingsDenied((string)$message);};};
    add_filter('wp_die_handler',$die);
    $requestMethod=$_SERVER['REQUEST_METHOD']??null;
    wp_set_current_user(0);$denied=false;
    try { TLIT_CB_WhatsApp_Registration::save(); } catch(WhatsAppSettingsDenied $error) { $denied=true; }
    wa_check($denied,'Anonymous settings changes denied');
    wp_set_current_user(1);$_SERVER['REQUEST_METHOD']='GET';$denied=false;
    try { TLIT_CB_WhatsApp_Registration::save(); } catch(WhatsAppSettingsDenied $error) { $denied=true; }
    wa_check($denied,'GET settings changes denied');
    $_SERVER['REQUEST_METHOD']='POST';$denied=false;$_REQUEST['_wpnonce']='invalid';
    try { TLIT_CB_WhatsApp_Registration::save(); } catch(WhatsAppSettingsDenied $error) { $denied=true; }
    wa_check($denied,'Missing or invalid nonce denied');
    unset($_REQUEST['_wpnonce']);remove_filter('wp_die_handler',$die);
    if($requestMethod===null)unset($_SERVER['REQUEST_METHOD']);else $_SERVER['REQUEST_METHOD']=$requestMethod;
    wa_check(TLIT_CB_WhatsApp_Registration::save_settings(array_merge($settings,array('enabled'=>0)))===true,'Disable settings save');
    wa_check(wa_job($chatId)['state']==='cancelled'&&!wp_next_scheduled('tlit_cb_whatsapp_sweep'),'Disable cancels pending sends and recovery');
    echo "WordPress WhatsApp checks passed ($checks assertions).\n";
}finally{
    remove_filter('pre_http_request',$http,PHP_INT_MAX);
    foreach(array_unique($ids) as $id){$wpdb->delete($table,array('lead_id'=>$id));$wpdb->delete(TLIT_LP_Leads::table(),array('id'=>$id));wp_clear_scheduled_hook('tlit_cb_whatsapp_send',array((int)$id));}
    update_option(TLIT_CB_WhatsApp_Registration::OPTION,$old,false);
    wp_clear_scheduled_hook('tlit_cb_whatsapp_sweep');
}
