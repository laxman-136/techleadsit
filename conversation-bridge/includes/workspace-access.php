<?php
/** Separate, read-only access for the shared Bridge workspace. */
if (!defined('ABSPATH')) { exit; }

final class TLIT_CB_Workspace_Access {
    const OPTION = 'tlit_cb_workspace_access';
    const ROUTE = 'tlit_bridge_workspace';
    const COOKIE = 'tlit_bridge_workspace_session';
    const SESSION_SECONDS = 8 * HOUR_IN_SECONDS;

    public static function register() {
        if (isset($_GET[self::ROUTE]) && !defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
        add_action('template_redirect', [__CLASS__, 'route'], 0);
        add_action('admin_post_tlit_bridge_workspace_link', [__CLASS__, 'save']);
    }

    public static function url(array $args = []) {
        $encoded = array_map(static fn($value) => rawurlencode((string)$value), $args);
        return add_query_arg([self::ROUTE=>'1'] + $encoded, home_url('/'));
    }

    private static function active_grant() {
        $grant = get_option(self::OPTION);
        return is_array($grant) && !empty($grant['generation']) && ($grant['expires'] ?? 0) > time() ? $grant : null;
    }

    private static function link_token(array $grant) {
        return hash_hmac('sha256', 'bridge-workspace-link|'.$grant['generation'], wp_salt('auth'));
    }

    public static function new_grant() {
        $grant = ['generation'=>bin2hex(random_bytes(32)), 'expires'=>time() + 30 * DAY_IN_SECONDS];
        return update_option(self::OPTION, $grant, false);
    }

    private static function session_key($token) {
        return 'tlit_workspace_'.hash_hmac('sha256', 'bridge-workspace-session|'.$token, wp_salt('auth'));
    }

    public static function exchange($token) {
        $grant = self::active_grant();
        if (!$grant || !is_string($token) || !hash_equals(self::link_token($grant), $token)) { return null; }
        $session = bin2hex(random_bytes(32));
        $lifetime = min(self::SESSION_SECONDS, $grant['expires'] - time());
        if ($lifetime <= 0 || !set_transient(self::session_key($session), $grant['generation'], $lifetime)) { return null; }
        return ['token'=>$session, 'expires'=>time() + $lifetime];
    }

    public static function authorized($session) {
        if (!is_string($session) || !preg_match('/^[a-f0-9]{64}$/D', $session)) { return false; }
        $grant = self::active_grant();
        $generation = get_transient(self::session_key($session));
        return $grant && is_string($generation) && hash_equals($grant['generation'], $generation);
    }

    private static function secure_transport() {
        return is_ssl() || in_array(wp_parse_url(home_url('/'), PHP_URL_HOST), ['localhost','127.0.0.1','::1'], true);
    }

    private static function same_origin() {
        $home = wp_parse_url(home_url('/'));
        $origin = $home['scheme'].'://'.$home['host'].(isset($home['port']) ? ':'.$home['port'] : '');
        return ($_SERVER['HTTP_ORIGIN'] ?? '') === $origin;
    }

    private static function headers() {
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; font-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    }

    public static function route() {
        if (!isset($_GET[self::ROUTE])) { return; }
        self::headers();
        require_once __DIR__.'/workspace-view.php';
        if (!self::secure_transport()) {
            TLIT_CB_Workspace_View::notice('The workspace requires a secure connection.', 403);
            exit;
        }
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $join = ($_GET['join'] ?? '') === '1';
        if ($join && $method === 'POST' && self::same_origin()) {
            $session = self::exchange($_POST['invite'] ?? null);
            if ($session) {
                $stored = setcookie(self::COOKIE, $session['token'], [
                    'expires'=>$session['expires'], 'path'=>wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/',
                    'secure'=>is_ssl(), 'httponly'=>true, 'samesite'=>'Strict',
                ]);
                if ($stored) { wp_send_json_success(['url'=>self::url()], 200); }
            }
            wp_send_json_error(['message'=>'This workspace link has expired or was replaced. Ask an administrator for the current link.'], 403);
        }
        if ($method !== 'GET') {
            TLIT_CB_Workspace_View::notice('This request is unavailable in the team workspace.', 405);
            exit;
        }
        if ($join) {
            TLIT_CB_Workspace_View::join();
            exit;
        }
        if (!self::authorized($_COOKIE[self::COOKIE] ?? null)) {
            TLIT_CB_Workspace_View::notice('Open the shared private link again to start a session.', 403);
            exit;
        }
        TLIT_CB_Workspace_View::show();
        exit;
    }

    public static function save() {
        if (!current_user_can('manage_options')) { wp_die('Access denied.', '', ['response'=>403]); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Use the workspace link settings.', '', ['response'=>405]); }
        check_admin_referer('tlit_bridge_workspace_link');
        $operation = $_POST['operation'] ?? '';
        if ($operation === 'create') {
            if (!self::secure_transport() || !self::new_grant()) {
                wp_die('The workspace link could not be created.', '', ['response'=>503]);
            }
        } elseif ($operation === 'revoke') {
            delete_option(self::OPTION);
            if (self::active_grant()) { wp_die('The workspace link could not be revoked.', '', ['response'=>503]); }
        } else {
            wp_die('Invalid link action.', '', ['response'=>400]);
        }
        wp_safe_redirect(admin_url('admin.php?page=tlit-chat-bridge&view=integrations#tlit-workspace-access'));
        exit;
    }

    public static function settings_view() {
        if (!current_user_can('manage_options')) { return; }
        $grant = self::active_grant();
        echo '<section id="tlit-workspace-access" class="tlit-cb-side-panel tlit-teams-history"><h2>Shared team workspace</h2>';
        echo '<p>One private link opens the read-only Bridge workspace with CSV downloads. Share it only with staff who can access all leads.</p>';
        if ($grant) {
            $invite = self::url(['join'=>'1']).'#'.self::link_token($grant);
            $expires = wp_date('j M Y, g:i a T', $grant['expires']);
            echo '<p><label for="tlit-workspace-link">Active access link</label><br><input id="tlit-workspace-link" type="url" class="large-text" value="'.esc_attr($invite).'" readonly spellcheck="false"></p>';
            echo '<p>Expires '.esc_html($expires).'. Replacing or revoking this link also ends all existing team sessions.</p>';
        } else {
            echo '<p>No shared link is active. New links are valid for 30 days.</p>';
        }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="tlit_bridge_workspace_link">';
        wp_nonce_field('tlit_bridge_workspace_link');
        echo '<button class="button button-primary" name="operation" value="create">'.($grant ? 'Replace shared link' : 'Create shared link').'</button>';
        if ($grant) { echo ' <button class="button" name="operation" value="revoke">Revoke link and sessions</button>'; }
        echo '</form></section>';
    }
}
