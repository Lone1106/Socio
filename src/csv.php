<?php
declare(strict_types=1);
defined('APP_ROOT') || exit; // only via index.php – never called directly

/**
 * CSV export and import of members.
 *
 * Format (same for export and import): UTF-8 with BOM, semicolon-separated, first row = column names.
 * The import also accepts commas/tabs, Windows-1252 encoding, German or English column names and
 * common variants (e.g. "Vorname", "PLZ", "Mail").
 */

const IMPORT_MAX_BYTES = 2 * 1024 * 1024;
const IMPORT_MAX_ROWS  = 5000;
const IMPORT_TTL       = 1800; // a prepared import expires after 30 minutes

/** Additional column names recognised by the import (normalised: lower case, letters/digits only). */
const IMPORT_COLUMN_ALIASES = [
    'member_no'           => ['nr', 'mitgliedsnr', 'mitgliedsnummer', 'membernumber', 'memberno', 'number'],
    'status'              => ['status', 'mitgliedsstatus'],
    'first_name'          => ['vorname', 'firstname', 'givenname'],
    'last_name'           => ['nachname', 'lastname', 'surname', 'familyname', 'familienname'],
    'email'               => ['email', 'mail', 'emailadresse', 'emailaddress'],
    'phone'               => ['telefon', 'tel', 'phone', 'mobile', 'mobil', 'handy', 'telefonnummer'],
    'joined_at'           => ['eintritt', 'eintrittsdatum', 'mitgliedseit', 'joined', 'joindate', 'since'],
    'privacy_accepted_at' => ['datenschutz', 'dsgvo', 'privacy', 'datenschutzerklaerung', 'privacypolicy', 'privacyaccepted'],
    'street'              => ['strasse', 'street', 'adresse', 'address', 'strasseundhausnummer'],
    'zip'                 => ['plz', 'postleitzahl', 'zip', 'zipcode', 'postcode', 'postalcode'],
    'city'                => ['ort', 'stadt', 'wohnort', 'city', 'town'],
    'notes'               => ['notiz', 'notizen', 'bemerkung', 'bemerkungen', 'kommentar', 'notes', 'comment', 'comments'],
];

/** Additional status values recognised by the import. */
const IMPORT_STATUS_ALIASES = [
    'active'   => ['aktiv', 'active'],
    'passive'  => ['passiv', 'passive', 'inaktiv', 'inactive'],
    'honorary' => ['ehrenmitglied', 'ehren', 'honorary', 'honorarymember'],
    'former'   => ['ausgetreten', 'ehemalig', 'ehemaliges', 'former', 'left'],
];

/** Accepted date formats in the import (in addition to the export format). */
const IMPORT_DATE_FORMATS = ['Y-m-d', 'd.m.Y', 'j.n.Y', 'd.m.y', 'j.n.y', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'd M Y', 'j M Y'];

// ------------------------------------------------------------------------------------------- export

/** Protect a cell against spreadsheet formula injection (cells starting with = + - @ …). */
function csv_protect(string $value): string
{
    return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
}

/** Undo csv_protect() when importing a file that was exported before. */
function csv_unprotect(string $value): string
{
    return preg_match("/^'[=+\\-@\t\r]/", $value) ? substr($value, 1) : $value;
}

/** Write a CSV row in the export format. */
function csv_write_row($out, array $row): void
{
    fputcsv($out, array_map(fn($v) => csv_protect((string)$v), $row), ';', '"', '');
}

// ------------------------------------------------------------------------------------------- reading

/** Normalise a column name or value for matching: lower case, umlauts transliterated, only a–z/0–9. */
function csv_norm(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    return preg_replace('/[^a-z0-9]/', '', $s);
}

/**
 * Read a CSV file into [header, rows]. Detects encoding (UTF-8 / Windows-1252), BOM and delimiter.
 * Throws RuntimeException with a user-facing message on problems.
 */
