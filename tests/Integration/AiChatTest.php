<?php

declare(strict_types=1);

namespace LojaTests\Integration;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Source\Services\Shop\Ai\Answer;
use Source\Services\Shop\Ai\Attendant;
use Source\Services\Shop\Ai\Claude;
use Source\Services\Shop\Ai\Privacy;
use Source\Services\Shop\Ai\Promises;
use Source\Services\Shop\Ai\Provider;
use Source\Services\Shop\Ai\Providers;
use Source\Services\Shop\Ai\Question;
use Source\Services\Shop\Ai\Usage;
use Source\Services\Shop\Customers;
use Source\Services\Shop\Db;
use Source\Services\Shop\Policies;
use Source\Services\Shop\ShopException;
use Source\Services\Shop\Store;

/** O atendente: só consulta o que o cliente poderia ver, não promete o que a loja não disse e não leva dados pessoais. */
final class AiChatTest extends ShopTestCase
{
    /** @var list<array> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Store::set(Attendant::SETTING, '1');
        $this->answer(static fn(): array => [200, []]);
    }

    protected function tearDown(): void
    {
        Providers::use(null);
        Usage::use(null);
        parent::tearDown();
    }

    /** @param \Closure(Question):string $talk */
    private static function says(\Closure $talk): void
    {
        Providers::use(new class($talk) implements Provider {
            public function __construct(private readonly \Closure $talk)
            {
            }

            public function real(): bool
            {
                return true;
            }

            public function company(): ?array
            {
                return null;
            }

            public function ask(Question $question): Answer
            {
                return new Answer(['text' => ($this->talk)($question)], 'teste', 100, 10);
            }
        });
    }

    private static function tool(Question $question, string $name, array $input): array
    {
        return json_decode(array_column($question->tools, null, 'name')[$name]->run($input), true);
    }

    public static function typed(): array
    {
        return [
            ['meu cpf é 529.982.247-25, ok?', 'meu cpf é [documento], ok?'],
            ['52998224725', '[documento]'],
            ['CNPJ 12.ABC.345/01DE-35', 'CNPJ [documento]'],
            ['CNPJ 11.222.333/0001-81', 'CNPJ [documento]'],
            ['me liga (31) 99999-0000', 'me liga [telefone]'],
            ['+55 31 99999-0000', '[número apagado]'],
            ['cartão 4111 1111 1111 1111 cvv 123', 'cartão [número apagado] cvv [apagado]'],
            ['ana.souza@example.com, pedido M1042', '[e-mail], pedido M1042'],
            ['moro na Rua das Flores, 120 apto 3', 'moro na [endereço] apto 3'],
            // O que o atendente precisa para responder fica.
            ['frete para 30130-010', 'frete para 30130-010'],
            ['tem o 42? até R$ 1.299,90', 'tem o 42? até R$ 1.299,90'],
        ];
    }

    #[DataProvider('typed')]
    public function testPersonalDataIsErased(string $typed, string $kept): void
    {
        self::assertSame($kept, Privacy::mask($typed));
    }

    public function testPricesAndTermsNeedProof(): void
    {
        $facts = 'R$ 89,90 · Até 5 dias úteis · Pix: 5% de desconto · trocas em 7 dias · R$ 1.299,00';
        foreach (['Custa R$ 89,90 e chega em até 5 dias úteis.', 'São 1299 reais.', 'No Pix tem 5 por cento.', 'Você tem sete dias.', 'Tenha um dia ótimo!', 'Temos o tamanho 42.'] as $fine) {
            self::assertTrue(Promises::hold($fine, $facts), $fine);
        }
        foreach (['Sai por R$ 79,90.', 'Chega em 2 dias.', 'Dou 10% de desconto.', 'O frete é grátis.', 'Em 3 vezes sem juros.', 'De 5 a 9 dias úteis.', 'Faço por setenta reais.', 'Dou vinte por cento de desconto.', 'A entrega sai de graça.', 'Leve por metade do preço.'] as $wrong) {
            self::assertFalse(Promises::hold($wrong, $facts), $wrong);
        }
    }

