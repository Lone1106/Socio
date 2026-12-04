<?php
/**
 * @var list<array> $items  see AuditListCell::mount()
 */
?>
<ol class="audit-list">
    <?php foreach ($items as $item): ?>
        <li>
            <div class="audit-head">
                <strong><?= esc($item['action']) ?></strong>
                <?php if ($item['link']): ?>
                    <a href="<?= esc($item['link']) ?>"><?= esc($item['entity']) ?></a>
                <?php elseif ($item['entity'] !== null): ?>
                    <span><?= esc($item['entity']) ?></span>
                <?php elseif ($item['removed'] !== null): ?>
                    <span class="muted"><?= esc($item['removed']) ?></span>
                <?php endif; ?>
            </div>
            <div class="audit-meta muted small">
                <time datetime="<?= esc($item['iso']) ?>"><?= esc($item['time']) ?></time> · <?= esc($item['user']) ?>
            </div>
            <?php if ($item['details']): ?>
                <ul class="audit-details small">
                    <?php foreach ($item['details'] as $line): ?><li><?= esc($line) ?></li><?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>
