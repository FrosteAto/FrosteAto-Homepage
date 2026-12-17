<?php

namespace App\Tests\Unit\EventListener;

use App\EventListener\TwoFactorThrottleListener;
use PHPUnit\Framework\TestCase;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class TwoFactorThrottleListenerTest extends TestCase
{
    private TwoFactorThrottleListener $listener;

    protected function setUp(): void
    {
        // Same settings as config/packages/rate_limiter.yaml.
        $factory = new RateLimiterFactory(
            ['id' => 'two_factor', 'policy' => 'fixed_window', 'limit' => 5, 'interval' => '15 minutes'],
            new InMemoryStorage(),
        );
        $this->listener = new TwoFactorThrottleListener($factory);
    }

    private static function event(string $user = 'admin@example.com'): TwoFactorAuthenticationEvent
    {
        return new TwoFactorAuthenticationEvent(
            new Request(),
            new UsernamePasswordToken(new InMemoryUser($user, null), 'main'),
        );
    }

    private function tryCodes(int $times, string $user = 'admin@example.com'): void
    {
        for ($i = 0; $i < $times; ++$i) {
            $this->listener->onAttempt(self::event($user));
        }
    }

    public function testAllowsFiveAttempts(): void
    {
        $this->expectNotToPerformAssertions();

        $this->tryCodes(5);
    }

    public function testBlocksTheSixthAttemptForFifteenMinutes(): void
    {
        $this->tryCodes(5);

        try {
            $this->tryCodes(1);
            self::fail('Expected the sixth attempt to be blocked.');
        } catch (TooManyLoginAttemptsAuthenticationException $e) {
            $minutes = $e->getMessageData()['%minutes%'];
            self::assertGreaterThanOrEqual(15, $minutes);
            self::assertLessThanOrEqual(16, $minutes, 'the 15-minute window, rounded up');
        }
    }

    public function testACorrectCodeResetsTheCount(): void
    {
        $this->tryCodes(4);
        $this->listener->onSuccess(self::event());

        $this->expectNotToPerformAssertions();
        $this->tryCodes(5);
    }

    public function testCountsEachAdminSeparately(): void
    {
        $this->tryCodes(5, 'one@example.com');

        $this->expectNotToPerformAssertions();
        $this->tryCodes(5, 'two@example.com');
    }

    public function testAnotherAdminsSuccessDoesNotResetTheCount(): void
    {
        $this->tryCodes(5, 'one@example.com');
        $this->listener->onSuccess(self::event('two@example.com'));

        $this->expectException(TooManyLoginAttemptsAuthenticationException::class);
        $this->tryCodes(1, 'one@example.com');
    }
}
