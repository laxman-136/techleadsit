<?php
/** Year-End Sale lead settings: the TeleCRM push switch and the label added to TeleCRM remarks. */
if (!defined('ABSPATH')) { exit; }

final class TLIT_Sale_Leads {
    const OPTION = 'tlit_sale_leads';

    public static function options() {
        $o = get_option(self::OPTION, array());
        return wp_parse_args(is_array($o) ? $o : array(), array('telecrm' => 0, 'label' => 'Year End Sale'));
    }
    public static function telecrm_on() { return !empty(self::options()['telecrm']); }
    public static function label() {
        $label = trim((string) self::options()['label']);
        return $label !== '' ? $label : 'Year End Sale';
    }
    public static function register() { add_action('admin_post_tlit_sale_leads', array(__CLASS__, 'handle')); }

    public static function handle() {
        if (!current_user_can('manage_options')) { wp_die('Access denied.', '', array('response' => 403)); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Use the settings form.', '', array('response' => 405)); }
        check_admin_referer('tlit_sale_leads');
        $p = wp_unslash($_POST);
        $target = sanitize_key($p['target'] ?? '');
        $on = ($p['state'] ?? '') === 'on';
        $notice = 'sale_saved';
        if ($target === 'teams') {
            if (!class_exists('TLIT_Teams_Notifications')) { $notice = 'sale_teams_missing'; }
            else {
                $result = TLIT_Teams_Notifications::set_sale_alerts($on);
                if (is_wp_error($result)) { $notice = 'sale_teams_setup'; }
            }
        } elseif ($target === 'telecrm') {
            $o = self::options(); $o['telecrm'] = $on ? 1 : 0; update_option(self::OPTION, $o, false);
        } elseif ($target === 'label') {
            $o = self::options();
            $label = sanitize_text_field((string) ($p['label'] ?? ''));
            $o['label'] = function_exists('mb_substr') ? mb_substr($label, 0, 60) : substr($label, 0, 60);
            update_option(self::OPTION, $o, false);
        }
        wp_safe_redirect(admin_url('admin.php?page=tlit-chat-bridge&view=integrations&sale_notice=' . $notice));
        exit;
    }

    private static function form($target, $state = '') {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="tlit_sale_leads"><input type="hidden" name="target" value="' . esc_attr($target) . '">';
        if ($state !== '') { echo '<input type="hidden" name="state" value="' . esc_attr($state) . '">'; }
        wp_nonce_field('tlit_sale_leads');
    }
    private static function switch_row($title, $note, $on, $target, $disabled = false) {
        echo '<div class="tlit-integration-field" style="display:flex;justify-content:space-between;align-items:center;gap:16px;margin:0 0 14px"><div><strong>' . esc_html($title) . '</strong> <span class="tlit-integration-badge">' . ($on ? 'On' : 'Off') . '</span><p class="tlit-integration-caption" style="margin:4px 0 0">' . esc_html($note) . '</p></div>';
        self::form($target, $on ? 'off' : 'on');
        echo '<button class="button ' . ($on ? '' : 'button-primary') . '"' . ($disabled && !$on ? ' disabled' : '') . '>' . ($on ? 'Turn off' : 'Turn on') . '</button></form></div>';
    }
    public static function render() {
        if (!current_user_can('manage_options')) { return; }
        $teams_ready = class_exists('TLIT_Teams_Notifications') && TLIT_Teams_Notifications::sale_alerts_ready();
        $teams_on = class_exists('TLIT_Teams_Notifications') && TLIT_Teams_Notifications::sale_alerts_on();
        $messages = array(
            'sale_saved' => array('success', 'Year-End Sale settings saved.'),
            'sale_teams_setup' => array('error', 'Save a Teams webhook URL and switch on Teams notifications in the Teams panel first, then turn this on.'),
            'sale_teams_missing' => array('error', 'Teams notifications are not available.'),
        );
        $notice = is_string($_GET['sale_notice'] ?? null) ? sanitize_key($_GET['sale_notice']) : '';
        echo '<section class="tlit-cb-side-panel tlit-integration-card"><header class="tlit-integration-heading"><div><p class="tlit-cb-eyebrow">YEAR-END SALE</p><h2>Year-End Sale leads</h2></div></header>';
        echo '<p class="tlit-integration-caption">Leads from the Oracle Fusion year-end sale page. A lead is saved when the visitor completes step 1.</p>';
        if (isset($messages[$notice])) { echo '<div class="notice notice-' . esc_attr($messages[$notice][0]) . ' inline"><p>' . esc_html($messages[$notice][1]) . '</p></div>'; }
        self::switch_row('Send new leads to Teams', $teams_ready ? 'A Teams card is posted when step 1 is completed, with name, mobile, course and campaign.' : 'Needs a saved Teams webhook and Teams notifications switched on (see the Teams panel).', $teams_on && $teams_ready, 'teams', !$teams_ready);
        self::switch_row('Allow pushing paid leads to TeleCRM', 'Shows a Push to TeleCRM button on paid leads. Nothing is sent automatically.', self::telecrm_on(), 'telecrm');
        self::form('label');
        echo '<label class="tlit-integration-field" for="tlit-sale-label">Label added to the TeleCRM remarks<input id="tlit-sale-label" type="text" name="label" maxlength="60" value="' . esc_attr(self::label()) . '"></label><div class="tlit-integration-actions"><button class="button">Save label</button></div></form>';
        echo '<p class="tlit-integration-caption">Pushed leads are marked <strong>Enrolled</strong> in TeleCRM, with the remark “' . esc_html(self::label()) . ' lead — payment confirmed”. The ad channel stays in Lead Source.</p></section>';
    }
}
TLIT_Sale_Leads::register();
