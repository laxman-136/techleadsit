<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/sale-payments.php';
require_once dirname(__DIR__).'/conversation-bridge/includes/self-paced.php';
require_once dirname(__DIR__).'/conversation-bridge/includes/wati-api.php';

// SCM course and event forms share SMS limits. Each challenge belongs to its issuing page.
trait TLIT_LP_SCM_OTP {
    const SCM_SALE_SLUG = 'oracle-fusion-scm-sale';
    const SCM_SALE_PUBLIC_SLUG = TLIT_CB_Self_Paced::SLUG;
    const SCM_SALE_COURSES = [
        'SCM' => 'oracle_scm', 'HCM' => 'oracle_hcm',
        'Tech + OIC' => 'oracle_oic', 'Financials' => 'oracle_financials',
        'Manufacturing' => 'oracle_manufacturing', 'PPM' => 'oracle_ppm', 'Full Stack' => 'full_stack',
        'WMS' => 'oracle_wms', 'OTM' => 'oracle_otm',
        'Help me choose' => 'oracle_course_guidance',
    ];

    /** Legacy submitted values => the option text on the verified SCM event form. */
    static function scm_event_goal_labels() {
        return [
            'I want to get my first job in finance or ERP.' => 'Land my first SCM or ERP job',
            'I want to increase my salary.' => 'Increase my salary',
            'I want to switch to a new career.' => 'Switch careers',
            'I want to grow into a consultant or lead role.' => 'Move into a consultant or lead role',
            'I want a skill that keeps my career secure.' => 'Build skills for long-term job security',
        ];
    }

    static function scm_otp($request) {
        return self::scm_issue_otp($request, 'oracle-fusion-scm-course-it');
    }

    static function scm_training_otp($request) {
        return self::scm_issue_otp($request, 'oracle-fusion-scm-training-course-it');
    }

    static function scm_sale_otp($request) {
        $form = self::body($request);
        if (!self::scm_sale_selection_valid($form)) {
            return self::error('Please select a course and confirm we may contact you.');
        }
        return self::scm_issue_otp($request, self::SCM_SALE_SLUG);
    }

    private static function scm_sale_selection_valid(array $form) {
        $course = $form['course'] ?? '';
        return is_string($course) && isset(self::SCM_SALE_COURSES[$course]) &&
            ($form['consent'] ?? null) === true && ($form['website'] ?? '') === '';
    }

    static function scm_sale_registration($request) {
        $form = self::body($request);
        $result = self::scm_sale_capture($form, false);
        if (is_wp_error($result)) {
            // Logging must never replace the message the visitor sees.
            try { self::record_refused($form, $result); } catch (Throwable $error) { error_log('Tech Leads IT: refused submission not logged.'); }
        }
        return $result;
    }

    // A refused submission is still a person asking to be contacted. Keep the latest 50 for follow-up.
    private static function record_refused(array $form, $error) {
        if (($form['consent'] ?? null) !== true || ($form['website'] ?? '') !== '') { return; }
        $phone = preg_replace('/[^0-9+]/', '', self::clean($form['phone'] ?? '', 30));
        if (strlen($phone) < 7) { return; }
        $rows = get_option('tlit_sale_refused', []);
        $rows = is_array($rows) ? $rows : [];
        $rows = array_values(array_filter($rows, static fn($row) => ($row['phone'] ?? '') !== $phone));
        array_unshift($rows, ['at' => gmdate('Y-m-d H:i:s'), 'name' => self::clean($form['name'] ?? '', 80), 'phone' => $phone,
            'course' => self::clean($form['course'] ?? '', 40), 'reason' => self::clean($error->get_error_message(), 200)]);
        update_option('tlit_sale_refused', array_slice($rows, 0, 50), false);
    }

    static function scm_sale_checkout($request) {
        if (!TLIT_Sale_Payments::test_ready()) {
            return self::error('Razorpay Test Mode is unavailable.', 503);
        }
        return self::scm_sale_capture(self::body($request), true);
    }

