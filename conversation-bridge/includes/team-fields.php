<?php
if (!defined('ABSPATH')) { exit; }

/** Presentation aliases only: stored answers and tracking are never removed. */
trait TLIT_CB_Team_Fields {
    public static function learner_fields($row, $data, $chat, $variant) {
        $details=is_array($data['details']??null)?$data['details']:array();
        $fields=array('Course'=>TLIT_LP_Leads::course_name($variant),
            'Language'=>$chat?($row['language']??''):($details['preferred_language']??''),
            'Enquiry'=>$chat?'Chatbot conversation':(TLIT_LP_Leads::labels()[$row['source']]??$row['source']),
            'Brochure'=>($chat?!empty($row['has_brochure']):(!empty($data['brochure_downloaded'])||!empty($details['brochure_name'])))?'Requested / downloaded':'Not recorded');
        $consumed=array('preferred_language','brochure_name','brochure_requested','student_status','start_timeline','main_question','preferred_call_time','phone_verification','goal','status','timeline','question');
        if(!$chat&&$variant==='oracle_financials') {
            $fields=array_merge($fields,tlit_financials_bant_fields($details));
            $consumed=array_merge($consumed,array('bant_need','bant_timeline','bant_budget','bant_authority','fin_english','fin_investment','fin_attendance','fin_state'));
        }
        if(!$chat&&$variant==='oracle_scm') {
            $fields=array_merge($fields,TLIT_LP_Leads::scm_fields($details));
            $consumed=array_merge($consumed,array('target_package','highest_qualification','coding_comfort','enrollment_decision','training_budget','terms_accepted'));
        }
        if(!$chat) {
            $fields=array_merge($fields,array('Mobile verification'=>$details['phone_verification']??(!empty($row['otp_verified'])?'OTP verified':'Not verified'),
                'Current profile'=>($data['status']??'')?:($details['student_status']??''),
                'Joining timeline'=>($data['timeline']??'')?:($details['start_timeline']??''),
                'Question or interest'=>($data['question']??'')?:($details['main_question']??''),
                'Preferred time to call'=>$details['preferred_call_time']??''));
            $extras=TLIT_Attribution::answers(array_diff_key($details,array_flip($consumed)));
            $seen=array();foreach(array_keys($fields) as $label) { $seen[strtolower(preg_replace('/[^a-z0-9]/i','',$label))]=true; }
            foreach($extras as $label=>$value) {
                $key=strtolower(preg_replace('/[^a-z0-9]/i','',$label));
                if($value!==''&&!isset($seen[$key])) { $fields[$label]=$value;$seen[$key]=true; }
            }
        }
        return array_filter($fields,static function($value) { return is_scalar($value)&&(string)$value!==''; });
    }

    public static function attribution_fields($tracking, $source_url) {
        $fields=array('Submitted from'=>TLIT_LP_Leads::url($source_url)?:'Not recorded');
        $groups=array('fb_campaign'=>'campaign_name','fb_ad'=>'ad_name','fb_adset_name'=>'adset_name','fb_adset_id'=>'adset_id');
        $labels=array('fbp'=>'Meta browser ID','fbc'=>'Meta click cookie','gclid'=>'Google click ID','gbraid'=>'Google GBRAID','wbraid'=>'Google WBRAID','fbclid'=>'Meta click ID',
            'ga_client_id'=>'Analytics client ID','session_id'=>'Analytics session ID','utm_id'=>'UTM ID','adset_name'=>'Ad set / ad group name');
        $normalized=TLIT_Attribution::normalize(array('tracking'=>$tracking));
        foreach($normalized as $key=>$value) {
            if($value==='') { continue; }
            if(isset($groups[$key])&&($normalized[$groups[$key]]??'')===$value) { continue; }
            $label=$labels[$key]??ucwords(str_replace('_',' ',$key));
            $label=preg_replace('/^Utm /','UTM ',$label);
            $fields[$label]=$value;
        }
        if(count($fields)===1) { $fields['Campaign details']='Not recorded'; }
        return $fields;
    }
}
