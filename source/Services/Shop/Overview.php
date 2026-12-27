<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Models\Auth;
use Source\Models\Report\Access;
use Source\Services\Sites\Sites;
use Source\Support\Access as Permissions;

/**
 * Visão geral do Início: vendas, pedidos, visitas e conversão de um período contra o anterior.
 *
 * A data de início fica guardada em overview.since. Ela só muda o que esta tela soma: nenhum pedido ou visita é apagado.
 */
final class Overview
{
    public const PERIODS = ['7' => '7 dias', '30' => '30 dias', '90' => '90 dias', 'mes' => 'Este mês'];

    private function __construct(
        public readonly SalesReport $report,
        /** Escolhida na tela: vale para tudo. */
        public readonly ?\DateTimeImmutable $since,
        /** Primeiro dia com visitas somadas: a data escolhida ou o começo da contagem, o que vier depois. */
        public readonly ?\DateTimeImmutable $counting,
    ) {
    }

    public static function read(string $period, ?\DateTimeImmutable $today = null): self
    {
        $since = self::day(Store::setting('overview.since'));
        $first = self::day((string)Db::value('SELECT DATE(MIN(created_at)) FROM report_access WHERE ' . self::site()));
        return new self(SalesReport::read(['periodo' => isset(self::PERIODS[$period]) ? $period : '30'], $today), $since, $first ? max($first, $since ?? $first) : null);
    }

    /**
     * Cada número com o do período anterior. O anterior é null quando a contagem ainda não cobria todos os dias dele.
     *
     * @return array<string,array{0:int|float|null,1:int|float|null}> vendas em centavos; conversão em %
     */
    public function numbers(): array
    {
        $before = $this->report->previous();
        $now = $this->report->since($this->since)?->totals();
        $then = !$this->since || $before->from >= $this->since ? $before->totals() : null;
        $covered = $this->counting && $before->from >= $this->counting;
        $visits = $this->visits($this->report);
        $visitsBefore = $covered ? $this->visits($before) : null;
        return [
            'sales' => [$now['sales'] ?? 0, $then['sales'] ?? null],
            'orders' => [$now['orders'] ?? 0, $then['orders'] ?? null],
            'visits' => [$visits, $visitsBefore],
            'conversion' => [$this->conversion($this->report, $visits), $covered ? $this->conversion($before, $visitsBefore) : null],
        ];
    }

    /** De cada 100 visitas, quantas viraram pedido pago. Só conta pedido da loja, nos mesmos dias em que há visitas contadas. */
    private function conversion(SalesReport $report, int $visits): ?float
    {
        return $visits ? round(($report->since($this->counting, 'site')?->totals()['orders'] ?? 0) / $visits * 100, 1) : null;
    }

    private function visits(SalesReport $report): int
    {
        return array_sum($this->daily($report));
    }

    /** @return array<string,int> visitas por dia, com os vazios zerados */
    public function daily(?SalesReport $report = null): array
    {
        $report ??= $this->report;
        $days = [];
        for ($day = $report->from; $day <= $report->to; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = 0;
        }
        $rows = $this->counting ? Db::all(
            'SELECT DATE(created_at) day, SUM(views) total FROM report_access WHERE created_at>=:from AND created_at<:until AND ' . self::site() . ' GROUP BY day',
            ['from' => max($report->from, $this->counting)->format('Y-m-d'), 'until' => $report->to->modify('+1 day')->format('Y-m-d')]
        ) : [];
        foreach ($rows as $row) {
            $days[$row->day] = (int)$row->total;
        }
        return $days;
    }

    /** @return array<string,int> centavos por dia */
    public function sales(): array
    {
        $points = array_fill_keys(array_keys($this->report->series()['points']), 0);
        return array_replace($points, $this->report->since($this->since)?->series()['points'] ?? []);
    }

    /** Dia em que robôs e a equipe deixaram de contar, quando há números de antes dele nesta tela. */
    public function cleaned(): ?\DateTimeImmutable
    {
        $day = self::day(Store::setting('visits.clean_since'));
        return $day && $this->counting && $this->counting < $day ? $day : null;
    }

    /** Vazio volta a somar tudo. */
    public static function start(string $date): void
    {
        $day = self::day($date);
        if ($date !== '' && (!$day || $day > new \DateTimeImmutable())) {
            throw new ShopException('Escolha uma data até hoje.');
        }
        Store::set('overview.since', $day ? $day->format('Y-m-d') : '');
    }

    /** Uma visita à loja. Robôs conhecidos e quem está conectado com acesso ao painel não contam. */
    public static function visit(): void
    {
        if (!self::customer()) {
            return;
        }
        if (Store::setting('visits.clean_since') === null) {
            Store::set('visits.clean_since', date('Y-m-d'));
        }
        (new Access())->report();
    }

    public static function customer(): bool
    {
        return !Searches::bot() && !Permissions::can('studio.access', Auth::user());
    }

    /** As visitas são de cada site; com todos abertos, somam. Só leva um número do código. */
    private static function site(): string
    {
        return Sites::id() === Sites::ALL ? '1=1' : 'site_id=' . Sites::id();
    }

    private static function day(?string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$value);
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
