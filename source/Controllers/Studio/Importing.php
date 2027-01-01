<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use Source\Services\Shop\Csv;
use Source\Services\Shop\Db;
use Source\Services\Shop\Import\Formats;
use Source\Services\Shop\Import\Imports;
use Source\Services\Shop\Import\Sheet;
use Source\Services\Shop\ShopException;
use Source\Support\Access as AccessControl;
use Source\Support\Audit;

/** Trazer produtos e contatos de outra plataforma: envio da planilha, conferência, andamento e volta atrás. */
class Importing extends Shop
{
    private const PAGE = '/painel/loja/importar';
    private const FILTERS = ['' => 'Todos', 'novos' => 'Novos', 'existentes' => 'Já na loja', 'avisos' => 'Com aviso', 'erros' => 'Com erro', 'entraram' => 'Entraram', 'fora' => 'De fora'];

    public function index(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        echo $this->view->render('components/loja/imports', $this->viewData('Trazer de outra loja', 'loja-importar', $user, ['history' => Imports::history(), 'contacts' => AccessControl::can('shop.marketing', $user)]));
    }

    /** Recebe o arquivo aos poucos e responde em JSON; "problem" traz o que a pessoa precisa saber. */
    public function upload(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        $data = (array)$data;
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!csrf_verify($data)) {
            echo json_encode(['problem' => 'Sua sessão expirou. Atualize a página e escolha o arquivo de novo.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        // Ler uma planilha grande demora: solta a sessão para o resto do painel não esperar.
        session_write_close();
        $text = static fn(string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';
        try {
            $answer = match ($text('action')) {
                'start' => ['token' => Imports::start((int)$user->id, $text('name'), (int)$text('size'))],
                'piece' => ['received' => Imports::piece((int)$user->id, $text('token'), (int)$text('offset'), $this->piece())],
                'open' => ['go' => url(self::PAGE . '/' . $this->open($user, $text('token'), $text('name'), $text('kind')))],
                default => ['problem' => 'Pedido desconhecido.'],
            };
        } catch (ShopException $exception) {
            $answer = ['problem' => $exception->getMessage()];
        }
        echo json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function open(object $user, string $token, string $name, string $kind): int
    {
        if ($kind === 'contacts' && !AccessControl::can('shop.marketing', $user)) {
            throw new ShopException('Seu acesso não permite trazer contatos.');
        }
        $id = Imports::open((int)$user->id, $token, $name, $kind);
        Audit::record('create', 'shop_imports', $id, [], ['arquivo' => mb_substr(basename($name), 0, 120), 'tipo' => $kind]);
        return $id;
    }

    /** Pedaço que chegou cortado conta como vazio, e o navegador manda de novo. */
    private function piece(): string
    {
        $file = $_FILES['piece'] ?? null;
        if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || $file['size'] > Imports::PIECE) {
            return '';
        }
        return (string)file_get_contents($file['tmp_name']);
    }

    public function review(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        $id = (int)($data['id'] ?? 0);
        $import = $this->opened($id, $user);
        if (!empty($data['action'])) {
            $this->respond($data, fn(): array => $this->act($id, $data, $user));
            return;
        }
        if (isset($_GET['andamento'])) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(['status' => $import->status] + (array)Imports::progress($import), JSON_THROW_ON_ERROR);
            return;
        }
        $filter = is_string($_GET['ver'] ?? null) && isset(self::FILTERS[$_GET['ver']]) ? $_GET['ver'] : '';
        $ready = $import->status === 'review';
        $where = 'import_id=:i' . match ($filter) {
            'novos' => " AND state<>'blocked' AND known_id IS NULL", 'existentes' => " AND state<>'blocked' AND known_id IS NOT NULL", 'avisos' => " AND warned=1 AND state<>'blocked'",
            'erros' => " AND state IN ('blocked','failed')", 'entraram' => " AND state='done'", 'fora' => " AND state IN ('skipped','kept')", default => '',
        };
        $pager = $this->pagination(self::PAGE . "/{$id}", (int)Db::value("SELECT COUNT(*) FROM shop_import_items WHERE {$where}", ['i' => $id]));
        $missing = $ready ? Imports::missing($import) : [];
        echo $this->view->render('components/loja/import', $this->viewData('Trazer de outra loja', 'loja-importar', $user, [
            'import' => $import, 'missing' => $missing, 'summary' => $ready && !$missing ? Imports::summary($import) : null, 'problems' => $ready ? Imports::problems($id) : [],
            'progress' => Imports::progress($import), 'drafts' => $import->status === 'done' && $import->kind === 'products' ? Imports::drafts($id) : 0,
            'items' => Db::all("SELECT * FROM shop_import_items WHERE {$where} ORDER BY id LIMIT 20 OFFSET " . $pager->offset(), ['i' => $id]), 'pager' => $pager, 'filter' => $filter,
            'filters' => array_diff_key(self::FILTERS, array_flip($ready ? ['entraram', 'fora'] : ['novos', 'existentes'])),
        ]));
    }

    private function act(int $id, array $data, object $user): array
    {
        $back = ['redirect' => url(self::PAGE . "/{$id}")];
        $action = (string)$data['action'];
        switch ($action) {
            case 'map':
                Imports::remap($id, (array)($data['map'] ?? []), $this->text($data, 'platform', 20), $this->text($data, 'weight_unit', 5));
                $this->message->success('Planilha lida de novo com estas colunas.')->flash();
                return $back;
            case 'run':
                Imports::run($id, $data, (int)$user->id);
                break;
            case 'stop':
                Imports::stop($id);
                $this->message->success('Importação parada. O que já entrou continua na loja.')->flash();
                break;
            case 'resume':
                Imports::queue($id);
                return $back;
            case 'retry':
                Imports::retry($id);
                break;
            case 'publish':
                $count = Imports::publish($id);
                $this->message->success($count === 1 ? '1 produto à venda.' : "{$count} produtos à venda.")->flash();
                break;
            case 'undo':
                Imports::undo($id);
                break;
            case 'discard':
                Imports::discard($id);
                $back = ['redirect' => url(self::PAGE)];
                break;
            default:
                throw new ShopException('Ação desconhecida.');
        }
        Audit::record($action === 'discard' ? 'delete' : 'update', 'shop_imports', $id, [], ['ação' => $action]);
        return $back;
    }

    public function report(?array $data): void
    {
        $user = $this->guard('shop.catalog');
        $import = $this->opened((int)($data['id'] ?? 0), $user);
        Csv::send("importacao-{$import->id}-avisos.csv", Imports::report((int)$import->id));
    }

    public function templateSheet(): void
    {
        $this->guard('shop.catalog');
        $content = Sheet::xlsxFile(Formats::template());
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="modelo-de-produtos.xlsx"');
        header('Content-Length: ' . strlen($content));
        echo $content;
    }

    public function templateText(): void
    {
        $this->guard('shop.catalog');
        Csv::send('modelo-de-produtos.csv', Formats::template());
    }

    private function opened(int $id, object $user): object
    {
        $import = Imports::find($id);
        if (!$import) {
            redirect(self::PAGE);
        }
        if ($import->kind === 'contacts' && !AccessControl::can('shop.marketing', $user)) {
            redirect('/painel/ops/403');
        }
        return $import;
    }
}
