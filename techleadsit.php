<?php
/**
 * Plugin Name: TechLeadsIT Landing Pages
 * Description: Serves high-performance custom HTML landing pages at clean URLs and handles secure lead routing to TeleCRM.
 * Version: 1.7.81
 * Author: TechLeadsIT
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

require_once __DIR__.'/conversation-bridge/techleadsit-chat-bridge.php';
require_once __DIR__.'/digital-marketing-integration/techleadsit-digital-marketing.php';
require_once __DIR__.'/digital-marketing-integration/wp-render.php';
require_once __DIR__.'/landing-page-leads/landing-page-leads.php';
require_once __DIR__.'/landing-page-leads/sale-payments-admin.php';
require_once __DIR__.'/admin-settings/otp-integrations.php';
require_once __DIR__.'/admin-settings/settings-ui.php';
require_once __DIR__.'/digital-marketing-integration/v2-render.php';
require_once __DIR__.'/oracle-fusion-technical-oic-live-demo/route.php';

// Shared tracking for every HTML landing/policy route, including early returns.
// Meta Pixel is managed by the existing GTM container; never initialise it twice here.
function techleadsit_with_tracking($html) {
    if (stripos($html, '<head') !== false && strpos($html, 'lead-attribution.js?v=1') === false) {
        $src=plugin_dir_url(__FILE__).'lead-attribution.js?v=1.1';
        $html=preg_replace('~(<head\b[^>]*>)~i','$1<script src="'.esc_url($src).'"></script>',$html,1);
    }
    if (stripos($html, '<head') === false || strpos($html, 'googletagmanager.com/gtm.js') !== false) return $html;
    $options = get_option('gtm4wp-options', array());
    $id = is_array($options) ? ($options['gtm-code'] ?? '') : '';
    if (!is_string($id) || !preg_match('/^GTM-[A-Z0-9]+$/D', $id)) return $html;
    $head = "<!-- Shared Google Tag Manager; Meta Pixel managed in GTM --><script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','".$id."');</script>";
    $body = '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id='.$id.'" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
    $html = preg_replace('~(<head\b[^>]*>)~i', '$1'.$head, $html, 1);
    return preg_replace('~(<body\b[^>]*>)~i', '$1'.$body, $html, 1);
}

// 1. DYNAMIC ROUTING: Intercept clean URLs and serve HTML landing pages
add_action('template_redirect', 'techleadsit_route_landing_pages');

// Serve our exact Digital Marketing routes before WordPress guesses a canonical
// destination for V1's previously virtual URL (such as the similarly named V2).
add_action('template_redirect', 'techleadsit_route_digital_marketing_early', 0);
function techleadsit_route_digital_marketing_early() {
    $path=wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
    if(!is_string($path)) { return; }
    $path=rtrim($path,'/');
    if (preg_match('#^/oracle-fusion-financials-course-online/(privacy-policy|terms-and-conditions|refund-cancellation-policy|cookie-policy|about-contact)\.html$#', $path)) {
        techleadsit_route_landing_pages();
        return;
    }
    if(in_array($path,array('/scm-batch-80','/rm-smc-788988','/oracle-fusion-scm-course-it','/oracle-fusion-scm-training-course-it','/oracle-fusion-scm-sale','/'.TLIT_LP_Leads::SCM_SALE_PUBLIC_SLUG,'/oracle-fusion-financials-live-demo','/oracle-fusion-financials-course-online','/ai-powered-digital-marketing','/ai-powered-digital-marketing-course','/ai-powered-digital-marketing-course/thank-you','/ai-powered-digital-marketing-training','/ai-powered-digital-marketing-training/thank-you'),true)) {
        techleadsit_route_landing_pages();
    }
}

function techleadsit_route_landing_pages() {
    $request_uri = $_SERVER['REQUEST_URI'];

    // -------------------------------------------------------------
    // DYNAMIC ROBOTS.TXT (Allows AdsBot-Google & Policy Pages)
    // -------------------------------------------------------------
    if (preg_match('#^/robots\.txt(\?.*)?$#', $request_uri)) {
        header('Content-Type: text/plain; charset=UTF-8');
        header('X-Robots-Tag: all');
        if (function_exists('status_header')) {
            status_header(200);
        } else {
            header('HTTP/1.1 200 OK');
        }
        echo "User-agent: *\n";
        echo "Allow: /\n";
        echo "Allow: /privacy-policy/\n";
        echo "Allow: /cookie-policy/\n";
        echo "Allow: /terms-and-conditions/\n";
        echo "Allow: /refund-cancellation-policy/\n\n";
        echo "User-agent: AdsBot-Google\n";
        echo "Allow: /\n\n";
        echo "User-agent: AdsBot-Google-Mobile\n";
        echo "Allow: /\n\n";
        echo "Sitemap: https://lp.techleadsit.com/sitemap.xml\n";
        exit;
    }

    // -------------------------------------------------------------
    // DYNAMIC SITEMAP.XML (Canonical landing & policy pages)
    // -------------------------------------------------------------
    if (preg_match('#^/sitemap\.xml(\?.*)?$#', $request_uri)) {
        header('Content-Type: application/xml; charset=UTF-8');
        if (function_exists('status_header')) {
            status_header(200);
        } else {
            header('HTTP/1.1 200 OK');
        }
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        $sitemap_entries = array(
            'https://lp.techleadsit.com/oracle-fusion-hcm-training/' => array('lastmod' => '2026-09-08', 'priority' => '1.0'),
            'https://lp.techleadsit.com/f-hcm-course/' => array('lastmod' => '2026-09-08', 'priority' => '0.9'),
            'https://lp.techleadsit.com/oracle-fusion-scm-training-course-it' => array('lastmod' => '2026-12-15', 'priority' => '0.9'),
            'https://lp.techleadsit.com/oracle-fusion-scm-course-it' => array('lastmod' => '2026-11-24', 'priority' => '0.9'),
            'https://lp.techleadsit.com/cookie-policy/' => array('lastmod' => '2026-11-24', 'priority' => '0.6'),
            'https://lp.techleadsit.com/privacy-policy/' => array('lastmod' => '2026-11-24', 'priority' => '0.6'),
            'https://lp.techleadsit.com/terms-and-conditions/' => array('lastmod' => '2026-09-07', 'priority' => '0.6'),
            'https://lp.techleadsit.com/refund-cancellation-policy/' => array('lastmod' => '2026-09-07', 'priority' => '0.6')
        );
        foreach ($sitemap_entries as $url => $meta) {
            echo "  <url>\n";
            echo "    <loc>" . esc_url($url) . "</loc>\n";
            echo "    <lastmod>" . $meta['lastmod'] . "</lastmod>\n";
            echo "    <changefreq>weekly</changefreq>\n";
            echo "    <priority>" . $meta['priority'] . "</priority>\n";
            echo "  </url>\n";
        }
        echo '</urlset>';
        exit;
    }
    
    // Define your landing pages and their corresponding HTML files here
    // Slug key => HTML filename
    $landing_pages = array(
        'oracle-fusion-financials-live-demo' => 'oracle-fusion-financials-live-demo/index.html',
        'oracle-fusion-financials-course-online' => 'oracle-financials-landing/index.html',
        'oracle-fusion-financials-course-online/privacy-policy.html' => 'oracle-financials-landing/privacy-policy.html',
        'oracle-fusion-financials-course-online/terms-and-conditions.html' => 'oracle-financials-landing/terms-and-conditions.html',
        'oracle-fusion-financials-course-online/refund-cancellation-policy.html' => 'oracle-financials-landing/refund-cancellation-policy.html',
        'oracle-fusion-financials-course-online/cookie-policy.html' => 'oracle-financials-landing/cookie-policy.html',
        'oracle-fusion-financials-course-online/about-contact.html' => 'oracle-financials-landing/about-contact.html',
        'ai-powered-digital-marketing' => 'ai-digital-marketing-freshers/index.html',
        'ai-powered-digital-marketing-course' => 'ai-powered-digital-marketing-course/index.html',
        'ai-powered-digital-marketing-course/thank-you' => 'ai-powered-digital-marketing-course/thank-you.html',
        'ai-powered-digital-marketing-training' => 'ai-powered-digital-marketing-training/index.html',
        'ai-powered-digital-marketing-training/thank-you' => 'ai-powered-digital-marketing-training/thank-you.html',
        'scm-batch-80' => 'oracle-fusion-scm-live-demo/index.html',
        'oracle-fusion-scm-course-it' => 'oracle-fusion-scm-course-it/index.html',
        'oracle-fusion-scm-training-course-it' => 'oracle-fusion-scm-training-course-it/index.html',
        'oracle-fusion-scm-sale' => 'oracle-fusion-scm-sale/index.html',
        TLIT_LP_Leads::SCM_SALE_PUBLIC_SLUG => 'oracle-fusion-courses-sale/index.html',
        'rm-smc-788988' => 'oracle-fusion-scm-live-demo/verified.html',
        'scm-demo' => 'scm-demo/index.html',
        'scm-demo-v2' => 'scm-demo-v2/index.html',
        'rise-v1' => 'rise-v1/index.html',
        'rise-v2' => 'rise-v2/index.html',
        'oracle-fusion-scm-training' => 'oracle-fusion-scm-training/index.html',
        'rise-form-16465496' => 'rise-form-16465496/index.html',
        'free-sql-training-44819' => 'free-sql-training-44819/index.html',
        'oracle-fusion-hcm-training' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-online-live-demo' => 'oracle-fusion-hcm-live-demo/index.html',
        'f-hcm-course' => 'f-hcm-course/index.html',
        'mb-hr-to' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-training-in-hyderabad' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-training-in-bangalore' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-online-training' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-course' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-functional-training' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-modules-training' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-training-in-pune' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-training-in-chennai' => 'f-hcm-course/index.html',
        // Legal & Compliance Policy Pages (HTTP 200 for AdsBot & Users)
        'privacy-policy' => 'policy/privacy-policy.html',
        'cookie-policy' => 'policy/cookie-policy.html',
        'terms-and-conditions' => 'policy/terms-and-conditions.html',
        'refund-cancellation-policy' => 'policy/refund-cancellation-policy.html',
        // You can add more pages here in the future! E.g. 'scm-offer' => 'scm-offer/index.html'
    );

    foreach ($landing_pages as $slug => $file) {
        // Match the request URL (e.g. /scm-demo or /scm-demo/)
        if (preg_match('#^/' . preg_quote($slug, '#') . '/?(\?.*)?$#', $request_uri)) {
            $html_filepath = plugin_dir_path(__FILE__) . $file;
            
            if (file_exists($html_filepath)) {
                $html_content = file_get_contents($html_filepath);
                if ($slug === 'oracle-fusion-financials-live-demo') {
                    $asset_url = plugin_dir_url(__FILE__) . 'oracle-fusion-financials-live-demo/';
                    $html_content = str_replace(
                        array('href="styles.css?v=7"', 'href="financials.css"', 'src="app.js?v=14"', 'src="assets/', 'href="assets/'),
                        array('href="'.$asset_url.'styles.css?v=7"', 'href="'.$asset_url.'financials.css"', 'src="'.$asset_url.'app.js?v=14"', 'src="'.$asset_url.'assets/', 'href="'.$asset_url.'assets/'),
                        $html_content
                    );
                    $html_content = str_replace('https://lp.techleadsit.com/wp-content/plugins/techleadsit-financials-event/', $asset_url, $html_content);
                    $html_content = techleadsit_with_tracking($html_content);
                    // Dedicated Financials workflow writes to the Financials tab before confirming.
                    $endpoint = esc_url_raw(apply_filters('techleadsit_financials_event_registration_endpoint', 'https://n8n.techleadsit.com/webhook/financials-demo-registration'));
                    $html_content = str_replace('</head>', '<script>window.FINANCIALS_REGISTRATION_ENDPOINT='.wp_json_encode($endpoint).';</script></head>', $html_content);
                    nocache_headers(); status_header(200); header('Content-Type: text/html; charset=utf-8');
                    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo $html_content;
                    exit;
                }

                // Standalone event preview: no shared lead capture, tracking, or course-date overrides.
                if ($slug === 'oracle-fusion-financials-course-online' || str_starts_with($slug, 'oracle-fusion-financials-course-online/')) {
                    $asset_url=plugin_dir_url(__FILE__).'oracle-financials-landing/';
                    if($slug==='oracle-fusion-financials-course-online') {
                        $options = techleadsit_get_course_options('financials');
                        if (empty($options['financials_show_demo_date'])) {
                            $html_content = preg_replace('~<!-- demo-date -->.*?<!-- /demo-date -->~s', '', $html_content);
                            $html_content = str_replace('header wrap header-with-countdown', 'header wrap', $html_content);
                        }
                        $config='<script>window.FINANCIALS_FORM_CONFIG={otpRequired:'.(tlit_financials_otp_required()?'true':'false').'};</script>';
                        $html_content=str_replace('</head>',$config.'</head>',$html_content);
                    }
                    $html_content=str_replace(array('href="styles.css"','href="styles-landing.css"','href="theme.css"','src="app.js"','src="assets/','href="assets/'),array('href="'.$asset_url.'styles.css?v=1.7.18"','href="'.$asset_url.'styles-landing.css?v=1.0.4"','href="'.$asset_url.'theme.css"','src="'.$asset_url.'app.js?v=1.8.5"','src="'.$asset_url.'assets/','href="'.$asset_url.'assets/'),$html_content);
                    $html_content=str_replace('src="tab-attention.js?v=2"','src="'.$asset_url.'tab-attention.js?v=2"',$html_content);
                    $html_content=str_replace('href="policies.css"','href="'.$asset_url.'policies.css"',$html_content);
                    $html_content=str_replace('href="index.html"','href="/oracle-fusion-financials-course-online/"',$html_content);
                    foreach (array('privacy-policy','terms-and-conditions','refund-cancellation-policy','cookie-policy','about-contact') as $policy_slug) {
                        $html_content=str_replace('href="'.$policy_slug.'.html"','href="/oracle-fusion-financials-course-online/'.$policy_slug.'.html"',$html_content);
                    }
                    nocache_headers();status_header(200);header('Content-Type: text/html; charset=utf-8');
                    if(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') echo techleadsit_with_tracking($html_content);
                    exit;
                }
                if (in_array($slug, [TLIT_LP_Leads::SCM_SALE_SLUG, TLIT_LP_Leads::SCM_SALE_PUBLIC_SLUG], true)) {
                    parse_str((string) wp_parse_url($request_uri, PHP_URL_QUERY), $sale_query);
                    $test_ready = TLIT_Sale_Payments::test_ready();
                    if (array_key_exists('checkout', $sale_query)) {
                        $variant = is_string($sale_query['checkout']) ? $sale_query['checkout'] : '';
                        $prices = TLIT_Sale_Payments::prices($variant);
                        $title = $prices ? TLIT_LP_Leads::course_name($variant) : 'Checkout unavailable';
                        $test_payments = $prices && $test_ready;
                        ob_start();
                        require __DIR__.'/oracle-fusion-scm-sale/checkout.php';
                        $checkout_html = ob_get_clean();
                        nocache_headers(); status_header($prices ? 200 : 404); header('Content-Type: text/html; charset=utf-8');
                        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo $checkout_html;
                        exit;
                    }
                    if (!$test_ready) {
                        $html_content = preg_replace('~<!-- razorpay-test-only -->.*?<!-- /razorpay-test-only -->~s', '', $html_content);
                    }
                    $sale_dir = $slug === TLIT_LP_Leads::SCM_SALE_PUBLIC_SLUG ? 'oracle-fusion-courses-sale/' : 'oracle-fusion-scm-sale/';
                    $asset_url = esc_url(plugin_dir_url(__FILE__) . $sale_dir);
                    $html_content = preg_replace('~(?<![\w-])(src|href|poster|data-src)="(?=assets/|[a-z-]+\.(?:css|js)(?:\?v=[0-9.]+)?")~', '$1="'.$asset_url, $html_content);
                    $options = techleadsit_get_course_options('offer');
                    $config = [
                        'otp' => rest_url('tlit-leads/v1/scm-sale-otp'),
                        'submit' => rest_url('tlit-leads/v1/scm-sale-registration'),
                        'pageSlug' => TLIT_LP_Leads::SCM_SALE_PUBLIC_SLUG,
                        'smsRequired' => !empty($options['sms_verification_enabled']),
                        'countdownEnabled' => !empty($options['countdown_enabled']),
                        'checkoutEnabled' => (bool) apply_filters('techleadsit_scm_sale_checkout_enabled', !empty($options['checkout_enabled'])),
                        'checkoutCourses' => $test_ready ? TLIT_Sale_Payments::checkout_urls() : new stdClass(),
                    ];
                    if ($slug === TLIT_LP_Leads::SCM_SALE_PUBLIC_SLUG) {
                        $config['journey'] = rest_url('tlit-leads/v1/scm-sale-journey');
                    }
                    $html_content = str_replace('</head>',
                        '<link rel="canonical" href="'.esc_url(home_url('/'.TLIT_LP_Leads::SCM_SALE_PUBLIC_SLUG.'/')).'">'.
                        '<script>window.tlitScmSale='.wp_json_encode($config, JSON_HEX_TAG).';</script></head>', $html_content);
                    nocache_headers(); status_header(200); header('Content-Type: text/html; charset=utf-8');
                    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo techleadsit_with_tracking($html_content);
                    exit;
                }
                if ($slug === 'oracle-fusion-scm-training-course-it') {
                    $asset_url = esc_url(plugin_dir_url(__FILE__) . $slug . '/');
                    $html_content = preg_replace('~\b(src|href)="(?=assets/|testimonials/|theme\.css"|landing\.(?:css|js)(?:\?v=[0-9.]+)?"|logo\.png")~', '$1="'.$asset_url, $html_content);
                    $config = ['otp' => rest_url('tlit-leads/v1/scm-training-otp'), 'submit' => rest_url('tlit-leads/v1/scm-training-registration')];
                    $html_content = str_replace('</head>', '<script>window.scmTraining='.wp_json_encode($config, JSON_HEX_TAG).';</script></head>', $html_content);
                    nocache_headers(); status_header(200); header('Content-Type: text/html; charset=utf-8');
                    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo techleadsit_with_tracking($html_content);
                    exit;
                }
                if ($slug === 'oracle-fusion-scm-course-it') {
                    $asset_url = plugin_dir_url(__FILE__) . 'oracle-fusion-scm-course-it/';
                    $html_content = str_replace(
                        array('href="styles.css?v=1.7.41"', 'src="form-controls.js?v=1.7.41"', 'src="app.js?v=1.7.81"', 'src="assets/', 'href="assets/', 'poster="assets/'),
                        array('href="'.$asset_url.'styles.css?v=1.7.41"', 'src="'.$asset_url.'form-controls.js?v=1.7.41"', 'src="'.$asset_url.'app.js?v=1.7.81"', 'src="'.$asset_url.'assets/', 'href="'.$asset_url.'assets/', 'poster="'.$asset_url.'assets/'),
                        $html_content
                    );
                    $html_content = techleadsit_render_scm_schedule($html_content);
                    $bridge_endpoint = wp_json_encode(rest_url('tlit-leads/v1/scm-registration'), JSON_HEX_TAG);
                    $otp_endpoint = wp_json_encode(rest_url('tlit-leads/v1/scm-otp'), JSON_HEX_TAG);
                    $html_content = str_replace('</head>', '<script>window.SCM_REGISTRATION_ENDPOINT='.$bridge_endpoint.';window.SCM_OTP_ENDPOINT='.$otp_endpoint.';</script></head>', $html_content);
                    nocache_headers(); status_header(200); header('Content-Type: text/html; charset=utf-8');
                    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo techleadsit_with_tracking($html_content);
                    exit;
                }
                // Event pages keep their own schedule and registration workflow.
                if (in_array($slug, ['scm-batch-80', 'rm-smc-788988', 'oracle-fusion-hcm-online-live-demo'], true)) {
                    $asset_url = plugin_dir_url(__FILE__) . ($slug === 'oracle-fusion-hcm-online-live-demo' ? 'oracle-fusion-hcm-live-demo/' : 'oracle-fusion-scm-live-demo/');
                    $event_style = 'styles.css?v=7';
                    $event_script = $slug === 'scm-batch-80' ? 'app.js?v=13' : 'app.js?v=12';
                    if ($slug === 'rm-smc-788988') {
                        $event_script = 'verified.js?v=5';
                        $html_content = str_replace('href="verified.css?v=5"', 'href="'.$asset_url.'verified.css?v=5"', $html_content);
                        $config = ['otp' => rest_url('tlit-leads/v1/scm-event-otp'), 'submit' => rest_url('tlit-leads/v1/scm-event-registration')];
                        $html_content = str_replace('</head>', '<script>window.scmEventRegistration='.wp_json_encode($config, JSON_HEX_TAG).';</script></head>', $html_content);
                    }
                    $html_content = str_replace(
                        array('href="'.$event_style.'"', 'src="'.$event_script.'"', 'src="assets/', 'href="assets/', 'poster="assets/'),
                        array('href="'.$asset_url.$event_style.'"', 'src="'.$asset_url.$event_script.'"', 'src="'.$asset_url.'assets/', 'href="'.$asset_url.'assets/', 'poster="'.$asset_url.'assets/'),
                        $html_content
                    );
                    nocache_headers();
                    status_header(200);
                    header('Content-Type: text/html; charset=utf-8');
                    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo techleadsit_with_tracking($html_content);
                    exit;
                }
                if (in_array($slug,array('ai-powered-digital-marketing-course','ai-powered-digital-marketing-course/thank-you','ai-powered-digital-marketing-training','ai-powered-digital-marketing-training/thank-you'),true)) {
                    $variant=str_starts_with($slug,'ai-powered-digital-marketing-training')?'v3':'v2';
                    $page_slug=$variant==='v3'?'ai-powered-digital-marketing-training':'ai-powered-digital-marketing-course';
                    $page=tlit_dm_v2_render($html_content,plugin_dir_url(__FILE__).$page_slug.'/',techleadsit_get_course_options('digital_marketing'),$variant,$page_slug);
                    status_header(200);nocache_headers();header('Content-Type: text/html; charset=utf-8');header('X-Robots-Tag: noindex, nofollow');
                    if (($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') echo techleadsit_with_tracking($page);
                    exit;
                }
                if ($slug === 'ai-powered-digital-marketing') {
                    $dm_html=tlit_dm_render_page($html_content,plugin_dir_url(__FILE__).'ai-digital-marketing-freshers/',techleadsit_get_course_options('digital_marketing'));
                    status_header(200);nocache_headers();header('Content-Type: text/html; charset=utf-8');
                    if (($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD') echo techleadsit_with_tracking($dm_html);
                    exit;
                }

                
                // Get folder directory relative to the plugin (e.g., scm-demo/)
                $folder = dirname($file);
                $folder_path = ($folder !== '.' && $folder !== '/') ? $folder . '/' : '';
                
                // Dynamically rewrite relative paths for CSS and JS to point to the correct subfolder
                $plugin_url = plugin_dir_url(__FILE__) . $folder_path;
                $html_content = str_replace('href="index.css"', 'href="' . $plugin_url . 'index.css"', $html_content);
                $html_content = str_replace('src="index.js"', 'src="' . $plugin_url . 'index.js"', $html_content);
                $html_content = str_replace('href="styles.css"', 'href="' . $plugin_url . 'styles.css?v=12.0"', $html_content);
                $html_content = str_replace('src="script.js"', 'src="' . $plugin_url . ($folder === 'f-hcm-course' ? 'script.js?v=12.2"' : 'script.js?v=12.1"'), $html_content);
                $html_content = str_replace('src="logo-dark.png"', 'src="' . $plugin_url . 'logo-dark.png"', $html_content);
                $html_content = str_replace('src="logo-light.png"', 'src="' . $plugin_url . 'logo-light.png"', $html_content);
                $html_content = str_replace('src="images/', 'src="' . $plugin_url . 'images/', $html_content);
                $html_content = str_replace('href="policy.css"', 'href="' . $plugin_url . 'policy.css?v=1.1"', $html_content);
                $html_content = str_replace('src="../logo-dark.png"', 'src="' . plugin_dir_url(__FILE__) . 'f-hcm-course/logo-dark.png"', $html_content);

                // Policy pages keep shared tracking but omit batch counters and countdowns.
                if (strpos($file, 'policy/') === 0) {
                    if (function_exists('status_header')) {
                        status_header(200);
                    } else {
                        header('HTTP/1.1 200 OK');
                    }
                    header('Content-Type: text/html; charset=utf-8');
                    header('X-Robots-Tag: index, follow');
                    if (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'HEAD') {
                        header('Content-Length: ' . strlen($html_content));
                        exit;
                    }
                    echo techleadsit_with_tracking($html_content);
                    exit;
                }
                
                // Dynamically inject GTM Container code if GTM4WP is active and configured
                $gtm4wp_options = get_option('gtm4wp-options');
                if (is_array($gtm4wp_options) && !empty($gtm4wp_options['gtm-code'])) {
                    $gtm_code = sanitize_text_field($gtm4wp_options['gtm-code']);
                    
                    // Head Script
                    $gtm_head = "\n<!-- Google Tag Manager (Injected by TechLeadsIT Plugin via GTM4WP) -->\n" .
                                "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':\n" .
                                "new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],\n" .
                                "j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=\n" .
                                "'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);\n" .
                                "})(window,document,'script','dataLayer','" . $gtm_code . "');</script>\n" .
                                "<!-- End Google Tag Manager -->\n";
                    
                    // Body Script (noscript)
                    $gtm_body = "\n<!-- Google Tag Manager (noscript) (Injected by TechLeadsIT Plugin via GTM4WP) -->\n" .
                                '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $gtm_code . '"' . "\n" .
                                'height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n" .
                                "<!-- End Google Tag Manager (noscript) -->\n";

                    // Insert head script right after <head>
                    $html_content = str_replace('<head>', '<head>' . $gtm_head, $html_content);
                    // Insert body script right after <body>
                    $html_content = str_replace('<body>', '<body>' . $gtm_body, $html_content);
                }

                // Dynamically inject Microsoft Clarity tracking code
                $clarity_code = "\n<!-- Microsoft Clarity -->\n" .
                                "<script type=\"text/javascript\">\n" .
                                "    (function(c,l,a,r,i,t,y){\n" .
                                "        c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};\n" .
                                "        t=l.createElement(r);t.async=1;t.src=\"https://www.clarity.ms/tag/\"+i;\n" .
                                "        y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);\n" .
                                "    })(window, document, \"clarity\", \"script\", \"u5xu6vnb88\");\n" .
                                "</script>\n" .
                                "<!-- End Microsoft Clarity -->\n";
                $html_content = str_replace('<head>', '<head>' . $clarity_code, $html_content);

                // Dynamically inject the active slug variable to window.pageSlug context
                $slug_inject = "\n<script>window.pageSlug = '" . esc_js($slug) . "';</script>\n";
                $html_content = str_replace('<head>', '<head>' . $slug_inject, $html_content);

                // Multi-Course Context & Dynamic Batch Settings from WordPress Admin
                $matched_course_id = techleadsit_find_course_for_slug($slug);
                $course_opts = techleadsit_get_course_options($matched_course_id);

                $countdown_enabled = isset($course_opts['countdown_enabled']) ? (bool)$course_opts['countdown_enabled'] : true;
                $countdown_text = !empty($course_opts['countdown_text']) ? $course_opts['countdown_text'] : 'Next Batch starts soon - Only 4 seats left!';
                $countdown_target = !empty($course_opts['countdown_target_datetime']) ? $course_opts['countdown_target_datetime'] : '2026-09-23T20:30';
                $countdown_seats = !empty($course_opts['countdown_seats_count']) ? $course_opts['countdown_seats_count'] : '4';

                $batch_section_enabled = isset($course_opts['batch_section_enabled']) ? (bool)$course_opts['batch_section_enabled'] : true;
                $batch_title = !empty($course_opts['batch_title']) ? $course_opts['batch_title'] : 'Next Batch Starts Soon';
                $batch_subtitle = !empty($course_opts['batch_subtitle']) ? $course_opts['batch_subtitle'] : 'Limited seats available - Reserve your spot today';
                $batch_start_date = !empty($course_opts['batch_start_date']) ? $course_opts['batch_start_date'] : '23rd Sep, 26';
                $batch_timing = !empty($course_opts['batch_timing']) ? $course_opts['batch_timing'] : '8:30 PM to 9:30 PM';
                $batch_pills = !empty($course_opts['batch_pills']) ? $course_opts['batch_pills'] : 'Online, Weekday (TTS)';
                $batch_seats_left = !empty($course_opts['batch_seats_left']) ? $course_opts['batch_seats_left'] : '10';
                $base_visitor_floor = !empty($course_opts['base_visitor_floor']) ? (int)$course_opts['base_visitor_floor'] : 1840;

                // Server-side persistent monotonic visitor counter (Never decreases)
                $db_views_key = 'techleadsit_views_' . $matched_course_id;
                $current_db_views = (int) get_option($db_views_key, $base_visitor_floor);
                if ($current_views_stored = max($base_visitor_floor, $current_db_views + 1)) {
                    update_option($db_views_key, $current_views_stored, false);
                    $base_visitor_floor = $current_views_stored;
                }

                // 4-Digit SMS OTP Verification Settings Resolution
                $otp_master_enabled = isset($course_opts['otp_verification_enabled']) ? (bool)$course_opts['otp_verification_enabled'] : true;
                $otp_disabled_slugs = isset($course_opts['otp_disabled_slugs']) && is_array($course_opts['otp_disabled_slugs']) ? $course_opts['otp_disabled_slugs'] : array();
                $page_otp_enabled = $otp_master_enabled && empty($otp_disabled_slugs[$slug]);
                $otp_required_hero = $page_otp_enabled && (isset($course_opts['otp_required_hero']) ? (bool)$course_opts['otp_required_hero'] : true);
                $otp_required_modal = $page_otp_enabled && (isset($course_opts['otp_required_modal']) ? (bool)$course_opts['otp_required_modal'] : true);
                $otp_required_gate = $page_otp_enabled && (isset($course_opts['otp_required_gate']) ? (bool)$course_opts['otp_required_gate'] : true);

                // Inject global JS config object
                $js_config = array(
                    'courseId' => $matched_course_id,
                    'countdownEnabled' => $countdown_enabled,
                    'countdownTarget' => $countdown_target,
                    'countdownSeats' => $countdown_seats,
                    'batchSectionEnabled' => $batch_section_enabled,
                    'batchStartDate' => $batch_start_date,
                    'batchTiming' => $batch_timing,
                    'batchSeatsLeft' => $batch_seats_left,
                    'baseVisitorFloor' => $base_visitor_floor,
                    'otpEnabled' => $page_otp_enabled,
                    'otpRequiredHero' => $otp_required_hero,
                    'otpRequiredModal' => $otp_required_modal,
                    'otpRequiredGate' => $otp_required_gate,
                );
                $config_script = "\n<script>window.TECHLEADSIT_BATCH_CONFIG = " . json_encode($js_config) . ";</script>\n";
                $html_content = str_replace('<head>', '<head>' . $config_script, $html_content);

                // Handle countdown bar visibility and dynamic text
                if (!$countdown_enabled) {
                    $html_content = str_replace('id="countdownBar"', 'id="countdownBar" style="display: none !important;"', $html_content);
                } else {
                    // Embed seats number if present
                    $clean_text = esc_html($countdown_text);
                    if (!empty($countdown_seats) && strpos($clean_text, $countdown_seats) === false) {
                        // Replace any digit before 'seats left' with the exact seats count
                        $clean_text = preg_replace('/\d+(\s+seats\s+left)/i', $countdown_seats . '$1', $clean_text);
                    }
                    $formatted_msg = '<span class="countdown-text" id="countdownText"><i class="ri-flashlight-fill ri-flash-icon"></i> <span id="countdownMsg">' . $clean_text . '</span></span>';
                    $html_content = preg_replace('/<span class="countdown-text"[^>]*>.*?<\/span>\s*<\/span>|<span class="countdown-text"[^>]*>.*?<\/span>/s', $formatted_msg, $html_content);
                }

                // Handle batch schedule section visibility and dynamic text
                if (!$batch_section_enabled) {
                    $html_content = str_replace('id="cohort-schedule"', 'id="cohort-schedule" style="display: none !important;"', $html_content);
                } else {
                    $html_content = preg_replace('/<h2 class="cohort-title">.*?<\/h2>/', '<h2 class="cohort-title">' . esc_html($batch_title) . '</h2>', $html_content);
                    $html_content = preg_replace('/<p class="cohort-subtitle">.*?<\/p>/', '<p class="cohort-subtitle">' . esc_html($batch_subtitle) . '</p>', $html_content);
                    $html_content = preg_replace('/<span class="cohort-date-val">.*?<\/span>/', '<span class="cohort-date-val">' . esc_html($batch_start_date) . '</span>', $html_content);
                    $html_content = preg_replace('/<div class="cohort-time-item"><i class="ri-time-line"><\/i><span>.*?<\/span><\/div>/', '<div class="cohort-time-item"><i class="ri-time-line"></i><span>' . esc_html($batch_timing) . '</span></div>', $html_content);
                    
                    // Generate pills HTML
                    $pills_array = array_map('trim', explode(',', $batch_pills));
                    $pills_html = '';
                    foreach ($pills_array as $pill) {
                        if (!empty($pill)) {
                            $pills_html .= '<span class="cohort-pill">' . esc_html($pill) . '</span> ';
                        }
                    }
                    $html_content = preg_replace('/<div class="cohort-pills-wrap">.*?<\/div>/s', '<div class="cohort-pills-wrap">' . $pills_html . '</div>', $html_content);
                    $html_content = preg_replace('/<span>Filling Fast • <strong>\d+<\/strong> seats left<\/span>/', '<span>Filling Fast • <strong>' . esc_html($batch_seats_left) . '</strong> seats left</span>', $html_content);
                }
                
                $canonical_url = home_url('/' . $slug);
                $canonical_tag = "\n<link rel=\"canonical\" href=\"" . esc_url($canonical_url) . "\" />\n";
                $html_content = str_replace('<head>', '<head>' . $canonical_tag, $html_content);

                // Apply slug-specific dynamic text replacements for Google Ads Ad Groups
                $slug_replacements = array(
                    'oracle-fusion-hcm-training-in-hyderabad' => array(
                        'title' => 'Oracle Fusion HCM Training in Hyderabad | Certification + Placement Support',
                        'description' => 'Join Oracle Fusion HCM Training in Hyderabad with Core HR, Payroll, Absence, Talent, Compensation, real-time projects, certification guidance, and placement support.',
                        'eyebrow' => 'ORACLE FUSION HCM TRAINING IN HYDERABAD | LIVE ONLINE · CERTIFICATION · PLACEMENT SUPPORT',
                        'h1' => '<span class="text-gradient">Oracle Fusion HCM</span> Training in Hyderabad with Real-Time Projects',
                        'hero_sub' => 'Learn Oracle Fusion HCM from expert trainers and master Core HR, Payroll, Absence, Talent, Compensation, and OTL through live classes, real-time implementation practice, mock interviews, and placement support for Hyderabad learners.',
                        'primary_cta' => 'Book Free Demo Class',
                        'wa_cta' => 'Get HCM Training Details on WhatsApp →',
                        'form_heading' => 'Get Your Free Oracle HCM Demo Class',
                        'audience_heading' => 'Who Should Join Oracle Fusion HCM Training in Hyderabad?',
                        'curriculum_heading' => 'Oracle Fusion HCM Training Curriculum for Hyderabad Learners',
                        'key_features_heading' => 'Oracle Fusion HCM Training in Hyderabad - Key Features',
                        'modules_heading' => 'Oracle Fusion HCM Modules You Will Master',
                        'details_heading' => 'Oracle Fusion HCM Training Details, Duration & Fee',
                        'faq_heading' => 'Oracle Fusion HCM Training in Hyderabad FAQs',
                        'final_cta_heading' => 'Ready to Start Oracle Fusion HCM Training in Hyderabad?',
                        'final_cta_sub' => 'Join the next Oracle Fusion HCM demo class and understand the course, trainer, modules, fee, and placement support before enrolling.',
                        'exit_subtitle' => 'Did you know an Oracle Fusion HCM consultant in Hyderabad earns an average of ₹10.5L – ₹12.5L per year?'
                    ),
                    'oracle-fusion-hcm-training-in-bangalore' => array(
                        'title' => 'Oracle Fusion HCM Training in Bangalore | Online Classes + Placement Support',
                        'description' => 'Learn Oracle Fusion HCM in Bangalore with live online classes, Core HR, Payroll, Absence, Talent, Compensation, real-time projects, certification guidance, and placement support.',
                        'eyebrow' => 'ORACLE FUSION HCM TRAINING IN BANGALORE | LIVE ONLINE · PROJECTS · JOB SUPPORT',
                        'h1' => '<span class="text-gradient">Oracle Fusion HCM</span> Training in Bangalore for HR & ERP Careers',
                        'hero_sub' => 'Build job-ready Oracle Fusion HCM skills with live online training for Bangalore learners. Learn Core HR, Payroll, Absence, Talent, Compensation, and implementation workflows with practical projects and interview preparation.',
                        'primary_cta' => 'Book Free Demo Class',
                        'wa_cta' => 'Get Bangalore Batch Details on WhatsApp →',
                        'form_heading' => 'Get Your Free HCM Demo Class',
                        'audience_heading' => 'Looking for Oracle Fusion HCM Training in Bangalore?',
                        'curriculum_heading' => 'Oracle Fusion HCM Course Curriculum for Bangalore Learners',
                        'key_features_heading' => 'Oracle Fusion HCM Training for Bangalore - Key Features',
                        'modules_heading' => 'Oracle Fusion HCM Modules Covered in This Course',
                        'details_heading' => 'Oracle Fusion HCM Course Details, Duration & Fee',
                        'faq_heading' => 'Oracle Fusion HCM Training in Bangalore FAQs',
                        'final_cta_heading' => 'Start Your Oracle Fusion HCM Training from Bangalore',
                        'final_cta_sub' => 'Book a free demo class and see how the Oracle Fusion HCM course, modules, projects, and placement support work before joining.',
                        'exit_subtitle' => 'Did you know an Oracle Fusion HCM consultant in Bangalore earns an average of ₹11.5L – ₹13.5L per year?'
                    ),

                    'oracle-fusion-hcm-online-training' => array(
                        'title' => 'Oracle Fusion HCM Online Training | Live Classes + Projects',
                        'description' => 'Join Oracle Fusion HCM Online Training with live classes, Core HR, Payroll, Absence, Talent, Compensation, hands-on projects, certification guidance, and placement support.',
                        'eyebrow' => 'ORACLE FUSION HCM ONLINE TRAINING | LIVE CLASSES · LMS ACCESS · PLACEMENT SUPPORT',
                        'h1' => '<span class="text-gradient">Oracle Fusion HCM</span> Online Training with Live Projects',
                        'hero_sub' => 'Join live Oracle Fusion HCM online training and learn Core HR, Payroll, Absence, Talent Management, Compensation, OTL, and implementation workflows with recordings, LMS access, mock interviews, and placement support.',
                        'primary_cta' => 'Book Free Online Demo',
                        'wa_cta' => 'Get Online HCM Course Details on WhatsApp →',
                        'form_heading' => 'Get Your Free Online Demo Class',
                        'audience_heading' => 'Who Should Join Oracle Fusion HCM Online Training?',
                        'curriculum_heading' => 'Oracle Fusion HCM Online Training Curriculum',
                        'key_features_heading' => 'Oracle Fusion HCM Online Training - Key Features',
                        'modules_heading' => 'Oracle Fusion HCM Modules Covered Online',
                        'details_heading' => 'Oracle Fusion HCM Online Course Details, Duration & Fee',
                        'faq_heading' => 'Oracle Fusion HCM Online Training FAQs',
                        'final_cta_heading' => 'Start Oracle Fusion HCM Online Training with a Free Demo',
                        'final_cta_sub' => 'Attend a free live demo class and see the trainer, course modules, LMS access, projects, and placement support before joining.',
                        'exit_subtitle' => 'Did you know an Oracle Fusion HCM consultant earns an average of ₹10.5L – ₹12.5L per year?'
                    ),
                    'oracle-fusion-hcm-course' => array(
                        'title' => 'Oracle Fusion HCM Course | Fees, Curriculum & Placement Support',
                        'description' => 'Explore Oracle Fusion HCM Course details including curriculum, fees, duration, Core HR, Payroll, Absence, Talent, Compensation, certification guidance, and placement support.',
                        'eyebrow' => 'ORACLE FUSION HCM COURSE | CURRICULUM · FEES · CERTIFICATION · PLACEMENT SUPPORT',
                        'h1' => '<span class="text-gradient">Oracle Fusion HCM</span> Course with Complete Curriculum & Job Support',
                        'hero_sub' => 'Explore a complete Oracle Fusion HCM course covering Core HR, Payroll, Absence, Talent, Compensation, OTL, real-time projects, certification guidance, course fee details, and placement preparation.',
                        'primary_cta' => 'Get Course Details',
                        'wa_cta' => 'Ask for HCM Course Fee on WhatsApp →',
                        'form_heading' => 'Get Oracle HCM Course Details',
                        'audience_heading' => 'Is This Oracle Fusion HCM Course Right for You?',
                        'curriculum_heading' => 'Oracle Fusion HCM Course Curriculum',
                        'key_features_heading' => 'Oracle Fusion HCM Course - Key Features',
                        'modules_heading' => 'Oracle Fusion HCM Course Modules',
                        'details_heading' => 'Oracle Fusion HCM Course Details, Duration & Fee',
                        'faq_heading' => 'Oracle Fusion HCM Course FAQs',
                        'final_cta_heading' => 'Want the Oracle HCM Course Fee and Batch Details?',
                        'final_cta_sub' => 'Book a free demo class and get complete details about the Oracle HCM course fee, modules, duration, trainer, projects, and placement support.',
                        'exit_subtitle' => 'Did you know an Oracle Fusion HCM consultant earns an average of ₹10.5L – ₹12.5L per year?'
                    ),
                    'oracle-fusion-hcm-functional-training' => array(
                        'title' => 'Oracle Fusion HCM Functional Training | Core HR, Payroll, Talent',
                        'description' => 'Join Oracle Fusion HCM Functional Training covering Core HR, Payroll, Absence, Talent, Compensation, OTL, functional setup, real-time projects, and placement support.',
                        'eyebrow' => 'ORACLE FUSION HCM FUNCTIONAL TRAINING | CORE HR · PAYROLL · TALENT · ABSENCE',
                        'h1' => '<span class="text-gradient">Oracle Fusion HCM</span> Functional Training with Real-Time Implementation',
                        'hero_sub' => 'Learn Oracle Fusion HCM functional modules including Core HR, Payroll, Absence, Talent Management, Compensation, OTL, and functional setup through live projects, implementation workflows, and expert trainer support.',
                        'primary_cta' => 'Book Functional Demo Class',
                        'wa_cta' => 'Get Functional Training Details on WhatsApp →',
                        'form_heading' => 'Get Your Free Functional Demo Class',
                        'audience_heading' => 'Who Should Join Oracle Fusion HCM Functional Training?',
                        'curriculum_heading' => 'Oracle Fusion HCM Functional Training Curriculum',
                        'key_features_heading' => 'Oracle Fusion HCM Functional Training - Key Features',
                        'modules_heading' => 'Oracle Fusion HCM Functional Modules You Will Master',
                        'details_heading' => 'Oracle Fusion HCM Functional Training Details',
                        'faq_heading' => 'Oracle Fusion HCM Functional Training FAQs',
                        'final_cta_heading' => 'Ready to Build Oracle HCM Functional Skills?',
                        'final_cta_sub' => 'Attend a free demo class and understand how Core HR, Payroll, Talent, Absence, and other functional modules are taught with real-time implementation practice.',
                        'exit_subtitle' => 'Did you know an Oracle Fusion HCM consultant earns an average of ₹10.5L – ₹12.5L per year?'
                    ),
                    'oracle-fusion-hcm-modules-training' => array(
                        'title' => 'Oracle Fusion HCM Modules Training | Payroll, Core HR, Talent, Absence',
                        'description' => 'Master Oracle Fusion HCM modules including Payroll, Core HR, Talent Management, Absence Management, Compensation, OTL, hands-on projects, and placement support.',
                        'eyebrow' => 'ORACLE FUSION HCM MODULES TRAINING | PAYROLL · CORE HR · TALENT · ABSENCE',
                        'h1' => '<span class="text-gradient">Oracle Fusion HCM</span> Modules Training: Core HR, Payroll, Talent & Absence',
                        'hero_sub' => 'Master key Oracle Fusion HCM modules including Core HR, Payroll, Absence Management, Talent Management, Compensation, OTL, and implementation workflows with hands-on practice and expert trainer support.',
                        'primary_cta' => 'Book Module Demo Class',
                        'wa_cta' => 'Get HCM Module Details on WhatsApp →',
                        'form_heading' => 'Get Your Free Module Demo Class',
                        'audience_heading' => 'Who Should Learn Oracle Fusion HCM Modules?',
                        'curriculum_heading' => 'Oracle Fusion HCM Modules Curriculum',
                        'key_features_heading' => 'Oracle Fusion HCM Modules Training - Key Features',
                        'modules_heading' => 'Oracle Fusion HCM Modules You Will Master',
                        'details_heading' => 'Oracle Fusion HCM Modules Training Details',
                        'faq_heading' => 'Oracle Fusion HCM Modules Training FAQs',
                        'final_cta_heading' => 'Want to Learn Payroll, Core HR, Talent and Absence Modules?',
                        'final_cta_sub' => 'Book a free demo class and see how each Oracle HCM module is taught through practical configuration, implementation flows, and real-time project scenarios.',
                        'exit_subtitle' => 'Did you know an Oracle Fusion HCM consultant earns an average of ₹10.5L – ₹12.5L per year?'
                    ),
                    'oracle-fusion-hcm-training-in-pune' => array(
                        'title' => 'Top-Rated Oracle HCM Training in Pune | Live Projects',
                        'description' => 'Join top-rated Oracle Fusion HCM training in Pune. Learn 11 modules through live classes, projects, certification guidance, and placement assistance.',
                        'eyebrow' => 'TOP-RATED ORACLE FUSION HCM TRAINING IN PUNE | LIVE ONLINE · PROJECTS · CERTIFICATION GUIDANCE',
                        'h1' => 'Top-Rated Oracle Fusion HCM Training in Pune with Live Projects',
                        'hero_sub' => 'Build practical Oracle Fusion HCM skills with expert-led live training for Pune learners. Master Core HR, Payroll, Absence, Talent, Compensation, OTL, and implementation workflows with hands-on projects, 6-month HCM instance access, 2-year LMS access, free mock interviews, and placement assistance.',
                        'primary_cta' => 'Book My Free HCM Demo',
                        'wa_cta' => 'Get Pune HCM Batch Details on WhatsApp →',
                        'form_heading' => 'Get Your Free Oracle HCM Demo Class',
                        'audience_heading' => 'Is This Oracle Fusion HCM Course Right for Pune Learners?',
                        'audience_sub' => 'This program is designed for Pune learners who want practical Oracle Fusion HCM skills—not a general HR qualification. The training focuses on enterprise HCM configuration, implementation workflows, Core HR, Payroll, Absence, Talent, Compensation, OTL, reporting, and real project scenarios.',
                        'spec_box_title' => 'Specialized Oracle HCM Training — Not a General HR Course',
                        'spec_box_body' => 'This is not an MBA HR, HR generalist, recruitment, labor-law, or generic human-resources course. It is specialized Oracle Fusion HCM training focused on configuring and implementing enterprise HCM modules in a live Oracle environment.',
                        'cert_card_title' => 'Certification Guidance Built Into Complete HCM Training',
                        'cert_card_body' => 'Certification guidance is included as part of the complete Oracle Fusion HCM learning path. We help learners understand relevant certification topics and preparation requirements, but the program is not an exam-only, voucher-only, dumps, or certification-questions service.',
                        'curriculum_heading' => 'Oracle Fusion HCM Training Curriculum for Pune Learners',
                        'curriculum_sub' => 'Follow a complete, expert-guided learning path across 11 Oracle Fusion HCM modules with 60+ hours of live instruction, practical configuration exercises, case studies, and a real-time implementation project.',
                        'key_features_heading' => 'Why Pune Learners Choose This Oracle Fusion HCM Training',
                        'modules_heading' => 'Master 11 Oracle Fusion HCM Modules',
                        'modules_sub' => 'Build complete HCM implementation skills across Core HR, Payroll, Absence, Talent, Compensation, Goal Management, Performance, Security, OTL, Profile Management, and reporting.',
                        'career_heading' => 'Build Career-Ready Oracle HCM Skills in Pune',
                        'career_sub' => 'Move from learning concepts to configuring real Oracle HCM workflows. Build the practical knowledge, project exposure, interview confidence, and functional skills required for Oracle Fusion HCM support and consulting opportunities.',
                        'details_heading' => 'Oracle Fusion HCM Training in Pune — Duration, Access and Support',
                        'faq_heading' => 'Oracle Fusion HCM Training in Pune FAQs',
                        'final_cta_heading' => 'Ready to Master Oracle Fusion HCM in Pune?',
                        'final_cta_sub' => 'Book a free live demo and explore the trainer, 11-module curriculum, projects, 6-month HCM instance access, 2-year LMS access, certification guidance, free mock interviews, and placement assistance before enrolling.',
                        'exit_subtitle' => 'Did you know an Oracle Fusion HCM consultant in Pune earns an average of ₹10.5L – ₹12.5L per year?',
                        'details_table' => '
                        <table class="details-table">
                            <tbody>
                                <tr>
                                    <td><strong>Duration</strong></td>
                                    <td>2.5 months, including a real-time project</td>
                                </tr>
                                <tr>
                                    <td><strong>Live Training</strong></td>
                                    <td>60+ hours</td>
                                </tr>
                                <tr>
                                    <td><strong>Modules</strong></td>
                                    <td>11 Oracle Fusion HCM modules</td>
                                </tr>
                                <tr>
                                    <td><strong>Mode</strong></td>
                                    <td>Live online training for Pune learners</td>
                                </tr>
                                <tr>
                                    <td><strong>HCM Instance Access</strong></td>
                                    <td>6 months</td>
                                </tr>
                                <tr>
                                    <td><strong>LMS Access</strong></td>
                                    <td>2 years</td>
                                </tr>
                                <tr>
                                    <td><strong>Mock Interviews</strong></td>
                                    <td>Free</td>
                                </tr>
                                <tr>
                                    <td><strong>Certification</strong></td>
                                    <td>Guidance and preparation support included</td>
                                </tr>
                                <tr>
                                    <td><strong>Placement</strong></td>
                                    <td>100% placement assistance; no guaranteed-job claim</td>
                                </tr>
                                <tr>
                                    <td><strong>Prerequisites</strong></td>
                                    <td>No coding required; no prior Oracle experience required</td>
                                </tr>
                            </tbody>
                        </table>',
                        'faq_block' => '
                <div class="faq-accordion-wrapper">
                    <!-- Q1 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Is this a general HR course?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                No. This is specialized Oracle Fusion HCM functional training. It focuses on configuring and implementing enterprise HCM modules rather than general HR theory, recruitment basics, labor law, or MBA HR topics.
                            </p>
                        </div>
                    </div>

                    <!-- Q2 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Do you provide Oracle HCM certification?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                We provide certification guidance and preparation support as part of the complete HCM course. We do not provide an exam-only, voucher-only, dumps, or certification-questions service.
                            </p>
                        </div>
                    </div>

                    <!-- Q3 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Do I need an HR or coding background?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                No coding is required, and prior Oracle experience is not mandatory. The course starts with the required HCM and functional foundations before moving into implementation.
                            </p>
                        </div>
                    </div>

                    <!-- Q4 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Is the training available for Pune learners?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                Yes. Pune learners can attend live online, instructor-led sessions, interact with the trainer, access recordings, practise on the HCM instance, and complete real-time project exercises.
                            </p>
                        </div>
                    </div>

                    <!-- Q5 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">How long can I access the Oracle HCM instance?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                Students receive six months of Oracle Fusion HCM instance access for practical exercises and implementation practice.
                            </p>
                        </div>
                    </div>

                    <!-- Q6 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">How long is LMS access available?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                Students receive two years of LMS access for recordings, materials, lab guides, and course resources.
                            </p>
                        </div>
                    </div>

                    <!-- Q7 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Are mock interviews included?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                Yes. Free mock interviews, resume preparation support, guided questions, and interview-readiness assistance are included.
                            </p>
                        </div>
                    </div>

                    <!-- Q8 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Is placement guaranteed?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                No job is guaranteed. Tech Leads IT provides 100% placement assistance through resume support, mock interviews, job-readiness guidance, and opportunity assistance.
                            </p>
                        </div>
                    </div>
                </div>'
                    ),
                    'oracle-fusion-hcm-training-in-chennai' => array(
                        'title' => 'Expert-Led Oracle HCM Training in Chennai | Live Projects',
                        'description' => 'Join expert-led Oracle Fusion HCM training in Chennai. Learn 11 modules through live classes, projects, certification guidance, and placement assistance.',
                        'eyebrow' => 'EXPERT-LED ORACLE FUSION HCM TRAINING IN CHENNAI | LIVE ONLINE · PROJECTS · CERTIFICATION GUIDANCE',
                        'h1' => 'Expert-Led Oracle Fusion HCM Training in Chennai with Live Projects',
                        'hero_sub' => 'Build practical Oracle Fusion HCM skills with expert-led live training for Chennai learners. Master Core HR, Payroll, Absence, Talent, Compensation, OTL, and implementation workflows with hands-on projects, 6-month HCM instance access, 2-year LMS access, free mock interviews, and placement assistance.',
                        'primary_cta' => 'Book My Free HCM Demo',
                        'wa_cta' => 'Get Chennai HCM Batch Details on WhatsApp →',
                        'form_heading' => 'Get Your Free Oracle HCM Demo Class',
                        'audience_heading' => 'Is This Oracle Fusion HCM Course Right for Chennai Learners?',
                        'audience_sub' => 'This program is designed for Chennai learners who want practical Oracle Fusion HCM skills—not a general HR qualification. The training focuses on enterprise HCM configuration, implementation workflows, Core HR, Payroll, Absence, Talent, Compensation, OTL, reporting, and real project scenarios.',
                        'spec_box_title' => 'Specialized Oracle HCM Training — Not a General HR Course',
                        'spec_box_body' => 'This is not an MBA HR, HR generalist, recruitment, labor-law, or generic human-resources course. It is specialized Oracle Fusion HCM training focused on configuring and implementing enterprise HCM modules in a live Oracle environment.',
                        'cert_card_title' => 'Certification Guidance Built Into Complete HCM Training',
                        'cert_card_body' => 'Certification guidance is included as part of the complete Oracle Fusion HCM learning path. We help learners understand relevant certification topics and preparation requirements, but the program is not an exam-only, voucher-only, dumps, or certification-questions service.',
                        'curriculum_heading' => 'Oracle Fusion HCM Training Curriculum for Chennai Learners',
                        'curriculum_sub' => 'Follow a complete, expert-guided learning path across 11 Oracle Fusion HCM modules with 60+ hours of live instruction, practical configuration exercises, case studies, and a real-time implementation project.',
                        'key_features_heading' => 'Why Chennai Learners Choose This Oracle Fusion HCM Training',
                        'modules_heading' => 'Master 11 Oracle Fusion HCM Modules',
                        'modules_sub' => 'Build complete HCM implementation skills across Core HR, Payroll, Absence, Talent, Compensation, Goal Management, Performance, Security, OTL, Profile Management, and reporting.',
                        'career_heading' => 'Build Career-Ready Oracle HCM Skills in Chennai',
                        'career_sub' => 'Move from learning concepts to configuring real Oracle HCM workflows. Build the practical knowledge, project exposure, interview confidence, and functional skills required for Oracle Fusion HCM support and consulting opportunities.',
                        'details_heading' => 'Oracle Fusion HCM Training in Chennai — Duration, Access and Support',
                        'faq_heading' => 'Oracle Fusion HCM Training in Chennai FAQs',
                        'final_cta_heading' => 'Ready to Master Oracle Fusion HCM in Chennai?',
                        'final_cta_sub' => 'Book a free live demo and explore the trainer, 11-module curriculum, projects, 6-month HCM instance access, 2-year LMS access, certification guidance, free mock interviews, and placement assistance before enrolling.',
                        'exit_subtitle' => 'Did you know an Oracle Fusion HCM consultant in Chennai earns an average of ₹10.5L – ₹12.5L per year?',
                        'details_table' => '
                        <table class="details-table">
                            <tbody>
                                <tr>
                                    <td><strong>Duration</strong></td>
                                    <td>2.5 months, including a real-time project</td>
                                </tr>
                                <tr>
                                    <td><strong>Live Training</strong></td>
                                    <td>60+ hours</td>
                                </tr>
                                <tr>
                                    <td><strong>Modules</strong></td>
                                    <td>11 Oracle Fusion HCM modules</td>
                                </tr>
                                <tr>
                                    <td><strong>Mode</strong></td>
                                    <td>Live online training for Chennai learners</td>
                                </tr>
                                <tr>
                                    <td><strong>HCM Instance Access</strong></td>
                                    <td>6 months</td>
                                </tr>
                                <tr>
                                    <td><strong>LMS Access</strong></td>
                                    <td>2 years</td>
                                </tr>
                                <tr>
                                    <td><strong>Mock Interviews</strong></td>
                                    <td>Free</td>
                                </tr>
                                <tr>
                                    <td><strong>Certification</strong></td>
                                    <td>Guidance and preparation support included</td>
                                </tr>
                                <tr>
                                    <td><strong>Placement</strong></td>
                                    <td>100% placement assistance; no guaranteed-job claim</td>
                                </tr>
                                <tr>
                                    <td><strong>Prerequisites</strong></td>
                                    <td>No coding required; no prior Oracle experience required</td>
                                </tr>
                            </tbody>
                        </table>',
                        'faq_block' => '
                <div class="faq-accordion-wrapper">
                    <!-- Q1 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Is this a general HR course?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                No. This is specialized Oracle Fusion HCM functional training. It focuses on configuring and implementing enterprise HCM modules rather than general HR theory, recruitment basics, labor law, or MBA HR topics.
                            </p>
                        </div>
                    </div>

                    <!-- Q2 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Do you provide Oracle HCM certification?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                We provide certification guidance and preparation support as part of the complete HCM course. We do not provide an exam-only, voucher-only, dumps, or certification-questions service.
                            </p>
                        </div>
                    </div>

                    <!-- Q3 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Do I need an HR or coding background?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                No coding is required, and prior Oracle experience is not mandatory. The course starts with the required HCM and functional foundations before moving into implementation.
                            </p>
                        </div>
                    </div>

                    <!-- Q4 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Is the training available for Chennai learners?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                Yes. Chennai learners can attend live online, instructor-led sessions, interact with the trainer, access recordings, practise on the HCM instance, and complete real-time project exercises.
                            </p>
                        </div>
                    </div>

                    <!-- Q5 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">How long can I access the Oracle HCM instance?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                Students receive six months of Oracle Fusion HCM instance access for practical exercises and implementation practice.
                            </p>
                        </div>
                    </div>

                    <!-- Q6 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">How long is LMS access available?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                Students receive two years of LMS access for recordings, materials, lab guides, and course resources.
                            </p>
                        </div>
                    </div>

                    <!-- Q7 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Are mock interviews included?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                Yes. Free mock interviews, resume preparation support, guided questions, and interview-readiness assistance are included.
                            </p>
                        </div>
                    </div>

                    <!-- Q8 -->
                    <div class="faq-item">
                        <button class="faq-trigger" aria-expanded="false">
                            <span class="faq-question">Is placement guaranteed?</span>
                            <span class="faq-chevron"></span>
                        </button>
                        <div class="faq-body">
                            <p class="faq-answer">
                                No job is guaranteed. Tech Leads IT provides 100% placement assistance through resume support, mock interviews, job-readiness guidance, and opportunity assistance.
                            </p>
                        </div>
                    </div>
                </div>'
                    )
                );

                if (isset($slug_replacements[$slug])) {
                    $v = $slug_replacements[$slug];
                    
                    // 1. Title replacement
                    $html_content = preg_replace('/<title>.*?<\/title>/i', '<title>' . $v['title'] . '</title>', $html_content);
                    
                    // 2. Meta description replacement
                    $html_content = preg_replace('/<meta\s+name="description"\s+content=".*?"\s*\/?>/i', '<meta name="description" content="' . esc_attr($v['description']) . '" />', $html_content);
                    
                    // 3. Eyebrow injection (above headline-container) - DISABLED
                    // if (!empty($v['eyebrow'])) {
                    //     $eyebrow_html = '<span class="eyebrow">' . esc_html($v['eyebrow']) . '</span>';
                    //     $html_content = str_replace('<div class="headline-container">', $eyebrow_html . "\n                    " . '<div class="headline-container">', $html_content);
                    // }
                    
                    // 4. H1 Headline replacement
                    $html_content = preg_replace('/<h1 id="hero-headline" class="hero-title">.*?<\/h1>/is', '<h1 id="hero-headline" class="hero-title">' . $v['h1'] . '</h1>', $html_content);
                    
                    // 5. Hero Subtitle replacement
                    $html_content = preg_replace('/<p class="hero-subtitle">.*?<\/p>/is', '<p class="hero-subtitle">' . esc_html($v['hero_sub']) . '</p>', $html_content);
                    
                    // 6. Primary CTA button replacement (two occurrences)
                    $html_content = str_replace('Book Your Free Demo Class', $v['primary_cta'], $html_content);
                    
                    // 7. WhatsApp CTA replacement
                    $html_content = str_replace('Talk to a Counselor on WhatsApp →', $v['wa_cta'], $html_content);
                    
                    // 8. Form headings replacement
                    $html_content = str_replace('<h3 class="form-title">Get Your Free Demo Class</h3>', '<h3 class="form-title">' . esc_html($v['form_heading']) . '</h3>', $html_content);
                    
                    // 9. Audience section heading replacement
                    $html_content = str_replace('<h2 class="section-title">Is This Oracle Fusion HCM Course Right for You?</h2>', '<h2 class="section-title">' . esc_html($v['audience_heading']) . '</h2>', $html_content);
                    
                    // 10. Curriculum section heading replacement
                    $html_content = str_replace('<h2 class="section-title">Oracle Fusion HCM Course Curriculum</h2>', '<h2 class="section-title">' . esc_html($v['curriculum_heading']) . '</h2>', $html_content);
                    
                    // 11. Key features section heading replacement
                    $html_content = str_replace('<h2 class="section-title">Oracle Fusion HCM Training - Key Features</h2>', '<h2 class="section-title">' . esc_html($v['key_features_heading']) . '</h2>', $html_content);
                    
                    // 12. Modules section heading replacement
                    $html_content = str_replace('<h3 class="snapshot-title text-center">Oracle Fusion HCM Modules You Will Master</h3>', '<h3 class="snapshot-title text-center">' . esc_html($v['modules_heading']) . '</h3>', $html_content);
                    $html_content = str_replace('<h3 class="snapshot-title text-center">Tools & Modules You Will Master</h3>', '<h3 class="snapshot-title text-center">' . esc_html($v['modules_heading']) . '</h3>', $html_content);
                    
                    // 13. Details section heading replacement
                    $html_content = str_replace('<h2 class="section-title">Program Details</h2>', '<h2 class="section-title">' . esc_html($v['details_heading']) . '</h2>', $html_content);
                    
                    // 14. FAQ section heading replacement
                    $html_content = str_replace('<h2 class="section-title">Frequently Asked Questions</h2>', '<h2 class="section-title">' . esc_html($v['faq_heading']) . '</h2>', $html_content);
                    
                    // 15. Final CTA heading and subheading replacement
                    $html_content = str_replace('<h2 class="final-title">Ready to Start Your Oracle Fusion HCM Career?</h2>', '<h2 class="final-title">' . esc_html($v['final_cta_heading']) . '</h2>', $html_content);
                    $html_content = str_replace('<h2 class="final-title">Ready to Get Incubated in Oracle Fusion HCM?</h2>', '<h2 class="final-title">' . esc_html($v['final_cta_heading']) . '</h2>', $html_content);
                    
                    $html_content = preg_replace('/<p class="final-subtitle">.*?<\/p>/is', '<p class="final-subtitle">' . esc_html($v['final_cta_sub']) . '</p>', $html_content);
                    
                    // 16. Exit Intent subtitle replacement
                    if (isset($v['exit_subtitle'])) {
                        $html_content = str_replace('<p class="exit-subtitle">Did you know an Oracle Fusion HCM consultant in Hyderabad earns an average of ₹10.5L – ₹12.5L per year?</p>', '<p class="exit-subtitle">' . esc_html($v['exit_subtitle']) . '</p>', $html_content);
                    }
                    
                    // 17. Audience section subtitle / intro replacement
                    if (isset($v['audience_sub'])) {
                        $html_content = str_replace('<p class="section-subtitle">Gain expertise in Human Capital Management with training designed for learners at every level - no prior Oracle experience required.</p>', '<p class="section-subtitle">' . esc_html($v['audience_sub']) . '</p>', $html_content);
                    }
                    
                    // 18. Specialization clarification box replacement
                    if (isset($v['spec_box_title']) && isset($v['spec_box_body'])) {
                        $html_content = str_replace('<h3>Why Oracle Fusion HCM Skills Matter for HR Careers</h3>', '<h3>' . esc_html($v['spec_box_title']) . '</h3>', $html_content);
                        $html_content = preg_replace('/<p class="warning-text">.*?<\/p>/is', '<p class="warning-text">' . esc_html($v['spec_box_body']) . '</p>', $html_content);
                    }
                    
                    // 19. Certification card text replacement
                    if (isset($v['cert_card_title']) && isset($v['cert_card_body'])) {
                        $html_content = str_replace('<h3>Prepare for Oracle Cloud Certification</h3>', '<h3>' . esc_html($v['cert_card_title']) . '</h3>', $html_content);
                        $html_content = str_replace('<p>This program fully maps to and prepares you for the following global credential exam:</p>', '<p>' . esc_html($v['cert_card_body']) . '</p>', $html_content);
                    }
                    
                    // 20. Curriculum section subtitle replacement
                    if (isset($v['curriculum_sub'])) {
                        $html_content = str_replace('<p class="section-subtitle">A detailed overview of our Oracle Fusion HCM training course, including all modules, technical concepts, and more.</p>', '<p class="section-subtitle">' . esc_html($v['curriculum_sub']) . '</p>', $html_content);
                    }
                    
                    // 21. Details table replacement
                    if (isset($v['details_table'])) {
                        $html_content = preg_replace('/<div class="details-table-wrapper">.*?<\/div>/is', '<div class="details-table-wrapper">' . $v['details_table'] . '</div>', $html_content);
                    }
                    
                    // 22. FAQ block replacement
                    if (isset($v['faq_block'])) {
                        $html_content = preg_replace('/<div class="faq-accordion-wrapper">.*?<\/div>\s*<\/div>\s*<\/div>\s*<\/section>\s*<!-- Final CTA Section -->/is', $v['faq_block'] . "\n            </div>\n        </section>\n\n        <!-- Final CTA Section -->", $html_content);
                    }
                }

                // Force HTTP status header to 200 OK (overriding WordPress automatic 404 query status)
                status_header(200);

                // Output headers and HTML content
                header('Content-Type: text/html; charset=utf-8');
                header('X-Robots-Tag: index, follow');

                // Gracefully handle HTTP HEAD requests (used by Google AdsBot crawlers) without hanging sockets
                if (isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'HEAD') {
                    header('Content-Length: ' . strlen($html_content));
                    exit;
                }

                echo techleadsit_with_tracking($html_content);
                exit;
            }
        }
    }
}

// 2. SECURE API: Register WP REST API endpoint for secure lead routing to TeleCRM
add_action('rest_api_init', function () {
    register_rest_route('techleadsit/v1', '/submit-lead', array(
        'methods' => 'POST',
        'callback' => 'techleadsit_handle_crm_lead',
        'permission_callback' => '__return_true'
    ));
    register_rest_route('techleadsit/v1', '/send-otp', array(
        'methods' => 'POST',
        'callback' => 'techleadsit_handle_send_otp',
        'permission_callback' => '__return_true'
    ));
    register_rest_route('techleadsit/v1', '/verify-otp', array(
        'methods' => 'POST',
        'callback' => 'techleadsit_handle_verify_otp',
        'permission_callback' => '__return_true'
    ));
});

/**
 * Resolves geolocation data array (City, State, Country) from a given IP address using ip-api.com
 */
