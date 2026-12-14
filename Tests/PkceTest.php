<?php

declare(strict_types=1);

use Antwerpes\ApDocchecklogin\Callback;
use Antwerpes\ApDocchecklogin\Login;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;

PHP_SAPI === 'cli' || exit;
require $argv[1];
require_once dirname(__DIR__) . '/Classes/Login.php';
require_once dirname(__DIR__) . '/Classes/Callback.php';

function expectPkce(bool $ok): void
{
    if (!$ok) {
        throw new RuntimeException('Unexpected PKCE result at test line ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
    }
}

final class SimulatedProvider extends RequestFactory
{
    public int $calls = 0;
    private array $codes = [];

    public function __construct(private string $secret) {}

    public function authorize(string $location): string
    {
        expectPkce(str_starts_with($location, 'https://auth.doccheck.com/de/authorize?'));
        parse_str(parse_url($location, PHP_URL_QUERY), $params);
        expectPkce(count($params) === 5 && $params['client_id'] === 'test' && $params['response_type'] === 'code');
        expectPkce($params['redirect_uri'] === Login::CALLBACK && $params['code_challenge_method'] === 'S256');
        expectPkce(preg_match('/^[A-Za-z0-9_-]{43}$/D', $params['code_challenge']) === 1);
        expectPkce(!in_array($params['code_challenge'], $this->codes, true));
        $code = bin2hex(random_bytes(16));
        $this->codes[$code] = $params['code_challenge'];
        return $code;
    }

    public function request(string $uri, string $method = 'GET', array $options = [], ?string $context = null): ResponseInterface
    {
        ++$this->calls;
        $form = $options['form_params'];
        $expected = $this->codes[$form['code']] ?? null;
        unset($this->codes[$form['code']]);
        $proof = sodium_bin2base64(hash('sha256', $form['code_verifier'], true), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        if (!$expected || !hash_equals($expected, $proof) || $form['client_secret'] !== $this->secret
            || $form['client_id'] !== 'test' || $form['redirect_uri'] !== Login::CALLBACK
            || $options['debug'] !== false
        ) {
            return new JsonResponse(['error' => 'invalid_grant'], 400);
        }
        return new JsonResponse(['token_type' => 'Bearer', 'access_token' => 'synthetic']);
    }
}

final class TestSession
{
    public ?int $uid = null;
    public array $user = ['username' => 'test', 'pid' => 44];
    public ?array $pending;

    public function __construct()
    {
        $this->pending = ['clientId' => 'test', 'expires' => time() + 600, 'target' => '/protected'];
    }

    public function getSessionData(string $key): ?array { return $this->pending; }
    public function setAndSaveSessionData(string $key, ?array $data): void { $this->pending = $data; }
    public function getUserId(): ?int { return $this->uid; }
    public function start(ServerRequestInterface $request): void { $this->uid = 1; }
    public function fetchGroupData(ServerRequestInterface $request): void {}
}

$config = ['clientId' => 'test', 'clientSecret' => bin2hex(random_bytes(32)), 'dummyUser' => 'test', 'dummyUserPid' => 44];
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ap_docchecklogin'] = $config;
$provider = new SimulatedProvider($config['clientSecret']);
$handler = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new RuntimeException('Unexpected route');
    }
};
$run = static function (TestSession $session, string $url, array $params) use ($handler): ResponseInterface {
    $request = (new ServerRequest($url))->withQueryParams($params)->withAttribute('frontend.user', $session);
    return (new Callback())->process($request, $handler);
};
$start = static function (TestSession $session) use ($run): ResponseInterface {
    return $run($session, Login::ORIGIN . '/de/authorize', [
        'client_id' => 'test', 'response_type' => 'code', 'redirect_uri' => Login::CALLBACK,
    ]);
};
$finish = static function (TestSession $session, string $code) use ($provider, $run): int {
    GeneralUtility::addInstance(RequestFactory::class, $provider);
    return $run($session, Login::CALLBACK, ['code' => $code])->getStatusCode();
};

$a = new TestSession();
$b = new TestSession();
$first = $start($a);
expectPkce($first->getStatusCode() === 303 && $first->getHeaderLine('Cache-Control') === 'no-store');
expectPkce(!str_contains($first->getHeaderLine('Location'), $a->pending['verifier']));
$codeA = $provider->authorize($first->getHeaderLine('Location'));
$codeB = $provider->authorize($start($b)->getHeaderLine('Location'));
expectPkce($start($a)->getStatusCode() === 403);
expectPkce($finish($a, $codeB) === 403 && $a->uid === null && $a->pending === null);
expectPkce($finish($b, $codeA) === 403 && $b->uid === null);
expectPkce($provider->calls === 2);
echo "Rejected swapped transactions\n";

$c = new TestSession();
$codeC = $provider->authorize($start($c)->getHeaderLine('Location'));
$copy = clone $c;
expectPkce($finish(new TestSession(), $codeC) === 403);
$expired = clone $c;
$expired->pending['expires'] = time() - 1;
expectPkce($finish($expired, $codeC) === 403);
expectPkce($provider->calls === 2);
echo "Rejected missing binding and expired transaction before POST\n";
expectPkce($finish($c, $codeC) === 303 && $c->uid === 1 && $c->pending === null);
$c->uid = null;
expectPkce($finish($c, $codeC) === 403 && $provider->calls === 3);
expectPkce($finish($copy, $codeC) === 403 && $provider->calls === 4 && $copy->uid === null);
echo "Accepted matching S256 proof and rejected session and code replay\n";

$unbound = new TestSession();
$start($unbound);
expectPkce($finish($unbound, bin2hex(random_bytes(16))) === 403 && $unbound->uid === null);
echo "Rejected code with no provider-side challenge\n";
