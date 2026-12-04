<?php

declare(strict_types=1);

namespace App\Cells;

use App\Models\AuditModel;
use App\Models\MemberModel;
use CodeIgniter\View\Cells\Cell;

/**
 * Change log list (template: audit_list.php) – on the change log page and in a member's history.
 * Members an entry is about are linked while they still exist.
 */
class AuditListCell extends Cell
{
    /** @var list<array> log entries (AuditModel::entries()) */
    public array $entries = [];

    /** Show which record an entry is about. */
    public bool $showEntity = true;

    /** @var list<array{action: string, entity: ?string, link: ?string, removed: ?string, time: string, iso: string, user: string, details: list<string>}> */
    public array $items = [];

    public function mount(): void
    {
        $members = model(MemberModel::class);
        foreach ($this->entries as $entry) {
            $label = (string) $entry['entity_label'];
            $id    = (int) $entry['entity_id'];
            $item  = ['entity' => null, 'link' => null, 'removed' => null];
            if (! $this->showEntity) {
                // the list is about one record already
            } elseif ($entry['entity_type'] === 'member' && $label === '') {
                $item['removed'] = t('Member #{id} (personal data removed)', ['id' => $entry['entity_id']]);
            } elseif ($entry['entity_type'] === 'member') {
                $item['entity'] = $label;
                $item['link']   = $members->findMember($id) ? member_url($id) : null;
            } elseif ($label !== '') {
                $item['entity'] = $label;
            }
            $this->items[] = $item + [
                'action'  => AuditModel::actionLabel($entry['action']),
                'time'    => format_datetime($entry['created_at']),
                'iso'     => date('c', strtotime($entry['created_at'])),
                'user'    => AuditModel::userLabel($entry),
                'details' => AuditModel::details($entry),
            ];
        }
    }
}