function techleadsit_get_ip_geo_data($ip) {
    $default = array(
        'city' => '',
        'state' => '',
        'country' => '',
        'location' => 'Unknown'
    );
    
    if (empty($ip) || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return $default;
    }
    
    // Ignore private/local IP ranges
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return array_merge($default, array('location' => 'Local/Private IP'));
    }

    $geo_url = 'http://ip-api.com/json/' . $ip;
    $response = wp_remote_get($geo_url, array('timeout' => 3));

    if (is_wp_error($response)) {
        return array_merge($default, array('location' => 'Geo API Error'));
    }

    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);

    if (is_array($data) && ($data['status'] ?? '') === 'success') {
        $city = $data['city'] ?? '';
        $state = $data['regionName'] ?? '';
        $country = $data['country'] ?? '';

        $parts = array_filter(array($city, $state, $country));
        $location = !empty($parts) ? implode(', ', $parts) : 'Unknown Location';
        
        return array(
            'city' => $city,
            'state' => $state,
            'country' => $country,
            'location' => $location
        );
    }

    return array_merge($default, array('location' => 'Location Not Found'));
}

function techleadsit_handle_crm_lead(WP_REST_Request $request) {
    $params = $request->get_json_params();

    // Validate name and 10-digit phone number
    $name = sanitize_text_field($params['name'] ?? '');
    $phone = sanitize_text_field($params['phone'] ?? '');
    $email = sanitize_email($params['email'] ?? '');
    $role = sanitize_text_field($params['role'] ?? '');
    $salary = sanitize_text_field($params['salary'] ?? '');
    $experience = sanitize_text_field($params['experience'] ?? '');
    $landing_page = esc_url_raw($params['landing_page'] ?? '');
    $location = sanitize_text_field($params['location'] ?? '');
    $scm_year = sanitize_text_field($params['scm_year'] ?? '');

    // Extract conversational form parameters with fallback to legacy keys (role/salary/experience)
    $language = sanitize_text_field($params['language'] ?? '');
    $segment = sanitize_text_field($params['segment'] ?? $params['role'] ?? '');
    $motivation = sanitize_text_field($params['motivation'] ?? $params['salary'] ?? '');
    $background = sanitize_text_field($params['background'] ?? $params['experience'] ?? '');

    // Normalize experience level to human-friendly Exp Level
    $exp_mapping = array(
        'none' => 'Fresher',
        'fresher' => 'Fresher',
        'hr_only' => 'Experienced',
        'ebs' => 'Experienced',
        'fusion' => 'Experienced',
        'pro' => 'Experienced',
        'hr' => 'Experienced',
        'owner' => 'Recruitment / Hiring Manager',
        'Not Provided' => 'Not Provided'
    );
    
    // Map raw experience if available, otherwise check segment
    $normalized_exp = $exp_mapping[$background] ?? $exp_mapping[$segment] ?? $experience;
    if (empty($normalized_exp) || $normalized_exp === 'Not Provided') {
        $normalized_exp = 'Fresher'; // default fallback
    }
    $experience = $normalized_exp;

    // Build comprehensive remarks text summarizing conversational choices
    $remarks_parts = array();
    if (!empty($language) && $language !== 'Not Provided') {
        $remarks_parts[] = "Language: " . $language;
    }
    if (!empty($segment) && $segment !== 'Not Provided') {
        $segment_labels = array(
            'fresher' => 'Fresher/Student (New to HR/IT)',
            'pro' => 'IT/ERP Professional (Switching to HCM)',
            'hr' => 'HR Professional (Upskilling)',
            'owner' => 'Recruitment / Hiring Manager'
        );
        $segment_val = $segment_labels[$segment] ?? $segment;
        $remarks_parts[] = "Segment: " . $segment_val;
    }
    if (!empty($motivation) && $motivation !== 'Not Provided') {
        $motivation_labels = array(
            'job' => 'Land my first job in HCM',
            'switch' => 'Switch careers / get a higher package',
            'cert' => 'Get certified for my current role',
            'team' => 'Upskill for better career growth'
        );
        $motivation_val = $motivation_labels[$motivation] ?? $motivation;
        $remarks_parts[] = "Goal: " . $motivation_val;
    }
    if (!empty($background) && $background !== 'Not Provided') {
        $background_labels = array(
            'none' => 'None - starting fresh',
            'hr_only' => 'Some HR experience, no Oracle',
            'ebs' => 'Used Oracle EBS or another ERP',
            'fusion' => 'Already work on Fusion HCM'
        );
        $background_val = $background_labels[$background] ?? $background;
        $remarks_parts[] = "Background: " . $background_val;
    }

    // Default remarks if empty
    if (empty($remarks_parts)) {
        $remarks_text = "Oracle Fusion HCM Course Lead";
    } else {
        $remarks_text = implode(" | ", $remarks_parts);
    }

    // Auto-detect real IP address and resolve location via Geolocation API
    $user_ip = '';
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $user_ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $user_ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        $ip_list = explode(',', $user_ip);
        $user_ip = trim($ip_list[0]);
    } else {
        $user_ip = $_SERVER['REMOTE_ADDR'] ?? '';
    }

    $geo_data = techleadsit_get_ip_geo_data($user_ip);
    $ip_location = $geo_data['location'];
    $city = $geo_data['city'];
    $state = $geo_data['state'];
    $country = $geo_data['country'];

    if (empty($location) || $location === 'Unknown') {
        $location = $ip_location;
    }

    // Verify OTP first if email is provided, unless bypassed for specific landing pages
    $bypass_otp = false;
    if (!empty($landing_page) && (
        strpos($landing_page, 'oracle-fusion-scm-training') !== false || 
        strpos($landing_page, 'scm-training') !== false ||
        strpos($landing_page, 'rise-form-16465496') !== false ||
        strpos($landing_page, 'free-sql-training-44819') !== false ||
        strpos($landing_page, 'oracle-fusion-hcm') !== false ||
        strpos($landing_page, 'f-hcm-course') !== false ||
        strpos($landing_page, 'mb-hr-to') !== false
    )) {
        $bypass_otp = true;
    }

    if (!empty($email) && !$bypass_otp) {
        $is_verified = get_transient('techleads_verified_' . md5($email));
        if ($is_verified === false || $is_verified !== '1') {
            return new WP_REST_Response(array('success' => false, 'message' => 'Please verify your email address first using OTP.'), 400);
        }
    }

    // Check if phone was verified via VISPL SMS OTP
    $clean_phone = techleadsit_clean_phone($phone);
    $phone_hash = md5($clean_phone);
    $is_phone_verified = !empty(get_transient('techleads_verified_' . $phone_hash));

    // Determine whether OTP was required for this specific landing page
    $page_otp_required = true;
    $lead_slug = '';
    if (!empty($landing_page)) {
        $lead_path = trim((string)parse_url($landing_page, PHP_URL_PATH), '/');
        $lead_slug = $lead_path;
    }
    if (!empty($lead_slug)) {
        $course_id = techleadsit_find_course_for_slug($lead_slug);
        $course_opts = techleadsit_get_course_options($course_id);
        $otp_master = isset($course_opts['otp_verification_enabled']) ? (bool)$course_opts['otp_verification_enabled'] : true;
        $disabled_slugs = isset($course_opts['otp_disabled_slugs']) && is_array($course_opts['otp_disabled_slugs']) ? $course_opts['otp_disabled_slugs'] : array();
        $page_otp_required = $otp_master && empty($disabled_slugs[$lead_slug]);
    }

    // Capture the 16 tracking fields
    $fbp = sanitize_text_field($params['fbp'] ?? '');
    $fbc = sanitize_text_field($params['fbc'] ?? '');
    $fb_ad = sanitize_text_field($params['fb_ad'] ?? ($params['ad_name'] ?? ''));
    $fb_campaign = sanitize_text_field($params['fb_campaign'] ?? ($params['campaign_name'] ?? ''));
    $fb_adset_name = sanitize_text_field($params['fb_adset_name'] ?? ($params['adset_name'] ?? ''));
    $fb_adset_id = sanitize_text_field($params['fb_adset_id'] ?? ($params['adset_id'] ?? ''));
    $fb_lead_id = sanitize_text_field($params['fb_lead_id'] ?? ($params['lead_id'] ?? ''));
    $gclid = sanitize_text_field($params['gclid'] ?? '');
    $gbraid = sanitize_text_field($params['gbraid'] ?? '');
    $wbraid = sanitize_text_field($params['wbraid'] ?? '');
    $fbclid = sanitize_text_field($params['fbclid'] ?? '');
    $ga_client_id = sanitize_text_field($params['ga_client_id'] ?? '');
    $session_id = sanitize_text_field($params['session_id'] ?? '');
    $utm_source = sanitize_text_field($params['utm_source'] ?? 'Direct');
    $utm_medium = sanitize_text_field($params['utm_medium'] ?? '');
    $utm_campaign = sanitize_text_field($params['utm_campaign'] ?? '');
    $utm_adgroup = sanitize_text_field($params['utm_adgroup'] ?? '');
    $utm_term = sanitize_text_field($params['utm_term'] ?? '');
    $utm_content = sanitize_text_field($params['utm_content'] ?? '');
    $referrer = sanitize_text_field($params['referrer'] ?? '');

    // If it's one of the two HCM landing pages, customize and normalize course name and source
    if (!empty($landing_page) && (
        strpos($landing_page, 'f-hcm-course') !== false ||
        strpos($landing_page, 'mb-hr-to') !== false ||
        strpos($landing_page, 'oracle-fusion-hcm') !== false
    )) {
        $scm_year = 'Oracle Fusion HCM';
        
        $normalized_source = 'Direct';
        if (!empty($utm_source) && strtolower($utm_source) !== 'direct') {
            if (stripos($utm_source, 'google') !== false) {
                $normalized_source = 'Google Ads';
            } elseif (stripos($utm_source, 'facebook') !== false || stripos($utm_source, 'fb') !== false || stripos($utm_source, 'ig') !== false || stripos($utm_source, 'instagram') !== false) {
                $normalized_source = 'Facebook Ads';
            } else {
                $normalized_source = $utm_source;
            }
        } else {
            if (!empty($gclid) || !empty($gbraid) || !empty($wbraid)) {
                $normalized_source = 'Google Ads';
            } elseif (!empty($fbclid)) {
                $normalized_source = 'Facebook Ads';
            } elseif (!empty($referrer) && $referrer !== 'direct') {
                $normalized_source = $referrer;
            }
        }
        $utm_source = $normalized_source;
    }

    if (empty($name) || !preg_match('/^\+?[0-9]{7,15}$/', $phone)) {
        return new WP_REST_Response(array('success' => false, 'message' => 'Invalid validation requirements.'), 400);
    }

    if (!empty($params['email']) && !is_email($email)) {
        return new WP_REST_Response(array('success' => false, 'message' => 'Please enter a valid email address.'), 400);
    }

    // -------------------------------------------------------------
    // TELECRM API INTEGRATION CONFIGURATION
    // -------------------------------------------------------------
    // For security on public repos, define 'TELECRM_API_KEY' in your server's wp-config.php:
    // define('TELECRM_API_KEY', 'your-actual-api-key-here');
    $api_key = techleadsit_telecrm_key();
    $telecrm_api_url = 'https://next.telecrm.in/api/b1/enterprise/' . $api_key . '/autoupdatelead'; 

    // Get current date/time in Indian Standard Time (IST)
    $date_ist = new DateTime("now", new DateTimeZone("Asia/Kolkata"));
    $lead_date = $date_ist->format("Y-m-d H:i:s");

    // Humanize profile segment and goal values for clean CRM records
    $segment_map = array(
        'grad' => 'Student / Fresh Graduate',
        'pro' => 'Working Professional',
        'career_gap' => 'Career Gap / Returning to Tech',
        'owner' => 'Recruitment / Hiring Manager'
    );
    $goal_map = array(
        'job' => 'Land first job in Oracle Fusion HCM',
        'switch' => 'Switch careers / get a higher package',
        'cert' => 'Get certified for current role',
        'team' => 'Upskill for better career growth'
    );
    $human_profile = $segment_map[$role] ?? ($segment_map[$params['segment'] ?? ''] ?? $role);
    $human_goal = $goal_map[$salary] ?? ($goal_map[$params['motivation'] ?? ''] ?? $salary);
    if (empty($human_profile)) $human_profile = 'Working Professional';
    if (empty($human_goal)) $human_goal = 'Career switch to Oracle Fusion HCM';
    if (empty($call_time)) $call_time = 'Anytime / Call as soon as possible';

    // Format clean professional remarks
    $formatted_remarks = "Preferred Call Time: " . $call_time . " | Profile: " . $human_profile . " | Goal: " . $human_goal . " | Language: " . ($params['language'] ?? 'English');

    $final_source = !empty($utm_source) ? $utm_source : 'Website - Direct';
    $final_course = !empty($scm_year) ? $scm_year : 'Oracle Fusion HCM';
    $final_city = !empty($city) ? $city : (!empty($location) ? $location : 'Hyderabad');
    $final_state = !empty($state) ? $state : 'Telangana';

    // Build the payload matching exact TeleCRM field labels and system keys
    $payload = array(
        'fields' => array(
            'name' => $name,
            'phone' => (strpos($phone, '+') === 0) ? $phone : '+91' . $phone,
            'email' => $email,
            'role' => $human_profile,
            'salary' => $human_goal,
            'experience' => $human_profile,
            
            // Exact TeleCRM Field Labels (from user dashboard)
            'Course Name' => $final_course,
            'Course Name 2' => $final_course,
            'course_name' => $final_course,
            'coursename' => $final_course,
            'course' => $final_course,
            'scm_year' => $final_course,
            'scmyear' => $final_course,
            
            'Lead Source' => $final_source,
            'lead_source' => $final_source,
            'leadsource' => $final_source,
            'source' => $final_source,
            'utmsource' => $final_source,
            'utm_source' => $final_source,
            
            'Lead date' => $lead_date,
            'lead_date' => $lead_date,
            'leaddate' => $lead_date,
            'leadDate' => $lead_date,
            'date' => $lead_date,
            'Date' => $lead_date,
            
            'Your preferred time to call' => $call_time,
            'your_preferred_time_to_call' => $call_time,
            'preferred_call_time' => $call_time,
            'call_time' => $call_time,
            'call_slot' => $call_time,
            
            'City Name' => $final_city,
            'city_name' => $final_city,
            'cityname' => $final_city,
            'city' => $final_city,
            'location' => $final_city,
            'State Name' => $final_state,
            'state_name' => $final_state,
            'statename' => $final_state,
            'state' => $final_state,
            'country' => $country,
            'ipaddress' => $user_ip,
            'iplocation' => $ip_location,
            
            'Mode of Training' => 'Online Live Interactive Batch',
            'mode_of_training' => 'Online Live Interactive Batch',
            'Exp Level' => $human_profile,
            'exp_level' => $human_profile,
            'explevel' => $human_profile,
            
            'Remarks' => $formatted_remarks,
            'remarks' => $formatted_remarks,
            'description' => $formatted_remarks,
            'comments' => $formatted_remarks,
            'notes' => $formatted_remarks,
            
            // Mobile SMS OTP Verification Status
            'Phone Verified' => $is_phone_verified ? 'Yes' : ($page_otp_required ? 'No' : 'Bypassed'),
            'phone_verified' => $is_phone_verified ? 'Yes' : ($page_otp_required ? 'No' : 'Bypassed'),
            'OTP Status' => $is_phone_verified ? 'Verified via 4-Digit SMS' : ($page_otp_required ? 'Unverified' : 'Bypassed (OTP Not Required)'),
            
            // Dedicated Facebook Ads Fields (exact TeleCRM dashboard labels)
            'Facebook Ad' => $fb_ad ?: ((stripos($final_source, 'facebook') !== false || !empty($fbclid)) ? $utm_content : ''),
            'Facebook Campaign' => $fb_campaign ?: ((stripos($final_source, 'facebook') !== false || !empty($fbclid)) ? $utm_campaign : ''),
            'Facebook Ad set Name' => $fb_adset_name ?: ((stripos($final_source, 'facebook') !== false || !empty($fbclid)) ? $utm_adgroup : ''),
            'Facebook Ad set ID' => $fb_adset_id,
            'Facebook Lead ID' => $fb_lead_id,

            // Tracking fields
            'landingpage' => $landing_page ?: ($params['landing_page'] ?? ''),
            'landing_page' => $landing_page ?: ($params['landing_page'] ?? ''),
            'referrer' => $referrer ?: ($params['referrer'] ?? 'Direct'),
            'utmmedium' => $utm_medium ?: ($params['utm_medium'] ?? ''),
            'utm_medium' => $utm_medium ?: ($params['utm_medium'] ?? ''),
            'utmcampaign' => $utm_campaign ?: ($params['utm_campaign'] ?? ''),
            'utm_campaign' => $utm_campaign ?: ($params['utm_campaign'] ?? ''),
            'utmadgroup' => $utm_adgroup ?: ($params['utm_adgroup'] ?? ''),
            'utm_adgroup' => $utm_adgroup ?: ($params['utm_adgroup'] ?? ''),
            'utmterm' => $utm_term ?: ($params['utm_term'] ?? ''),
            'utm_term' => $utm_term ?: ($params['utm_term'] ?? ''),
            'utmcontent' => $utm_content ?: ($params['utm_content'] ?? ''),
            'utm_content' => $utm_content ?: ($params['utm_content'] ?? ''),
            'gclid' => $gclid ?: ($params['gclid'] ?? ''),
            'gbraid' => $gbraid ?: ($params['gbraid'] ?? ''),
            'wbraid' => $wbraid ?: ($params['wbraid'] ?? ''),
            'fbclid' => $fbclid ?: ($params['fbclid'] ?? ''),
            'fbp' => $fbp ?: ($params['fbp'] ?? ''),
            'fbc' => $fbc ?: ($params['fbc'] ?? ''),
            'gaclientid' => $ga_client_id ?: ($params['ga_client_id'] ?? ''),
            'ga_client_id' => $ga_client_id ?: ($params['ga_client_id'] ?? ''),
            'sessionid' => $session_id ?: ($params['session_id'] ?? ''),
            'session_id' => $session_id ?: ($params['session_id'] ?? '')
        ),
        'actions' => array(
            array(
                'type' => 'SYSTEM_NOTE',
                'text' => "Location: " . $location . "\n" .
                          "IP Address: " . $user_ip . "\n" .
                          "IP Location: " . $ip_location . "\n" .
                          "Course Name: " . $scm_year . "\n" .
                          "Lead Date: " . $lead_date . "\n\n" .
                          "Marketing Tracking Details:\n" .
                          "- Source: " . $utm_source . "\n" .
                          "- Medium: " . $utm_medium . "\n" .
                          "- Campaign: " . $utm_campaign . "\n" .
                          "- Adgroup: " . $utm_adgroup . "\n" .
                          "- Term: " . $utm_term . "\n" .
                          "- Content: " . $utm_content . "\n" .
                          "- GCLID: " . $gclid . "\n" .
                          "- FBCLID: " . $fbclid . "\n" .
                          "- FBC: " . $fbc . "\n" .
                          "- FBP: " . $fbp . "\n" .
                          "- GA Client ID: " . $ga_client_id . "\n" .
                          "- Session ID: " . $session_id . "\n" .
                          "- Landing Page: " . $landing_page . "\n" .
                          "- Referrer: " . $referrer
            )
        )
    );

    // Keep a copy in Conversation Bridge before calling TeleCRM, so a CRM error cannot lose the enquiry.
    $bridge_id = techleadsit_save_in_bridge((array) $params, $name, $phone, $email, $landing_page, $scm_year ?? '');

    // Call TeleCRM API securely via WordPress HTTP API
    $response = wp_remote_post($telecrm_api_url, array(
        'headers'     => array(
            'Content-Type' => 'application/json'
        ),
        'body'        => json_encode($payload),
        'method'      => 'POST',
        'data_format' => 'body',
        'timeout'     => 15
    ));

    if (is_wp_error($response)) {
        return new WP_REST_Response(array('success' => false, 'message' => 'CRM submission error: ' . $response->get_error_message() . ' (URL: ' . $telecrm_api_url . ')'), 500);
    }

    $response_code = wp_remote_retrieve_response_code($response);
    if ($response_code >= 400) {
        $body = wp_remote_retrieve_body($response);
        return new WP_REST_Response(array('success' => false, 'message' => 'CRM rejected request: ' . $body), $response_code);
    }

    if ($bridge_id) { techleadsit_mark_bridge_sent($bridge_id); }

    // Success! Consume the verification transients so they cannot be reused for multiple submissions
    if (!empty($clean_phone)) {
        delete_transient('techleads_verified_' . md5($clean_phone));
    }
    if (!empty($email)) {
        delete_transient('techleads_verified_' . md5($email));
    }

    return new WP_REST_Response(array('success' => true, 'message' => 'Lead successfully saved and routed.'), 200);
}

