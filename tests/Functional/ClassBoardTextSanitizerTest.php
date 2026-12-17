<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\ClassBoard\ClassBoardLayout;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * What a « Texte » widget of the virtual board keeps of what its bar writes, through the real
 * sanitizer: a format the configuration forgot would vanish at the next opening, not on screen.
 */
class ClassBoardTextSanitizerTest extends KernelTestCase
{
    public function testEveryFormatOfTheBarSurvivesTheSave(): void
    {
        $html = '<b>gras</b> <i>italique</i> <u>souligné</u> <strike>barré</strike> <font color="#c0392b" size="5">grand</font>';

        self::assertSame($html, $this->saved($html));
    }

    public function testNothingElseOfAPastedLookDoes(): void
    {
        self::assertSame(
            '<font color="#c0392b">a</font><span>b</span>',
            $this->saved('<font color="#c0392b" face="Wingdings" style="position:fixed">a</font><span style="color:red" onclick="x()">b</span><script>x()</script>'),
        );
    }

    private function saved(string $html): string
    {
        $layout = self::getContainer()->get(ClassBoardLayout::class);
        $config = $layout->normalize([
            ['id' => 'a', 'type' => 'text', 'x' => 10, 'y' => 10, 'w' => 20, 'h' => 20, 'z' => 1, 'config' => ['html' => $html]],
        ])[0]['config'];
        self::assertIsArray($config);
        self::assertIsString($config['html']);

        return $config['html'];
    }
}
