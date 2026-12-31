<?php
use Source\Services\Shop\Catalog;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Payments;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;

// A primeira coluna do rodapé cadastrada em Menus vira a linha de páginas; as outras ficam em colunas, depois das categorias.
$columns = $menus['footer'];
$pages = $columns ? Site::links(array_shift($columns)['items']) : [];
$roots = array_values(array_filter(Catalog::categories(), static fn(object $c): bool => $c->parent_id === null));
$phone = trim((string)CONF_SITE_PHONE);
$mail = trim((string)CONF_MAIL_SUPPORT);
$accepts = array_unique(array_column(Payments::options(), 'label'));
// O Mercado Pago junta tudo num nome só; aqui cada bandeira aparece separada.
$accepts = array_merge(...array_map(static fn(string $name): array => $name === 'Cartão ou boleto' ? ['Visa', 'Mastercard', 'Elo', 'Amex', 'Boleto'] : [$name], $accepts ?: ['']));
$safe = str_starts_with(url(), 'https://');
?>
<?php if (!$bare && $newsletter = Store::profile('texts.newsletter')): $picture = Store::profile('newsletter_image'); ?><section class="newsletter<?= $picture ? ' newsletter--photo' : '' ?>" <?= $picture ? 'style="background-image:url(' . $e(Site::picture($picture, 1920, 420)) . ')"' : '' ?>><div class="wrap">
    <h2><?= $lines($newsletter) ?></h2><p><?= $e(Store::profile('texts.newsletter_text')) ?></p>
    <form method="post" action="<?= url('/novidades') ?>" data-ajax data-reset novalidate><?= csrf_input() ?><div><input name="name" maxlength="80" placeholder="Digite seu nome" aria-label="Seu nome" autocomplete="name"><input type="email" name="email" placeholder="Digite seu e-mail" aria-label="Seu e-mail" autocomplete="email" required aria-describedby="novidades-aviso"><button class="button">Cadastre-se</button></div><p id="novidades-aviso">Ao cadastrar, você aceita receber e-mails da loja. <a href="<?= url('/p/privacidade') ?>">Privacidade</a></p><p class="form-error" data-form-error role="alert"></p></form>
</div></section><?php endif; ?>
<footer class="site-footer"><div class="wrap">
    <?php if (!$bare): ?><div class="praia-footer__top">
        <?php if ($roots): ?><nav aria-label="Categorias"><h2>Categorias</h2><?php foreach (array_slice($roots, 0, 9) as $category): ?><a href="<?= url("/categoria/{$category->slug}") ?>"><?= $e($category->name) ?></a><?php endforeach; ?></nav><?php endif; ?>
        <?php foreach ($columns as $column): ?><nav aria-label="<?= $e($column['title']) ?>"><h2><?= $e($column['title']) ?></h2><?php foreach (Site::links($column['items']) as $item) echo $link($item); ?></nav><?php endforeach; ?>
        <?php if ($whatsapp || $phone !== '' || $mail !== ''): ?><div class="praia-footer__care"><h2>Atendimento</h2><?php if ($whatsapp): ?><a href="<?= $e($whatsapp) ?>" rel="noopener" target="_blank"><svg aria-hidden="true"><use href="#i-whatsapp"/></svg><?= $e(CONF_SITE_WHATSAPP) ?></a><?php endif; ?><?php if ($phone !== '' && $phone !== CONF_SITE_WHATSAPP): ?><a href="tel:+55<?= preg_replace('/\D/', '', $phone) ?>"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7 2.8h10v18.4H7zM10.5 18.5h3"/></svg><?= $e($phone) ?></a><?php endif; ?><?php if ($mail !== ''): ?><a href="mailto:<?= $e($mail) ?>"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 5.5h18v13H3zM3 6l9 7 9-7"/></svg><?= $e($mail) ?></a><?php endif; ?></div><?php endif; ?>
        <div class="site-footer__brand"><img src="<?= Site::asset(Store::profile('brand.logo')) ?>" alt="<?= $e(CONF_SITE_NAME) ?>"><?php if ($tagline = Store::profile('brand.tagline')): ?><p><?= $e($tagline) ?></p><?php endif; ?>
            <?php if ($social): ?><div class="social"><?php foreach ($social as $name => $address_): ?><a class="icon-button" href="<?= $e($address_) ?>" rel="noopener" target="_blank" aria-label="<?= ucfirst($name) ?>"><svg><use href="#i-<?= $name ?>"/></svg></a><?php endforeach; ?></div><?php endif; ?></div>
    </div>
    <?php if ($pages): ?><nav class="praia-footer__pages" aria-label="Páginas da loja"><?php foreach ($pages as $item) echo $link($item); ?></nav><?php endif; ?>
    <?php if (array_filter($accepts) && Layouts::sale() === 'cart'): ?><div class="praia-footer__trust"><?php if ($safe): ?><div><h2>Segurança</h2><p class="praia-seal"><svg aria-hidden="true"><use href="#i-shield"/></svg><span><b>Conexão protegida</b>seus dados viajam com criptografia</span></p></div><?php endif; ?>
        <div><h2>Formas de pagamento</h2><ul><?php foreach ($accepts as $name): ?><li><?= $e($name) ?></li><?php endforeach; ?></ul></div></div><?php endif; ?>
    <?php endif; ?>
    <div class="site-footer__legal"><p>© <?= date('Y') ?> <?= $e(CONF_SITE_NAME) ?>. Todos os direitos reservados.<?= $document ? ' ' . (strlen($document) > 11 ? 'CNPJ ' : 'CPF ') . $e($document) . '.' : '' ?><?= $address ? ' ' . $e($address) . '.' : '' ?></p><?php if ($measures): ?><button class="link" type="button" data-consent-open>Escolher cookies</button><?php endif; ?><?php if (cms('credit') !== ''): ?><a href="<?= $e(cms('maker_url')) ?>" rel="noopener" target="_blank"><?= $e(cms('credit')) ?></a><?php endif; ?></div>
</div></footer>
<?php if (!$bare): ?><div class="praia-floats"><button type="button" data-top aria-label="Voltar ao topo" hidden><svg aria-hidden="true"><use href="#i-down"/></svg></button><?php if ($whatsapp): ?><a href="<?= $e($whatsapp) ?>" rel="noopener" target="_blank" aria-label="Falar pelo WhatsApp"><svg aria-hidden="true"><use href="#i-whatsapp"/></svg></a><?php endif; ?></div>
<script src="<?= Layouts::asset('js/praia.js') ?>" defer></script><?php endif; ?>
