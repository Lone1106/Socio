<?php
/**
 * Page links of the lists (CodeIgniter's Pager, template "socio"): all pages, the current one marked.
 *
 * @var \CodeIgniter\Pager\PagerRenderer $pager
 */
$pager->setSurroundCount(1000);
?>
<?php if ($pager->getPageCount() > 1): ?>
<nav class="pagination" aria-label="<?= esc(t('Pages')) ?>">
    <?php foreach ($pager->links() as $link): ?>
        <a href="<?= esc($link['uri']) ?>"<?= $link['active'] ? ' aria-current="page"' : '' ?>><span class="visually-hidden"><?= esc(t('Page')) ?> </span><?= esc((string) $link['title']) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
