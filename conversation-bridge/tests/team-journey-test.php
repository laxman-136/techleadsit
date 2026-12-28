<?php
/** The private lead page shows the Financials answers question by question, with behaviour. No DB or network. */
if(PHP_SAPI!=='cli') { http_response_code(404);exit; }
ob_start();require __DIR__.'/team-view-test.php';ob_end_clean();
$data=['goal'=>'To start my career in IT','status'=>'Student','details'=>['student_status'=>'Student','fin_english'=>'Yes, comfortably','fin_investment'=>'Yes, I prefer EMI options','fin_attendance'=>'Yes, I will attend','fin_state'=>'Telangana','phone_verification'=>'OTP verified'],
 'tracking'=>['utm_source'=>'google'],
 'journey'=>['device'=>'Mobile','seconds'=>205,'scroll'=>82,'sections'=>['hero'=>40,'popup'=>95,'trainers'=>18,'companies'=>9,'reviews'=>27,'certificate'=>12,'faq'=>4],'steps'=>[9,14,6,31,8,42,25],'events'=>[[22,'cta:demo:hero'],[30,'start'],[31,'step:2'],[45,'step:3'],[52,'step:4'],[83,'step:5'],[91,'step:6'],[133,'otp'],[158,'submit']]]];
$row=array_merge($row,['name'=>'Sample Learner','phone'=>'+919000000000','email'=>'sample@example.invalid','page_variant'=>'oracle_financials','submission_url'=>'https://example.invalid/oracle-fusion-financials-course-online','advisor_note'=>'','lead_status'=>'new','payload'=>json_encode($data)]);
ob_start();TLIT_CB_Team_View::detail($grant,$row,$session,'https://example.invalid/private-lead','',false);$page=ob_get_clean();
private_view_check(str_contains($page,'Form answers')&&str_contains($page,'Can you speak and understand English?')&&substr_count($page,'Yes, I prefer EMI options')===1,'Each answer appears once under its question.');
private_view_check(str_contains($page,'Behaviour on the page')&&str_contains($page,'3 min 25 sec')&&str_contains($page,'Time on each form step')&&!str_contains($page,'style='),'Behaviour is drawn without inline styles.');
if(getenv('TEAM_PREVIEW')) { file_put_contents(getenv('TEAM_PREVIEW'),$page); }
unset($data['journey']);$row['payload']=json_encode($data);
ob_start();TLIT_CB_Team_View::detail($grant,$row,$session,'https://example.invalid/private-lead','',false);$page=ob_get_clean();
private_view_check(str_contains($page,'Nothing was recorded for this lead.'),'Earlier leads say so.');
private_view_check(str_contains($page,'<option value="Padma Teja"')&&str_contains($page,'<option value="Ramya"')&&str_contains($page,'>Sync to TeleCRM</button>'),'Counsellor dropdown and sync button.');
echo "PASS: Financials answers and behaviour on the private lead page.\n";
