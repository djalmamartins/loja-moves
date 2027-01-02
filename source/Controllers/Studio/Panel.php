<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Db;
use Source\Services\Shop\ShopException;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;
use Source\Support\Audit;
use Source\Support\Pager;

/** O próprio painel: sites, módulos de cada um e histórico. */
class Panel extends Studio
{
    /** Troca o site aberto. Quem trocou no meio de uma tela volta para ela, se o módulo existir no outro site. */
    public function change(?array $data): void
    {
        $this->guard();
        $this->respond($data ?? [], static function () use ($data): array {
            Sites::use((int)($data['site'] ?? 0));
            $_SESSION['studioSite'] = Sites::id();
            $back = is_string($data['back'] ?? null) && preg_match('~^/painel(/[a-z0-9/-]*)?$~', $data['back']) ? $data['back'] : '/painel/dash';
            // Um item aberto pode não existir no outro site: volta para a lista, não para o item.
            $slug = Modules::owner($back, 'painel');
            return ['redirect' => url($slug && Modules::on($slug) ? Modules::get($slug)['menu'][0][1] : ($slug ? '/painel/dash' : preg_replace('~/\d+$~', '', $back)))];
        });
    }

    public function sites(?array $data): void
    {
        $user = $this->guard('sites.manage');
        $counts = array_map(static fn(object $site): int => count(Modules::enabled($site->id)), Sites::all());
        echo $this->view->render('components/sites/home', $this->viewData('Sites deste painel', 'sites', $user, ['sites' => Sites::all(), 'counts' => $counts]));
    }

    public function site(?array $data): void
    {
        $user = $this->guard('sites.manage');
        $id = (int)($data['id'] ?? 0) ?: null;
        $site = $id ? Sites::find($id) : null;
        if ($id && !$site) {
            redirect('/painel/sites');
        }
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data, $id, $site): array {
                $saved = Sites::save($id, $data);
                if (!$site) {
                    Modules::replace(Sites::find($saved), Modules::config('modelos')[$data['template'] ?? ''] ?? []);
                    Sites::use($saved);
                    $_SESSION['studioSite'] = $saved;
                }
                Audit::record($site ? 'update' : 'create', 'sites', $saved, $site ? ['name' => $site->name, 'enabled' => $site->enabled] : [], ['name' => Sites::find($saved)->name, 'enabled' => Sites::find($saved)->enabled]);
                $this->message->success($site ? 'Site salvo.' : 'Site cadastrado. Agora escolha os módulos dele.')->flash();
                return ['redirect' => url($site ? '/painel/sites' : '/painel/modulos')];
            });
            return;
        }
        echo $this->view->render('components/sites/form', $this->viewData($site ? $site->name : 'Novo site', 'sites', $user, ['site' => $site, 'templates' => array_keys(Modules::config('modelos'))]));
    }

    public function modules(?array $data): void
    {
        $user = $this->guard('sites.manage');
        $site = Sites::context();
        if (!empty($data['action'])) {
            $this->respond($data, function () use ($data): array {
                $site = Sites::find((int)($data['site'] ?? 0)) ?? throw new ShopException('Site não encontrado.');
                $before = Modules::enabled($site->id);
                $names = static fn(array $slugs): string => implode(', ', array_map(static fn(string $s): string => Modules::get($s)['nome'], $slugs));
                switch ($data['action']) {
                    case 'set':
                        $on = !empty($data['on']);
                        $changed = Modules::set($site, (string)($data['module'] ?? ''), $on);
                        $text = $changed ? $names($changed) . (count($changed) > 1 ? ($on ? ' ligados' : ' desligados') : ($on ? ' ligado' : ' desligado')) . " em {$site->name}." : 'Nada mudou.';
                        break;
                    case 'template':
                        Modules::replace($site, Modules::config('modelos')[(string)($data['template'] ?? '')] ?? throw new ShopException('Escolha um modelo.'));
                        $text = "Modelo \"{$data['template']}\" aplicado em {$site->name}.";
                        break;
                    case 'undo':
                        $saved = $_SESSION['studioModulesUndo'] ?? null;
                        if (!is_array($saved) || $saved['site'] !== $site->id) {
                            throw new ShopException('Não há o que desfazer.');
                        }
                        Modules::replace($site, $saved['modules']);
                        $text = 'Mudança desfeita.';
                        break;
                    default:
                        throw new ShopException('Ação desconhecida.');
                }
                unset($_SESSION['studioModulesUndo']);
                if ($data['action'] !== 'undo' && $before !== Modules::enabled($site->id)) {
                    $_SESSION['studioModulesUndo'] = ['site' => $site->id, 'modules' => $before, 'text' => $text];
                } else {
                    $this->message->success($text)->flash();
                }
                return ['reload' => true];
            });
            return;
        }
        $undo = $_SESSION['studioModulesUndo'] ?? null;
        $compare = isset($_GET['comparar']) && Sites::many();
        echo $this->view->render($compare ? 'components/sites/compare' : 'components/sites/modules', $this->viewData('Módulos', 'modulos', $user, [
            'site' => $site, 'sites' => Sites::all(), 'parts' => Modules::config('partes'), 'modules' => Modules::config('modulos'), 'templates' => array_keys(Modules::config('modelos')),
            'undo' => is_array($undo) && ($compare || $undo['site'] === $site->id) ? $undo : null,
        ]));
    }

    public function history(?array $data): void
    {
        $user = $this->guard('audit.view');
        $pager = new Pager(url('/painel/historico/p/') . 'page');
        $pager->pager((int)Db::value('SELECT COUNT(*) FROM system_audit_logs'), 30, max(1, (int)($data['page'] ?? 1)));
        echo $this->view->render('components/sites/history', $this->viewData('Histórico', 'history', $user, [
            'rows' => Db::all("SELECT l.*, CONCAT(u.first_name,' ',u.last_name) person FROM system_audit_logs l LEFT JOIN users u ON u.id=l.users_id ORDER BY l.id DESC LIMIT " . (int)$pager->limit() . ' OFFSET ' . (int)$pager->offset()),
            'paginator' => $pager->render(),
        ]));
    }
}