    private static function scm_sale_capture(array $form, bool $hosted_checkout) {
        $name = self::clean($form['name'] ?? '', 81);
        $phone = self::scm_event_phone($form);
        $email = $form['email'] ?? '';
        $course = $form['course'] ?? '';
        $placement = $form['source'] ?? '';
        $id = $form['registrationId'] ?? '';
        if (!$phone || strlen($name) < 2 || strlen($name) > 80 || !is_string($email) || strlen($email) > 254 || !is_email($email) ||
            !self::scm_sale_selection_valid($form) || !in_array($placement, ['inline', 'popup'], true) || ($form['intent'] ?? '') !== 'sale' ||
            !is_string($id) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di', $id)) {
            return self::error('Please check your contact details, course selection and permission to contact you.');
        }
        if ($hosted_checkout && !isset(TLIT_Sale_Payments::COURSES[$course])) {
            return self::error('Choose a course available for online checkout.');
        }
        $billing = [];
        if ($hosted_checkout && array_key_exists('billing', $form)) {
            $billing = TLIT_Sale_Payments::billing_details($form['billing']);
            if ($billing === null) { return self::error('Enter your Indian billing address and choose an access option.'); }
        }
        $public_page = $hosted_checkout || ($form['pageSlug'] ?? '') === self::SCM_SALE_PUBLIC_SLUG;
        $require_indian_otp = !$public_page || !function_exists('techleadsit_get_course_options') ||
            !empty(techleadsit_get_course_options('offer')['sms_verification_enabled']);
        $submission_slug = $public_page ? self::SCM_SALE_PUBLIC_SLUG : self::SCM_SALE_SLUG;
        $payload = [
            'request_id' => $id, 'name' => $name, 'email' => $email, 'phone' => $phone,
            'page_variant' => self::SCM_SALE_COURSES[$course], 'submission_url' => home_url('/'.$submission_slug),
            'tracking' => TLIT_Attribution::normalize($form),
            'consent_text' => 'Tech Leads IT may contact me about this enquiry.',
            'details' => $billing + [
                'event' => 'Oracle Fusion Year-End Sale', 'course_of_interest' => $course,
                'contact_permission' => 'Granted for this enquiry', 'form_location' => $placement,
            ],
        ];
        $source = $placement === 'inline' ? 'general' : 'popup';
        if ($hosted_checkout) {
            if (!self::rate('scm-sale-checkout-'.($_SERVER['REMOTE_ADDR'] ?? ''), 20, 3600) ||
                !self::rate('scm-sale-checkout-phone-'.self::scm_otp_phone_key($phone), 6, 600)) {
                return self::error('Too many requests. Please try again later.', 429);
            }
            $payload['details']['phone_verification'] = 'Not verified — Razorpay checkout enquiry';
            $result = self::ingest($payload, ['source' => $source, 'otp_verified' => false]);
        } else {
            $result = self::scm_save_course_enquiry($form, $payload, $source, self::SCM_SALE_SLUG, $require_indian_otp);
        }
        if (is_wp_error($result)) { return $result; }
        $response = ['success' => true, 'registrationId' => $id, 'receipt' => $result['receipt']];
        if ($public_page && ($form['recordJourney'] ?? false) === true && !empty($result['lead_id'])) {
            $response['journeyToken'] = self::sale_journey_token($result['lead_id'], $id);
        }
        if ($hosted_checkout && ($url = TLIT_Sale_Payments::checkout_url($course))) {
            $context = TLIT_Sale_Payments::test_context($course, $result['receipt'], $billing ? $form['billing']['months'] : 0);
            $response['checkout'] = ['url' => $url];
            if ($context !== null) { $response['checkout']['test_context'] = $context; }
        }
        return $response;
    }

