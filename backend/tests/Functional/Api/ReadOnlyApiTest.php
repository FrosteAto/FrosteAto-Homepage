<?php

namespace App\Tests\Functional\Api;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The API is public-facing (through the frontend) and must never accept a
 * write, expose an account or hand out documentation.
 */
final class ReadOnlyApiTest extends ApiTestCase
{
    public static function resources(): iterable
    {
        foreach (['photos', 'albums', 'tags', 'cameras', 'lenses', 'posts', 'recipes', 'recipe_categories', 'music_albums'] as $resource) {
            yield $resource => [$resource];
        }
    }

    #[DataProvider('resources')]
    public function testEveryResourceCanBeListed(string $resource): void
    {
        $body = $this->get("/api/$resource");

        self::assertSame('Collection', $body['@type']);
        self::assertSame([], $body['member']);
    }

    public static function writes(): iterable
    {
        foreach (self::resources() as $resource => [$name]) {
            yield "POST $resource" => ['POST', "/api/$name"];
            yield "PUT $resource" => ['PUT', "/api/$name/1"];
            yield "PATCH $resource" => ['PATCH', "/api/$name/1"];
            yield "DELETE $resource" => ['DELETE', "/api/$name/1"];
        }
    }

    #[DataProvider('writes')]
    public function testRejectsEveryWrite(string $method, string $url): void
    {
        $this->client->request($method, $url, server: ['CONTENT_TYPE' => 'application/ld+json'], content: '{"title":"pwned"}');

        self::assertResponseStatusCodeSame(405);
    }

    public function testWritesAreRejectedEvenForAnAdminSession(): void
    {
        $this->logIn();
        $post = $this->post();

        $this->client->request('DELETE', '/api/posts/'.$post->getId());

        self::assertResponseStatusCodeSame(405);
        self::assertNotNull($this->reload($post::class, $post->getId()));
    }

    public static function hiddenPaths(): iterable
    {
        yield 'entrypoint' => ['/api'];
        yield 'docs' => ['/api/docs'];
        yield 'json-ld docs' => ['/api/docs.jsonld'];
        yield 'openapi' => ['/api/docs.json'];
        yield 'users' => ['/api/users'];
        yield 'one user' => ['/api/users/1'];
    }

    #[DataProvider('hiddenPaths')]
    public function testHasNothingElseToShow(string $path): void
    {
        $this->client->request('GET', $path, server: ['HTTP_ACCEPT' => 'application/ld+json']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testNeverStartsASession(): void
    {
        $this->post();

        $this->get('/api/posts');

        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public function testIgnoresAnAdminSessionCookie(): void
    {
        // Drafts stay hidden from the API even with a signed-in admin's
        // cookie: the API firewall is stateless and never reads the session.
        $this->logIn();
        $this->post('Draft', null);

        self::assertSame([], $this->members('/api/posts'));
    }

    public function testUnknownItemsAre404(): void
    {
        $this->get('/api/photos/999999', 404);
        $this->get('/api/posts/999999', 404);
    }
}
