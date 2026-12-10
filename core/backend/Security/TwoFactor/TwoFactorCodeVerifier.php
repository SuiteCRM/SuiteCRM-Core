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

namespace App\Security\TwoFactor;

use App\Module\Users\Entity\User;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;

class TwoFactorCodeVerifier
{
    public function __construct(
        protected TotpAuthenticatorInterface $totpAuthenticator,
        protected RateLimiterFactory $twoFactorCodeLimiter,
    ) {
    }

    /**
     * A matching backup code is not saved as used: every caller then clears or replaces all of them.
     *
     * @throws TooManyRequestsHttpException
     */
    public function isCurrentFactor(User $user, string $code): bool
    {
        if ($code === '' || !$user->isTotpAuthenticationEnabled()) {
            return false;
        }

        return $this->checkWithinLimit(
            $user,
            fn (): bool => $this->totpAuthenticator->checkCode($user, $code) || $user->isBackupCode($code)
        );
    }

    /**
     * @throws TooManyRequestsHttpException
     */
    public function isSetupCode(User $user, string $code): bool
    {
        if ($code === '' || $user->isTotpAuthenticationEnabled() || empty($user->getTotpSecret())) {
            return false;
        }

        return $this->checkWithinLimit($user, fn (): bool => $this->totpAuthenticator->checkCode($user, $code));
    }

    /**
     * @throws TooManyRequestsHttpException
     */
    protected function checkWithinLimit(User $user, callable $check): bool
    {
        $limiter = $this->twoFactorCodeLimiter->create($user->getId());
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(0, $limit->getRetryAfter()->getTimestamp() - time()));
        }

        $isValid = $check();
        if ($isValid) {
            $limiter->reset();
        }

        return $isValid;
    }
}
