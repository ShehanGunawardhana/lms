<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\FileAsset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecureMediaStreamService
{
    private const CHUNK_BYTES = 65536;

    /**
     * Serve a private FileAsset as either an inline byte-range stream (supporting video/audio seeking)
     * or an explicit file download (§10).
     */
    public function streamAsset(
        FileAsset $fileAsset,
        Request $request,
        bool $asDownload = false,
    ): StreamedResponse|Response {
        if ($fileAsset->isInfected()) {
            abort(403, __('This file has been quarantined due to a security violation.'));
        }

        $disk = Storage::disk($fileAsset->disk);
        if (! $disk->exists($fileAsset->path)) {
            abort(404, __('The requested file could not be found in storage.'));
        }

        $fileSize = (int) $disk->size($fileAsset->path);
        $dispositionType = $asDownload ? 'attachment' : 'inline';
        $safeFilename = $this->sanitizeFilename($fileAsset->original_name);

        $baseHeaders = [
            'Content-Type' => $fileAsset->mime_verified ?: 'application/octet-stream',
            'Content-Disposition' => $dispositionType.'; filename="'.$safeFilename.'"',
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ];

        $rangeHeader = $request->headers->get('Range');
        if (! $asDownload && is_string($rangeHeader) && trim($rangeHeader) !== '') {
            $parsedRange = $this->parseByteRange($rangeHeader, $fileSize);
            if ($parsedRange === null) {
                return response('', 416, array_merge($baseHeaders, [
                    'Content-Range' => 'bytes */'.$fileSize,
                ]));
            }

            [$start, $end] = $parsedRange;
            $length = ($end - $start) + 1;

            return response()->stream(function () use ($disk, $fileAsset, $start, $length): void {
                $stream = $disk->readStream($fileAsset->path);
                if (! is_resource($stream)) {
                    return;
                }

                try {
                    $this->seekStream($stream, $start);
                    $remaining = $length;

                    while ($remaining > 0 && ! feof($stream)) {
                        $readSize = min(self::CHUNK_BYTES, $remaining);
                        $buffer = fread($stream, $readSize);
                        if ($buffer === false || $buffer === '') {
                            break;
                        }
                        echo $buffer;
                        $remaining -= strlen($buffer);
                        if (ob_get_level() > 0) {
                            @ob_flush();
                        }
                        flush();
                    }
                } finally {
                    fclose($stream);
                }
            }, 206, array_merge($baseHeaders, [
                'Content-Length' => (string) $length,
                'Content-Range' => "bytes {$start}-{$end}/{$fileSize}",
            ]));
        }

        return response()->stream(function () use ($disk, $fileAsset): void {
            $stream = $disk->readStream($fileAsset->path);
            if (! is_resource($stream)) {
                return;
            }

            try {
                while (! feof($stream)) {
                    $buffer = fread($stream, self::CHUNK_BYTES);
                    if ($buffer === false || $buffer === '') {
                        break;
                    }
                    echo $buffer;
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }
                    flush();
                }
            } finally {
                fclose($stream);
            }
        }, 200, array_merge($baseHeaders, [
            'Content-Length' => (string) $fileSize,
        ]));
    }

    /**
     * Parse single HTTP Byte Range header ("bytes=start-end", "bytes=start-", or "bytes=-suffix").
     * Returns null when the range is syntactically invalid or unsatisfiable against $fileSize.
     *
     * @return array{0: int, 1: int}|null
     */
    private function parseByteRange(string $rangeHeader, int $fileSize): ?array
    {
        if ($fileSize <= 0) {
            return null;
        }

        if (preg_match('/^bytes=(\d*)-(\d*)$/i', trim($rangeHeader), $matches) !== 1) {
            return null;
        }

        $rawStart = $matches[1];
        $rawEnd = $matches[2];

        if ($rawStart === '' && $rawEnd === '') {
            return null;
        }

        if ($rawStart === '') {
            // Suffix byte range: last N bytes ("bytes=-500")
            $suffixLength = (int) $rawEnd;
            if ($suffixLength <= 0) {
                return null;
            }
            $start = max(0, $fileSize - $suffixLength);
            $end = $fileSize - 1;

            return [$start, $end];
        }

        $start = (int) $rawStart;
        if ($start >= $fileSize) {
            return null;
        }

        $end = $rawEnd !== '' ? min((int) $rawEnd, $fileSize - 1) : ($fileSize - 1);
        if ($end < $start) {
            return null;
        }

        return [$start, $end];
    }

    /**
     * @param  resource  $stream
     */
    private function seekStream($stream, int $offset): void
    {
        if ($offset <= 0) {
            return;
        }

        $meta = stream_get_meta_data($stream);
        if ($meta['seekable'] && fseek($stream, $offset) === 0) {
            return;
        }

        $remaining = $offset;
        while ($remaining > 0 && ! feof($stream)) {
            $chunk = fread($stream, min(self::CHUNK_BYTES, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $remaining -= strlen($chunk);
        }
    }

    private function sanitizeFilename(string $filename): string
    {
        $clean = str_replace(['"', "\r", "\n", '\\', '/'], '_', trim($filename));

        return $clean !== '' ? $clean : 'material';
    }
}
