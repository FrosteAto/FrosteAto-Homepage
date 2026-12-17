<?php

namespace App\Tests\Functional\Api;

use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * The real limiter config (300 per minute) and the real proxy trust
 * settings, end to end. Buckets are pre-filled rather than hit 300 times.
 */
final class ApiRateLimitTest extends ApiTestCase
{
    private const VISITOR = '203.0.113.9';

    private function exhaust(string $ip): void
    {
        /** @var RateLimiterFactoryInterface $factory */
        $factory = static::getContainer()->get('limiter.api_public');
        $limit = $factory->create($ip)->consume(300);
        self::assertTrue($limit->isAccepted(), 'the configured limit is 300 a minute');
        self::assertFalse($factory->create($ip)->consume(0)->getRemainingTokens() > 0);
    }

    public function testAVisitorOverTheLimitGets429(): void
    {
        $this->exhaust(self::VISITOR);

        $this->client->request('GET', '/api/posts', server: ['REMOTE_ADDR' => self::VISITOR]);

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
    }

    public function testOtherVisitorsAreUnaffected(): void
    {
        $this->exhaust(self::VISITOR);

        $this->get('/api/posts', server: ['REMOTE_ADDR' => '198.51.100.20']);
    }

    public function testTheLimitIsPerVisitorBehindTheProxy(): void
    {
        $this->exhaust(self::VISITOR);

        // Caddy, on the Docker network, forwards the visitor's address.
        $this->client->request('GET', '/api/posts', server: ['REMOTE_ADDR' => '172.18.0.2', 'HTTP_X_FORWARDED_FOR' => self::VISITOR]);

        self::assertResponseStatusCodeSame(429);
    }

    public function testAVisitorCannotDodgeTheLimitByClaimingAPrivateAddress(): void
    {
        $this->exhaust(self::VISITOR);

        // Sent straight from the internet, X-Forwarded-For is not trusted.
        $this->client->request('GET', '/api/posts', server: ['REMOTE_ADDR' => self::VISITOR, 'HTTP_X_FORWARDED_FOR' => '10.0.0.1']);

        self::assertResponseStatusCodeSame(429);
    }

    public function testTheFrontendServerIsNeverLimited(): void
    {
        $this->exhaust('172.18.0.3');

        $this->get('/api/posts', server: ['REMOTE_ADDR' => '172.18.0.3']);
    }

    public function testOnlyTheApiIsLimited(): void
    {
        $this->exhaust(self::VISITOR);

        $this->client->request('GET', '/admin/login', server: ['REMOTE_ADDR' => self::VISITOR]);

        self::assertResponseIsSuccessful();
    }
}
