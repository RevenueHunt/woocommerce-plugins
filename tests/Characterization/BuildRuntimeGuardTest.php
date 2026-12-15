<?php

namespace RevenueHunt\PRQ\Tests\Characterization;

use PHPUnit\Framework\TestCase;

final class BuildRuntimeGuardTest extends TestCase
{
    private function assertBuildResult(string $entry, ?string $manifest, ?string $message, array $chunks = []): void
    {
        // Run the real build entry in a disposable source tree, never mutate src/.
        $root = sys_get_temp_dir() . '/prq-build-guard-' . bin2hex(random_bytes(8));
        mkdir($root . '/tools', 0777, true);
        mkdir($root . '/src/assets/v2', 0777, true);
        copy(dirname(__DIR__, 2) . '/tools/build.php', $root . '/tools/build.php');
        file_put_contents($root . '/src/assets/v2/quiz-renderer.js', $entry);
        if ($manifest !== null) file_put_contents($root . '/src/assets/v2/runtime.json', $manifest);
        foreach ($chunks as $name => $contents) file_put_contents($root . '/src/assets/v2/' . $name, $contents);
        if ($message === null) {
            mkdir($root . '/targets/ecommerce', 0777, true);
            mkdir($root . '/shared/languages', 0777, true);
            file_put_contents($root . '/targets/ecommerce/target.json', json_encode(['slug' => 'test-plugin', 'classPrefix' => 'Test_Plugin', 'pluginName' => 'Test Plugin', 'display' => 'Test', 'channel' => 'test', 'readmes' => []]));
            file_put_contents($root . '/targets/ecommerce/changelog.txt', 'test');
            file_put_contents($root . '/shared/LICENSE.txt', 'test');
        }
        try {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/build.php') . ' ecommerce 2>&1', $output, $status);
            $this->assertSame($message === null ? 0 : 1, $status, implode("\n", $output));
            if ($message === null) {
                $this->assertSame($entry, file_get_contents($root . '/build/test-plugin/assets/v2/quiz-renderer.js'));
            } else {
                $this->assertStringContainsString($message, implode("\n", $output));
                $this->assertDirectoryDoesNotExist($root . '/build');
            }
        } finally {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($root);
        }
    }

    public function test_build_rejects_the_committed_placeholder_before_producing_artifacts(): void
    {
        $this->assertBuildResult('/** PRQ_V2_RUNTIME_PLACEHOLDER */', '{"runtime":1}', 'still a placeholder');
    }

    public function test_build_rejects_a_missing_runtime_manifest_before_producing_artifacts(): void
    {
        $this->assertBuildResult('export {};', null, 'runtime.json is missing');
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['{"runtime":1}'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['{"frontend":"main"}'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['{"frontend":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"}'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['{"frontend":"gggggggggggggggggggggggggggggggggggggggg"}'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['{"frontend":123}'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['{invalid'])]
    public function test_build_requires_a_full_frontend_commit_sha(string $manifest): void
    {
        $this->assertBuildResult('export {};', $manifest, 'frontend must be a 40-character hexadecimal commit SHA');
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['fetch("http://localhost:3000/api")'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['fetch("http://127.0.0.1/api")'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['fetch("https://mbp.taila481b3.ts.net:3403/api")'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['process.env.NODE_ENV === "development"'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['process.env["NODE_ENV"]!=="development"'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['const isDevelopment = true;'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['const isDevelopment=true;'])]
    public function test_build_rejects_development_code_in_any_runtime_chunk(string $entry): void
    {
        $this->assertBuildResult('export {};', json_encode(['frontend' => str_repeat('a', 40)]), 'development marker', ['chunk.js' => $entry]);
    }

    public function test_build_accepts_a_production_host_that_only_contains_ts_net(): void
    {
        $this->assertBuildResult('fetch("https://store.ts.net.example.com/api");', json_encode(['frontend' => str_repeat('a', 40)]), null);
    }

    public function test_build_refuses_a_runtime_stamped_for_a_lab_backend(): void
    {
        $this->assertBuildResult('export {};', json_encode(['frontend' => str_repeat('a', 40) . '-lab']), 'frontend must be a 40-character hexadecimal commit SHA');
    }

    public function test_build_accepts_a_production_runtime_with_a_full_frontend_sha(): void
    {
        $this->assertBuildResult('const isDevelopment = false; export {};', json_encode(['frontend' => str_repeat('A1', 20)]), null);
    }

    public function test_release_headers_match_the_source_version_and_tested_wordpress(): void
    {
        $root = dirname(__DIR__, 2);
        $source = file_get_contents($root . '/src/product-recommendation-quiz-for-ecommerce.php');
        preg_match('/Version:\s+(\S+)/', $source, $version);
        // WordPress Plugin Check: "Tested up to" lives only in the readmes, which must agree.
        $this->assertDoesNotMatchRegularExpression('/Tested up to:/', $source);
        $this->assertSame(PRQ_PLUGIN_VERSION, $version[1]);
        $tested = '7.2';
        foreach (['woocommerce/readme.txt', 'ecommerce/README.txt', 'ecommerce/README.md'] as $name) {
            $readme = file_get_contents($root . '/targets/' . $name);
            preg_match('/Stable tag:\s+(\S+)/', $readme, $stable);
            $label = str_ends_with($name, '.md') ? '\* Tested up to WP version' : 'Tested up to';
            preg_match('/^' . $label . ':\h+(\S+)\h*$/m', $readme, $wp);
            $this->assertSame($version[1], $stable[1], $name);
            $this->assertSame($tested, $wp[1] ?? null, $name);
        }
    }
}
