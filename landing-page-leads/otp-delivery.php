<?php
if (!defined('ABSPATH')) { exit; }
require_once dirname(__DIR__) . '/conversation-bridge/includes/wati-api.php';

final class TLIT_LP_OTP_Delivery {
    const OPTION = 'techleadsit_otp_integrations';
    const GROUP = 'techleadsit_otp_integrations_group';
    const TEMPLATE = 'ads_otp';
    const CHANNEL = '918499977721';
    const SMS_TTL = 300;
    const WHATSAPP_TTL = 600;
    const COOLDOWN = 30;

    public static function sanitize_settings($input) {
        $input = is_array($input) ? $input : array();
        return array(
            'automatic' => (int) in_array($input['automatic'] ?? null, array(1, '1'), true),
            'manual' => (int) in_array($input['manual'] ?? null, array(1, '1'), true),
        );
    }

    public static function settings() {
        $saved = get_option(self::OPTION, array());
        return self::sanitize_settings(is_array($saved) ? $saved : array());
    }

    public static function channel($value) {
        if ($value === 'whatsapp') {
            return 'whatsapp';
        }
        return $value === 'sms' ? 'sms' : '';
    }

    public static function send($phone, $code, $name, $requested, $scope) {
        $settings = self::settings();
        $connection = ($settings['automatic'] || $settings['manual']) ? TLIT_Wati_API::connection() : false;
        if ($scope === 'landing-sql' && str_starts_with($phone, '+')) {
            return $connection
                ? self::send_whatsapp($connection, $phone, $code)
                : new WP_Error('tlit_otp_channel', 'WhatsApp verification for international numbers is temporarily unavailable.', array('status' => 503));
        }
        $can_switch = (bool) ($connection && $settings['manual']);
        $attempt = 'tlit_lp_sms_attempt_' . hash_hmac('sha256', $scope . '|' . $phone, wp_salt('auth'));

        if ($requested === 'whatsapp') {
            if (!$can_switch || !get_transient($attempt)) {
                return new WP_Error('tlit_otp_channel', 'Request an SMS code before switching to WhatsApp.', array('status' => 403));
            }
            return self::send_whatsapp($connection, $phone, $code);
        }

        if ($can_switch) {
            set_transient($attempt, 1, self::WHATSAPP_TTL);
        }
        $sms = techleadsit_send_vispl_sms($phone, $code, $name);
        if (!empty($sms['success'])) {
            return array('channel' => 'sms', 'expires_in' => self::SMS_TTL, 'whatsapp_available' => $can_switch);
        }
        if ($connection && $settings['automatic'] && ($sms['outcome'] ?? '') === 'failed') {
            $whatsapp = self::send_whatsapp($connection, $phone, $code);
            if (is_wp_error($whatsapp)) {
                $whatsapp->add_data(array('status' => 502, 'whatsapp_available' => $can_switch));
            }
            return $whatsapp;
        }
        return new WP_Error('tlit_otp_send', 'We could not confirm the SMS send. Please try again.', array(
            'status' => 502, 'whatsapp_available' => $can_switch,
        ));
    }

    private static function send_whatsapp($connection, $phone, $code) {
        $correlation = wp_generate_uuid4();
        $payload = array(
            'channel' => self::CHANNEL,
            'template_name' => self::TEMPLATE,
            'broadcast_name' => 'landing-page-otp',
            'recipients' => array(array(
                'target' => str_starts_with($phone, '+') ? substr($phone, 1) : '91' . $phone,
                'local_message_id' => $correlation,
                'custom_params' => array(array('name' => '1', 'value' => (string) $code)),
            )),
        );
        $response = TLIT_Wati_API::send_template($connection, $payload, 8);
        if (TLIT_Wati_API::outcome($response, $correlation) !== 'submitted') {
            return new WP_Error('tlit_otp_send', 'We could not confirm the WhatsApp send. Please try again.', array('status' => 502));
        }
        return array('channel' => 'whatsapp', 'expires_in' => self::WHATSAPP_TTL, 'whatsapp_available' => false);
    }

    public static function render_settings($course) {
        $settings = self::settings();
        $return = add_query_arg(array(
            'page' => 'techleadsit-batch-settings', 'tab' => $course, 'section' => 'integrations',
        ), admin_url('admin.php')) . '#tl-integrations';
        ?>
        <section class="tl-panel" id="tl-integrations" aria-labelledby="tl-integrations-title">
            <h2 id="tl-integrations-title">Integrations</h2>
            <p>Manage phone verification delivery across landing pages. VISPL SMS is the first option.</p>
            <?php if (($_GET['section'] ?? '') === 'integrations') { settings_errors(); } ?>
            <form method="post" action="options.php">
                <?php settings_fields(self::GROUP); ?>
                <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr($return); ?>">
                <input type="hidden" name="<?php echo esc_attr(self::OPTION); ?>[automatic]" value="0">
                <input type="hidden" name="<?php echo esc_attr(self::OPTION); ?>[manual]" value="0">
                <p><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[automatic]" value="1" <?php checked($settings['automatic'], 1); ?>> Automatically send on WhatsApp when VISPL rejects the SMS</label></p>
                <p><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[manual]" value="1" <?php checked($settings['manual'], 1); ?>> Let customers switch to WhatsApp after requesting an SMS</label></p>
                <p>WhatsApp uses <code>ads_otp</code>. WhatsApp codes expire after 10 minutes.</p>
                <?php if (!TLIT_Wati_API::connection()) : ?>
                    <p>Set <code>TLIT_WATI_API_HOST</code> and <code>TLIT_WATI_API_TOKEN</code> on the WordPress server to enable WhatsApp delivery.</p>
                <?php else : ?>
                    <p>Wati API configuration is present.</p>
                <?php endif; ?>
                <?php submit_button('Save integrations', 'secondary', 'submit', false); ?>
            </form>
        </section>
        <?php
    }
}
