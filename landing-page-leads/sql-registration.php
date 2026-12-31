<?php
if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__) . '/digital-marketing-integration/chat-phone.php';

trait TLIT_LP_SQL_Registration {
    private static function sql_phone($value) {
        $phone = tlit_dm_chat_phone_international($value);
        return str_starts_with($phone, '+91') ? self::phone($phone) : $phone;
    }

    private static function sql_sheets_connection() {
        $url = defined('TLIT_SQL_SHEETS_URL') ? TLIT_SQL_SHEETS_URL : getenv('TLIT_SQL_SHEETS_URL');
        $secret = defined('TLIT_SQL_SHEETS_SECRET') ? TLIT_SQL_SHEETS_SECRET : getenv('TLIT_SQL_SHEETS_SECRET');
        if (!is_string($url) || !preg_match('~\Ahttps://script\.google\.com/macros/s/[A-Za-z0-9_-]+/exec\z~', $url)
            || !is_string($secret) || strlen($secret) < 32) {
            return false;
        }
        return array('url' => $url, 'secret' => $secret);
    }

    static function sql_registration($request) {
        $p = self::body($request);
        $phone = self::sql_phone($p['phone'] ?? '');
        $challenge = $p['challenge'] ?? '';
        $code = $p['otp'] ?? '';
        if (!$phone || !is_string($challenge) || !preg_match('/\A[a-f0-9]{48}\z/', $challenge)
            || !is_string($code) || !preg_match('/\A[0-9]{4}\z/', $code)) {
            return self::error('Enter the four-digit verification code for your WhatsApp number.');
        }
        $row = self::sql_registration_row($p, $phone);
        if (is_wp_error($row)) { return $row; }
        $connection = self::sql_sheets_connection();
        if (!$connection) { return self::error('SQL registration is temporarily unavailable. Please try again later.', 503); }
        $lock = self::lock('sms' . $phone);
        if (!$lock) { return self::error('Verification is in progress. Please try again.', 409); }

        try {
            $payload = wp_json_encode($row);
            if (!is_string($payload)) { return self::error('Please check your registration details.'); }
            $key = 'tlit_sql_verified_' . self::hash($challenge);
            $verified = get_transient($key);
            $fingerprint = self::hash($payload);
            $proof = self::hash($challenge . '|' . $code);
            if (!$verified) {
                $otp_key = self::verify_otp_challenge($phone, 'sql', $challenge, $code);
                if (is_wp_error($otp_key)) { return $otp_key; }
                $verified = array('fingerprint' => $fingerprint, 'proof' => $proof, 'expires' => time() + 1800, 'saved' => false);
                if (!set_transient($key, $verified, 1800)) {
                    return self::error('We could not save verification. Please try again.', 503);
                }
                delete_transient($otp_key);
            } elseif (!hash_equals($verified['fingerprint'], $fingerprint) || $verified['expires'] <= time()) {
                return self::error('Request a new code for these registration details.');
            } elseif (!self::rate('sql-verified-code-' . $challenge, 5, 1800)) {
                return self::error('Too many submission attempts. Request a new code to try again.', 429);
            } elseif (!hash_equals($verified['proof'], $proof)) {
                return self::error('Incorrect code. Please check and try again.');
            }
            if ($verified['saved']) { return array('success' => true); }

            $issued = time();
            $response = wp_safe_remote_post($connection['url'], array(
                'timeout' => 25,
                'redirection' => 2,
                'headers' => array('Content-Type' => 'application/json'),
                'body' => wp_json_encode(array(
                    'issued' => $issued,
                    'payload' => $payload,
                    'signature' => hash_hmac('sha256', $issued . '.' . $payload, $connection['secret']),
                )),
            ));
            $status = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
            $body = $status === 200 ? json_decode(wp_remote_retrieve_body($response), true) : null;
            if (($body['result'] ?? '') !== 'success' || ($body['registration_id'] ?? '') !== $row['registration_id']) {
                return self::error('Your phone is verified, but registration could not be confirmed. Try submitting again.', 502);
            }
            $verified['saved'] = true;
            set_transient($key, $verified, max(1, $verified['expires'] - time()));
            return array('success' => true);
        } finally {
            delete_option($lock);
        }
    }

    private static function sql_registration_row(array $p, $phone) {
        $id = $p['registration_id'] ?? '';
        $name = self::clean($p['name'] ?? '', 81);
        $email = is_string($p['email'] ?? null) ? trim($p['email']) : '';
        if (!is_string($id) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $id)
            || strlen($name) < 2 || strlen($name) > 80 || strlen($email) > 254 || !is_email($email)) {
            return self::error('Please check your name and email address.');
        }
        $options = array(
            'status' => array('Working Professional', 'College Student / Graduate', 'Actively looking for jobs', 'Other'),
            'experience' => array('Absolute Beginner (Never coded)', 'Basic (Know SELECT & simple filtering)', 'Intermediate (Know JOINs, GROUP BY, subqueries)'),
            'goal' => array('Transition to a Data Analytics career', 'Upskill for my current role', 'College / Placement preparation', 'General upskilling'),
        );
        $row = array(
            'registration_id' => $id,
            'name' => $name,
            'phone' => str_starts_with($phone, '+') ? $phone : '+91' . $phone,
            'email' => $email,
        );
        foreach ($options as $field => $allowed) {
            if (!in_array($p[$field] ?? '', $allowed, true)) { return self::error('Please complete the registration questions.'); }
            $row[$field] = $p[$field];
        }
        foreach (array('utm_source','utm_medium','utm_campaign','utm_adgroup','utm_term','utm_content','gclid','fbclid','referrer','landing_page','session_id') as $field) {
            $row[$field] = self::clean($p[$field] ?? '', 500);
        }
        return $row;
    }
}
