<?php /* The confirmation modal used by forms with data-confirm (see public/assets/js/confirm.js). */ ?>
<dialog id="confirm-dialog" class="dialog" aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-message">
    <div class="dialog-body">
        <h2 id="confirm-dialog-title" class="dialog-title"><?= esc(t('Please confirm')) ?></h2>
        <p id="confirm-dialog-message" class="dialog-message" data-confirm-message></p>
    </div>
    <div class="dialog-actions">
        <button type="button" class="btn btn-ghost" data-confirm-cancel><?= esc(t('Cancel')) ?></button>
        <button type="button" class="btn btn-primary" data-confirm-ok><?= esc(t('Yes')) ?></button>
    </div>
</dialog>
