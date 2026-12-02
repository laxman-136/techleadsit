<?php
define('ABSPATH', true);
$hooks = array();
function add_action($hook, $callback, $priority = 10) { $GLOBALS['hooks'][] = array($hook, $callback, $priority); }
function wp_parse_url($url, $part) { return parse_url($url, $part); }
function plugin_dir_url($file) { return 'https://lp.techleadsit.com/wp-content/plugins/techleadsit/oracle-fusion-technical-oic-live-demo/'; }
function esc_url($url) { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }
function techleadsit_with_tracking($html) { return $html; }
function nocache_headers() {}
function status_header($status) { if ($status !== 200) { throw new Exception('Unexpected status'); } }
require __DIR__.'/../oracle-fusion-technical-oic-live-demo/route.php';
if ($hooks[0][2] !== -2) { throw new Exception('Legacy route would take precedence'); }
ob_start();
foreach (array('/', '/oracle-fusion-hcm-online-live-demo/', '/oracle-fusion-technical-oic-live-demo/extra/') as $path) {
    $_SERVER['REQUEST_URI'] = $path;
    techleadsit_technical_oic_github_route();
    if (ob_get_length()) { throw new Exception('Unrelated route handled'); }
}
ob_end_clean();
$_SERVER['REQUEST_URI'] = '/oracle-fusion-technical-oic-live-demo/?utm_source=test';
$_SERVER['REQUEST_METHOD'] = $argv[1] ?? 'GET';
techleadsit_technical_oic_github_route();
