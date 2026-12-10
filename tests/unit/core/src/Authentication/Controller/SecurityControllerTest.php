<?php
/**
 * SuiteCRM is a customer relationship management program developed by SuiteCRM Ltd.
 * Copyright (C) 2026 SuiteCRM Ltd.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUITECRM, SUITECRM DISCLAIMS THE
 * WARRANTY OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License
 * version 3, these Appropriate Legal Notices must retain the display of the
 * "Supercharged by SuiteCRM" logo. If the display of the logos is not reasonably
 * feasible for technical reasons, the Appropriate Legal Notices must display
 * the words "Supercharged by SuiteCRM".
 */

namespace App\Tests\unit\core\src\Authentication\Controller;

use App\Authentication\Controller\SecurityController;
use App\Authentication\LegacyHandler\Authentication;
use App\Authentication\LegacyHandler\UserHandler;
use App\Data\LegacyHandler\PreparedStatementHandler;
use App\Engine\LegacyHandler\CacheManagerHandler;
use App\Module\Users\Entity\User;
use App\Security\TwoFactor\BackupCodeIssuer;
use App\Security\TwoFactor\TwoFactorCodeVerifier;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Annotation\Route;

class SecurityControllerTest extends TestCase
{
    protected PreparedStatementHandler&MockObject $preparedStatementHandler;
    protected SecurityController $controller;

    protected function setUp(): void
    {
        $this->preparedStatementHandler = $this->createMock(PreparedStatementHandler::class);

        $this->controller = new SecurityController(
            $this->createMock(Authentication::class),
            new RequestStack(),
            $this->createMock(EntityManagerInterface::class),
            $this->preparedStatementHandler,
            $this->createMock(UserHandler::class),
            $this->createMock(CacheManagerHandler::class),
        );
    }

    public function testEnableFinalizeAcceptsOnlyPost(): void
    {
        $method = new ReflectionMethod(SecurityController::class, 'enableFinalize2fa');
        $route = $method->getAttributes(Route::class)[0]->newInstance();

        self::assertSame(['POST'], $route->getMethods());
    }

    public function testEnableFinalizeRefusesWhileTotpIsEnabled(): void
    {
        $user = $this->createMock(User::class);
        $user->method('isTotpAuthenticationEnabled')->willReturn(true);

        $codeVerifier = $this->createMock(TwoFactorCodeVerifier::class);
        $codeVerifier->expects(self::never())->method('isSetupCode');

        $backupCodeIssuer = $this->createMock(BackupCodeIssuer::class);
        $backupCodeIssuer->expects(self::never())->method('issue');

        $this->preparedStatementHandler->expects(self::never())->method('update');

        $response = $this->controller->enableFinalize2fa(
            $user,
            $this->createMock(Security::class),
            $this->finalizeRequest('123456'),
            $codeVerifier,
            $backupCodeIssuer
        );

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
    }

    public function testEnableFinalizeAnswersTooManyRequestsOnceTheCodeLimitIsReached(): void
    {
        $user = $this->createMock(User::class);
        $user->method('isTotpAuthenticationEnabled')->willReturn(false);
        $user->method('getTotpSecret')->willReturn('PENDINGSECRET');
        $user->method('getId')->willReturn('user-1');

        $totpAuthenticator = $this->createMock(TotpAuthenticatorInterface::class);
        $totpAuthenticator->method('checkCode')->willReturn(false);

        $codeVerifier = new TwoFactorCodeVerifier(
            $totpAuthenticator,
            new RateLimiterFactory(
                ['id' => 'two_factor_code', 'policy' => 'sliding_window', 'limit' => 1, 'interval' => '1 minute'],
                new InMemoryStorage()
            )
        );

        $backupCodeIssuer = $this->createMock(BackupCodeIssuer::class);
        $backupCodeIssuer->expects(self::never())->method('issue');

        $security = $this->createMock(Security::class);
        $this->controller->enableFinalize2fa($user, $security, $this->finalizeRequest('000000'), $codeVerifier, $backupCodeIssuer);
        $response = $this->controller->enableFinalize2fa($user, $security, $this->finalizeRequest('000001'), $codeVerifier, $backupCodeIssuer);

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
    }

    protected function finalizeRequest(string $authCode): Request
    {
        return Request::create(
            '/2fa/enable-finalize',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['auth_code' => $authCode])
        );
    }
}
