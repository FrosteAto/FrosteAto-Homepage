<?php

namespace App\Tests\Support;

use App\Entity\Album;
use App\Entity\Camera;
use App\Entity\Lens;
use App\Entity\MusicAlbum;
use App\Entity\Photo;
use App\Entity\Post;
use App\Entity\Recipe;
use App\Entity\RecipeCategory;
use App\Entity\Tag;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Builders for saved entities. Everything is rolled back after each test
 * (DAMA\DoctrineTestBundle), and storages are in-memory per kernel.
 */
trait CreatesContent
{
    public const ADMIN_PASSWORD = 'correct horse battery staple 42!';
    public const TOTP_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function storage(string $name): FilesystemOperator
    {
        return static::getContainer()->get($name);
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    protected function save(object $entity): object
    {
        $this->em()->persist($entity);
        $this->em()->flush();

        return $entity;
    }

    /**
     * Reloads an entity from the database, bypassing anything cached.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    protected function reload(string $class, int $id): ?object
    {
        $this->em()->clear();

        return $this->em()->find($class, $id);
    }

    protected function album(string $name = 'Kyoto', ?\DateTimeImmutable $takenAt = null, ?Lens $lens = null): Album
    {
        return $this->save((new Album())->setName($name)->setTakenAt($takenAt)->setLens($lens));
    }

    protected function camera(string $name = 'Canon EOS R6'): Camera
    {
        return $this->save((new Camera())->setName($name));
    }

    protected function lens(string $name = 'RF 50mm F1.8'): Lens
    {
        return $this->save((new Lens())->setName($name));
    }

    protected function tag(string $name = 'street'): Tag
    {
        return $this->save((new Tag())->setName($name));
    }

    /**
     * A photo row. Pass $bytes to also put a file in photos.storage, which
     * runs the upload listeners (EXIF, stripping, thumbnail) on save.
     *
     * @param list<Tag> $tags
     */
    protected function photo(
        ?string $title = 'A photo',
        ?Album $album = null,
        array $tags = [],
        ?string $bytes = null,
        ?string $imageName = null,
        ?Camera $camera = null,
        bool $featured = false,
    ): Photo {
        $imageName ??= null !== $bytes ? bin2hex(random_bytes(8)).'.jpg' : null;
        if (null !== $bytes) {
            $this->storage('photos.storage')->write($imageName, $bytes);
        }

        $photo = (new Photo())
            ->setTitle($title)
            ->setAlbum($album)
            ->setImageName($imageName)
            ->setCamera($camera)
            ->setFeatured($featured);
        foreach ($tags as $tag) {
            $photo->addTag($tag);
        }

        return $this->save($photo);
    }

    /**
     * A photo as uploaded before the upload listeners existed: the file is
     * stored untouched and nothing was read from it, stripped or thumbnailed.
     */
    protected function unprocessedPhoto(string $bytes, ?string $title = 'A photo'): Photo
    {
        $photo = $this->photo($title);
        $name = bin2hex(random_bytes(8)).'.jpg';
        $this->storage('photos.storage')->write($name, $bytes);
        $photo->setImageName($name);  // an update, which the listeners ignore
        $this->em()->flush();

        return $photo;
    }

    protected function post(string $title = 'Hello world', ?\DateTimeImmutable $publishedAt = new \DateTimeImmutable('-1 day'), string $body = 'Some **markdown**.'): Post
    {
        return $this->save((new Post())->setTitle($title)->setBody($body)->setPublishedAt($publishedAt));
    }

    protected function recipeCategory(string $name = 'Dinner'): RecipeCategory
    {
        return $this->save((new RecipeCategory())->setName($name));
    }

    protected function recipe(string $title = 'Ramen', ?\DateTimeImmutable $publishedAt = new \DateTimeImmutable('-1 day'), ?RecipeCategory $category = null): Recipe
    {
        return $this->save((new Recipe())
            ->setTitle($title)
            ->setIngredients("Noodles\nBroth")
            ->setSteps("Boil\nServe")
            ->setKcalPerServing(550)
            ->setCategory($category)
            ->setPublishedAt($publishedAt));
    }

    protected function musicAlbum(string $title = 'Debut', ?string $bandcampUrl = null): MusicAlbum
    {
        return $this->save((new MusicAlbum())->setTitle($title)->setBandcampUrl($bandcampUrl));
    }

    protected function admin(string $email = 'admin@example.com', bool $withTwoFactor = true): User
    {
        $user = (new User())->setEmail($email)->setRoles(['ROLE_ADMIN']);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::ADMIN_PASSWORD));
        if ($withTwoFactor) {
            $user->setTotpSecret(self::TOTP_SECRET);
        }

        return $this->save($user);
    }
}
