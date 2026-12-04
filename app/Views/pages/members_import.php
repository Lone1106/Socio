<?php
/**
 * CSV import: upload form, or the preview of a prepared import.
 *
 * @var array|null  $plan    prepared import (see Csv::prepareImport())
 * @var string|null $error
 * @var string      $mode    'skip' or 'update'
 * @var array       $labels  member field => label
 */

use App\Libraries\Csv;

?>
<?= $this->extend('layouts/staff') ?>
<?= $this->section('content') ?>
<?php if (! $plan): ?>
    <form method="post" enctype="multipart/form-data" class="card card-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload">
        <?php if ($error): ?><div class="alert alert-error" role="alert" id="import-error"><?= esc($error) ?></div><?php endif; ?>

        <?= form_section_start(t('CSV file'), t('Use the same format as the export. Column names in English or German are recognised.')) ?>
            <div class="field span-12">
                <label class="dropzone" data-dropzone>
                    <input type="file" name="csv" accept=".csv,text/csv,text/plain" class="visually-hidden" required
                           aria-describedby="csv-hint<?= $error ? ' import-error' : '' ?>">
                    <?= icon('upload') ?>
                    <span class="dz-title"><strong><?= esc(t('Click to upload')) ?></strong> <?= esc(t('or drag and drop')) ?></span>
                    <span class="dz-hint" id="csv-hint"><?= esc(t('CSV, max. 2 MB, up to {max} rows · separated by semicolon or comma', ['max' => Csv::IMPORT_MAX_ROWS])) ?></span>
                    <span class="dz-file" data-filename aria-live="polite"></span>
                </label>
                <p class="help"><a href="<?= esc(url('members_export', ['template' => 1])) ?>"><?= esc(t('Download empty template')) ?></a>
                    · <?= esc(t('Required columns: {columns}', ['columns' => $labels['first_name'] . ', ' . $labels['last_name'] . ', ' . $labels['email']])) ?></p>
            </div>
        <?= form_section_end() ?>

        <?= form_section_start(t('Existing members'), t('Members are matched by their member number.')) ?>
            <fieldset class="field span-12 radio-group">
                <legend class="visually-hidden"><?= esc(t('Existing members')) ?></legend>
                <label class="radio"><input type="radio" name="mode" value="skip"<?= $mode === 'skip' ? ' checked' : '' ?>> <?= esc(t('Skip – only add new members')) ?></label>
                <label class="radio"><input type="radio" name="mode" value="update"<?= $mode === 'update' ? ' checked' : '' ?>> <?= esc(t('Update with the values from the file')) ?></label>
                <p class="help"><?= esc(t('Columns that are not in the file keep their current values.')) ?></p>
            </fieldset>
        <?= form_section_end() ?>

        <div class="form-actions bar">
            <button type="submit" class="btn btn-primary"><?= esc(t('Check file')) ?></button>
            <a href="<?= esc(url('members')) ?>" class="btn btn-ghost"><?= esc(t('Cancel')) ?></a>
            <span class="form-meta push-right"><?= esc(t('Nothing is saved before you confirm.')) ?></span>
        </div>
    </form>

<?php else: ?>
    <?php $ok = count($plan['create']) + count($plan['update']); ?>
    <section class="card" aria-labelledby="preview-title">
        <h2 id="preview-title"><?= esc(t('Preview: {file}', ['file' => $plan['filename'] ?? ''])) ?></h2>
        <div class="import-summary">
            <div class="stat"><span class="stat-value"><?= count($plan['create']) ?></span><span class="stat-label"><?= esc(t('will be added')) ?></span></div>
            <div class="stat"><span class="stat-value"><?= count($plan['update']) ?></span><span class="stat-label"><?= esc(t('will be updated')) ?></span></div>
            <div class="stat"><span class="stat-value"><?= (int) $plan['skipped'] ?></span><span class="stat-label"><?= esc(t('skipped (already exist)')) ?></span></div>
            <div class="stat"><span class="stat-value"><?= count($plan['errors']) ?></span><span class="stat-label"><?= esc(t('rows with errors')) ?></span></div>
        </div>

        <p class="small muted">
            <?= esc(t('Recognised columns: {columns}', ['columns' => implode(', ', array_map(fn($k) => $labels[$k], $plan['columns']))])) ?>
            <?php if ($plan['ignored']): ?><br><?= esc(t('Ignored columns: {columns}', ['columns' => implode(', ', $plan['ignored'])])) ?><?php endif; ?>
        </p>

        <?php if ($plan['errors']): ?>
            <div class="alert alert-error" role="alert">
                <strong><?= esc(t('These rows will not be imported:')) ?></strong>
                <ul class="import-errors">
                    <?php foreach (array_slice($plan['errors'], 0, 100) as [$line, $messages]): ?>
                        <li><?= esc(t('Line {line}', ['line' => $line])) ?>: <?= esc(implode(' ', $messages)) ?></li>
                    <?php endforeach; ?>
                    <?php if (count($plan['errors']) > 100): ?><li>…</li><?php endif; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($ok): ?>
            <div class="table-scroll" role="region" aria-labelledby="preview-caption" tabindex="0">
                <table class="table">
                    <caption id="preview-caption" class="visually-hidden"><?= esc(t('Preview')) ?></caption>
                    <thead><tr>
                        <th scope="col"><?= esc($labels['member_no']) ?></th>
                        <th scope="col"><?= esc(t('Name')) ?></th>
                        <th scope="col"><?= esc($labels['email']) ?></th>
                        <th scope="col"><?= esc($labels['status']) ?></th>
                        <th scope="col"><?= esc(t('Action')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach (array_slice([...array_map(fn($d) => [$d, 'new'], $plan['create']), ...array_map(fn($u) => [$u['data'], 'update'], $plan['update'])], 0, 15) as [$d, $act]): ?>
                        <tr>
                            <td class="muted"><?= esc($d['member_no'] !== '' ? $d['member_no'] : t('auto')) ?></td>
                            <td><?= esc($d['last_name'] . ', ' . $d['first_name']) ?></td>
                            <td><?= esc($d['email']) ?></td>
                            <td><span class="badge badge-<?= esc($d['status']) ?>"><?= esc(status_label($d['status'])) ?></span></td>
                            <td><?= $act === 'new' ? '<span class="badge badge-active">' . esc(t('new')) . '</span>' : '<span class="badge badge-passive">' . esc(t('update')) . '</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($ok > 15): ?><p class="small muted"><?= esc(t('… and {count} more.', ['count' => $ok - 15])) ?></p><?php endif; ?>
        <?php endif; ?>

        <div class="form-actions bar">
            <?php if ($ok): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="confirm">
                    <button type="submit" class="btn btn-primary"><?= esc($ok === 1 ? t('Import 1 member now') : t('Import {count} members now', ['count' => $ok])) ?></button>
                </form>
            <?php endif; ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel">
                <button type="submit" class="btn<?= $ok ? ' btn-ghost' : '' ?>"><?= esc($ok ? t('Cancel') : t('Choose another file')) ?></button>
            </form>
        </div>
    </section>
<?php endif; ?>
<?= $this->endSection() ?>
