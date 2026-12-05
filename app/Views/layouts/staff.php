<?php
/**
 * Layout for pages behind the login: sidebar + main column. The menu is a View Cell (App\Cells\MainNavCell).
 *
 * @var string $title
 * @var string $active  page name of the highlighted menu item
 */
$user = current_user();
?>
<?= $this->include('layouts/head') ?>
<body>
<a class="skip-link" href="#main"><?= esc(t('Skip to content')) ?></a>
<header class="topbar">
    <button type="button" class="icon-btn" data-nav-toggle aria-controls="sidebar" aria-expanded="false" aria-label="<?= esc(t('Open menu')) ?>"><?= icon('menu') ?></button>
    <a href="<?= esc(url('dashboard')) ?>" class="brand-link"><?= club_brand() ?></a>
</header>
<div class="nav-backdrop" data-nav-close></div>
<div class="app">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-top">
            <a href="<?= esc(url('dashboard')) ?>" class="brand-link"><?= club_brand() ?></a>
            <button type="button" class="icon-btn sidebar-close" data-nav-close aria-label="<?= esc(t('Close menu')) ?>"><?= icon('close') ?></button>
        </div>
        <?= view_cell(\App\Cells\MainNavCell::class, ['active' => $active ?? '']) ?>
        <div class="sidebar-footer">
            <div class="user-chip">
                <span class="avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($user['name'] ?? '?', 0, 1))) ?></span>
                <span class="user-name"><span class="visually-hidden"><?= esc(t('Signed in as')) ?> </span><strong><?= esc($user['name'] ?? '') ?></strong></span>
            </div>
            <div class="sidebar-actions">
                <?= theme_toggle() ?>
                <form method="post" data-test-allowed action="<?= esc(url('logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="icon-btn sign-out" title="<?= esc(t('Sign out')) ?>" aria-label="<?= esc(t('Sign out')) ?>"><?= icon('logout') ?></button>
                </form>
            </div>
        </div>
    </aside>
    <div class="main-col">
    <main class="content" id="main" tabindex="-1">
        <h1><?= esc($title) ?></h1>
        <?= test_banner() ?>
        <?= render_flashes() ?>
<?= $this->renderSection('content') ?>
    </main>
    <footer class="credit"><?= credit() ?></footer>
    </div>
</div>
<?= $this->include('layouts/confirm_dialog') ?>
</body>
</html>
