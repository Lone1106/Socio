<?php
/**
 * @var string $active
 * @var array  $groups
 */
?>
<nav aria-label="<?= esc(t('Main navigation')) ?>">
    <?php $g = 0; foreach ($groups as $groupLabel => $items): $g++; ?>
        <div class="nav-group" role="group" aria-labelledby="nav-group-<?= $g ?>">
            <h2 class="nav-heading" id="nav-group-<?= $g ?>"><?= esc($groupLabel) ?></h2>
            <?php foreach ($items as $page => $label): ?>
                <a href="<?= esc(url($page)) ?>" class="<?= $active === $page ? 'active' : '' ?>"<?= $active === $page ? ' aria-current="page"' : '' ?>>
                    <?= icon($page) ?><span><?= esc($label) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</nav>
