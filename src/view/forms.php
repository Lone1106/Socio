<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * Form helpers: sectioned forms and fields with label, help text, errors and ARIA wiring.
 */

/** Open a form section: title + description on the left, a 12-column field grid on the right. */
function form_section_start(string $title, string $description = '', int $level = 2): void
{
    $h = 'h' . max(2, min(4, $level));
    ?>
    <div class="form-section">
        <div class="form-section-head">
            <<?= $h ?>><?= e($title) ?></<?= $h ?>>
            <?php if ($description !== ''): ?><p><?= e($description) ?></p><?php endif; ?>
        </div>
        <div class="form-grid">
    <?php
}

function form_section_end(): void
{
    echo "        </div>\n    </div>\n";
}

/**
 * Render a single form field. Width via 'span' (1–12 columns, default 6) or 'wide' => true (12).
 * Errors and help texts are linked via aria-describedby, invalid fields get aria-invalid.
 */
function form_field(string $name, array $f, string $value, ?string $error = null): void
{
    $id = 'f_' . $name;
    $describedBy = trim(($error ? $id . '_error ' : '') . (!empty($f['help']) ? $id . '_help' : ''));
    $attrs = (!empty($f['required']) ? ' required' : '')
           . ($error ? ' aria-invalid="true"' : '')
           . ($describedBy !== '' ? ' aria-describedby="' . e($describedBy) . '"' : '');
    $auto = match ($f['type']) {
        'password' => match (true) {
            str_contains($name, 'setup')                                => ' autocomplete="off"',
            str_contains($name, 'current') || str_contains($name, 'backup') => ' autocomplete="current-password"',
            default                                                     => ' autocomplete="new-password"',
        },
        'email'    => ' autocomplete="off"',
        default    => '',
    };
    ?>
    <div class="field span-<?= (int)($f['span'] ?? (!empty($f['wide']) ? 12 : 6)) ?><?= $error ? ' has-error' : '' ?>">
        <label for="<?= e($id) ?>"<?= !empty($f['hide_label']) ? ' class="visually-hidden"' : '' ?>><?= e($f['label']) ?><?= !empty($f['required']) ? ' <span class="req" aria-hidden="true">*</span>' : '' ?></label>
        <?php if ($f['type'] === 'textarea'): ?>
            <textarea id="<?= e($id) ?>" name="<?= e($name) ?>" rows="4"<?= $attrs ?>><?= e($value) ?></textarea>
        <?php elseif ($f['type'] === 'select'): ?>
            <select id="<?= e($id) ?>" name="<?= e($name) ?>"<?= $attrs ?>>
                <?php foreach ($f['options'] as $k => $label): ?>
                    <option value="<?= e($k) ?>"<?= (string)$k === $value ? ' selected' : '' ?><?= isset($f['option_lang'][$k]) ? ' lang="' . e($f['option_lang'][$k]) . '"' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        <?php elseif (!empty($f['today_button'])): ?>
            <div class="input-group">
                <input id="<?= e($id) ?>" type="<?= e($f['type']) ?>" name="<?= e($name) ?>" value="<?= e($value) ?>"<?= $attrs ?>>
                <button type="button" class="btn" data-today="<?= e($id) ?>" aria-label="<?= e(t('Today') . ': ' . $f['label']) ?>"><?= e(t('Today')) ?></button>
            </div>
        <?php else: ?>
            <input id="<?= e($id) ?>" type="<?= e($f['type']) ?>" name="<?= e($name) ?>" value="<?= e($value) ?>"<?= $attrs ?><?= $auto ?>>
        <?php endif; ?>
        <?php if ($error): ?><div class="error" id="<?= e($id) ?>_error"><?= e($error) ?></div><?php endif; ?>
        <?php if (!empty($f['help'])): ?><div class="help" id="<?= e($id) ?>_help"><?= e($f['help']) ?></div><?php endif; ?>
    </div>
    <?php
}

/**
 * IBAN field: the stored value is never put into the page. It shows the masked IBAN; typing a new one replaces it,
 * leaving it empty keeps it. (Administrators can reveal the full IBAN in the member's detail view – logged.)
 */
function iban_field(array $f, ?array $member, ?string $error, string $entered = ''): void
{
    $id = 'f_iban';
    $masked = $member ? member_iban_masked($member) : '';
    $describedBy = trim(($error ? $id . '_error ' : '') . $id . '_help');
    ?>
    <div class="field span-12<?= $error ? ' has-error' : '' ?>">
        <label for="<?= $id ?>"><?= e($f['label']) ?></label>
        <?php if ($masked !== ''): ?>
            <div class="iban-current"><span class="iban-value"><?= e($masked) ?></span></div>
        <?php endif; ?>
        <input id="<?= $id ?>" type="text" name="iban" value="<?= e($entered) ?>" autocomplete="off" spellcheck="false" autocapitalize="characters"
               maxlength="42" placeholder="<?= e($masked !== '' ? t('Enter a new IBAN to replace it') : 'DE00 0000 0000 0000 0000 00') ?>"
               <?= $error ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= e($describedBy) ?>">
        <?php if ($error): ?><div class="error" id="<?= $id ?>_error"><?= e($error) ?></div><?php endif; ?>
        <div class="help" id="<?= $id ?>_help"><?= e($masked !== '' ? t('Leave empty to keep the stored IBAN.') : t('Optional. Spaces are allowed.')) ?></div>
        <?php if ($masked !== ''): ?>
            <label class="checkbox"><input type="checkbox" name="iban_remove" value="1"> <?= e(t('Remove stored IBAN')) ?></label>
        <?php endif; ?>
    </div>
    <?php
}
