<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// CSV export of the (filtered) member list – or, with ?template=1, an empty file with the column names only.
$template = query('template') === '1';
// Sensitive fields (IBAN) are never exported
$fields = array_filter(member_fields(), fn($f) => empty($f['sensitive']));

$name = trim(preg_replace('/[^a-z0-9]+/i', '-', club_name()), '-') ?: 'club';
$filename = $template
    ? $name . '-' . t('import-template') . '.csv'
    : $name . '-' . t('members') . '-' . date('Y-m-d') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, private');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM → Excel recognises UTF-8
csv_write_row($out, array_column($fields, 'label'));

if (!$template) {
    $privacy = in_array(query('privacy'), ['accepted', 'missing'], true) ? query('privacy') : '';
    [$whereSql, $args] = member_filter_sql(mb_substr(query('q'), 0, 100), query('status'), $privacy);
    $st = db()->prepare("SELECT * FROM members $whereSql ORDER BY CAST(member_no AS INTEGER), member_no, last_name COLLATE ALPHA, first_name COLLATE ALPHA");
    $st->execute($args);

    $count = 0;
    while ($m = $st->fetch()) {
        $count++;
        $row = [];
        foreach ($fields as $key => $f) {
            $v = (string)($m[$key] ?? '');
            $row[] = match (true) {
                $key === 'status'   => status_label($v),
                $f['type'] === 'date' => format_date($v),
                default             => $v,
            };
        }
        csv_write_row($out, $row);
    }
    audit('members.exported', null, null, null, ['count' => $count]);
}
fclose($out);