// Older landing pages post to TeleCRM directly. This adds the same enquiry to Conversation Bridge.
// The 'website_form' source sends no WhatsApp message and no Teams alert.
function techleadsit_save_in_bridge(array $params, $name, $phone, $email, $landing_page, $course) {
    if (!class_exists('TLIT_LP_Leads')) { return 0; }
    try {
        $page = is_string($landing_page) && $landing_page !== '' ? $landing_page : (string) ($params['landing_page'] ?? '');
        $path = strtolower(trim((string) parse_url($page, PHP_URL_PATH), '/'));
        $hint = strtolower((string) $course . ' ' . $path);
        $variant = preg_match('/hcm|mb-hr-to/', $hint) ? 'oracle_hcm' : (str_contains($hint, 'scm') ? 'oracle_scm' : '');
        $number = str_starts_with($phone, '+') ? $phone : '+91' . $phone;
        $result = TLIT_LP_Leads::ingest([
            // The same enquiry sent again (for example after a CRM error) stays one lead.
            'request_id' => 'web-' . md5(implode('|', [$number, strtolower((string) $email), $name, $path, gmdate('Y-m-d')])),
            'name' => $name, 'phone' => $number, 'email' => $email, 'page_variant' => $variant,
            'submission_url' => $page !== '' ? $page : home_url('/'),
            'tracking' => TLIT_Attribution::normalize($params),
            'details' => ['course_of_interest' => (string) $course, 'form_location' => $path],
        ], ['source' => 'website_form', 'otp_verified' => false]);
        if (is_wp_error($result)) {
            error_log('Tech Leads IT: website lead not saved in Bridge: ' . $result->get_error_message());
            return 0;
        }
        return (int) $result['lead_id'];
    } catch (Throwable $error) {
        error_log('Tech Leads IT: website lead not saved in Bridge: ' . $error->getMessage());
        return 0;
    }
}

