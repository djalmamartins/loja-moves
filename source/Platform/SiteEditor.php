<?php

declare(strict_types=1);

namespace Source\Platform;

/** Telas do painel da Moves que cuidam do site de vendas: o que ele mostra, quem se interessou e o histórico geral. */
trait SiteEditor
{
    public const LEADS = ['new' => ['Novo', 'busy'], 'talking' => ['Em conversa', 'pending'], 'won' => ['Virou cliente', 'active'], 'lost' => ['Sem interesse', '']];
    public const KINDS = ['store' => 'Quer uma loja', 'setup' => 'Quer a loja montada', 'partner' => 'Quer ser parceiro'];

    private function site(string $tab, bool $post): void
    {
        if (!isset(Content::TABS[$tab])) {
            $this->missing();
            return;
        }
        $content = Content::load($this->pdo);
        $draft = null;
        $error = null;
        if ($post) {
            try {
                $content[$tab] = Content::read($tab, $_POST);
                Content::save($this->pdo, $content, Content::TABS[$tab][0], $this->admin->email);
                $this->back("/site/{$tab}", 'Site atualizado.', 'success');
            } catch (PlatformException $exception) {
                // O que a pessoa escreveu volta para a tela, para corrigir sem digitar de novo.
                http_response_code(422);
                $error = $exception->getMessage() . ' Nada foi salvo ainda.';
                $draft = $_POST;
            }
        }
        $this->view('site', [
            'title' => 'Site de vendas', 'app' => 'site', 'tab' => $tab, 'values' => $content[$tab], 'draft' => $draft, 'error' => $error, 'site_url' => $this->siteUrl(),
            'plans' => $this->rows('SELECT id, name FROM plans WHERE active=1 ORDER BY price, name'), 'models' => Models::all(),
        ]);
    }

    /** Tudo o que já esteve no site. Voltar grava uma versão nova, então nada se perde. */
    private function versions(bool $post): void
    {
        if ($post) {
            $version = $this->rows('SELECT id, created_at FROM site_versions WHERE id=?', [(int)$this->input('version')])[0] ?? null;
            if (!$version) {
                $this->back('/site/versoes', 'Esta versão não existe mais.');
            }
            Content::save($this->pdo, Content::load($this->pdo, (int)$version->id), 'Volta para ' . date('d/m/Y H:i', strtotime($version->created_at)), $this->admin->email);
            $this->back('/site/versoes', 'O site voltou para a versão escolhida.', 'success');
        }
        $this->view('site-versions', ['title' => 'Versões do site', 'app' => 'site', 'tab' => 'versoes', 'site_url' => $this->siteUrl(), 'versions' => $this->rows('SELECT id, summary, actor, created_at FROM site_versions ORDER BY id DESC LIMIT 50')]);
    }

    private function leads(bool $post): void
    {
        $status = isset(self::LEADS[$this->query('situacao')]) ? $this->query('situacao') : '';
        $kind = isset(self::KINDS[$this->query('tipo')]) ? $this->query('tipo') : '';
        $here = '/interessados' . (($query = http_build_query(array_filter(['tipo' => $kind, 'situacao' => $status]))) !== '' ? "?{$query}" : '');
        if ($post) {
            $id = (int)$this->input('lead');
            if ($this->input('action') === 'delete') {
                $this->write('DELETE FROM leads WHERE id=?', [$id]);
                $this->back($here, 'Contato apagado.', 'success');
            }
            if (!isset(self::LEADS[$this->input('status')])) {
                $this->back($here, 'Escolha a situação.');
            }
            $this->write('UPDATE leads SET status=?, note=?, actor=?, updated_at=NOW() WHERE id=?', [$this->input('status'), mb_substr(trim($this->input('note')), 0, 1000) ?: null, $this->admin->email, $id]);
            $this->back($here, 'Contato salvo.', 'success');
        }
        $where = array_filter(['kind=?' => $kind, 'status=?' => $status]);
        $sql = $where ? ' WHERE ' . implode(' AND ', array_keys($where)) : '';
        $total = (int)$this->rows("SELECT COUNT(*) total FROM leads{$sql}", array_values($where))[0]->total;
        $pages = max(1, (int)ceil($total / self::PAGE));
        $page = min($pages, max(1, (int)$this->query('pagina')));
        $this->view('leads', [
            'title' => 'Interessados', 'app' => 'leads', 'status' => $status, 'kind' => $kind, 'here' => $here, 'total' => $total, 'page' => $page, 'pages' => $pages, 'site_url' => $this->siteUrl(),
            'counts' => array_column($this->rows('SELECT status, COUNT(*) total FROM leads GROUP BY status'), 'total', 'status'),
            'leads' => $this->rows("SELECT * FROM leads{$sql} ORDER BY id DESC LIMIT " . self::PAGE . ' OFFSET ' . ($page - 1) * self::PAGE, array_values($where)),
        ]);
    }

    /** O que mudou em qualquer loja e no site, da mais nova para a mais antiga. */
    private function history(): void
    {
        $this->view('history', ['title' => 'Histórico', 'app' => 'history', 'events' => $this->rows(
            "SELECT t.slug, t.name, e.event, e.detail, e.actor, e.created_at FROM tenant_events e JOIN tenants t ON t.id=e.tenant_id
             UNION ALL SELECT NULL, 'Site de vendas', 'site', v.summary, v.actor, v.created_at FROM site_versions v ORDER BY created_at DESC LIMIT 100",
        )]);
    }

    /** Dados de quem se interessou, para abrir a loja dele sem digitar de novo. @return array<string,string> */
    private function fromLead(): array
    {
        $lead = $this->rows('SELECT email, model, plan FROM leads WHERE id=?', [(int)$this->query('interessado')])[0] ?? null;
        $plan = $lead ? $this->rows('SELECT id FROM plans WHERE name=?', [(string)preg_replace('/, anual$/', '', (string)$lead->plan)])[0]->id ?? '' : '';
        return $lead ? ['email' => $lead->email, 'model' => (string)$lead->model, 'plan' => (string)$plan] : [];
    }

    private function siteUrl(): string
    {
        return Central::siteHost() === '' ? '' : Env::get('PLATFORM_SCHEME', 'https') . '://' . Central::siteHost() . strstr((string)$_SERVER['HTTP_HOST'], ':');
    }
}
