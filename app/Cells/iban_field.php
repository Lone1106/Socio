<?php
/**
 * @var array       $field
 * @var string      $masked
 * @var string|null $error
 * @var string      $entered
 */
$describedBy = trim(($error ? 'f_iban_error ' : '') . 'f_iban_help');
?>
<div class="field span-12<?= $error ? ' has-error' : '' ?>">
    <label for="f_iban"><?= esc($field['label']) ?></label>
    <?php if ($masked !== ''): ?>
        <div class="iban-current"><span class="iban-value"><?= esc($masked) ?></span></div>
    <?php endif; ?>
    <input id="f_iban" type="text" name="iban" value="<?= esc($entered) ?>" autocomplete="off" spellcheck="false" autocapitalize="characters"
           maxlength="42" placeholder="<?= esc($masked !== '' ? t('Enter a new IBAN to replace it') : 'DE00 0000 0000 0000 0000 00') ?>"
           <?= $error ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= esc($describedBy) ?>">
    <?php if ($error): ?><div class="error" id="f_iban_error"><?= esc($error) ?></div><?php endif; ?>
    <div class="help" id="f_iban_help"><?= esc($masked !== '' ? t('Leave empty to keep the stored IBAN.') : t('Optional. Spaces are allowed.')) ?></div>
    <?php if ($masked !== ''): ?>
        <label class="checkbox"><input type="checkbox" name="iban_remove" value="1"> <?= esc(t('Remove stored IBAN')) ?></label>
    <?php endif; ?>
</div>
