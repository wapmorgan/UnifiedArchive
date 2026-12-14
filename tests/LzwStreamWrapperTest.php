<?php

use wapmorgan\UnifiedArchive\LzwStreamWrapper;

class LzwStreamWrapperTest extends PhpUnitTestCase
{
    /**
     * @return array
     */
    public function execFallbacks()
    {
        return [
            'system' => ['', true],
            // exec() strips trailing whitespace from every output line, so data read in memory is not binary-safe
            'exec' => ['system', false],
            'proc_open' => ['system,exec', true],
        ];
    }

    /**
     * LzwStreamWrapper::exec() picks the first available function among system, exec and proc_open:
     * every fallback must give the same results as system().
     *
     * @dataProvider execFallbacks
     */
    public function testExecFallbacks($disabledFunctions, $binarySafe)
    {
        if (strncasecmp(PHP_OS, 'win', 3) === 0) {
            $this->markTestSkipped('LzwStreamWrapper is not available on Windows');
        }

        $content = 'LZW stream wrapper test content' . PHP_EOL;
        $installed = LzwStreamWrapper::isBinaryAvailable();
        $file = null;
        if ($installed) {
            $source = tempnam(sys_get_temp_dir(), 'lzw');
            file_put_contents($source, $content);
            exec('compress -f ' . escapeshellarg($source), $compressOutput, $compressResult);
            $this->assertSame(0, $compressResult);
            $file = $source . '.Z';
        }

        $script = 'require ' . var_export(__DIR__ . '/../vendor/autoload.php', true) . ';'
            . 'use wapmorgan\UnifiedArchive\LzwStreamWrapper;'
            . 'set_error_handler(function ($errno, $errstr) {'
            . '    if ($errno & (E_DEPRECATED | E_USER_DEPRECATED)) return false;'
            . '    fwrite(STDERR, $errstr . PHP_EOL);'
            . '    exit(1);'
            . '});'
            . '$result = ["installed" => LzwStreamWrapper::isBinaryAvailable()];'
            . '$file = ' . var_export($file, true) . ';'
            . 'if ($file !== null) {'
            . '    LzwStreamWrapper::registerWrapper();'
            . '    $result["memory"] = file_get_contents("compress.lzw://" . $file);'
            . '    LzwStreamWrapper::$forceTmpFile = true;'
            . '    $result["tmpfile"] = file_get_contents("compress.lzw://" . $file);'
            . '}'
            . 'echo json_encode($result);';

        exec(escapeshellarg(PHP_BINARY)
            . ' -d ' . escapeshellarg('disable_functions=' . $disabledFunctions)
            . ' -d display_errors=stderr'
            . ' -r ' . escapeshellarg($script), $output, $resultCode);

        if ($file !== null) {
            unlink($file);
        }

        $this->assertSame(0, $resultCode);
        $result = json_decode(implode(PHP_EOL, $output), true);
        $this->assertSame($installed, $result['installed']);
        if ($file !== null) {
            if ($binarySafe) {
                $this->assertSame($content, $result['memory']);
            }
            $this->assertSame($content, $result['tmpfile']);
        }
    }
}
