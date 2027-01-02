<?php
/** Isolated settings/security contracts. No WordPress installation or network. */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
define('ABSPATH',__DIR__.'/'); define('ARRAY_A','ARRAY_A');
putenv('TLIT_WATI_API_HOST'); putenv('TLIT_WATI_API_TOKEN');
$options=[]; $checks=0; $http=0; $salt='fixture-site-salt'; $deny_write=false;
$admin=true; $nonce=true; $cleared=[]; $scheduled=[];
class WP_Error { public $message; function __construct($code,$message=''){$this->message=$message;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function update_option($key,$value,$autoload=false){
    if($GLOBALS['deny_write'])return false;
    if($autoload!==false)throw new RuntimeException('Credentials must not autoload');
    $GLOBALS['options'][$key]=$value;return true;
}
function wp_parse_args($v,$defaults){return array_merge($defaults,$v);}
function wp_salt($scheme){return $GLOBALS['salt'];}
function wp_get_scheduled_event($hook){return false;}
function wp_next_scheduled($hook){return false;}
function wp_schedule_event(...$args){$GLOBALS['scheduled'][]=$args;return true;}
function wp_clear_scheduled_hook($hook){$GLOBALS['cleared'][]=$hook;return true;}
function wp_safe_remote_post(...$args){++$GLOBALS['http'];throw new RuntimeException('Network forbidden');}
function current_user_can($cap){return $GLOBALS['admin'];}
function check_admin_referer($action){if(!$GLOBALS['nonce'])throw new RuntimeException('nonce denied');}
function wp_die($message,...$rest){throw new RuntimeException($message);}
function esc_html($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function esc_attr($value){return esc_html($value);}
function esc_url($value){return esc_html($value);}
function admin_url($value){return 'https://example.invalid/wp-admin/'.$value;}
function wp_create_nonce($action){return 'fixture-nonce';}
function nocache_headers(){}
function check_ajax_referer($action,$arg,$die){return $GLOBALS['nonce'];}
function wp_send_json_error($data,$status){throw new RuntimeException('json '.$status);}
function wp_send_json_success($data){throw new RuntimeException('token '.$data['token']);}
function wp_nonce_field($value){echo '<input name="_wpnonce" value="fixture">';}
function checked($a,$b,$echo=false){return $a===$b?'checked':'';}
class TLIT_LP_Leads {static function table(){return 'wp_leads';}}
class SettingsDatabase {
    public $prefix='wp_'; public $last_error=''; public $cancelled=0; public $fail_queue=false;
    function query($query){++$this->cancelled;return $this->fail_queue?false:1;}
    function get_var($query){return 42;}
    function get_results(...$args){return [];}
}
$wpdb=new SettingsDatabase();
require dirname(__DIR__).'/includes/whatsapp-registration.php';
function check($yes,$label){++$GLOBALS['checks'];if(!$yes)throw new RuntimeException('FAIL '.$label);}
function save_wa($patch=[]){return TLIT_CB_WhatsApp_Registration::save_settings(array_merge(['template'=>'registration_completion','enabled'=>0,'approved'=>1],$patch));}
function snapshot(){return get_option(TLIT_CB_WhatsApp_Registration::OPTION,[]);}
$options['tlit_cb_whatsapp_schema']=TLIT_CB_WhatsApp_Registration::SCHEMA;
check(TLIT_CB_WhatsApp_Registration::connection()===false,'No connection by default');
check(is_wp_error(save_wa(['enabled'=>1])),'Enable requires credentials');
$host='https://live-mt-server.wati.io';
$token='synthetic-wati-token-A';
check(save_wa(['api_host'=>$host.'/10247878/','api_token'=>$token,'enabled'=>1])===true,'Save credentials and enable in one action');
$stored=snapshot();
check($stored['api_host']===$host,'Normalize copied endpoint');
check(!str_contains(json_encode($stored),$token)&&!isset($stored['api_token']),'Only ciphertext persisted');
check(TLIT_CB_WhatsApp_Registration::connection()===['host'=>$host,'token'=>$token],'Worker decrypts saved connection');
check($stored['enabled_after_id']===42 && $stored['enabled_since']!=='','No historical backfill boundary');
check(count($scheduled)===1,'Activation schedules recovery');
check(save_wa(['api_host'=>$host,'api_token'=>'','enabled'=>1])===true,'Blank preserves saved token');
check(snapshot()['token_sealed']===$stored['token_sealed'],'Blank does not overwrite ciphertext');
check(snapshot()['enabled_since']===$stored['enabled_since'],'Existing enable boundary retained');
ob_start();TLIT_CB_WhatsApp_Registration::render();$html=ob_get_clean();
check(str_contains($html,'name="api_host"')&&str_contains($html,'type="password"'),'Both fields rendered');
check(str_contains($html,'name="api_token" value=""'),'Token never prefilled');
check(!str_contains($html,$token)&&!str_contains($html,$stored['token_sealed']),'No secret or ciphertext in HTML');
check(str_contains($html,'Saved — leave blank to keep'),'Saved token indicated');
foreach(['http://live-mt-server.wati.io','https://wati.io.evil.example','https://live-mt-server.wati.io@evil.example','https://127.0.0.1','https://live-mt-server.wati.io:8443','https://live-mt-server.wati.io/api','https://live-mt-server.wati.io?key=secret','https://live-mt-server.wati.io#fragment','https://-bad.wati.io',['host']] as $bad){
    $before=snapshot();
    check(is_wp_error(save_wa(['api_host'=>$bad,'api_token'=>'synthetic-B'])),'Reject invalid endpoint');
    check(snapshot()===$before,'Invalid endpoint leaves settings intact');
}
foreach(["Bearer synthetic","bad\r\nheader",['token'],str_repeat('a',8193)] as $bad){
    check(is_wp_error(save_wa(['api_host'=>$host,'api_token'=>$bad])),'Reject invalid token');
}
check(is_wp_error(save_wa(['api_host'=>'https://eu-api.wati.io','api_token'=>''])),'Changing host requires token');
check(save_wa(['api_host'=>'https://eu-api.wati.io','api_token'=>'synthetic-B','enabled'=>1])===true,'Replace host and token');
check(TLIT_CB_WhatsApp_Registration::connection()['token']==='synthetic-B','Replacement used by worker');
$healthy=snapshot();$options[TLIT_CB_WhatsApp_Registration::OPTION]['api_host']=$host;
check(TLIT_CB_WhatsApp_Registration::connection()===false,'Encryption bound to host');
$options[TLIT_CB_WhatsApp_Registration::OPTION]=$healthy;$salt='different-site';
check(TLIT_CB_WhatsApp_Registration::connection()===false,'Changed site salt fails closed');
$salt='fixture-site-salt';
$options[TLIT_CB_WhatsApp_Registration::OPTION]['token_sealed']='tampered';
check(TLIT_CB_WhatsApp_Registration::connection()===false,'Tampered token fails closed');
check(is_wp_error(save_wa(['enabled'=>1])),'Cannot enable unreadable token');
$options[TLIT_CB_WhatsApp_Registration::OPTION]=$healthy;
$deny_write=true;
check(is_wp_error(save_wa(['api_host'=>$host,'api_token'=>'synthetic-C','enabled'=>1])),'Storage failure reported');
check(snapshot()===$healthy,'Storage failure retains connection');
$deny_write=false;$wpdb->fail_queue=true;
check(is_wp_error(save_wa(['remove_connection'=>1])),'Failed cancellation prevents disconnect');
check(snapshot()===$healthy,'Failed disconnect preserves settings');
$wpdb->fail_queue=false;
check(save_wa(['enabled'=>1,'remove_connection'=>1])===true,'Disconnect forces off');
check(!snapshot()['enabled']&&snapshot()['token_sealed']===''&&snapshot()['api_host']==='','Disconnect removes credentials');
check(in_array('tlit_cb_whatsapp_send',$cleared,true)&&in_array('tlit_cb_whatsapp_sweep',$cleared,true),'Disconnect clears cron hooks');
check(TLIT_CB_WhatsApp_Registration::connection()===false,'Disconnected worker cannot send');
check(save_wa(['api_host'=>$host,'api_token'=>'synthetic-local'])===true,'Save connection while disabled');
putenv('TLIT_WATI_API_HOST=https://eu-api.wati.io');
check(TLIT_CB_WhatsApp_Registration::connection()===false,'Partial server configuration cannot mix with saved token');
putenv('TLIT_WATI_API_TOKEN=synthetic-server');
check(TLIT_CB_WhatsApp_Registration::connection()===['host'=>'https://eu-api.wati.io','token'=>'synthetic-server'],'Server pair takes precedence');
check(is_wp_error(save_wa(['api_host'=>$host,'api_token'=>'synthetic-ignored'])),'Reject edits to server-managed connection');
ob_start();TLIT_CB_WhatsApp_Registration::render();$managed=ob_get_clean();
check(!str_contains($managed,'name="api_token"')&&!str_contains($managed,'synthetic-server'),'Managed credentials cannot be displayed or edited');
check(save_wa(['enabled'=>1])===true,'Server configuration still enables');
putenv('TLIT_WATI_API_HOST');putenv('TLIT_WATI_API_TOKEN');
foreach([['admin'=>false,'method'=>'POST','nonce'=>true],['admin'=>true,'method'=>'GET','nonce'=>true],['admin'=>true,'method'=>'POST','nonce'=>false]] as $case){
    $before=snapshot();$admin=$case['admin'];$nonce=$case['nonce'];$_SERVER['REQUEST_METHOD']=$case['method'];
    try{TLIT_CB_WhatsApp_Registration::save();throw new LogicException('Missing permission check');}
    catch(LogicException $e){throw $e;}catch(RuntimeException $e){check(snapshot()===$before,'Denied request never changes credentials');}
}
$admin=true;$nonce=true;
function copy_result(){try{TLIT_CB_WhatsApp_Registration::copy_token();}catch(RuntimeException $e){return $e->getMessage();}return '';}
$_SERVER['REQUEST_METHOD']='POST';
check(save_wa(['api_host'=>$host,'api_token'=>'synthetic-copy'])===true,'Save token for copy checks');
ob_start();TLIT_CB_WhatsApp_Registration::render();$page=ob_get_clean();
check(str_contains($page,'id="tlit-wa-copy"')&&!str_contains($page,'synthetic-copy'),'Page offers Copy without containing the token');
check(copy_result()==='token synthetic-copy','Administrator can copy the saved token');
foreach([[false,'POST',true],[true,'GET',true],[true,'POST',false]] as [$admin,$method,$nonce]){$_SERVER['REQUEST_METHOD']=$method;check(copy_result()==='json 403','Copy refused without permission');}
$admin=true;$nonce=true;$_SERVER['REQUEST_METHOD']='POST';
putenv('TLIT_WATI_API_HOST=https://eu-api.wati.io');putenv('TLIT_WATI_API_TOKEN=synthetic-server');
check(copy_result()==='json 404','Server-managed token is never returned');
putenv('TLIT_WATI_API_HOST');putenv('TLIT_WATI_API_TOKEN');
check($http===0,'Saving and rendering never send HTTP');
echo "WhatsApp connection settings checks passed ($checks assertions).\n";
