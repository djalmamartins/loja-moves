<?php

declare(strict_types=1);

namespace LojaTests\Platform;

/** Um servidor de e-mail de mentira que guarda cada mensagem num arquivo. */
trait FakeMail
{
    private static string $mail;
    /** @var resource */
    private static $smtp;

    public static function setUpBeforeClass(): void
    {
        self::$mail = sys_get_temp_dir() . '/moveshop-mail-' . bin2hex(random_bytes(4));
        mkdir(self::$mail);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        self::$smtp = proc_open([PHP_BINARY, __DIR__ . '/smtp.php', $port, self::$mail], [], $pipes);
        foreach (['HOST' => '127.0.0.1', 'PORT' => $port, 'SECURE' => 'none', 'FROM' => 'moveshop@example.com'] as $key => $value) {
            putenv("PLATFORM_MAIL_{$key}={$value}");
        }
        try {
            parent::setUpBeforeClass();
        } catch (\Throwable $exception) {
            proc_terminate(self::$smtp);
            throw $exception;
        }
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        proc_terminate(self::$smtp);
        array_map('unlink', glob(self::$mail . '/*') ?: []);
        rmdir(self::$mail);
        foreach (['HOST', 'PORT', 'SECURE', 'FROM'] as $key) {
            putenv("PLATFORM_MAIL_{$key}");
        }
    }
}
