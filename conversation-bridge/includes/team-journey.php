<?php
if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__,2).'/landing-page-leads/journey.php';

/** The lead page's view of the Financials form: each question with its answer, then on-page behaviour. */
trait TLIT_CB_Team_Journey {
    private static function form_questions() {
        return array('student_status'=>'What is your current professional status?','goal'=>'Why do you want to learn Oracle Fusion Financials?','fin_english'=>'Can you speak and understand English?','fin_investment'=>'The demo is free, but the complete course is paid. Are you willing to invest in the training?','fin_attendance'=>'Can you attend the upcoming live demo?');
    }
    private static function form_answers($row,$data) {
        $values=is_array($data['values']??null)?$data['values']:array();
        $answers=array_merge($values,is_array($data['details']??null)?$data['details']:array());
        $answers['goal']=($data['goal']??'')?:($values['goal']??'');
        // Leads captured by the earlier form have different questions.
        return isset($answers['fin_english'])?$answers:null;
    }
    private static function form_panel($row,$answers) {
        echo '<section class="team-panel"><div class="team-panel-head"><h2>Form answers</h2><span>As filled on the page</span></div><div class="team-panel-body"><ol class="team-questions">';
        foreach (self::form_questions() as $key=>$question) {
            $answer=(string)($answers[$key]??'');
            echo '<li><p>'.esc_html($question).'</p><strong>'.esc_html($answer!==''?$answer:'Not answered').'</strong></li>';
        }
        echo '</ol><h3 class="team-subhead">Contact information</h3>';
        self::fields(array('Full Name'=>$row['name']??'','WhatsApp Number'=>$row['phone']??'','Email Address'=>$row['email']??'','State'=>$answers['fin_state']??''));
        echo '</div></section>';
    }
    private static function duration($seconds) { $s=(int)$seconds; return $s<60?$s.' sec':intdiv($s,60).' min '.($s%60).' sec'; }
    private static function bars($rows) {
        $max=max(1,max(array_values($rows)));
        echo '<ul class="team-bars">';
        foreach ($rows as $label=>$seconds) {
            // SVG width, because this page's security policy blocks inline styles.
            echo '<li><span>'.esc_html($label).'</span><svg viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true"><rect class="team-bar-bg" width="100" height="8"/><rect class="team-bar-fill" width="'.(int)round($seconds/$max*100).'" height="8"/></svg><b>'.esc_html(self::duration($seconds)).'</b></li>';
        }
        echo '</ul>';
    }
    private static function event_label($code) {
        $places=tlit_journey_sections()+array('header'=>'Top bar','bar'=>'Bottom bar');
        $parts=explode(':',$code);
        if ($parts[0]==='cta') return 'Pressed '.($parts[1]==='call'?'“Get a call back / course details”':'“Register / explore training”').' in '.($places[$parts[2]]??$parts[2]);
        if ($parts[0]==='step') return 'Reached form step '.$parts[1];
        if ($parts[0]==='faq') return 'Opened FAQ '.$parts[1];
        $labels=array('start'=>'Started the form','back'=>'Went back a step','blocked'=>'Chose an answer that cannot register','otp'=>'Asked for the SMS code','submit'=>'Submitted the form','popup_close'=>'Closed the popup');
        return $labels[$code]??$code;
    }
    private static function journey_panel($journey) {
        $journey=tlit_journey_clean($journey);
        echo '<section class="team-panel"><div class="team-panel-head"><h2>Behaviour on the page</h2><span>'.esc_html($journey['device']??'').'</span></div><div class="team-panel-body">';
        if (!$journey) { echo '<p class="team-help">Nothing was recorded for this lead.</p></div></section>'; return; }
        $presses=count(array_filter($journey['events'],static function($e) { return str_starts_with($e[1],'cta:'); }));
        echo '<ul class="team-stats"><li><b>'.esc_html(self::duration($journey['seconds'])).'</b><span>Active on page</span></li><li><b>'.(int)$journey['scroll'].'%</b><span>Furthest scroll</span></li><li><b>'.(int)$presses.'</b><span>Buttons pressed</span></li></ul>';
        if ($journey['sections']) {
            $rows=array(); foreach (tlit_journey_sections() as $key=>$label) if (isset($journey['sections'][$key])) $rows[$label]=$journey['sections'][$key];
            echo '<h3 class="team-subhead">Where the time went</h3>'; self::bars($rows);
        }
        if (array_sum($journey['steps'])) {
            $names=array('Status','Goal','English','Course fee','Demo','Contact details','SMS code'); $rows=array();
            foreach ($journey['steps'] as $i=>$seconds) $rows[$names[$i]]=$seconds;
            echo '<h3 class="team-subhead">Time on each form step</h3>'; self::bars($rows);
        }
        if ($journey['events']) {
            echo '<h3 class="team-subhead">What they did, in order</h3><ol class="team-timeline">';
            foreach ($journey['events'] as $event) echo '<li><time>'.esc_html(sprintf('%d:%02d',intdiv($event[0],60),$event[0]%60)).'</time><span>'.esc_html(self::event_label($event[1])).'</span></li>';
            echo '</ol>';
        }
        echo '</div></section>';
    }
}
