<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Instagram as InstagramAccount;
use Source\Services\Shop\Networks as Profiles;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Tracking;
use Source\Support\Audit;

/** Redes e anúncios: perfis, códigos de medição, anúncios e verificação do domínio, numa tela só. */
class Networks extends Studio
{
    /** Um contêiner do Tag Manager roda programas de fora na loja inteira. Por isso, só quem administra a loja troca o dele. */
    public const RESTRICTED = 'analytics.gtm';

    public function screen(?array $data): void
    {
        $user = $this->guard('shop.social');
        $manages = $user->can('shop.integrations');
        if (!empty($data['action'])) {
            $this->respond((array)$data, function () use ($data, $manages): array {
                if ($data['action'] !== 'save') {
                    throw new ShopException('Ação desconhecida.');
                }
                $given = static function (string $field) use ($data): ?string {
                    $value = $data[$field] ?? null;
                    return is_scalar($value) ? mb_substr(trim((string)$value), 0, 500) : null;
                };
                $profiles = $codes = [];
                foreach (Profiles::FIELDS as $name => $_) {
                    $profiles[$name] = $given("rede_{$name}");
                }
                foreach (Tracking::FIELDS as $name => $_) {
                    $codes[$name] = $given(str_replace('.', '_', $name));
                }
                $profiles = array_filter($profiles, static fn(?string $value): bool => $value !== null);
                $codes = array_filter($codes, static fn(?string $value): bool => $value !== null);
                if (!$manages) {
                    unset($codes[self::RESTRICTED]);
                }
                // Confere tudo antes de gravar: um erro num campo não deixa a tela salva pela metade.
                Tracking::check($codes);
                $before = Profiles::links() + Tracking::ids();
                Profiles::save($profiles);
                Tracking::save($codes);
                Audit::record('update', 'shop_settings', null, $before, $profiles + $codes);
                $this->message->success('Redes e anúncios salvos. A loja já está usando.')->flash();
                return ['reload' => true];
            });
            return;
        }
        echo $this->view->render('components/loja/networks', $this->viewData('Redes e anúncios', 'loja-redes', $user, [
            'manages' => $manages, 'instagram' => InstagramAccount::status(),
        ]));
    }
}