function techleadsit_mark_bridge_sent($lead_id) {
    global $wpdb;
    $wpdb->update(TLIT_LP_Leads::table(),
        ['crm_status' => 'sent', 'crm_message' => 'Sent to TeleCRM by the website form.', 'crm_updated' => current_time('mysql', true)],
        ['id' => (int) $lead_id, 'crm_status' => 'pending']);
}

// ==========================================================================
// VISPL SMS GATEWAY & 4-DIGIT MOBILE OTP VERIFICATION
// ==========================================================================

if (!defined('TECHLEADSIT_VISPL_USERNAME')) {
    define('TECHLEADSIT_VISPL_USERNAME', 'techleadsit.trans');
}
if (!defined('TECHLEADSIT_VISPL_PASSWORD')) {
    define('TECHLEADSIT_VISPL_PASSWORD', 'oIIFh');
}
if (!defined('TECHLEADSIT_VISPL_SENDER')) {
    define('TECHLEADSIT_VISPL_SENDER', 'TCHLIT');
}
if (!defined('TECHLEADSIT_VISPL_ENTITY_ID')) {
    define('TECHLEADSIT_VISPL_ENTITY_ID', '1201159920237133362');
}
if (!defined('TECHLEADSIT_VISPL_CONTENT_ID')) {
    define('TECHLEADSIT_VISPL_CONTENT_ID', '1707174591491612781');
}

