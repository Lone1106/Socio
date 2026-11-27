<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Change log list (used on the change log page and in the member history).
 */
function render_audit_list(array $entries, bool $showEntity = true): void
{
    ?>
    <ol class="audit-list">
        <?php foreach ($entries as $entry): $details = audit_details($entry); ?>
            <li>
                <div class="audit-head">
                    <strong><?= e(audit_action_label($entry['action'])) ?></strong>
                    <?php if ($showEntity && $entry['entity_type'] === 'member'): ?>
                        <?php if ($entry['entity_label'] !== null && $entry['entity_label'] !== ''): ?>
                            <?php if (find_member((int)$entry['entity_id'])): ?>
                                <a href="<?= e(member_url((int)$entry['entity_id'])) ?>"><?= e($entry['entity_label']) ?></a>
                            <?php else: ?>
                                <span><?= e($entry['entity_label']) ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="muted"><?= e(t('Member #{id} (personal data removed)', ['id' => $entry['entity_id']])) ?></span>
                        <?php endif; ?>
                    <?php elseif ($showEntity && $entry['entity_label']): ?>
                        <span><?= e($entry['entity_label']) ?></span>
                    <?php endif; ?>
                </div>
                <div class="audit-meta muted small">
                    <time datetime="<?= e(date('c', strtotime($entry['created_at']))) ?>"><?= e(format_datetime($entry['created_at'])) ?></time>
                    · <?= e($entry['user_name'] === 'System' ? t('System') : (string)$entry['user_name']) ?>
                </div>
                <?php if ($details): ?>
                    <ul class="audit-details small">
                        <?php foreach ($details as $line): ?><li><?= e($line) ?></li><?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php
}
