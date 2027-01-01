<?php

declare(strict_types=1);

namespace Source\Platform;

use PDO;

/**
 * Página pública em que o lojista cria a própria loja, no endereço de PLATFORM_SIGNUP_HOST.
 *
 * Só anota o cadastro: quem manda o e-mail e cria a loja é "moveshop.php atender". Não usa sessão nem cookie; quem
 * recebeu o e-mail é reconhecido pelo código dele.
 */
final class Signup extends Site
{
    private object $settings;

    protected function connect(): PDO
    {
        return Central::signup();
    }

    protected function route(string $path, bool $post): void
    {
        $this->settings = $this->rows('SELECT * FROM platform_settings')[0];
        if (preg_match('~^/(confirmar|loja)/([0-9a-f]{64})(/estado)?$~D', $path, $match)) {
            $row = $this->rows('SELECT *, (created_at<DATE_SUB(NOW(), INTERVAL 1 DAY)) late FROM signups WHERE code=?', [hash('sha256', $match[2])])[0] ?? null;
            if (!$row || ($row->status === 'waiting' && $row->late)) {
                $this->say(404, 'Este link não vale mais', 'Ele dura 24 horas e só funciona o do último e-mail.', true);
            } elseif (!empty($match[3])) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['status' => $row->status]);
            } elseif ($row->status === 'waiting') {
                $match[1] === 'confirmar' ? $this->confirm($row, $match[2], $post) : $this->go("/confirmar/{$match[2]}");
            } else {
                $match[1] === 'loja' ? $this->progress($row) : $this->go("/loja/{$match[2]}");
            }
            return;
        }
        match ($path) {
            '/' => $this->form($post),
            '/enviado' => $this->say(200, 'Olhe o seu e-mail', 'Mandamos um link para confirmar o cadastro. Ele chega em poucos minutos e vale por 24 horas. Confira também a caixa de spam.'),
            '/endereco' => $this->address(),
            default => $this->say(404, 'Página não encontrada', 'O endereço mudou ou foi digitado errado.', true),
        };
    }

    /** Aberto pela Moves e com tudo de que o cadastro depende? */
    private function open(): bool
    {
        return $this->settings->signup_open && !self::missing($this->settings);
    }

    /** O que falta para abrir o cadastro. O painel da Moves mostra a mesma lista. @return list<string> */
    public static function missing(object $settings): array
    {
        return array_keys(array_filter([
            'PLATFORM_SIGNUP_HOST no .env, o endereço da página de cadastro' => Central::signupHost() === '',
            'PLATFORM_STORES_DOMAIN no .env, o domínio em que as lojas nascem' => Tenants::host(Env::get('PLATFORM_STORES_DOMAIN')) === '',
            'PLATFORM_MAIL_HOST e PLATFORM_MAIL_FROM no .env, para enviar os e-mails' => !Mailer::ready(),
            'os dias de teste' => !$settings->trial_days, 'o contato para quem quiser contratar' => !$settings->contact,
            'os termos de uso' => !$settings->terms_url, 'a política de privacidade' => !$settings->privacy_url,
        ]));
    }

    private function form(bool $post): void
    {
        if (!$this->open()) {
            $this->say(503, 'O cadastro está fechado', 'Ainda não é possível criar uma loja por aqui.');
            return;
        }
        $form = ['layout' => $this->query('layout'), 'plan' => $this->query('plano')];
        $error = null;
        if ($post) {
            foreach (['name', 'slug', 'email', 'cpf', 'layout', 'plan', 'terms', 'site'] as $field) {
                $form[$field] = trim($this->input($field));
            }
            try {
                $this->store($form);
                $this->go('/enviado');
            } catch (PlatformException $exception) {
                http_response_code(422);
                $error = $exception->getMessage();
            }
        }
        $this->screen('public', 'signup', ['title' => 'Crie sua loja', 'wide' => true, 'form' => $form, 'error' => $error, 'models' => Models::all(), 'plans' => $this->plans()] + $this->common());
    }

    /** @param array<string,string> $form */
    private function store(array $form): void
    {
        // Campo que ninguém vê: só robô preenche. Ele acha que deu certo.
        if ($form['site'] !== '') {
            return;
        }
        $email = mb_strtolower($form['email']);
        $cpf = preg_replace('/\D/', '', $form['cpf']);
        Provisioner::check($form['slug'], $form['name'], $email, 'Endereço inválido ou reservado. Use de 3 a 40 letras minúsculas, números e hífens, começando por letra.');
        if (!self::cpf($cpf)) {
            throw new PlatformException('O CPF não é válido.');
        }
        if (!isset(Models::all()[$form['layout']])) {
            throw new PlatformException('Escolha um layout.');
        }
        if ($form['terms'] !== '1') {
            throw new PlatformException('Para criar a loja, é preciso aceitar os termos de uso e a política de privacidade.');
        }
        $this->free($form['slug']);
        Attempts::limit($this->pdo, 'signup-ip|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 60);
        Attempts::limit($this->pdo, "signup|{$email}", 3, 60);
        $plan = in_array($form['plan'], array_map('strval', array_column($this->plans(), 'id')), true) ? (int)$form['plan'] : null;
        $this->write('INSERT INTO signups (name, email, person, slug, model, plan_id, payload, terms_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())', [
            $form['name'], $email, hash_hmac('sha256', "cpf|{$cpf}", Env::get('PLATFORM_KEY')), $form['slug'], $form['layout'], $plan, Vault::seal(json_encode(['cpf' => $cpf], JSON_THROW_ON_ERROR)),
        ]);
    }

    /** Abrir o link não cria nada: antivírus e aplicativos de e-mail abrem links sozinhos. Quem cria é o botão. */
    private function confirm(object $row, string $code, bool $post): void
    {
        if (!$this->open()) {
            $this->say(503, 'O cadastro está fechado', 'Ainda não é possível criar uma loja por aqui.');
            return;
        }
        $slug = $post ? trim($this->input('slug')) : $row->slug;
        $error = null;
        try {
            Provisioner::check($slug, $row->name, $row->email, 'Endereço inválido ou reservado. Use de 3 a 40 letras minúsculas, números e hífens, começando por letra.');
            $this->free($slug);
            if ($post) {
                Attempts::limit($this->pdo, 'confirm-ip|' . ($_SERVER['REMOTE_ADDR'] ?? ''), 10, 60);
                $this->reserve($row, $slug);
                $this->go("/loja/{$code}");
            }
        } catch (PlatformException $exception) {
            $error = $exception->getMessage();
        }
        $this->screen('public', 'confirm', ['title' => 'Confirme a sua loja', 'row' => $row, 'slug' => $slug, 'error' => $error] + $this->common());
    }

    /** Um de cada vez, para a mesma pessoa ou o mesmo endereço não passar duas vezes. */
    private function reserve(object $row, string $slug): void
    {
        $lock = 'moveshop_cadastro_' . md5(Central::name());
        if ((int)$this->rows('SELECT GET_LOCK(?, 10) got', [$lock])[0]->got !== 1) {
            throw new PlatformException('Muita gente criando loja agora. Tente de novo.');
        }
        $this->free($slug);
        if ($this->rows("SELECT id FROM signups WHERE (person=? OR email=?) AND id<>? AND confirmed_at IS NOT NULL AND status<>'discarded' LIMIT 1", [$row->person, $row->email, $row->id])) {
            throw new PlatformException("Não deu para abrir outro teste com estes dados. Fale com a gente: {$this->settings->contact}");
        }
        $payload = json_decode(Vault::open($row->payload), true, 8, JSON_THROW_ON_ERROR) + ['host' => Provisioner::validHost($slug . '.' . Env::get('PLATFORM_STORES_DOMAIN')), 'trial' => (int)$this->settings->trial_days];
        $this->write("UPDATE signups SET status='confirmed', slug=?, reserved=?, payload=?, confirmed_at=NOW() WHERE id=? AND status='waiting'", [$slug, $slug, Vault::seal(json_encode($payload, JSON_THROW_ON_ERROR)), $row->id]);
        $this->rows('SELECT RELEASE_LOCK(?)', [$lock]);
    }

    private function free(string $slug): void
    {
        $host = $slug . '.' . Tenants::host(Env::get('PLATFORM_STORES_DOMAIN'));
        if ($this->rows('SELECT 1 FROM tenants WHERE slug=? UNION ALL SELECT 1 FROM signups WHERE reserved=? UNION ALL SELECT 1 FROM tenant_domains WHERE host=?', [$slug, $slug, $host])) {
            throw new PlatformException("O endereço {$host} já está em uso. Escolha outro.");
        }
    }

    /** O formulário pergunta aqui se o endereço está livre. */
    private function address(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $message = '';
        try {
            Provisioner::check($this->query('nome'), 'x', 'x@example.com', 'De 3 a 40 letras minúsculas, números e hífens, começando por letra.');
            $this->free($this->query('nome'));
        } catch (PlatformException $exception) {
            $message = $exception->getMessage();
        }
        echo json_encode(['free' => $message === '', 'message' => $message ?: 'Endereço livre.'], JSON_UNESCAPED_UNICODE);
    }

    private function progress(object $row): void
    {
        $this->screen('public', 'progress', ['title' => $row->status === 'done' ? 'Sua loja está pronta' : 'Criando a sua loja', 'row' => $row, 'link' => $row->result ? Vault::open($row->result) : null] + $this->common());
    }

    private function say(int $status, string $title, string $text, bool $back = false): void
    {
        http_response_code($status);
        $this->screen('public', 'said', ['title' => $title, 'text' => $text, 'back' => $back] + $this->common());
    }

    private function common(): array
    {
        return ['settings' => $this->settings, 'domain' => Tenants::host(Env::get('PLATFORM_STORES_DOMAIN')), 'wide' => false];
    }

    /** @return list<object> */
    private function plans(): array
    {
        return $this->rows('SELECT id, name, price, description FROM plans WHERE active=1 ORDER BY price, name');
    }
}
