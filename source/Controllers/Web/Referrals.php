<?php

declare(strict_types=1);

namespace Source\Controllers\Web;

use Source\Services\Shop\Referrals as Service;
use Source\Services\Shop\Wholesale;

/** Indique e ganhe: a página de quem indica e a chegada de quem foi indicado. */
class Referrals extends Base
{
    public function home(): void
    {
        if (!Service::active()) {
            $this->error(['errcode' => '404']);
            return;
        }
        $customer = $this->customer();
        if ($customer) {
            $this->privatePage();
        }
        $may = $customer && Service::may((int)$customer->id);
        $this->page('refer', ['title' => 'Indique e ganhe', 'description' => 'Indique amigos, dê desconto na primeira compra deles e ganhe crédito para a sua próxima.'], [
            'rules' => Service::rules(), 'link' => $may ? Service::link(Service::code($customer)) : null,
            'referrals' => $customer ? Service::of((int)$customer->id) : [], 'wholesale' => Wholesale::active(),
        ]);
    }

    public function arrive(array $data): void
    {
        $this->privatePage();
        $owner = Service::owner((string)$data['code']);
        if (!$owner) {
            redirect(Service::active() ? '/indique' : '/');
            return;
        }
        if ((int)$owner->id === (int)($this->customer()->id ?? 0)) {
            redirect('/indique');
            return;
        }
        Service::remember($owner->code);
        $this->page('referred', ['title' => "{$owner->first_name} indicou você", 'index' => false], ['owner' => $owner, 'rules' => Service::rules()]);
    }
}
