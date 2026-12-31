<?php
if (!defined('ABSPATH')) { exit; }

final class TLIT_LP_OTP_Admin {
    const PAGE = 'techleadsit-otp-integrations';
    const GROUP = 'techleadsit_otp_integrations';

    public static function url() {
        return admin_url('admin.php?page='.self::PAGE);
    }

    public static function menu() {
        add_submenu_page(
            'techleadsit-batch-settings', 'OTP Integrations', 'OTP Integrations',
            'manage_options', self::PAGE, [self::class, 'render']
        );
    }

    public static function register() {
        register_setting(self::GROUP, TLIT_LP_OTP_Delivery::OPTION, [
            'type' => 'array',
            'sanitize_callback' => [TLIT_LP_OTP_Delivery::class, 'sanitize'],
        ]);
    }

    public static function render() {
        if (!current_user_can('manage_options')) { return; }

        $settings = TLIT_LP_OTP_Delivery::settings();
        $modes = TLIT_LP_OTP_Delivery::modes();
        $groups = TLIT_LP_OTP_Delivery::pages();
        $courses = techleadsit_get_courses_registry();
        $option = TLIT_LP_OTP_Delivery::OPTION;
        $wati = (bool) TLIT_LP_OTP_Delivery::wati_connection();
        $descriptions = [
            'mixed' => 'Try VISPL first. Send the code on WhatsApp if VISPL confirms the send failed.',
            'sms' => 'Send each verification code by SMS through VISPL.',
            'whatsapp' => 'Send each verification code on WhatsApp using the ads_otp template.',
        ];
        ?>
        <div class="wrap tl-settings tl-otp-settings" data-theme="dark">
            <?php TLIT_LP_Settings_UI::header('otp'); ?>
            <div class="tl-settings-layout">
                <aside class="tl-settings-rail">
                    <nav class="tl-rail-nav" aria-label="OTP sections">
                        <h2>On this page</h2>
                        <a href="#tl-otp-providers"><span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span> Delivery providers</a>
                        <a href="#tl-otp-default"><span class="dashicons dashicons-shield" aria-hidden="true"></span> Site default</a>
                        <a href="#tl-otp-pages"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span> Landing pages</a>
                    </nav>
                </aside>
                <div class="tl-settings-content">
                    <div class="tl-context">
                        <div>
                            <h2 class="tl-view-title">OTP Integrations</h2>
                            <p>Choose how landing pages deliver verification codes.</p>
                        </div>
                        <button type="submit" form="tl-otp-form" class="button button-primary">Save OTP settings</button>
                    </div>
                    <?php settings_errors(); ?>
                    <form id="tl-otp-form" action="options.php" method="post">
                        <?php settings_fields(self::GROUP); ?>
                        <section class="tl-panel" aria-labelledby="tl-otp-providers">
                            <h2 id="tl-otp-providers">Delivery providers</h2>
                            <dl class="tl-otp-providers">
                                <div>
                                    <dt>VISPL SMS</dt>
                                    <dd>4-digit code · valid for 5 minutes</dd>
                                </div>
                                <div>
                                    <dt>Wati WhatsApp</dt>
                                    <dd><code><?php echo esc_html(TLIT_LP_OTP_Delivery::TEMPLATE); ?></code> · valid for 10 minutes</dd>
                                    <dd>
                                        <span class="tl-otp-status<?php if ($wati) echo ' is-configured'; ?>"><?php echo $wati ? 'Credentials configured' : 'Setup needed'; ?></span>
                                        <a href="<?php echo esc_url(admin_url('admin.php?page=tlit-chat-bridge&view=integrations')); ?>">Manage connection</a>
                                    </dd>
                                </div>
                            </dl>
                        </section>
                        <section class="tl-panel" aria-labelledby="tl-otp-default">
                            <h2 id="tl-otp-default">Site default</h2>
                            <p>Applies to pages using the site default. Campaign settings control when verification is required.</p>
                            <div class="tl-otp-modes" role="radiogroup" aria-labelledby="tl-otp-default">
                                <?php foreach ($modes as $mode => $label) : ?>
                                    <label>
                                        <input type="radio" name="<?php echo esc_attr($option.'[default]'); ?>" value="<?php echo esc_attr($mode); ?>" <?php checked($mode, $settings['default']); ?>>
                                        <span><strong><?php echo esc_html($label); ?></strong><small><?php echo esc_html($descriptions[$mode]); ?></small></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </section>
                        <section class="tl-panel" aria-labelledby="tl-otp-pages">
                            <h2 id="tl-otp-pages">Landing pages</h2>
                            <p>Open a course to review its pages and override their delivery mode.</p>
                            <?php foreach ($groups as $course => $pages) :
                                $verification_url = admin_url('admin.php?page=techleadsit-batch-settings&tab='.$course).($course === 'offer' ? '#tl-offer' : '#tl-verification');
                                $overrides = count(array_intersect_key($settings['pages'], $pages));
                                ?>
                                <details class="tl-otp-course" <?php if ($overrides) echo 'open'; ?>>
                                    <summary>
                                        <strong><?php echo esc_html($courses[$course]['name']); ?></strong>
                                        <span><?php echo esc_html(count($pages).' '.(count($pages) === 1 ? 'page' : 'pages')); ?><?php if ($overrides) echo esc_html(' · '.$overrides.' '.($overrides === 1 ? 'override' : 'overrides')); ?></span>
                                    </summary>
                                    <p class="tl-otp-rule"><a href="<?php echo esc_url($verification_url); ?>">Manage verification rules</a></p>
                                    <?php foreach ($pages as $slug => $label) : ?>
                                        <div class="tl-otp-page">
                                            <div>
                                                <label for="<?php echo esc_attr('tl-otp-'.$slug); ?>"><?php echo esc_html($label); ?></label>
                                                <a class="tl-otp-slug" href="<?php echo esc_url(home_url('/'.$slug.'/')); ?>"><?php echo esc_html('/'.$slug); ?></a>
                                            </div>
                                            <select id="<?php echo esc_attr('tl-otp-'.$slug); ?>" name="<?php echo esc_attr($option.'[pages]['.$slug.']'); ?>">
                                                <option value="">Use site default</option>
                                                <?php foreach ($modes as $mode => $mode_label) : ?>
                                                    <option value="<?php echo esc_attr($mode); ?>" <?php selected($mode, $settings['pages'][$slug] ?? ''); ?>><?php echo esc_html($mode_label); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php endforeach; ?>
                                </details>
                            <?php endforeach; ?>
                            <p class="tl-otp-scope">Free SQL and other pages without VISPL phone verification are outside these settings.</p>
                        </section>
                        <div class="tl-save tl-otp-save">
                            <?php submit_button('Save OTP settings', 'primary', 'submit', false); ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}
