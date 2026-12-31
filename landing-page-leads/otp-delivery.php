<?php
if (!defined('ABSPATH')) { exit; }

require_once dirname(__DIR__).'/conversation-bridge/includes/wati-api.php';

final class TLIT_LP_OTP_Delivery {
    const OPTION = 'tlit_lp_otp_delivery';
    const DEFAULT_MODE = 'mixed';
    const TEMPLATE = 'ads_otp';
    const SMS_TTL = 300;
    const WHATSAPP_TTL = 600;

    public static function modes() {
        return [
            'mixed' => 'SMS first, WhatsApp fallback',
            'sms' => 'SMS only',
            'whatsapp' => 'WhatsApp only',
        ];
    }

    public static function pages() {
        return [
            'hcm' => [
                'oracle-fusion-hcm-training' => 'Oracle Fusion HCM Training',
                'f-hcm-course' => 'Fusion HCM Course',
                'mb-hr-to' => 'HCM Campaign',
                'oracle-fusion-hcm-training-in-hyderabad' => 'HCM Training in Hyderabad',
                'oracle-fusion-hcm-training-in-bangalore' => 'HCM Training in Bangalore',
                'oracle-fusion-hcm-online-training' => 'HCM Online Training',
                'oracle-fusion-hcm-course' => 'HCM Course',
                'oracle-fusion-hcm-functional-training' => 'HCM Functional Training',
                'oracle-fusion-hcm-modules-training' => 'HCM Modules Training',
                'oracle-fusion-hcm-training-in-pune' => 'HCM Training in Pune',
                'oracle-fusion-hcm-training-in-chennai' => 'HCM Training in Chennai',
            ],
            'digital_marketing' => [
                'ai-powered-digital-marketing' => 'AI Powered Digital Marketing',
                'ai-powered-digital-marketing-course' => 'Digital Marketing Course',
                'ai-powered-digital-marketing-training' => 'Digital Marketing Training',
            ],
            'financials' => [
                'oracle-fusion-financials-course-online' => 'Oracle Fusion Financials Course Online',
            ],
            'scm' => [
                'oracle-fusion-scm-course-it' => 'Oracle Fusion SCM Course',
                'oracle-fusion-scm-training-course-it' => 'Oracle Fusion SCM Training',
                'rm-smc-788988' => 'Verified SCM Live Demo',
            ],
            'offer' => [
                'oracle-fusion-scm-sale' => 'SCM Offer',
            ],
        ];
    }

    public static function sanitize($value) {
        $value = is_array($value) ? $value : [];
        $modes = self::modes();
        $settings = ['default' => self::DEFAULT_MODE, 'pages' => []];
        if (is_string($value['default'] ?? null) && isset($modes[$value['default']])) {
            $settings['default'] = $value['default'];
        }
        $overrides = is_array($value['pages'] ?? null) ? $value['pages'] : [];
        foreach (self::pages() as $pages) {
            foreach ($pages as $slug => $label) {
                if (is_string($overrides[$slug] ?? null) && isset($modes[$overrides[$slug]])) {
                    $settings['pages'][$slug] = $overrides[$slug];
                }
            }
        }
        return $settings;
    }

    public static function settings() {
        return self::sanitize(function_exists('get_option') ? get_option(self::OPTION, []) : []);
    }

    public static function request_page($request, $data, $routes, $default = '') {
        // A same-origin page path takes precedence. The explicit slug also works with
        // referrer restrictions. The endpoint's allowlist limits either to compatible pages.
        $referer = is_callable([$request, 'get_header']) ? $request->get_header('referer') : '';
        if (is_string($referer) && $referer !== '') {
            $origin = parse_url(home_url('/'));
            $url = parse_url($referer);
            if (is_array($url) && isset($url['host'], $url['scheme'], $origin['host'], $origin['scheme']) &&
                strcasecmp($url['host'], $origin['host']) === 0 && $url['scheme'] === $origin['scheme'] &&
                ($url['port'] ?? null) === ($origin['port'] ?? null)) {
                $slug = trim($url['path'] ?? '', '/');
                if ($slug !== '') { return isset($routes[$slug]) ? $slug : $default; }
            }
        }

        $path = $data['otp_page'] ?? '';
        $slug = is_string($path) ? trim($path, '/') : '';
        return isset($routes[$slug]) ? $slug : $default;
    }

    public static function wati_connection() {
        return class_exists('TLIT_CB_WhatsApp_Registration')
            ? TLIT_CB_WhatsApp_Registration::connection() : TLIT_Wati_API::connection();
    }

    public static function send($page, $phone, $code, $name, $international = false) {
        $settings = self::settings();
        $mode = $page === '' ? 'sms' : ($settings['pages'][$page] ?? $settings['default']);

        if ($mode !== 'whatsapp') {
            $sms = function_exists('techleadsit_send_vispl_sms')
                ? techleadsit_send_vispl_sms($phone, $code, $name, $international)
                : ['success' => false, 'outcome' => 'failed', 'message' => 'SMS verification is unavailable.'];
            if (!empty($sms['success'])) {
                return ['success' => true, 'channel' => 'sms', 'ttl' => self::SMS_TTL];
            }
            // A timeout or malformed response may still have delivered the SMS.
            if ($mode === 'sms' || ($sms['outcome'] ?? '') !== 'failed') {
                return $sms;
            }
        }

        $connection = self::wati_connection();
        if (!$connection) {
            return ['success' => false, 'message' => 'WhatsApp verification is unavailable. Please try again later.'];
        }

        $id = wp_generate_uuid4();
        $response = TLIT_Wati_API::send_template($connection, [
            'channel' => '918499977721',
            'template_name' => self::TEMPLATE,
            'broadcast_name' => $page === 'oracle-fusion-scm-training-course-it' ? 'scm-training-otp' : 'landing-page-otp',
            'recipients' => [[
                'target' => $international ? ltrim($phone, '+') : '91'.$phone,
                'local_message_id' => $id,
                'custom_params' => [['name' => '1', 'value' => $code]],
            ]],
        ], 8);

        if (TLIT_Wati_API::outcome($response, $id) === 'submitted') {
            return ['success' => true, 'channel' => 'whatsapp', 'ttl' => self::WHATSAPP_TTL];
        }
        return ['success' => false, 'message' => 'We could not send the verification code. Please try again.'];
    }
}
