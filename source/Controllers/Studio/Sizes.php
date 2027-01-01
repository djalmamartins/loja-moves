<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\ShopException;
use Source\Services\Shop\SizeGuide;
use Source\Support\Audit;

/** Sugestão de tamanho: liga, textos, medidas pedidas ao cliente e em quais produtos ela aparece. */
class Sizes extends Shop
{
    public function screen(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                if ($data['action'] !== 'save') {
                    throw new ShopException('Ação desconhecida.');
                }
                SizeGuide::save(!empty($data['enabled']), $this->text($data, 'label', 40), $this->text($data, 'slack', 5), (array)($data['names'] ?? []), (array)($data['hows'] ?? []));
                Audit::record('update', 'shop_settings', null, [], ['sizes' => !empty($data['enabled'])]);
                $this->message->success('Sugestão de tamanho salva.')->flash();
                return ['redirect' => url('/painel/loja/tamanhos')];
            });
            return;
        }
        $products = SizeGuide::products();
        echo $this->view->render('components/loja/sizes', $this->viewData('Sugestão de tamanho', 'loja-tamanhos', $user, [
            'measures' => SizeGuide::measures(), 'ready' => count(array_filter($products, static fn(object $p): bool => $p->reason === '')),
            'without' => array_values(array_filter($products, static fn(object $p): bool => $p->reason !== '')),
        ]));
    }
}