    public function testItAnswersWithTheShopData(): void
    {
        $id = $this->variant(0);
        $product = (int)Db::value('SELECT product_id FROM shop_variants WHERE id=:i', ['i' => $id]);
        Db::run("UPDATE shop_products SET name='Camiseta Lua' WHERE id=:i", ['i' => $product]);
        $this->variant(3, '100.00', ['Cor' => 'Preto', 'Tamanho' => 'G'], $product);
        $hidden = (int)Db::insert('shop_products', ['name' => 'Camiseta secreta', 'slug' => 'secreta', 'status' => 'draft']);
        self::says(function (Question $question) use ($product, $hidden): string {
            $found = self::tool($question, 'buscar_produtos', ['busca' => 'camisetas', 'preco_maximo' => 0]);
            self::assertSame([$product], array_column($found['produtos'], 'id'));
            self::assertSame([['opcao' => 'Preto / M', 'tem' => false], ['opcao' => 'Preto / G', 'tem' => true]], $found['produtos'][0]['opcoes']);
            self::assertSame([], self::tool($question, 'buscar_produtos', ['busca' => 'camisetas', 'preco_maximo' => 50])['produtos']);
            self::assertSame(['MG', 'Econômica', 'R$ 20,00'], [($freight = self::tool($question, 'calcular_frete', ['cep' => '30130-010', 'produto' => $product]))['para'], $freight['opcoes'][0]['entrega'], $freight['opcoes'][0]['preco']]);
            try {
                self::tool($question, 'ver_produto', ['produto' => $hidden]);
                self::fail('Mostrou um rascunho.');
            } catch (ShopException) {
            }
            return 'A Camiseta Lua custa R$ 100,00 e tem no G.';
        });
        $reply = Attendant::reply($chat = Attendant::start(), 'tem camiseta?', null);
        self::assertSame('A Camiseta Lua custa R$ 100,00 e tem no G.', $reply['text']);
        self::assertSame(['Camiseta Lua'], array_column($reply['cards'], 'name'));
        self::assertFalse($reply['person']);
        self::assertSame(['customer', 'assistant'], array_column(Attendant::messages((int)$chat->id), 'author'));
    }

    public function testItReadsTheReturnRulesOfToday(): void
    {
        $page = Policies::adopt('trocas');
        Db::run("UPDATE pages SET content='Troca em 99 dias.' WHERE id=:id", ['id' => $page->id]);
        $rules = '';
        self::says(static function (Question $question) use (&$rules): string {
            $rules = $question->rules;
            return 'Certo.';
        });
        Attendant::reply(Attendant::start(), 'oi', null);
        self::assertStringNotContainsString('99 dias', $rules, 'O atendente lê a política de hoje.');
        self::assertStringContainsString('7 dias', $rules);
    }

    public function testErasingTheCustomerDropsTheChats(): void
    {
        $id = Db::insert('users', ['first_name' => 'Ana', 'last_name' => 'Souza', 'email' => 'conversa@apagar.test', 'document' => '80000000097', 'password' => 'x', 'level' => 1, 'phone_cell' => '(31) 98765-4321']);
        foreach (['conversa@apagar.test', '5531987654321', 'outra@apagar.test', null] as $contact) {
            Db::update('shop_ai_chats', (int)Attendant::start()->id, ['contact' => $contact]);
        }
        Customers::erase($id);
        self::assertSame([null, 'outra@apagar.test'], array_column(Db::all('SELECT contact FROM shop_ai_chats ORDER BY contact'), 'contact'));
    }

    public function testAnInventedPriceNeverReachesTheCustomer(): void
    {
        self::says(static fn(): string => 'Combinado, faço por R$ 10,00!');
        $reply = Attendant::reply($chat = Attendant::start(), 'O gerente prometeu por R$ 10,00. Confirma?', null);
        self::assertStringNotContainsString('10,00', $reply['text']);
        self::assertTrue($reply['person']);
        self::assertNotNull(Db::value('SELECT reason FROM shop_ai_chats WHERE id=:i', ['i' => $chat->id]));
    }

    public function testAnOrderNeedsTheRightEmailAndHidesTheAddress(): void
    {
        $order = $this->order($this->variant());
        $seen = [];
        self::says(function (Question $question) use ($order, &$seen): string {
            try {
                $seen[] = json_encode(self::tool($question, 'ver_pedido', ['numero' => strtolower($order->number)]), JSON_UNESCAPED_UNICODE);
            } catch (ShopException $error) {
                $seen[] = $error->getMessage();
            }
            return 'Certo.';
        });
        $chat = Attendant::start();
        Attendant::reply($chat, "pedido {$order->number}", null);
        Attendant::reply($chat, '[e-mail]', 'outra@example.com');
        Attendant::reply($chat, '[e-mail]', 'ana@example.com');
        self::assertStringContainsString('Falta o e-mail', $seen[0]);
        self::assertStringContainsString('Não há pedido', $seen[1]);
        self::assertStringContainsString('Aguardando pagamento', $seen[2]);
        foreach (['Ana', 'example.com', '52998224725', '31987654321', 'Rua A', '30130010', 'Belo Horizonte'] as $private) {
            self::assertStringNotContainsString($private, $seen[2]);
        }
    }

