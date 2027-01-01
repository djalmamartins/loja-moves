<?php

declare(strict_types=1);

namespace Source\Services\Shop\Ai;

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
    /** Se o modelo recusar o pedido, a própria Anthropic tenta com outro. */
    private const FALLBACK = 'server-side-fallback-2026-07-01';

    public function __construct(private readonly ?ClientInterface $transport = null)
    {
    }

    public function real(): bool
    {
        return true;
    }

    public function ask(Question $question): Answer
    {
        $content = array_map(static fn(string $photo): array => ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($photo)]], $question->photos);
        $content[] = ['type' => 'text', 'text' => $question->text];
        try {
            $message = $this->client()->beta->messages->create(
                maxTokens: 8000,
                messages: [['role' => 'user', 'content' => $content]],
                model: Env::get('AI_MODEL', self::MODEL),
                fallbacks: 'default',
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $question->schema]],
                system: $question->rules,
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
        $stop = $message->stopReason instanceof \BackedEnum ? $message->stopReason->value : (string)$message->stopReason;
        if ($stop === 'refusal') {
            throw new ShopException('A IA não quis escrever sobre este pedido. Mude a foto ou o texto e tente de novo.');
        }
        $text = '';
        foreach ($message->content as $block) {
            $text .= $block->type === 'text' ? $block->text : '';
        }
        $data = $stop === 'end_turn' ? json_decode($text, true) : null;
        if (!is_array($data)) {
            error_log("IA: resposta sem proveito ({$stop}).");
            throw new ShopException('A IA respondeu pela metade. Tente de novo.');
        }
        $usage = $message->usage;
        return new Answer($data, $message->model instanceof \BackedEnum ? $message->model->value : (string)$message->model, $usage->inputTokens + (int)$usage->cacheReadInputTokens + (int)$usage->cacheCreationInputTokens, $usage->outputTokens);
    }

    private function client(): Client
    {
        return new Client(apiKey: Env::get('AI_API_KEY'), baseUrl: 'https://api.anthropic.com', requestOptions: [
            'transporter' => $this->transport ?? new Guzzle(['timeout' => self::SECONDS]),
            'maxRetries' => 1,
        ]);
    }
}