function csv_read(string $path): array
{
    $content = (string)file_get_contents($path);
    if (str_starts_with($content, "\xEF\xBB\xBF")) {
        $content = substr($content, 3);
    }
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
    if (trim($content) === '') {
        throw new RuntimeException(t('The file is empty.'));
    }

    // Delimiter = the most frequent candidate in the first line
    $firstLine = strtok($content, "\r\n");
    $counts = [';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t")];
    arsort($counts);
    $delimiter = reset($counts) > 0 ? (string)array_key_first($counts) : ';';

    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $content);
    rewind($fh);

    $header = null;
    $rows = [];
    $line = 0;
    while (($cells = fgetcsv($fh, null, $delimiter, '"', '')) !== false) {
        $line++;
        if ($cells === [null]) {
            continue; // empty line
        }
        $cells = array_map(fn($c) => trim((string)$c), $cells);
        if ($header === null) {
            $header = $cells;
            continue;
        }
        if (implode('', $cells) === '') {
            continue;
        }
        if (count($rows) >= IMPORT_MAX_ROWS) {
            throw new RuntimeException(t('The file contains more than {max} rows.', ['max' => IMPORT_MAX_ROWS]));
        }
        $rows[$line] = $cells;
    }
    fclose($fh);

    if (!$header) {
        throw new RuntimeException(t('The file is empty.'));
    }
    return [$header, $rows];
}

// ------------------------------------------------------------------------------------------- mapping

/** All recognised names (normalised) per member field: key, labels in every language, aliases. */
function import_column_names(): array
{
    $dicts = [];
    foreach (array_keys(LANGUAGES) as $code) {
        if ($code !== 'en') {
            $dicts[] = require APP_ROOT . "/src/lang/$code.php";
        }
    }
    $names = [];
    foreach (member_field_definitions() as $key => $f) {
        if (!empty($f['sensitive'])) {
            continue; // IBAN is never imported – such columns are listed as "ignored"
        }
        $list = [$key, $f['label'], ...(IMPORT_COLUMN_ALIASES[$key] ?? [])];
        foreach ($dicts as $dict) {
            $list[] = $dict[$f['label']] ?? '';
        }
        $names[$key] = array_values(array_unique(array_filter(array_map('csv_norm', $list))));
    }
    return $names;
}

/** Map header columns to member fields. Returns [columnIndex => fieldKey, list of ignored column names]. */
function import_map_header(array $header): array
{
    $names = import_column_names();
    $map = [];
    $ignored = [];
    foreach ($header as $i => $title) {
        $norm = csv_norm($title);
        $key = null;
        foreach ($names as $field => $candidates) {
            if (in_array($norm, $candidates, true) && !in_array($field, $map, true)) {
                $key = $field;
                break;
            }
        }
        if ($key) {
            $map[$i] = $key;
        } elseif ($title !== '') {
            $ignored[] = $title;
        }
    }
    return [$map, $ignored];
}

/** Status value (key or label in any language) → status key, null if unknown. */
function import_status(string $value): ?string
{
    $norm = csv_norm($value);
    foreach (MEMBER_STATUSES as $key => $label) {
        $candidates = [$key, csv_norm($label), csv_norm(t($label)), ...(IMPORT_STATUS_ALIASES[$key] ?? [])];
        if (in_array($norm, $candidates, true)) {
            return $key;
        }
    }
    return null;
}

/** Date in any accepted format → Y-m-d. Returns the original value if it can't be parsed (validation reports it). */
function import_date(string $value): string
{
    foreach (IMPORT_DATE_FORMATS as $format) {
        $d = DateTime::createFromFormat('!' . $format, $value);
        $errors = DateTime::getLastErrors();
        if ($d && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $d->format('Y-m-d');
        }
    }
    return $value;
}

// ------------------------------------------------------------------------------------------- import

/**
 * Analyse the rows and build an import plan (nothing is written yet).
 * $mode: 'skip' = members whose number already exists are left untouched,
 *        'update' = they are updated with the values from the file (columns not in the file are kept).
 */
