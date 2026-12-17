<?php
if (!defined('ABSPATH')) { exit; }

/** Checkout destinations and base prices for the SCM sale. */
final class TLIT_Sale_Payments {
    const GST_PERCENT = 18;
    const TEST_OPTION = 'tlit_razorpay_test_configuration';
    const COURSES = [
        'PPM' => 'oracle_ppm',
        'Manufacturing' => 'oracle_manufacturing',
        'Full Stack' => 'full_stack',
    ];

    static function checkout_url(string $course) {
        if (!isset(self::COURSES[$course])) { return null; }
        return home_url('/oracle-fusion-scm-sale?checkout='.rawurlencode(self::COURSES[$course]));
    }

    static function checkout_urls(): array {
        $urls = [];
        foreach (self::COURSES as $course => $variant) {
            $urls[$course] = self::checkout_url($course);
        }
        return $urls;
    }

    static function prices(string $variant): array {
        if (!in_array($variant, self::COURSES, true)) { return []; }
        $file = dirname(__DIR__).'/docs/scm-sale-checkout-pricing.json';
        $catalog = is_readable($file) ? json_decode(file_get_contents($file), true) : null;
        $options = $catalog['courses'][$variant] ?? [];
        if (($catalog['currency'] ?? '') !== 'INR' || ($catalog['amounts_exclude_gst'] ?? null) !== true ||
            !is_array($options) || array_keys($options) !== [3, 5]) {
            return [];
        }
        $prices = [];
        foreach ($options as $months => $option) {
            $amount = $option['base_amount_paise'] ?? null;
            if (!is_int($amount) || $amount <= 0) { return []; }
            $prices[$months] = $amount;
        }
        return $prices;
    }

    static function india_quote(int $base): array {
        $gst = intdiv($base * self::GST_PERCENT + 50, 100);
        return ['base' => $base, 'gst' => $gst, 'total' => $base + $gst];
    }

    static function billing_details($input): ?array {
        if (!is_array($input) || ($input['country'] ?? '') !== 'IN' ||
            !in_array($input['months'] ?? null, [3, 5], true)) {
            return null;
        }
        $details = ['billing_country'=>'India', 'instance_duration'=>$input['months'].' months'];
        foreach (['address'=>160, 'city'=>80, 'state'=>80, 'postal_code'=>6] as $field=>$limit) {
            $value = $input[$field] ?? null;
            if (!is_string($value)) { return null; }
            $value = sanitize_text_field($value);
            if ($value === '' || strlen($value) > $limit ||
                ($field === 'postal_code' && !preg_match('/^[1-9][0-9]{5}$/D', $value))) {
                return null;
            }
            $details['billing_'.$field] = $value;
        }
        return $details;
    }

    static function test_environment(): bool {
        return function_exists('wp_get_environment_type') &&
            in_array(wp_get_environment_type(), ['local', 'development', 'staging'], true);
    }

    private static function valid_credentials($id, $secret): ?array {
        return is_string($id) && preg_match('/^rzp_test_[A-Za-z0-9]{1,64}$/D', $id) &&
            is_string($secret) && preg_match('/^[A-Za-z0-9]{1,128}$/D', $secret)
            ? ['id' => $id, 'secret' => $secret] : null;
    }

    private static function credentials(): ?array {
        if (!self::test_environment()) { return null; }
        $configured = get_option(self::TEST_OPTION, null);
        if (is_array($configured)) {
            $secret = is_string($configured['sealed'] ?? null) ? TLIT_LP_Leads::secret($configured['sealed']) : '';
            return self::valid_credentials($configured['id'] ?? null, $secret);
        }
        return self::valid_credentials(getenv('TEST_RAZORPAY_KEY_ID'), getenv('TEST_RAZORPAY_SECRET_KEY'));
    }

    static function check_test_connection(): bool {
        $credentials = self::credentials();
        return $credentials !== null && self::check_orders_access($credentials);
    }

