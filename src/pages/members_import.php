<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/*
 * CSV import in two steps:
 *   1. Upload: the file is read and validated, nothing is saved yet. The result ("plan") is kept in the session.
 *   2. Preview → "Import now": the plan is written to the database in one transaction.
 * Logic: src/csv.php
 */

$plan = $_SESSION['import'] ?? null;
if ($plan && time() - (int)$plan['created_at'] > IMPORT_TTL) {
    unset($_SESSION['import']);
    $plan = null;
}
$error = null;
$mode = post('mode') === 'update' ? 'update' : 'skip';

if (is_post()) {
    $action = post('action');

    if ($action === 'cancel') {
        unset($_SESSION['import']);
        redirect('members_import');
    }

    if ($action === 'confirm' && $plan) {
        [$created, $updated, $skipped] = import_apply($plan);
        unset($_SESSION['import']);
        flash('success', t('Import finished: {created} added, {updated} updated, {skipped} skipped.',
            ['created' => $created, 'updated' => $updated, 'skipped' => $skipped]));
        redirect('members');
    }

    if ($action === 'upload') {
        $file = $_FILES['csv'] ?? null;
        try {
            if (!is_array($file) || !is_int($file['error'] ?? null) || $file['error'] === UPLOAD_ERR_NO_FILE) {
                throw new RuntimeException(t('Please choose a CSV file.'));
            }
            if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > IMPORT_MAX_BYTES) {
                throw new RuntimeException(t('The file must be smaller than 2 MB.'));
            }
            if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                throw new RuntimeException(t('Upload failed. Please try again.'));
            }
            if (!preg_match('/\.(csv|txt)$/i', (string)$file['name'])) {
                throw new RuntimeException(t('Please choose a CSV file.'));
            }
            [$header, $rows] = csv_read($file['tmp_name']);
            $plan = import_prepare($header, $rows, $mode);
            $plan['filename'] = basename((string)$file['name']);
            $_SESSION['import'] = $plan;
            redirect('members_import');
        } catch (RuntimeException $ex) {
            $error = $ex->getMessage();
        }
    }
}

$labels = array_map(fn($f) => $f['label'], member_fields());

layout_header(t('Import members'), 'members');
?>
<?php if (!$plan): ?>
    <form method="post" enctype="multipart/form-data" class="card card-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload">
        <?php if ($error): ?><div class="alert alert-error" role="alert" id="import-error"><?= e($error) ?></div><?php endif; ?>

        <?php form_section_start(t('CSV file'), t('Use the same format as the export. Column names in English or German are recognised.')); ?>
            <div class="field span-12">
                <label class="dropzone" data-dropzone>
                    <input type="file" name="csv" accept=".csv,text/csv,text/plain" class="visually-hidden" required
                           aria-describedby="csv-hint<?= $error ? ' import-error' : '' ?>">
                    <?= icon('upload') ?>
                    <span class="dz-title"><strong><?= e(t('Click to upload')) ?></strong> <?= e(t('or drag and drop')) ?></span>
                    <span class="dz-hint" id="csv-hint"><?= e(t('CSV, max. 2 MB, up to {max} rows · separated by semicolon or comma', ['max' => IMPORT_MAX_ROWS])) ?></span>
                    <span class="dz-file" data-filename aria-live="polite"></span>
                </label>
                <p class="help"><a href="<?= e(url('members_export', ['template' => 1])) ?>"><?= e(t('Download empty template')) ?></a>
                    · <?= e(t('Required columns: {columns}', ['columns' => $labels['first_name'] . ', ' . $labels['last_name'] . ', ' . $labels['email']])) ?></p>
            </div>
        <?php form_section_end(); ?>

        <?php form_section_start(t('Existing members'), t('Members are matched by their member number.')); ?>
            <fieldset class="field span-12 radio-group">
                <legend class="visually-hidden"><?= e(t('Existing members')) ?></legend>
                <label class="radio"><input type="radio" name="mode" value="skip"<?= $mode === 'skip' ? ' checked' : '' ?>> <?= e(t('Skip – only add new members')) ?></label>
                <label class="radio"><input type="radio" name="mode" value="update"<?= $mode === 'update' ? ' checked' : '' ?>> <?= e(t('Update with the values from the file')) ?></label>
                <p class="help"><?= e(t('Columns that are not in the file keep their current values.')) ?></p>
            </fieldset>
        <?php form_section_end(); ?>

        <div class="form-actions bar">
            <button type="submit" class="btn btn-primary"><?= e(t('Check file')) ?></button>
            <a href="<?= e(url('members')) ?>" class="btn btn-ghost"><?= e(t('Cancel')) ?></a>
            <span class="form-meta push-right"><?= e(t('Nothing is saved before you confirm.')) ?></span>
        </div>
    </form>

