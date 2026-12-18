<?php
/** One routing rule for the lead inbox, exports and notification workers. */
if (!defined('ABSPATH')) { exit; }

final class TLIT_CB_Self_Paced {
    const SLUG = 'oracle-fusion-courses-year-end-sale';
    const PAGE = 'tlit-self-paced-leads';

    // The lead store strips queries and fragments. Use the final path segment
    // so a change of site URL or HTTPS settings cannot re-enable notifications.
    public static function matches($row) {
        return str_ends_with(rtrim($row->submission_url ?? '', '/'), '/'.self::SLUG);
    }

    public static function condition() {
        $suffix = '/'.self::SLUG;
        return "BINARY RIGHT(TRIM(TRAILING '/' FROM submission_url), ".strlen($suffix).") = '$suffix'";
    }
}
