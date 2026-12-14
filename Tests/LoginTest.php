<?php

declare(strict_types=1);

use Antwerpes\ApDocchecklogin\Login;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Uri;

PHP_SAPI === 'cli' || exit;
require $argv[1];
require_once dirname(__DIR__) . '/Classes/Login.php';

function check(bool $result): void
{
    if (!$result) {
        throw new RuntimeException('Unexpected DocCheck login result');
    }
}

$http = new class extends RequestFactory {
    public int $calls = 0;
    public int $status = 200;
    public array $data = ['token_type' => 'Bearer', 'access_token' => 'synthetic'];

    public function __construct() {}

    public function request(string $uri, string $method = 'GET', array $options = [], ?string $context = null): ResponseInterface
    {
        ++$this->calls;
        check($uri === 'https://auth.doccheck.com/token' && $method === 'POST');
        check($options['allow_redirects'] === false && $options['http_errors'] === false);
        check($options['form_params']['redirect_uri'] === Login::CALLBACK);
        check($options['form_params']['grant_type'] === 'authorization_code');
        if (!$this->status) {
            throw new RuntimeException('Offline');
        }
        return new JsonResponse($this->data, $this->status);
    }
};
$config = ['clientId' => 'test', 'clientSecret' => bin2hex(random_bytes(16))];
$pending = ['state' => bin2hex(random_bytes(32)), 'expires' => time() + 60];
$query = ['code' => 'synthetic', 'state' => $pending['state']];
check(Login::configured(new Uri(Login::CALLBACK), $config));
check(!Login::configured(new Uri('https://example.org/'), $config));
check(!Login::configured(new Uri(Login::CALLBACK), []));
foreach ([[], ['code' => ''], ['code' => []], ['state' => 'wrong'], ['error' => 'denied']] as $invalid) {
    check(!Login::verify($http, $config, $pending, $invalid ? $invalid + $query : []));
}
check(!Login::verify($http, $config, ['expires' => 0] + $pending, $query));
check($http->calls === 0);
check(Login::verify($http, $config, $pending, $query));
foreach ([400, 302, 500, 0] as $http->status) {
    check(!Login::verify($http, $config, $pending, $query));
}
$http->status = 200;
foreach ([[], ['error' => 'invalid_grant'], ['access_token' => ''], ['token_type' => 'other']] as $http->data) {
    check(!Login::verify($http, $config, $pending, $query));
}
check(Login::localPath('https://staging.eisenexperten.de/protected') === '/protected');
foreach (['//example.org', '/%2fexample.org', '/\\example.org', 'https://example.org', []] as $url) {
    check(Login::localPath($url) === '');
}
echo "DocCheck OK\n";
