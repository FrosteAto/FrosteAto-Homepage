<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Photo;
use App\Entity\Post;
use App\Entity\Recipe;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\Jpeg;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Saving through the admin forms, the way content actually gets in.
 */
final class CrudFormsTest extends AppWebTestCase
{
    private ?string $tempDir = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
    }

    protected function tearDown(): void
    {
        if (null !== $this->tempDir) {
            array_map('unlink', glob($this->tempDir.'/*') ?: []);
            rmdir($this->tempDir);
        }
        parent::tearDown();
    }

    private function file(string $name, string $bytes): string
    {
        $this->tempDir ??= sys_get_temp_dir().'/frosteato-test-'.bin2hex(random_bytes(6));
        if (!is_dir($this->tempDir)) {
            mkdir($this->tempDir);
        }
        file_put_contents($path = $this->tempDir.'/'.$name, $bytes);

        return $path;
    }

    public function testCreatesADraftPost(): void
    {
        $crawler = $this->client->request('GET', '/admin/post/new');
        $this->client->submit($crawler->selectButton('Create')->form([
            'Post[title]' => 'My First Post',
            'Post[body]' => '**Hello**',
        ]));

        self::assertResponseRedirects();
        $post = $this->em()->getRepository(Post::class)->findOneBy(['slug' => 'my-first-post']);
        self::assertNotNull($post);
        self::assertSame('**Hello**', $post->getBody());
        self::assertNull($post->getPublishedAt(), 'a blank date keeps it a draft');
    }

    public function testEditingATitleChangesTheSlug(): void
    {
        $post = $this->post('Old Title');

        $crawler = $this->client->request('GET', '/admin/post/'.$post->getId().'/edit');
        $this->client->submit($crawler->selectButton('Save changes')->form(['Post[title]' => 'New Title']));

        self::assertResponseRedirects();
        self::assertSame('new-title', $this->reload(Post::class, $post->getId())->getSlug());
    }

    public function testUploadingAPhotoReadsItsExifAndStripsIt(): void
    {
        $crawler = $this->client->request('GET', '/admin/photo/new');
        $form = $crawler->selectButton('Create')->form(['Photo[title]' => 'Uploaded']);
        $form['Photo[imageName][file]']->upload($this->file('IMG_0001.jpg', Jpeg::fromCamera(orientation: 6)));
        $this->client->submit($form);

        self::assertResponseRedirects();
        $photo = $this->em()->getRepository(Photo::class)->findOneBy(['title' => 'Uploaded']);
        self::assertNotNull($photo);
        self::assertMatchesRegularExpression('/^[0-9a-f]+\.jpg$/', $photo->getImageName(), 'never the uploader\'s file name');
        self::assertSame('Canon EOS R6', $photo->getCamera()?->getName());
        self::assertSame('f/2.8', $photo->getAperture());
        self::assertNotNull($photo->getMetadataStrippedAt());
        self::assertNotNull($photo->getThumbnailGeneratedAt());

        $stored = $this->storage('photos.storage')->read($photo->getImageName());
        self::assertArrayNotHasKey('Make', Jpeg::readExif($stored));
        self::assertSame(6, Jpeg::readExif($stored)['Orientation'] ?? null, 'orientation survives stripping');
    }

    public function testCreatesARecipeWithAPhoto(): void
    {
        $crawler = $this->client->request('GET', '/admin/recipe/new');
        $form = $crawler->selectButton('Create')->form([
            'Recipe[title]' => 'Miso Ramen',
            'Recipe[ingredients]' => "Noodles\nMiso",
            'Recipe[steps]' => "Boil\nServe",
            'Recipe[kcalPerServing]' => '600',
        ]);
        $form['Recipe[imageName][file]']->upload($this->file('ramen.jpg', Jpeg::withExif([Jpeg::ARTIST => 'OWNER-NAME'])));
        $this->client->submit($form);

        self::assertResponseRedirects();
        $recipe = $this->em()->getRepository(Recipe::class)->findOneBy(['slug' => 'miso-ramen']);
        self::assertNotNull($recipe);
        self::assertSame(600, $recipe->getKcalPerServing());
        self::assertStringNotContainsString('OWNER-NAME', $this->storage('recipes.storage')->read($recipe->getImageName()));
    }

    public function testRejectsAnUploadThatIsNotAnImage(): void
    {
        $crawler = $this->client->request('GET', '/admin/photo/new');
        $form = $crawler->selectButton('Create')->form(['Photo[title]' => 'Sneaky']);
        $form['Photo[imageName][file]']->upload($this->file('shell.jpg', '<?php system($_GET["c"]);'));
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->em()->getRepository(Photo::class)->findOneBy(['title' => 'Sneaky']));
    }
}