function import_prepare(array $header, array $rows, string $mode): array
{
    [$map, $ignored] = import_map_header($header);
    $plan = ['mode' => $mode, 'create' => [], 'update' => [], 'skipped' => 0, 'errors' => [],
             'columns' => array_values($map), 'ignored' => $ignored, 'total' => count($rows), 'created_at' => time()];

    $missing = array_diff(['first_name', 'last_name', 'email'], $map);
    if ($missing) {
        $labels = array_map(fn($k) => t(member_field_definitions()[$k]['label']), $missing);
        throw new RuntimeException(t('Required columns are missing: {columns}', ['columns' => implode(', ', $labels)]));
    }

    $existing = db()->query("SELECT * FROM members WHERE member_no IS NOT NULL")->fetchAll();
    $byNo = array_column($existing, null, 'member_no');
    $seenNos = [];

    foreach ($rows as $line => $cells) {
        $input = [];
        foreach ($map as $i => $key) {
            $value = csv_unprotect($cells[$i] ?? '');
            if ($value !== '' && member_field_definitions()[$key]['type'] === 'date') {
                $value = import_date($value);
            }
            if ($key === 'status') {
                if ($value === '') {
                    continue; // empty → existing members keep their status, new ones become "active"
                }
                $value = import_status($value) ?? $value;
            }
            $input[$key] = $value;
        }
        $fromFile = $input;

        $no = $input['member_no'] ?? '';
        if ($no !== '') {
            if (isset($seenNos[$no])) {
                $plan['errors'][] = [$line, [t('Member number {no} appears more than once in the file (line {line}).', ['no' => $no, 'line' => $seenNos[$no]])]];
                continue;
            }
            $seenNos[$no] = $line;
        }

        $current = $no !== '' ? ($byNo[$no] ?? null) : null;
        if ($current && ($current['deleted_at'] || $current['anonymised_at'])) {
            $plan['errors'][] = [$line, [$current['deleted_at']
                ? t('Member number {no} belongs to a member in the recycle bin.', ['no' => $no])
                : t('Member number {no} belongs to an anonymised member.', ['no' => $no])]];
            continue;
        }
        if ($current && $mode === 'skip') {
            $plan['skipped']++;
            continue;
        }
        if ($current) {
            $input += $current; // columns not in the file keep their current value
        }
        $input['status'] ??= 'active';
        [$data, $errors] = validate_member($input, $current ? (int)$current['id'] : null, false);
        if ($errors) {
            // In a file there is no field to point at, so name the column in each message
            $labels = array_map(fn($f) => $f['label'], member_fields());
            $messages = [];
            foreach ($errors as $key => $msg) {
                $messages[] = str_contains($msg, $labels[$key]) ? $msg : $labels[$key] . ': ' . $msg;
            }
            $plan['errors'][] = [$line, $messages];
        } elseif ($current) {
            // 'data' is for the preview; on import, 'file' is applied to the member's data as it is then
            $plan['update'][] = ['id' => (int)$current['id'], 'data' => $data, 'file' => $fromFile];
        } else {
            $plan['create'][] = $data;
        }
    }
    return $plan;
}

/** Write a prepared plan to the database in one transaction. Returns [created, updated, skipped]. */
function import_apply(array $plan): array
{
    $db = db();
    $created = $updated = 0;
    $skipped = $plan['skipped'];
    $db->exec('BEGIN IMMEDIATE');
    try {
        foreach ($plan['update'] as $u) {
            // Re-read the member: since the preview it may have been edited, deleted or anonymised.
            // Anonymised and deleted members are left alone; otherwise only the columns from the file are applied.
            $current = find_member($u['id']);
            if (!$current || $current['anonymised_at']) {
                $skipped++;
                continue;
            }
            [$data, $errors] = validate_member(($u['file'] ?? []) + $current, $u['id'], false);
            if ($errors) {
                $skipped++;
                continue;
            }
            save_member($data, $u['id']);
            $updated++;
        }
        foreach ($plan['create'] as $data) {
            if ($data['member_no'] === '') {
                $data['member_no'] = next_member_no();
            }
            try {
                save_member($data);
                $created++;
            } catch (PDOException $ex) {
                // Member number taken in the meantime (unique index) → leave that row out
                if (!str_contains($ex->getMessage(), 'UNIQUE')) {
                    throw $ex;
                }
                $skipped++;
            }
        }
        audit('members.imported', null, null, $plan['filename'] ?? null, ['created' => $created, 'updated' => $updated, 'skipped' => $skipped]);
        $db->exec('COMMIT');
    } catch (Throwable $ex) {
        $db->exec('ROLLBACK');
        throw $ex;
    }
    return [$created, $updated, $skipped];
}