/**
 * Normalizes an Indian phone number to 10 digits
 */
function techleadsit_clean_phone($phone) {
    $clean = preg_replace('/[^0-9]/', '', (string)$phone);
    if (strlen($clean) === 12 && substr($clean, 0, 2) === '91') {
        $clean = substr($clean, 2);
    } elseif (strlen($clean) === 11 && substr($clean, 0, 1) === '0') {
        $clean = substr($clean, 1);
    }
    return $clean;
}

/**
 * Dispatches a 4-digit SMS OTP via the VISPL Gateway using the DLT-registered template
 */
function techleadsit_send_vispl_sms($phone, $otp, $name = 'Learner', $international = false) {
    if ($international) {
        $normalized = tlit_dm_chat_phone_international($phone);
        if ($normalized === '') {
            return array('success' => false, 'message' => 'Invalid international mobile number.');
        }
        $recipient = substr($normalized, 1);
    } else {
        $clean_phone = techleadsit_clean_phone($phone);
        if (strlen($clean_phone) !== 10 || !preg_match('/^[6-9]\d{9}$/', $clean_phone)) {
            return array('success' => false, 'message' => 'Invalid Indian mobile number.');
        }
        $recipient = '91' . $clean_phone;
    }

    // Sanitize recipient first name for DLT compliance (alphanumeric only, max 25 chars)
    $first_name = trim(explode(' ', trim((string)$name))[0]);
    $first_name = preg_replace('/[^a-zA-Z0-9]/', '', $first_name);
    if (empty($first_name)) {
        $first_name = 'Learner';
    }
    if (strlen($first_name) > 25) {
        $first_name = substr($first_name, 0, 25);
    }

    // Exact DLT template registered under Content ID 1707174591491612781
    $message = "Hi " . $first_name . ", Your Tech Leads IT login OTP is " . $otp . ". Please do not share this OTP with anyone. Thank you, Team Tech Leads IT";

    $query_params = array(
        'username'             => TECHLEADSIT_VISPL_USERNAME,
        'password'             => TECHLEADSIT_VISPL_PASSWORD,
        'unicode'              => 'false',
        'from'                 => TECHLEADSIT_VISPL_SENDER,
        'to'                   => $recipient,
        'dltPrincipalEntityId' => TECHLEADSIT_VISPL_ENTITY_ID,
        'dltContentId'         => TECHLEADSIT_VISPL_CONTENT_ID,
        'text'                 => $message
    );

    $endpoint = 'https://pgapi.vispl.in/fe/api/v1/multiSend?' . http_build_query($query_params);

    $response = wp_remote_get($endpoint, array('timeout' => 15, 'sslverify' => true));
    if (is_wp_error($response)) {
        return array('success' => false, 'outcome' => 'unknown', 'message' => 'The SMS gateway did not confirm the send.');
    }

    $http_status = (int) wp_remote_retrieve_response_code($response);
    $http_ok = $http_status >= 200 && $http_status < 300;
    $data = json_decode(wp_remote_retrieve_body($response), true);
    $first_res = $data['submitResponses'][0] ?? array();
    $status_code = (int) ($first_res['statusCode'] ?? 0);
    $state = $first_res['state'] ?? '';
    $description = is_string($first_res['description'] ?? null) ? trim($first_res['description']) : '';
    $rejected = ($http_status >= 400 && $http_status < 500 && $http_status !== 408)
        || ($http_ok && (in_array($state, array('SUBMIT_REJECTED', 'SUBMIT_FAILED'), true)
            || ($status_code >= 400 && $status_code < 500 && $status_code !== 408)));
    if ($http_ok && !$rejected && ($status_code === 200 || $state === 'SUBMIT_ACCEPTED'
        || preg_match('/\A(?:message |request )?accepted(?: successfully)?\.?\z/i', $description))) {
        return array(
            'success' => true,
            'transaction_id' => $first_res['transactionId'] ?? '',
            'message' => 'SMS OTP dispatched successfully.',
        );
    }

    return array(
        'success' => false,
        'outcome' => $rejected ? 'failed' : 'unknown',
        'message' => $rejected ? 'The SMS gateway rejected the code.' : 'The SMS gateway did not confirm the send.',
    );
}

