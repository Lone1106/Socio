/**
 * Drag & drop file upload: <label class="dropzone" data-dropzone> with a hidden <input type="file">.
 * Shows the chosen file name; for the logo also a live preview ([data-logo-preview]).
 */
(function () {
    'use strict';
    document.querySelectorAll('[data-dropzone]').forEach(function (zone) {
        var input = zone.querySelector('input[type=file]');
        var nameEl = zone.querySelector('[data-filename]');
        var preview = document.querySelector('[data-logo-preview]');
        var remove = document.querySelector('[data-remove-logo]');
        var originalPreview = preview ? preview.innerHTML : '';

        function showFile(file) {
            if (!file) {
                if (nameEl) nameEl.textContent = '';
                zone.classList.remove('has-file');
                if (preview) preview.innerHTML = originalPreview;
                return;
            }
            if (nameEl) nameEl.textContent = file.name + ' · ' + Math.max(1, Math.round(file.size / 1024)) + ' KB';
            zone.classList.add('has-file');
            if (remove) remove.checked = false;
            if (preview && /^image\//.test(file.type)) {
                var img = document.createElement('img');
                img.alt = '';
                img.src = URL.createObjectURL(file);
                preview.innerHTML = '';
                preview.appendChild(img);
                preview.classList.remove('is-removed');
            }
        }

        input.addEventListener('change', function () { showFile(input.files[0]); });

        ['dragenter', 'dragover'].forEach(function (type) {
            zone.addEventListener(type, function (ev) { ev.preventDefault(); zone.classList.add('is-dragover'); });
        });
        ['dragleave', 'drop'].forEach(function (type) {
            zone.addEventListener(type, function (ev) { ev.preventDefault(); zone.classList.remove('is-dragover'); });
        });
        zone.addEventListener('drop', function (ev) {
            if (ev.dataTransfer && ev.dataTransfer.files.length) {
                input.files = ev.dataTransfer.files;
                showFile(input.files[0]);
            }
        });

        if (remove && preview) {
            remove.addEventListener('change', function () {
                if (remove.checked) {
                    input.value = '';
                    showFile(null);
                }
                preview.classList.toggle('is-removed', remove.checked);
            });
        }
    });
})();
