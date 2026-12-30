<?php
if (!defined('ABSPATH')) { exit; }

/** Counsellor-owned handoff of a saved journey; public progress never sends to CRM. */
trait TLIT_LP_Dropoff_Review {
    static function draft_review_lead($draft) {
        global $wpdb;
        $lead = !empty($draft->lead_id) ? self::get($draft->lead_id) : $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE request_id=%s', $draft->request_id));
        if ($wpdb->last_error !== '') { return self::error('The managed lead could not be loaded.', 503); }
        if ((!empty($draft->lead_id) && !$lead) || ($lead && $lead->request_id !== $draft->request_id)) {
            return self::error('The form journey and linked lead do not match. Refresh before reviewing.', 409);
        }
        return $lead;
    }

    static function draft_review_candidate($draft) {
        $phone = self::canonical_phone($draft->phone);
        $email = sanitize_email($draft->email);
        if (strlen(trim($draft->name)) < 2 || !$phone || ($email !== '' && !is_email($email))) {
            return self::error('This journey needs a name and valid mobile number before it can be managed or synced. Email is optional.');
        }
        if (!in_array($draft->source, ['general','popup','brochure'], true)) { return self::error('This form type cannot be managed.', 409); }
        return self::draft_review_preview($draft);
    }

    /** Build the private display record without creating a managed lead on open. */
    static function draft_review_preview($draft) {
        $phone = self::canonical_phone($draft->phone);
        $email = sanitize_email($draft->email);
        $capture = json_decode($draft->payload, true) ?: [];
        $values = [];
        foreach ((array)($capture['values'] ?? []) as $key => $value) {
            if (!is_string($key) || !is_scalar($value) || preg_match('/otp|challenge|token|secret|password|api_?key|session_?hash|verification_?code/i', $key)) { continue; }
            $values[sanitize_key($key)] = self::clean($value, 1000);
        }
        $details = array_merge(self::clean_details($capture['details'] ?? []), $values);
        unset($details['name'], $details['phone'], $details['email']);
        foreach (array_keys($details) as $key) { if (preg_match('/otp|challenge|token|secret|password|api_?key|session_?hash|verification_?code/i', $key)) { unset($details[$key]); } }
        $details['form_dropoff_reference'] = 'FD-'.(int)$draft->id;
        $details['form_completion'] = self::draft_statuses()[self::draft_status($draft)];
        $details['form_progress'] = 'Step '.(int)$draft->current_step.' of '.max(1, (int)$draft->total_steps);
        $tracking = TLIT_Attribution::normalize(['tracking'=>$capture['tracking'] ?? []]);
        foreach (['landing_page','referrer'] as $key) { $tracking[$key] = self::url($tracking[$key]) ?: ($key === 'referrer' ? 'direct' : ''); }
        $data = ['goal'=>$values['goal'] ?? '', 'status'=>$values['status'] ?? '', 'timeline'=>$values['timeline'] ?? '',
            'question'=>$values['question'] ?? '', 'details'=>$details, 'tracking'=>$tracking, 'marketingConsent'=>false,
            'page_variant'=>$draft->page_variant, 'submission_url'=>$draft->submission_url,
            'dropoff_reference'=>'FD-'.(int)$draft->id, 'captured_at'=>gmdate('c', strtotime($draft->created_at.' UTC'))];
        // Added after the fingerprint, as for submitted forms: timings are not part of the lead's identity.
        $fingerprint = self::hash(wp_json_encode($data));
        $journey = tlit_journey_clean($capture['journey'] ?? null);
        if ($journey) { $data['journey'] = $journey; }
        return (object)['id'=>0, 'request_id'=>$draft->request_id, 'fingerprint'=>$fingerprint,
            'created_at'=>$draft->created_at, 'updated_at'=>current_time('mysql', true), 'name'=>self::clean($draft->name, 80),
            'phone'=>$phone, 'email'=>$email, 'source'=>$draft->source, 'page_variant'=>$draft->page_variant,
            'submission_url'=>self::url($draft->submission_url), 'payload'=>wp_json_encode($data), 'otp_verified'=>0,
            'lead_status'=>'new', 'advisor_note'=>'', 'reviewed_by'=>0, 'reviewed_at'=>null, 'review_history'=>'[]',
            'crm_status'=>'pending', 'crm_updated'=>null, 'crm_message'=>'', 'crm_attempts'=>0, 'crm_payload'=>null,
            'crm_revision'=>'', 'crm_synced_revision'=>'', 'crm_remote_id'=>''];
    }

    static function save_draft_review($id, $status, $note, $actor = 0, $deliver = true, $review_context = []) {
        global $wpdb;
        if (!isset(self::statuses()[$status]) || !is_string($note)) { return self::error('Choose a valid qualification and call notes.'); }
        $draft = self::get_draft($id);
        if (!$draft) { return self::error('Form journey not found.', 404); }
        // The same capture lock is used by final submissions, so reviewing a drop-off
        // and completing its form cannot create two local or remote lead identities.
        $lock = self::lock('lead-capture-'.$draft->request_id);
        if (!$lock) { return self::error('This form journey is being updated. Please retry.', 409); }
        try {
            $draft = self::get_draft($id);
            if (!$draft) { return self::error('Form journey not found.', 404); }
            $lead = self::draft_review_lead($draft);
            if (is_wp_error($lead)) { return $lead; }
            if (!$lead) {
                $candidate = self::draft_review_candidate($draft);
                if (is_wp_error($candidate)) { return $candidate; }
                $insert = (array)$candidate; unset($insert['id']);
                if ($wpdb->insert(self::table(), $insert) !== 1) { return self::error('The managed lead could not be saved. TeleCRM was not contacted.', 503); }
                $lead = self::get($wpdb->insert_id);
                if (!$lead) { return self::error('The managed lead could not be reloaded. TeleCRM was not contacted.', 503); }
            }
            if ($draft->source !== $lead->source || self::canonical_phone($draft->phone) !== self::canonical_phone($lead->phone)) {
                return self::error('The journey form or phone differs from the linked lead. Review its identity before syncing.', 409);
            }
            $refreshed = self::refresh_managed_draft($draft, $lead);
            if (is_wp_error($refreshed)) { return $refreshed; }
            // Linking is not OTP verification. Keep lifecycle, activity and OTP history intact.
            if ((int)$draft->lead_id !== (int)$lead->id && $wpdb->update(self::draft_table(), ['lead_id'=>$lead->id], ['id'=>$draft->id,'lead_id'=>$draft->lead_id]) !== 1) {
                return self::error('The journey could not be linked. TeleCRM was not contacted.', 503);
            }
            return self::save_status($lead->id, $status, $note, $actor, $deliver, $review_context);
        } finally { delete_option($lock); }
    }