function techleadsit_handle_send_otp(WP_REST_Request $request) {
    $params = $request->get_json_params();
    if (empty($params)) {
        $params = $request->get_params();
    }

    $raw_phone = $params['phone'] ?? '';
    $name = sanitize_text_field($params['name'] ?? 'Learner');
    $clean_phone = techleadsit_clean_phone($raw_phone);

    if (strlen($clean_phone) !== 10 || !preg_match('/^[6-9]\d{9}$/', $clean_phone)) {
        return new WP_REST_Response(array(
            'success' => false,
            'message' => 'Please enter a valid 10-digit Indian mobile number.'
        ), 400);
    }

    $phone_hash = md5($clean_phone);

    // Rate-limiting: prevent spam (minimum 25s cooldown between sends)
    if (get_transient('techleads_otp_cooldown_' . $phone_hash)) {
        return new WP_REST_Response(array(
            'success' => false,
            'message' => 'Please wait 30 seconds before requesting a new OTP.'
        ), 429);
    }

    // Generate secure 4-digit OTP
    $otp = sprintf('%04d', wp_rand(1000, 9999));

    $page = TLIT_LP_OTP_Delivery::request_page($request, $params, TLIT_LP_OTP_Delivery::pages()['hcm']);
    $delivery = TLIT_LP_OTP_Delivery::send($page, $clean_phone, $otp, $name);

    if (!$delivery['success']) {
        return new WP_REST_Response(array(
            'success' => false,
            'message' => $delivery['message'] ?? 'We could not send the verification code. Please try again.'
        ), 500);
    }

    set_transient('techleads_otp_' . $phone_hash, $otp, $delivery['ttl']);

    // Set cooldown for 25 seconds to align with 30s UI resend timer
    set_transient('techleads_otp_cooldown_' . $phone_hash, '1', 25);

    return new WP_REST_Response(array(
        'success' => true,
        'channel' => $delivery['channel'],
        'expires_in' => $delivery['ttl'],
        'message' => 'Verification code sent to +91 ' . substr($clean_phone, 0, 5) . ' ' . substr($clean_phone, 5) . '.'
    ), 200);
}

function techleadsit_handle_verify_otp(WP_REST_Request $request) {
    $params = $request->get_json_params();
    if (empty($params)) {
        $params = $request->get_params();
    }

    $raw_phone = $params['phone'] ?? '';
    $otp = sanitize_text_field($params['otp'] ?? '');
    $clean_phone = techleadsit_clean_phone($raw_phone);

    if (empty($clean_phone) || empty($otp)) {
        return new WP_REST_Response(array(
            'success' => false,
            'message' => 'Phone number and 4-digit code are required.'
        ), 400);
    }

    $phone_hash = md5($clean_phone);
    $stored_otp = get_transient('techleads_otp_' . $phone_hash);

    if ($stored_otp === false) {
        return new WP_REST_Response(array(
            'success' => false,
            'message' => 'OTP has expired. Please request a new code.'
        ), 400);
    }

    if (strval($stored_otp) !== strval(trim($otp))) {
        return new WP_REST_Response(array(
            'success' => false,
            'message' => 'Invalid OTP code. Please check and try again.'
        ), 400);
    }

    // Mark mobile number as verified for 30 minutes
    set_transient('techleads_verified_' . $phone_hash, '1', 1800);

    // Invalidate the OTP transient to prevent replay
    delete_transient('techleads_otp_' . $phone_hash);

    return new WP_REST_Response(array(
        'success' => true,
        'message' => 'Mobile number verified successfully.'
    ), 200);
}



// ==========================================================================
// ==========================================================================
// MULTI-COURSE ARCHITECTURE & WORDPRESS ADMIN CONTROLS
// ==========================================================================

function techleadsit_get_courses_registry() {
    return array(
        'digital_marketing' => array(
            'id'=>'digital_marketing','name'=>'AI Powered+ Digital Marketing','icon'=>'dashicons-megaphone','badge_color'=>'#176c4d',
            'default_template'=>'ai-digital-marketing-freshers/index.html',
            'slugs'=>array('ai-powered-digital-marketing'=>'ai-digital-marketing-freshers/index.html','ai-powered-digital-marketing-course'=>'ai-powered-digital-marketing-course/index.html','ai-powered-digital-marketing-training'=>'ai-powered-digital-marketing-training/index.html'),
            'defaults'=>array('countdown_enabled'=>1,'countdown_text'=>'Next batch: 30 November 2026','countdown_target_datetime'=>'2026-11-30T20:00','countdown_seats_count'=>'67','batch_section_enabled'=>1,'batch_title'=>'Classes that fit into a real week.','batch_subtitle'=>'Live online, taught in English','batch_start_date'=>'30 November 2026','batch_timing'=>'Monday–Friday, 8–9 PM IST','batch_pills'=>'English, recordings for 6 months','batch_seats_left'=>'67','base_visitor_floor'=>'0','otp_verification_enabled'=>1,'otp_required_hero'=>1,'otp_required_modal'=>1,'otp_required_gate'=>1,'otp_disabled_slugs'=>array(),'dm_live_enabled'=>1,'dm_chat_enabled'=>1,'dm_chat_otp_required'=>0,'dm_gtm_enabled'=>1,'dm_geo_enabled'=>1,'dm_clarity_enabled'=>0,'dm_seats_enabled'=>1)
        ),
        'hcm' => array(
            'id' => 'hcm',
            'name' => 'Oracle Fusion HCM',
            'icon' => 'dashicons-groups',
            'badge_color' => '#8b5cf6',
            'default_template' => 'f-hcm-course/index.html',
            'slugs' => array(
                'oracle-fusion-hcm-training' => 'f-hcm-course/index.html',
        'oracle-fusion-hcm-online-live-demo' => 'oracle-fusion-hcm-live-demo/index.html',
                'f-hcm-course' => 'f-hcm-course/index.html',
                'mb-hr-to' => 'f-hcm-course/index.html',
                'oracle-fusion-hcm-training-in-hyderabad' => 'f-hcm-course/index.html',
                'oracle-fusion-hcm-training-in-bangalore' => 'f-hcm-course/index.html',
                'oracle-fusion-hcm-online-training' => 'f-hcm-course/index.html',
                'oracle-fusion-hcm-course' => 'f-hcm-course/index.html',
                'oracle-fusion-hcm-functional-training' => 'f-hcm-course/index.html',
                'oracle-fusion-hcm-modules-training' => 'f-hcm-course/index.html',
                'oracle-fusion-hcm-training-in-pune' => 'f-hcm-course/index.html',
                'oracle-fusion-hcm-training-in-chennai' => 'f-hcm-course/index.html',
            ),
            'defaults' => array(
                'countdown_enabled' => 1,
                'countdown_text' => 'Next HCM Batch starts soon - Only 4 seats left!',
                'countdown_target_datetime' => '2026-09-23T20:30',
                'countdown_seats_count' => '4',
                'batch_section_enabled' => 1,
                'batch_title' => 'Next Batch Starts Soon',
                'batch_subtitle' => 'Limited seats available - Reserve your spot today',
                'batch_start_date' => '23rd Sep, 26',
                'batch_timing' => '8:30 PM to 9:30 PM',
                'batch_pills' => 'Online, Weekday (TTS)',
                'batch_seats_left' => '10',
                'base_visitor_floor' => '1840',
                'otp_verification_enabled' => 1,
                'otp_required_hero' => 1,
                'otp_required_modal' => 1,
                'otp_required_gate' => 1,
                'otp_disabled_slugs' => array()
            )
        ),
        'scm' => array(
            'id' => 'scm',
            'name' => 'Oracle Fusion SCM',
            'icon' => 'dashicons-cart',
            'badge_color' => '#0284c7',
            'default_template' => 'oracle-fusion-scm-training/index.html',
            'slugs' => array(
                'oracle-fusion-scm-training' => 'oracle-fusion-scm-training/index.html',
                'scm-demo' => 'scm-demo/index.html',
                'scm-demo-v2' => 'scm-demo-v2/index.html',
                'oracle-fusion-scm-course-it' => 'oracle-fusion-scm-course-it/index.html',
                'oracle-fusion-scm-training-course-it' => 'oracle-fusion-scm-training-course-it/index.html',
                'rm-smc-788988' => 'oracle-fusion-scm-live-demo/verified.html',
                'rise-v1' => 'rise-v1/index.html',
                'rise-v2' => 'rise-v2/index.html',
                'rise-form-16465496' => 'rise-form-16465496/index.html',
            ),
            'defaults' => array(
                'countdown_enabled' => 1,
                'countdown_text' => 'Next SCM Batch starts soon - Only 6 seats left!',
                'countdown_target_datetime' => '2026-09-28T19:00',
                'countdown_seats_count' => '6',
                'scm_demo_datetime' => '2026-12-12T08:00',
                'scm_batch_datetime' => '2026-12-14T07:00',
                'scm_demo_platform' => 'Live on Zoom',
                'scm_demo_join_url' => 'https://zoom.us/j/8125323232',
                'batch_section_enabled' => 1,
                'batch_title' => 'Next Batch Starts Soon',
                'batch_subtitle' => 'Live Interactive Training with Real-Time Implementation',
                'batch_start_date' => '28th Sep, 26',
                'batch_timing' => '7:00 PM to 8:30 PM',
                'batch_pills' => 'Online Live, Weekend / Weekday',
                'batch_seats_left' => '8',
                'otp_verification_enabled' => 1,
                'otp_required_hero' => 1,
                'otp_required_modal' => 1,
                'otp_required_gate' => 1,
                'otp_disabled_slugs' => array()
            )
        ),
        'sql' => array(
            'id' => 'sql',
            'name' => 'Free SQL Training',
            'icon' => 'dashicons-database',
            'badge_color' => '#10b981',
            'default_template' => 'free-sql-training-44819/index.html',
            'slugs' => array(
                'free-sql-training-44819' => 'free-sql-training-44819/index.html'
            ),
            'defaults' => array(
                'countdown_enabled' => 1,
                'countdown_text' => 'Free SQL Masterclass Starting Soon!',
                'countdown_target_datetime' => '2026-09-25T18:00',
                'countdown_seats_count' => '15',
                'batch_section_enabled' => 1,
                'batch_title' => 'Next Masterclass Starts Soon',
                'batch_subtitle' => 'Zero-cost foundation class for Oracle Cloud aspirants',
                'batch_start_date' => '25th Sep, 26',
                'batch_timing' => '6:00 PM to 7:30 PM',
                'batch_pills' => '100% Free, Online Live',
                'batch_seats_left' => '25',
                'otp_verification_enabled' => 1,
                'otp_required_hero' => 1,
                'otp_required_modal' => 1,
                'otp_required_gate' => 1,
                'otp_disabled_slugs' => array()
            )
        ),
        'financials' => array(
            'id' => 'financials',
            'name' => 'Oracle Fusion Financials',
            'icon' => 'dashicons-money-alt',
            'badge_color' => '#f59e0b',
            'default_template' => 'f-hcm-course/index.html',
            'slugs' => array(
                'oracle-fusion-financials-training' => 'f-hcm-course/index.html',
                'oracle-fusion-financials-course-online' => 'oracle-financials-landing/index.html',
                'oracle-fusion-financials-live-demo' => 'oracle-fusion-financials-live-demo/index.html'
            ),
            'defaults' => array(
                'countdown_enabled' => 1,
                'countdown_text' => 'Next Financials Batch starts soon!',
                'financials_show_demo_date' => 0,
                'countdown_target_datetime' => '2026-10-05T20:00',
                'countdown_seats_count' => '5',
                'batch_section_enabled' => 1,
                'batch_title' => 'Next Batch Starts Soon',
                'batch_subtitle' => 'GL, AP, AR, FA, Cash Management & Tax masterclass',
                'batch_start_date' => '5th Oct, 26',
                'batch_timing' => '8:00 PM to 9:30 PM',
                'batch_pills' => 'Online Live, Project-Based',
                'batch_seats_left' => '12',
                'otp_verification_enabled' => 1,
                'otp_required_hero' => 1,
                'otp_required_modal' => 1,
                'otp_required_gate' => 1,
                'otp_disabled_slugs' => array()
            )
        ),
        'offer' => array(
            'id' => 'offer',
            'name' => 'Offer Landing Page',
            'icon' => 'dashicons-tag',
            'badge_color' => '#45712e',
            'default_template' => 'oracle-fusion-courses-sale/index.html',
            'slugs' => array(TLIT_LP_Leads::SCM_SALE_PUBLIC_SLUG => 'oracle-fusion-courses-sale/index.html'),
            'defaults' => array('countdown_enabled' => 1, 'checkout_enabled' => 0, 'sms_verification_enabled' => 0),
        )
    );
}

// Find matching course for a given slug
function techleadsit_find_course_for_slug($slug) {
    $courses = techleadsit_get_courses_registry();
    foreach ($courses as $course_id => $course) {
        if (isset($course['slugs'][$slug])) {
            return $course_id;
        }
    }
    return 'hcm'; // Default fallback
}

// Get options for a specific course
function techleadsit_get_course_options($course_id) {
    $courses = techleadsit_get_courses_registry();
    $defaults = $courses[$course_id]['defaults'] ?? array();
    $saved = get_option('techleadsit_course_settings_' . $course_id, array());
    return wp_parse_args($saved, $defaults);
}

function techleadsit_parse_scm_datetime($value) {
    if (!is_string($value) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Asia/Kolkata'));
    return $date && $date->format('Y-m-d\TH:i') === $value ? $date : null;
}

function techleadsit_get_scm_schedule() {
    $defaults = techleadsit_get_courses_registry()['scm']['defaults'];
    $saved = get_option('techleadsit_course_settings_scm', array());
    $schedule = array();
    foreach (array('scm_demo_datetime', 'scm_batch_datetime') as $key) {
        $schedule[$key] = techleadsit_parse_scm_datetime($saved[$key] ?? null) ?? techleadsit_parse_scm_datetime($defaults[$key]);
    }
    return $schedule;
}

function techleadsit_render_scm_schedule($html) {
    $schedule = techleadsit_get_scm_schedule();
    $html = preg_replace_callback('~<time data-scm-time="(demo|batch)" datetime="[^"]*">[^<]*</time>~', function ($match) use ($schedule) {
        $date = $schedule['scm_'.$match[1].'_datetime'];
        return '<time data-scm-time="'.$match[1].'" datetime="'.esc_attr($date->format(DATE_ATOM)).'">'.
            esc_html($date->format('l, j F Y · g:i A').' IST').'</time>';
    }, $html);

    $details = techleadsit_get_scm_demo_details();
    $html = preg_replace_callback('~(<span data-scm-platform>)[^<]*(</span>)~', function ($match) use ($details) {
        return $match[1].esc_html($details['scm_demo_platform']).$match[2];
    }, $html);
    return preg_replace_callback('~(<a\b[^>]*data-result-intent="demo"[^>]*href=")[^"]*(")~', function ($match) use ($details) {
        return $match[1].esc_url($details['scm_demo_join_url']).$match[2];
    }, $html);
}

function techleadsit_parse_scm_join_url($value) {
    if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_URL)) return null;
    $parts = parse_url($value);
    return ($parts['scheme'] ?? '') === 'https' && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) ? $value : null;
}

function techleadsit_get_scm_demo_details() {
    $defaults = techleadsit_get_courses_registry()['scm']['defaults'];
    $options = techleadsit_get_course_options('scm');
    return array(
        'scm_demo_platform' => sanitize_text_field($options['scm_demo_platform']) ?: $defaults['scm_demo_platform'],
        'scm_demo_join_url' => techleadsit_parse_scm_join_url($options['scm_demo_join_url']) ?? $defaults['scm_demo_join_url'],
    );
}

add_action('admin_menu', 'techleadsit_add_admin_menu');
add_action('admin_menu', [TLIT_Sale_Payments_Admin::class, 'register'], 11);
add_action('admin_post_'.TLIT_Sale_Payments_Admin::ACTION, [TLIT_Sale_Payments_Admin::class, 'handle']);
function techleadsit_add_admin_menu() {
    add_menu_page(
        'Landing Page Settings',
        'Landing Page Settings',
        'manage_options',
        'techleadsit-batch-settings',
        'techleadsit_render_multi_course_settings_page',
        'dashicons-welcome-learn-more',
        28
    );
    add_options_page(
        'Landing Page Settings',
        'Landing Page Settings',
        'manage_options',
        'techleadsit-batch-settings',
        'techleadsit_render_multi_course_settings_page'
    );
}

