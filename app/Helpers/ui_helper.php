<?php

declare(strict_types=1);

/*
 * View helpers for small pieces of HTML, like CodeIgniter's own html and form helpers: icons, assets, branding, form
 * sections, links. They return HTML – print with <?= ?>. Larger components with their own template are View Cells (app/Cells),
 * used with view_cell(); form_field() and iban_field() are shortcuts for theirs.
 */

use App\Cells\FormFieldCell;
use App\Cells\IbanFieldCell;

/**
 * Inline SVG icons (Lucide, ISC license – https://lucide.dev). Inline so no extra requests are needed.
 */
function icon(string $name, string $class = ''): string
{
    static $paths = null;
    $paths ??= [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'members'   => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'settings'  => '<line x1="21" x2="14" y1="4" y2="4"/><line x1="10" x2="3" y1="4" y2="4"/><line x1="21" x2="12" y1="12" y2="12"/><line x1="8" x2="3" y1="12" y2="12"/><line x1="21" x2="16" y1="20" y2="20"/><line x1="12" x2="3" y1="20" y2="20"/><line x1="14" x2="14" y1="2" y2="6"/><line x1="8" x2="8" y1="10" y2="14"/><line x1="16" x2="16" y1="18" y2="22"/>',
        'users'     => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'account'   => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M7 20.662V19a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1.662"/>',
        'trash'     => '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/>',
        'log'       => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'chevron-up'    => '<path d="m18 15-6-6-6 6"/>',
        'chevron-down'  => '<path d="m6 9 6 6 6-6"/>',
        'search'    => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'menu'      => '<line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>',
        'close'     => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'moon'      => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'sun'       => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'download'  => '<path d="M12 4v12m0 0l-4-4m4 4l4-4"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
        'upload'    => '<path d="M12 16V4m0 0l-4 4m4-4l4 4"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
    ];

    return '<svg class="icon' . ($class ? ' ' . $class : '') . '" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/** URL of a file in public/assets/ with its modification time as cache buster. */
function asset(string $path): string
{
    $file = FCPATH . 'assets/' . $path;

    return base_url('assets/' . $path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Theme chosen by the user (cookie set by assets/js/theme.js): 'light', 'dark' or '' = follow the system. */
function theme(): string
{
    $t = service('request')->getCookie('socio_theme');

    return in_array($t, ['light', 'dark'], true) ? $t : '';
}

/** Dark mode toggle button (state is handled by assets/js/theme.js). */
function theme_toggle(string $extraClass = ''): string
{
    return '<button type="button" class="icon-btn theme-toggle ' . esc($extraClass) . '" data-theme-toggle aria-pressed="false" '
         . 'aria-label="' . esc(t('Dark mode')) . '" title="' . esc(t('Dark mode')) . '">'
         . icon('moon', 'i-moon') . icon('sun', 'i-sun') . '</button>';
}

/** Logo (or initial) and name of the club. */
function club_brand(): string
{
    $logo  = logo_url();
    $image = $logo
        ? '<img src="' . esc($logo) . '" alt="">'
        : '<span class="brand-initial">' . esc(mb_strtoupper(mb_substr(club_name(), 0, 1))) . '</span>';

    return '<div class="brand">' . $image . '<span class="brand-name">' . esc(club_name()) . '</span></div>';
}

function credit(): string
{
    // Same text in every language on purpose. The logo (janrei.de) is drawn in the footer's text colour, so it suits
    // the light and the dark theme and takes the accent colour on hover like the text.
    return '<a href="https://janrei.de" target="_blank" rel="noopener noreferrer">Made by '
         . '<svg class="credit-logo" viewBox="0 0 550 550" role="img" aria-label="Jan" focusable="false">'
         . '<path fill="currentColor" fill-rule="evenodd" transform="matrix(2.583905 0 0 3.319226 -507.897094 -513.324357)" '
         . 'd="M239.133,287.213L239.133,320.353L196.562,320.353L196.562,287.213L239.133,287.213ZM239.133,287.213L239.133,254.073L196.562,254.073L196.562,187.792L239.133,187.792L239.133,220.932L281.704,220.932L281.704,187.792L239.133,187.792L239.133,154.652L366.847,154.652L366.847,187.792L324.276,187.792L324.276,220.932L366.847,220.932L366.847,187.792L409.418,187.792L409.418,254.073L366.847,254.073L366.847,287.213L324.276,287.213L324.276,254.073L281.704,254.073L281.704,287.213L239.133,287.213ZM324.276,287.213L324.276,320.353L281.704,320.353L281.704,287.213L324.276,287.213ZM366.847,287.213L409.418,287.213L409.418,320.353L388.15,303.783L366.881,320.353L366.847,320.353L366.847,287.213Z"/></svg>'
         . '<span class="visually-hidden"> (' . esc(t('opens in a new tab')) . ')</span></a>';
}

/** Links to the imprint and privacy policy, as far as they are set (Settings → Legal notices). Empty string if none. */
function legal_links(): string
{
    $links = '';
    foreach (LEGAL_LINKS as $key => $label) {
        $href = setting($key);
        if ($href !== '' && valid_web_url($href)) {
            $links .= '<a href="' . esc($href) . '" target="_blank" rel="noopener noreferrer">' . esc(t($label))
                    . '<span class="visually-hidden"> (' . esc(t('opens in a new tab')) . ')</span></a>';
        }
    }

    return $links === '' ? '' : '<nav class="legal-links" aria-label="' . esc(t('Legal notices')) . '">' . $links . '</nav>';
}

/** The notice on every page of a test version (.env: socio.testMode). */
function test_banner(): string
{
    if (! test_mode()) {
        return '';
    }

    return '<div class="alert alert-warning" role="note"><strong>' . esc(t('Test version')) . '</strong> – '
        . esc(t('Look around as you like: nothing can be changed or deleted. No e-mails are sent – login codes appear here instead.')) . '</div>';
}

/** The flash messages waiting in the session. Errors interrupt screen readers (alert), the rest is announced politely. */
function render_flashes(): string
{
    $html = '';
    foreach (take_flashes() as [$type, $msg]) {
        $html .= '<div class="alert alert-' . esc($type) . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . esc($msg) . '</div>';
    }

    return $html;
}

// ---------------------------------------------------------------- forms

/** Open a form section: title + description on the left, a 12-column field grid on the right. */
function form_section_start(string $title, string $description = '', int $level = 2): string
{
    $h = 'h' . max(2, min(4, $level));

    return '<div class="form-section"><div class="form-section-head">'
        . ($title !== '' ? "<{$h}>" . esc($title) . "</{$h}>" : '')
        . ($description !== '' ? '<p>' . esc($description) . '</p>' : '')
        . '</div><div class="form-grid">';
}

function form_section_end(): string
{
    return "</div></div>\n";
}

/**
 * A form field with label, help text and error. Width via 'span' (1–12 columns, default 6) or 'wide' => true (12).
 * Errors and help texts are linked via aria-describedby, invalid fields get aria-invalid.
 */
function form_field(string $name, array $f, string $value, ?string $error = null): string
{
    return view_cell(FormFieldCell::class, ['name' => $name, 'field' => $f, 'value' => $value, 'error' => $error]);
}

/**
 * IBAN field: the stored value is never put into the page. It shows the masked IBAN; typing a new one replaces it,
 * leaving it empty keeps it. (Administrators can reveal the full IBAN in the member's detail view – logged.)
 */
function iban_field(array $f, ?array $member, ?string $error, string $entered = ''): string
{
    return view_cell(IbanFieldCell::class, ['field' => $f, 'masked' => $member ? member_iban_masked($member) : '', 'error' => $error, 'entered' => $entered]);
}

/**
 * ✕ in the corner of an upload preview (logo – see assets/js/upload.js): takes back a chosen file, or marks the stored
 * image for removal. $field: name of the hidden "remove" field ('1' = remove on save), only when an image is stored –
 * without one the button only appears once a file is chosen.
 */
function upload_remove_button(string $label, ?string $field): string
{
    return ($field !== null ? '<input type="hidden" name="' . esc($field) . '" value="0" data-upload-remove>' : '')
        . '<button type="button" class="upload-remove" data-upload-clear data-label-stored="' . esc($label) . '" data-label-file="'
        . esc(t('Remove the chosen image')) . '" aria-label="' . esc($label) . '" title="' . esc($label) . '"' . ($field === null ? ' hidden' : '') . '>'
        . icon('close') . '</button>';
}

/** Column heading that sorts a list by $column (and reverses on the second click), keeping the other parameters. */
function sort_link(string $page, string $column, string $label, string $sort, string $dir, array $params): string
{
    $newDir = $sort === $column && $dir === 'asc' ? 'desc' : 'asc';
    $arrow  = $sort === $column ? icon($dir === 'asc' ? 'chevron-up' : 'chevron-down', 'sort-icon') : ''; // aria-sort on the <th> says it

    return '<a href="' . esc(url($page, ['sort' => $column, 'dir' => $newDir] + $params)) . '">' . esc($label) . $arrow . '</a>';
}
