<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\MemberModel;
use DateTime;
use RuntimeException;

/**
 * CSV export and import of members.
 *
 * Format (same for export and import): UTF-8 with BOM, semicolon-separated, first row = column names.
 * The import also accepts commas/tabs, Windows-1252 encoding, German or English column names and
 * common variants (e.g. "Vorname", "PLZ", "Mail").
 */
final class Csv
{
    public const IMPORT_MAX_BYTES = 2 * 1024 * 1024;
    public const IMPORT_MAX_ROWS  = 5000;
    public const IMPORT_TTL       = 1800; // a prepared import expires after 30 minutes

    /** Additional column names recognised by the import (normalised: lower case, letters/digits only). */
    private const COLUMN_ALIASES = [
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
    private const STATUS_ALIASES = [
        'active'   => ['aktiv', 'active'],
        'passive'  => ['passiv', 'passive', 'inaktiv', 'inactive'],
        'honorary' => ['ehrenmitglied', 'ehren', 'honorary', 'honorarymember'],
        'former'   => ['ausgetreten', 'ehemalig', 'ehemaliges', 'former', 'left'],
    ];

    /** Accepted date formats in the import (in addition to the export format). */
    private const DATE_FORMATS = ['Y-m-d', 'd.m.Y', 'j.n.Y', 'd.m.y', 'j.n.y', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'd M Y', 'j M Y'];

    // ------------------------------------------------------------------------------------------- export

    /** Protect a cell against spreadsheet formula injection (cells starting with = + - @ …). */
    public static function protect(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    /** Undo protect() when importing a file that was exported before. */
    public static function unprotect(string $value): string
    {
        return preg_match("/^'[=+\\-@\t\r]/", $value) ? substr($value, 1) : $value;
    }

    /**
     * A complete CSV file in the export format (UTF-8 with BOM, so Excel recognises the encoding).
     *
     * @param iterable<list<scalar|null>> $rows
     */
    public static function build(array $header, iterable $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ([$header, ...$rows] as $row) {
            fputcsv($out, array_map(static fn ($v) => self::protect((string) $v), $row), ';', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    // ------------------------------------------------------------------------------------------- reading

    /** Normalise a column name or value for matching: lower case, umlauts transliterated, only a–z/0–9. */
    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return (string) preg_replace('/[^a-z0-9]/', '', $s);
    }

    /**
     * Read a CSV file into [header, rows]. Detects encoding (UTF-8 / Windows-1252), BOM and delimiter.
     * Throws RuntimeException with a user-facing message on problems.
     */
    public static function read(string $path): array
    {
        $content = (string) file_get_contents($path);
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        if (trim($content) === '') {
            throw new RuntimeException(t('The file is empty.'));
        }

        // Delimiter = the most frequent candidate in the first line
        $firstLine = (string) strtok($content, "\r\n");
        $counts    = [';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);
        $delimiter = reset($counts) > 0 ? (string) array_key_first($counts) : ';';

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $content);
        rewind($fh);

        $header = null;
        $rows   = [];
        $line   = 0;
        while (($cells = fgetcsv($fh, null, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells === [null]) {
                continue; // empty line
            }
            $cells = array_map(static fn ($c) => trim((string) $c), $cells);
            if ($header === null) {
                $header = $cells;

                continue;
            }
            if (implode('', $cells) === '') {
                continue;
            }
            if (count($rows) >= self::IMPORT_MAX_ROWS) {
                throw new RuntimeException(t('The file contains more than {max} rows.', ['max' => self::IMPORT_MAX_ROWS]));
            }
            $rows[$line] = $cells;
        }
        fclose($fh);

        if (! $header) {
            throw new RuntimeException(t('The file is empty.'));
        }

        return [$header, $rows];
    }

    // ------------------------------------------------------------------------------------------- mapping

    /** All recognised names (normalised) per member field: key, labels in every language, aliases. */
    private static function columnNames(): array
    {
        $dicts = [];
        foreach (array_keys(LANGUAGES) as $code) {
            if ($code !== 'en' && is_file(APPPATH . "Language/{$code}/App.php")) {
                $dicts[] = require APPPATH . "Language/{$code}/App.php";
            }
        }
        $names = [];
        foreach (MemberModel::FIELDS as $key => $f) {
            if (! empty($f['sensitive'])) {
                continue; // IBAN is never imported – such columns are listed as "ignored"
            }
            $list = [$key, $f['label'], ...(self::COLUMN_ALIASES[$key] ?? [])];
            foreach ($dicts as $dict) {
                $list[] = $dict[$f['label']] ?? '';
            }
            $names[$key] = array_values(array_unique(array_filter(array_map([self::class, 'norm'], $list))));
        }

        return $names;
    }

    /** Map header columns to member fields. Returns [columnIndex => fieldKey, list of ignored column names]. */
    public static function mapHeader(array $header): array
    {
        $names   = self::columnNames();
        $map     = [];
        $ignored = [];
        foreach ($header as $i => $title) {
            $norm = self::norm($title);
            $key  = null;
            foreach ($names as $field => $candidates) {
                if (in_array($norm, $candidates, true) && ! in_array($field, $map, true)) {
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
    private static function status(string $value): ?string
    {
        $norm = self::norm($value);
        foreach (MemberModel::STATUSES as $key => $label) {
            $candidates = [$key, self::norm($label), self::norm(t($label)), ...(self::STATUS_ALIASES[$key] ?? [])];
            if (in_array($norm, $candidates, true)) {
                return $key;
            }
        }

        return null;
    }

    /** Date in any accepted format → Y-m-d. Returns the original value if it can't be parsed (validation reports it). */
    private static function date(string $value): string
    {
        foreach (self::DATE_FORMATS as $format) {
            $d      = DateTime::createFromFormat('!' . $format, $value);
            $errors = DateTime::getLastErrors();
            if ($d && (! $errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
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
    public static function prepareImport(array $header, array $rows, string $mode): array
    {
        [$map, $ignored] = self::mapHeader($header);
        $plan            = ['mode' => $mode, 'create' => [], 'update' => [], 'skipped' => 0, 'errors' => [],
            'columns' => array_values($map), 'ignored' => $ignored, 'total' => count($rows), 'created_at' => time()];

        $missing = array_diff(['first_name', 'last_name', 'email'], $map);
        if ($missing) {
            $labels = array_map(static fn ($k) => t(MemberModel::FIELDS[$k]['label']), $missing);

            throw new RuntimeException(t('Required columns are missing: {columns}', ['columns' => implode(', ', $labels)]));
        }

        $members = model(MemberModel::class);
        $byNo    = array_column($members->withMemberNo(), null, 'member_no');
        $seenNos = [];
        $labels  = array_map(static fn ($f) => $f['label'], MemberModel::fields());

        foreach ($rows as $line => $cells) {
            $input = [];
            foreach ($map as $i => $key) {
                $value = self::unprotect($cells[$i] ?? '');
                if ($value !== '' && MemberModel::FIELDS[$key]['type'] === 'date') {
                    $value = self::date($value);
                }
                if ($key === 'status') {
                    if ($value === '') {
                        continue; // empty → existing members keep their status, new ones become "active"
                    }
                    $value = self::status($value) ?? $value;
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
            [$data, $errors] = $members->validateMember($input, $current ? (int) $current['id'] : null, false);
            if ($errors) {
                // In a file there is no field to point at, so name the column in each message
                $messages = [];
                foreach ($errors as $key => $msg) {
                    $messages[] = str_contains($msg, $labels[$key]) ? $msg : $labels[$key] . ': ' . $msg;
                }
                $plan['errors'][] = [$line, $messages];
            } elseif ($current) {
                // 'data' is for the preview; on import, 'file' is applied to the member's data as it is then
                $plan['update'][] = ['id' => (int) $current['id'], 'data' => $data, 'file' => $fromFile];
            } else {
                $plan['create'][] = $data;
            }
        }

        return $plan;
    }

    /**
     * Write a prepared plan to the database in one transaction (it holds the write lock, so the checks below can't be
     * overtaken by another request).
     *
     * @return array{int, int, int} [created, updated, skipped]
     */
    public static function applyImport(array $plan): array
    {
        $members = model(MemberModel::class);

        return transaction(static function () use ($plan, $members): array {
            $created = $updated = 0;
            $skipped = $plan['skipped'];
            foreach ($plan['update'] as $u) {
                // Re-read the member: since the preview it may have been edited, deleted or anonymised.
                // Anonymised and deleted members are left alone; otherwise only the columns from the file are applied.
                $current = $members->findMember($u['id']);
                if (! $current || $current['anonymised_at']) {
                    $skipped++;

                    continue;
                }
                [$data, $errors] = $members->validateMember(($u['file'] ?? []) + $current, $u['id'], false);
                if ($errors) {
                    $skipped++;

                    continue;
                }
                $members->saveMember($data, $u['id']);
                $updated++;
            }
            foreach ($plan['create'] as $data) {
                if ($data['member_no'] === '') {
                    $data['member_no'] = $members->nextMemberNo();
                } elseif ($members->memberNoTaken($data['member_no'])) {
                    $skipped++; // taken since the preview → leave that row out

                    continue;
                }
                $members->saveMember($data) > 0 ? $created++ : $skipped++;
            }
            audit('members.imported', null, null, $plan['filename'] ?? null, ['created' => $created, 'updated' => $updated, 'skipped' => $skipped]);

            return [$created, $updated, $skipped];
        });
    }
}