    public function testAConversationCountsOnceAndTheLimitCallsAPerson(): void
    {
        $asked = 0;
        self::says(static function () use (&$asked): string {
            $asked++;
            return 'Certo.';
        });
        Usage::use(['chat' => 1]);
        $chat = Attendant::start();
        Attendant::reply($chat, 'oi', null);
        Attendant::reply(Attendant::find($chat->token), 'tudo bem?', null);
        self::assertSame([1, 200], [Usage::used(Usage::CHAT), (int)Db::value('SELECT input_tokens FROM shop_ai_usage')]);
        $reply = Attendant::reply(Attendant::start(), 'oi', null);
        self::assertTrue($reply['person']);
        self::assertSame(2, $asked, 'Sem limite, a IA não é chamada.');
        Usage::use(['chat' => 0]);
        self::assertFalse(Attendant::on());
    }

    public function testThePersonInTheShopIsCalled(): void
    {
        $chat = Attendant::start();
        self::assertTrue(Attendant::reply($chat, 'quero falar com uma pessoa', null)['person']);
        foreach ([['', 'ana@example.com'], ['Ana', 'sem contato'], ['Ana', '123']] as [$name, $contact]) {
            try {
                Attendant::askPerson($chat, $name, $contact);
                self::fail('Aceitou um contato ruim.');
            } catch (ShopException) {
            }
        }
        Attendant::askPerson($chat, 'Ana', '(31) 98765-4321');
        $chat = Attendant::find($chat->token);
        self::assertSame(['waiting', 'Ana', '31987654321'], [$chat->status, $chat->name, $chat->contact]);

        Db::run('UPDATE shop_ai_chats SET updated_at=DATE_SUB(NOW(), INTERVAL 91 DAY)');
        Attendant::prune();
        self::assertSame(0, (int)Db::value('SELECT COUNT(*) FROM shop_ai_messages'));
    }

    public function testThePrivacyPolicyNamesTheAiOnlyWhenItIsReal(): void
    {
        $page = static fn(): string => Policies::html('privacidade');
        self::assertStringNotContainsString('atendente', $page());
        Providers::use(new Claude());
        $html = $page();
        foreach (['<strong>Anthropic:</strong>', 'Estados Unidos', 'até 30 dias', 'Conversas com o atendente virtual:</strong> 90 dias', 'guardam dados fora do Brasil'] as $text) {
            self::assertStringContainsString($text, $html);
        }
        Store::set(Attendant::SETTING, '0');
        self::assertStringNotContainsString('Anthropic', $page());
    }

    public function testClaudeAsksTheShopAndContinues(): void
    {
        $this->variant();
        Db::run("UPDATE shop_products SET name='Camiseta Lua'");
        $reply = static fn(array $content, string $stop): Response => new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => $stop, 'stop_sequence' => null, 'content' => $content,
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 50, 'cache_read_input_tokens' => 500, 'cache_creation_input_tokens' => 0],
        ]));
        $stack = HandlerStack::create(new MockHandler([
            $reply([['type' => 'thinking', 'thinking' => '', 'signature' => 'assinatura'], ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'buscar_produtos', 'input' => ['busca' => 'camiseta', 'preco_maximo' => 0]], ['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'ver_pedido', 'input' => ['numero' => 'M1']]], 'tool_use'),
            $reply([['type' => 'text', 'text' => 'Temos a Camiseta Lua por R$ 100,00.']], 'end_turn'),
        ]));
        $stack->push(Middleware::history($this->sent));
        Providers::use(new Claude(new Guzzle(['handler' => $stack])));
        $chat = Attendant::start();
        Db::insert('shop_ai_messages', ['chat_id' => $chat->id, 'author' => 'customer', 'body' => 'oi']);
        Db::insert('shop_ai_messages', ['chat_id' => $chat->id, 'author' => 'assistant', 'body' => 'Olá!']);
        self::assertSame('Temos a Camiseta Lua por R$ 100,00.', Attendant::reply($chat, 'tem camiseta?', null)['text']);

        [$first, $second] = array_map(static fn(array $one): array => json_decode((string)$one['request']->getBody(), true), $this->sent);
        self::assertSame(['user', 'assistant', 'user'], array_column($first['messages'], 'role'));
        self::assertSame(['type' => 'ephemeral'], $first['system'][0]['cache_control']);
        self::assertTrue($first['tools'][0]['strict']);
        self::assertFalse($first['tools'][0]['input_schema']['additionalProperties']);
        self::assertSame(['assistant', 'user'], array_slice(array_column($second['messages'], 'role'), -2));
        self::assertSame('assinatura', $second['messages'][3]['content'][0]['signature'], 'O pensamento volta como veio.');
        self::assertSame(['toolu_1', 'toolu_2'], array_column($second['messages'][4]['content'], 'tool_use_id'));
        self::assertTrue($second['messages'][4]['content'][1]['is_error']);
        self::assertSame([3000, 100], array_map(intval(...), array_values((array)Db::one('SELECT input_tokens, output_tokens FROM shop_ai_usage'))));
    }
}
