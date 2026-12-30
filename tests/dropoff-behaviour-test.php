<?php
// A form drop-off's private page must keep the behaviour saved with its draft.
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/landing-page-leads/journey.php';
require dirname(__DIR__).'/landing-page-leads/dropoff-review.php';
function sanitize_email($v) { return $v; }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', $v)); }
function wp_json_encode($v) { return json_encode($v); }
function current_time() { return gmdate('Y-m-d H:i:s'); }
class TLIT_Attribution { static function normalize($p) { return ($p['tracking'] ?? []) + ['landing_page'=>'','referrer'=>'']; } }
class Leads {
    use TLIT_LP_Dropoff_Review;
    static function canonical_phone($v) { return $v; }
    static function clean($v, $n) { return substr((string)$v, 0, $n); }
    static function clean_details($v) { return (array)$v; }
    static function draft_statuses() { return ['incomplete'=>'Incomplete']; }
    static function draft_status($row) { return 'incomplete'; }
    static function url($v) { return (string)$v; }
    static function hash($v) { return hash('sha256', $v); }
}
function check($ok, $label) { if (!$ok) { fwrite(STDERR, "FAIL $label\n"); exit(1); } echo "PASS $label\n"; }
function draft($payload) {
    return (object)['id'=>7,'request_id'=>'r','phone'=>'+910000000000','email'=>'a@example.com','name'=>'Test','payload'=>json_encode($payload),
        'current_step'=>6,'total_steps'=>7,'created_at'=>'2026-01-01 00:00:00','page_variant'=>'oracle_financials','submission_url'=>'https://example.com/','source'=>'general'];
}
$journey = ['device'=>'Mobile','seconds'=>42,'scroll'=>60,'sections'=>['hero'=>30],'steps'=>[5,6],'events'=>[[1,'start'],[40,'otp']]];
$with = Leads::draft_review_preview(draft(['journey'=>$journey]));
$without = Leads::draft_review_preview(draft([]));
check((json_decode($with->payload, true)['journey'] ?? null) === $journey, 'saved behaviour reaches the drop-off page');
check(!isset(json_decode($without->payload, true)['journey']), 'no behaviour stays empty');
check($with->fingerprint === $without->fingerprint, 'behaviour does not change the lead identity');
