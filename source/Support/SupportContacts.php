<?php

declare(strict_types=1);

namespace Source\Support;

/** Canais de atendimento de quem fornece o painel, vindos de config/cms.php. Só os preenchidos viram cartão. */
final class SupportContacts
{
    /**
     * Endereço para pedir algo à Moves, com o assunto já escrito. Sem WhatsApp nem e-mail, abre a tela Atendimento.
     *
     * @param callable(string):string $read lê uma chave de config/cms.php
     */
    public static function ask(callable $read, string $message): string
    {
        $number = preg_replace('/\D/', '', $read('support_whatsapp'));
        if ($number !== '') {
            return 'https://wa.me/' . (strlen($number) > 11 ? $number : "55{$number}") . '?text=' . rawurlencode($message);
        }
        $email = $read('support_email');
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? "mailto:{$email}?subject=" . rawurlencode($message) : url('/painel/atendimento');
    }

    /**
     * @param callable(string):string $read lê uma chave de config/cms.php
     * @return array<string,list<array{icon:string,title:string,text:string,href:string}>>
     */
    public static function cards(callable $read): array
    {
        $digits = static fn(string $key): string => preg_replace('/\D/', '', $read($key));
        $https = static fn(string $key): string => str_starts_with($read($key), 'https://') ? $read($key) : '';
        $email = static fn(string $key): string => filter_var($read($key), FILTER_VALIDATE_EMAIL) ? 'mailto:' . $read($key) : '';
        $country = static fn(string $number): string => strlen($number) > 11 ? $number : "55{$number}";
        $phone = $digits('support_phone');
        $whatsapp = $digits('support_whatsapp');
        $hours = $read('support_hours');

        $groups = [
            'Suporte' => [
                ['icon' => 'book-outline', 'title' => 'Base de conhecimento', 'text' => 'Guias e vídeos do painel', 'href' => $https('support_guides')],
                ['icon' => 'logo-whatsapp', 'title' => 'WhatsApp', 'text' => $hours ?: 'Converse com o atendimento', 'href' => $whatsapp ? 'https://wa.me/' . $country($whatsapp) : ''],
                ['icon' => 'call-outline', 'title' => $read('support_phone'), 'text' => $hours ?: 'Atendimento por telefone', 'href' => $phone ? 'tel:+' . $country($phone) : ''],
                ['icon' => 'mail-outline', 'title' => 'E-mail', 'text' => $read('support_email'), 'href' => $email('support_email')],
            ],
            'Sua opinião' => [
                ['icon' => 'bulb-outline', 'title' => 'Enviar uma sugestão', 'text' => 'Conte o que falta ou o que pode melhorar', 'href' => $email('support_feedback')],
            ],
        ];
        $groups = array_map(static fn(array $cards): array => array_values(array_filter($cards, static fn(array $card): bool => $card['href'] !== '')), $groups);
        return array_filter($groups);
    }
}
