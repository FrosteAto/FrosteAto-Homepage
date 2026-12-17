<?php

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\ApiRateLimitSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class ApiRateLimitSubscriberTest extends TestCase
{
    private const LIMIT = 3;

    private ApiRateLimitSubscriber $subscriber;

    protected function setUp(): void
    {
        $factory = new RateLimiterFactory(
            ['id' => 'api_public', 'policy' => 'sliding_window', 'limit' => self::LIMIT, 'interval' => '1 minute'],
            new InMemoryStorage(),
        );
        $this->subscriber = new ApiRateLimitSubscriber($factory);
    }

    private function send(string $path, ?string $ip = '203.0.113.7', int $type = HttpKernelInterface::MAIN_REQUEST): void
    {
        $request = Request::create($path);
        if (null === $ip) {
            $request->server->remove('REMOTE_ADDR');
        } else {
            $request->server->set('REMOTE_ADDR', $ip);
        }

        ($this->subscriber)(new RequestEvent($this->createStub(HttpKernelInterface::class), $request, $type));
    }

    private function sendTimes(int $times, string $path = '/api/photos', ?string $ip = '203.0.113.7'): void
    {
        for ($i = 0; $i < $times; ++$i) {
            $this->send($path, $ip);
        }
    }

    public function testAllowsRequestsUpToTheLimit(): void
    {
        $this->expectNotToPerformAssertions();

        $this->sendTimes(self::LIMIT);
    }

    public function testRejectsTheRequestAfterTheLimitWithRetryAfter(): void
    {
        $this->sendTimes(self::LIMIT);

        try {
            $this->send('/api/photos');
            self::fail('Expected the request to be rejected.');
        } catch (TooManyRequestsHttpException $e) {
            self::assertSame(429, $e->getStatusCode());
            self::assertGreaterThanOrEqual(1, (int) $e->getHeaders()['Retry-After']);
            self::assertLessThanOrEqual(61, (int) $e->getHeaders()['Retry-After'], 'the 1-minute window, rounded up');
        }
    }

    public function testCountsEveryApiPathAgainstTheSameBucket(): void
    {
        $this->send('/api/photos');
        $this->send('/api/albums');
        $this->send('/api/posts?slug=x');

        $this->expectException(TooManyRequestsHttpException::class);
        $this->send('/api/tags');
    }

    public function testKeepsASeparateBucketPerIp(): void
    {
        $this->sendTimes(self::LIMIT, ip: '203.0.113.7');

        $this->expectNotToPerformAssertions();
        $this->sendTimes(self::LIMIT, ip: '198.51.100.20');
    }

    public function testIgnoresPathsOutsideTheApi(): void
    {
        $this->expectNotToPerformAssertions();

        $this->sendTimes(self::LIMIT * 3, '/admin/login');
        $this->sendTimes(self::LIMIT * 3, '/media/photos/a.jpg');
    }

    public function testIgnoresSubRequests(): void
    {
        $this->expectNotToPerformAssertions();

        for ($i = 0; $i < self::LIMIT * 3; ++$i) {
            $this->send('/api/photos', type: HttpKernelInterface::SUB_REQUEST);
        }
    }

    public static function internalAddresses(): iterable
    {
        yield 'docker network' => ['172.18.0.5'];
        yield '10/8' => ['10.1.2.3'];
        yield '192.168/16' => ['192.168.1.10'];
        yield 'loopback' => ['127.0.0.1'];
        yield 'ipv6 loopback' => ['::1'];
    }

    #[DataProvider('internalAddresses')]
    public function testNeverLimitsTheFrontendsServerSideCalls(string $ip): void
    {
        $this->expectNotToPerformAssertions();

        $this->sendTimes(self::LIMIT * 3, ip: $ip);
    }

    public function testDoesNotLimitRequestsWithNoClientAddress(): void
    {
        $this->expectNotToPerformAssertions();

        $this->sendTimes(self::LIMIT * 3, ip: null);
    }
}
