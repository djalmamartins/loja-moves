<?php

declare(strict_types=1);

namespace Source\Services\Shop;

use Source\Core\View;
use Source\Services\Shop\Mail\Letter;
use Source\Services\Shop\Mail\RefusedException;
use Source\Services\Shop\Mail\Senders;
use Source\Support\AppLogger;

/**
 * Campanhas de e-mail: montagem, público, fila e resultado.
 *
 * Só vai para quem autorizou, e isso é conferido de novo na hora de cada envio. A fila é separada da dos pedidos.
 */
final class MailCampaigns
{
    public const LABELS = ['draft' => 'Rascunho', 'scheduled' => 'Agendada', 'sending' => 'Enviando', 'paused' => 'Pausada', 'done' => 'Concluída', 'cancelled' => 'Cancelada'];
    public const AUDIENCES = ['all' => 'Todos que autorizaram', 'prize' => 'Ganhou cupom e ainda não usou', 'buyers' => 'Já comprou', 'new' => 'Ainda não comprou'];
    public const SOURCES = ['' => 'Nenhum', 'featured' => 'Em destaque', 'latest' => 'Mais novos', 'offers' => 'Em oferta', 'sold' => 'Mais vendidos'];
    /** No máximo tantas campanhas por pessoa em sete dias. */
    public const WEEKLY = 2;
    private const ATTEMPTS = 3;
    private const PAID = "('paid','processing','shipped','delivered')";
    private const DEFAULTS = ['preheader' => '', 'title' => '', 'text' => '', 'image' => '', 'button' => '', 'link' => '/loja', 'products' => '', 'coupon' => ''];

    /** @return list<object> */
    public static function all(): array
    {
        return array_map(self::open(...), Db::all(
            "SELECT c.*, (SELECT COUNT(*) FROM shop_mail_sends s WHERE s.campaign_id=c.id AND s.status='sent') sent, (SELECT COUNT(*) FROM shop_mail_sends s WHERE s.campaign_id=c.id AND s.clicked_at IS NOT NULL) clicked
             FROM shop_mail_campaigns c ORDER BY c.id DESC LIMIT 200"
        ));
    }

    public static function find(int $id): ?object
    {
        $row = Db::one('SELECT * FROM shop_mail_campaigns WHERE id=:id', ['id' => $id]);
        return $row ? self::open($row) : null;
    }

    private static function open(object $row): object
    {
        $row->content = (object)array_replace(self::DEFAULTS, array_intersect_key(json_decode($row->content, true) ?: [], self::DEFAULTS));
        return $row;
    }

    public static function create(string $name): int
    {
        if ($name === '') {
            throw new ShopException('Dê um nome à campanha.');
        }
        return self::insert($name, '', (object)self::DEFAULTS, 'all');
    }

    public static function copy(object $campaign): int
    {
        return self::insert(mb_substr($campaign->name, 0, 72) . ' (cópia)', $campaign->subject, $campaign->content, $campaign->audience);
    }

