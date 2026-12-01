<?php

namespace App\Research;

use Symfony\Component\HttpFoundation\StreamedResponse;

final class ResearchCsv
{
    public static function download(string $filename, array $columns, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows) {
            $stream = fopen('php://output', 'wb');
            try {
                fputcsv($stream, $columns, escape: '');
                foreach ($rows as $row) {
                    fputcsv($stream, array_map(self::cell(...), $row), escape: '');
                }
            } finally {
                fclose($stream);
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    private static function cell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^(?:[\r\n\t]|\s*[=+@-])/u', $value) ? "'".$value : $value;
    }
}
