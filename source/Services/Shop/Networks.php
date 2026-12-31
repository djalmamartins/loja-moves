<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Models\Settings\Settings;

/**
 * Perfis da loja nas redes sociais. É o único lugar que lê e grava: rodapé, topo, Instagram e buscadores usam daqui.
 *
 * O WhatsApp e as redes antigas continuam na tabela settings; TikTok e Pinterest ficam em shop_settings.
 */
final class Networks
{
    /** Campo, nome e onde achar. */
    public const FIELDS = [
        'instagram' => ['Instagram', '@sualoja', 'O arroba do perfil. Aparece no rodapé e na seção do Instagram.'],
        'facebook' => ['Facebook', 'facebook.com/sualoja', 'Abra a página da loja e copie o endereço do navegador.'],
        'tiktok' => ['TikTok', '@sualoja', 'O arroba do perfil.'],
        'youtube' => ['YouTube', '@sualoja', 'O arroba do canal ou o endereço dele.'],
        'pinterest' => ['Pinterest', 'pinterest.com/sualoja', 'O nome de usuário ou o endereço do perfil.'],
        'linkedin' => ['LinkedIn', 'linkedin.com/company/sualoja', 'Abra a página da empresa e copie o endereço.'],
        'whatsapp' => ['WhatsApp', '(31) 99999-9999', 'Com DDD. Liga os botões de conversa da loja.'],
        'x' => ['X (Twitter)', '@sualoja', 'Usado quando um endereço da loja é compartilhado no X.'],
    ];

    private const COLUMNS = ['instagram' => 'social_instagram_page', 'facebook' => 'social_fb_page', 'youtube' => 'social_youtube_page', 'linkedin' => 'social_linkedin_page', 'whatsapp' => 'site_whatsapp', 'x' => 'social_tw_publisher'];

    /** Endereços aceitos de cada rede, o começo do endereço final e o formato do que vem depois dele. */
    private const SITES = [
        'instagram' => ['instagram\.com', 'https://www.instagram.com/', '~^[a-z0-9._]{1,30}$~i'],
        'facebook' => ['(?:facebook|fb)\.com', 'https://www.facebook.com/', '~^(?:profile\.php\?id=\d+|[\w.\-%]+(?:/[\w.\-%]+){0,3})$~u'],
        'tiktok' => ['tiktok\.com', 'https://www.tiktok.com/@', '~^[a-z0-9._]{2,24}$~i'],
        'youtube' => ['youtube\.com', 'https://www.youtube.com/', '~^(?:@[\w.\-·%]{3,100}|channel/UC[\w-]{22}|(?:c|user)/[\w.\-%]{1,100})$~u'],
        'pinterest' => ['pinterest\.(?:com|pt)(?:\.br)?', 'https://www.pinterest.com/', '~^[a-z0-9_-]{3,30}$~i'],
        'linkedin' => ['linkedin\.com', 'https://www.linkedin.com/', '~^(?:company|in|school|showcase)/[\w.\-%]{1,100}$~u'],
        'x' => ['(?:x|twitter)\.com', '@', '~^[a-z0-9_]{1,15}$~i'],
    ];

