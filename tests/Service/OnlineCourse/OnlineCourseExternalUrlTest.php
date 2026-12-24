<?php

declare(strict_types=1);

namespace App\Tests\Service\OnlineCourse;

use App\Service\OnlineCourse\OnlineCourseExternalUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OnlineCourseExternalUrlTest extends TestCase
{
    #[DataProvider('addresses')]
    public function testItReadsAWebAddressAndNothingElse(string $typed, ?string $expected): void
    {
        self::assertSame($expected, OnlineCourseExternalUrl::read($typed, 'formatool.example'));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function addresses(): iterable
    {
        yield 'whole' => ['https://cours.exemple.fr/sio', 'https://cours.exemple.fr/sio'];
        yield 'http stays http' => ['http://cours.exemple.fr', 'http://cours.exemple.fr'];
        yield 'no scheme' => ['  cours.exemple.fr/sio ', 'https://cours.exemple.fr/sio'];
        yield 'no scheme, a port' => ['cours.exemple.fr:8443/sio', 'https://cours.exemple.fr:8443/sio'];
        yield 'another screen of the platform' => ['https://formatool.example/wiki', 'https://formatool.example/wiki'];
        yield 'empty' => ['  ', null];
        yield 'script' => ['javascript:alert(1)', null];
        yield 'file' => ['file:///etc/passwd', null];
        yield 'a word' => ['monsite', null];
        yield 'a sentence' => ['mon site de cours.fr', null];
        yield 'a public course page of the platform' => ['https://Formatool.example/courses/tharaud', null];
        yield 'too long' => ['https://cours.exemple.fr/'.str_repeat('a', 500), null];
    }
}
