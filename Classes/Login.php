<?php

declare(strict_types=1);

namespace Antwerpes\ApDocchecklogin;

use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

final class Login
{
    private const ORIGIN = 'https://staging.eisenexperten.de';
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

    public static function verify(RequestFactory $http, array $config, array $pending, array $query): bool
    {
        if (isset($query['error']) || isset($query['dc'])
            || !is_string($query['code'] ?? null) || trim($query['code']) === ''
            || !is_string($query['state'] ?? null) || empty($pending['state'])
            || ($pending['expires'] ?? 0) <= time() || !hash_equals($pending['state'], $query['state'])
        ) {
            return false;
        }
        try {
            $response = $http->request('https://auth.doccheck.com/token', 'POST', [
                'allow_redirects' => false,
                'http_errors' => false,
                'timeout' => 8,
                'form_params' => [
                    'client_id' => $config['clientId'],
                    'client_secret' => $config['clientSecret'],
                    'grant_type' => 'authorization_code',
                    'code' => $query['code'],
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
