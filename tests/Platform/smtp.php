<?php

/** Servidor de e-mail de mentira para os testes: php smtp.php porta pasta. Guarda cada mensagem num arquivo. */
$server = stream_socket_server("tcp://127.0.0.1:{$argv[1]}") ?: exit(1);
for ($number = 1; $client = @stream_socket_accept($server, -1);) {
    fwrite($client, "220 teste\r\n");
    while (($line = fgets($client)) !== false) {
        if (stripos($line, 'DATA') === 0) {
            fwrite($client, "354 pode mandar\r\n");
            $message = '';
            while (($line = fgets($client)) !== false && $line !== ".\r\n") {
                $message .= $line;
            }
            file_put_contents(sprintf('%s/%03d.eml', $argv[2], $number++), $message);
        }
        if (stripos($line, 'QUIT') === 0) {
            fwrite($client, "221 tchau\r\n");
            break;
        }
        fwrite($client, "250 ok\r\n");
    }
    fclose($client);
}
