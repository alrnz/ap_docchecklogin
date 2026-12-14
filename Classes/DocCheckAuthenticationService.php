<?php

namespace Antwerpes\ApDocchecklogin;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2013 antwerpes ag <opensource@antwerpes.de>
 *  All rights reserved
 *
 *  The TYPO3 Extension ap_docchecklogin is licensed under the MIT License
 *
 *  Permission is hereby granted, free of charge, to any person obtaining a copy
 *  of this software and associated documentation files (the "Software"), to deal
 *  in the Software without restriction, including without limitation the rights
 *  to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 *  copies of the Software, and to permit persons to whom the Software is
 *  furnished to do so, subject to the following conditions:
 *
 *  The above copyright notice and this permission notice shall be included in
 *  all copies or substantial portions of the Software.
 *
 *  THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 *  IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 *  FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 *  AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 *  LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 *  OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
 *  THE SOFTWARE.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use TYPO3\CMS\Core\Authentication\AbstractAuthenticationService;
use TYPO3\CMS\Core\Authentication\Event\BeforeRequestTokenProcessedEvent;
use TYPO3\CMS\Core\Security\RequestToken;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

final class DocCheckAuthenticationService extends AbstractAuthenticationService
{
    // Only the verified internal request has this attribute. Never read it from form or URL data.
    public function __invoke(BeforeRequestTokenProcessedEvent $event): void
    {
        if ($event->getUser() instanceof FrontendUserAuthentication
            && $event->getRequest()->getAttribute(self::class) === true
        ) {
            $event->setRequestToken(RequestToken::create('core/user-auth/fe'));
        }
    }

    public function getUser(): array|false
    {
        $verified = $this->authInfo['request']->getAttribute(self::class);
        $config = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ap_docchecklogin'];
        $pid = (int)($config['dummyUserPid'] ?? 0);
        return $verified === true && $pid > 0 && !empty($config['dummyUser'])
            ? $this->fetchUserRecord($config['dummyUser'], 'pid=' . $pid)
            : false;
    }

    public function authUser(array $user): int
    {
        $verified = $this->authInfo['request']->getAttribute(self::class);
        if ($verified === null) {
            return 100;
        }
        $config = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ap_docchecklogin'];
        return $verified === true && $user['username'] === $config['dummyUser']
            && (int)$user['pid'] === (int)$config['dummyUserPid'] ? 200 : 0;
    }
}
