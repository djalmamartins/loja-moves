<?php
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;

$site = Sites::current();
?>
<!doctype html>
<html lang="pt-BR" style="--cms-accent:<?= cms('panel_accent') ?>;--cms-canvas:<?= cms('panel_canvas') ?>;--cms-menu:<?= cms('panel_menu') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <?= $head ?>
    <?php $studioCss=dirname(__DIR__).'/assets/studio.min.css'; $studioJs=dirname(__DIR__).'/assets/studio.min.js'; ?>
    <link rel="stylesheet" href="<?= themeStudio('/assets/studio.min.css', 'default') . '?v=' . filemtime($studioCss) ?>">
    <link rel="icon" href="<?= cms('icon') ?>">
</head>
<body class="studio-body studio-v2 studio-app-<?= htmlspecialchars($app) ?>" data-environment="studio" data-editor-upload="<?= url('/painel/media/editor') ?>">
<a class="studio-skip-link" href="#main-content">Ir para o conteúdo</a>
<div class="ajax_load studio-preloader" role="status" aria-live="polite"><div class="studio-preloader-card"><span class="studio-preloader-mark"><i></i><i></i><i></i></span><strong><?= htmlspecialchars(cms('name')) ?></strong><p class="ajax_load_box_title">Preparando seu painel</p><span class="studio-preloader-line"><i></i></span></div></div>
<div class="ajax_response"><?= flash() ?></div>
<div class="studio-shell">
    <aside class="studio-sidebar">
        <?php
        // No alto fica o site em que a pessoa está trabalhando. O nome do CMS aparece só no rodapé e na entrada.
        $mark = static fn(?object $one): string => $one
            ? '<span class="mk" style="background:' . $one->color . ';color:' . Sites::ink($one->color) . '" aria-hidden="true">' . htmlspecialchars(Sites::initials($one->name)) . '</span>'
            : '<span class="mk mk-all" aria-hidden="true">' . implode('', array_map(static fn(object $s): string => '<i style="background:' . $s->color . '"></i>', array_slice(Sites::all(), 0, 4))) . '</span>';
        $context = Sites::context();
        $shopOn = Modules::on('produtos');
        $address = Sites::address($context);
        if (Sites::many()): $token = csrf_token(); $here = (string)strstr((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/painel'); ?>
        <details class="cms-switch"><summary title="Trocar de site"><?= $mark($site) ?><span><b><?= htmlspecialchars($site->name ?? 'Todos os sites') ?></b><small>Trocar de site</small></span><ion-icon name="chevron-expand-outline"></ion-icon></summary>
            <div class="cms-switch__list"><?php foreach ([null, ...Sites::all()] as $one): ?><button type="button" data-post="<?= url('/painel/trocar-site') ?>" data-csrf="<?= $token ?>" data-site="<?= $one->id ?? 0 ?>" data-back="<?= htmlspecialchars($here) ?>" <?= ($one->id ?? 0) === ($site->id ?? 0) ? 'aria-current="true"' : '' ?>><?= $mark($one) ?><span><b><?= htmlspecialchars($one->name ?? 'Todos os sites') ?></b><small><?= htmlspecialchars($one ? $one->kind . ($one->enabled ? '' : ', fora do ar') : 'Ver tudo junto') ?></small></span><?php if (($one->id ?? 0) === ($site->id ?? 0)): ?><ion-icon name="checkmark-outline"></ion-icon><?php endif; ?></button><?php endforeach; ?>
                <?php if ($user->can('sites.manage')): ?><a href="<?= url('/painel/site-novo') ?>"><ion-icon name="add-outline"></ion-icon>Novo site</a><?php endif; ?></div></details>
        <?php else: ?><a class="cms-switch cms-switch--one" href="<?= url('/painel/dash') ?>" title="Início do painel"><?= $mark($context) ?><span><b><?= htmlspecialchars($context->name) ?></b><small><?= htmlspecialchars($context->kind) ?></small></span></a>
        <?php endif; ?>
        <?php if ($site): ?><a class="studio-store-card" href="<?= htmlspecialchars($address) ?>" target="_blank" title="<?= $shopOn ? 'Ver a loja' : 'Ver o site' ?>"><img src="<?= htmlspecialchars(\Source\Services\Shop\Site::asset((string)\Source\Services\Shop\Store::profile('brand.symbol'))) ?>" alt="" width="26" height="26"><span><?= $shopOn ? 'Ver a loja' : 'Ver o site' ?><small><?= htmlspecialchars($site->domains[0] ?? (string)parse_url(url(), PHP_URL_HOST)) ?></small></span><ion-icon name="open-outline"></ion-icon></a><?php endif; ?>
        <?php
        $menu = \Source\Support\PanelMenu::visible(static fn(string $permission): bool => $user->can($permission), $app);
        $drawMenu = static function (bool $fixed) use ($menu, $app): void {
            $section = '';
            foreach ($menu as $group):
                if ($group['fixed'] !== $fixed) continue;
                if ($group['section'] !== $section): $section = $group['section']; ?><small><?= $section ?></small><?php endif;
                if ($group['direct']): [$key, $href] = $group['items'][0]; ?>
            <a <?= $app === $key ? 'class="active" aria-current="page"' : '' ?> href="<?= url($href) ?>" title="<?= $group['label'] ?>"><ion-icon name="<?= $group['icon'] ?>" class="studio-nav-icon"></ion-icon><span><?= $group['label'] ?></span></a>
            <?php else: ?>
            <details class="studio-nav-group<?= $group['open'] ? ' current' : '' ?>" name="menu-do-painel" <?= $group['open'] ? 'open' : '' ?>><summary title="<?= $group['label'] ?>"><ion-icon name="<?= $group['icon'] ?>" class="studio-nav-icon"></ion-icon><span><?= $group['label'] ?></span><ion-icon name="chevron-down-outline" class="studio-nav-arrow"></ion-icon></summary><div>
                <?php foreach ($group['items'] as [$key, $href, $label]): ?><a <?= $app === $key ? 'class="active" aria-current="page"' : '' ?> href="<?= url($href) ?>"><?= $label ?></a><?php endforeach; ?>
            </div></details>
            <?php endif; endforeach;
        };
        ?>
        <nav class="studio-nav-v2" aria-label="Menu do painel"><?php $drawMenu(false); ?></nav>
        <nav class="studio-nav-v2 studio-nav-fixed" aria-label="Configurações do painel"><?php $drawMenu(true); ?></nav>
        <details class="studio-account"><summary title="Sua conta"><img src="<?= $user->photo() ? image($user->photo(), 160, 160) : themeStudio('/assets/images/avatar.jpg', 'default') ?>" alt="" width="34" height="34"><span><strong><?= htmlspecialchars($user->fullName()) ?></strong><small><?= htmlspecialchars((string)$user->email) ?></small></span><ion-icon name="chevron-expand-outline"></ion-icon></summary><div><a href="<?= url('/painel/user/' . $user->id) ?>"><ion-icon name="person-outline"></ion-icon>Minha conta</a><a href="<?= url('/painel/seguranca') ?>"><ion-icon name="lock-closed-outline"></ion-icon>Login em duas etapas</a><a href="<?= url('/painel/sair') ?>"><ion-icon name="log-out-outline"></ion-icon>Sair</a></div></details>
    </aside>
    <button class="studio-sidebar-backdrop" type="button" aria-label="Fechar menu"></button>
    <main class="studio-main" id="main-content" tabindex="-1">
        <header class="studio-topbar">
            <button class="studio-menu" type="button" aria-label="Abrir menu"><ion-icon name="apps-outline"></ion-icon></button>
            <button class="cms-here" type="button" title="Abrir o menu"><?= $mark(Sites::many() ? $site : $context) ?><b><?= htmlspecialchars((Sites::many() ? $site?->name : $context->name) ?? 'Todos os sites') ?></b></button>
            <form class="studio-global-search" action="<?= url('/painel/buscar') ?>" method="get"><ion-icon name="search-outline"></ion-icon><input name="q" value="<?= htmlspecialchars((string)($_GET['q'] ?? '')) ?>" placeholder="Buscar páginas, artigos, categorias ou usuários..." autocomplete="off"></form>
            <nav class="studio-header-actions" aria-label="Atalhos do painel">
                <button class="studio-theme-toggle" type="button" title="Alternar tema" aria-label="Ativar modo escuro" aria-pressed="false"><ion-icon name="moon-outline"></ion-icon></button>
                <a href="<?= htmlspecialchars($address) ?>" target="_blank" title="<?= $shopOn ? 'Ver a loja' : 'Ver o site' ?>"><ion-icon name="globe-outline"></ion-icon></a>
                <div class="studio-notifications">
                    <button class="studio-notification-toggle" type="button" title="Notificações" data-count="<?= url('/painel/notifications/count') ?>" data-list="<?= url('/painel/notifications/list') ?>"><ion-icon name="notifications-outline"></ion-icon><small data-empty>0</small></button>
                    <div class="studio-notification-panel"><header><span><strong>Notificações</strong><small>Atualizações do sistema</small></span><a href="<?= url('/painel/notifications') ?>">Gerenciar</a></header><div role="status" aria-live="polite"><p>Não há notificações.</p></div></div>
                </div>
                <?php $tenant=defined('CONF_TENANT_INFO')?CONF_TENANT_INFO:null; $headerPhoto=$user->photo()?image($user->photo(),160,160):themeStudio('/assets/images/avatar.jpg','default'); $headerRole=$user->accessRole(); ?>
                <div class="studio-header-profile" role="button" tabindex="0" aria-haspopup="menu" aria-expanded="false">
                    <img src="<?= $headerPhoto ?>" alt="<?= htmlspecialchars($user->fullName()) ?>">
                    <span><strong><?= htmlspecialchars($user->fullName()) ?></strong><small><?= htmlspecialchars($headerRole->name ?? 'Administrador') ?></small></span>
                    <ion-icon name="chevron-down-outline"></ion-icon>
                    <div class="studio-profile-menu" role="menu"><header><img src="<?= $headerPhoto ?>" alt=""><span><strong><?= htmlspecialchars($user->fullName()) ?></strong><small><?= htmlspecialchars((string)$user->email) ?></small></span></header><nav><a role="menuitem" href="<?= url('/painel/user/'.$user->id) ?>"><ion-icon name="person-outline"></ion-icon><span>Minha conta</span></a><a role="menuitem" href="<?= url('/painel/seguranca') ?>"><ion-icon name="lock-closed-outline"></ion-icon><span>Login em duas etapas</span></a><a role="menuitem" href="<?= $user->can('settings.manage')?url('/painel/settings'):url('/painel/user/'.$user->id.'#preferencias') ?>"><ion-icon name="options-outline"></ion-icon><span>Preferências</span></a><?php if ($tenant && $user->can('settings.manage') && \Source\Platform\Central::signupHost() !== ''): ?><a role="menuitem" href="<?= url('/painel/mensalidade') ?>"><ion-icon name="card-outline"></ion-icon><span>Mensalidade</span></a><?php endif; ?><a role="menuitem" class="danger" href="<?= url('/painel/sair') ?>"><ion-icon name="log-out-outline"></ion-icon><span>Sair</span></a></nav></div>
                </div>
            </nav>
        </header>
        <div class="studio-content"><?php if ($tenant && ($tenant->trialEndsOn || $tenant->lateSince)): ?><p class="studio-trial" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 16px;margin:0 0 16px;padding:10px 16px;border:1px solid var(<?= $tenant->lateSince ? '--studio-danger,#b42a2a' : '--cms-accent' ?>);border-radius:8px"><span><?= $tenant->lateSince ? 'A mensalidade está em atraso. Pague para a loja continuar no ar.' : 'Sua loja está em teste até <strong>' . date('d/m/Y', strtotime($tenant->trialEndsOn)) . '</strong>. Depois dessa data ela sai do ar, e nada é apagado.' ?></span><?php if ($user->can('settings.manage') && \Source\Platform\Central::signupHost() !== ''): ?><a href="<?= url('/painel/mensalidade') ?>"><strong>Ver mensalidade</strong></a><?php endif; ?></p><?php endif; ?><?php if ($app !== 'space' && $user->can('media.manage') && ($full = \Source\Services\Shop\PlanLimits::warning())): ?><p class="space-note"><span><?= htmlspecialchars($full) ?></span><a href="<?= url('/painel/espaco') ?>"><strong>Ver o espaço</strong></a></p><?php endif; ?><?= $this->section('content') ?></div>
        <footer class="studio-footer"><a href="<?= url('/painel/versions') ?>"><?= htmlspecialchars(cms('name')) ?> <?= htmlspecialchars($currentVersion ?? VERSION_STUDIO) ?></a><a class="cms-maker" href="<?= htmlspecialchars(cms('maker_url')) ?>" target="_blank" rel="noopener"><span>Feito pela</span><img class="light" src="<?= themeStudio('/assets/images/' . cms('maker_logo'), 'default') ?>" alt="<?= htmlspecialchars(cms('maker')) ?>" width="82" height="10"><img class="dark" src="<?= themeStudio('/assets/images/' . cms('maker_logo_dark'), 'default') ?>" alt="" width="82" height="10"></a></footer>
    </main>
</div>
<div class="studio-library-picker" id="studio-library-picker" data-library-url="<?= url('/painel/media/library') ?>" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="studio-library-title"><div class="studio-library-dialog"><header><div><small>BIBLIOTECA DE MÍDIA</small><h2 id="studio-library-title">Escolha uma imagem</h2></div><button type="button" data-library-close aria-label="Fechar"><ion-icon name="close-outline"></ion-icon></button></header><label class="studio-library-search"><ion-icon name="search-outline"></ion-icon><input type="search" placeholder="Buscar pelo nome do arquivo" data-library-search></label><div class="studio-library-grid" data-library-grid><p>Carregando imagens...</p></div><footer><span data-library-count></span><a class="studio-btn" href="<?= url('/painel/media') ?>" target="_blank"><ion-icon name="images-outline"></ion-icon>Abrir biblioteca completa</a></footer></div></div>
<div class="studio-notification-modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="studio-notification-modal-title">
    <div class="studio-notification-modal-card">
        <?= csrf_input() ?>
        <button class="studio-notification-modal-x" type="button" aria-label="Ler mais tarde"><ion-icon name="close-outline"></ion-icon></button>
        <i><ion-icon name="notifications-outline"></ion-icon></i>
        <small data-notification-date></small>
        <h2 id="studio-notification-modal-title" data-notification-title>Notificação</h2>
        <p data-notification-body></p>
        <div class="studio-notification-modal-actions">
            <button type="button" data-notification-later title="Ler mais tarde" aria-label="Ler mais tarde"><ion-icon name="time-outline"></ion-icon></button>
            <button type="button" class="danger" data-notification-delete title="Excluir notificação" aria-label="Excluir notificação"><ion-icon name="trash-outline"></ion-icon></button>
            <button type="button" class="primary" data-notification-open title="Ver conteúdo" aria-label="Ver conteúdo"><ion-icon name="arrow-forward-outline"></ion-icon></button>
        </div>
    </div>
</div>
<audio id="studio-notification-sound" preload="auto" src="<?= themeStudio('/assets/audio/notification.mp3', 'default') ?>"></audio>
<script type="module" src="<?= url('/container/shared/assets/ionicons/ionicons.esm.js') ?>"></script>
<script src="<?= themeStudio('/assets/studio.min.js', 'default') . '?v=' . filemtime($studioJs) ?>"></script>
<?php $editorJs=dirname(__DIR__).'/assets/js/editor.js'; ?>
<script type="module" src="<?= themeStudio('/assets/js/editor.js', 'default') . '?v=' . filemtime($editorJs) ?>"></script>
<script>
const studioThemeButton=document.querySelector('.studio-theme-toggle');
const studioApplyTheme=theme=>{document.documentElement.dataset.theme=theme;localStorage.setItem('studio-theme',theme);const dark=theme==='dark';studioThemeButton?.setAttribute('aria-pressed',String(dark));studioThemeButton?.setAttribute('aria-label',dark?'Ativar modo claro':'Ativar modo escuro');studioThemeButton?.querySelector('ion-icon')?.setAttribute('name',dark?'sunny-outline':'moon-outline')};
studioApplyTheme(localStorage.getItem('studio-theme')||'light');
studioThemeButton?.addEventListener('click',()=>studioApplyTheme(document.documentElement.dataset.theme==='dark'?'light':'dark'));
const studioMenuButton=document.querySelector('.studio-menu');
const studioIsMobile=()=>window.matchMedia('(max-width:1024px)').matches;
const studioSetMenuState=()=>studioMenuButton?.setAttribute('aria-expanded',studioIsMobile()?String(document.body.classList.contains('menu-open')):String(!document.body.classList.contains('menu-collapsed')));
if(!studioIsMobile()&&localStorage.getItem('studio-menu-collapsed')==='1')document.body.classList.add('menu-collapsed');
studioMenuButton?.addEventListener('click',()=>{if(studioIsMobile()){document.body.classList.toggle('menu-open')}else{document.body.classList.toggle('menu-collapsed');localStorage.setItem('studio-menu-collapsed',document.body.classList.contains('menu-collapsed')?'1':'0')}studioSetMenuState()});
document.querySelector('.studio-sidebar-backdrop')?.addEventListener('click',()=>{document.body.classList.remove('menu-open');studioSetMenuState()});
window.addEventListener('resize',()=>{if(!studioIsMobile())document.body.classList.remove('menu-open');studioSetMenuState()});
studioSetMenuState();
const studioNavGroups=[...document.querySelectorAll('.studio-nav-group')];
studioNavGroups.forEach(group=>{
    group.querySelector('summary').addEventListener('click',event=>{
        // Com o menu recolhido só há ícones: o clique abre o menu já no grupo escolhido.
        if(studioIsMobile()||!document.body.classList.contains('menu-collapsed'))return;
        event.preventDefault();group.open=true;studioMenuButton?.click();
    });
    // Navegadores antigos não conhecem o "name" do details, que deixa só um grupo aberto.
    group.addEventListener('toggle',()=>{if(group.open)studioNavGroups.forEach(other=>{if(other!==group)other.open=false})});
});
document.querySelector('.cms-here')?.addEventListener('click',()=>document.querySelector('.studio-menu').click());
const cmsSwitch=document.querySelector('details.cms-switch');
document.addEventListener('click',event=>{if(cmsSwitch?.open&&!cmsSwitch.contains(event.target))cmsSwitch.open=false});
document.addEventListener('keydown',event=>{if(event.key==='Escape'&&cmsSwitch?.open){cmsSwitch.open=false;cmsSwitch.querySelector('summary').focus()}});
const studioAccount=document.querySelector('.studio-account');
document.addEventListener('click',event=>{if(studioAccount?.open&&!studioAccount.contains(event.target))studioAccount.open=false});
document.addEventListener('keydown',event=>{if(event.key==='Escape'&&studioAccount?.open){studioAccount.open=false;studioAccount.querySelector('summary').focus()}});
document.querySelector('.studio-nav-v2 a.active')?.scrollIntoView({block:'nearest'});
const studioProfile=document.querySelector('.studio-header-profile');
const studioToggleProfile=()=>{const open=!studioProfile?.classList.contains('open');studioProfile?.classList.toggle('open',open);studioProfile?.setAttribute('aria-expanded',String(open))};
studioProfile?.addEventListener('click',e=>{if(!e.target.closest('a'))studioToggleProfile()});
studioProfile?.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();studioToggleProfile()}if(e.key==='Escape'){studioProfile.classList.remove('open');studioProfile.setAttribute('aria-expanded','false')}});
const studioNotifyButton=document.querySelector('.studio-notification-toggle');
const studioNotifyPanel=document.querySelector('.studio-notification-panel');
const studioNotifyModal=document.querySelector('.studio-notification-modal');
const studioNotifySound=document.getElementById('studio-notification-sound');
let studioLastNotificationCount=null;
let studioActiveNotification=null;
const studioHideNotifyModal=()=>{studioNotifyModal?.classList.remove('open');studioNotifyModal?.setAttribute('aria-hidden','true');studioActiveNotification=null};
const studioShowNotifyModal=item=>{studioActiveNotification=item;studioNotifyModal.querySelector('[data-notification-title]').textContent=item.title;studioNotifyModal.querySelector('[data-notification-body]').textContent=item.body||'Sem detalhes adicionais.';studioNotifyModal.querySelector('[data-notification-date]').textContent=item.created_at;studioNotifyModal.querySelector('i').className=item.severity||'info';studioNotifyModal.querySelector('[data-notification-open]').hidden=!item.content_url;studioNotifyModal.classList.add('open');studioNotifyModal.setAttribute('aria-hidden','false');studioNotifyPanel?.classList.remove('open');studioNotifyModal.querySelector('[data-notification-later]')?.focus()};
const studioNotifyAction=action=>{if(!studioActiveNotification)return;const form=new FormData();form.append('csrf',studioNotifyModal.querySelector('[name="csrf"]').value);form.append('action',action);fetch(studioActiveNotification.action_url,{method:'POST',body:form,headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json()).then(data=>{if(data.redirect){window.location.href=data.redirect;return}studioHideNotifyModal();studioLoadNotifyCount()}).catch(()=>{})};
const studioLoadNotifyCount=()=>studioNotifyButton&&fetch(studioNotifyButton.dataset.count,{headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json()).then(data=>{const nextCount=Number(data.count||0);const badge=studioNotifyButton.querySelector('small');badge.textContent=nextCount;badge.toggleAttribute('data-empty',!nextCount);if(studioLastNotificationCount!==null&&nextCount>studioLastNotificationCount){studioNotifySound?.play().catch(()=>{})}studioLastNotificationCount=nextCount}).catch(()=>{});
studioNotifyButton?.addEventListener('click',e=>{e.stopPropagation();studioNotifyPanel?.classList.toggle('open');if(!studioNotifyPanel?.classList.contains('open'))return;fetch(studioNotifyButton.dataset.list,{headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json()).then(data=>{const box=studioNotifyPanel.querySelector('div');box.innerHTML='';if(!data.notifications?.length){box.innerHTML='<p>Não há notificações.</p>';return}data.notifications.forEach(item=>{const button=document.createElement('button');button.type='button';button.className=`${item.view?'':'unread'} ${item.severity}`;button.innerHTML=`<ion-icon name="${item.severity==='warning'?'warning-outline':item.severity==='error'?'alert-circle-outline':'notifications-outline'}"></ion-icon><span><strong></strong><em></em><small></small></span>`;button.querySelector('strong').textContent=item.title;button.querySelector('em').textContent=item.body||'';button.querySelector('small').textContent=item.created_at;button.addEventListener('click',()=>studioShowNotifyModal(item));box.appendChild(button)})}).catch(()=>{})});
document.addEventListener('click',e=>{if(!e.target.closest('.studio-notifications'))studioNotifyPanel?.classList.remove('open');if(!e.target.closest('.studio-header-profile')){studioProfile?.classList.remove('open');studioProfile?.setAttribute('aria-expanded','false')}});
studioNotifyModal?.querySelector('[data-notification-later]')?.addEventListener('click',studioHideNotifyModal);
studioNotifyModal?.querySelector('.studio-notification-modal-x')?.addEventListener('click',studioHideNotifyModal);
studioNotifyModal?.querySelector('[data-notification-delete]')?.addEventListener('click',()=>studioNotifyAction('delete'));
studioNotifyModal?.querySelector('[data-notification-open]')?.addEventListener('click',()=>studioNotifyAction('open'));
studioNotifyModal?.addEventListener('click',e=>{if(e.target===studioNotifyModal)studioHideNotifyModal()});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&studioNotifyModal?.classList.contains('open'))studioHideNotifyModal()});
studioLoadNotifyCount();setInterval(studioLoadNotifyCount,50000);
document.querySelectorAll('[data-confirm-submit]').forEach(b=>b.addEventListener('click',e=>{if(!confirm(b.dataset.confirmSubmit))e.preventDefault()}));
const studioCepInputs=[...document.querySelectorAll('input[name="site_code"],input[name="code"]')].filter(input=>input.form?.querySelector('[name="street"],[name="site_street"]'));
studioCepInputs.forEach(input=>{let lastCep='';input.addEventListener('input',()=>{const digits=input.value.replace(/\D/g,'').slice(0,8);input.value=digits.length>5?digits.slice(0,5)+'-'+digits.slice(5):digits;if(digits.length!==8||digits===lastCep)return;lastCep=digits;input.setAttribute('aria-busy','true');fetch('https://viacep.com.br/ws/'+digits+'/json/').then(response=>response.ok?response.json():Promise.reject()).then(address=>{if(address.erro)throw new Error('CEP');const form=input.closest('form');const prefix=input.name==='site_code'?'site_':'';const values={street:address.logradouro,district:address.bairro,city:address.localidade,state:address.uf};Object.entries(values).forEach(([name,value])=>{const field=form?.querySelector('[name="'+prefix+name+'"]');if(field&&value)field.value=value});form?.querySelector('[name="'+prefix+'number"]')?.focus()}).catch(()=>{lastCep='';input.setCustomValidity('CEP não encontrado.');input.reportValidity();setTimeout(()=>input.setCustomValidity(''),2500)}).finally(()=>input.removeAttribute('aria-busy'))})});
const studioUserPhotoInput=document.querySelector('[data-user-photo-input]'),studioUserPhotoDrop=document.querySelector('[data-user-photo-drop]'),studioUserPhotoPreview=document.querySelector('[data-user-photo-preview]'),studioUserPhotoName=document.querySelector('[data-user-photo-name]'),studioUserPhotoRemove=document.querySelector('[data-user-photo-remove]');
const studioPreviewUserPhoto=file=>{if(!file)return;if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>3145728){studioUserPhotoInput.value='';studioUserPhotoName.textContent=file.size>3145728?'Arquivo maior que 3 MB':'Formato não permitido';studioUserPhotoDrop.classList.add('invalid');return}studioUserPhotoDrop.classList.remove('invalid');studioUserPhotoName.textContent=file.name+' · '+(file.size/1048576).toFixed(2)+' MB';studioUserPhotoPreview.src=URL.createObjectURL(file);if(studioUserPhotoRemove)studioUserPhotoRemove.checked=false};
studioUserPhotoInput?.addEventListener('change',()=>studioPreviewUserPhoto(studioUserPhotoInput.files[0]));['dragenter','dragover'].forEach(eventName=>studioUserPhotoDrop?.addEventListener(eventName,event=>{event.preventDefault();studioUserPhotoDrop.classList.add('dragging')}));['dragleave','drop'].forEach(eventName=>studioUserPhotoDrop?.addEventListener(eventName,event=>{event.preventDefault();studioUserPhotoDrop.classList.remove('dragging')}));studioUserPhotoDrop?.addEventListener('drop',event=>{const file=event.dataTransfer.files[0];if(!file)return;const transfer=new DataTransfer();transfer.items.add(file);studioUserPhotoInput.files=transfer.files;studioPreviewUserPhoto(file)});
</script>
<?= $this->section('scripts') ?>
</body>
</html>