    static function connect_test_account($id, $secret): string {
        if (!self::test_environment()) { return 'environment'; }
        $credentials = self::valid_credentials($id, $secret);
        if (!$credentials) { return 'invalid'; }
        if (!self::check_orders_access($credentials)) { return 'connection'; }
        $sealed = TLIT_LP_Leads::seal($credentials['secret']);
        if ($sealed === '') { return 'storage'; }
        return update_option(self::TEST_OPTION, ['id'=>$credentials['id'], 'sealed'=>$sealed], false) ? 'saved' : 'storage';
    }

    private static function check_orders_access(array $credentials): bool {
        $response = self::razorpay_request($credentials, 'orders?count=1');
        return ($response['entity'] ?? '') === 'collection' && is_array($response['items'] ?? null);
    }

    static function test_ready(): bool {
        return self::credentials() !== null;
    }

    static function test_context(string $course, string $receipt, int $months = 0): ?string {
        if (!self::test_ready() || !isset(self::COURSES[$course]) || !preg_match('/^LP-[1-9][0-9]*$/D', $receipt)) { return null; }
        $data = self::COURSES[$course].'.'.$receipt.'.'.(time()+7200).'.'.$months;
        return $data.'.'.TLIT_LP_Leads::hash('sale-razorpay-test|'.$data);
    }

    private static function context($token): ?array {
        if (!is_string($token) || !preg_match('/^([a-z_]+)\.(LP-[1-9][0-9]*)\.([0-9]{10})\.([035])\.([a-f0-9]{64})$/D', $token, $parts)) { return null; }
        [, $variant, $receipt, $expiry, $months, $signature] = $parts;
        $expected = TLIT_LP_Leads::hash('sale-razorpay-test|'.$variant.'.'.$receipt.'.'.$expiry.'.'.$months);
        if ((int)$expiry <= time() || !hash_equals($expected, $signature) || !in_array($variant, self::COURSES, true)) { return null; }
        return ['variant'=>$variant, 'receipt'=>$receipt, 'months'=>(int)$months, 'state'=>'tlit_sale_test_'.TLIT_LP_Leads::hash($receipt)];
    }

    private static function razorpay_request(array $credentials, string $resource, ?array $payload = null): ?array {
        $args = [
            'method' => $payload === null ? 'GET' : 'POST', 'timeout' => 12, 'redirection' => 0,
            'headers' => ['Authorization'=>'Basic '.base64_encode($credentials['id'].':'.$credentials['secret']), 'Content-Type'=>'application/json'],
        ];
        if ($payload !== null) { $args['body'] = wp_json_encode($payload); }
        $response = wp_safe_remote_request('https://api.razorpay.com/v1/'.$resource, $args);
        if (is_wp_error($response) || !in_array(wp_remote_retrieve_response_code($response), [200, 201], true)) { return null; }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($data) ? $data : null;
    }

