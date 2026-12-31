<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Support\SupportContacts;

/** Atendimento de quem fornece o painel. */
class Support extends Studio
{
    public function home(): void
    {
        $user = $this->guard();
        echo $this->view->render('components/support/home', $this->viewData('Atendimento', 'atendimento', $user, ['groups' => SupportContacts::cards('cms')]));
    }
}
