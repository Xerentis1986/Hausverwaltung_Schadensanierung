<?php
/**
 * Personennamen mit vorgestelltem / nachgestelltem Titel (Dr., MBA, …)
 */
declare(strict_types=1);

/**
 * @param array<string,mixed> $row
 */
function person_format_display_name(array $row, bool $uppercase = false): string
{
    $prefix = trim((string) ($row['title_prefix'] ?? ''));
    $suffix = trim((string) ($row['title_suffix'] ?? ''));
    $first = trim((string) ($row['first_name'] ?? ''));
    $last = trim((string) ($row['last_name'] ?? ''));

    $nameParts = [];
    if ($prefix !== '') {
        $nameParts[] = $prefix;
    }
    if ($first !== '') {
        $nameParts[] = $first;
    }
    if ($last !== '') {
        $nameParts[] = $last;
    }

    $name = implode(' ', $nameParts);
    if ($suffix !== '') {
        $name = $name !== '' ? $name . ', ' . $suffix : $suffix;
    }

    if ($name === '') {
        return '';
    }

    return $uppercase ? mb_strtoupper($name, 'UTF-8') : $name;
}

/**
 * @param array<string,mixed> $row
 */
function person_format_salutation_line(array $row, bool $uppercase = false): string
{
    $salutation = trim((string) ($row['salutation'] ?? ''));
    $name = person_format_display_name($row, $uppercase);
    if ($salutation === '') {
        return $name;
    }
    if ($name === '') {
        return $uppercase ? mb_strtoupper($salutation, 'UTF-8') : $salutation;
    }
    $line = $salutation . ' ' . $name;
    return $uppercase ? mb_strtoupper($line, 'UTF-8') : $line;
}
