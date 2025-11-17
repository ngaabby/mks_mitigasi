<?php
declare(strict_types=1);

if (defined('SECURE_BOOTSTRAP_LOADED')) {
    return;
}

define('SECURE_BOOTSTRAP_LOADED', true);

const DATA_SOURCE_FILE = __DIR__ . DIRECTORY_SEPARATOR . 'data_sekolah.json';
const PDF_STORAGE_DIR = __DIR__ . DIRECTORY_SEPARATOR . 'pdf_files';
const APP_SECRET_KEY = 'ganti-ini-dengan-secret-baru';

/**
 * @return array<int, array{
 *     display_name: string,
 *     pdf_file: string,
 *     pendamping_list: array<int, array{name: string, code: string}>
 * }>
 */
function load_school_directory(): array
{
    if (!is_readable(DATA_SOURCE_FILE)) {
        throw new RuntimeException('Data sekolah tidak dapat dibaca.');
    }

    $jsonContent = file_get_contents(DATA_SOURCE_FILE);
    if ($jsonContent === false) {
        throw new RuntimeException('Gagal membaca data sekolah.');
    }

    $decoded = json_decode($jsonContent, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Format data sekolah tidak valid.');
    }

    $grouped = [];
    foreach ($decoded as $row) {
        $schoolName = (string)($row['sekolah'] ?? '');
        if ($schoolName === '') {
            continue;
        }

        $key = mb_strtolower(trim($schoolName), 'UTF-8');
        if (!isset($grouped[$key])) {
            $grouped[$key] = [
                'display_name' => $schoolName,
                'pdf_file' => (string)($row['pdf_file'] ?? ''),
                'pendamping_list' => [],
            ];
        }

        $pendamping = $row['pendamping'] ?? [];
        $codes = $row['verification_codes'] ?? [];

        if (!is_array($pendamping) || !is_array($codes)) {
            continue;
        }

        foreach ($pendamping as $idx => $name) {
            if (!isset($codes[$idx])) {
                continue;
            }
            $cleanName = trim((string)$name);
            $code = (string)$codes[$idx];
            if ($cleanName === '' || $code === '') {
                continue;
            }

            $grouped[$key]['pendamping_list'][] = [
                'name' => $cleanName,
                'code' => $code,
            ];
        }
    }

    ksort($grouped, SORT_FLAG_CASE | SORT_STRING);
    return array_values($grouped);
}

function ensure_pdf_directory(): string
{
    $realPdfDir = realpath(PDF_STORAGE_DIR);
    if ($realPdfDir === false || !is_dir($realPdfDir)) {
        throw new RuntimeException('Direktori penyimpanan PDF tidak ditemukan.');
    }
    return $realPdfDir;
}

