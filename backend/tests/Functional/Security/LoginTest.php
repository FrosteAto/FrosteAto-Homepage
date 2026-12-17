<?php

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Tests\Support\AppWebTestCase;
use OTPHP\TOTP;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The real sign-in flow: login form, password, TOTP code, lockouts.
 */
final class LoginTest extends AppWebTestCase
{
    private function submitPassword(string $email = 'admin@example.com', string $password = self::ADMIN_PASSWORD): Crawler
    {
        $crawler = $this->client->request('GET', '/admin/login');

        return $this->client->submit($crawler->selectButton('Sign in')->form([
            '_username' => $email,
            '_password' => $password,
        ]));
    }

    private function submitCode(string $code): Crawler
    {
        $crawler = $this->client->request('GET', '/admin/2fa');

        return $this->client->submit($crawler->selectButton('Verify')->form(['_auth_code' => $code]));
    }

    private static function validCode(): string
    {
        return TOTP::createFromSecret(self::TOTP_SECRET)->now();
    }

    /**
     * A code that is wrong in every window the 10 second leeway accepts.
     */
    private static function wrongCode(): string
    {
        $totp = TOTP::createFromSecret(self::TOTP_SECRET);
        $valid = [$totp->at(time() - 30), $totp->at(time()), $totp->at(time() + 30)];
        for ($n = 0; ; ++$n) {
            $code = str_pad((string) $n, 6, '0', \STR_PAD_LEFT);
            if (!\in_array($code, $valid, true)) {
                return $code;
            }
        }
    }

    private function sessionState(): string
    {
        $this->client->request('GET', '/admin/session-check');
        $response = $this->client->getResponse();

        return match (true) {
            204 === $response->getStatusCode() => 'signed in',
            str_ends_with((string) $response->headers->get('Location'), '/admin/2fa') => 'awaiting code',
            str_ends_with((string) $response->headers->get('Location'), '/admin/login') => 'signed out',
            default => 'unexpected '.$response->getStatusCode(),
        };
    }

    private function errorMessage(): string
    {
        $error = $this->client->getCrawler()->filter('.error');

        return $error->count() > 0 ? trim($error->text()) : '';
    }