add_action('admin_enqueue_scripts', [TLIT_LP_Settings_UI::class, 'assets']);
add_action('admin_menu', [TLIT_LP_OTP_Admin::class, 'menu']);
add_action('admin_init', [TLIT_LP_OTP_Admin::class, 'register']);
add_action('admin_init', 'techleadsit_register_multi_course_settings');
function techleadsit_register_multi_course_settings() {
    $courses = techleadsit_get_courses_registry();
    foreach ($courses as $course_id => $course) {
        $sanitize = $course_id === 'offer' ? 'techleadsit_sanitize_offer_settings' : 'techleadsit_sanitize_course_settings';
        register_setting('techleadsit_course_group_' . $course_id, 'techleadsit_course_settings_' . $course_id, $sanitize);
    }
}

function techleadsit_sanitize_offer_settings($input) {
    return array(
        'countdown_enabled' => empty($input['countdown_enabled']) ? 0 : 1,
        'checkout_enabled' => empty($input['checkout_enabled']) ? 0 : 1,
        'sms_verification_enabled' => empty($input['sms_verification_enabled']) ? 0 : 1,
    );
}

function techleadsit_sanitize_course_settings($input) {
    $sanitized = array();
    $sanitized['countdown_enabled'] = !empty($input['countdown_enabled']) ? 1 : 0;
    $sanitized['countdown_text'] = sanitize_text_field($input['countdown_text'] ?? '');
    $sanitized['countdown_target_datetime'] = sanitize_text_field($input['countdown_target_datetime'] ?? '');
    $sanitized['countdown_seats_count'] = sanitize_text_field($input['countdown_seats_count'] ?? '');

    $sanitized['batch_section_enabled'] = !empty($input['batch_section_enabled']) ? 1 : 0;
    $sanitized['batch_title'] = sanitize_text_field($input['batch_title'] ?? '');
    $sanitized['batch_subtitle'] = sanitize_text_field($input['batch_subtitle'] ?? '');
    $sanitized['batch_start_date'] = sanitize_text_field($input['batch_start_date'] ?? '');
    $sanitized['batch_timing'] = sanitize_text_field($input['batch_timing'] ?? '');
    $sanitized['batch_pills'] = sanitize_text_field($input['batch_pills'] ?? '');
    $sanitized['batch_seats_left'] = sanitize_text_field($input['batch_seats_left'] ?? '');
    $sanitized['base_visitor_floor'] = sanitize_text_field($input['base_visitor_floor'] ?? '1840');

    // 4-Digit SMS OTP Verification Settings
    $sanitized['otp_verification_enabled'] = !empty($input['otp_verification_enabled']) ? 1 : 0;
    $sanitized['otp_required_hero'] = !empty($input['otp_required_hero']) ? 1 : 0;
    $sanitized['otp_required_modal'] = !empty($input['otp_required_modal']) ? 1 : 0;
    $sanitized['otp_required_gate'] = !empty($input['otp_required_gate']) ? 1 : 0;

    // Per-landing-page OTP toggle mapping
    $course_id = sanitize_key($input['course_id'] ?? (isset($_GET['tab']) ? $_GET['tab'] : 'hcm'));
    $sanitized['course_id'] = $course_id;
    $courses = techleadsit_get_courses_registry();
    $slugs = $courses[$course_id]['slugs'] ?? array();

    if ($course_id === 'financials') {
        $show_date = $input['financials_show_demo_date'] ?? techleadsit_get_course_options('financials')['financials_show_demo_date'];
        $sanitized['financials_show_demo_date'] = in_array($show_date, array('1', 1, true), true) ? 1 : 0;
    }

    if ($course_id === 'scm') {
        foreach (techleadsit_get_scm_schedule() as $key => $previous) {
            $date = techleadsit_parse_scm_datetime($input[$key] ?? null);
            if (!$date && array_key_exists($key, $input)) {
                $label = $key === 'scm_demo_datetime' ? 'demo' : 'batch start';
                add_settings_error('techleadsit_course_settings_scm', $key, 'Enter a valid SCM '.$label.' date and time in IST.');
            }
            $sanitized[$key] = ($date ?? $previous)->format('Y-m-d\TH:i');
        }
        $previous = techleadsit_get_scm_demo_details();
        $sanitized['scm_demo_platform'] = sanitize_text_field($input['scm_demo_platform'] ?? '') ?: $previous['scm_demo_platform'];
        $join_url = techleadsit_parse_scm_join_url($input['scm_demo_join_url'] ?? null);
        if (!$join_url && array_key_exists('scm_demo_join_url', $input)) {
            add_settings_error('techleadsit_course_settings_scm', 'scm_demo_join_url', 'Enter a valid HTTPS demo joining link.');
        }
        $sanitized['scm_demo_join_url'] = $join_url ?? $previous['scm_demo_join_url'];
    }

    if ($course_id === 'digital_marketing') {
        foreach(array('dm_chat_enabled','dm_chat_otp_required','dm_live_enabled','dm_gtm_enabled','dm_geo_enabled','dm_clarity_enabled','dm_seats_enabled') as $field)$sanitized[$field]=empty($input[$field])?0:1;
        tlit_dm_ai_save_course_key($input,$sanitized);
    }
    // add_option() may sanitize an already-sanitized value again on first save.
    // Preserve the canonical disabled map instead of treating missing enabled inputs as unchecked.
    $already_sanitized = !array_key_exists('otp_enabled_slugs', $input)
        && isset($input['otp_disabled_slugs']) && is_array($input['otp_disabled_slugs']);
    $sanitized['otp_disabled_slugs'] = array();
    foreach ($slugs as $slug => $file) {
        $disabled = $already_sanitized
            ? !empty($input['otp_disabled_slugs'][$slug])
            : empty($input['otp_enabled_slugs'][$slug]);
        if ($disabled) {
            $sanitized['otp_disabled_slugs'][$slug] = 1;
        }
    }

    return $sanitized;
}

