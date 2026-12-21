<?php
if (!defined('ABSPATH')) { exit; }
require_once __DIR__.'/workspace-data.php';

final class TLIT_CB_Workspace_View {
    private static function page_start() {
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>Conversation Bridge · Tech Leads IT</title><link rel="stylesheet" href="'.esc_url(TLIT_CB_URL.'assets/workspace.css?v=1').'">';
        echo '<body><main class="workspace"><header><p class="brand">Tech Leads IT</p><h1>Conversation Bridge</h1><p class="muted">Read-only team workspace</p></header>';
    }

    private static function page_end() {
        echo '</main></body></html>';
    }

    public static function notice($message, $status) {
        status_header($status);
        self::page_start();
        echo '<p class="card" role="status">'.esc_html($message).'</p>';
        self::page_end();
    }

    public static function join() {
        status_header(200);
        self::page_start();
        echo '<div data-workspace-join data-url="'.esc_url(TLIT_CB_Workspace_Access::url(['join'=>'1'])).'"></div>';
        echo '<p class="card" data-workspace-status role="status">Open the complete private link provided by your Bridge administrator.</p>';
        echo '<script defer src="'.esc_url(TLIT_CB_URL.'assets/workspace-join.js?v=1').'"></script>';
        self::page_end();
    }

    private static function input($key) {
        return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
    }

    public static function show() {
        $sections = TLIT_CB_Workspace_Data::sections();
        $section = self::input('view') ?: array_key_first($sections);
        if (!isset($sections[$section])) { self::notice('This section is unavailable in the team workspace.', 404); return; }
        $search = substr(self::input('search'), 0, 200);
        $ref = self::input('lead');
        $record = null;
        if ($ref !== '') {
            if (!preg_match('/^[1-9][0-9]{0,17}$/D', $ref)) { self::notice('Lead not found.', 404); return; }
            $record = TLIT_CB_Workspace_Data::record($section, (int)$ref);
            if (!$record) { self::notice('Lead not found.', 404); return; }
        }
        if (self::input('download') === 'csv') {
            self::download($section, $search, $record);
            return;
        }
        status_header(200);
        self::page_start();
        echo '<nav aria-label="Bridge sections">';
        foreach ($sections as $key=>$label) {
            echo '<a href="'.esc_url(TLIT_CB_Workspace_Access::url(['view'=>$key])).'"'.($key === $section ? ' aria-current="page"' : '').'>'.esc_html($label).'</a>';
        }
        echo '</nav>';
        echo '<p class="muted update-status" data-workspace-update-status role="status">Updates every 10 seconds while this tab is visible.</p>';
        if (!$record) { self::search_form($section, $search); }
        echo '<div data-workspace-live>';
        if ($record) {
            self::detail($section, $search, $record);
        } else {
            $page = min(1000000, max(1, (int)self::input('paged')));
            self::inbox($sections[$section], $section, $search, $page);
        }
        echo '</div><script defer src="'.esc_url(TLIT_CB_URL.'assets/workspace-live.js?v=1').'"></script>';
        self::page_end();
    }

    private static function search_form($section, $search) {
        echo '<form method="get" action="'.esc_url(home_url('/')).'" class="search card"><input type="hidden" name="'.esc_attr(TLIT_CB_Workspace_Access::ROUTE).'" value="1">';
        echo '<input type="hidden" name="view" value="'.esc_attr($section).'"><label for="bridge-search">Name, email or mobile</label><div>';
        echo '<input type="search" id="bridge-search" name="search" value="'.esc_attr($search).'"><button class="button" type="submit">Search</button>';
        if ($search !== '') { echo '<a href="'.esc_url(TLIT_CB_Workspace_Access::url(['view'=>$section])).'">Clear search</a>'; }
        echo '</div></form>';
    }

    private static function inbox($heading, $section, $search, $page) {
        $result = TLIT_CB_Workspace_Data::inbox($section, $search, $page);
        if (is_wp_error($result) || !empty($result['error'])) {
            echo '<p class="card" data-workspace-error>Leads could not be loaded. Please refresh and try again.</p>';
            return;
        }
        $args = ['view'=>$section, 'search'=>$search];
        echo '<section class="card"><div class="toolbar"><div><h2>'.esc_html($heading).'</h2><span class="muted">'.esc_html(number_format_i18n($result['total'])).' results</span></div>';
        if ($result['total']) {
            echo '<a class="button" href="'.esc_url(TLIT_CB_Workspace_Access::url($args+['download'=>'csv'])).'">Download CSV</a>';
        }
        echo '</div>';
        if (!$result['rows']) {
            echo '<p class="muted">No records on this page.</p></section>';
            return;
        }
        $show_journey = $section === 'self-paced' && class_exists('TLIT_LP_Admin');
        echo '<div class="table-wrap"><table><thead><tr><th scope="col">Lead</th><th scope="col">Course</th><th scope="col">Acquisition source</th><th scope="col">Status</th>';
        if ($show_journey) { echo '<th scope="col">Last journey step</th>'; }
        echo '<th scope="col">Received</th></tr></thead><tbody>';
        foreach ($result['rows'] as $item) {
            $lead = TLIT_CB_Workspace_Data::project($section, $item);
            $link = TLIT_CB_Workspace_Access::url($args+['lead'=>$lead['id']]);
            $campaign = TLIT_Attribution::summary($lead['tracking'])['Campaign name'];
            echo '<tr><td><a href="'.esc_url($link).'">'.esc_html($lead['name'] ?: 'Unnamed visitor').'</a><small>'.esc_html($lead['reference']).'</small></td>';
            echo '<td>'.esc_html($lead['course'] ?: 'Not recorded').'</td><td>'.esc_html($lead['source']).'<small>'.esc_html($campaign).'</small></td>';
            echo '<td>'.esc_html($lead['status']).'</td>';
            if ($show_journey) {
                $steps = TLIT_LP_Admin::sale_journey_steps((array)$item);
                $last = $steps ? end($steps) : null;
                echo '<td>'.esc_html($last['label'] ?? 'Not recorded').'</td>';
            }
            echo '<td>'.esc_html($lead['created']).'</td></tr>';
        }
        echo '</tbody></table></div><div class="pager">';
        if ($page > 1) {
            echo '<a href="'.esc_url(TLIT_CB_Workspace_Access::url($args+['paged'=>$page-1])).'">Previous page</a>';
        }
        if ($page * 25 < $result['total']) {
            echo '<a href="'.esc_url(TLIT_CB_Workspace_Access::url($args+['paged'=>$page+1])).'">Next page</a>';
        }
        echo '</div></section>';
    }

