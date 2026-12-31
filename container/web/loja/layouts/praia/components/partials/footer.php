<?php
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

// Tudo na cor do rodapé escolhida em Visual da loja. Bloco sem dado não aparece, e os outros ocupam o lugar.
// A primeira coluna cadastrada em Menus, a das páginas, fica por último; antes dela vêm as categorias e as outras.
$columns = $menus['footer'];
$columns = array_filter([...array_slice($columns, 1), ...array_slice($columns, 0, 1)], static fn(array $column): bool => (bool)Site::links($column['items']));
$roots = array_values(array_filter(Catalog::categories(), static fn(object $c): bool => $c->parent_id === null));
$phone = trim((string)CONF_SITE_PHONE);
$mail = trim((string)CONF_MAIL_SUPPORT);
$accepts = array_unique(array_column(Payments::options(), 'label'));
// O Mercado Pago junta tudo num nome só; aqui cada bandeira aparece separada.
$accepts = array_filter(array_merge(...array_map(static fn(string $name): array => $name === 'Cartão ou boleto' ? ['Visa', 'Mastercard', 'Elo', 'Amex', 'Boleto'] : [$name], $accepts ?: [''])));
$sells = Layouts::sale() === 'cart';
$safe = $sells && $accepts && str_starts_with(url(), 'https://');
$newsletter = $bare ? '' : (string)Store::profile('texts.newsletter');
$words = (string)Store::profile('texts.newsletter_text');
// A foto larga é só da página inicial. Nas outras, o cadastro vira uma faixa baixa, para não competir com o produto.
$picture = $newsletter !== '' && $front ? (string)Store::profile('newsletter_image') : '';
$logo = Store::profile('brand.logo');
$light = Store::profile('brand.logo_dark');
$mark = $bare ? '' : Site::mark();
// O creme só entra sobre um fundo escuro o bastante; nos outros, o texto fica branco.
$deep = Site::contrast('#f6efe2', (string)Store::profile('brand.theme.footer')) >= 7;
?>
<footer class="site-footer praia-end<?= $deep ? ' is-deep' : '' ?><?= $bare ? ' is-short' : '' ?>">
<?php if ($newsletter !== ''): ?><section class="praia-end__news<?= $picture !== '' ? ' has-picture' : '' ?>"><?php if ($picture !== ''): ?><img class="praia-end__picture" src="<?= $e(str_starts_with($picture, CONF_UPLOAD_IMAGE_DIR . '/') ? image($picture, 1920) : Site::asset($picture)) ?>" alt="" loading="lazy"><?php endif; ?><div class="wrap"><div class="praia-end__ask"><div><?php if ($words !== ''): ?><p class="praia-end__label"><?= $lines($newsletter) ?></p><h2><?= $e($words) ?></h2><?php else: ?><h2><?= $lines($newsletter) ?></h2><?php endif; ?></div>
    <form method="post" action="<?= url('/novidades') ?>" data-ajax data-reset novalidate><?= csrf_input() ?><input name="name" maxlength="80" placeholder="Seu nome" aria-label="Seu nome" autocomplete="name"><input type="email" name="email" placeholder="Seu e-mail" aria-label="Seu e-mail" autocomplete="email" required aria-describedby="novidades-aviso"><p class="form-error" data-form-error role="alert"></p><button class="button">Cadastre-se</button><p id="novidades-aviso">Ao cadastrar, você aceita receber e-mails da loja. <a href="<?= url('/p/privacidade') ?>">Privacidade</a></p></form></div></div></section><?php endif; ?>
