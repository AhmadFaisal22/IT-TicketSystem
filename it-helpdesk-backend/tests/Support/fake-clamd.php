<?php

/**
 * A stand-in for clamd, used by ClamAvScannerTest. It speaks only the
 * INSTREAM command: prints the port it listens on, then answers each
 * connection the way clamd would. A stream containing FAKE-VIRUS-MARKER is
 * "infected"; one containing TRIGGER-ERROR gets clamd's error reply.
 */
$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if (!$server) {
    fwrite(STDERR, $error);
    exit(1);
}

$address = stream_socket_get_name($server, false);
fwrite(STDOUT, substr($address, strrpos($address, ':') + 1) . PHP_EOL);
fflush(STDOUT);

function readExactly($connection, int $length): string
{
    $data = '';
    while (strlen($data) < $length && !feof($connection)) {
        $piece = fread($connection, $length - strlen($data));
        if ($piece === false) {
            break;
        }
        $data .= $piece;
    }

    return $data;
}

// Exits by itself once no one has connected for 20 seconds.
while ($connection = @stream_socket_accept($server, 20)) {
    stream_set_timeout($connection, 5);

    if (readExactly($connection, 10) !== "zINSTREAM\0") {
        fwrite($connection, "UNKNOWN COMMAND\0");
        fclose($connection);
        continue;
    }

    $body = '';
    while (true) {
        $header = readExactly($connection, 4);
        if (strlen($header) < 4) {
            break;
        }
        $size = unpack('N', $header)[1];
        if ($size === 0) {
            break;
        }
        $body .= readExactly($connection, $size);
    }

    if (str_contains($body, 'TRIGGER-ERROR')) {
        fwrite($connection, "INSTREAM size limit exceeded. ERROR\0");
    } elseif (str_contains($body, 'FAKE-VIRUS-MARKER')) {
        fwrite($connection, "stream: Fake.Test.Signature FOUND\0");
    } else {
        fwrite($connection, "stream: OK\0");
    }

    fclose($connection);
}
