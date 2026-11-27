<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

// Change log as CSV (same format as the member export: UTF-8 with BOM, semicolon-separated).
audit('log.exported');

$name = trim(preg_replace('/[^a-z0-9]+/i', '-', club_name()), '-') ?: 'club';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $name . '-' . t('change-log') . '-' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store, private');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
csv_write_row($out, [t('Date'), t('User'), t('Action'), t('Affects'), t('Details')]);

$st = db()->query('SELECT * FROM audit_log ORDER BY id DESC');
while ($entry = $st->fetch()) {
    $affects = $entry['entity_label'] ?? '';
    if ($affects === '' && $entry['entity_type'] === 'member') {
        $affects = t('Member #{id} (personal data removed)', ['id' => $entry['entity_id']]);
    }
    csv_write_row($out, [
        format_datetime($entry['created_at']),
        $entry['user_name'] === 'System' ? t('System') : (string)$entry['user_name'],
        audit_action_label($entry['action']),
        $affects,
        implode(' | ', audit_details($entry)),
    ]);
}
fclose($out);
