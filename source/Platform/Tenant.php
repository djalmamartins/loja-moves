<?php

declare(strict_types=1);

namespace Source\Platform;

/** Uma loja da plataforma, com o que ela precisa para abrir. */
final class Tenant
{
    public const CREATING = 'creating';
    public const ACTIVE = 'active';
    public const SUSPENDED = 'suspended';

    public function __construct(
        public readonly int $id,
        public readonly string $slug,
        public readonly string $name,
        public readonly string $status,
        public readonly string $profile,
        public readonly string $database,
        public readonly string $user,
        private readonly string $sealedPassword,
        private readonly string $sealedKey,
        public readonly string $domain,
        /** Último dia do teste, ou nulo quando a loja não está em teste. */
        public readonly ?string $trialEndsOn = null,
        public readonly ?string $lateSince = null,
        /** Limites do plano; nulo não limita. */
        public readonly ?int $maxProducts = null,
        public readonly ?int $maxTeam = null,
        public readonly ?string $paidUntil = null,
        /** Usos da IA por mês em cada recurso. Sem plano, vazio. @var array<string,int> */
        public readonly array $ai = [],
        /** Espaço em disco do plano mais o contratado à parte, em MB; nulo não limita. */
        public readonly ?int $maxSpace = null,
        /** Quanto a loja ocupava na última medição, em bytes. */
        public readonly int $spaceUsed = 0,
    ) {
    }

    public static function fromRow(object $row): self
    {
        return new self((int)$row->id, $row->slug, $row->name, $row->status, $row->profile, $row->db_name, $row->db_user, $row->db_pass, $row->app_key, (string)$row->domain, $row->trial_ends_on ?? null, $row->late_since ?? null, isset($row->max_products) ? (int)$row->max_products : null, isset($row->max_team) ? (int)$row->max_team : null, $row->paid_until ?? null, isset($row->ai_products) ? ['product' => (int)$row->ai_products, 'chat' => (int)$row->ai_chats] : [], Disk::limit($row->max_space ?? null, $row->extra_space ?? 0, $row->gift_space ?? 0), (int)($row->space_used ?? 0));
    }

    public function password(): string
    {
        return Vault::open($this->sealedPassword);
    }

    public function appKey(): string
    {
        return Vault::open($this->sealedKey);
    }

    public function url(): string
    {
        return Env::get('PLATFORM_SCHEME', 'https') . '://' . $this->domain;
    }

    /** Pasta dos arquivos da loja, a partir da raiz do projeto. */
    public function storage(): string
    {
        return "storage/lojas/{$this->slug}";
    }
}