    static function scm_training_registration($request) {
        $form = self::body($request);
        $name = self::clean($form['name'] ?? '', 81);
        $phone = self::scm_event_phone($form);
        $email = $form['email'] ?? '';
        $placement = $form['source'] ?? '';
        $goal = $form['goal'] ?? '';
        $topics = ['Is this course right for me?', 'Fees and upcoming batches', 'Hands-on practice and modules', 'Career and interview support'];
        if (!$phone || strlen($name) < 2 || strlen($name) > 80 || !is_string($email) || strlen($email) > 254 || !is_email($email) ||
            !in_array($placement, ['inline', 'popup'], true) || !in_array($form['question'] ?? '', $topics, true) ||
            ($goal !== '' && !in_array($goal, self::scm_event_goal_labels(), true)) ||
            ($form['intent'] ?? '') !== 'demo' || ($form['website'] ?? '') !== '' || !is_string($form['registrationId'] ?? null) ||
            !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di', $form['registrationId'])) {
            return self::error('Please check your contact details and selected course options.');
        }
        $scope = 'oracle-fusion-scm-training-course-it';
        $payload = [
            'request_id' => $form['registrationId'], 'name' => $name, 'email' => $email, 'phone' => $phone,
            'goal' => $goal, 'question' => $form['question'], 'page_variant' => 'oracle_scm',
            'submission_url' => home_url('/'.$scope), 'tracking' => TLIT_Attribution::normalize($form),
            'details' => ['event' => 'Oracle Fusion SCM training demo', 'form_location' => $placement],
            'consent_text' => 'Contact requested about the free Oracle Fusion SCM demo.',
        ];
        $source = $placement === 'inline' ? 'general' : 'popup';
        $result = self::scm_save_course_enquiry($form, $payload, $source, $scope);
        if (is_wp_error($result)) { return $result; }
        return ['success' => true, 'registrationId' => $form['registrationId'], 'receipt' => $result['receipt']];
    }

    private static function scm_save_course_enquiry(array $form, array $payload, $source, $scope, $require_indian_otp = true) {
        $indian_number = str_starts_with($payload['phone'], '+91');
        if ($indian_number && ($require_indian_otp || isset($form['challenge']))) {
            return self::scm_save_verified_registration($form, $payload, $source, $scope);
        }
        if (!self::rate('scm-registration-'.($_SERVER['REMOTE_ADDR'] ?? ''), 30, 3600)) {
            return self::error('Too many requests. Please try again later.', 429);
        }
        $payload['details']['phone_verification'] = $indian_number
            ? 'Not required for this offer enquiry — not OTP verified'
            : 'Not required for international number — not OTP verified';
        return self::ingest($payload, ['source' => $source, 'otp_verified' => false]);
    }

    static function scm_event_otp($request) {
        return self::scm_issue_otp($request, 'rm-smc-788988');
    }

    private static function scm_event_phone(array $form) {
        $phone = $form['phone'] ?? '';
        $country = $form['country'] ?? null;
        if (!is_string($phone) || ($country !== null && !is_string($country))) {
            return '';
        }
        if (function_exists('tlit_dm_chat_phone')) {
            if ($country === null && str_starts_with(trim($phone), '+')) {
                return tlit_dm_chat_phone_international($phone);
            }
            return tlit_dm_chat_phone($phone, $country ?? 'IN');
        }
        // The standalone Leads plugin can accept Indian mobiles without the country metadata.
        if ($country !== null && strtoupper(trim($country)) !== 'IN') {
            return '';
        }
        $digits = preg_replace('/[ ()-]/', '', trim($phone));
        return preg_match('/^(?:\+?91)?([6-9][0-9]{9})$/D', $digits, $national) ? '+91'.$national[1] : '';
    }

    private static function scm_otp_phone_key($phone) {
        // Existing Indian challenges, resend cooldowns and quotas use national digits.
        return str_starts_with($phone, '+91') ? substr($phone, 3) : $phone;
    }

    private static function scm_training_send_whatsapp($phone, $code) {
        $connection = class_exists('TLIT_CB_WhatsApp_Registration')
            ? TLIT_CB_WhatsApp_Registration::connection() : TLIT_Wati_API::connection();
        if (!$connection) { return false; }
        $message_id = wp_generate_uuid4();
        $response = TLIT_Wati_API::send_template($connection, [
            'channel' => '918499977721',
            'template_name' => 'ads_otp',
            'broadcast_name' => 'scm-training-otp',
            'recipients' => [[
                'target' => '91'.$phone,
                'local_message_id' => $message_id,
                'custom_params' => [['name' => '1', 'value' => $code]],
            ]],
        ], 8);
        return TLIT_Wati_API::outcome($response, $message_id) === 'submitted';
    }

