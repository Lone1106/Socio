/**
 * Drag & drop file upload: <label class="dropzone" data-dropzone> with a hidden <input type="file">.
 * Shows the chosen file name. Within the same .field (logo) optionally:
 * - [data-upload-preview]: shows the chosen image, else the stored one, else <template data-upload-empty> (after removal)
 * - [data-upload-clear]: ✕ on the preview (upload_remove_button()) – takes back the chosen file, or marks the stored
 *   image for removal by setting the hidden [data-upload-remove] field to 1
 * - [data-upload-uncheck]: checkboxes a chosen file unchecks
 */
(function () {
    'use strict';
    document.querySelectorAll('[data-dropzone]').forEach(function (zone) {
        var input = zone.querySelector('input[type=file]');
        var nameEl = zone.querySelector('[data-filename]');
        var scope = zone.closest('.field') || document;
        var preview = scope.querySelector('[data-upload-preview]');
        var empty = scope.querySelector('template[data-upload-empty]');
        var clear = scope.querySelector('[data-upload-clear]');
        var remove = scope.querySelector('[data-upload-remove]'); // only there when an image is stored
        var uncheck = scope.querySelectorAll('[data-upload-uncheck]');
        var stored = preview ? preview.innerHTML : '';
        var objectUrl = null;

        function render() {
            var file = input.files[0];
            var image = file && /^image\//.test(file.type);
            var removed = remove && remove.value === '1';

            if (nameEl) nameEl.textContent = file ? file.name + ' · ' + Math.max(1, Math.round(file.size / 1024)) + ' KB' : '';
            zone.classList.toggle('has-file', !!file);

            if (preview) {
                if (objectUrl) URL.revokeObjectURL(objectUrl);
                objectUrl = null;
                if (image) {
                    var img = document.createElement('img');
                    img.alt = '';
                    img.src = objectUrl = URL.createObjectURL(file);
                    preview.replaceChildren(img);
                } else {
                    preview.innerHTML = removed && empty ? empty.innerHTML : stored;
                }
            }
            if (clear) {
                clear.hidden = !(file || (remove && !removed));
                var label = file ? clear.dataset.labelFile : clear.dataset.labelStored;
                clear.setAttribute('aria-label', label);
                clear.title = label;
            }
        }

        function choose(files) {
            if (files) input.files = files;
            if (input.files[0]) {
                if (remove) remove.value = '0'; // the new image replaces the stored one anyway
                uncheck.forEach(function (box) { box.checked = false; });
            }
            render();
        }

        input.addEventListener('change', function () { choose(); });

        ['dragenter', 'dragover'].forEach(function (type) {
            zone.addEventListener(type, function (ev) { ev.preventDefault(); zone.classList.add('is-dragover'); });
        });
        ['dragleave', 'drop'].forEach(function (type) {
            zone.addEventListener(type, function (ev) { ev.preventDefault(); zone.classList.remove('is-dragover'); });
        });
        zone.addEventListener('drop', function (ev) {
            if (ev.dataTransfer && ev.dataTransfer.files.length) choose(ev.dataTransfer.files);
        });

        if (clear) {
            clear.addEventListener('click', function () {
                if (input.files[0]) {
                    input.value = '';    // take back the chosen file → the stored image again
                } else if (remove) {
                    remove.value = '1';  // removed when the form is saved
                }
                render();
                if (clear.hidden) input.focus(); // the button is gone – keep the focus in the field
            });
        }
    });
})();
