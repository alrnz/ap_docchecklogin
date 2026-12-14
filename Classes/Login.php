<?php

declare(strict_types=1);

namespace Antwerpes\ApDocchecklogin;

use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

final class Login
{
    public const ORIGIN = 'https://staging.eisenexperten.de';
    public const CALLBACK = self::ORIGIN . '/fachkreise/dc';

    public static function configured(UriInterface $uri, array $config): bool
    {
        return $uri->getScheme() . '://' . $uri->getAuthority() === self::ORIGIN
            && is_string($config['clientId'] ?? null) && $config['clientId'] !== ''
            && is_string($config['clientSecret'] ?? null) && $config['clientSecret'] !== '';
    }

    public static function localPath(mixed $url): string
    {
        if (!is_string($url)) {
            return '';
        }
        if (str_starts_with($url, self::ORIGIN . '/')) {
            $url = substr($url, strlen(self::ORIGIN));
        }
        $decoded = rawurldecode($url);
        return str_starts_with($url, '/') && !str_starts_with($decoded, '//')
            && !preg_match('/[\x00-\x1f\x7f\\\\]/', $decoded) ? $url : '';
    }

    public static function newVerifier(): string
    {
        return self::base64Url(random_bytes(32));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function authorizationUrl(string $clientId, #[\SensitiveParameter] string $verifier): string
    {
        // Never forward browser parameters to the provider.
        return 'https://auth.doccheck.com/de/authorize?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => self::CALLBACK,
            'code_challenge' => self::base64Url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function verify(
        RequestFactory $http,
        #[\SensitiveParameter] array $config,
        #[\SensitiveParameter] array $pending,
        #[\SensitiveParameter] array $query
    ): bool {
        if (isset($query['error'])
            || !is_string($query['code'] ?? null) || trim($query['code']) === ''
            || empty($pending['clientId']) || $pending['clientId'] !== $config['clientId']
            || !is_string($pending['verifier'] ?? null)
            || !preg_match('/^[A-Za-z0-9_-]{43}$/D', $pending['verifier'])
            || ($pending['expires'] ?? 0) <= time()
        ) {
            return false;
        }
        try {
            $response = $http->request('https://auth.doccheck.com/token', 'POST', [
                'allow_redirects' => false,
                'http_errors' => false,
                'timeout' => 8,
                'debug' => false,
                'form_params' => [
                    'client_id' => $config['clientId'],
                    'client_secret' => $config['clientSecret'],
                    'grant_type' => 'authorization_code',
                    'code' => $query['code'],
                    'code_verifier' => $pending['verifier'],
                    'redirect_uri' => self::CALLBACK,
                ],
            ]);
            $data = json_decode((string)$response->getBody(), true);
            return $response->getStatusCode() === 200 && !isset($data['error'])
                && is_string($data['access_token'] ?? null) && trim($data['access_token']) !== ''
                && strcasecmp($data['token_type'] ?? '', 'Bearer') === 0;
        } catch (\Throwable) {
            // HTTP exceptions can include credentials. Never forward or log them.
            return false;
        }
    }
}
