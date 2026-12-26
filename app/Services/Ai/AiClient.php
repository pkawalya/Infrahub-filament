<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Talks to Google Gemini. Everything the app asks an AI goes through here. */
class AiClient
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /** "Latest" names keep working when Google retires a version. */
    private const FALLBACKS = ['gemini-flash-latest', 'gemini-flash-lite-latest', 'gemini-2.5-flash'];

    /** Models think before they answer, and that counts towards the output limit. */
    private const ROOM_TO_THINK = 4096;

    public function isAvailable(): bool
    {
        return filled(config('services.gemini.key'));
    }

    /**
     * Runs $ask with the first model that answers. A whole exchange stays with one
     * model: what one model returns cannot be continued by another.
     *
     * @template T
     *
     * @param  callable(string): T  $ask
     * @return T
     */
    public function withModel(callable $ask): mixed
    {
        if (! $this->isAvailable()) {
            throw new AiUnavailable('AI is not set up yet. Ask your administrator to add the AI key.');
        }

        $started = microtime(true);
        // Models that failed in the last minutes go last.
        $models = collect([config('services.gemini.model'), ...self::FALLBACKS])->unique()->sortBy(fn ($model) => Cache::has('ai-busy:'.$model) ? 1 : 0);
        foreach ($models as $model) {
            try {
                return $ask($model);
            } catch (AiUnavailable $e) {
                $last = $e;
                Cache::put('ai-busy:'.$model, true, 300);
                if (microtime(true) - $started > 40) { // the page would time out
                    break;
                }
            }
        }

        throw $last;
    }

    /**
     * One request.
     *
     * @param  list<array>  $contents
     * @param  list<array>  $tools  function declarations
     * @return array{content: array, text: string, calls: list<array{name: string, args: array, id: ?string}>, tokens: int}
     */
    public function generate(string $model, array $contents, string $system = '', array $tools = [], int $maxTokens = 2048, float $temperature = 0.3, bool $json = false, int $timeout = 20): array
    {
        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens + self::ROOM_TO_THINK,
                'thinkingConfig' => str_contains($model, '2.5') ? ['thinkingBudget' => 1024] : ['thinkingLevel' => 'low'],
            ] + ($json ? ['responseMimeType' => 'application/json'] : []),
        ];
        if ($system !== '') {
            $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
        }
        if ($tools) {
            $payload['tools'] = [['functionDeclarations' => $tools]];
        }

        try {
            $response = Http::withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->connectTimeout(8)->timeout($timeout)->post(self::URL.$model.':generateContent', $payload);
        } catch (ConnectionException $e) {
            Log::warning('AI not reached', ['model' => $model, 'error' => $e->getMessage()]);
            throw new AiUnavailable('The AI service could not be reached. Please try again.');
        }

        if ($response->failed()) {
            Log::warning('AI refused a request', ['model' => $model, 'status' => $response->status(), 'error' => mb_substr((string) $response->json('error.message'), 0, 300)]);
            throw new AiUnavailable($response->status() === 429
                ? 'The AI has reached its limit for now. Please try again in a few minutes.'
                : 'The AI service had a problem. Please try again in a moment.');
        }

        // Decoded as objects and sent back unchanged, so an empty {} does not become [].
        $content = json_decode($response->body())->candidates[0]->content ?? null;
        $text = '';
        $calls = [];
        foreach ($content->parts ?? [] as $part) {
            if (isset($part->functionCall)) {
                $calls[] = ['name' => $part->functionCall->name, 'args' => json_decode(json_encode($part->functionCall->args ?? []), true), 'id' => $part->functionCall->id ?? null];
            } elseif (isset($part->text) && ! ($part->thought ?? false)) {
                $text .= $part->text;
            }
        }
        if ($text === '' && ! $calls) {
            throw new AiUnavailable('The AI gave no answer. Try asking in another way.');
        }

        return ['content' => (array) $content, 'text' => trim($text), 'calls' => $calls, 'tokens' => (int) $response->json('usageMetadata.totalTokenCount')];
    }

    /** One question, one answer. */
    public function text(string $prompt, string $system = '', int $maxTokens = 2048, float $temperature = 0.3, bool $json = false, int $timeout = 20): string
    {
        return $this->withModel(fn ($model) => $this->generate($model, [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            $system, [], $maxTokens, $temperature, $json, $timeout)['text']);
    }

    /** An answer that must be JSON. */
    public function json(string $prompt, string $system = '', int $maxTokens = 2048): array
    {
        $raw = $this->text($prompt, $system, $maxTokens, 0.1, true, 35);
        $data = json_decode(trim(preg_replace('/^```(?:json)?|```$/m', '', $raw)), true);

        return is_array($data) ? $data : throw new AiUnavailable('The AI answer could not be read. Please try again.');
    }
}
