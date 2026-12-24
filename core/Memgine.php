<?php

namespace mara\core;

final class Memgine
{
    public static function enabled(): bool
    {
        return self::key() !== '';
    }

    private static function key(): string
    {
        return trim((string)App::get('system.memgine_key', defined('MEMGINE_API_KEY') ? MEMGINE_API_KEY : ''));
    }

    public static function url(): string
    {
        return rtrim((string)App::get('system.memgine_url', 'http://127.0.0.1:8079'), '/');
    }

    public static function timeout(): int
    {
        return (int)App::get('system.memgine_search_timeout_ms', 4000);
    }

    public static function library(string $action, int $user, array $fields = []): array
    {
        if (!in_array($action, ['search', 'list', 'upload', 'get', 'delete', 'analyze', 'description', 'description-save'], true)) {
            throw new \RuntimeException('library_disabled');
        }
        if (!self::enabled()) {
            return LocalLibrary::request($action, $user, $fields);
        }
        return self::request('library/'.$action, $user, 0, null, $fields, 200);
    }

    public static function search(int $user, int $model, int $chat, string $query): array
    {
        return array_column(self::searchRecords($user, $model, $chat, $query), 'text');
    }

    public static function searchTraced(int $user, int $model, int $chat, int $message, string $query): array
    {
        return self::request('search', $user, $model, $chat,
            ['query' => $query, 'trace' => true, 'message_id' => (string)$message], 200);
    }

    public static function diagnostics(int $user, int $model, int $chat, array $fields): array
    {
        return self::request('diagnostics', $user, $model, $chat, $fields, 200);
    }

    public static function searchRecords(int $user, int $model, int $chat, string $query): array
    {
        if ($query === '') {
            return [];
        }

        $response = self::request('search', $user, $model, $chat, ['query' => $query], 200);
        if (!is_array($response['memories'] ?? null)) {
            throw new \RuntimeException('Invalid Memgine search response.');
        }

        return $response['memories'];
    }

    public static function ingest(int $user, int $model, int $chat, int $messageId, string $text, bool $reviewRequired, array $history = []): array
    {
        return self::request('ingest', $user, $model, $chat, [
            'message_id' => (string)$messageId,
            'review_required' => $reviewRequired,
            'history' => $history,
            'text' => $text,
        ], 202);
    }

    public static function job(int $user, int $model, string $jobId): array
    {
        return self::request('review', $user, $model, null, ['job_id' => $jobId], 200);
    }

    public static function reviews(int $user, int $model): array
    {
        $response = self::request('reviews', $user, $model, null, [], 200);
        $next = $response['next'] ?? null;
        if ($next === null) {
            return [];
        }
        return [
            'total' => (int)$response['total'],
            'job_id' => $next['job_id'],
            'source' => $next['source'],
            'proposal' => json_encode($next['proposal'], JSON_THROW_ON_ERROR),
            'previous' => $next['previous'] ?? null,
        ];
    }

    public static function review(int $user, int $model, array $fields): void
    {
        self::request('review', $user, $model, null, $fields, 200);
    }

    private static function request(string $action, int $user, int $model, ?int $chat, array $fields, int $expectedStatus): array
    {
        $body = json_encode([
            'user_id' => (string)$user,
            'model_id' => (string)$model,
        ] + ($chat === null ? [] : ['conversation_id' => (string)$chat]) + $fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $library = str_starts_with($action, 'library/');
        $request = curl_init(self::url() . ($library ? '/v1/' : '/v1/memory/') . $action);
        curl_setopt_array($request, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . self::key(),
            ],
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT_MS => $library ? 2000 : 300,
            CURLOPT_TIMEOUT_MS => $library ? 30000 : ($action === 'search' ? self::timeout() : 1000),
        ]);
        $response = curl_exec($request);
        $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        if ($response === false || $status !== $expectedStatus) {
            if ($library) {
                $failure = is_string($response) ? json_decode($response, true) : null;
                $code = $failure['error'] ?? '';
                throw new \RuntimeException(is_string($code) && preg_match('/^library_[a-z_]+$/D', $code) ? $code : 'library_connection');
            }
            throw new \RuntimeException("Memgine {$action} failed (HTTP {$status}, cURL " . curl_errno($request) . ": " . curl_error($request) . ").");
        }

        return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    }
}