    /** O valor pronto para guardar: endereço completo, arroba do X ou telefone. Null quando não serve. */
    public static function normalize(string $network, string $value): ?string
    {
        $value = trim($value);
        if ($network === 'whatsapp') {
            $digits = ltrim((string)preg_replace('/\D/', '', $value), '0');
            if (preg_match('/^(?:55)?([1-9]\d)(9\d{4}|[2-9]\d{3})(\d{4})$/', $digits, $part)) {
                return "({$part[1]}) {$part[2]}-{$part[3]}";
            }
            return str_starts_with($value, '+') && !str_starts_with($digits, '55') && preg_match('/^\d{8,15}$/', $digits) ? "+{$digits}" : null;
        }
        [$site, $start, $format] = self::SITES[$network];
        $path = preg_replace("~^(?:https?://)?(?:[a-z-]{1,5}\\.)?{$site}(?:/|$)~i", '', $value, 1, $address);
        // O endereço copiado do navegador vem com sobras depois do perfil.
        $path = $network === 'facebook' && preg_match('~^profile\.php\?(?:.*&)?id=(\d+)~', $path, $id) ? "profile.php?id={$id[1]}" : (string)preg_replace('~[?#].*$~s', '', $path);
        $path = trim($path, '/');
        if (in_array($network, ['tiktok', 'x', 'instagram', 'facebook', 'pinterest'], true)) {
            $path = ltrim($path, '@');
        }
        $path = match (true) {
            in_array($network, ['tiktok', 'x', 'instagram', 'pinterest'], true) && $address => (string)strtok($path, '/'),
            $network === 'youtube' && preg_match('~^(@[^/]+|(?:channel|c|user)/[^/]+)/~u', $path, $part) => $part[1],
            $network === 'youtube' && !$address && !str_contains($path, '/') => '@' . ltrim($path, '@'),
            $network === 'linkedin' && !$address && !str_contains($path, '/') => 'company/' . ltrim($path, '@'),
            default => $path,
        };
        // Endereço de outro site, escrito inteiro, não vira nome de perfil.
        if (!$address && preg_match('~://|^www\.|\.com(?:\.br)?(?:/|$)~i', $value)) {
            return null;
        }
        return preg_match($format, $path) ? $start . $path : null;
    }

    public static function value(string $network): string
    {
        return trim(match ($network) {
            'instagram' => (string)CONF_SOCIAL_INSTAGRAM_PAGE, 'facebook' => (string)CONF_SOCIAL_FACEBOOK_PAGE, 'youtube' => (string)CONF_SOCIAL_YOUTUBE_PAGE,
            'linkedin' => (string)CONF_SOCIAL_LINKEDIN_PAGE, 'whatsapp' => (string)CONF_SITE_WHATSAPP, 'x' => (string)CONF_SOCIAL_TWITTER_PUBLISHER,
            default => (string)Store::setting("social.{$network}"),
        });
    }

    /** Endereço do WhatsApp da loja, com o assunto já escrito, ou vazio quando não há número. */
    public static function whatsapp(string $subject = ''): string
    {
        $digits = (string)preg_replace('/\D/', '', self::value('whatsapp'));
        if ($digits === '') {
            return '';
        }
        $number = str_starts_with(self::value('whatsapp'), '+') || strlen($digits) > 11 ? $digits : "55{$digits}";
        return "https://wa.me/{$number}" . ($subject !== '' ? '?text=' . rawurlencode($subject) : '');
    }

    /**
     * Os perfis preenchidos, na ordem em que aparecem na loja.
     *
     * @return array<string,string>
     */
    public static function links(): array
    {
        $links = [];
        foreach (['instagram', 'facebook', 'tiktok', 'youtube', 'pinterest', 'linkedin'] as $network) {
            $links[$network] = self::value($network) === '' ? '' : (string)self::normalize($network, self::value($network));
        }
        return array_filter($links + ['whatsapp' => self::whatsapp()]);
    }

    public static function label(string $network): string
    {
        return self::FIELDS[$network][0];
    }

    /** @return array<string,string> os valores prontos para guardar */
    public static function check(array $values): array
    {
        $ready = [];
        foreach (array_intersect_key($values, self::FIELDS) as $network => $value) {
            $ready[$network] = trim($value) === '' ? '' : self::normalize($network, $value) ?? throw new ShopException('Confira o campo ' . self::label($network) . '. Exemplo: ' . self::FIELDS[$network][1] . '.');
        }
        return $ready;
    }

    /**
     * Grava só os campos enviados. Vazio tira o perfil da loja.
     *
     * @param array<string,string> $values
     */
    public static function save(array $values): void
    {
        $ready = self::check($values);
        $settings = Settings::dados() ?? throw new ShopException('Os dados da loja ainda não foram criados.');
        // O autor acompanha o perfil da loja no X, a não ser que alguém tenha posto outro.
        if (isset($ready['x']) && in_array((string)$settings->social_tw_creator, ['', (string)$settings->social_tw_publisher], true)) {
            $settings->social_tw_creator = $ready['x'];
        }
        foreach ($ready as $network => $value) {
            isset(self::COLUMNS[$network]) ? $settings->{self::COLUMNS[$network]} = $value : Store::set("social.{$network}", $value);
        }
        if (!$settings->save()) {
            throw new ShopException('Não foi possível salvar as redes. Tente de novo.');
        }
    }
}
