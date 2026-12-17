<?php

namespace App\Tests\Support;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

abstract class AppWebTestCase extends WebTestCase
{
    use CreatesContent;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel for the whole test, so the in-memory file storages
        // keep their files from one request to the next.
        $this->client->disableReboot();
        StatefulCaches::clear(static::getContainer());
    }

    /**
     * Signs in straight past the login form and 2FA (see LoginTest for those).
     * "admin" is the firewall's shared session context in security.yaml.
     */
    protected function logIn(?User $user = null): User
    {
        $user ??= $this->admin();
        $this->client->loginUser($user, 'admin');
        // loginUser() also plants the token in this kernel's token storage;
        // drop it so, as in production, only the session cookie signs in.
        static::getContainer()->get('security.untracked_token_storage')->setToken(null);

        return $user;
    }

    /**
     * A same-origin POST, the way the admin pages' fetch() calls send it:
     * the stateless CSRF token placeholder plus a matching Origin header.
     *
     * @param array<string, string> $parameters
     */
    protected function postFromAdmin(string $url, array $parameters = [], string $origin = 'http://localhost'): Crawler
    {
        return $this->client->request('POST', $url, ['_token' => 'csrf-token'] + $parameters, [], ['HTTP_ORIGIN' => $origin]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
