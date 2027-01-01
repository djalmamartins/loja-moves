<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIStatusException;
use GuzzleHttp\Client as Guzzle;
use Psr\Http\Client\ClientInterface;
use Source\Platform\Env;
use Source\Services\Shop\ShopException;

/** Claude, da Anthropic, pela conta única da Moves. */
final class Claude implements Provider
{
    private const MODEL = 'claude-opus-5-6';
    private const SECONDS = 60;
    /** Idas e voltas numa mesma resposta. */
    private const ROUNDS = 6;
    /** Se o modelo recusar o pedido, a própria Anthropic tenta com outro. */
    private const FALLBACK = 'server-side-fallback-2026-07-01';

    public function __construct(private readonly ?ClientInterface $transport = null)
    {
    }

    public function real(): bool
    {
        return true;
    }

    /** Fontes e data da conferência em docs/IA.md. */
    public function company(): ?array
    {
        return ['name' => 'Anthropic', 'keeps' => 'Guarda os dados nos Estados Unidos, pode processar em outros países e apaga em até 30 dias. Conversa marcada pela segurança dela como uso proibido pode ficar até dois anos, ou mais se a lei exigir'];
    }

    public function ask(Question $question): Answer
    {
        $content = array_map(static fn(string $photo): array => ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($photo)]], $question->photos);
        $content[] = ['type' => 'text', 'text' => $question->text];
        $messages = [...array_map(static fn(array $past): array => ['role' => $past['role'], 'content' => $past['text']], $question->history), ['role' => 'user', 'content' => $content]];
        $tools = array_map(static fn(Tool $tool): array => ['name' => $tool->name, 'description' => $tool->about, 'inputSchema' => $tool->schema(), 'strict' => true], $question->tools);
        $input = $output = 0;
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $message = $this->send($question, $messages, $tools);
            $input += $message->usage->inputTokens + (int)$message->usage->cacheReadInputTokens + (int)$message->usage->cacheCreationInputTokens;
            $output += $message->usage->outputTokens;
            $stop = self::value($message->stopReason);
            if ($stop !== 'tool_use') {
                return new Answer(self::read($message->content, $stop, $question->schema !== null), self::value($message->model), $input, $output);
            }
            // A resposta volta inteira, como veio: a IA precisa dela para continuar.
            array_push($messages, ['role' => 'assistant', 'content' => $message->content], ['role' => 'user', 'content' => self::results($message->content, $question->tools)]);
        }
        error_log('IA: consultas demais para uma resposta.');
        throw new ShopException('A IA não conseguiu terminar a resposta. Tente de novo.');
    }

    private function send(Question $question, array $messages, array $tools): BetaMessage
    {
        try {
            return $this->client()->beta->messages->create(
                maxTokens: 8000,
                messages: $messages,
                model: Env::get($question->kind === Usage::CHAT ? 'AI_CHAT_MODEL' : 'AI_MODEL', Env::get('AI_MODEL', self::MODEL)),
                fallbacks: 'default',
                outputConfig: ['effort' => 'low'] + ($question->schema ? ['format' => ['type' => 'json_schema', 'schema' => $question->schema]] : []),
                system: [['type' => 'text', 'text' => $question->rules, 'cacheControl' => ['type' => 'ephemeral']]],
                tools: $tools ?: null,
                betas: [self::FALLBACK],
            );
        } catch (APIStatusException $error) {
            // O corpo do erro pode repetir o pedido, então só o tipo vai para o registro.
            error_log("IA: a Anthropic respondeu {$error->status} ({$error->getType()}).");
            throw new ShopException(in_array($error->status, [429, 529], true) ? 'A IA está com muita procura agora. Tente de novo em um minuto.' : 'A IA não respondeu. Tente de novo daqui a pouco.');
        } catch (AnthropicException | \JsonException $error) {
            error_log('IA: ' . $error::class);
            throw new ShopException('Não deu para falar com a IA. Tente de novo daqui a pouco.');
        }
    }

    private static function read(array $content, string $stop, bool $json): array
    {
        if ($stop === 'refusal') {
            throw new ShopException('A IA não quis escrever sobre este pedido. Mude a foto ou o texto e tente de novo.');
        }
        $text = '';
        foreach ($content as $block) {
            $text .= $block->type === 'text' ? $block->text : '';
        }
        $data = $stop !== 'end_turn' ? null : ($json ? json_decode($text, true) : ['text' => $text]);
        if (!is_array($data)) {
            error_log("IA: resposta sem proveito ({$stop}).");
            throw new ShopException('A IA respondeu pela metade. Tente de novo.');
        }
        return $data;
    }

    /** @param list<Tool> $tools */
    private static function results(array $content, array $tools): array
    {
        $tools = array_column($tools, null, 'name');
        $results = [];
        foreach ($content as $block) {
            if ($block->type !== 'tool_use') {
                continue;
            }
            $result = ['type' => 'tool_result', 'toolUseID' => $block->id];
            try {
                $results[] = $result + ['content' => ($tools[$block->name] ?? throw new ShopException('Consulta desconhecida.'))->run((array)$block->input)];
            } catch (ShopException $error) {
                $results[] = $result + ['content' => $error->getMessage(), 'isError' => true];
            }
        }
        return $results;
    }

    private static function value(mixed $value): string
    {
        return $value instanceof \BackedEnum ? (string)$value->value : (string)$value;
    }

    private function client(): Client
    {
        return new Client(apiKey: Env::get('AI_API_KEY'), baseUrl: 'https://api.anthropic.com', requestOptions: [
            'transporter' => $this->transport ?? new Guzzle(['timeout' => self::SECONDS]),
            'maxRetries' => 1,
        ]);
    }
}
