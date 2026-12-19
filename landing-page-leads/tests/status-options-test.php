<?php
/** Offline dropdown and payload contract. No sync method or network request is called. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/run_test.php';
require_once dirname(__DIR__).'/admin.php';
function selected($value, $current, $echo = false) { return $value === $current ? ' selected="selected"' : ''; }
function esc_textarea($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function status_check($ok, $message) { if (!$ok) { throw new RuntimeException($message); } }
function wp_remote_post() { throw new RuntimeException('Network requests are forbidden in this test.'); }

$expected = array(
    'new'=>'New', 'junk'=>'Junk Lead',
    'demo_interested'=>'Interested to join the Demo', 'intended_to_join'=>'Potential Lead 100',
    'demo_attended'=>'Demo Attended', 'next_batch'=>'Looking for Next batch',
    'call_not_answered'=>'Call not answered and Shared the Data',
    'number_email'=>'Number is not working and sent an email',
    'wrong_number'=>'Wrong Number &Number Not working', 'different_course'=>'Different Course',
    'not_interested'=>'Not Interested', 'potential'=>'50 % Potential',
    'below_50_potential'=>'below 50 % Potential', 'high_potential'=>'60-80 Potential',
    'become_trainer'=>'Become Trainer', 'different_requirement'=>'Different Requirement',
    'enrolled'=>'Enrolled', 'lost'=>'Lost',
);
status_check(TLIT_LP_Leads::statuses() === $expected, 'The original 18 stored keys, labels and order must be preserved.');
require_once dirname(__DIR__, 2).'/conversation-bridge/includes/qualification.php';
status_check(TLIT_CB_Qualification::statuses() === $expected, 'Chatbot and private team reviews must use the same 18 statuses.');
status_check(TLIT_LP_Leads::crm_statuses() === array_diff_key($expected, array_flip(array('new','junk'))), 'Exactly New and Junk Lead must be excluded from CRM delivery.');

foreach (array_keys($expected) as $current) {
    ob_start(); TLIT_LP_Admin::qualification_field($current); $html = ob_get_clean();
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $options = $xpath->query('//select[@name="lead_status"]/option'); $actual = array();
    foreach ($options as $option) {
        status_check(!$option->hasAttribute('disabled') && !$option->hasAttribute('hidden'), 'A valid status must remain selectable.');
        $actual[$option->getAttribute('value')] = $option->textContent;
    }
    status_check($options->length === 18 && $actual === $expected, 'The real review field must render all 18 original choices.');
    $selection = $xpath->query('//select[@name="lead_status"]/option[@selected]');
    status_check($selection->length === 1 && $selection->item(0)->getAttribute('value') === $current, 'The saved '.$current.' status must remain selected.');
    status_check(str_contains($html, '18 lead statuses available.'), 'The option count must be visible below the dropdown.');

    $call_notes = "Spoke with learner about fees & batch timing.\nFollow up tomorrow — learner is interested.";
    ob_start(); TLIT_LP_Admin::call_notes_field($call_notes, $current); $notes_html = ob_get_clean();
    $notes_dom = new DOMDocument(); $notes_dom->loadHTML('<?xml encoding="UTF-8"><html><body>'.$notes_html.'</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
    $notes_xpath = new DOMXPath($notes_dom);
    $notes_input = $notes_xpath->query('//textarea[@name="note"]');
    status_check($notes_input->length === 1 && $notes_input->item(0)->textContent === $call_notes, 'Call notes must reload intact, including newlines and special characters.');
    $save_button = $notes_xpath->query('//button[@type="submit"]');
    status_check($save_button->length === 1 && $notes_xpath->query('//button[@name="sync_call_notes"]')->length === 0, 'The review form must have one combined save action.');
    $button_text = in_array($current, array('new','junk'), true) ? 'Save review' : 'Save review & sync lead';
    status_check($save_button->item(0)->textContent === $button_text, 'The single button must accurately describe local-only and sync-eligible reviews.');

    $row = (object) array('id'=>123, 'name'=>'Offline status QA', 'phone'=>'+447700900123',
        'email'=>'offline-status@example.invalid', 'source'=>'general', 'page_variant'=>'oracle_financials',
        'submission_url'=>'https://example.invalid/course/', 'lead_status'=>$current, 'advisor_note'=>$call_notes,
        'otp_verified'=>false, 'created_at'=>'2026-11-27 04:30:00', 'payload'=>json_encode(array('goal'=>'Course enquiry')),
        'crm_status'=>'pending','crm_message'=>'','crm_updated'=>'','crm_synced_revision'=>'','crm_payload'=>'');
    $payload = TLIT_LP_Leads::crm_payload($row); $fields = $payload['fields'];
    if (in_array($current, array('new','junk'), true)) {
        status_check(!array_key_exists('status', $fields), 'New and Junk must not produce a CRM status.');
    } else {
        status_check(($fields['status'] ?? '') === $expected[$current], 'The '.$current.' payload must use the exact original TeleCRM label.');
    }
    status_check($fields['phone'] === $row->phone && $fields['course'] === 'Oracle Fusion Financials', 'Changing status must retain the lead identity and course.');
    status_check(str_contains($fields['remarks'], 'Counsellor qualification: '.$expected[$current]), 'Remarks must retain the selected status.');
    status_check($fields['remarks'] === $fields['Remarks'] && str_starts_with($fields['remarks'], "Call notes:\n".$call_notes."\n\nLanding Page Leads"), 'Call notes must be first in both Remarks aliases, ahead of the long context.');
    status_check(str_contains($payload['actions'][0]['text'], $call_notes), 'The existing system note must retain the call notes too.');
    $row->crm_status='sent';
    $row->crm_payload=wp_json_encode(TLIT_LP_Leads::crm_payload($row,false));
    $row->crm_synced_revision=hash('sha256',$row->crm_payload);
    $held=in_array($current,array('new','junk'),true);
    status_check(TLIT_LP_Leads::review_result($row)['state']===($held?'local':'synced'), 'Previously accepted Remarks must still be recognised after the presentation update.');
    $row->advisor_note.="\nLatest note not yet delivered.";
    status_check(TLIT_LP_Leads::review_result($row)['state']===($held?'local':'pending'), 'An old success must never confirm newly edited notes.');
    $row->crm_payload=wp_json_encode(TLIT_LP_Leads::crm_payload($row));
    $row->crm_synced_revision=hash('sha256',$row->crm_payload);
    status_check(TLIT_LP_Leads::review_result($row)['state']===($held?'local':'synced'), 'Only the accepted current payload can produce a sync success.');
    $row->crm_status='uncertain';
    status_check(TLIT_LP_Leads::review_result($row)['state']===($held?'local':'uncertain'), 'An uncertain response must never produce a sync success.');
    foreach (array_keys($fields) as $key) {
        status_check(!preg_match('/enrol|enroll|payment|paid|receipt|fee/i', $key), 'Status review must not populate manual enrolment or payment fields.');
    }
}
ob_start(); TLIT_LP_Admin::qualification_field('invalid_status'); $unknown = ob_get_clean();
status_check(str_contains($unknown, '<option value="" disabled selected>Choose qualification</option>'), 'An unknown legacy status must require an explicit choice.');
// Year-End Sale: label in the TeleCRM remarks, Enrolled status, and the lead panel buttons.
function wp_nonce_field() {}
$GLOBALS['test_options']['tlit_sale_leads']=array('telecrm'=>1,'label'=>'Year End Sale');
$sale_row=(object) array('id'=>321,'name'=>'Sale QA','phone'=>'+919123456789','email'=>'sale@example.invalid','source'=>'general',
    'page_variant'=>'oracle_scm','submission_url'=>'https://example.invalid/oracle-fusion-courses-year-end-sale/','lead_status'=>'enrolled',
    'advisor_note'=>'Year-end sale: marked paid by QA','otp_verified'=>false,'created_at'=>'2026-12-19 04:30:00','payload'=>json_encode(array('goal'=>'')),
    'crm_status'=>'pending','crm_message'=>'','crm_updated'=>'','crm_synced_revision'=>'','crm_payload'=>'');
$sale_payload=TLIT_LP_Leads::crm_payload($sale_row);
status_check(str_contains($sale_payload['actions'][0]['text'],'Year End Sale lead — payment confirmed') && $sale_payload['fields']['status']==='Enrolled' && $sale_payload['fields']['Mode of Training']==='Self-paced training', 'Paid Year-End Sale lead is pushed as Enrolled with the sale label and self-paced training.');
$plain_row=clone $sale_row; $plain_row->submission_url='https://example.invalid/course/';
status_check(!str_contains(TLIT_LP_Leads::crm_payload($plain_row)['actions'][0]['text'],'payment confirmed'), 'Other pages never get the Year-End Sale label.');
$panel=new ReflectionMethod('TLIT_LP_Admin','sale_panel'); $panel->setAccessible(true);
$render=function($row) use ($panel) { ob_start(); $panel->invoke(null,$row,TLIT_LP_Leads::review_result($row)); return ob_get_clean(); };
$html=$render($sale_row);
status_check(str_contains($html,'value="sale_push"') && !str_contains($html,'value="sale_paid"') && str_contains($html,'>Push to TeleCRM<') && !str_contains($html,'disabled'), 'A paid lead shows an enabled Push to TeleCRM button.');
$GLOBALS['test_options']['tlit_sale_leads']['telecrm']=0;
status_check(str_contains($render($sale_row),'disabled'), 'Push is disabled while the switch is off.');
$new_row=clone $sale_row; $new_row->lead_status='new';
$html=$render($new_row);
status_check(str_contains($html,'value="sale_paid"') && !str_contains($html,'value="sale_push"'), 'A new lead shows Mark as paid and no push button.');
$sent_row=clone $sale_row; $sent_row->crm_status='sent'; $sent_row->crm_payload=wp_json_encode(TLIT_LP_Leads::crm_payload($sent_row)); $sent_row->crm_synced_revision=hash('sha256',$sent_row->crm_payload);
$html=$render($sent_row);
status_check(str_contains($html,'Pushed to TeleCRM') && !str_contains($html,'value="sale_push"') && !str_contains($html,'value="sale_unpaid"'), 'A pushed lead shows its state and cannot be pushed twice or marked unpaid.');
echo "PASS: all 18 choices and note actions; notes first in Remarks; current/legacy confirmations and stale/uncertain results distinguished; New/Junk local. No network requests.\n";
