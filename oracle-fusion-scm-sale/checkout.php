<?php if (!defined('ABSPATH')) { exit; } ?>
<!doctype html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,follow">
    <title><?php echo esc_html($title); ?> | Tech Leads IT Checkout</title>
    <link rel="stylesheet" href="<?php echo esc_url(plugin_dir_url(__FILE__).'checkout.css?v=2'); ?>">
    <?php if ($prices) : ?>
        <script src="<?php echo esc_url(plugin_dir_url(dirname(__DIR__).'/techleadsit.php').'lead-attribution.js?v=1.1'); ?>"></script>
    <?php endif; ?>
</head>
<body>
<header class="checkout-header">
    <a href="<?php echo esc_url(home_url('/oracle-fusion-scm-sale')); ?>">
        <img src="<?php echo esc_url(plugin_dir_url(__FILE__).'assets/logo-trim.png'); ?>" alt="Tech Leads IT" width="180" height="35">
    </a>
</header>
<main class="checkout-layout">
    <section class="checkout-course" aria-labelledby="checkout-title">
        <a class="checkout-back" href="<?php echo esc_url(home_url('/oracle-fusion-scm-sale#courses')); ?>">← Back to courses</a>
        <h1 id="checkout-title"><?php echo esc_html($title); ?></h1>
        <?php if ($prices) : ?>
            <p>Choose an access period that fits your practice schedule. Use your instance to revisit exercises and work at your own pace.</p>
            <h2>Your checkout</h2>
            <ul>
                <li>Choose the access period that fits your schedule.</li>
                <li>See your total including 18% GST for Indian billing.</li>
                <li>Complete payment in the Razorpay window.</li>
            </ul>
            <p><a href="<?php echo esc_url(home_url('/refund-cancellation-policy/')); ?>">Refund policy</a></p>
        <?php else : ?>
            <p>Return to the course list to choose a checkout option.</p>
        <?php endif; ?>
    </section>
    <?php if ($prices) : ?>
        <section class="checkout-card" aria-labelledby="checkout-details">
            <h2 id="checkout-details">Checkout details</h2>
            <form id="course-test-checkout" method="dialog"
                  data-course="<?php echo esc_attr((string)array_search($variant, TLIT_Sale_Payments::COURSES, true)); ?>"
                  data-lead="<?php echo esc_url(rest_url('tlit-leads/v1/scm-sale-checkout')); ?>"
                  data-order="<?php echo esc_url(rest_url('tlit-leads/v1/scm-sale-test-order')); ?>"
                  data-verify="<?php echo esc_url(rest_url('tlit-leads/v1/scm-sale-test-verify')); ?>">
            <fieldset class="checkout-fields">
                <legend>Contact information</legend>
                <div class="checkout-input-row">
                    <label>First name<input name="first_name" autocomplete="given-name" maxlength="40" required></label>
                    <label>Last name<input name="last_name" autocomplete="family-name" maxlength="39" required></label>
                </div>
                <label>Email address<input name="email" type="email" autocomplete="email" maxlength="254" required></label>
                <label>Mobile number<input name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="24" placeholder="+91 98765 43210" required></label>
            </fieldset>
            <fieldset class="checkout-fields">
                <legend>Billing information</legend>
                <label>Street address<input name="address" autocomplete="address-line1" maxlength="160" required></label>
                <div class="checkout-input-row">
                    <label>City<input name="city" autocomplete="address-level2" maxlength="80" required></label>
                    <label>PIN code<input name="postal_code" inputmode="numeric" autocomplete="postal-code" maxlength="6" pattern="[1-9][0-9]{5}" required></label>
                </div>
                <div class="checkout-input-row">
                    <label>State or union territory<input name="state" autocomplete="address-level1" maxlength="80" required></label>
                    <label>Billing country<select name="country" autocomplete="country" required><option value="IN">India</option></select></label>
                </div>
            </fieldset>
            <fieldset class="checkout-plans">
                <legend>Choose your instance access</legend>
                <?php foreach ($prices as $months => $base_price) : ?>
                    <?php $quote = TLIT_Sale_Payments::india_quote($base_price); ?>
                    <label class="checkout-option">
                        <input type="radio" name="instance_months" value="<?php echo esc_attr((string)$months); ?>" required>
                        <span><?php echo esc_html($months.'-month access'); ?></span>
                        <span class="checkout-price">
                            <strong><?php echo esc_html('₹'.number_format($quote['total'] / 100, 2)); ?></strong>
                            <small><?php echo esc_html('₹'.number_format($base_price / 100).' + 18% GST'); ?></small>
                        </span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <input type="text" name="website" hidden tabindex="-1" autocomplete="off">
            <label class="checkout-billing"><input type="checkbox" name="consent" required> Tech Leads IT may contact me about this checkout.</label>
            <p class="checkout-policy"><a href="<?php echo esc_url(home_url('/privacy-policy/')); ?>">Privacy policy</a> · <a href="<?php echo esc_url(home_url('/terms-and-conditions/')); ?>">Terms</a></p>
            <?php if ($test_payments) : ?>
                <button type="submit" disabled>Pay with Razorpay (test)</button>
                <p class="checkout-status" role="status">Test mode. No real money will be charged.</p>
                <script defer src="<?php echo esc_url(plugin_dir_url(__FILE__).'checkout.js?v=2'); ?>"></script>
            <?php else : ?>
                <button type="button" disabled aria-describedby="checkout-payment-status">Pay with Razorpay</button>
                <p class="checkout-status" id="checkout-payment-status">Razorpay Test Mode is not configured on this WordPress server. The prices shown include 18% GST for Indian billing.</p>
            <?php endif; ?>
            </form>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
