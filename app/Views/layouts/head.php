<?php
/**
 * <head> of every page. Stylesheets in load order – each file covers one area (see the header comment in each file);
 * tokens first, then base styles, then layout and components. Scripts are small, independent and loaded with defer.
 *
 * @var string $title
 */
$stylesheets = ['fonts', 'tokens', 'tokens-dark', 'base', 'accessibility', 'layout', 'sidebar', 'mobile-nav', 'auth',
    'buttons', 'forms', 'upload', 'cards', 'tables', 'feedback', 'dialog', 'import', 'audit', 'dashboard'];
$scripts = ['theme', 'confirm', 'forms', 'nav', 'upload', 'exposure', 'testmode'];
?><!DOCTYPE html>
<html lang="<?= esc(ui_lang()) ?>"<?= theme() ? ' data-theme="' . theme() . '"' : '' ?><?= test_mode() ? ' data-test-mode="' . esc(t('Disabled in the test version – you can look around, but not change anything.')) . '"' : '' ?> style="<?= esc(accent_css()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="<?= theme() ?: 'light dark' ?>">
    <meta name="theme-color" content="<?= esc(primary_color()) ?>">
    <title><?= esc($title) ?> · <?= esc(club_name()) ?></title>
    <link rel="preload" href="<?= esc(base_url('assets/fonts/sora-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<?php foreach ($stylesheets as $sheet): ?>
    <link rel="stylesheet" href="<?= esc(asset("css/{$sheet}.css")) ?>">
<?php endforeach; ?>
<?php if ($icons = logo_icons()): /* the club's logo – otherwise Socio's icons */ ?>
    <link rel="icon" type="image/png" href="<?= esc($icons['icon']) ?>" sizes="96x96">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= esc($icons['touch']) ?>">
<?php else: ?>
    <link rel="icon" type="image/png" href="<?= esc(asset('favicon/favicon-96x96.png')) ?>" sizes="96x96">
    <link rel="icon" type="image/svg+xml" href="<?= esc(asset('favicon/favicon.svg')) ?>">
    <link rel="shortcut icon" href="<?= esc(asset('favicon/favicon.ico')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= esc(asset('favicon/apple-touch-icon.png')) ?>">
<?php endif; ?>
    <link rel="manifest" href="<?= esc(site_url('manifest.webmanifest')) ?>">
<?php foreach ($scripts as $script): ?>
    <script src="<?= esc(asset("js/{$script}.js")) ?>" defer></script>
<?php endforeach; ?>
</head>