    private static function detail($section, $search, $record) {
        $lead = TLIT_CB_Workspace_Data::project($section, $record, true);
        $args = ['view'=>$section, 'search'=>$search];
        echo '<div class="toolbar"><a href="'.esc_url(TLIT_CB_Workspace_Access::url($args)).'">← Back to list</a>';
        echo '<a class="button" href="'.esc_url(TLIT_CB_Workspace_Access::url($args+['lead'=>$lead['id'],'download'=>'csv'])).'">Download lead CSV</a></div>';
        echo '<section class="card"><p class="muted">'.esc_html($lead['reference']).'</p><h2>'.esc_html($lead['name'] ?: 'Unnamed visitor').'</h2>';
        self::fields(['Email'=>$lead['email'],'Mobile'=>$lead['phone'],'Course'=>$lead['course'],
            'Status'=>$lead['status'],'Received'=>$lead['created'],'Last updated'=>$lead['updated']] + $lead['answers']);
        if ($lead['linked'] && class_exists('TLIT_LP_Leads')) {
            $linked = TLIT_LP_Leads::get($lead['linked']);
            if ($linked) {
                $url = TLIT_CB_Workspace_Access::url(['view'=>TLIT_CB_Self_Paced::matches($linked) ? 'self-paced' : 'leads', 'lead'=>$lead['linked']]);
                echo '<p><a href="'.esc_url($url).'">View linked lead</a></p>';
            }
        }
        if ($lead['note'] !== '') { echo '<h3>Counsellor notes</h3><p class="plain">'.esc_html($lead['note']).'</p>'; }
        echo '</section><section class="card"><h3>Visitor journey</h3>';
        if (!$lead['steps']) { echo '<p class="muted">No journey events were recorded.</p>'; }
        echo '<ol class="journey">';
        foreach ($lead['steps'] as $index=>$step) {
            $last = $index === array_key_last($lead['steps']);
            echo '<li'.($last ? ' aria-current="step"' : '').'><strong>'.esc_html($step['label']).'</strong>';
            if ($last) { echo ' <span class="muted">· Last recorded</span>'; }
            echo '<small>'.esc_html($step['detail']).'</small>';
            if (!empty($step['text'])) { echo '<p class="plain">'.esc_html($step['text']).'</p>'; }
            echo '</li>';
        }
        echo '</ol></section><section class="card"><h3>Lead source and campaign</h3>';
        self::fields(['Acquisition source'=>$lead['source'], 'Submitted from'=>$lead['page']] + TLIT_Attribution::display($lead['tracking']));
        echo '</section>';
    }

    private static function fields($values) {
        echo '<dl>';
        foreach ($values as $label=>$value) {
            echo '<div><dt>'.esc_html($label).'</dt><dd>'.esc_html($value !== '' ? $value : 'Not recorded').'</dd></div>';
        }
        echo '</dl>';
    }

    private static function download($section, $search, $record) {
        $csv = fopen('php://temp', 'w+b');
        if (!$csv) { self::notice('The CSV could not be generated.', 503); return; }
        try {
            $headings = ['Reference','Name','Email','Phone','Course','Status','Acquisition source','Submission page',
                'Received IST','Updated IST','Counsellor notes','Captured answers','Visitor journey'];
            fputcsv($csv, array_merge($headings, TLIT_Attribution::keys()), ',', '"', '');
            $rows = $record ? [$record] : TLIT_CB_Workspace_Data::export_rows($section, $search);
            foreach ($rows as $row) {
                $lead = TLIT_CB_Workspace_Data::project($section, $row, true);
                $cells = [$lead['reference'],$lead['name'],$lead['email'],$lead['phone'],$lead['course'],$lead['status'],
                    $lead['source'],$lead['page'],$lead['created'],$lead['updated'],$lead['note'],
                    wp_json_encode($lead['answers']),wp_json_encode($lead['steps'])];
                $saved = fputcsv($csv, array_map([TLIT_CB_Workspace_Data::class,'csv_value'], array_merge($cells, array_values($lead['tracking']))), ',', '"', '');
                if ($saved === false) { throw new RuntimeException('Workspace CSV write failed.'); }
            }
            if (!TLIT_CB_Workspace_Access::authorized($_COOKIE[TLIT_CB_Workspace_Access::COOKIE] ?? null)) {
                self::notice('Open the shared private link again to download the CSV.', 403);
                return;
            }
            status_header(200);
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="bridge-'.($record ? $lead['reference'] : $section).'.csv"');
            rewind($csv);
            fpassthru($csv);
        } catch (Throwable $error) {
            self::notice('The CSV could not be generated. Please try again.', 503);
        } finally {
            fclose($csv);
        }
    }
}
