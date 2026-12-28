<?php
/** No WordPress admin shell, tracking scripts or cross-lead navigation on the team page. */
if (!defined('ABSPATH')) { exit; }

require_once __DIR__.'/team-fields.php';
require_once __DIR__.'/team-journey.php';
final class TLIT_CB_Team_View {
    use TLIT_CB_Team_Fields;
    use TLIT_CB_Team_Journey;
    private static $sync_assets=false;
    private static function start($title,$sync=false) {
        self::$sync_assets=$sync;
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><title>'.esc_html($title).' · Tech Leads IT</title>';
        if($sync) { echo '<link rel="stylesheet" href="'.esc_url(TLIT_CB_URL.'../landing-page-leads/sync-feedback.css?v=1.0.0').'">'; }
        echo '<link rel="stylesheet" href="'.esc_url(TLIT_CB_URL.'assets/team.css?v=4').'"></head><body class="team-page lp-workspace"><header class="team-brand"><img class="team-brand-mark" src="'.esc_url(TLIT_CB_URL.'assets/tech-leads-it-mark.png').'" alt="" width="44" height="44"><strong>Tech Leads IT</strong><span>Conversation Bridge</span></header><main class="team-main">';
    }
    private static function end() {
        echo '</main><footer class="team-footer">Private team workspace <span>All times shown in IST</span></footer>';
        if(self::$sync_assets) {
            require dirname(__DIR__,2).'/landing-page-leads/sync-feedback.php';
            echo '<script src="'.esc_url(TLIT_CB_URL.'../landing-page-leads/sync-feedback.js?v=1.0.4').'" defer></script>';
        }
        echo '</body></html>';
    }
    private static function hidden($name, $value) { echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">'; }
    private static function message($text, $success = false) { if ($text !== '') { echo '<p class="team-alert' . ($success ? ' team-alert-success' : '') . '" role="' . ($success ? 'status' : 'alert') . '">' . esc_html($text) . '</p>'; } }
    private static function date($value) { return TLIT_LP_Leads::display_date($value); }
    private static function fields($values) {
        echo '<dl class="team-fields">';
        foreach ($values as $label => $value) {
            if (!is_scalar($value)) { continue; }
            echo '<div><dt>' . esc_html($label) . '</dt><dd>' . esc_html((string) $value !== '' ? (string) $value : 'Not provided') . '</dd></div>';
        }
        echo '</dl>';
    }

    public static function unavailable() {
        self::start('Private team access');
        echo '<section class="team-gate"><p class="team-eyebrow">PRIVATE LEAD ACCESS</p><h1>This link is unavailable.</h1><p>It may have expired or been disabled. Ask your WordPress administrator for access to this lead.</p></section>';
        self::end();
    }

    public static function reopen($url, $error) {
        self::start('Reopen a lead');
        echo '<section class="team-gate"><p class="team-eyebrow">PRIVATE LEAD ACCESS</p><h1>Reopen this lead</h1><p>Open the private link again to start a fresh session for this lead.</p>';
        self::message($error);
        echo '<a class="team-button" href="'.esc_url($url).'">Reopen lead</a><p class="team-help">This link opens only its own lead. Sessions last 30 minutes.</p></section>';
        self::end();
    }

    public static function closed($url) {
        self::start('Lead closed');
        echo '<section class="team-gate"><p class="team-eyebrow">PRIVATE LEAD ACCESS</p><h1>Lead closed</h1><p>You can close this tab or reopen the lead while its private link is valid.</p><a class="team-button" href="'.esc_url($url).'">Reopen lead</a></section>';
        self::end();
    }

    public static function detail($grant, $row, $session, $url, $error, $saved, $claimed = false) {
        $chat = $grant['entity_type'] === 'chatbot';
        $dropoff = $grant['entity_type'] === 'dropoff';
        $kind = $dropoff ? 'FORM DROP-OFF' : ($chat ? 'CHATBOT ENQUIRY' : 'LANDING PAGE LEAD');
        $data = $chat ? array() : TLIT_LP_Leads::read_payload($row);
        $linked = $chat ? TLIT_CB_Qualification::lead($row) : ($dropoff && empty($row['id']) ? null : (object) $row);
        $status = $linked ? $linked->lead_status : ($row['qualification_status'] ?? 'new');
        $note = $linked ? $linked->advisor_note : ($row['qualification_note'] ?? '');
        $linked_data=$linked?(json_decode($linked->payload,true)?:array()):array();
        $reviewer=$linked_data['team_review']['reviewer']??'';
        if (($linked_data['team_review']['remarks_mode']??'')!=='call_notes_only' && preg_match('/^\[Team Bridge(?: — ([^\]\r\n]*))?\]\r?\n/', $note, $prefix)) {
            $reviewer = $prefix[1] ?? ''; $note = substr($note, strlen($prefix[0]));
        }
        $statuses = TLIT_CB_Qualification::statuses();
        $tracking = $chat ? (json_decode($row['tracking_json'], true) ?: array()) : ($data['tracking'] ?? array());
        $analysis = $chat ? (json_decode($row['goal_analysis_json'] ?? '{}', true) ?: array()) : array();
        $goal = $analysis['summary'] ?? ($chat ? ($row['goal'] ?? '') : ($data['goal'] ?? ''));
        $source_url = $chat ? $row['source_url'] : $row['submission_url'];
        $variant = $chat ? TLIT_LP_Leads::variant('', $source_url) : $row['page_variant'];
        self::start('Lead ' . $grant['identity_key'],true);
        echo '<div class="team-page-top"><div><p class="team-eyebrow">' . esc_html($grant['identity_key']) . ' / ' . $kind . '</p><h1>' . esc_html($row['name'] ?: 'Course enquiry') . '</h1><p>Received ' . esc_html(self::date($row['created_at'])) . '</p></div><form method="post" action="' . esc_url($url) . '">';
        self::hidden('operation', 'logout'); self::hidden('csrf', $session['csrf']);
        echo '<button class="team-button team-button-secondary" type="submit">Close lead</button></form></div>';
        self::message($error); self::message($saved ? 'Review saved. The latest TeleCRM result is shown below.' : '', true);
        self::message($claimed ? 'This lead is now assigned to you. TeleCRM was not changed.' : '', true);
        echo '<div class="team-contact-bar"><a href="' . esc_url('tel:' . $row['phone']) . '">' . esc_html($row['phone'] ?: 'Mobile not provided') . '</a>';
        if (!empty($row['email'])) { echo '<a href="' . esc_url('mailto:' . $row['email']) . '">' . esc_html($row['email']) . '</a>'; }
        echo '<span class="team-tag" data-lp-current-qualification>' . esc_html($statuses[$status] ?? 'New') . '</span></div><nav class="team-mobile-nav" aria-label="Lead sections"><a href="#team-review">Review &amp; sync</a><a href="#team-context">Learner details</a></nav><div class="team-layout">';
        ob_start();
        echo '<div class="team-content" id="team-context">';
        $answers=(!$chat&&$variant==='oracle_financials')?self::form_answers($row,$data):null;
        if($answers!==null) { self::form_panel($row,$answers);self::journey_panel($data['journey']??null); }
        echo '<section class="team-panel"><div class="team-panel-head"><h2>Learner context</h2><span>' . esc_html(strtoupper($variant)) . '</span></div><div class="team-panel-body"><div class="team-goal"><p class="team-eyebrow">LEARNING GOAL</p><h3>' . esc_html($goal ?: 'More context needed to identify a learning goal.') . '</h3>';
        if (!empty($analysis['evidence'])) { echo '<p>Based on: “' . esc_html($analysis['evidence']) . '”</p>'; }
        echo '</div>';
        $context=self::learner_fields($row,$data,$chat,$variant);
        // Already shown, question by question, under Form answers.
        if($answers!==null) { unset($context['Current profile'],$context['Demo attendance'],$context['Course investment'],$context['English'],$context['State']); }
        self::fields($context);
        echo '</div></section>';
        if ($chat) {
            $messages = TLIT_CB_Store::messages((int) $grant['entity_id']); $failed = TLIT_CB_Store::read_error();
            echo '<section class="team-panel"><div class="team-panel-head"><h2>Conversation</h2><span>' . ($failed ? 'Unavailable' : count($messages) . ' messages') . '</span></div><div class="team-transcript">';
            if ($failed) { self::message('The conversation could not be loaded. Please reload this page.'); }
            elseif (!$messages) { echo '<p class="team-help">No messages have been saved yet.</p>'; }
            foreach ($messages as $message) {
                $visitor = $message['role'] === 'visitor';
                echo '<article class="team-message' . ($visitor ? ' team-message-visitor' : '') . '"><div class="team-message-label"><strong>' . esc_html($visitor ? ($row['name'] ?: 'Visitor') : ($message['role'] === 'assistant' ? 'Lakshmi' : 'Conversation event')) . '</strong><time>' . esc_html(self::date($message['created_at'])) . '</time></div><p>' . esc_html($message['content']) . '</p></article>';
            }
            echo '</div></section>';
        }
        echo '<details class="team-panel team-attribution"><summary>Page and campaign details</summary><div class="team-panel-body">';
        $fields=self::attribution_fields($tracking,$source_url);
        self::fields($fields); echo '</div></details></div>';
        $context_html=ob_get_clean();
        echo '<aside class="team-review" id="team-review">';
        $sync=$linked?TLIT_LP_Leads::review_result($linked):array('state'=>'local','badge_status'=>'pending','crm_label'=>'Saved in Bridge','message'=>'Waiting for a counsellor review.','updated_label'=>'','telecrm_status'=>'');
        echo '<section class="team-panel team-review-panel"><div class="team-panel-head"><h2>Counsellor review</h2><span>One save</span></div><div class="team-panel-body"><p class="team-help">Contact the learner, then save the next step.</p><form method="post" action="'.esc_url($url).'" data-lp-review-form data-lp-team-review data-ajax-url="'.esc_url($url).'">';
        self::hidden('operation','review');self::hidden('csrf',$session['csrf']);
        echo '<label for="team-reviewer">Counsellor name <span>(optional)</span></label><select id="team-reviewer" name="reviewer"><option value="">Select counsellor</option>';
        $counsellors=array('Padma Teja','Ramya');
        // Keep a name typed before this list existed, so saving does not erase it.
        if($reviewer!==''&&!in_array($reviewer,$counsellors,true)) { $counsellors[]=$reviewer; }
        foreach($counsellors as $name) { echo '<option value="'.esc_attr($name).'"'.selected($reviewer,$name,false).'>'.esc_html($name).'</option>'; }
        echo '</select><label for="team-status">Lead qualification</label><select id="team-status" name="lead_status" required>';
        foreach($statuses as $value=>$label) { echo '<option value="'.esc_attr($value).'"'.selected($status,$value,false).'>'.esc_html($label).'</option>'; }
        echo '</select><label for="team-note">Call notes</label><textarea id="team-note" name="note" rows="6" maxlength="4000" aria-describedby="lp-notes-help" placeholder="What did you discuss? What should happen next?">'.esc_textarea($note).'</textarea><p id="lp-notes-help" class="team-help">Saving sends only your call notes to TeleCRM Remarks.</p><p class="team-review-rule"><strong>New and Junk stay in Bridge.</strong> Other qualifications update this lead in TeleCRM.</p><button class="team-button" type="submit">Sync to TeleCRM</button></form></div></section>';
        echo '<section class="team-panel lp-sync-panel"><div class="team-panel-head"><h2>TeleCRM sync</h2></div><div class="team-panel-body"><span class="lp-badge team-tag lp-badge--'.esc_attr($sync['badge_status']).'">'.esc_html($sync['crm_label']).'</span><p class="team-help" data-lp-sync-message>'.esc_html($sync['message']).'</p><p class="team-help" data-lp-sync-updated'.($sync['updated_label']===''?' hidden':'').'>Last update: '.esc_html($sync['updated_label']).'</p><p class="team-help" data-lp-target-status'.($sync['telecrm_status']===''?' hidden':'').'>TeleCRM status: <strong>'.esc_html($sync['telecrm_status']).'</strong></p><p class="team-help" data-lp-sync-refresh'.(in_array($sync['state'],array('sending','uncertain'),true)?'':' hidden').'><a href="'.esc_url($url).'">Refresh delivery status</a></p></div></section>';
        if (class_exists('TLIT_CB_Lead_Ops') && (!$dropoff || $linked)) {
            $ops=TLIT_CB_Lead_Ops::state(TLIT_CB_Lead_Ops::reference($grant['entity_type'],$grant['entity_id']));$members=TLIT_CB_Lead_Ops::members();
            echo '<section class="team-panel"><div class="team-panel-head"><h2>Lead ownership</h2></div><div class="team-panel-body"><h3>'.esc_html($ops['owner_name']?:'Unassigned').'</h3>';
            if ($ops['owner_key']!=='') { echo '<p class="team-help">Assigned by '.esc_html($ops['assigned_by']).' · '.esc_html(self::date($ops['assigned_at'])).'</p>'; }
            elseif ($members) {
                echo '<p class="team-help">Opening this lead does not assign it. Select your name to take responsibility.</p><form method="post" action="'.esc_url($url).'">';self::hidden('operation','claim');self::hidden('csrf',$session['csrf']);self::hidden('version',(string)$ops['version']);
                echo '<label for="team-member">Your name</label><select id="team-member" name="member" required><option value="">Select your name</option>';
                foreach ($members as $key=>$name) { echo '<option value="'.esc_attr($key).'">'.esc_html($name).'</option>'; }
                echo '</select><p class="team-help">Your selected name is self-reported.</p><button class="team-button" type="submit">Take this lead</button></form>';
            } else { echo '<p class="team-help">No owner selected. An administrator can add counsellors and assign this lead in the Bridge dashboard.</p>'; }
            echo '</div></section>';
        }
        echo '<p class="team-access-note">This access is limited to '.esc_html($grant['identity_key']).'.<br>Link expires '.esc_html(self::date($grant['expires_at'])).'.</p></aside>'.$context_html.'</div>';
        self::end();
    }
}