function techleadsit_render_multi_course_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $courses = techleadsit_get_courses_registry();
    $tab = is_string($_GET['tab'] ?? null) ? sanitize_key($_GET['tab']) : '';
    $active_tab = isset($courses[$tab]) ? $tab : 'hcm';
    $current_course = $courses[$active_tab];
    $opts = techleadsit_get_course_options($active_tab);
    $scm_schedule = $active_tab === 'scm' ? techleadsit_get_scm_schedule() : array();
    $scm_errors = $active_tab === 'scm' ? get_settings_errors('techleadsit_course_settings_scm') : array();
    ?>
    <div class="wrap tl-settings tl-campaign-settings" data-theme="dark">
        <?php TLIT_LP_Settings_UI::header('campaign'); ?>
        <div class="tl-settings-layout">
            <aside class="tl-settings-rail">
                <nav class="tl-rail-nav" aria-label="Courses">
                    <h2>Courses</h2>
                    <?php foreach ($courses as $cid => $cdata) :
                        $tab_url = add_query_arg(['page' => TLIT_LP_Settings_UI::CAMPAIGN_PAGE, 'tab' => $cid], admin_url('admin.php'));
                        ?>
                        <a href="<?php echo esc_url($tab_url); ?>"<?php if ($cid === $active_tab) echo ' aria-current="page"'; ?>>
                            <span class="dashicons <?php echo esc_attr($cdata['icon']); ?>" aria-hidden="true"></span>
                            <span><?php echo esc_html($cdata['name']); ?></span>
                            <span class="tl-course-count"><?php echo count($cdata['slugs']); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
                <nav class="tl-rail-nav tl-jump-nav" aria-label="Settings sections">
                    <h2>On this page</h2>
                    <?php if ($active_tab === 'offer') : ?>
                        <a href="#tl-offer">Offer settings</a>
                    <?php else : ?>
                        <a href="#tl-presets">Schedule presets</a>
                        <?php if ($active_tab === 'scm') : ?><a href="#tl-scm-live-demo">SCM demo details</a><?php endif; ?>
                        <?php if ($active_tab === 'financials') : ?><a href="#tl-financials-demo">Financials demo date</a><?php endif; ?>
                        <?php if ($active_tab === 'digital_marketing') : ?><a href="#tl-marketing">Digital Marketing integration</a><?php endif; ?>
                        <a href="#tl-countdown">Countdown banner</a>
                        <a href="#tl-batch">Batch schedule</a>
                        <a href="#tl-verification">Phone verification</a>
                        <a href="#tl-pages">Connected pages</a>
                    <?php endif; ?>
                </nav>
            </aside>
            <div class="tl-settings-content">
                <div class="tl-context">
                    <div>
                        <h2 class="tl-view-title"><?php echo esc_html($current_course['name']); ?></h2>
                        <p><?php echo $active_tab === 'offer' ? 'Manage the offer, checkout and phone verification.' : 'Manage the schedule and verification across this course’s landing pages.'; ?></p>
                    </div>
                    <button type="submit" form="techleadsitForm" class="button button-primary">Save changes</button>
                </div>

        <?php if ($active_tab === 'digital_marketing') settings_errors('techleadsit_course_settings_digital_marketing'); ?>
        <?php if ($scm_errors) settings_errors('techleadsit_course_settings_scm'); ?>
        <?php if (isset($_GET['settings-updated']) && $_GET['settings-updated'] && !$scm_errors) : ?>
            <div class="notice notice-success is-dismissible">
                <p><?php echo esc_html($active_tab === 'offer' ? 'Offer settings saved.' : 'Settings saved for '.$current_course['name'].'.'); ?></p>
            </div>
        <?php endif; ?>

        <?php if ($active_tab === 'offer') : ?>
            <?php $offer_url = home_url('/'.TLIT_LP_Leads::SCM_SALE_PUBLIC_SLUG.'/'); ?>
            <section class="tl-panel" id="tl-offer" aria-labelledby="tl-offer-title">
                <h3 id="tl-offer-title">Offer settings</h3>
                <p>Live URL <a href="<?php echo esc_url($offer_url); ?>"><?php echo esc_html($offer_url); ?></a></p>
                <p>Offer window 20–31 December 2026, India Standard Time.</p>
                <form id="techleadsitForm" method="post" action="options.php">
                    <?php settings_fields('techleadsit_course_group_offer'); ?>
                    <input type="hidden" name="techleadsit_course_settings_offer[checkout_enabled]" value="0">
                    <p><label><input type="checkbox" name="techleadsit_course_settings_offer[countdown_enabled]" value="1" <?php checked(1, (int) $opts['countdown_enabled']); ?>> Show offer countdown</label></p>
                    <p><label><input type="checkbox" name="techleadsit_course_settings_offer[checkout_enabled]" value="1" <?php checked(1, (int) $opts['checkout_enabled']); ?>> Enable plan checkout during the offer window</label></p>
                    <p class="description">Confirm each checkout accepts its coupon at the advertised price and grants the stated access before enabling payment links.</p>
                    <p><label><input type="checkbox" name="techleadsit_course_settings_offer[sms_verification_enabled]" value="1" <?php checked(1, (int) $opts['sms_verification_enabled']); ?>> Require phone verification for Indian enquiries</label></p>
                    <p id="tl-feedback" role="status"></p>
                    <div class="tl-save">
                        <span></span>
                        <button type="submit" class="button button-primary">Save offer settings</button>
                    </div>
                </form>
            </section>
            </div>
        </div>
    </div>
            <?php return; ?>
        <?php endif; ?>

        <div class="tl-campaign-overview" aria-label="Saved campaign settings">
            <?php if ($scm_schedule) : ?>
                <a class="tl-overview-card" href="#tl-scm-live-demo">
                    <span><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span> Free demo</span>
                    <strong><?php echo esc_html($scm_schedule['scm_demo_datetime']->format('j M Y')); ?></strong>
                    <small><?php echo esc_html($scm_schedule['scm_demo_datetime']->format('g:i A').' IST · Edit demo'); ?></small>
                </a>
            <?php else : ?>
                <a class="tl-overview-card" href="#tl-countdown">
                    <span><span class="dashicons dashicons-clock" aria-hidden="true"></span> Countdown banner</span>
                    <strong><?php echo empty($opts['countdown_enabled']) ? 'Off' : 'On'; ?></strong>
                    <small>Edit countdown</small>
                </a>
            <?php endif; ?>
            <a class="tl-overview-card" href="<?php echo $scm_schedule ? '#tl-scm-live-demo' : '#tl-batch'; ?>">
                <span><span class="dashicons dashicons-calendar" aria-hidden="true"></span> Next batch</span>
                <strong><?php echo esc_html($scm_schedule ? $scm_schedule['scm_batch_datetime']->format('j M Y') : ($opts['batch_start_date'] ?: 'Set a date')); ?></strong>
                <small><?php echo esc_html($scm_schedule ? $scm_schedule['scm_batch_datetime']->format('g:i A').' IST · Edit schedule' : 'Edit schedule'); ?></small>
            </a>
            <a class="tl-overview-card" href="#tl-pages">
                <span><span class="dashicons dashicons-admin-links" aria-hidden="true"></span> Connected pages</span>
                <strong><?php echo count($current_course['slugs']); ?></strong>
                <small>View landing pages</small>
            </a>
        </div>

        <section class="tl-panel tl-presets" id="tl-presets" aria-labelledby="tl-presets-title">
            <div class="tl-panel-heading">
                <div>
                    <h3 id="tl-presets-title">Schedule presets</h3>
                    <p>Apply a starting schedule, then review the dates and seats.</p>
                </div>
                <button type="button" class="button" onclick="restoreCampaignSettings()">Restore saved</button>
            </div>
            <div class="tl-preset-grid">
                <button type="button" class="button" onclick="applyCampaignPreset('sprint3d')">
                    <strong>In 3 days</strong><small>Evening batch · 8:30 PM</small>
                </button>
                <button type="button" class="button" onclick="applyCampaignPreset('weekend')">
                    <strong>Next weekend</strong><small>Saturday · 10:00 AM</small>
                </button>
                <button type="button" class="button" onclick="applyCampaignPreset('upcoming_weekday')">
                    <strong>Next weekday</strong><small>Monday or Wednesday · 8:30 PM</small>
                </button>
            </div>
            <p id="tl-feedback" class="tl-feedback" role="status"></p>
        </section>

        <form method="post" action="options.php" id="techleadsitForm">
            <?php settings_fields('techleadsit_course_group_' . $active_tab); ?>
            <?php if($active_tab==='digital_marketing'): ?>
            <fieldset id="tl-marketing"><legend><strong>Digital Marketing integration</strong></legend>
            <p>Connected URL: <a href="<?php echo esc_url(home_url('/ai-powered-digital-marketing/')); ?>">AI Powered Digital Marketing</a> · <a href="<?php echo esc_url(home_url('/ai-powered-digital-marketing-course/')); ?>">AI Powered Digital Marketing Course (V2)</a> · <a href="<?php echo esc_url(home_url('/ai-powered-digital-marketing-training/')); ?>">AI Powered Digital Marketing Training (V3)</a>. Banner visibility/date/seats and schedule controls are below. Zero seats means full.</p>
            <?php foreach(array('dm_chat_enabled'=>'Show course chatbot','dm_chat_otp_required'=>'Require phone verification for chatbot brochure leads (turning off accepts unverified phone numbers)','dm_live_enabled'=>'Enable live enquiries (requires phone verification and WordPress lead storage)','dm_seats_enabled'=>'Show seats remaining','dm_gtm_enabled'=>'Load existing GTM4WP container','dm_geo_enabled'=>'Detect approximate city/state through existing ipapi provider when the demo opens','dm_clarity_enabled'=>'Load existing Clarity project (leave off if GTM already loads Clarity)') as $field=>$label): ?>
            <p><label><input type="checkbox" name="techleadsit_course_settings_digital_marketing[<?php echo esc_attr($field); ?>]" value="1" <?php checked(1,(int)($opts[$field]??0)); ?>> <?php echo esc_html($label); ?></label></p>
            <?php endforeach; ?><p>Demo and brochure-popup enquiries require OTP. The chatbot has its own OTP switch; when off, its phone numbers are marked unverified. Counsellor enrolment/payment fields remain untouched.</p></fieldset>
            <?php tlit_dm_ai_course_key_field(); ?>
            <?php endif; ?>

            <input type="hidden" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[course_id]" value="<?php echo esc_attr($active_tab); ?>">

            <?php if ($active_tab === 'financials') : ?>
            <section class="tl-panel" id="tl-financials-demo" aria-labelledby="tl-financials-demo-title">
                <h2 id="tl-financials-demo-title">Financials course demo date</h2>
                <input type="hidden" name="techleadsit_course_settings_financials[financials_show_demo_date]" value="0">
                <label for="field_financials_show_demo_date">
                    <input type="checkbox" id="field_financials_show_demo_date" name="techleadsit_course_settings_financials[financials_show_demo_date]" value="1" <?php checked(1, $opts['financials_show_demo_date']); ?> aria-describedby="tl-financials-demo-help">
                    Show demo date and countdown
                </label>
                <p class="description" id="tl-financials-demo-help">Controls the date, time and countdown on the <a href="<?php echo esc_url(home_url('/oracle-fusion-financials-course-online/')); ?>">Financials course landing page</a>.</p>
            </section>
            <?php endif; ?>

            <?php if ($active_tab === 'scm') : ?>
            <section class="tl-panel" id="tl-scm-live-demo" aria-labelledby="tl-scm-live-demo-title" style="padding: 24px; margin-bottom: 24px">
                <h2 id="tl-scm-live-demo-title" style="margin: 0">SCM landing page demo details</h2>
                <p id="tl-scm-live-demo-help">Enter the dates and times in India Standard Time (IST) for <a href="<?php echo esc_url(home_url('/oracle-fusion-scm-course-it')); ?>">/oracle-fusion-scm-course-it</a>. These details update its countdown, registration messages, and demo schedule.</p>
                <p>The <a href="<?php echo esc_url(home_url('/scm-batch-80')); ?>">/scm-batch-80 event page</a> keeps its separate schedule and registration.</p>
                <p>On this course form, Indian (+91) numbers require phone verification. International numbers submit without a code and are marked unverified. The legacy OTP switches below apply to the older templates.</p>
                <table class="form-table" style="margin-top: 0">
                    <?php foreach (array('scm_demo_datetime' => 'Free demo date and time', 'scm_batch_datetime' => 'Regular batch start date and time') as $key => $label) : ?>
                    <tr>
                        <th scope="row" style="width: 220px"><label for="field_<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                        <td><input type="datetime-local" id="field_<?php echo esc_attr($key); ?>" name="techleadsit_course_settings_scm[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($scm_schedule[$key]->format('Y-m-d\TH:i')); ?>" aria-describedby="tl-scm-live-demo-help" class="regular-text" required></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php $scm_details = techleadsit_get_scm_demo_details(); ?>
                    <tr>
                        <th scope="row"><label for="field_scm_demo_platform">Demo delivery label</label></th>
                        <td><input type="text" id="field_scm_demo_platform" name="techleadsit_course_settings_scm[scm_demo_platform]" value="<?php echo esc_attr($scm_details['scm_demo_platform']); ?>" class="regular-text" placeholder="Live on Zoom" required></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="field_scm_demo_join_url">Demo joining link</label></th>
                        <td><input type="url" id="field_scm_demo_join_url" name="techleadsit_course_settings_scm[scm_demo_join_url]" value="<?php echo esc_attr($scm_details['scm_demo_join_url']); ?>" class="large-text" required><p class="description">Use an HTTPS link. Visitors see this link after a confirmed demo registration.</p></td>
                    </tr>
                </table>
            </section>
            <?php endif; ?>

            <!-- Section 1: Sticky Countdown Bar -->
            <div class="tl-panel" id="tl-countdown" style=" padding: 24px; margin-bottom: 24px">
                <div style="display: flex; align-items: center; justify-content: space-between; padding-bottom: 14px; margin-bottom: 18px">
                    <div>
                        <h2 style=" margin: 0; display: flex; align-items: center; gap: 8px">
                            Countdown banner
                        </h2>
                        <p style="margin: 4px 0 0">Broadcasts live countdown urgency across all <?php echo count($current_course['slugs']); ?> landing pages in this course.</p>
                    </div>
                    <label style="display: inline-flex; align-items: center; padding: 6px 14px">
                        <input type="checkbox" id="field_countdown_enabled" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[countdown_enabled]" value="1" <?php checked(1, (int)$opts['countdown_enabled']); ?> style="margin-right: 8px">
                        Enable Top Bar
                    </label>
                </div>

                <table class="form-table" style="margin-top: 0">
                    <tr>
                        <th scope="row" style="width: 220px"><label for="field_countdown_target_datetime">Demo date and time</label></th>
                        <td>
                            <input type="datetime-local" id="field_countdown_target_datetime" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[countdown_target_datetime]" value="<?php echo esc_attr($opts['countdown_target_datetime']); ?>" class="regular-text" style="padding: 7px 12px">
                            <p class="description" style=" margin-top: 5px">Countdown ticks down to this exact datetime (e.g. <code>2026-09-23 20:30</code>).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="field_countdown_text">Announcement Text</label></th>
                        <td>
                            <input type="text" id="field_countdown_text" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[countdown_text]" value="<?php echo esc_attr($opts['countdown_text']); ?>" class="large-text" style="padding: 7px 12px">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="field_countdown_seats_count">Seats remaining</label></th>
                        <td>
                            <input type="text" id="field_countdown_seats_count" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[countdown_seats_count]" value="<?php echo esc_attr($opts['countdown_seats_count']); ?>" style="width: 90px; padding: 7px 12px">
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Section 2: Next Batch Schedule Section -->
            <div class="tl-panel" id="tl-batch" style=" padding: 24px; margin-bottom: 24px">
                <div style="display: flex; align-items: center; justify-content: space-between; padding-bottom: 14px; margin-bottom: 18px">
                    <div>
                        <h2 style=" margin: 0; display: flex; align-items: center; gap: 8px">
                            Batch schedule
                        </h2>
                        <p style="margin: 4px 0 0">Set the date, time, and details visitors see in the next-batch section.</p>
                    </div>
                    <label style="display: inline-flex; align-items: center; padding: 6px 14px">
                        <input type="checkbox" id="field_batch_section_enabled" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[batch_section_enabled]" value="1" <?php checked(1, (int)$opts['batch_section_enabled']); ?> style="margin-right: 8px">
                        Show Batch Section
                    </label>
                </div>

                <table class="form-table" style="margin-top: 0">
                    <tr>
                        <th scope="row" style="width: 220px"><label for="field_batch_title">Section Headline</label></th>
                        <td>
                            <input type="text" id="field_batch_title" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[batch_title]" value="<?php echo esc_attr($opts['batch_title']); ?>" class="large-text" style="padding: 7px 12px">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="field_batch_subtitle">Section Subtitle</label></th>
                        <td>
                            <input type="text" id="field_batch_subtitle" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[batch_subtitle]" value="<?php echo esc_attr($opts['batch_subtitle']); ?>" class="large-text" style="padding: 7px 12px">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="field_batch_start_date">Batch Start Date Badge</label></th>
                        <td>
                            <input type="text" id="field_batch_start_date" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[batch_start_date]" value="<?php echo esc_attr($opts['batch_start_date']); ?>" class="regular-text" style="padding: 7px 12px" placeholder="23rd Sep, 26">
                            <p class="description" style=" margin-top: 5px">Displayed in the date badge (e.g. <code>23rd Sep, 26</code>).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="field_batch_timing">Batch Timing</label></th>
                        <td>
                            <input type="text" id="field_batch_timing" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[batch_timing]" value="<?php echo esc_attr($opts['batch_timing']); ?>" class="regular-text" style="padding: 7px 12px" placeholder="8:30 PM to 9:30 PM">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="field_batch_pills">Mode Badges (Comma-separated)</label></th>
                        <td>
                            <input type="text" id="field_batch_pills" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[batch_pills]" value="<?php echo esc_attr($opts['batch_pills']); ?>" class="large-text" style="padding: 7px 12px" placeholder="Online, Weekday (TTS)">
                        </td>
                    </tr>
                                        <tr>
                        <th scope="row"><label for="field_base_visitor_floor">Live Visitor Counter Base Floor</label></th>
                        <td>
                            <input type="text" id="field_base_visitor_floor" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[base_visitor_floor]" value="<?php echo esc_attr($opts['base_visitor_floor'] ?? '1840'); ?>" style="width: 120px; padding: 7px 12px" placeholder="1840">
                            <p class="description" style=" margin-top: 5px">Starting baseline for live visitor count. Increments on every real visit and never decreases.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="field_batch_seats_left">Seats Left Count</label></th>
                        <td>
                            <input type="text" id="field_batch_seats_left" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[batch_seats_left]" value="<?php echo esc_attr($opts['batch_seats_left']); ?>" style="width: 90px; padding: 7px 12px" placeholder="10">
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Phone verification -->
            <div class="tl-panel" id="tl-verification" style=" padding: 24px; margin-bottom: 24px">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; flex-wrap: wrap; gap: 10px">
                    <div>
                        <h2 style=" margin: 0; display: flex; align-items: center; gap: 8px">
                            <span class="dashicons dashicons-smartphone"></span>
                            Phone verification
                        </h2>
                        <p style="margin: 4px 0 0">Choose where visitors verify their phone number with a four-digit code. <a href="<?php echo esc_url(TLIT_LP_OTP_Admin::url()); ?>">Manage SMS and WhatsApp delivery</a>.</p>
                    </div>
                    <span style=" padding: 3px 12px">Verification rules</span>
                </div>

                <table class="form-table" style="margin-top: 0">
                    <tr>
                        <th scope="row">Require phone verification</th>
                        <td>
                            <label style="display: inline-flex; align-items: center; gap: 8px">
                                <input type="checkbox" id="field_otp_verification_enabled" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[otp_verification_enabled]" value="1" <?php checked(!empty($opts['otp_verification_enabled'])); ?> style="width: 18px">
                                Require phone verification for <?php echo esc_html($current_course['name']); ?>
                            </label>
                            <p class="description" style=" margin-top: 5px">If unchecked, OTP verification is turned off across all landing pages in this course (leads submit directly with 1-click).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Forms to verify</th>
                        <td>
                            <div style="display: flex; flex-direction: column; gap: 8px">
                                <label style="display: inline-flex; align-items: center; gap: 8px">
                                    <input type="checkbox" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[otp_required_hero]" value="1" <?php checked(!empty($opts['otp_required_hero'])); ?>>
                                    Hero Multi-Step Form (Conversational Lead Flow)
                                </label>
                                <label style="display: inline-flex; align-items: center; gap: 8px">
                                    <input type="checkbox" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[otp_required_modal]" value="1" <?php checked(!empty($opts['otp_required_modal'])); ?>>
                                    Popup Modal Form (Instant Demo / Call Reservation)
                                </label>
                                <label style="display: inline-flex; align-items: center; gap: 8px">
                                    <input type="checkbox" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[otp_required_gate]" value="1" <?php checked(!empty($opts['otp_required_gate'])); ?>>
                                    Syllabus PDF Download Gate Form
                                </label>
                            </div>
                        </td>
                    </tr>
                </table>

                <!-- Per-Landing-Page Independent Toggles -->
                <div style="margin-top: 20px; padding-top: 20px">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; flex-wrap: wrap; gap: 8px">
                        <div>
                            <h4 style=" margin: 0">Choose pages to verify</h4>
                            <p style=" margin: 2px 0 0"><?php echo $active_tab==='digital_marketing' ? 'OTP is required for live Digital Marketing enquiries. Unchecking closes online enquiries.' : 'Check pages that MUST enforce OTP. Uncheck pages to bypass OTP and enable direct lead capture.'; ?></p>
                        </div>
                        <div style="display: flex; gap: 8px">
                            <button type="button" class="button button-small" onclick="toggleAllOtpCheckboxes(true)">Require All</button>
                            <button type="button" class="button button-small" onclick="toggleAllOtpCheckboxes(false)">Bypass All</button>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 10px">
                        <?php foreach ($current_course['slugs'] as $slug => $file) : 
                            $is_enabled = empty($opts['otp_disabled_slugs'][$slug]);
                            $page_url = home_url('/' . $slug);
                        ?>
                            <div class="otp-slug-card" style=" padding: 10px 12px">
                                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px">
                                    <label style="display: flex; align-items: center; gap: 8px">
                                        <input type="checkbox" class="otp-slug-checkbox" name="techleadsit_course_settings_<?php echo esc_attr($active_tab); ?>[otp_enabled_slugs][<?php echo esc_attr($slug); ?>]" value="1" <?php checked($is_enabled); ?> onchange="handleOtpSlugToggle(this)">
                                        /<?php echo esc_html($slug); ?>
                                    </label>
                                    <span class="otp-status-badge" style=" padding: 2px 7px">
                                        <?php echo $is_enabled ? 'OTP REQUIRED' : 'OTP BYPASS'; ?>
                                    </span>
                                </div>
                                <div style="display: flex; gap: 10px; margin-left: 24px">
                                    <a href="<?php echo esc_url($page_url); ?>" target="_blank">Live Page ↗</a>
                                    <span>|</span>
                                    <a href="<?php echo esc_url(add_query_arg('otp', '1', $page_url)); ?>" target="_blank" title="Test with OTP forced">Force OTP ↗</a>
                                    <span>|</span>
                                    <a href="<?php echo esc_url(add_query_arg('otp', '0', $page_url)); ?>" target="_blank" title="Test with OTP bypassed">Bypass OTP ↗</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Section 4: Mapped Landing Pages in this Course -->
            <div class="tl-panel" id="tl-pages" style=" padding: 20px; margin-bottom: 24px">
                <h3 style=" margin: 0 0 12px 0; display: flex; align-items: center; gap: 8px">
                    <span class="dashicons dashicons-admin-links"></span>
                    Connected landing pages
                </h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 8px">
                    <?php foreach ($current_course['slugs'] as $slug => $file) : 
                        $url = home_url('/' . $slug);
                    ?>
                        <div style=" padding: 8px 12px; display: flex; align-items: center; justify-content: space-between">
                            <span>/<?php echo esc_html($slug); ?></span>
                            <a href="<?php echo esc_url($url); ?>" target="_blank" style=" display: flex; align-items: center; gap: 3px">
                                Preview ↗
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="tl-save">
                <span>
                    Changes will apply to all <strong><?php echo count($current_course['slugs']); ?> pages</strong> under <strong><?php echo esc_html($current_course['name']); ?></strong>.
                </span>
                <?php submit_button('Save changes', 'primary', 'submit', false); ?>
            </div>
        </form>

        <script>
        function applyCampaignPreset(type) {
            const now = new Date();
            function pad(n) { return String(n).padStart(2, '0'); }

            if (type === 'sprint3d') {
                const target = new Date(now.getTime() + 3 * 24 * 60 * 60 * 1000);
                target.setHours(20, 30, 0, 0);
                const isoStr = target.getFullYear() + '-' + pad(target.getMonth()+1) + '-' + pad(target.getDate()) + 'T' + pad(target.getHours()) + ':' + pad(target.getMinutes());
                
                document.getElementById('field_countdown_enabled').checked = true;
                document.getElementById('field_countdown_target_datetime').value = isoStr;
                document.getElementById('field_countdown_text').value = 'Next Batch starts in 3 Days - Only 4 seats left!';
                document.getElementById('field_countdown_seats_count').value = '4';

                document.getElementById('field_batch_section_enabled').checked = true;
                document.getElementById('field_batch_title').value = 'Next Live Sprint Batch Starts Soon';
                document.getElementById('field_batch_subtitle').value = 'High-velocity fast track batch with real-time lab setup';
                document.getElementById('field_batch_start_date').value = target.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
                document.getElementById('field_batch_timing').value = '8:30 PM to 9:30 PM';
                document.getElementById('field_batch_pills').value = 'Online Live, Fast Track';
                document.getElementById('field_batch_seats_left').value = '4';
            } 
            else if (type === 'weekend') {
                const daysUntilSat = (6 - now.getDay() + 7) % 7 || 7;
                const target = new Date(now.getTime() + daysUntilSat * 24 * 60 * 60 * 1000);
                target.setHours(10, 0, 0, 0);
                const isoStr = target.getFullYear() + '-' + pad(target.getMonth()+1) + '-' + pad(target.getDate()) + 'T' + pad(target.getHours()) + ':' + pad(target.getMinutes());

                document.getElementById('field_countdown_enabled').checked = true;
                document.getElementById('field_countdown_target_datetime').value = isoStr;
                document.getElementById('field_countdown_text').value = 'Weekend Masterclass Starts This Saturday - Limited Slots!';
                document.getElementById('field_countdown_seats_count').value = '6';

                document.getElementById('field_batch_section_enabled').checked = true;
                document.getElementById('field_batch_title').value = 'Upcoming Weekend Batch Starts Soon';
                document.getElementById('field_batch_subtitle').value = 'Convenient weekend training designed for working professionals';
                document.getElementById('field_batch_start_date').value = target.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
                document.getElementById('field_batch_timing').value = 'Sat & Sun 10:00 AM to 1:00 PM';
                document.getElementById('field_batch_pills').value = 'Weekend Only, Live Online';
                document.getElementById('field_batch_seats_left').value = '6';
            }
            else if (type === 'upcoming_weekday') {
                // Calculate the next upcoming Monday or Wednesday dynamically
                const day = now.getDay();
                let daysToAdd = 1;
                if (day === 1) daysToAdd = 2; // Monday -> Wednesday
                else if (day === 2) daysToAdd = 1; // Tuesday -> Wednesday
                else if (day === 3) daysToAdd = 5; // Wednesday -> next Monday
                else if (day === 4) daysToAdd = 4; // Thursday -> next Monday
                else if (day === 5) daysToAdd = 3; // Friday -> next Monday
                else if (day === 6) daysToAdd = 2; // Saturday -> next Monday
                else if (day === 0) daysToAdd = 1; // Sunday -> Monday

                const target = new Date(now.getTime() + daysToAdd * 24 * 60 * 60 * 1000);
                target.setHours(20, 30, 0, 0);
                const isoStr = target.getFullYear() + '-' + pad(target.getMonth()+1) + '-' + pad(target.getDate()) + 'T' + pad(target.getHours()) + ':' + pad(target.getMinutes());

                document.getElementById('field_countdown_enabled').checked = true;
                document.getElementById('field_countdown_target_datetime').value = isoStr;
                document.getElementById('field_countdown_text').value = 'Next Batch starts soon - Only 4 seats left!';
                document.getElementById('field_countdown_seats_count').value = '4';

                document.getElementById('field_batch_section_enabled').checked = true;
                document.getElementById('field_batch_title').value = 'Next Batch Starts Soon';
                document.getElementById('field_batch_subtitle').value = 'Limited seats available - Reserve your spot today';
                document.getElementById('field_batch_start_date').value = target.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
                document.getElementById('field_batch_timing').value = '8:30 PM to 9:30 PM';
                document.getElementById('field_batch_pills').value = 'Online, Weekday (TTS)';
                document.getElementById('field_batch_seats_left').value = '10';
            }
            else if (type === 'resetEvergreen') {
                document.getElementById('field_countdown_enabled').checked = true;
                document.getElementById('field_countdown_target_datetime').value = '2026-09-23T20:30';
                document.getElementById('field_countdown_text').value = 'Next Batch starts soon - Only 4 seats left!';
                document.getElementById('field_countdown_seats_count').value = '4';

                document.getElementById('field_batch_section_enabled').checked = true;
                document.getElementById('field_batch_title').value = 'Next Batch Starts Soon';
                document.getElementById('field_batch_subtitle').value = 'Limited seats available - Reserve your spot today';
                document.getElementById('field_batch_start_date').value = '23rd Sep, 26';
                document.getElementById('field_batch_timing').value = '8:30 PM to 9:30 PM';
                document.getElementById('field_batch_pills').value = 'Online, Weekday (TTS)';
                document.getElementById('field_batch_seats_left').value = '10';
            }

            formChanged("Preset applied. Review the date and seat counts, then save changes.");
            // Visual pulse feedback
            const form = document.getElementById('techleadsitForm');
            form.style.transition = 'opacity 0.2s ease';
            form.style.opacity = '0.5';
            setTimeout(() => { form.style.opacity = '1'; }, 200);
        }

        function toggleAllOtpCheckboxes(enable) {
            document.querySelectorAll('.otp-slug-checkbox').forEach(function(cb) {
                cb.checked = enable;
                handleOtpSlugToggle(cb);
                cb.dispatchEvent(new Event("change", {bubbles:true}));
            });
        }

        function handleOtpSlugToggle(cb) {
            const card = cb.closest('.otp-slug-card');
            if (!card) return;
            const badge = card.querySelector('.otp-status-badge');
            if (cb.checked) {
                card.style.background = '#f8fafc';
                card.style.borderColor = '#cbd5e1';
                if (badge) {
                    badge.textContent = 'OTP REQUIRED';
                    badge.style.background = '#dcfce7';
                    badge.style.color = '#15803d';
                    badge.style.borderColor = '#bbf7d0';
                }
            } else {
                card.style.background = '#fffbeb';
                card.style.borderColor = '#fde68a';
                if (badge) {
                    badge.textContent = 'OTP BYPASS';
                    badge.style.background = '#fef3c7';
                    badge.style.color = '#b45309';
                    badge.style.borderColor = '#fde68a';
                }
            }
        }
        </script>
            </div>
        </div>
    </div>
    <?php
}

function techleadsit_telecrm_key(){return (defined('TELECRM_API_KEY') && !empty(TELECRM_API_KEY)) ? TELECRM_API_KEY : '68ca5820ff2a2eda16382e4a';}