    static function test_order(array $request) {
        $credentials = self::credentials();
        if (!$credentials) { return TLIT_LP_Leads::error('Test payments are unavailable.', 503); }
        $context = self::context($request['context'] ?? null);
        $months = $request['months'] ?? null;
        if (!$context || !in_array($months, [3, 5], true) || ($context['months'] && $context['months'] !== $months) ||
            ($request['billing_country'] ?? '') !== 'IN') {
            return TLIT_LP_Leads::error('Choose an access option and confirm Indian billing details, or start again from the course page.');
        }
        $base = self::prices($context['variant'])[$months] ?? null;
        if (!$base) { return TLIT_LP_Leads::error('This access option is unavailable.'); }
        $lock = TLIT_LP_Leads::lock($context['state']);
        if (!$lock) { return TLIT_LP_Leads::error('Checkout is already processing. Please try again.', 409); }
        try {
            $order = get_transient($context['state']);
            if ($order && (empty($order['id']) || !empty($order['payment']) || $order['months'] !== $months)) {
                return TLIT_LP_Leads::error('An order already exists for this enquiry. Start a new enquiry to choose a different option.', 409);
            }
            if (!$order) {
                $amount = self::india_quote($base)['total'];
                // Reserve the attempt first. An ambiguous timeout must not issue a second order.
                if (!set_transient($context['state'], ['months'=>$months], 86400)) {
                    return TLIT_LP_Leads::error('Could not prepare the test order.', 503);
                }
                $created = self::razorpay_request($credentials, 'orders', [
                    'amount'=>$amount, 'currency'=>'INR', 'receipt'=>'tlit-test-'.$context['receipt'],
                    'notes'=>['course'=>$context['variant'], 'instance_months'=>(string)$months],
                ]);
                if (!preg_match('/^order_[A-Za-z0-9]+$/D', (string)($created['id'] ?? '')) ||
                    ($created['amount'] ?? null) !== $amount || ($created['currency'] ?? '') !== 'INR') {
                    return TLIT_LP_Leads::error('Could not confirm the test order. Check the Razorpay test dashboard before retrying.', 502);
                }
                $order = ['id'=>$created['id'], 'amount'=>$amount, 'months'=>$months, 'key_id'=>$credentials['id']];
                if (!set_transient($context['state'], $order, 86400)) { return TLIT_LP_Leads::error('Could not store the test order.', 503); }
            }
            if ($order['key_id'] !== $credentials['id']) { return TLIT_LP_Leads::error('The test configuration changed. Start a new enquiry.', 409); }
            return ['key_id'=>$credentials['id'], 'order_id'=>$order['id'], 'amount'=>$order['amount'], 'currency'=>'INR'];
        } finally {
            delete_option($lock);
        }
    }

    static function verify_test_payment(array $request) {
        $credentials = self::credentials();
        if (!$credentials) { return TLIT_LP_Leads::error('Test payments are unavailable.', 503); }
        $context = self::context($request['context'] ?? null);
        $payment = $request['razorpay_payment_id'] ?? '';
        $signature = $request['razorpay_signature'] ?? '';
        if (!$context || !is_string($payment) || !preg_match('/^pay_[A-Za-z0-9]+$/D', $payment) || !is_string($signature)) {
            return TLIT_LP_Leads::error('The test payment could not be verified.');
        }
        $lock = TLIT_LP_Leads::lock($context['state']);
        if (!$lock) { return TLIT_LP_Leads::error('Test payment verification is already in progress.', 409); }
        try {
            $order = get_transient($context['state']);
            if (empty($order['id']) || ($order['key_id'] ?? '') !== $credentials['id'] ||
                $order['id'] !== ($request['razorpay_order_id'] ?? '') ||
                !hash_equals(hash_hmac('sha256', $order['id'].'|'.$payment, $credentials['secret']), $signature)) {
                return TLIT_LP_Leads::error('The test payment signature did not match the order.');
            }
            if (!empty($order['payment'])) {
                return $order['payment'] === $payment ? ['success'=>true] : TLIT_LP_Leads::error('This test order was already verified.', 409);
            }
            $capture = self::razorpay_request($credentials, 'payments/'.$payment);
            if (($capture['id'] ?? '') !== $payment || ($capture['order_id'] ?? '') !== $order['id'] ||
                ($capture['currency'] ?? '') !== 'INR' || ($capture['amount'] ?? null) !== $order['amount'] ||
                ($capture['status'] ?? '') !== 'captured') {
                return TLIT_LP_Leads::error('Razorpay has not confirmed capture for this test payment.', 409);
            }
            $order['payment'] = $payment;
            if (!set_transient($context['state'], $order, 86400)) { return TLIT_LP_Leads::error('Could not record test verification.', 503); }
            return ['success'=>true];
        } finally {
            delete_option($lock);
        }
    }
}
