<?php
declare(strict_types=1);

namespace ApexCms;

/**
 * Official PHP client for Apex CMS (Modern Headless CMS).
 * Zero dependencies (cURL only, PHP 8.0+).
 *
 *   $cms = new \ApexCms\Client('https://apexcms.id', 'cms_...');
 *   $posts = $cms->content('posts')->list(['limit' => 10]);
 */
final class ApexError extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0)
    {
        parent::__construct($message);
    }
}

final class Content
{
    public function __construct(private Client $client, private string $slug) {}

    public function list(array $options = []): array
    {
        $query = [];
        foreach (['status', 'search', 'sort', 'limit', 'page', 'locale'] as $k) {
            if (!empty($options[$k])) $query[$k] = $options[$k];
        }
        foreach (['populate', 'fields'] as $k) {
            if (!empty($options[$k])) {
                $query[$k] = is_array($options[$k]) ? implode(',', $options[$k]) : $options[$k];
            }
        }
        $body = $this->client->request('GET', "/api/content/{$this->slug}", $query);
        $meta = $body['meta'] ?? [];
        return [
            'items' => $body['data'] ?? [],
            'total' => $meta['total'] ?? 0,
            'page' => $meta['page'] ?? 1,
            'limit' => $meta['limit'] ?? ($options['limit'] ?? 50),
            'pageCount' => $meta['pageCount'] ?? 1,
        ];
    }

    public function get(string $idOrSlug, array $options = []): array
    {
        $query = [];
        if (!empty($options['locale'])) $query['locale'] = $options['locale'];
        if (!empty($options['populate'])) {
            $query['populate'] = is_array($options['populate']) ? implode(',', $options['populate']) : $options['populate'];
        }
        return $this->client->request('GET', "/api/content/{$this->slug}/{$idOrSlug}", $query)['data'];
    }

    public function create(array $data, array $options = []): array
    {
        $payload = ['data' => $data];
        foreach (['status', 'slug', 'publishAt'] as $k) {
            if (!empty($options[$k])) $payload[$k] = $options[$k];
        }
        return $this->client->request('POST', "/api/content/{$this->slug}", [], $payload)['data'];
    }

    public function update(string $id, array $patch): array
    {
        return $this->client->request('PUT', "/api/content/{$this->slug}/{$id}", [], $patch)['data'];
    }

    public function publish(string $id): array
    {
        return $this->update($id, ['status' => 'published']);
    }

    public function remove(string $id): array
    {
        return $this->client->request('DELETE', "/api/content/{$this->slug}/{$id}")['data'];
    }
}

final class Media
{
    public function __construct(private Client $client) {}

    public function list(): array
    {
        return $this->client->request('GET', '/api/media')['data'];
    }

    public function import(array $options): array
    {
        return $this->client->request('POST', '/api/media/import', [], $options)['data'];
    }

    public function transformUrl(string $mediaId, array $options = []): string
    {
        $params = ['id' => $mediaId];
        foreach (['w', 'h', 'fit', 'q', 'format'] as $k) {
            if (!empty($options[$k])) $params[$k] = $options[$k];
        }
        return $this->client->baseUrl() . '/api/media/transform?' . http_build_query($params);
    }
}

final class Client
{
    private string $baseUrl;
    public readonly Media $media;

    public function __construct(string $baseUrl, private ?string $apiKey = null)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->media = new Media($this);
    }

    public function baseUrl(): string { return $this->baseUrl; }

    public function content(string $slug): Content { return new Content($this, $slug); }

    public function collections(): array
    {
        return $this->request('GET', '/api/collections')['data'];
    }

    public function graphql(string $query, array $variables = []): array
    {
        $body = $this->request('POST', '/api/graphql', [], ['query' => $query, 'variables' => $variables], true);
        if (!empty($body['errors'])) {
            throw new ApexError($body['errors'][0]['message'] ?? 'GraphQL error');
        }
        return $body['data'] ?? [];
    }

    public function submitForm(string $form, array $data): array
    {
        return $this->request('POST', "/api/forms/{$form}", [], $data)['data'];
    }

    public function comments(string $collection, string $slug): array
    {
        return $this->request('GET', "/api/comments/{$collection}/{$slug}")['data'];
    }

    public function postComment(string $collection, string $slug, string $name, string $body, ?string $email = null): array
    {
        $payload = ['authorName' => $name, 'body' => $body];
        if ($email) $payload['authorEmail'] = $email;
        return $this->request('POST', "/api/comments/{$collection}/{$slug}", [], $payload)['data'];
    }

    public function trackView(string $path, array $options = []): array
    {
        return $this->request('POST', '/api/analytics/view', [], ['path' => $path] + $options)['data'];
    }

    public function translate(array $texts, string $targetLang): array
    {
        return $this->request('POST', '/api/ai/translate', [], ['texts' => $texts, 'targetLang' => $targetLang])['data']['texts'];
    }

    public function request(string $method, string $path, array $query = [], ?array $payload = null, bool $raw = false): array
    {
        $url = $this->baseUrl . $path;
        if ($query) $url .= '?' . http_build_query($query);
        $headers = ['Accept: application/json', 'User-Agent: apex-cms-php/1.0.0'];
        if ($this->apiKey) $headers[] = 'x-api-key: ' . $this->apiKey;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [...$headers, 'Content-Type: application/json']);
        }
        $text = curl_exec($ch);
        if ($text === false) {
            throw new ApexError('cURL: ' . curl_error($ch));
        }
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $body = json_decode($text, true) ?? [];
        if (!$raw && ($status >= 400 || ($body['success'] ?? true) === false)) {
            throw new ApexError($body['error'] ?? "HTTP {$status}", $status);
        }
        return $body;
    }
}
