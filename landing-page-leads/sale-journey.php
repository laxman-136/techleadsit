<?php
if (!defined('ABSPATH')) { exit; }

trait TLIT_LP_Sale_Journey {
    static function sale_journey_token($id, $request_id) {
        return self::hash('sale-journey|'.(int)$id.'|'.$request_id);
    }

    static function scm_sale_journey($request) {
        global $wpdb;
        $input = self::body($request);
        $token = $input['token'] ?? null;
        $receipt = $input['receipt'] ?? null;
        if (!is_string($receipt) || !preg_match('/^LP-([1-9][0-9]{0,17})$/D', $receipt, $match)
            || !is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return self::error('Invalid journey reference.', 403);
        }
        $lead = self::get((int)$match[1]);
        if (!TLIT_CB_Self_Paced::matches($lead) || !hash_equals(self::sale_journey_token($lead->id, $lead->request_id), $token)) {
            return self::error('Invalid journey reference.', 403);
        }
        $created = strtotime($lead->created_at.' UTC');
        if (!$created || time() - $created > DAY_IN_SECONDS) {
            return self::error('The journey recording window has ended.', 410);
        }
        $events = self::sale_journey_events($input['events'] ?? null, $created);
        if (!$events) {
            return self::error('Invalid journey events.');
        }
        // Each request includes all observed steps, so a shorter request arriving late
        // cannot overwrite a newer snapshot. This write never recreates a deleted lead.
        $table = self::table();
        $saved = $wpdb->query($wpdb->prepare(
            "UPDATE $table SET sale_journey=%s WHERE id=%d AND (sale_journey IS NULL OR JSON_LENGTH(sale_journey)<%d)",
            wp_json_encode($events), $lead->id, count($events)
        ));
        return $saved === false ? self::error('The journey could not be recorded.', 503) : ['success'=>true];
    }

    static function sale_journey_events($input, $created) {
        if (!is_array($input) || !$input || count($input) > 40) { return []; }
        $choices = [
            'cta'=>null, 'form_started'=>['hero','dialog'], 'field'=>['name','phone','dial','email','course','consent'],
            'details_saved'=>[''], 'plans_viewed'=>[''], 'plan_selected'=>['essential','premium'],
            'checkout_clicked'=>['essential','premium'], 'decide_later'=>[''],
            'details_reopened'=>[''], 'enquiry_confirmed'=>[''], 'dialog_closed'=>[''],
        ];
        $saved = false;
        $events = [];
        foreach ($input as $entry) {
            if (!is_array($entry)) { return []; }
            $event = $entry['event'] ?? null;
            $value = $entry['value'] ?? null;
            $at = $entry['at'] ?? null;
            if (!is_string($event) || !array_key_exists($event, $choices) || !is_string($value) || !is_int($at)) {
                return [];
            }
            $valid = $event === 'cta'
                ? preg_match('/^[a-z0-9_-]{1,52}$/D', $value)
                : in_array($value, $choices[$event], true);
            if (!$valid || ($event === 'details_saved' && $saved)
                || (!$saved && !in_array($event, ['cta','form_started','field','details_saved'], true))) {
                return [];
            }
            $saved = $saved || $event === 'details_saved';
            $events[] = [
                'event'=>$event, 'value'=>$value,
                'at'=>$event === 'details_saved' ? $created : max($created - DAY_IN_SECONDS, min(time(), $at)),
            ];
        }
        return $saved ? $events : [];
    }
}
