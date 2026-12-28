<?php
/** On-page behaviour sent with a registration: timings and button names only, never answers or contact details. */
if (!defined('ABSPATH')) exit;
function tlit_journey_sections() { return array('hero'=>'Headline and form','popup'=>'Popup form','numbers'=>'Placement numbers','trainers'=>'Trainers','companies'=>'Hiring companies','reviews'=>'Reviews','certificate'=>'Certificate','faq'=>'FAQs','footer'=>'Footer'); }
function tlit_journey_clean($raw) {
    if (!is_array($raw)) return null;
    $int=static function($v,$max) { return max(0,min($max,is_numeric($v)?(int)$v:0)); };
    $sections=array(); foreach (array_keys(tlit_journey_sections()) as $key) { $seconds=$int($raw['sections'][$key]??0,86400); if ($seconds) $sections[$key]=$seconds; }
    $steps=array(); foreach (is_array($raw['steps']??null)?array_slice($raw['steps'],0,7):array() as $value) $steps[]=$int($value,86400);
    $events=array();
    foreach (is_array($raw['events']??null)?array_slice($raw['events'],0,60):array() as $event) {
        if (!is_array($event) || !is_string($event[1]??null)) continue;
        if (!preg_match('/^(start|back|blocked|otp|submit|popup_close|step:[1-7]|faq:([1-9]|10)|cta:(call|demo):(header|hero|numbers|trainers|companies|reviews|certificate|faq|footer|bar))$/D',$event[1])) continue;
        $events[]=array($int($event[0]??0,86400),$event[1]);
    }
    $device=in_array($raw['device']??'',array('Mobile','Tablet','Desktop'),true)?$raw['device']:'';
    return array('device'=>$device,'seconds'=>$int($raw['seconds']??0,86400),'scroll'=>$int($raw['scroll']??0,100),'sections'=>$sections,'steps'=>$steps,'events'=>$events);
}
