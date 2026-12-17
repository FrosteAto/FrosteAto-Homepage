<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Album;
use App\Entity\Camera;
use App\Entity\Lens;
use App\Entity\Post;
use App\Entity\Recipe;
use App\Entity\RecipeCategory;
use App\Entity\Tag;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every public URL on the site is built from one of these slugs, so they
 * must stay stable, lowercase and ASCII.
 */
final class SlugTest extends TestCase
{
    public static function sluggables(): iterable
    {
        yield 'album' => [static fn (string $v) => (new Album())->setName($v)];
        yield 'tag' => [static fn (string $v) => (new Tag())->setName($v)];
        yield 'camera' => [static fn (string $v) => (new Camera())->setName($v)];
        yield 'lens' => [static fn (string $v) => (new Lens())->setName($v)];
        yield 'recipe category' => [static fn (string $v) => (new RecipeCategory())->setName($v)];
        yield 'recipe' => [static fn (string $v) => (new Recipe())->setTitle($v)];
        yield 'post' => [static fn (string $v) => (new Post())->setTitle($v)];
    }

    public static function cases(): iterable
    {
        $examples = [
            'spaces' => ['Summer in Kyoto 2024', 'summer-in-kyoto-2024'],
            'accents' => ['Café Crème Ölüdeniz', 'cafe-creme-oludeniz'],
            'punctuation' => ['Fuji X-T4: First Roll!', 'fuji-x-t4-first-roll'],
            'surrounding whitespace' => ['  Night Walks  ', 'night-walks'],
            'already a slug' => ['street', 'street'],
        ];

        foreach (self::sluggables() as $entity => [$make]) {
            foreach ($examples as $name => [$input, $slug]) {
                yield "$entity: $name" => [$make, $input, $slug];
            }
        }
    }

    #[DataProvider('cases')]
    public function testSlugFollowsTheName(\Closure $make, string $input, string $expected): void
    {
        self::assertSame($expected, $make($input)->getSlug());
    }

    #[DataProvider('sluggables')]
    public function testRenamingUpdatesTheSlug(\Closure $make): void
    {
        $entity = $make('First Name');
        $entity instanceof Recipe || $entity instanceof Post ? $entity->setTitle('Second Name') : $entity->setName('Second Name');

        self::assertSame('second-name', $entity->getSlug());
    }
}
