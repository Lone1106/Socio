<?php
declare(strict_types=1);

// First-run installer: only reachable while no administrator exists.
if (user_count() > 0) {
    redirect('login');
}

// Language switch for the setup screen itself (stored in the session until setup is complete)
if (isset(LANGUAGES[query('lang')])) {
    $_SESSION['lang'] = query('lang');
    redirect('setup');
}

$errors = [];
$v = ['club_name' => '', 'name' => '', 'email' => '', 'language' => lang()];

if (is_post()) {
    $v = ['club_name' => post('club_name'), 'name' => post('name'), 'email' => mb_strtolower(post('email')), 'language' => post('language')];
    $password = (string)($_POST['password'] ?? '');

    if ($v['club_name'] === '' || mb_strlen($v['club_name']) > 120) $errors['club_name'] = t('Please enter a club name (max. 120 characters).');
    if ($v['name'] === '' || mb_strlen($v['name']) > 120) $errors['name'] = t('Please enter a name.');
    if (!valid_email($v['email'])) $errors['email'] = t('Please enter a valid e-mail address.');
    if (!isset(LANGUAGES[$v['language']])) $errors['language'] = t('Invalid selection.');
    if ($p = password_problem($password, (string)($_POST['password_confirm'] ?? ''))) $errors['password'] = $p;

    if (!$errors) {
        $db = db();
        $db->exec('BEGIN IMMEDIATE'); // takes the write lock right away
        // Re-check inside the transaction so two simultaneous setup requests cannot both create an admin
        if ((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
            $db->exec('ROLLBACK');
            redirect('login');
        }
        set_setting('club_name', $v['club_name']);
        set_setting('language', $v['language']);
        $db->prepare('INSERT INTO users (name, email, password_hash, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$v['name'], $v['email'], password_hash($password, PASSWORD_DEFAULT), now()]);
        $db->exec('COMMIT');
        unset($_SESSION['lang']);
        flash('success', t('Setup complete. Please sign in – a login code will be sent to your e-mail address.'));
        redirect('login');
    }
}

auth_header(t('Welcome – initial setup'));
?>
<nav class="lang-switch small" aria-label="<?= e(t('Language')) ?>">
    <?php foreach (LANGUAGES as $code => $label): ?>
        <a href="<?= e(url('setup', ['lang' => $code])) ?>" lang="<?= e($code) ?>" hreflang="<?= e($code) ?>"<?= lang() === $code ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>

</nav>
<p class="muted"><?= e(t('Create the club and the first administrator account. Sign-in requires a code sent by e-mail, so make sure the address is reachable.')) ?></p>
<form method="post" class="stack">
    <?= csrf_field() ?>
    <?php form_field('club_name', ['label' => t('Club name'), 'type' => 'text', 'required' => true], $v['club_name'], $errors['club_name'] ?? null); ?>
    <?php form_field('language', ['label' => t('Language'), 'type' => 'select', 'options' => LANGUAGES, 'option_lang' => ['en' => 'en', 'de' => 'de'], 'required' => true], $v['language'], $errors['language'] ?? null); ?>
    <?php form_field('name', ['label' => t('Your name'), 'type' => 'text', 'required' => true], $v['name'], $errors['name'] ?? null); ?>
    <?php form_field('email', ['label' => t('E-mail'), 'type' => 'email', 'required' => true], $v['email'], $errors['email'] ?? null); ?>
    <?php form_field('password', ['label' => t('Password'), 'type' => 'password', 'required' => true, 'help' => t('At least {min} characters.', ['min' => MIN_PASSWORD_LENGTH])], '', $errors['password'] ?? null); ?>
    <?php form_field('password_confirm', ['label' => t('Repeat password'), 'type' => 'password', 'required' => true], ''); ?>
    <button type="submit" class="btn btn-primary btn-block"><?= e(t('Create administrator')) ?></button>
</form>
<?php auth_footer();
