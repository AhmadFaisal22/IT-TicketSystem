<?php

namespace Tests\Feature;

use App\Services\Scanning\ClamAvScanner;
use App\Services\Scanning\ScannerUnavailable;
use Tests\TestCase;

/**
 * Talks the clamd INSTREAM protocol to a stand-in server
 * (tests/Support/fake-clamd.php) over a real TCP socket.
 */
class ClamAvScannerTest extends TestCase
{
    /** @var resource|null */
    private $server = null;

    private int $port = 0;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->server = proc_open(
            [PHP_BINARY, base_path('tests/Support/fake-clamd.php')],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->port = (int) trim((string) fgets($pipes[1]));
        $this->assertGreaterThan(0, $this->port, 'the stand-in clamd did not start');
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        array_map('unlink', $this->files);

        parent::tearDown();
    }

    private function fileContaining(string $content): string
    {
        $this->files[] = $path = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, $content);

        return $path;
    }

    private function scanner(?int $port = null): ClamAvScanner
    {
        return new ClamAvScanner('127.0.0.1', $port ?? $this->port, 5);
    }

    public function test_a_clean_file_passes(): void
    {
        $this->assertNull($this->scanner()->scan($this->fileContaining('harmless bytes')));
    }

    public function test_an_infected_file_is_reported_by_signature_name(): void
    {
        $this->assertSame('Fake.Test.Signature', $this->scanner()->scan($this->fileContaining('xx FAKE-VIRUS-MARKER xx')));
    }

    public function test_a_file_larger_than_one_chunk_is_sent_whole(): void
    {
        // The marker sits past the first 8 KiB chunk, so it is only seen if every chunk arrives.
        $path = $this->fileContaining(str_repeat('a', 50_000) . 'FAKE-VIRUS-MARKER' . str_repeat('b', 50_000));

        $this->assertSame('Fake.Test.Signature', $this->scanner()->scan($path));
    }

    public function test_an_error_reply_from_clamd_counts_as_unavailable(): void
    {
        $this->expectException(ScannerUnavailable::class);

        $this->scanner()->scan($this->fileContaining('TRIGGER-ERROR'));
    }

    public function test_no_clamd_listening_counts_as_unavailable(): void
    {
        // Ask the OS for a port, then close it again so nothing is listening there.
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $name = stream_socket_get_name($probe, false);
        $closedPort = (int) substr($name, strrpos($name, ':') + 1);
        fclose($probe);

        $this->expectException(ScannerUnavailable::class);

        $this->scanner($closedPort)->scan($this->fileContaining('harmless bytes'));
    }
}
