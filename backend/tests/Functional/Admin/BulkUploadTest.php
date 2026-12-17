<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Photo;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\Jpeg;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class BulkUploadTest extends AppWebTestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn();
        $this->tempDir = sys_get_temp_dir().'/frosteato-test-'.bin2hex(random_bytes(6));
        mkdir($this->tempDir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tempDir.'/*') ?: []);
        rmdir($this->tempDir);
        parent::tearDown();
    }

    private function file(string $clientName, string $bytes): UploadedFile
    {
        $path = $this->tempDir.'/'.bin2hex(random_bytes(6));
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $clientName, null, null, true);
    }

    /**
     * @param list<UploadedFile> $files
     * @param array<string, mixed> $fields
     */
    private function upload(array $files, array $fields = [], string $origin = 'http://localhost'): Crawler
    {
        return $this->client->request(
            'POST',
            '/admin/photos/bulk-upload',
            ['form' => $fields + ['_token' => 'csrf-token']],
            ['form' => ['photos' => $files]],
            ['HTTP_ORIGIN' => $origin],
        );
    }

    /**
     * @return list<Photo>
     */
    private function savedPhotos(): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(Photo::class)->findBy([], ['id' => 'ASC']);
    }

    public function testThePageRenders(): void
    {
        $crawler = $this->client->request('GET', '/admin/photos/bulk-upload');

        self::assertResponseIsSuccessful();
        self::assertSame(1, $crawler->filter('input[type=file][multiple][name="form[photos][]"]')->count());
    }

    public function testUploadsEveryFileWithTheSharedAlbumAndTags(): void
    {
        $album = $this->album('Kyoto');
        $street = $this->tag('street');
        $night = $this->tag('night');

        $crawler = $this->upload(
            [$this->file('Gion at night.jpg', Jpeg::fromCamera()), $this->file('Kamo river.jpeg', Jpeg::plain())],
            ['album' => (string) $album->getId(), 'tags' => [(string) $street->getId(), (string) $night->getId()]],
        );

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('2', $crawler->filter('body')->text());
        $photos = $this->savedPhotos();
        self::assertSame(['Gion at night', 'Kamo river'], array_map(static fn (Photo $p) => $p->getTitle(), $photos));
        foreach ($photos as $photo) {
            self::assertSame('Kyoto', $photo->getAlbum()?->getName());
            self::assertSame(['street', 'night'], array_map(static fn ($t) => $t->getName(), $photo->getTags()->toArray()));
        }
    }

    public function testRunsTheSameProcessingAsASingleUpload(): void
    {
        $this->upload([$this->file('a.jpg', Jpeg::fromCamera())]);

        $photo = $this->savedPhotos()[0];
        self::assertSame('Canon EOS R6', $photo->getCamera()?->getName());
        self::assertSame('f/2.8', $photo->getAperture());
        self::assertNotNull($photo->getMetadataStrippedAt());
        self::assertNotNull($photo->getThumbnailGeneratedAt());
        self::assertArrayNotHasKey('Make', Jpeg::readExif($this->storage('photos.storage')->read($photo->getImageName())));
    }

    public function testAChosenCameraOverridesExif(): void
    {
        $camera = $this->camera('Film Body');

        $this->upload([$this->file('a.jpg', Jpeg::fromCamera())], ['camera' => (string) $camera->getId()]);

        self::assertSame('Film Body', $this->savedPhotos()[0]->getCamera()?->getName());
    }

    public function testStoresFilesUnderRandomNamesWithAnExtensionFromTheContent(): void
    {
        $this->upload([$this->file('../../evil name.php', Jpeg::plain())]);

        $photo = $this->savedPhotos()[0];
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.jpg$/', $photo->getImageName());
        self::assertTrue($this->storage('photos.storage')->fileExists($photo->getImageName()));
    }

    public function testRejectsFilesThatAreNotImagesButKeepsTheRest(): void
    {
        $crawler = $this->upload([
            $this->file('shell.jpg', '<?php system($_GET["c"]);'),
            $this->file('fine.jpg', Jpeg::plain()),
            $this->file('drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
        ]);

        self::assertSame(['fine'], array_map(static fn (Photo $p) => $p->getTitle(), $this->savedPhotos()));
        $text = $crawler->filter('body')->text();
        self::assertStringContainsString('shell.jpg', $text);
        self::assertStringContainsString('drawing.svg', $text);
        self::assertCount(1, $this->storage('photos.storage')->listContents('/')->toArray(), 'nothing left behind for the rejected files');
    }

    public function testRejectsImageFormatsOutsideTheAllowList(): void
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagebmp($image);
        $bmp = (string) ob_get_clean();

        $crawler = $this->upload([$this->file('old.bmp', $bmp)]);

        self::assertSame([], $this->savedPhotos());
        self::assertStringContainsString('Only JPEG, PNG, WebP or GIF', $crawler->filter('body')->text());
    }

    public function testAcceptsPngs(): void
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);

        $this->upload([$this->file('screenshot.png', (string) ob_get_clean())]);

        self::assertStringEndsWith('.png', $this->savedPhotos()[0]->getImageName());
    }

    public function testAnImageWithAScriptExtensionIsStoredAsAnImage(): void
    {
        $this->upload([$this->file('innocent.php', Jpeg::plain())]);

        self::assertStringEndsWith('.jpg', $this->savedPhotos()[0]->getImageName());
    }

    public function testClampsVeryLongFileNamesToTheTitleColumn(): void
    {
        $this->upload([$this->file(str_repeat('é', 200).'.jpg', Jpeg::plain())]);

        $title = $this->savedPhotos()[0]->getTitle();
        self::assertSame(150, mb_strlen($title));
        self::assertTrue(mb_check_encoding($title, 'UTF-8'));
    }

    public function testAFileNamedOnlyByItsExtensionGetsNoTitle(): void
    {
        $this->upload([$this->file('.jpg', Jpeg::plain())]);

        self::assertNull($this->savedPhotos()[0]->getTitle());
    }

    public function testRefusesACrossSiteUpload(): void
    {
        $this->upload([$this->file('a.jpg', Jpeg::plain())], origin: 'https://evil.example');

        self::assertSame([], $this->savedPhotos());
    }

    public function testNeedsAtLeastOneFile(): void
    {
        $this->upload([]);

        self::assertSame([], $this->savedPhotos());
    }
}
