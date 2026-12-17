<?php

namespace App\Tests\Functional\Security;

use App\Tests\Support\AppWebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Sweeps every route the app has, so a route added later is covered
 * without anyone remembering to add a test for it.
 */
final class AccessControlTest extends AppWebTestCase
{
    /** Reachable while signed out, on purpose (security.yaml access_control). */
    private const PUBLIC_ADMIN_ROUTES = ['admin_login', 'admin_logout', 'admin_session_check'];

    /** Only reachable half-way through signing in. */
    private const TWO_FACTOR_ROUTES = ['2fa_login', '2fa_login_check'];

    /**
     * @return array<string, array{string, string}> route name => [method, url]
     */
    private function adminRoutes(): array
    {
        $routes = [];
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/admin')) {
                continue;
            }
            $url = preg_replace('/\{[^}]+\}/', '1', $route->getPath());
            $methods = $route->getMethods() ?: ['GET'];
            $routes[$name] = [\in_array('GET', $methods, true) ? 'GET' : $methods[0], $url];
        }

        return $routes;
    }

    public function testFindsTheAdminRoutes(): void
    {
        self::assertGreaterThan(50, \count($this->adminRoutes()), 'the sweep below must actually see the routes');
    }

    public function testEveryAdminRouteSendsStrangersToTheLoginPage(): void
    {
        $leaks = [];
        foreach ($this->adminRoutes() as $name => [$method, $url]) {
            if (\in_array($name, [...self::PUBLIC_ADMIN_ROUTES, ...self::TWO_FACTOR_ROUTES], true)) {
                continue;
            }

            $this->client->request($method, $url);
            $response = $this->client->getResponse();
            if (!$response->isRedirect('http://localhost/admin/login')) {
                $leaks[] = "$method $url ($name) answered {$response->getStatusCode()}";
            }
        }

        self::assertSame([], $leaks);
    }

    public function testTheTwoFactorStepNeedsAPasswordFirst(): void
    {
        foreach (['/admin/2fa', '/admin/2fa_check'] as $url) {
            $this->client->request('GET', $url);

            self::assertResponseRedirects('http://localhost/admin/login', message: $url);
        }
    }

    public function testEveryAdminRouteIsForbiddenToANonAdmin(): void
    {
        $user = $this->admin('viewer@example.com');
        $user->setRoles([]);
        $this->em()->flush();
        $this->logIn($user);

        $leaks = [];
        foreach ($this->adminRoutes() as $name => [$method, $url]) {
            if (\in_array($name, [...self::PUBLIC_ADMIN_ROUTES, ...self::TWO_FACTOR_ROUTES], true)) {
                continue;
            }

            $this->client->request($method, $url);
            if (403 !== $this->client->getResponse()->getStatusCode()) {
                $leaks[] = "$method $url ($name) answered {$this->client->getResponse()->getStatusCode()}";
            }
        }

        self::assertSame([], $leaks);
    }

    public function testTheLoginPageIsPublic(): void
    {
        $this->client->request('GET', '/admin/login');

        self::assertResponseIsSuccessful();
    }

    public function testTheSessionCheckAnswersEveryoneWithoutRedirectLoops(): void
    {
        $this->client->request('GET', '/admin/session-check');
        self::assertResponseRedirects('/admin/login');

        $this->logIn();
        $this->client->request('GET', '/admin/session-check');
        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
    }

    public function testTheSessionCheckIsNotRememberedAsWhereToGoAfterLogin(): void
    {
        $this->client->request('GET', '/admin/session-check');

        self::assertNull($this->client->getRequest()->getSession()->get('_security.main.target_path'));

        // Whereas a real admin page is remembered.
        $this->client->request('GET', '/admin/tag');
        self::assertStringEndsWith('/admin/tag', (string) $this->client->getRequest()->getSession()->get('_security.main.target_path'));
    }

    public function testTheSessionCheckOnlyAnswersGet(): void
    {
        $this->client->request('POST', '/admin/session-check');

        self::assertResponseStatusCodeSame(405);
    }

    public function testMutatingAdminEndpointsOnlyAcceptPost(): void
    {
        $this->logIn();

        foreach ([
            '/admin/photos/1/toggle-featured',
            '/admin/albums/1/set-cover-photo/1',
            '/admin/photos/backfill-thumbnails/run',
            '/admin/photos/backfill-settings/run',
            '/admin/photos/backfill-gps/run',
        ] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(405, $url);
        }
    }

    public function testAdminPagesAreNeverCachedForOthers(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/photo');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }
}