    private static function insert(string $name, string $subject, object $content, string $audience): int
    {
        return Db::insert('shop_mail_campaigns', ['name' => $name, 'subject' => $subject, 'content' => self::pack($content), 'audience' => $audience, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    private static function pack(object $content): string
    {
        return json_encode($content, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** O formulário por cima da campanha, ainda sem gravar. */
    public static function read(object $campaign, array $input): object
    {
        $next = clone $campaign;
        $text = static fn(string $key, int $limit): string => Site::text($input[$key] ?? '', $limit);
        $next->name = $text('name', 80) ?: $campaign->name;
        $next->subject = $text('subject', 150);
        $next->audience = isset(self::AUDIENCES[$text('audience', 20)]) ? $text('audience', 20) : 'all';
        $body = is_string($input['text'] ?? null) ? mb_substr(trim(str_replace("\r\n", "\n", strip_tags($input['text']))), 0, 3000) : '';
        $next->content = (object)[
            'preheader' => $text('preheader', 120), 'title' => $text('title', 120), 'text' => $body, 'image' => Site::keepImage($input['image'] ?? null) ?? '', 'button' => $text('button', 40), 'link' => $text('link', 255),
            'products' => isset(self::SOURCES[$text('products', 20)]) ? $text('products', 20) : '', 'coupon' => Coupons::normalize($text('coupon', 40)),
        ];
        return $next;
    }

    public static function save(object $next): void
    {
        $changed = Db::run(
            "UPDATE shop_mail_campaigns SET name=:n, subject=:s, content=:c, audience=:a, updated_at=NOW() WHERE id=:id AND status='draft'",
            ['n' => $next->name, 's' => $next->subject, 'c' => self::pack($next->content), 'a' => $next->audience, 'id' => $next->id]
        );
        if (!$changed->rowCount() && self::find((int)$next->id)?->status !== 'draft') {
            throw new ShopException('Esta campanha já foi enviada ou agendada. Duplique para mudar.');
        }
    }

    /** O que impede o envio. @return list<string> */
    public static function problems(object $campaign): array
    {
        $c = $campaign->content;
        $said = [];
        if ($campaign->subject === '') {
            $said[] = 'Escreva o assunto.';
        }
        if ($c->title === '' && $c->image === '') {
            $said[] = 'Escreva um título ou escolha uma imagem.';
        }
        if ($c->button !== '' && Site::href($c->link) === null) {
            $said[] = 'Confira o endereço do botão. Comece com / para páginas da loja ou com https:// para outros sites.';
        }
        if ($c->coupon !== '' && !self::coupon($c->coupon)) {
            $said[] = "O cupom {$c->coupon} não existe, acabou ou venceu.";
        }
        $people = self::count($campaign->audience);
        if (!$people) {
            $said[] = 'Ninguém neste público pode receber agora.';
        } elseif ($people > ($left = self::left())) {
            $said[] = 'O público tem ' . self::many($people) . ' e a loja ainda pode enviar ' . self::many($left) . ' neste mês.';
        }
        return $said;
    }

    /** @return list<string> */
    public static function warnings(object $campaign): array
    {
        $said = [];
        if (!Senders::current()->real()) {
            $said[] = 'Envio simulado: a campanha faz todo o caminho, mas ninguém recebe.';
        }
        if (mb_strlen($campaign->subject) > 60) {
            $said[] = 'O assunto tem mais de 60 letras e pode aparecer cortado no celular.';
        }
        if ($campaign->content->button === '' && $campaign->content->products === '') {
            $said[] = 'Sem botão nem produtos, o cliente não tem para onde ir.';
        }
        if ($waiting = self::unconfirmed()) {
            $said[] = self::many($waiting) . ($waiting === 1 ? ' pessoa autorizou, mas ainda não confirmou' : ' pessoas autorizaram, mas ainda não confirmaram') . ' o e-mail. No envio real, só entra quem confirmou.';
        }
        return $said;
    }

    private static function many(int $number): string
    {
        return number_format($number, 0, ',', '.');
    }

    /** Cupom comum que vale agora. O da roleta é de uma pessoa só e não entra em campanha. */
    private static function coupon(string $code): ?object
    {
        try {
            $coupon = Coupons::check($code, PHP_INT_MAX, null);
            return $coupon->wheel_id === null ? $coupon : null;
        } catch (ShopException) {
            return null;
        }
    }

    public static function count(string $audience): int
    {
        return (int)Db::value('SELECT COUNT(*) FROM ' . self::people($audience, Senders::current()->real()));
    }

    /** Quem autorizou e ainda não clicou na confirmação. */
    public static function unconfirmed(): int
    {
        return (int)Db::value('SELECT COUNT(*) FROM ' . self::people('all', false) . ' AND c.confirmed_at IS NULL');
    }

    /** Quem pode receber. No envio real, só com o e-mail confirmado. Quem pediu para parar com os lembretes também fica fora, a não ser que tenha autorizado depois. */
    private static function people(string $audience, bool $real): string
    {
        $bought = 'EXISTS (SELECT 1 FROM shop_orders o WHERE o.customer_email=c.email AND o.status IN ' . self::PAID . ')';
        return 'shop_subscribers c WHERE c.marketing=1 AND c.blocked_at IS NULL' . ($real ? ' AND c.confirmed_at IS NOT NULL' : '')
            . ' AND NOT EXISTS (SELECT 1 FROM shop_mail_optouts x WHERE x.email_hash=SHA2(LOWER(c.email),256) AND x.created_at>=c.consent_at) AND '
            . match ($audience) {
                'prize' => 'EXISTS (SELECT 1 FROM ' . self::WON . ')', 'buyers' => $bought, 'new' => "NOT {$bought}", default => '1=1',
            };
    }

    /** Cupom de roleta que a pessoa ainda pode usar. */
    private const WON = 'shop_coupons k WHERE k.email=c.email AND k.wheel_id IS NOT NULL AND k.active=1 AND k.used=0 AND (k.ends_at IS NULL OR k.ends_at>NOW())';

    /** Quantos ainda cabem neste mês, contando o que já está na fila. */
    public static function left(): int
    {
        $used = (int)Db::value(
            "SELECT COUNT(*) FROM shop_mail_sends s JOIN shop_mail_campaigns c ON c.id=s.campaign_id WHERE s.simulated=:r AND ((s.status='sent' AND s.sent_at>=DATE_FORMAT(NOW(),'%Y-%m-01')) OR (s.status IN ('pending','sending') AND c.status IN ('sending','paused')))",
            ['r' => (int)!Senders::current()->real()]
        );
        return max(0, Senders::monthly() - $used);
    }

    /** Põe para enviar agora ou na data escolhida. */
    public static function schedule(object $campaign, ?string $at): void
    {
        if ($problems = self::problems($campaign)) {
            throw new ShopException($problems[0]);
        }
        if ($at !== null && $at < date('Y-m-d H:i:s')) {
            throw new ShopException('A data do envio já passou.');
        }
        if (!Db::run("UPDATE shop_mail_campaigns SET status='scheduled', send_at=COALESCE(:at, NOW()), note='', updated_at=NOW() WHERE id=:id AND status='draft'", ['at' => $at, 'id' => $campaign->id])->rowCount()) {
            throw new ShopException('Esta campanha já foi enviada ou agendada.');
        }
    }

    /** Agendada volta a rascunho. Uma que já começou para onde está, e o que faltava não sai mais. */
    public static function cancel(object $campaign): void
    {
        Db::transaction(static function () use ($campaign): void {
            if (Db::run("UPDATE shop_mail_campaigns SET status='draft', send_at=NULL, updated_at=NOW() WHERE id=:id AND status='scheduled'", ['id' => $campaign->id])->rowCount()) {
                return;
            }
            if (!Db::run("UPDATE shop_mail_campaigns SET status='cancelled', finished_at=NOW(), updated_at=NOW() WHERE id=:id AND status IN ('sending','paused')", ['id' => $campaign->id])->rowCount()) {
                throw new ShopException('Esta campanha já terminou.');
            }
            Db::run("UPDATE shop_mail_sends SET status='skipped', reason='Campanha cancelada' WHERE campaign_id=:id AND status='pending'", ['id' => $campaign->id]);
        });
    }

    public static function pause(object $campaign, bool $on, string $note = ''): void
    {
        [$from, $to] = $on ? ['sending', 'paused'] : ['paused', 'sending'];
        Db::run("UPDATE shop_mail_campaigns SET status='{$to}', note=:n, updated_at=NOW() WHERE id=:id AND status='{$from}'", ['n' => mb_substr($note, 0, 200), 'id' => $campaign->id]);
    }

    public static function remove(object $campaign): void
    {
        if (!Db::run("DELETE FROM shop_mail_campaigns WHERE id=:id AND status='draft'", ['id' => $campaign->id])->rowCount()) {
            throw new ShopException('Só um rascunho pode ser excluído.');
        }
    }

    /** Uma volta da fila, chamada pelo processo de segundo plano. Para em vinte segundos, para os e-mails de pedido não esperarem. */
    public static function work(int $limit = 100): int
    {
        // Um processo que morreu no meio de um envio pode ou não ter entregado. Repetir arriscaria mandar duas vezes.
        Db::run("UPDATE shop_mail_sends SET status='failed', reason='O envio foi interrompido' WHERE status='sending' AND updated_at<DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
        foreach (Db::all("SELECT id FROM shop_mail_campaigns WHERE status='scheduled' AND send_at<=NOW() ORDER BY send_at") as $due) {
            self::start(self::find((int)$due->id));
        }
        $until = time() + 20;
        $sent = 0;
        foreach (Db::all("SELECT id FROM shop_mail_campaigns WHERE status='sending' ORDER BY started_at, id") as $row) {
            $campaign = self::find((int)$row->id);
            // Se o provedor mudou no meio, quem ia receber de mentira não pode passar a receber de verdade.
            if ((bool)$campaign->simulated === Senders::current()->real()) {
                self::pause($campaign, true, 'O modo de envio mudou. Cancele e duplique a campanha.');
                continue;
            }
            $products = self::products($campaign->content->products);
            while ($limit > 0 && time() < $until && ($send = Db::one("SELECT * FROM shop_mail_sends WHERE campaign_id=:c AND status='pending' AND (next_at IS NULL OR next_at<=NOW()) ORDER BY id LIMIT 1", ['c' => $campaign->id]))) {
                $limit--;
                $sent += (int)self::deliver($campaign, $send, $products);
                if (self::find((int)$campaign->id)->status !== 'sending') {
                    break;
                }
                usleep(Senders::pause());
            }
            Db::run("UPDATE shop_mail_campaigns SET status='done', finished_at=NOW() WHERE id=:c AND status='sending' AND NOT EXISTS (SELECT 1 FROM shop_mail_sends s WHERE s.campaign_id=:c AND s.status IN ('pending','sending'))", ['c' => $campaign->id]);
        }
        self::askConfirmations();
        return $sent;
    }

    private static function start(object $campaign): void
    {
        if ($problems = self::problems($campaign)) {
            Db::run("UPDATE shop_mail_campaigns SET status='draft', send_at=NULL, note=:n WHERE id=:id", ['n' => mb_substr('Não foi enviada: ' . $problems[0], 0, 200), 'id' => $campaign->id]);
            return;
        }
        $real = Senders::current()->real();
        Db::transaction(static function () use ($campaign, $real): void {
            Db::run("UPDATE shop_mail_campaigns SET status='sending', simulated=:s, started_at=NOW(), note='' WHERE id=:id", ['s' => (int)!$real, 'id' => $campaign->id]);
            Db::run('INSERT IGNORE INTO shop_mail_sends (campaign_id, contact_id, simulated) SELECT ' . (int)$campaign->id . ', c.id, ' . (int)!$real . ' FROM ' . self::people($campaign->audience, $real));
        });
    }

    private static function deliver(object $campaign, object $send, array $products): bool
    {
        if (!Db::run("UPDATE shop_mail_sends SET status='sending', attempts=attempts+1 WHERE id=:id AND status='pending'", ['id' => $send->id])->rowCount()) {
            return false;
        }
        $end = static fn(string $status, string $reason = ''): bool => Db::run('UPDATE shop_mail_sends SET status=:s, reason=:r, sent_at=IF(:s=\'sent\',NOW(),NULL) WHERE id=:id', ['s' => $status, 'r' => mb_substr($reason, 0, 200), 'id' => $send->id]) && $status === 'sent';
        // Entre entrar na fila e sair, a pessoa pode ter desistido, comprado ou sido apagada.
        $contact = Db::one('SELECT c.* FROM ' . self::people($campaign->audience, !$campaign->simulated) . ' AND c.id=:id', ['id' => (int)$send->contact_id]);
        if (!$contact) {
            return $end('skipped', 'Saiu do público');
        }
        if ((int)Db::value("SELECT COUNT(*) FROM shop_mail_sends WHERE contact_id=:c AND status='sent' AND simulated=:s AND sent_at>DATE_SUB(NOW(), INTERVAL 7 DAY)", ['c' => $contact->id, 's' => $campaign->simulated]) >= self::WEEKLY) {
            return $end('skipped', 'Já recebeu ' . self::WEEKLY . ' campanhas em sete dias');
        }
        try {
            Senders::current()->send(self::letter($campaign, $contact, (int)$send->id, $products));
            return $end('sent');
        } catch (RefusedException $exception) {
            Contacts::block((int)$contact->id, 'devolvido');
            $end('failed', $exception->getMessage());
        } catch (\Throwable $exception) {
            if ((int)$send->attempts + 1 < self::ATTEMPTS) {
                Db::run("UPDATE shop_mail_sends SET status='pending', reason=:r, next_at=DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id=:id", ['r' => mb_substr($exception->getMessage(), 0, 200), 'id' => $send->id]);
            } else {
                AppLogger::exception($exception, 'shop', ['event_type' => 'campaign_mail_failed', 'campaign' => (int)$campaign->id]);
                $end('failed', $exception->getMessage());
            }
        }
        self::brake($campaign);
        return false;
    }

    /** Muita devolução derruba a reputação da loja. Com 5% ou mais de falhas, a campanha para e espera alguém olhar. */
    private static function brake(object $campaign): void
    {
        $r = Db::one("SELECT SUM(status='failed') failed, SUM(status='sent') sent, SUM(status='pending' AND attempts>0) again FROM shop_mail_sends WHERE campaign_id=:c", ['c' => $campaign->id]);
        $bad = (int)$r->failed + (int)$r->again;
        if ($bad >= 10 && $bad * 20 >= $bad + (int)$r->sent) {
            self::pause($campaign, true, 'Parou sozinha: muitos e-mails falharam.');
        }
    }

    /** @param list<object> $products */
    private static function letter(object $campaign, object $contact, int $send, array $products): Letter
    {
        $exit = url('/contato/sair/' . Contacts::exitToken($contact)) . ($send ? "?e={$send}" : '');
        $won = $campaign->audience === 'prize' ? Db::one('SELECT k.code, k.ends_at, k.min_subtotal FROM shop_subscribers c JOIN ' . self::WON . ' AND c.id=:id ORDER BY k.id DESC LIMIT 1', ['id' => $contact->id]) : null;
        return new Letter($contact->email, $contact->name, $campaign->subject, self::render($campaign, $products, $exit, static fn(string $link): string => self::track($send, $link), $won), $exit);
    }

    /** O e-mail como o cliente vê, para a prévia do painel. */
    public static function preview(object $campaign): string
    {
        $won = $campaign->audience === 'prize' ? (object)['code' => 'ABCD-2345', 'ends_at' => date('Y-m-d', time() + 5 * 86400), 'min_subtotal' => '0.00'] : null;
        return self::render($campaign, self::products($campaign->content->products), '#', static fn(string $link): string => (string)Site::href($link), $won);
    }

    /** Manda só para quem está montando. */
    public static function test(object $campaign, string $email): void
    {
        if ($campaign->subject === '') {
            throw new ShopException('Escreva o assunto.');
        }
        Senders::current()->send(new Letter($email, '', "[Teste] {$campaign->subject}", self::preview($campaign)));
    }

    private static function render(object $campaign, array $products, string $exit, callable $link, ?object $won): string
    {
        $coupon = $won ?? ($campaign->content->coupon !== '' ? self::coupon($campaign->content->coupon) : null);
        return (new View(moves_container_path('mail', 'default')))->render('campaign', [
            'subject' => $campaign->subject, 'c' => $campaign->content, 'products' => $products, 'exit' => $exit, 'link' => $link, 'coupon' => $coupon, 'personal' => $won !== null,
            'company' => Site::company()['store_legal_name'], 'footer' => MailTexts::footer(),
        ]);
    }

    /** @return list<object> */
    private static function products(string $source): array
    {
        $items = match ($source) {
            'featured' => Catalog::listing(['featured' => true, 'in_stock' => true], 'novidades', 4)['items'], 'latest' => Catalog::listing(['in_stock' => true], 'novidades', 4)['items'],
            'offers' => Catalog::listing(['offers' => true, 'in_stock' => true], 'novidades', 4)['items'], 'sold' => Catalog::bestsellers(4), default => [],
        };
        // Em pares, para a última linha não ficar com um buraco.
        return count($items) > 1 ? array_slice($items, 0, count($items) - count($items) % 2) : $items;
    }

    /** O endereço vai assinado, então este link não serve para mandar ninguém a outro site. */
    private static function track(int $send, string $link): string
    {
        return $send ? url("/email/{$send}-" . self::sign($send, $link)) . '?para=' . rawurlencode($link) : (string)Site::href($link);
    }

    private static function sign(int $send, string $link): string
    {
        return substr(hash_hmac('sha256', "campanha|{$send}|{$link}", (string)getenv('APP_KEY')), 0, 32);
    }

    /** Conta o clique e devolve para onde ir, ou null quando o link foi mexido. */
    public static function clicked(string $token, string $link): ?string
    {
        if (!preg_match('/^(\d{1,10})-([a-f0-9]{32})$/', $token, $part) || !hash_equals(self::sign((int)$part[1], $link), $part[2])) {
            return null;
        }
        Db::run('UPDATE shop_mail_sends SET clicked_at=COALESCE(clicked_at, NOW()) WHERE id=:id', ['id' => (int)$part[1]]);
        return Site::href($link);
    }

    public static function exited(int $send, int $contact): void
    {
        Db::run('UPDATE shop_mail_sends SET left_at=COALESCE(left_at, NOW()) WHERE id=:id AND contact_id=:c', ['id' => $send, 'c' => $contact]);
    }

    public static function results(object $campaign): object
    {
        $r = Db::one("SELECT COUNT(*) total, COALESCE(SUM(status='sent'),0) sent, COALESCE(SUM(status IN ('pending','sending')),0) waiting, COALESCE(SUM(status='skipped'),0) skipped, COALESCE(SUM(status='failed'),0) failed,
            COALESCE(SUM(clicked_at IS NOT NULL),0) clicked, COALESCE(SUM(left_at IS NOT NULL),0) gone FROM shop_mail_sends WHERE campaign_id=:c", ['c' => $campaign->id]);
        $r->reasons = Db::all("SELECT reason, COUNT(*) many FROM shop_mail_sends WHERE campaign_id=:c AND status IN ('skipped','failed') GROUP BY reason ORDER BY many DESC LIMIT 6", ['c' => $campaign->id]);
        $r->sales = $campaign->content->coupon !== '' && $campaign->started_at
            ? Db::one('SELECT COUNT(*) orders, COALESCE(SUM(total),0) total FROM shop_orders WHERE coupon_code=:k AND created_at>=:s AND status IN ' . self::PAID, ['k' => $campaign->content->coupon, 's' => $campaign->started_at])
            : null;
        return $r;
    }

    /** Pede a confirmação do e-mail. Só existe com um provedor de verdade. */
    private static function askConfirmations(int $limit = 20): void
    {
        if (!Senders::current()->real()) {
            return;
        }
        foreach (Db::all('SELECT * FROM shop_subscribers WHERE confirm_due=1 AND marketing=1 AND confirmed_at IS NULL AND blocked_at IS NULL ORDER BY id LIMIT ' . $limit) as $contact) {
            // Marca antes: um erro no meio não pode virar uma chuva de pedidos para a mesma pessoa.
            Db::run('UPDATE shop_subscribers SET confirm_due=0, confirm_sent_at=NOW() WHERE id=:id', ['id' => $contact->id]);
            try {
                Senders::current()->send(new Letter($contact->email, $contact->name, 'Confirme seu e-mail', (new View(moves_container_path('mail', 'default')))->render('notice', [
                    'title' => 'Confirme seu e-mail', 'text' => 'Você pediu para receber ofertas e novidades de ' . CONF_SITE_NAME . '. Toque no botão para confirmar. Se não foi você, ignore: sem a confirmação, nada mais é enviado.',
                    'button' => 'Confirmar', 'link' => url('/contato/confirmar/' . Contacts::confirmToken($contact)), 'items' => [], 'optoutLink' => null, 'footer' => MailTexts::footer(),
                ])));
            } catch (RefusedException) {
                Contacts::block((int)$contact->id, 'devolvido');
            } catch (\Throwable $exception) {
                AppLogger::exception($exception, 'shop', ['event_type' => 'confirm_mail_failed']);
            }
            usleep(Senders::pause());
        }
    }
}