<?php else: ?>
    <?php $ok = count($plan['create']) + count($plan['update']); ?>
    <section class="card" aria-labelledby="preview-title">
        <h2 id="preview-title"><?= e(t('Preview: {file}', ['file' => $plan['filename'] ?? ''])) ?></h2>
        <div class="import-summary">
            <div class="stat"><span class="stat-value"><?= count($plan['create']) ?></span><span class="stat-label"><?= e(t('will be added')) ?></span></div>
            <div class="stat"><span class="stat-value"><?= count($plan['update']) ?></span><span class="stat-label"><?= e(t('will be updated')) ?></span></div>
            <div class="stat"><span class="stat-value"><?= (int)$plan['skipped'] ?></span><span class="stat-label"><?= e(t('skipped (already exist)')) ?></span></div>
            <div class="stat"><span class="stat-value"><?= count($plan['errors']) ?></span><span class="stat-label"><?= e(t('rows with errors')) ?></span></div>
        </div>

        <p class="small muted">
            <?= e(t('Recognised columns: {columns}', ['columns' => implode(', ', array_map(fn($k) => $labels[$k], $plan['columns']))])) ?>
            <?php if ($plan['ignored']): ?><br><?= e(t('Ignored columns: {columns}', ['columns' => implode(', ', $plan['ignored'])])) ?><?php endif; ?>
        </p>

        <?php if ($plan['errors']): ?>
            <div class="alert alert-error" role="alert">
                <strong><?= e(t('These rows will not be imported:')) ?></strong>
                <ul class="import-errors">
                    <?php foreach (array_slice($plan['errors'], 0, 100) as [$line, $messages]): ?>
                        <li><?= e(t('Line {line}', ['line' => $line])) ?>: <?= e(implode(' ', $messages)) ?></li>
                    <?php endforeach; ?>
                    <?php if (count($plan['errors']) > 100): ?><li>…</li><?php endif; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($ok): ?>
            <div class="table-scroll" role="region" aria-labelledby="preview-caption" tabindex="0">
                <table class="table">
                    <caption id="preview-caption" class="visually-hidden"><?= e(t('Preview')) ?></caption>
                    <thead><tr>
                        <th scope="col"><?= e($labels['member_no']) ?></th>
                        <th scope="col"><?= e(t('Name')) ?></th>
                        <th scope="col"><?= e($labels['email']) ?></th>
                        <th scope="col"><?= e($labels['status']) ?></th>
                        <th scope="col"><?= e(t('Action')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach (array_slice([...array_map(fn($d) => [$d, 'new'], $plan['create']), ...array_map(fn($u) => [$u['data'], 'update'], $plan['update'])], 0, 15) as [$d, $act]): ?>
                        <tr>
                            <td class="muted"><?= e($d['member_no'] !== '' ? $d['member_no'] : t('auto')) ?></td>
                            <td><?= e($d['last_name'] . ', ' . $d['first_name']) ?></td>
                            <td><?= e($d['email']) ?></td>
                            <td><span class="badge badge-<?= e($d['status']) ?>"><?= e(status_label($d['status'])) ?></span></td>
                            <td><?= $act === 'new' ? '<span class="badge badge-active">' . e(t('new')) . '</span>' : '<span class="badge badge-passive">' . e(t('update')) . '</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($ok > 15): ?><p class="small muted"><?= e(t('… and {count} more.', ['count' => $ok - 15])) ?></p><?php endif; ?>
        <?php endif; ?>

        <div class="form-actions bar">
            <?php if ($ok): ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="confirm">
                    <button type="submit" class="btn btn-primary"><?= e($ok === 1 ? t('Import 1 member now') : t('Import {count} members now', ['count' => $ok])) ?></button>
                </form>
            <?php endif; ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel">
                <button type="submit" class="btn<?= $ok ? ' btn-ghost' : '' ?>"><?= e($ok ? t('Cancel') : t('Choose another file')) ?></button>
            </form>
        </div>
    </section>
<?php endif; ?>
<?php layout_footer();
