<?php

declare(strict_types=1);

namespace App\Tests\Service\OnlyOffice;

use App\Service\OnlyOffice\InvalidOnlyOfficeToken;
use App\Service\OnlyOffice\OnlyOfficeCallback;
use App\Service\OnlyOffice\OnlyOfficeJwt;
use App\Service\OnlyOffice\OnlyOfficeSettings;
use App\Service\OnlyOffice\OnlyOfficeUrls;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The three pieces of the OnlyOffice protocol that must never drift (design/validated/
 * collaborative-office-documents.md §4): the JWT both sides sign with, the callback's reading, and
 * the rule that Formatool only ever downloads from OnlyOffice's own addresses.
 */
final class OnlyOfficeProtocolTest extends TestCase
{
    private OnlyOfficeSettings $settings;
    private OnlyOfficeJwt $jwt;

    protected function setUp(): void
    {
        $this->settings = new OnlyOfficeSettings('https://office.example.org', 'http://10.0.0.5', 'http://formatool.lan', 'a-shared-secret');
        $this->jwt = new OnlyOfficeJwt($this->settings);
    }

    public function testATokenSignedHereIsReadBackAndATamperedOneIsRefused(): void
    {
        $token = $this->jwt->sign(['key' => 'abc-1', 'status' => 2, 'name' => 'Élodie']);
        self::assertSame(['key' => 'abc-1', 'status' => 2, 'name' => 'Élodie'], $this->jwt->decode($token));

        [$header, , $signature] = explode('.', $token);
        $forged = $header.'.'.rtrim(strtr(base64_encode('{"key":"abc-1","status":6}'), '+/', '-_'), '=').'.'.$signature;
        $this->expectException(InvalidOnlyOfficeToken::class);
        $this->jwt->decode($forged);
    }

    public function testATokenSignedWithAnotherSecretIsRefused(): void
    {
        $other = new OnlyOfficeJwt(new OnlyOfficeSettings('https://office.example.org', 'http://10.0.0.5', 'http://formatool.lan', 'another-secret'));

        $this->expectException(InvalidOnlyOfficeToken::class);
        $this->jwt->decode($other->sign(['key' => 'abc-1']));
    }

    public function testTheBodyIsReadFromItsTokenOrFromTheHeadersPayload(): void
    {
        $message = ['key' => 'abc-1', 'status' => 4];

        $inBody = new Request(content: (string) json_encode(['token' => $this->jwt->sign($message)]));
        self::assertSame($message, $this->jwt->verifiedBody($inBody));

        $inHeader = new Request(server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->jwt->sign(['payload' => $message])], content: (string) json_encode($message));
        self::assertSame($message, $this->jwt->verifiedBody($inHeader));

        $this->expectException(InvalidOnlyOfficeToken::class);
        $this->jwt->verifiedBody(new Request(content: (string) json_encode($message)));
    }

    public function testFormatoolDownloadsFromOnlyOfficesOwnAddressesOnly(): void
    {
        $urls = new OnlyOfficeUrls($this->settings);

        self::assertSame('http://10.0.0.5/cache/files/data/abc/output.docx?md5=x', $urls->internalize('https://office.example.org/cache/files/data/abc/output.docx?md5=x'));
        self::assertSame('http://10.0.0.5/cache/files/x.docx', $urls->internalize('http://10.0.0.5/cache/files/x.docx'));

        $this->expectException(\InvalidArgumentException::class);
        $urls->internalize('http://169.254.169.254/latest/meta-data/');
    }

    public function testTheCallbackKeepsWhoIsInAndCountsWhoChangedWhat(): void
    {
        $callback = OnlyOfficeCallback::fromArray([
            'key' => 'abc-1',
            'status' => 2,
            'url' => 'https://office.example.org/cache/x.docx',
            'users' => ['12', '15', 'not-a-user'],
            'history' => ['changes' => [
                ['user' => ['id' => '12', 'name' => 'A.']],
                ['user' => ['id' => '12', 'name' => 'A.']],
                ['user' => ['id' => '15', 'name' => 'B.']],
                ['user' => ['id' => 'uid-anonymous']],
            ]],
        ]);

        self::assertSame([12, 15], $callback->users);
        self::assertSame([12 => 2, 15 => 1], $callback->authors);
        self::assertTrue($callback->carriesFile());
        self::assertFalse(OnlyOfficeCallback::fromArray(['key' => 'abc-1', 'status' => 4])->carriesFile());
    }
}
