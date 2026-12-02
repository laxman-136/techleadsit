<?php
if (!defined('ABSPATH')) { exit; }

// This exact-route migration precedes the legacy standalone event plugin (-1).
// Keeping that plugin installed preserves its existing brochure download URL.
add_action('template_redirect', 'techleadsit_technical_oic_github_route', -2);
function techleadsit_technical_oic_github_route() {
    $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (!is_string($path) || rtrim($path, '/') !== '/oracle-fusion-technical-oic-live-demo') { return; }
    $html = file_get_contents(__DIR__.'/index.html');
    $base = plugin_dir_url(__FILE__);
    $html = preg_replace_callback('~(src|href)="((?:assets/|styles\.css|event-update\.css|app\.js)[^"]*)"~', function ($match) use ($base) {
        return $match[1].'="'.esc_url($base.$match[2]).'"';
    }, $html);
    $html = techleadsit_with_tracking($html);
    nocache_headers();
    status_header(200);
    header('Content-Type: text/html; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') { echo $html; }
    exit;
}