    private static function scm_issue_otp($request, $scope) {
        $p = self::body($request);
        $international_enabled = $scope === 'rm-smc-788988';
        $sale = $scope === self::SCM_SALE_SLUG;
        $scm_training_page = $scope === 'oracle-fusion-scm-training-course-it';
        $training = $sale || $scm_training_page;
        if ($training && (!is_string($p['email'] ?? null) || strlen($p['email']) > 254 || !is_email($p['email']))) {
            return self::error('Enter a valid email address for your enquiry.');
        }
        if ($training && !str_starts_with(self::scm_event_phone($p), '+91')) {
            return self::error('Only Indian (+91) mobile numbers require a verification code. Refresh the page to continue.');
        }
        $phone = $international_enabled ? self::scm_otp_phone_key(self::scm_event_phone($p)) : self::phone($p['phone'] ?? '');
        $name = self::clean($p['name'] ?? '', 81);
        $id = $p['registrationId'] ?? '';
        $intent = $p['intent'] ?? '';
        $placement = $p['source'] ?? '';
        if (!$phone || strlen($name) < 2 || strlen($name) > 80 || !is_string($id) ||
            !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di', $id) ||
            !in_array($intent, $sale ? ['sale'] : ['demo', 'brochure'], true) || !in_array($placement, ['inline', 'popup'], true) ||
            (($international_enabled || ($training && !$sale)) && $intent !== 'demo') ||
            ($intent === 'brochure' && $placement !== 'popup')) {
            return self::error($international_enabled ? 'Enter your name and a valid mobile number for the selected country.' : 'Enter your name and a valid Indian (+91) mobile number.');
        }
        if (!function_exists('techleadsit_send_vispl_sms')) {
            return self::error('SMS verification is unavailable. Please contact the course advisor.', 503);
        }
        if (!self::rate('ip-'.($_SERVER['REMOTE_ADDR'] ?? ''), 10, 3600) || !self::rate('phone-'.$phone, 3, 600)) {
            return self::error('Too many code requests. Please try again later.', 429);
        }
        $lock = self::lock('sms'.$phone);
        if (!$lock) return self::error('A code request is in progress. Please wait.', 409);
        try {
            $cooldown = 'tlit_lp_cool_'.self::hash($phone);
            if (get_transient($cooldown)) return self::error('Wait 30 seconds before requesting another code.', 429);
            set_transient($cooldown, 1, 30);
            $code = (string) random_int(1000, 9999);
            $challenge = bin2hex(random_bytes(24));
            $key = 'tlit_lp_scm_otp_'.self::hash($challenge);
            $state = [
                'scope' => $scope, 'phone' => $phone,
                'registration_id' => $id, 'intent' => $intent, 'placement' => $placement,
                'hash' => self::hash($challenge.'|'.$code), 'tries' => 0, 'expires' => time() + 300,
            ];
            if (!set_transient($key, $state, 300)) return self::error('We could not prepare verification. Please try again.', 503);
            $sent = techleadsit_send_vispl_sms($phone, $code, $name, $international_enabled && str_starts_with($phone, '+'));
            $channel = 'sms';
            $ttl = 300;
            if (empty($sent['success'])) {
                if (!$scm_training_page || ($sent['outcome'] ?? '') !== 'failed' || !self::scm_training_send_whatsapp($phone, $code)) {
                    delete_transient($key);
                    return self::error('We could not send the verification code. Please try again or contact the course advisor.', 502);
                }
                $channel = 'whatsapp';
                $ttl = 600;
                $state['channel'] = $channel;
                $state['expires'] = time() + $ttl;
                if (!set_transient($key, $state, $ttl)) {
                    delete_transient($key);
                    return self::error('We could not prepare verification. Please try again.', 503);
                }
            }
            $active = 'tlit_lp_scm_active_'.self::hash($phone);
            $old = get_transient($active);
            if (!set_transient($active, $challenge, $ttl)) {
                delete_transient($key);
                return self::error('We could not prepare verification. Please try again.', 503);
            }
            if (is_string($old) && $old !== '') delete_transient('tlit_lp_scm_otp_'.self::hash($old));
            return ['success' => true, 'challenge' => $challenge, 'channel' => $channel, 'expiresIn' => $ttl, 'resendAfter' => 30];
        } finally { delete_option($lock); }
    }

