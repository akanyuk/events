<?php

use Tests\Support\TestCase;

/**
 * Unit tests for NFWX::safeFilename().
 *
 * NFWX extends NFW, and a global NFW class is already defined by other unit
 * tests in the same process, so the method is called in an isolated PHP
 * subprocess with a minimal NFW stub.
 */
class SafeFilenameTest extends TestCase
{
    /** @dataProvider safeFilenameCases */
    public function testSafeFilename(string $input, string $expected): void
    {
        $script = 'class NFW {} '
            . 'define("SRC_ROOT", ' . var_export($this->srcPath(), true) . '); '
            . 'require SRC_ROOT . "/nfw_extended.php"; '
            . '$o = (new ReflectionClass("NFWX"))->newInstanceWithoutConstructor(); '
            . 'echo (new ReflectionClass("NFWX"))->getMethod("safeFilename")->invoke($o, '
            . var_export($input, true) . ');';
        $output = [];
        $code = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1', $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
        $this->assertSame($expected, implode("\n", $output));
    }

    public function safeFilenameCases(): array
    {
        return [
            'consecutive invalid characters collapse to one underscore' => ['Hello  World!! .tap', 'hello_world_.tap'],
            'existing double underscores collapse' => ['a__b.tap', 'a_b.tap'],
            'cyrillic is transliterated and spaces become underscore' => ['Привет Мир.tap', 'privet_mir.tap'],
            'dots are preserved' => ['File.Name.v1.sna', 'file.name.v1.sna'],
        ];
    }
}