    public function testTheLoginPageRenders(): void
    {
        $crawler = $this->client->request('GET', '/admin/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'frosteato.com admin');
        self::assertSame('csrf-token', $crawler->filter('input[name="_csrf_token"]')->attr('value'));
        self::assertSame('signed out', $this->sessionState());
    }

    public function testFullSignInWithPasswordAndCode(): void
    {
        $this->admin();

        $this->submitPassword();
        self::assertSame('awaiting code', $this->sessionState());
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/2fa');

        $this->submitCode(self::validCode());
        self::assertResponseRedirects('/admin');
        self::assertSame('signed in', $this->sessionState());

        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/photo');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testThePasswordAloneIsNotEnough(): void
    {
        $this->admin();
        $this->submitPassword();

        $this->client->request('GET', '/admin/photo');

        self::assertResponseRedirects('/admin/2fa');
    }

    public function testAWrongCodeIsRejected(): void
    {
        $this->admin();
        $this->submitPassword();

        $this->submitCode(self::wrongCode());
        $this->client->followRedirect();

        self::assertSame('awaiting code', $this->sessionState());
    }

    public function testAUsedCodeCannotBeReplayed(): void
    {
        $this->admin();
        $code = self::validCode();
        $this->submitPassword();
        $this->submitCode($code);
        self::assertSame('signed in', $this->sessionState());

        $this->client->request('GET', '/admin/logout');
        $this->submitPassword();
        $this->submitCode($code);

        self::assertSame('awaiting code', $this->sessionState());
    }

    public function testCancellingTheCodeStepSignsOut(): void
    {
        $this->admin();
        $this->submitPassword();

        $this->client->request('GET', '/admin/logout');

        self::assertResponseRedirects('/admin/login');
        self::assertSame('signed out', $this->sessionState());
    }

    public function testLoggingOutEndsTheSession(): void
    {
        $this->admin();
        $this->submitPassword();
        $this->submitCode(self::validCode());

        $this->client->request('GET', '/admin/logout');

        self::assertSame('signed out', $this->sessionState());
    }

    public function testAWrongPasswordIsRejected(): void
    {
        $this->admin();

        $this->submitPassword(password: 'wrong');
        self::assertResponseRedirects('/admin/login');
        $this->client->followRedirect();

        self::assertSame('Invalid credentials.', $this->errorMessage());
        self::assertSame('signed out', $this->sessionState());
    }

    public function testAnUnknownEmailLooksExactlyLikeAWrongPassword(): void
    {
        $this->admin();

        $this->submitPassword('nobody@example.com', 'wrong');
        $this->client->followRedirect();

        self::assertSame('Invalid credentials.', $this->errorMessage());
    }

    public function testAnAdminWithoutTwoFactorCannotSignIn(): void
    {
        $this->admin(withTwoFactor: false);

        $this->submitPassword();
        $this->client->followRedirect();

        self::assertStringContainsString('Two-factor login isn\'t set up', $this->errorMessage());
        self::assertSame('signed out', $this->sessionState());
    }

    public function testFiveWrongPasswordsLockTheAccount(): void
    {
        $this->admin();
        for ($i = 0; $i < 5; ++$i) {
            $this->submitPassword(password: 'wrong');
        }

        $this->submitPassword();
        $this->client->followRedirect();

        self::assertStringContainsString('Too many failed login attempts', $this->errorMessage());
        self::assertSame('signed out', $this->sessionState());
    }

    public function testAfterFiveWrongCodesEvenTheRightOneIsRefused(): void
    {
        $this->admin();
        $this->submitPassword();
        for ($i = 0; $i < 5; ++$i) {
            $this->submitCode(self::wrongCode());
        }

        $this->submitCode(self::validCode());
        $this->client->followRedirect();

        self::assertStringContainsString('Too many failed login attempts', $this->errorMessage());
        self::assertSame('awaiting code', $this->sessionState());
    }

    public function testSigningInAgainGivesNoFreshGuessesAtTheCode(): void
    {
        // A correct password resets the password lockout, which would
        // otherwise hand out a fresh set of code guesses every time.
        $this->admin();
        $this->submitPassword();
        for ($i = 0; $i < 4; ++$i) {
            $this->submitCode(self::wrongCode());
        }
        $this->client->request('GET', '/admin/logout');
        $this->submitPassword();
        self::assertSame('awaiting code', $this->sessionState());

        $this->submitCode(self::wrongCode());
        $this->submitCode(self::validCode());

        self::assertSame('awaiting code', $this->sessionState(), 'the sixth code in 15 minutes is refused');
    }

    public function testTheLoginFormAcceptsSameOriginPosts(): void
    {
        $this->admin();

        $this->client->request('POST', '/admin/login', [
            '_username' => 'admin@example.com',
            '_password' => self::ADMIN_PASSWORD,
            '_csrf_token' => 'csrf-token',
        ], [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertSame('awaiting code', $this->sessionState());
    }

    public function testTheLoginFormRejectsCrossSitePosts(): void
    {
        $this->admin();

        $this->client->request('POST', '/admin/login', [
            '_username' => 'admin@example.com',
            '_password' => self::ADMIN_PASSWORD,
            '_csrf_token' => 'csrf-token',
        ], [], ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertSame('signed out', $this->sessionState());
    }

    public function testAnAccountWithoutTheAdminRoleIsForbidden(): void
    {
        $user = $this->admin('viewer@example.com');
        $user->setRoles([]);
        $this->em()->flush();

        $this->submitPassword('viewer@example.com');
        $this->submitCode(self::validCode());

        $this->client->request('GET', '/admin/photo');
        self::assertResponseStatusCodeSame(403);
    }

    public function testThePasswordIsStoredHashed(): void
    {
        $user = $this->admin();

        $stored = $this->reload(User::class, $user->getId())->getPassword();

        self::assertNotSame(self::ADMIN_PASSWORD, $stored);
        self::assertStringNotContainsString(self::ADMIN_PASSWORD, $stored);
    }
}
