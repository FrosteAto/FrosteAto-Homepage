<?php

namespace App\Tests\Functional\Api;

use App\Tests\Support\AppWebTestCase;

abstract class ApiTestCase extends AppWebTestCase
{
    /**
     * A GET the way the frontend's apiFetch() sends it.
     *
     * @param array<string, string> $server
     *
     * @return array<string, mixed>
     */
    protected function get(string $url, int $expectedStatus = 200, array $server = []): array
    {
        $this->client->request('GET', $url, server: ['HTTP_ACCEPT' => 'application/ld+json'] + $server);
        self::assertResponseStatusCodeSame($expectedStatus, (string) $this->client->getResponse()->getContent());

        return 200 === $expectedStatus ? $this->json() : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function members(string $url): array
    {
        return $this->get($url)['member'];
    }

    /**
     * @return list<mixed>
     */
    protected function column(string $url, string $field): array
    {
        return array_column($this->members($url), $field);
    }

    /**
     * createdAt is set on construction and stored to the second, so
     * ordering tests pin it explicitly.
     */
    protected function setCreatedAt(object $entity, string $when): void
    {
        (new \ReflectionProperty($entity, 'createdAt'))->setValue($entity, new \DateTimeImmutable($when));
        $this->em()->flush();
    }
}