<div class="praia-end__body"><?php if ($mark !== ''): ?><i class="praia-end__mark" style="--mark:url('<?= $e($mark) ?>')" aria-hidden="true"></i><?php endif; ?><div class="wrap">
    <?php if (!$bare): ?><div class="praia-end__top">
        <div class="praia-end__brand"><img<?= $light ? '' : ' class="is-forced"' ?> src="<?= Site::asset($light ?: $logo) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"><?php if ($tagline = Store::profile('brand.tagline')): ?><p><?= $e($tagline) ?></p><?php endif; ?><?php if ($social): ?><div class="social"><?php foreach ($social as $name => $address_): ?><a class="icon-button" href="<?= $e($address_) ?>" rel="noopener" target="_blank" aria-label="<?= \Source\Services\Shop\Networks::label($name) ?>"><svg><use href="#i-<?= $name ?>"/></svg></a><?php endforeach; ?></div><?php endif; ?></div>
        <?php if ($roots): ?><nav aria-label="Categorias"><h2>Categorias</h2><?php foreach (array_slice($roots, 0, 9) as $category): ?><a href="<?= url("/categoria/{$category->slug}") ?>"><?= $e($category->name) ?></a><?php endforeach; ?></nav><?php endif; ?>
        <?php foreach ($columns as $column): ?><nav aria-label="<?= $e($column['title']) ?>"><h2><?= $e($column['title']) ?></h2><?php foreach (Site::links($column['items']) as $item) echo $link($item); ?></nav><?php endforeach; ?>
        <?php if ($whatsapp || $phone !== '' || $mail !== '' || $hours !== ''): ?><div class="praia-end__care"><h2>Atendimento</h2><?php if ($whatsapp): ?><a href="<?= $e($whatsapp) ?>" rel="noopener" target="_blank"><svg aria-hidden="true"><use href="#i-whatsapp"/></svg><?= $e(CONF_SITE_WHATSAPP) ?></a><?php endif; ?><?php if ($phone !== '' && $phone !== CONF_SITE_WHATSAPP): ?><a href="tel:+55<?= preg_replace('/\D/', '', $phone) ?>"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7 2.8h10v18.4H7zM10.5 18.5h3"/></svg><?= $e($phone) ?></a><?php endif; ?><?php if ($mail !== ''): ?><a href="mailto:<?= $e($mail) ?>"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 5.5h18v13H3zM3 6l9 7 9-7"/></svg><?= $e($mail) ?></a><?php endif; ?><?php if ($hours !== ''): ?><p><?= $e($hours) ?></p><?php endif; ?></div><?php endif; ?>
    </div>
    <?php if ($sells && $accepts): ?><div class="praia-end__pay"><h2>Formas de pagamento</h2><ul><?php foreach ($accepts as $name): ?><li><?= $e($name) ?></li><?php endforeach; ?></ul><?php if ($safe): ?><p><svg aria-hidden="true"><use href="#i-shield"/></svg>Conexão protegida</p><?php endif; ?></div><?php endif; ?>
    <?php endif; ?>
    <div class="site-footer__legal"><p>© <?= date('Y') ?> <?= $e(CONF_SITE_NAME) ?>. Todos os direitos reservados.<?= $company !== '' ? ' ' . $e(rtrim($company, '.')) . '.' : '' ?><?= $document ? ' ' . (strlen($document) > 11 ? 'CNPJ ' : 'CPF ') . $e($document) . '.' : '' ?><?= $address ? ' ' . $e($address) . '.' : '' ?></p><?php if ($measures): ?><button class="link" type="button" data-consent-open>Escolher cookies</button><?php endif; ?><?php if (cms('credit') !== ''): ?><a href="<?= $e(cms('maker_url')) ?>" rel="noopener" target="_blank"><?= $e(cms('credit')) ?></a><?php endif; ?></div>
</div></div></footer>
<?php if (!$bare): ?><div class="praia-floats"><button type="button" data-top aria-label="Voltar ao topo" hidden><svg aria-hidden="true"><use href="#i-down"/></svg></button><?php if ($whatsapp): ?><a href="<?= $e($whatsapp) ?>" rel="noopener" target="_blank" aria-label="Falar pelo WhatsApp"><svg aria-hidden="true"><use href="#i-whatsapp"/></svg></a><?php endif; ?></div>
<script src="<?= Layouts::asset('js/praia.js') ?>" defer></script><?php endif; ?>
