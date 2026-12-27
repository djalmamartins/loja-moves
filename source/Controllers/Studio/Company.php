<?php

declare(strict_types=1);

namespace Source\Controllers\Studio;

use MovesCode\MeuComercial;
use MovesCode\MeuNegocio;
use MovesCode\MeuRh;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Shop\Db;
use Source\Services\Sites\Modules;
use Source\Services\Sites\Sites;
use Source\Support\Audit;

/**
 * Meu Negócio, Meu Comercial e Meu RH dentro do CMS.
 *
 * Cada site é um dono separado ("site:ID"): os dados de um nunca aparecem no outro.
 */
class Company extends Studio
{
    public function finance(): void
    {
        $user = $this->guard('finance.view');
        $screen = new MeuNegocio\Screen(self::business($user), url('/painel/negocio'), $user->can('finance.manage'), csrf_verify(...), csrf_input());
        if ($file = $screen->download($_GET)) {
            $this->send($file['name'], $file['mime'], $file['body'] ?? null, $file['path'] ?? null);
            return;
        }
        $this->show($screen, 'Meu Negócio', 'negocio', $user);
    }

    public function commercial(): void
    {
        $user = $this->guard('crm.view');
        $team = [];
        foreach ((new User())->find('level >= 2')->order('first_name')->fetch(true) ?: [] as $person) {
            if ($person->can('crm.view')) {
                $team[(int)$person->id] = $person->fullName();
            }
        }
        $manage = $user->can('crm.manage');
        $viewer = new MeuComercial\Viewer((int)$user->id, $team, canEdit: $manage, canManage: $manage, seesAll: $manage);
        $crm = new MeuComercial\Crm(Connect::getInstance(), self::owner(), Sites::context()->name, $viewer, new MeuComercial\Options(
            audit: static fn(string $action, string $table, string $uuid, array $data) => Audit::record($action, $table, $uuid, [], $data),
        ));
        $this->show(new MeuComercial\Screen($crm, url('/painel/comercial'), csrf_verify(...), csrf_input()), 'Meu Comercial', 'comercial', $user, MeuComercial\Screen::js());
    }

    public function people(): void
    {
        $user = $this->guard('hr.view');
        $team = self::team($user, Modules::on('negocio') ? static fn(): array => MeuRh\PayrollSource::duplicates(self::business($user)) : null);
        $screen = new MeuRh\Screen($team, url('/painel/rh'), $user->can('hr.manage'), $user->can('hr.pay'), csrf_verify(...), csrf_input());
        if (($_GET['formato'] ?? '') === 'csv' && ($csv = $screen->csv($_GET)) !== null) {
            $this->send('equipe.csv', 'text/csv; charset=utf-8', $csv);
            return;
        }
        $this->show($screen, 'Meu RH', 'rh', $user);
    }

    /** Resumo do mês para o Início. @return array{in:int,out:int} em centavos, já pagos e recebidos */
    public static function summary(User $user): array
    {
        $month = self::business($user)->month(date('Y-m'));
        return ['in' => (int)$month['in_paid'], 'out' => (int)$month['out_paid']];
    }

    private static function owner(): string
    {
        return 'site:' . Sites::context()->id;
    }

    private static function business(User $user): MeuNegocio\Business
    {
        // Os totais da equipe entram nas despesas, sem nomes. Só quando o Meu RH está ligado neste site.
        $payroll = Modules::on('rh') ? new MeuRh\PayrollSource(self::team($user)) : null;
        return new MeuNegocio\Business(Connect::getInstance(), self::owner(), Sites::context()->name, new MeuNegocio\Options(
            sources: $payroll ? [$payroll] : [],
            audit: static fn(string $action, string $table, string $uuid, ?array $before, ?array $after) => Audit::record($action, $table, $uuid, $before, $after),
            storage: dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . '/private/meu-negocio/' . Sites::context()->id,
            reserveHints: $payroll ? $payroll->reserveHint(...) : null,
        ), (int)$user->id);
    }

    private static function team(User $user, ?\Closure $duplicates = null): MeuRh\Team
    {
        $key = (string)getenv('APP_KEY');
        return new MeuRh\Team(Connect::getInstance(), self::owner(), Sites::context()->name, new MeuRh\Options(
            cpfKey: $key === '' ? null : hash_hmac('sha256', 'meu-rh', $key, true),
            duplicates: $duplicates,
            audit: static fn(string $action, string $table, string $id, array $info) => Audit::record($action, $table, $id, null, $info),
        ), (int)$user->id);
    }

    private function show(object $screen, string $title, string $app, User $user, string $script = ''): void
    {
        $body = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $answer = $screen instanceof MeuNegocio\Screen ? $screen->post($_GET, $_POST, $_FILES) : $screen->post($_GET, $_POST);
            if ($answer['message'] !== null) {
                $this->message->{$answer['ok'] ? 'success' : 'warning'}($answer['message'])->flash();
            }
            if ($answer['redirect'] !== null) {
                header('Location: ' . $answer['redirect'], true, 303);
                return;
            }
            http_response_code($answer['ok'] ? 200 : 422);
            $body = $answer['html'];
        }
        header('Cache-Control: private, no-store');
        echo $this->view->render('components/sites/company', $this->viewData($title, $app, $user, ['body' => $body ?? $screen->html($_GET), 'css' => $screen::css(), 'script' => $script]));
    }

    private function send(string $name, string $mime, ?string $body, ?string $path = null): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header("Content-Type: {$mime}");
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^\w.-]+/', '-', $name) . '"');
        $path === null ? print $body : readfile($path);
        ob_start();
    }
}
