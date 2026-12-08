<?php

namespace App\Services;

use RuntimeException;

class FileSafetyScanner
{
    public const CLEAN = 'CLEAN';
    public const INFECTED = 'INFECTED';

    public function scan(string $path): string
    {
        $driver = (string) config('files.scan.driver', 'clamav');
        if ($driver === 'disabled') {
            if (! app()->environment(['local', 'testing'])) {
                throw new RuntimeException('File scanning cannot be disabled outside local/testing environments.');
            }

            return self::CLEAN;
        }

        if ($driver !== 'clamav') {
            throw new RuntimeException('Configured file scanning driver is unsupported.');
        }

        $host = (string) config('files.scan.host');
        $port = (int) config('files.scan.port', 3310);
        $timeout = max(1, (int) config('files.scan.timeout', 10));
        $socket = @stream_socket_client('tcp://'.$host.':'.$port, $errorCode, $errorMessage, $timeout);
        if (! is_resource($socket)) {
            throw new RuntimeException('Malware scanning service is unavailable.');
        }

        stream_set_timeout($socket, $timeout);
        $handle = @fopen($path, 'rb');
        if (! is_resource($handle)) {
            fclose($socket);
            throw new RuntimeException('Uploaded file could not be read for scanning.');
        }

        try {
            $this->writeAll($socket, "zINSTREAM\0");
            while (! feof($handle)) {
                $chunk = fread($handle, 8192);
                if ($chunk === false) {
                    throw new RuntimeException('Uploaded file scan stream failed.');
                }
                if ($chunk !== '') {
                    $this->writeAll($socket, pack('N', strlen($chunk)).$chunk);
                }
            }
            $this->writeAll($socket, pack('N', 0));
            $response = '';
            while (strlen($response) < 4096) {
                $byte = fread($socket, 1);
                if ($byte === false || $byte === '') {
                    break;
                }
                $response .= $byte;
                if ($byte === "\\0" || $byte === "\\n") {
                    break;
                }
            }
            $meta = stream_get_meta_data($socket);
            if (($meta['timed_out'] ?? false) || $response === '') {
                throw new RuntimeException('Malware scanning service did not return a valid result.');
            }
        } finally {
            fclose($handle);
            fclose($socket);
        }

        if (str_contains($response, 'FOUND')) {
            return self::INFECTED;
        }
        if (str_contains($response, 'OK')) {
            return self::CLEAN;
        }

        throw new RuntimeException('Malware scanning service returned an unrecognized result.');
    }

    private function writeAll($stream, string $data): void
    {
        $offset = 0;
        $length = strlen($data);
        while ($offset < $length) {
            $written = fwrite($stream, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Malware scanning service connection failed.');
            }
            $offset += $written;
        }
    }
}
