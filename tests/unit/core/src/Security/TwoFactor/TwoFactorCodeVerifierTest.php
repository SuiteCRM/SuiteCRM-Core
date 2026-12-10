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

namespace App\Tests\unit\core\src\Security\TwoFactor;

use App\Module\Users\Entity\User;
use App\Security\TwoFactor\TwoFactorCodeVerifier;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

class TwoFactorCodeVerifierTest extends TestCase
{
    protected TotpAuthenticatorInterface&MockObject $totpAuthenticator;
    protected TwoFactorCodeVerifier $verifier;

    protected function setUp(): void
    {
        $this->totpAuthenticator = $this->createMock(TotpAuthenticatorInterface::class);

        $this->verifier = new TwoFactorCodeVerifier(
            $this->totpAuthenticator,
            new RateLimiterFactory(
                ['id' => 'two_factor_code', 'policy' => 'sliding_window', 'limit' => 2, 'interval' => '1 minute'],
                new InMemoryStorage()
            )
        );
    }

    public function testSetupCodeIsRefusedWhileTotpIsEnabled(): void
    {
        $user = $this->user(true);
        $this->totpAuthenticator->expects(self::never())->method('checkCode');

        self::assertFalse($this->verifier->isSetupCode($user, '123456'));
    }

    public function testSetupCodeChecksAreLimitedEvenForTheCorrectCode(): void
    {
        $user = $this->user(false);
        $this->totpAuthenticator->method('checkCode')->willReturnCallback(
            static fn (User $user, string $code): bool => $code === '123456'
        );

        self::assertFalse($this->verifier->isSetupCode($user, '000000'));
        self::assertFalse($this->verifier->isSetupCode($user, '000001'));

        $this->expectException(TooManyRequestsHttpException::class);
        $this->verifier->isSetupCode($user, '123456');
    }

    protected function user(bool $isTotpEnabled): User&MockObject
    {
        $user = $this->createMock(User::class);
        $user->method('isTotpAuthenticationEnabled')->willReturn($isTotpEnabled);
        $user->method('getTotpSecret')->willReturn('PENDINGSECRET');
        $user->method('getId')->willReturn('user-1');

        return $user;
    }
}