    static function scm_event_registration($request) {
        $form = self::body($request);
        $name = self::clean($form['name'] ?? '', 81);
        $phone = self::scm_event_phone($form);
        $email = $form['email'] ?? '';
        $placement = $form['source'] ?? '';
        // Cached forms and in-flight OTP retries still submit the legacy values.
        // Preserve those payloads for deduplication; new forms submit the exact label.
        $labels = self::scm_event_goal_labels();
        $goals = array_merge(array_keys($labels), array_values($labels));
        if (!$phone || strlen($name) < 2 || strlen($name) > 80 || !is_string($email) || strlen($email) > 254 || !is_email($email) ||
            !in_array($placement, ['inline', 'popup'], true) || !in_array($form['goal'] ?? '', $goals, true) ||
            ($form['intent'] ?? '') !== 'demo' || ($form['website'] ?? '') !== '' || !is_string($form['registrationId'] ?? null)) {
            return self::error('Please check your name, email, mobile number and career objective.');
        }
        $source = $placement === 'inline' ? 'general' : 'popup';
        $payload = [
            'request_id' => $form['registrationId'], 'name' => $name, 'email' => $email, 'phone' => $phone,
            'goal' => $form['goal'], 'page_variant' => 'oracle_scm', 'submission_url' => home_url('/rm-smc-788988'),
            'details' => ['event' => 'SCM Batch 80 live demo', 'form_location' => $placement],
            'consent_text' => 'We will use these details to manage your free demo registration.',
            'tracking' => TLIT_Attribution::normalize($form),
        ];
        if (isset($form['country'])) {
            $payload['details']['phone_country'] = strtoupper(trim($form['country']));
        }
        $result = self::scm_save_verified_registration($form, $payload, $source, 'rm-smc-788988');
        if (is_wp_error($result)) { return $result; }
        return ['success' => true, 'registrationId' => $form['registrationId'], 'receipt' => $result['receipt'],
            'joinUrl' => 'https://zoom.us/j/8125323232'];
    }

    static function scm_save_verified_registration(array $form, array $payload, $source, $scope = 'oracle-fusion-scm-course-it') {
        $challenge = $form['challenge'] ?? '';
        $code = $form['otp'] ?? '';
        if (!is_string($challenge) || !preg_match('/^[a-f0-9]{48}$/D', $challenge) ||
            !is_string($code) || !preg_match('/^[0-9]{4}$/D', $code)) {
            return self::error('Enter the four-digit code to verify your mobile number.');
        }
        $lock = self::lock('scm-verify'.$challenge);
        if (!$lock) return self::error('Verification is in progress. Please wait.', 409);
        try {
            $key = 'tlit_lp_scm_otp_'.self::hash($challenge);
            $state = get_transient($key);
            if (!is_array($state) || ($state['scope'] ?? '') !== $scope ||
                ($state['phone'] ?? '') !== self::scm_otp_phone_key($payload['phone']) ||
                ($state['registration_id'] ?? '') !== $payload['request_id'] ||
                ($state['intent'] ?? '') !== ($form['intent'] ?? '') ||
                ($state['placement'] ?? '') !== ($form['source'] ?? '') ||
                ($state['expires'] ?? 0) <= time() || ($state['tries'] ?? 5) >= 5) {
                return self::error('This code expired or no longer matches your request. Send a new code.');
            }
            if (!hash_equals($state['hash'], self::hash($challenge.'|'.$code))) {
                $state['tries']++;
                set_transient($key, $state, max(1, $state['expires'] - time()));
                return self::error('Incorrect code. Please check the message and try again.');
            }
            $payload['details']['phone_verification'] = ($state['channel'] ?? '') === 'whatsapp'
                ? 'OTP verified via four-digit WhatsApp code' : 'OTP verified via four-digit SMS';
            // The challenge authorizes one registration ID only. Keep it until
            // expiry so a lost response/database failure can be retried; ingest
            // rejects changed payloads and returns the same receipt for exact retries.
            return self::ingest($payload, ['source' => $source, 'otp_verified' => true]);
        } finally { delete_option($lock); }
    }
}
