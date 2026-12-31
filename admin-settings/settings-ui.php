<?php
if (!defined('ABSPATH')) { exit; }

final class TLIT_LP_Settings_UI {
    const CAMPAIGN_PAGE = 'techleadsit-batch-settings';

    public static function assets() {
        if (!current_user_can('manage_options') || !in_array($_GET['page'] ?? '', [self::CAMPAIGN_PAGE, TLIT_LP_OTP_Admin::PAGE], true)) {
            return;
        }

        $assets = plugin_dir_url(__FILE__);
        wp_enqueue_style('tlit-landing-settings', $assets.'settings.css', ['dashicons'], (string) filemtime(__DIR__.'/settings.css'));
        if ($_GET['page'] === TLIT_LP_OTP_Admin::PAGE) {
            wp_enqueue_style('tlit-otp-integrations', $assets.'otp-integrations.css', ['tlit-landing-settings'], (string) filemtime(__DIR__.'/otp-integrations.css'));
        }
        wp_enqueue_script('tlit-landing-settings', $assets.'settings.js', [], (string) filemtime(__DIR__.'/settings.js'), true);
    }

    public static function header($current) {
        ?>
        <header class="tl-header">
            <div class="tl-title">
                <span class="tl-title-icon dashicons dashicons-layout" aria-hidden="true"></span>
                <h1>Landing Page Settings</h1>
            </div>
            <nav class="tl-main-nav" aria-label="Landing page settings">
                <a href="<?php echo esc_url(admin_url('admin.php?page='.self::CAMPAIGN_PAGE)); ?>"<?php if ($current === 'campaign') echo ' aria-current="page"'; ?>>Campaigns</a>
                <a href="<?php echo esc_url(TLIT_LP_OTP_Admin::url()); ?>"<?php if ($current === 'otp') echo ' aria-current="page"'; ?>>OTP Integrations</a>
            </nav>
            <div class="tl-theme" role="group" aria-label="Appearance">
                <button type="button" data-set-theme="dark" aria-pressed="true" aria-label="Dark theme" title="Dark theme"><span class="dashicons dashicons-moon" aria-hidden="true"></span></button>
                <button type="button" data-set-theme="light" aria-pressed="false" aria-label="Light theme" title="Light theme"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span></button>
            </div>
        </header>
        <?php
    }
}
