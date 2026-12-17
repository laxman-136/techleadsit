<?php
if (!defined('ABSPATH')) { exit; }

final class TLIT_Sale_Payments_Admin {
    const PAGE = 'tlit-scm-sale-payments';
    const ACTION = 'tlit_scm_sale_razorpay';

    static function register(): void {
        add_submenu_page(
            'techleadsit-batch-settings', 'Razorpay Test Settings', 'Razorpay Test Settings',
            'manage_options', self::PAGE, [self::class,'render']
        );
    }

    private static function secure_entry(): bool {
        $host = wp_parse_url(home_url(), PHP_URL_HOST);
        return is_ssl() || in_array($host, ['127.0.0.1','localhost','[::1]'], true);
    }

    static function handle(): void {
        if (!current_user_can('manage_options')) { wp_die('Access denied.', '', ['response'=>403]); }
        check_admin_referer(self::ACTION);
        if (!TLIT_Sale_Payments::test_environment() || !self::secure_entry()) {
            wp_die('Use an HTTPS staging site or your local WordPress preview.', '', ['response'=>403]);
        }
        $operation = $_POST['operation'] ?? '';
        if ($operation === 'check') {
            $status = TLIT_Sale_Payments::check_test_connection() ? 'checked' : 'connection';
        } elseif ($operation === 'save') {
            $key = is_string($_POST['key_id'] ?? null) ? trim(wp_unslash($_POST['key_id'])) : '';
            $secret = is_string($_POST['key_secret'] ?? null) ? trim(wp_unslash($_POST['key_secret'])) : '';
            $status = TLIT_Sale_Payments::connect_test_account($key, $secret);
        } else {
            wp_die('Unknown operation.', '', ['response'=>400]);
        }
        wp_safe_redirect(add_query_arg(['page'=>self::PAGE,'razorpay_status'=>$status], admin_url('admin.php')));
        exit;
    }

    static function render(): void {
        if (!current_user_can('manage_options')) { return; }
        $safe = self::secure_entry();
        $test = TLIT_Sale_Payments::test_environment();
        $messages = [
            'saved'=>'Connected to Razorpay Test Mode. Your test keys were saved.',
            'checked'=>'Razorpay accepted the configured test keys.',
            'invalid'=>'Enter a valid Razorpay Test Key ID and Test Key Secret.',
            'connection'=>'Could not connect to Razorpay Test Mode. Check the key pair and server network access.',
            'storage'=>'Could not save the test keys securely. Check that OpenSSL is installed and the WordPress database is writable.',
            'environment'=>'Test payments are unavailable in this WordPress environment.',
        ];
        $status = is_string($_GET['razorpay_status'] ?? null) ? $_GET['razorpay_status'] : '';
        ?>
        <div class="wrap">
            <h1>Razorpay Test Settings</h1>
            <p>Connect Test Mode for the Full Stack, PPM and Manufacturing checkouts.</p>
            <?php if (!$test || !$safe) : ?>
                <p>Open this setting on an HTTPS staging site or in a local WordPress preview. Test payments are disabled on production.</p>
            <?php else : ?>
                <?php if (isset($messages[$status])) : ?>
                    <div class="notice <?php echo in_array($status, ['saved','checked'], true) ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html($messages[$status]); ?></p></div>
                <?php endif; ?>
                <p><?php echo TLIT_Sale_Payments::test_ready() ? 'Test keys are configured.' : 'Test keys have not been configured.'; ?></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field(self::ACTION); ?>
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                    <table class="form-table" role="presentation">
                        <tr><th scope="row"><label for="tlit-razorpay-id">Test Key ID</label></th>
                            <td><input class="regular-text" id="tlit-razorpay-id" name="key_id" autocomplete="off" placeholder="rzp_test_…" maxlength="73" required></td></tr>
                        <tr><th scope="row"><label for="tlit-razorpay-secret">Test Key Secret</label></th>
                            <td><input class="regular-text" id="tlit-razorpay-secret" name="key_secret" type="password" autocomplete="new-password" maxlength="128" required>
                                <p class="description">WordPress encrypts the secret and never displays it after saving.</p></td></tr>
                    </table>
                    <button class="button button-primary" type="submit" name="operation" value="save">Save and connect</button>
                    <?php if (TLIT_Sale_Payments::test_ready()) : ?>
                        <button class="button" type="submit" name="operation" value="check" formnovalidate>Check saved connection</button>
                    <?php endif; ?>
                </form>
                <h2>Try the checkout</h2>
                <p>Use test payment details in the checkout. No real charge is made in Test Mode.</p>
                <ul>
                    <?php foreach (TLIT_Sale_Payments::checkout_urls() as $course=>$url) : ?>
                        <li><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($course); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
    }
}
