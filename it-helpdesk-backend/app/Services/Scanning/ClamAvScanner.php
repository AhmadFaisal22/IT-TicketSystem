<?php

namespace App\Services\Scanning;

/**
 * Sends a file to a ClamAV daemon (clamd) over TCP with its INSTREAM command,
 * so clamd does not need access to the application's disk.
 *
 * Protocol: "zINSTREAM\0", then the file as chunks of
 * <4-byte big-endian length><bytes>, then a zero-length chunk. clamd answers
 * "stream: OK", "stream: <signature> FOUND", or a line ending in "ERROR".
 */
class ClamAvScanner implements Scanner
{
    private const CHUNK_BYTES = 8192;

    public function __construct(
        private string $host,
        private int $port = 3310,
        private int $timeoutSeconds = 30,
    ) {}

    public function scan(string $path): ?string
    {
        $file = @fopen($path, 'rb');
        if (!$file) {
            throw new ScannerUnavailable("Cannot read the file to scan: {$path}");
        }

        $socket = @stream_socket_client("tcp://{$this->host}:{$this->port}", $errno, $error, $this->timeoutSeconds);
        if (!$socket) {
            fclose($file);
            throw new ScannerUnavailable("Cannot reach clamd at {$this->host}:{$this->port}: {$error}");
        }
        stream_set_timeout($socket, $this->timeoutSeconds);

        try {
            $this->send($socket, "zINSTREAM\0");

            while (!feof($file)) {
                $chunk = fread($file, self::CHUNK_BYTES);
                if ($chunk === false) {
                    throw new ScannerUnavailable("Reading {$path} failed part-way through.");
                }
                if ($chunk !== '') {
                    $this->send($socket, pack('N', strlen($chunk)) . $chunk);
                }
            }
            $this->send($socket, pack('N', 0));

            $reply = stream_get_line($socket, 4096, "\0");
        } finally {
            fclose($file);
            fclose($socket);
        }

        $reply = trim((string) $reply);

        if ($reply === 'stream: OK') {
            return null;
        }
        if (preg_match('/^stream: (.+) FOUND$/', $reply, $match)) {
            return $match[1];
        }

        throw new ScannerUnavailable('clamd did not give a verdict' . ($reply === '' ? ' (no reply).' : ": {$reply}"));
    }

    /** @param resource $socket */
    private function send($socket, string $data): void
    {
        while ($data !== '') {
            $written = @fwrite($socket, $data);
            if ($written === false || $written === 0) {
                throw new ScannerUnavailable('The connection to clamd was lost while sending the file.');
            }
            $data = substr($data, $written);
        }
    }
}
