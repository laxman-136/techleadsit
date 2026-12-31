<?php
if (!defined('ABSPATH')) { exit; }

final class TLIT_Wati_API {
    public static function connection() {
        $host = defined('TLIT_WATI_API_HOST') ? TLIT_WATI_API_HOST : getenv('TLIT_WATI_API_HOST');
        $token = defined('TLIT_WATI_API_TOKEN') ? TLIT_WATI_API_TOKEN : getenv('TLIT_WATI_API_TOKEN');
        if (!is_string($host) || !is_string($token)) { return false; }
        $host = rtrim(trim($host), '/');
        $token = trim($token);
        if (!preg_match('~\Ahttps://[a-z0-9.-]+\.wati\.io\z~iD', $host) || $token === '' || preg_match('/[\r\n]/', $token)) {
            return false;
        }
        return array('host' => $host, 'token' => $token);
    }

    public static function send_template($connection, $payload, $timeout) {
        return wp_safe_remote_post($connection['host'] . '/api/ext/v3/messageTemplates/send', array(
            'timeout' => $timeout,
            'redirection' => 0,
            'headers' => array('Authorization' => 'Bearer ' . $connection['token'], 'Content-Type' => 'application/json'),
            'body' => wp_json_encode($payload),
        ));
    }

    public static function outcome($response, $correlation) {
        if (is_wp_error($response)) { return 'unknown'; }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code === 408) { return 'unknown'; }
        if ($code >= 400 && $code < 500) { return 'failed'; }
        if ($code < 200 || $code >= 300) { return 'unknown'; }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (is_array($body) && ($body['success'] ?? null) === false) { return 'failed'; }
        if (!is_array($body) || ($body['success'] ?? null) !== true || !empty($body['error'])) { return 'unknown'; }
        if (!is_array($body['recipients'] ?? null)) { return 'unknown'; }
        foreach ($body['recipients'] as $recipient) {
            if (!is_array($recipient) || ($recipient['local_message_id'] ?? '') !== $correlation) { continue; }
            if (!empty($recipient['errors'])) { return 'failed'; }
            return isset($recipient['errors']) && is_array($recipient['errors']) ? 'submitted' : 'unknown';
        }
        return 'unknown';
    }
}
