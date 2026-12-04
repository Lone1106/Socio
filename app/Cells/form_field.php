<?php
/**
 * @var string      $name
 * @var array       $field         label, type, …
 * @var string      $value
 * @var string|null $error
 * @var string      $id
 * @var string      $attributes    required, aria-* and placeholder attributes
 * @var string      $autocomplete
 */
?>
<div class="field span-<?= (int) ($field['span'] ?? (! empty($field['wide']) ? 12 : 6)) ?><?= $error ? ' has-error' : '' ?>">
    <label for="<?= esc($id) ?>"<?= ! empty($field['hide_label']) ? ' class="visually-hidden"' : '' ?>><?= esc($field['label']) ?><?= ! empty($field['required']) ? ' <span class="req" aria-hidden="true">*</span>' : '' ?></label>
    <?php if ($field['type'] === 'textarea'): ?>
        <textarea id="<?= esc($id) ?>" name="<?= esc($name) ?>" rows="4"<?= $attributes ?>><?= esc($value) ?></textarea>
    <?php elseif ($field['type'] === 'select'): ?>
        <select id="<?= esc($id) ?>" name="<?= esc($name) ?>"<?= $attributes ?>>
            <?php foreach ($field['options'] as $key => $label): ?>
                <option value="<?= esc((string) $key) ?>"<?= (string) $key === $value ? ' selected' : '' ?><?= isset($field['option_lang'][$key]) ? ' lang="' . esc($field['option_lang'][$key]) . '"' : '' ?>><?= esc($label) ?></option>
            <?php endforeach; ?>
        </select>
    <?php elseif (! empty($field['today_button'])): ?>
        <div class="input-group">
            <input id="<?= esc($id) ?>" type="<?= esc($field['type']) ?>" name="<?= esc($name) ?>" value="<?= esc($value) ?>"<?= $attributes ?>>
            <button type="button" class="btn" data-today="<?= esc($id) ?>" aria-label="<?= esc(t('Today') . ': ' . $field['label']) ?>"><?= esc(t('Today')) ?></button>
        </div>
    <?php else: ?>
        <input id="<?= esc($id) ?>" type="<?= esc($field['type']) ?>" name="<?= esc($name) ?>" value="<?= esc($value) ?>"<?= $attributes ?><?= $autocomplete ?>>
    <?php endif; ?>
    <?php if ($error): ?><div class="error" id="<?= esc($id) ?>_error"><?= esc($error) ?></div><?php endif; ?>
    <?php if (! empty($field['help'])): ?><div class="help" id="<?= esc($id) ?>_help"><?= esc($field['help']) ?></div><?php endif; ?>
</div>
