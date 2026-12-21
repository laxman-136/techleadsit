<?php
/** Read-only projections for the team workspace and its CSVs. */
if (!defined('ABSPATH')) { exit; }

final class TLIT_CB_Workspace_Data {
    public static function sections() {
        $sections = class_exists('TLIT_LP_Leads') ? [
            'leads'=>'Landing page leads', 'self-paced'=>'Self-Paced Leads', 'dropoffs'=>'Form drop-offs',
        ] : [];
        return $sections + ['conversations'=>'Conversations'];
    }

    public static function valid_filters(array $filters) {
        foreach (['from', 'to'] as $key) {
            $date = $filters[$key] ?? '';
            if ($date !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]))) {
                return new WP_Error('workspace_date', 'Choose valid start and end dates.');
            }
        }
        if (!empty($filters['from']) && !empty($filters['to']) && $filters['from'] > $filters['to']) {
            return new WP_Error('workspace_date_order', 'The start date must be on or before the end date.');
        }
        if (($filters['traffic'] ?? '') !== '' && !isset(TLIT_CB_Dashboard::traffic()[$filters['traffic']])) {
            return new WP_Error('workspace_source', 'Choose an acquisition source from the list.');
        }
        if (strlen($filters['acquisition_source'] ?? '') > 4100) {
            return new WP_Error('workspace_source_length', 'Choose an acquisition source from the list.');
        }
        return true;
    }

    /** The inbox, source options, lead details and CSV share this displayed label. */
    private static function source_label_sql($tracking) {
        global $wpdb;
        $json = static fn($key) => "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID($tracking),$tracking,'{}'),'$.$key')),'')";
        $source = 'COALESCE(NULLIF(TRIM('.$json('utm_source')."),''),TRIM(".$json('utmsource').'))';
        $medium = 'COALESCE(NULLIF(TRIM('.$json('utm_medium')."),''),TRIM(".$json('utmmedium').'))';
        $referrer = $json('referrer');
        $authority = "SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX($referrer,'://',-1),'/',1),'?',1),'#',1)";
        $host = "CASE WHEN LEFT($authority,1)='[' THEN CONCAT(SUBSTRING_INDEX($authority,']',1),']') ELSE SUBSTRING_INDEX($authority,':',1) END";
        $site_host = $wpdb->prepare('%s', strtolower((string)wp_parse_url(home_url('/'), PHP_URL_HOST)));
        $paid_google = implode(' OR ', array_map(static fn($key) => $json($key)." NOT IN ('','0')", ['gclid','gbraid','wbraid']));
        return "CASE
            WHEN $paid_google THEN 'Google Ads'
            WHEN $source<>'' AND LOWER($source)<>'direct' THEN CONCAT($source, IF($medium='','',CONCAT(' / ',$medium)))
            WHEN ".$json('fbclid')." NOT IN ('','0') THEN 'Meta link (Facebook click ID)'
            WHEN LOWER($referrer) REGEXP '^https?://' AND ($host)<>'' AND LOWER($host)<>$site_host THEN CONCAT('Referral from ', $host)
            ELSE 'Direct or untracked' END";
    }

    private static function selection($section, array $filters) {
        global $wpdb;
        $tracking = "JSON_EXTRACT(IF(JSON_VALID(payload),payload,'{}'),'$.tracking')";
        if ($section === 'conversations') {
            $table = $wpdb->prefix.'tlit_cb_conversations';
            $where = ' WHERE '.TLIT_CB_Store::where([
                'search'=>$filters['search'] ?? '', 'date_from'=>$filters['from'] ?? '', 'date_to'=>$filters['to'] ?? '',
            ]);
            $tracking = 'tracking_json';
        } elseif ($section === 'dropoffs') {
            $table = TLIT_LP_Leads::draft_table();
            $where = TLIT_LP_Leads::draft_filters($filters);
        } else {
            $table = TLIT_LP_Leads::table();
            if ($section === 'self-paced') { $filters['page'] = TLIT_CB_Self_Paced::PAGE; }
            $where = TLIT_LP_Leads::filters($filters);
        }
        $label = self::source_label_sql($tracking);
        if (($filters['acquisition_source'] ?? '') !== '') {
            $where .= ' AND BINARY ('.$label.')'.$wpdb->prepare(' = BINARY %s', $filters['acquisition_source']);
        } elseif (($filters['traffic'] ?? '') !== '') {
            // Keep earlier bookmarks and filtered downloads working.
            $where .= ' AND ('.TLIT_CB_Dashboard_Data::traffic_sql($tracking).')'.$wpdb->prepare(' = %s', $filters['traffic']);
        }
        return [' FROM '.$table.$where, $label];
    }

    public static function source_options($section, array $filters) {
        global $wpdb;
        unset($filters['acquisition_source'], $filters['traffic']);
        [$base, $label] = self::selection($section, $filters);
        $options = $wpdb->get_col('SELECT DISTINCT BINARY ('.$label.')'.$base);
        if ($wpdb->last_error !== '') {
            return new WP_Error('workspace_source_options', 'The source list could not be loaded. Try again shortly.');
        }
        natcasesort($options);
        return array_values($options);
    }

    public static function inbox($section, array $filters, $page) {
        global $wpdb;
        [$base, $label] = self::selection($section, $filters);
        $total = $wpdb->get_var('SELECT COUNT(*)'.$base);
        if ($wpdb->last_error !== '') { return new WP_Error('workspace_inbox', 'The lead count could not be loaded.'); }
        $page = min(max(1, (int)$page), max(1, (int)ceil((int)$total / 25)));
        $order = in_array($section, ['dropoffs', 'conversations'], true) ? 'updated_at DESC,id DESC' : 'id DESC';
        $rows = $wpdb->get_results("SELECT *, ($label) AS workspace_source".$base." ORDER BY $order LIMIT 25 OFFSET ".(($page - 1) * 25));
        return $wpdb->last_error !== ''
            ? new WP_Error('workspace_inbox', 'Leads could not be loaded.')
            : ['rows'=>$rows, 'total'=>(int)$total, 'page'=>$page];
    }

    public static function record($section, $id) {
        global $wpdb;
        [$base, $label] = self::selection($section, []);
        return $wpdb->get_row("SELECT *, ($label) AS workspace_source".$base.$wpdb->prepare(' AND id=%d', $id));
    }

    public static function date($value) {
        $timestamp = $value ? strtotime($value.' UTC') : false;
        return $timestamp ? wp_date('j M Y, g:i a', $timestamp, new DateTimeZone('Asia/Kolkata')).' IST' : '';
    }

    public static function project($section, $row, $detail = false) {
        $row = (array)$row;
        $id = (int)$row['id'];
        $data = [];
        $steps = [];
        $answers = [];
        $note = '';
        $linked = 0;
        if ($section === 'conversations') {
            $reference = 'CB-'.$id;
            $tracking = json_decode($row['tracking_json'] ?? '{}', true);
            $course = ucwords(str_replace('_', ' ', $row['course'] ?? ''));
            $status = ucfirst($row['status'] ?? 'new');
            $url = $row['source_url'] ?? '';
            $answers = ['Learning goal'=>$row['goal'] ?? '', 'Language'=>$row['language'] ?? ''];
            $linked = (int)($row['lead_id'] ?? 0);
            if ($detail) {
                foreach (TLIT_CB_Store::messages($id) as $message) {
                    $speaker = match ($message['role']) {
                        'visitor'=>'Visitor', 'assistant'=>'Chat assistant', default=>'Conversation event',
                    };
                    $steps[] = ['label'=>$speaker, 'detail'=>self::date($message['created_at']), 'text'=>$message['content']];
                }
            }
        } elseif ($section === 'dropoffs') {
            $reference = 'FD-'.$id;
            $data = json_decode($row['payload'] ?? '{}', true) ?: [];
            $tracking = $data['tracking'] ?? [];
            $course = TLIT_LP_Leads::variants()[$row['page_variant']] ?? '';
            $status = TLIT_LP_Leads::draft_statuses()[TLIT_LP_Leads::draft_status((object)$row)] ?? '';
            $url = $row['submission_url'] ?? '';
            $answers = TLIT_Attribution::answers($data['values'] ?? []);
            unset($answers['Name'], $answers['Email'], $answers['Phone']);
            $progress = 'Step '.(int)$row['current_step'].' of '.max(1, (int)$row['total_steps']);
            $linked = (int)($row['lead_id'] ?? 0);
            $last_field = trim((string)($row['last_field'] ?? ''));
            if ($detail) {
                $steps[] = ['label'=>'Form started', 'detail'=>self::date($row['created_at'])];
                $steps[] = ['label'=>$status.' · '.$progress, 'detail'=>self::date($row['updated_at']),
                    'text'=>$last_field !== '' ? 'Last updated field: '.ucwords(str_replace('_',' ',$last_field)) : ''];
            }
        } else {
            $reference = 'LP-'.$id;
            $data = TLIT_LP_Leads::read_payload($row);
            $tracking = $data['tracking'] ?? [];
            $course = TLIT_LP_Leads::variants()[$row['page_variant']] ?? '';
            $status = TLIT_LP_Leads::statuses()[$row['lead_status']] ?? '';
            if ($section === 'self-paced' && $row['lead_status'] === 'enrolled') { $status = 'Paid'; }
            $url = $row['submission_url'] ?? '';
            $answers = ['Learning goal'=>$data['goal'] ?? '', 'Current profile'=>$data['status'] ?? '',
                'Joining timeline'=>$data['timeline'] ?? '', 'Question or interest'=>$data['question'] ?? '',
                'Mobile verification'=>!empty($row['otp_verified']) ? 'Verified' : 'Not verified'];
            $answers += TLIT_Attribution::answers($data['details'] ?? []);
            $note = $row['advisor_note'] ?? '';
            if ($detail) {
                $steps = $section === 'self-paced' && class_exists('TLIT_LP_Admin')
                    ? TLIT_LP_Admin::sale_journey_steps($row)
                    : [['label'=>'Form submitted', 'detail'=>self::date($row['created_at'])]];
            }
        }
        $tracking = TLIT_Attribution::normalize($tracking);
        // Reuse the attribution URL normalizer for the submitted page as well.
        $safe_url = TLIT_Attribution::normalize(['landing_page'=>$url])['landing_page'];
        return [
            'id'=>$id, 'reference'=>$reference, 'name'=>$row['name'] ?? '', 'email'=>$row['email'] ?? '',
            'phone'=>$row['phone'] ?? '', 'course'=>$course, 'status'=>$status, 'page'=>$safe_url,
            'source'=>$row['workspace_source'] ?? 'Direct or untracked',
            'created'=>self::date($row['created_at'] ?? ''), 'updated'=>self::date($row['updated_at'] ?? ''),
            'tracking'=>$tracking, 'answers'=>$answers, 'steps'=>$steps, 'note'=>$note, 'linked'=>$linked,
        ];
    }

    public static function export_rows($section, array $filters) {
        global $wpdb;
        [$base, $label] = self::selection($section, $filters);
        $after = 0;
        $max = (int)$wpdb->get_var('SELECT MAX(id)'.$base);
        if ($wpdb->last_error !== '') { throw new RuntimeException('Workspace export query failed.'); }
        while ($after < $max) {
            if (!TLIT_CB_Workspace_Access::authorized($_COOKIE[TLIT_CB_Workspace_Access::COOKIE] ?? null)) { return; }
            $rows = $wpdb->get_results("SELECT *, ($label) AS workspace_source".$base." AND id>$after AND id<=$max ORDER BY id ASC LIMIT 100");
            if ($wpdb->last_error !== '') { throw new RuntimeException('Workspace export query failed.'); }
            if (!$rows) { return; }
            foreach ($rows as $row) {
                $after = (int)((array)$row)['id'];
                yield $row;
            }
        }
    }

    public static function csv_value($value) {
        $text = (string)$value;
        return preg_match('/^(?:[\t\r\n]|[\p{Z}\p{C}]*[=+@＝＋－＠\-])/u', $text) ? "'".$text : $text;
    }
}
