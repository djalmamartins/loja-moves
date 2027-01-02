<?php
/** Uma seção do editor da página inicial e das landing pages. $s é a seção e $categories, as categorias da loja. */
use Source\Services\Shop\HomePage;
use Source\Services\Shop\Instagram;
use Source\Services\Shop\Layouts;
use Source\Services\Shop\Site;
use Source\Services\Shop\Store;
use Source\Services\Shop\Wheels;

$e = static fn(mixed $v): string => htmlspecialchars((string)$v);
[$label, $hint, $icon, $limit] = HomePage::TYPES[$s['type']];
$label = \Source\Services\Sites\Modules::say($label);
$base = "sections[{$s['id']}]";
$input = static fn(string $key, string $name, int $max, string $placeholder = '', string $more = ''): string => '<label class="studio-field studio-label">' . $name . '<input class="studio-input" name="' . $base . '[' . $key . ']" maxlength="' . $max . '" value="' . $e($s[$key] ?? '') . '" placeholder="' . $e($placeholder) . '"' . $more . '></label>';
$items = function (string $partial, string $add, int $max, string $class = '') use ($s, $base): void { ?>
    <ul class="cms-rows <?= $class ?>" data-rows data-limit="<?= $max ?>"><?php foreach ($s['items'] ?? [] as $i => $item) $this->insert("components/site/partials/{$partial}", ['i' => $i, 'item' => $item, 'base' => $base, 'section' => $s['id']]); ?></ul>
    <template><?php $this->insert("components/site/partials/{$partial}", ['i' => '__i__', 'item' => [], 'base' => $base, 'section' => $s['id']]) ?></template><button class="studio-btn sm" type="button" data-row-add><ion-icon name="add-outline"></ion-icon><?= $add ?></button>
<?php };
?>
<li class="home-section <?= $s['show'] ? '' : 'is-off' ?>" data-row data-section="<?= $e($s['id']) ?>" data-type="<?= $s['type'] ?>">
    <input type="hidden" name="<?= $base ?>[type]" value="<?= $s['type'] ?>">
    <header>
        <span class="home-section__grip" data-grip title="Arraste para mudar a ordem" aria-hidden="true"><ion-icon name="reorder-two-outline"></ion-icon></span>
        <button class="home-section__title" type="button" data-section-open aria-expanded="false"><ion-icon name="<?= $icon ?>"></ion-icon><span><strong><?= $label ?></strong><small data-section-summary></small></span></button>
        <label class="studio-switch" title="Mostrar na loja"><input type="checkbox" name="<?= $base ?>[show]" value="1" aria-label="Mostrar <?= $label ?>" data-section-switch <?= $s['show'] ? 'checked' : '' ?>><span></span></label>
    </header>
    <div class="home-section__body" hidden>
        <p class="cms-hint"><?= $hint ?></p>
        <?php switch ($s['type']): case 'cover': ?>
            <?php foreach (['image' => ['No computador, 1920 × 850 pixels', 600, 266], 'image_mobile' => ['No celular, 1080 × 1350 pixels (opcional)', 480, 600]] as $key => [$name, $width, $height]): ?><div><p class="cms-label"><?= $name ?></p><?php $this->insert('components/site/partials/picture', ['id' => "imagem-{$s['id']}-{$key}", 'name' => "{$base}[{$key}]", 'file' => '', 'value' => $s[$key], 'src' => $s[$key] === '' ? '' : Site::picture($s[$key], $width, $height)]) ?><?php if ($key === 'image_mobile'): ?><button class="studio-btn sm" type="button" data-picture-clear="#imagem-<?= $e($s['id']) ?>-image_mobile" style="margin-top:8px">Usar a do computador</button><?php endif; ?></div><?php endforeach; ?>
            <?= $input('title', 'Título', 120, '', ' data-summary') ?><p class="cms-hint">Uma barra entre espaços quebra a linha: <code>Volta às aulas / tudo novo</code>.</p>
            <label class="studio-check"><input type="checkbox" name="<?= $base ?>[show_text]" value="1" <?= $s['show_text'] ? 'checked' : '' ?>><span>Escrever o título e o botão sobre a imagem<small>Desmarque se a arte já vem com o texto. A imagem inteira vira o link.</small></span></label>
            <?= $input('text', 'Texto', 200) ?><?= $input('button', 'Botão', 40, 'Ver mais') ?><?= $input('link', 'Leva para', 255, 'Vazio não mostra o botão', ' list="site-destinos"') ?>
            <label class="studio-field studio-label">Lado do texto<select class="studio-select" name="<?= $base ?>[position]"><?php foreach (['left' => 'Esquerda', 'center' => 'Centro', 'right' => 'Direita'] as $value => $name): ?><option value="<?= $value ?>" <?= $s['position'] === $value ? 'selected' : '' ?>><?= $name ?></option><?php endforeach; ?></select></label>
        <?php break; case 'hero': ?>
            <a class="studio-btn sm" href="<?= url('/painel/slides') ?>"><ion-icon name="albums-outline"></ion-icon>Editar os banners</a><p class="cms-hint">Os banners têm tela própria e mudam na loja assim que são salvos.</p>
        <?php break; case 'products': $categorySource = str_starts_with((string)$s['source'], 'category:'); ?>
            <?= $input('eyebrow', 'Linha de cima', 40) ?><?= $input('title', 'Título', 80, 'Vazio usa o nome da lista', ' data-summary') ?>
            <label class="studio-field studio-label">Produtos<select class="studio-select" name="<?= $base ?>[source]"><?php foreach (HomePage::SOURCES as $value => $name): ?><option value="<?= $value ?>" <?= $s['source'] === $value ? 'selected' : '' ?>><?= $name ?></option><?php endforeach; ?><optgroup label="De uma categoria"><?php $known = false; foreach ($categories as $category): $known = $known || $s['source'] === "category:{$category->id}"; ?><option value="category:<?= $category->id ?>" <?= $s['source'] === "category:{$category->id}" ? 'selected' : '' ?>><?= $e($category->name) ?></option><?php endforeach; ?><?php if ($categorySource && !$known): ?><option value="<?= $e($s['source']) ?>" selected>Categoria que não está mais na loja</option><?php endif; ?></optgroup></select></label>
            <label class="studio-field studio-label home-count">Quantidade<select class="studio-select" name="<?= $base ?>[count]"><option value="5">Até 5 produtos</option><option value="10" <?= $s['count'] === 10 ? 'selected' : '' ?>>Até 10 produtos</option><option value="15" <?= $s['count'] === 15 ? 'selected' : '' ?>>Até 15 produtos</option></select></label>
            <label class="studio-check"><input type="checkbox" name="<?= $base ?>[carousel]" value="1" <?= empty($s['carousel']) ? '' : 'checked' ?>><span>Mostrar em carrossel<small>Uma fileira só, que o cliente passa para o lado.</small></span></label>
            <div class="home-picked"><p class="cms-label">Produtos escolhidos, na ordem da página</p>
                <ul class="cms-rows" data-rows data-limit="<?= HomePage::PICKS ?>"><?php foreach ($s['picks'] ?? [] as $i => $pick) $this->insert('components/site/partials/pick', ['i' => $i, 'pick' => $pick, 'base' => $base]); ?></ul>
                <template><?php $this->insert('components/site/partials/pick', ['i' => '__i__', 'pick' => '', 'base' => $base]) ?></template><button class="studio-btn sm" type="button" data-row-add><ion-icon name="add-outline"></ion-icon>Adicionar produto</button>
                <p class="cms-hint">Peça em rascunho pode entrar: ela aparece sozinha quando for publicada.</p></div>
            <label class="studio-check"><input type="checkbox" name="<?= $base ?>[buy]" value="1" <?= empty($s['buy']) ? '' : 'checked' ?>><span>Botão Comprar em cada produto<small>O cliente escolhe o tamanho e põe no carrinho sem sair da página.</small></span></label>
            <?= $input('button', 'Botão no fim da vitrine', 40, 'Ver a coleção completa') ?><?= $input('link', 'Botão leva para', 255, 'Vazio não mostra o botão', ' list="site-destinos"') ?>
        <?php break; case 'looks': ?>
            <?= $input('title', 'Título', 80, 'Vazio não mostra', ' data-summary') ?><label class="studio-field studio-label">Texto<textarea class="studio-input" name="<?= $base ?>[text]" rows="3" maxlength="300"><?= $e($s['text']) ?></textarea></label>
            <p class="cms-hint">Fotos em pé, a partir de 1000 × 1430 pixels. Uma foto deitada ocupa o lugar de duas. Sem produto, a foto aparece sozinha. Com um que ainda é rascunho, ela mostra Em breve até você publicar.</p><?php $items('look', 'Adicionar foto', HomePage::PHOTOS); ?>
        <?php break; case 'collections': ?>
            <?= $input('title', 'Título', 80, 'Vazio não mostra', ' data-summary') ?><label class="studio-field studio-label">Texto<textarea class="studio-input" name="<?= $base ?>[text]" rows="3" maxlength="300"><?= $e($s['text']) ?></textarea></label>
            <p class="cms-hint">Entram sozinhas as páginas do tipo Coleção que estão no ar e têm capa, da mais nova para a mais antiga. Numa página de coleção, entram as outras. <a href="<?= url('/painel/site/landing-pages') ?>">Ver as páginas</a></p>
        <?php break; case 'tiles': ?>
            <?= $input('title', 'Título', 80, 'Vazio não mostra', ' data-summary') ?><fieldset class="home-checks"><legend>Categorias, até <?= Layouts::tiles() ?></legend><?php foreach ($categories as $category): ?><label class="studio-check"><input type="checkbox" name="<?= $base ?>[categories][]" value="<?= $category->id ?>" <?= in_array((int)$category->id, $s['categories'], true) ? 'checked' : '' ?>><?= $e($category->name) ?><?= $category->image ? '' : ' (sem foto)' ?></label><?php endforeach; ?></fieldset>
            <p class="cms-hint">Sem nenhuma marcada, entram as primeiras do menu. Só aparecem as que têm foto. <a href="<?= url('/painel/loja/categorias') ?>">Editar as categorias</a></p>
        <?php break; case 'finder': $options = array_keys(Store::profile('options', [])); ?>
            <label class="studio-field studio-label">O que o cliente escolhe<select class="studio-select" name="<?= $base ?>[option]"><option value="">Escolha uma opção de produto</option><?php foreach (array_unique([...$options, ...array_filter([$s['option']])]) as $option): ?><option <?= $s['option'] === $option ? 'selected' : '' ?>><?= $e($option) ?></option><?php endforeach; ?></select></label>
            <?= $input('title', 'Título', 80, 'Escolha o seu aparelho', ' data-summary') ?><?= $input('text', 'Texto', 160) ?><?= $input('button', 'Botão', 40, 'Ver o que serve') ?>
            <p class="cms-hint">A lista vem dos produtos à venda. Produto sem essa opção também entra, quando a ficha dele traz os mesmos nomes em “Compatível com”, separados por vírgula.</p>
        <?php break; case 'text': ?>
            <?= $input('title', 'Título', 80, '', ' data-summary') ?><label class="studio-field studio-label">Texto<textarea class="studio-input" name="<?= $base ?>[text]" rows="5" maxlength="600" placeholder="Vazio não mostra a seção"><?= $e($s['text']) ?></textarea></label>
            <?= $input('button', 'Botão', 40, 'Vazio não mostra') ?><?= $input('link', 'Botão leva para', 255, '/p/sobre', ' list="site-destinos"') ?>
        <?php break; case 'benefits': $items('benefit', 'Adicionar vantagem', 4); ?>
        <?php break; case 'banners': ?>
            <p class="cms-hint">Nos títulos, uma barra entre espaços quebra a linha: <code>Do asfalto / para a pista</code>.</p><?php $items('banner', 'Adicionar chamada', 6); ?>
        <?php break; case 'video': ?>
            <?= $input('title', 'Título', 80, 'Vazio não mostra', ' data-summary') ?><label class="studio-field studio-label">De onde vêm os vídeos<select class="studio-select video-source" name="<?= $base ?>[source]"><option value="reels">Da tela Reels</option><option value="links" <?= ($s['source'] ?? 'links') === 'links' ? 'selected' : '' ?>>De endereços que eu escrevo</option></select></label>
            <p class="cms-hint video-reels">Entram os <?= HomePage::VIDEOS ?> primeiros publicados. Sem nenhum, a seção não aparece na loja. <a href="<?= url('/painel/reels') ?>">Enviar e ordenar os Reels</a></p>
            <div class="video-links"><label class="studio-field studio-label">Formato<select class="studio-select" name="<?= $base ?>[shape]"><option value="wide">Deitado, como no YouTube</option><option value="tall" <?= ($s['shape'] ?? '') === 'tall' ? 'selected' : '' ?>>Em pé, como nos vídeos curtos</option></select></label>
            <p class="cms-hint">Do YouTube e do Vimeo, o vídeo só carrega quando o cliente toca nele. Sem capa, entra a foto do produto.</p><?php $items('video', 'Adicionar vídeo', HomePage::VIDEOS); ?></div>
        <?php break; case 'testimonials': ?>
            <?= $input('title', 'Título', 80, 'Quem comprou conta', ' data-summary') ?>
            <p class="cms-hint">Sem nada escrito aqui, entram as avaliações aprovadas com texto e nota 4 ou 5. <a href="<?= url('/painel/loja/avaliacoes') ?>">Ver as avaliações</a></p><p class="cms-hint">Escreva só o que um cliente disse de verdade, com a autorização dele.</p><?php $items('testimonial', 'Adicionar depoimento', 6); ?>
        <?php break; case 'capture': ?>
            <label class="studio-field studio-label">O que oferece<select class="studio-select" name="<?= $base ?>[wheel]"><option value="0">Só o cadastro, sem cupom</option><?php foreach (Wheels::all() as $wheel): ?><option value="<?= $wheel->id ?>" <?= (int)$s['wheel'] === (int)$wheel->id ? 'selected' : '' ?>><?= $e($wheel->name) ?><?= $wheel->state === 'running' ? '' : ' (' . ['waiting' => 'agendada', 'ended' => 'encerrada', 'off' => 'desligada'][$wheel->state] . ')' ?></option><?php endforeach; ?></select></label>
            <p class="cms-hint">Com uma roleta ou cupom, valem os textos e regras de lá. Os campos abaixo entram quando ela acaba. <a href="<?= url('/painel/loja/roletas') ?>">Roleta de descontos</a></p>
            <?= $input('title', 'Título', 80, 'Entre para a lista', ' data-summary') ?><label class="studio-field studio-label">Texto<textarea class="studio-input" name="<?= $base ?>[text]" rows="3" maxlength="300"><?= $e($s['text']) ?></textarea></label><?= $input('button', 'Botão', 30, 'Quero participar') ?><?= $input('done', 'Depois de cadastrar', 160, 'Obrigado! As novidades chegam no seu e-mail.') ?>
            <label class="studio-check"><input type="checkbox" name="<?= $base ?>[ask_name]" value="1" <?= empty($s['ask_name']) ? '' : 'checked' ?>><span>Pedir também o nome</span></label>
            <div><p class="cms-label">Imagem, 900 × 900 pixels (opcional)</p><?php $this->insert('components/site/partials/picture', ['id' => "imagem-{$s['id']}-image", 'name' => "{$base}[image]", 'file' => '', 'value' => $s['image'], 'src' => $s['image'] === '' ? '' : Site::picture($s['image'], 450, 450)]) ?><button class="studio-btn sm" type="button" data-picture-clear="#imagem-<?= $e($s['id']) ?>-image" style="margin-top:8px">Sem imagem</button></div>
            <p class="cms-hint">Quem se cadastra aparece em <a href="<?= url('/painel/loja/novidades') ?>">Contatos</a>. O aceite para receber campanhas fica sempre desmarcado.</p>
        <?php break; case 'news': ?>
            <?= $input('title', 'Título', 80, 'Notícias', ' data-summary') ?><label class="studio-field studio-label">Quantidade<select class="studio-select" name="<?= $base ?>[count]"><?php foreach (HomePage::NEWS as $many): ?><option value="<?= $many ?>" <?= $s['count'] === $many ? 'selected' : '' ?>>Até <?= $many ?> textos</option><?php endforeach; ?></select></label>
            <p class="cms-hint">Os textos vêm de <a href="<?= url('/painel/blog/home') ?>">Notícias</a>.</p>
        <?php break; case 'gallery': ?>
            <?php $account = Instagram::status(); $saved = Instagram::handle((string)CONF_SOCIAL_INSTAGRAM_PAGE) ?? Instagram::handle((string)($s['profile'] ?? '')); ?>
            <input type="hidden" name="<?= $base ?>[profile]" value="<?= $e($s['profile'] ?? '') ?>"><?= $input('title', 'Título', 40, 'Vazio mostra o arroba', ' data-summary') ?><?= $input('text', 'Texto', 120) ?>
            <label class="studio-field studio-label">Fotos<select class="studio-select" name="<?= $base ?>[source]"><option value="instagram">Últimas publicações do Instagram</option><option value="own" <?= ($s['source'] ?? '') === 'own' ? 'selected' : '' ?>>Só as escolhidas abaixo</option></select></label>
            <p class="cms-hint"><?php if ($account['connected']): ?>Conta conectada: @<?= $e($account['username']) ?>. As fotos abaixo entram se o Instagram falhar.<?php else: ?><?= $saved ? 'O arroba é @' . $e($saved) . '.' : 'Falta preencher o arroba da loja.' ?> Para trazer as publicações sozinhas, conecte a conta. Até lá, valem as fotos abaixo.<?php endif; ?> <a href="<?= url('/painel/loja/redes') ?>">Abrir Redes e anúncios</a></p>
            <p class="cms-hint">Fotos quadradas, até seis. Sem nenhuma, a maioria dos layouts mostra as fotos dos produtos.</p><?php $items('photo', 'Adicionar foto', 6); ?>
        <?php endswitch; ?>
        <div class="home-section__tools"><button type="button" data-row-move="up"><ion-icon name="chevron-up-outline"></ion-icon>Subir</button><button type="button" data-row-move="down"><ion-icon name="chevron-down-outline"></ion-icon>Descer</button><?php if ($limit !== 1): ?><button type="button" data-section-copy><ion-icon name="copy-outline"></ion-icon>Repetir</button><?php endif; ?><button type="button" class="danger" data-row-remove><ion-icon name="trash-outline"></ion-icon>Remover</button></div>
    </div>
</li>
