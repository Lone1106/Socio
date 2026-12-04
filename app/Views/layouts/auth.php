<?php
/**
 * Layout for the sign-in, code and setup pages.
 *
 * @var string $title
 */
?>
<?= $this->include('layouts/head') ?>
<body class="auth">
<a class="skip-link" href="#main"><?= esc(t('Skip to content')) ?></a>
<?= theme_toggle('auth-theme') ?>
<div class="auth-wrap">
    <?= club_brand() ?>
    <main class="card" id="main" tabindex="-1">
        <h1><?= esc($title) ?></h1>
        <?= test_banner() ?>
        <?= render_flashes() ?>
<?= $this->renderSection('content') ?>
    </main>
</div>
<footer class="credit"><?= legal_links() ?><?= credit() ?></footer>
</body>
</html>