    private static function refresh_managed_draft($draft, $lead) {
        global $wpdb;
        $previous = json_decode($lead->payload, true) ?: [];
        if (($previous['dropoff_reference'] ?? '') !== 'FD-'.(int)$draft->id || !empty($previous['dropoff_completed_at']) || $draft->lifecycle_status === 'verified') { return true; }
        $candidate = self::draft_review_candidate($draft);
        if (is_wp_error($candidate)) { return $candidate; }
        $lock = self::lock('lead-review-'.(int)$lead->id);
        if (!$lock) { return self::error('This lead is being reviewed. Please retry.', 409); }
        try {
            $current = self::get($lead->id);
            if (!$current) { return self::error('The linked lead is unavailable.', 409); }
            $previous = json_decode($current->payload, true) ?: [];
            $data = json_decode($candidate->payload, true);
            $data['tracking'] = array_replace($data['tracking'], array_filter($previous['tracking'] ?? [], static function ($value) { return $value !== ''; }));
            $data['details'] = array_replace($previous['details'] ?? [], array_filter($data['details'], static function ($value) { return $value !== ''; }));
            foreach (['goal','status','timeline','question'] as $key) { if ($data[$key] === '') { $data[$key] = $previous[$key] ?? ''; } }
            $data['captured_at'] = $previous['captured_at'] ?? $data['captured_at'];
            if (isset($previous['team_review'])) { $data['team_review'] = $previous['team_review']; }
            $patch = ['payload'=>wp_json_encode($data), 'name'=>$candidate->name];
            if ($candidate->email !== '') { $patch['email'] = $candidate->email; }
            return $wpdb->update(self::table(), $patch, ['id'=>$current->id]) === false ? self::error('Captured form data could not be saved. TeleCRM was not contacted.', 503) : true;
        } finally { delete_option($lock); }
    }

    /** A later validated form submission enriches its managed lead without sending. */
    private static function complete_managed_draft($row, array $incoming, $fingerprint, $verified) {
        global $wpdb;
        [$name,$phone,$email,$source,$data] = $incoming;
        $previous = json_decode($row->payload, true) ?: [];
        if (!preg_match('/^FD-([1-9][0-9]*)$/D', $previous['dropoff_reference'] ?? '', $match) || !empty($previous['dropoff_completed_at'])) { return null; }
        $draft = self::get_draft((int)$match[1]);
        if (!$draft || $draft->request_id !== $row->request_id || ((int)$draft->lead_id !== 0 && (int)$draft->lead_id !== (int)$row->id)) {
            return self::error('The managed form journey does not match this submission.', 409);
        }
        if ($source !== $row->source || self::canonical_phone($row->phone) !== $phone) {
            return self::error('This journey already has a managed lead with different contact details. Please contact the team.', 409);
        }
        $lock = self::lock('lead-review-'.(int)$row->id);
        if (!$lock) { return self::error('This lead is being reviewed. Please retry.', 409); }
        try {
            $row = self::get($row->id);
            if (!$row || self::canonical_phone($row->phone) !== $phone) { return self::error('The linked lead changed. Please retry.', 409); }
            $previous = json_decode($row->payload, true) ?: [];
            // Keep the first acquisition and all non-empty captured answers.
            $data['tracking'] = array_replace(array_filter($data['tracking'], static function ($value) { return $value !== ''; }), array_filter($previous['tracking'] ?? [], static function ($value) { return $value !== ''; }));
            $data['details'] = array_replace($previous['details'] ?? [], array_filter($data['details'], static function ($value) { return $value !== ''; }));
            $data['details']['form_completion'] = 'Completed form';
            $data['details']['form_progress'] = 'Step '.max(1, (int)$draft->total_steps).' of '.max(1, (int)$draft->total_steps);
            foreach (['goal','status','timeline','question'] as $key) { if ($data[$key] === '') { $data[$key] = $previous[$key] ?? ''; } }
            $data['dropoff_reference'] = $previous['dropoff_reference'];
            $data['dropoff_completed_at'] = gmdate('c');
            if (isset($previous['team_review'])) { $data['team_review'] = $previous['team_review']; }
            $data['captured_at'] = $previous['captured_at'] ?? gmdate('c');
            $patch = ['name'=>$name, 'phone'=>$phone, 'email'=>$email ?: $row->email, 'fingerprint'=>$fingerprint,
                'payload'=>wp_json_encode($data), 'otp_verified'=>$verified ? 1 : (int)$row->otp_verified,
                'updated_at'=>current_time('mysql', true)];
            if ($wpdb->update(self::table(), $patch, ['id'=>$row->id]) === false) { return self::error('Your completed form could not be saved. Please retry.', 503); }
            return self::get($row->id);
        } finally { delete_option($lock); }
    }
}
