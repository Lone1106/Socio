<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\MemberModel;

/** Recycle bin: deleted members can be restored for TRASH_DAYS days, then they are removed automatically. */
class Trash extends BaseController
{
    public function index()
    {
        $members = model(MemberModel::class);

        if ($this->isPost()) {
            $action = post('action');
            if ($action === 'empty') {
                $all = $members->trashed();
                foreach ($all as $m) {
                    $members->purge($m);
                }
                flash('success', t('The recycle bin has been emptied ({count} members deleted permanently).', ['count' => count($all)]));

                return $this->redirectTo('trash');
            }
            $member = $members->findTrashed((int) post('id'));
            if ($member && $action === 'restore') {
                $members->restore($member);
                flash('success', t('"{name}" has been restored.', ['name' => member_name($member)]));
            } elseif ($member && $action === 'purge') {
                $members->purge($member);
                flash('success', t('Member deleted permanently.'));
            }

            return $this->redirectTo('trash');
        }

        return view('pages/trash', ['title' => t('Recycle bin'), 'active' => 'trash', 'members' => $members->trashed()]);
    }
}
