<?php

namespace App\Tests\Functional\Api;

/**
 * The fields, filters and ordering the frontend (frontend/src/lib/api.ts)
 * relies on.
 */
final class ContentApiTest extends ApiTestCase
{
    public function testPostFields(): void
    {
        $post = $this->post('Hello World', new \DateTimeImmutable('2024-05-01 10:00:00'), "# Hi\n\nBody");

        $item = $this->get('/api/posts/'.$post->getId());

        self::assertSame($post->getId(), $item['id']);
        self::assertSame('Hello World', $item['title']);
        self::assertSame('hello-world', $item['slug']);
        self::assertSame("# Hi\n\nBody", $item['body']);
        self::assertSame('2024-05-01T10:00:00+00:00', $item['publishedAt']);
        self::assertArrayNotHasKey('createdAt', $item);
    }

    public function testRecipeFields(): void
    {
        $category = $this->recipeCategory('Dinner');
        $recipe = $this->recipe('Miso Ramen', category: $category)
            ->setDescription('Rich.')
            ->setAuthorNotes('Use good miso.')
            ->setServings('2')
            ->setPrepTime('10 min')
            ->setCookTime('20 min')
            ->setProteinPerServing(30)
            ->setImageName('r.jpg');
        $this->em()->flush();

        $item = $this->members('/api/recipes')[0];

        self::assertSame('miso-ramen', $item['slug']);
        self::assertSame(['@id', '@type', 'id', 'name', 'slug'], array_keys($item['category']));
        self::assertSame('dinner', $item['category']['slug']);
        self::assertSame("Noodles\nBroth", $item['ingredients']);
        self::assertSame("Boil\nServe", $item['steps']);
        self::assertSame(550, $item['kcalPerServing']);
        self::assertSame(30, $item['proteinPerServing']);
        self::assertSame('/media/recipes/r.jpg', $item['imageUrl']);
        foreach (['description', 'authorNotes', 'servings', 'prepTime', 'cookTime', 'publishedAt', 'createdAt'] as $field) {
            self::assertArrayHasKey($field, $item);
        }
        self::assertSame($recipe->getId(), $item['id']);
    }

    public function testRecipeCategoriesComeInCreationOrder(): void
    {
        $this->recipeCategory('Breakfast');
        $this->recipeCategory('Lunch');
        $this->recipeCategory('Dessert');
        $this->recipeCategory('Dinner');

        self::assertSame(['Breakfast', 'Lunch', 'Dessert', 'Dinner'], $this->column('/api/recipe_categories', 'name'));
    }

    public function testMusicAlbumFields(): void
    {
        $album = $this->musicAlbum('Debut', 'https://example.bandcamp.com/album/debut')->setDescription('First.')->setCoverImageName('c.jpg');
        $this->em()->flush();

        $item = $this->get('/api/music_albums/'.$album->getId());

        self::assertSame('Debut', $item['title']);
        self::assertSame('First.', $item['description']);
        self::assertSame('/media/music-covers/c.jpg', $item['coverImageUrl']);
        self::assertSame('https://example.bandcamp.com/album/debut', $item['bandcampUrl']);
    }

    public function testMusicAlbumsNewestFirst(): void
    {
        $this->setCreatedAt($this->musicAlbum('Old'), '-2 years');
        $this->setCreatedAt($this->musicAlbum('New'), '-1 day');
        $this->setCreatedAt($this->musicAlbum('Mid'), '-1 year');

        self::assertSame(['New', 'Mid', 'Old'], $this->column('/api/music_albums', 'title'));
    }

    public function testTagsCamerasAndLensesListNameAndSlug(): void
    {
        $this->tag('Street Life');
        $this->camera('Fujifilm X-T4');
        $this->lens('XF 35mm F1.4');

        self::assertSame([['Street Life', 'street-life']], array_map(static fn ($t) => [$t['name'], $t['slug']], $this->members('/api/tags')));
        self::assertSame([['Fujifilm X-T4', 'fujifilm-x-t4']], array_map(static fn ($t) => [$t['name'], $t['slug']], $this->members('/api/cameras')));
        self::assertSame([['XF 35mm F1.4', 'xf-35mm-f1-4']], array_map(static fn ($t) => [$t['name'], $t['slug']], $this->members('/api/lenses')));
    }

    public function testListsAreNotPaginatedWhereTheFrontendReadsOnePage(): void
    {
        $album = $this->album();
        for ($i = 0; $i < 35; ++$i) {
            $this->em()->persist((new \App\Entity\Photo())->setTitle("p$i")->setAlbum($album));
            $this->em()->persist((new \App\Entity\Recipe())->setTitle("r$i")->setIngredients('x')->setSteps('y')->setKcalPerServing(1)->setPublishedAt(new \DateTimeImmutable('-1 day')));
            $this->em()->persist((new \App\Entity\Post())->setTitle("b$i")->setBody('x')->setPublishedAt(new \DateTimeImmutable('-1 day')));
        }
        $this->em()->flush();

        self::assertCount(35, $this->members('/api/photos'));
        self::assertCount(35, $this->members('/api/recipes'));
        self::assertCount(35, $this->members('/api/posts'));
    }
}
