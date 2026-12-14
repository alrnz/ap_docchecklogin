<?php

declare(strict_types=1);

namespace Antwerpes\ApDocchecklogin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class Callback implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $uri = $request->getUri();
        // The unmodified German button resolves /de/authorize against its configured base.
        $start = $uri->getPath() === '/de/authorize';
        if (($start && $uri->getScheme() . '://' . $uri->getAuthority() !== Login::ORIGIN)
            || (!$start && $uri->getPath() !== '/fachkreise/dc')
        ) {
            return $handler->handle($request);
        }

        $denied = (new HtmlResponse('DocCheck-Anmeldung fehlgeschlagen.', 403))
            ->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer');
        $config = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ap_docchecklogin'];
        $fe = $request->getAttribute('frontend.user');
        $pending = $fe->getSessionData(Login::class);
        if (!Login::configured($uri, $config) || $request->getMethod() !== 'GET'
            || $fe->getUserId() || !is_array($pending)
        ) {
            return $denied;
        }
        if ($start) {
            $params = $request->getQueryParams();
            if (($params['response_type'] ?? null) !== 'code'
                || ($params['client_id'] ?? null) !== $config['clientId']
                || ($params['redirect_uri'] ?? null) !== Login::CALLBACK
                || ($pending['clientId'] ?? null) !== $config['clientId']
                || ($pending['expires'] ?? 0) <= time() || isset($pending['verifier'])
            ) {
                return $denied;
            }
            $pending['verifier'] = Login::newVerifier();
            $fe->setAndSaveSessionData(Login::class, $pending);
            return (new RedirectResponse(Login::authorizationUrl($config['clientId'], $pending['verifier']), 303))
                ->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer');
        }

        // Consume before exchanging the code, including on failure. No unbound fallback.
        $fe->setAndSaveSessionData(Login::class, null);
        if (!Login::verify(GeneralUtility::makeInstance(RequestFactory::class), $config, $pending, $request->getQueryParams())) {
            return $denied;
        }

        // Let TYPO3 create a fresh session and resolve the shared account's existing groups.
        $login = $request->withUri($uri->withQuery(''))->withQueryParams([])->withCookieParams([])
            ->withParsedBody(['logintype' => 'login'])->withAttribute(DocCheckAuthenticationService::class, true);
        $fe->start($login);
        if (!$fe->getUserId() || $fe->user['username'] !== $config['dummyUser']
            || (int)$fe->user['pid'] !== (int)$config['dummyUserPid']
        ) {
            return $denied;
        }
        $fe->fetchGroupData($login);
        $target = Login::localPath($pending['target'] ?? '');
        if (!$target) {
            $pid = (int)($fe->user['felogin_redirectPid'] ?? 0);
            foreach ($fe->userGroups as $group) {
                $pid = $pid ?: (int)($group['felogin_redirectPid'] ?? 0);
            }
            if ($pid > 0) {
                $target = Login::localPath((string)$request->getAttribute('site')->getRouter()->generateUri($pid));
            }
        }
        return (new RedirectResponse($target ?: '/fachkreise', 303))
            ->withHeader('Cache-Control', 'no-store')->withHeader('Referrer-Policy', 'no-referrer');
    }
}
