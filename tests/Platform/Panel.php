<?php

declare(strict_types=1);

namespace LojaTests\Platform;

use Source\Support\Totp;

/** Uma pessoa da equipe usando o painel da Moves. */
trait Panel
{
    private const EMAIL = 'equipe@example.com';

    private static string $password;
    private static string $jar = '';
    private static string $csrf = '';
    private static string $key;

    /** Convida, entra com senha e celular e deixa a sessão aberta. */
    private static function enter(): void
    {
        self::invite();
        self::visit('/entrar');
        self::send('/entrar', ['email' => self::EMAIL, 'password' => self::$password]);
        preg_match('~<code>([A-Z2-7 ]+)</code>~', self::visit('/codigo')[2], $key);
        self::$key = str_replace(' ', '', $key[1]);
        self::send('/codigo', ['code' => Totp::code(self::$key, intdiv(time(), 30))]);
        self::assertSame(200, self::visit('/')[0]);
    }

    private static function host(): string
    {
        return self::$env['PLATFORM_HOST'];
    }

    private static function invite(): void
    {
        $result = self::platform('equipe', '--email=' . self::EMAIL, '--nome=Equipe');
        self::ok($result);
        self::assertSame(1, preg_match('/: ([0-9a-f]{16})/', $result[1], $match));
        self::$password = $match[1];
    }

    private static function visit(string $path): array
    {
        return self::keep(self::http(self::host(), $path, self::$jar !== '' ? ['Cookie: ' . self::$jar] : []));
    }

    private static function send(string $path, array $form): array
    {
        return self::keep(self::http(self::host(), $path, ['Cookie: ' . self::$jar], $form + ['csrf' => self::$csrf]));
    }

    private static function keep(array $answer): array
    {
        self::$jar = self::cookie($answer[1]) ?: self::$jar;
        // Entrar troca a sessão e o código do formulário junto: o próximo vem da página seguinte.
        if (preg_match('/name="csrf" value="([0-9a-f]+)"/', $answer[2], $match)) {
            self::$csrf = $match[1];
        } elseif ($answer[0] === 303 && self::cookie($answer[1]) !== '') {
            self::visit('/codigo');
            self::visit('/');
        }
        return $answer;
    }
}
