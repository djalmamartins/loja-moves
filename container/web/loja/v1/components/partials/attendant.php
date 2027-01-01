<?php
/** Atendente da loja. Aqui vão o botão e a janela vazia; a conversa só é buscada quando a pessoa abre. */
use Source\Services\Shop\Ai\Attendant;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Policies;

$privacy = Policies::addresses()['privacidade'] ?? null;
?>
<link rel="stylesheet" href="<?= Layouts::asset('css/atendente.css') ?>">
<script type="module" src="<?= Layouts::asset('js/atendente.js') ?>"></script>
<div class="attendant" data-attendant="<?= url('/atendente') ?>">
    <button class="attendant__open" type="button" aria-expanded="false" aria-controls="atendente" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v11H10l-4.500 4V16H4z"/></svg><span>Atendimento</span></button>
    <section class="attendant__box" id="atendente" role="dialog" aria-labelledby="atendente-titulo" hidden>
        <header><div><h2 id="atendente-titulo"><?= $e(CONF_SITE_NAME) ?></h2><p>Atendente virtual com IA</p></div><button type="button" data-close aria-label="Fechar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button></header>
        <div class="attendant__talk" role="log" aria-live="polite" tabindex="0" aria-label="Conversa">
            <p class="attendant__note" data-demo hidden>Demonstração: a IA ainda não está ligada, e as respostas são de exemplo.</p>
            <p class="attendant__said">Olá! Posso ajudar a achar um produto, ver tamanho, frete ou o seu pedido. O que você procura?</p>
        </div>
        <div class="attendant__person" hidden><a class="button button--line" data-whatsapp rel="noopener" target="_blank" hidden>Falar pelo WhatsApp</a>
            <form data-person><p>Ou deixe o seu contato, e a loja responde.</p><label>Nome<input name="name" autocomplete="name" maxlength="120" required></label><label>E-mail ou WhatsApp<input name="contact" maxlength="190" required></label><button class="button">Enviar contato</button></form></div>
        <p class="attendant__status" role="status"></p>
        <form class="attendant__form" data-message><label class="visually-hidden" for="atendente-texto">Sua mensagem</label><textarea id="atendente-texto" name="message" rows="1" maxlength="<?= Attendant::LENGTH ?>" placeholder="Escreva a sua pergunta" required></textarea><button class="button" aria-label="Enviar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h15m-6-6 6 6-6 6"/></svg></button></form>
        <p class="attendant__terms">A IA pode errar. Não escreva CPF, cartão ou senha. <button type="button" data-ask>Falar com uma pessoa</button> <?php if ($privacy): ?><a href="<?= $e($privacy) ?>">Privacidade</a><?php endif; ?></p>
    </section>
</div>
