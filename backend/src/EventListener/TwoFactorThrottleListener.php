<?php

namespace App\EventListener;

use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * Caps 2FA code attempts per admin. login_throttling alone isn't enough:
 * it resets on every correct password, so someone who has the password
 * could log in again and again for fresh guesses at the code. This limiter
 * only resets on a correct code.
 */
class TwoFactorThrottleListener
{
    public function __construct(
        #[Target('two_factor')] private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[AsEventListener(event: TwoFactorAuthenticationEvents::ATTEMPT)]
    public function onAttempt(TwoFactorAuthenticationEvent $event): void
    {
        // Every attempt counts, consumed up front so parallel guesses can't
        // slip past a check-then-count gap.
        $limit = $this->limiter->create($event->getToken()->getUserIdentifier())->consume();

        if (!$limit->isAccepted()) {
            $minutes = (int) ceil(($limit->getRetryAfter()->getTimestamp() - time()) / 60);
            throw new TooManyLoginAttemptsAuthenticationException(max(1, $minutes));
        }
    }

    #[AsEventListener(event: TwoFactorAuthenticationEvents::SUCCESS)]
    public function onSuccess(TwoFactorAuthenticationEvent $event): void
    {
        $this->limiter->create($event->getToken()->getUserIdentifier())->reset();
    }
}
