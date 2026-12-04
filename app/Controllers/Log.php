<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Csv;
use App\Models\AuditModel;

/** Change log: who changed what and when (newest first), and its download as CSV. */
class Log extends BaseController
{
    private const PER_PAGE = 50;

    public function index()
    {
        $audit = model(AuditModel::class);

        return view('pages/log', [
            'title'      => t('Change log'),
            'active'     => 'log',
            'entries'    => $audit->orderBy('id', 'DESC')->paginate(self::PER_PAGE),
            'total'      => $audit->pager->getTotal(),
            'pagination' => $audit->pager->links('default', 'socio'),
        ]);
    }

    /** The change log as CSV (same format as the member export: UTF-8 with BOM, semicolon-separated). */
    public function export()
    {
        audit('log.exported');
        $rows = [];
        foreach (model(AuditModel::class)->allEntries() as $entry) {
            $affects = $entry['entity_label'] ?? '';
            if ($affects === '' && $entry['entity_type'] === 'member') {
                $affects = t('Member #{id} (personal data removed)', ['id' => $entry['entity_id']]);
            }
            $rows[] = [
                format_datetime($entry['created_at']),
                AuditModel::userLabel($entry),
                AuditModel::actionLabel($entry['action']),
                $affects,
                implode(' | ', AuditModel::details($entry)),
            ];
        }
        $csv = Csv::build([t('Date'), t('User'), t('Action'), t('Affects'), t('Details')], $rows);

        return $this->response->download(club_file_name() . '-' . t('change-log') . '-' . date('Y-m-d') . '.csv', $csv)
            ->setContentType('text/csv');
    }
}
