<?php

namespace Antwerpes\ApDocchecklogin\Controller;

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

use Antwerpes\ApDocchecklogin\Login;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;

final class DocCheckAuthenticationController extends ActionController
{
    public function mainAction(): ResponseInterface
    {
        $fe = $this->request->getAttribute('frontend.user');
        if ($fe->getUserId()) {
            $this->view->assign('loggedIn', true);
            return $this->htmlResponse();
        }

        $config = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ap_docchecklogin'];
        if (!Login::configured($this->request->getUri(), $config)
            || ($this->settings['loginId'] ?? '') !== $config['clientId']
        ) {
            return $this->htmlResponse('DocCheck ist derzeit nicht verfügbar.');
        }

        $query = $this->request->getQueryParams();
        $target = Login::localPath($query['redirect_url'] ?? $query['return_url'] ?? '');
        if (!$target && !empty($this->settings['redirect'])) {
            $target = Login::localPath($this->uriBuilder->reset()
                ->setTargetPageUid((int)$this->settings['redirect'])
                ->setLinkAccessRestrictedPages(true)->build());
        }

        // DocCheck Basic does not return OAuth state. Keep the target in this FE session only.
        $fe->setSessionData(Login::class, [
            'clientId' => $config['clientId'],
            'expires' => time() + 600,
            'target' => $target,
        ]);
        $this->view->assignMultiple([
            'clientId' => $config['clientId'],
            'redirectUri' => Login::CALLBACK,
            'startOrigin' => Login::ORIGIN,
        ]);
        return $this->htmlResponse();
    }
}
