<?php

declare(strict_types=1);

/** @testCase */

namespace Test;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Tester\Assert;
use Tester\TestCase;

require_once __DIR__ . '/bootstrap.php';

final class OpenSpecTest extends TestCase
{
    public function testSpecificationsAreValid(): void {
        // A new proposal may still be a draft.
        $specs = $this->runOpenSpec(dirname(__DIR__), 'validate', '--specs', '--strict');
        Assert::contains('openspec', array_column($specs['items'], 'id'));
    }

    public function testArchivedTasksAreComplete(): void {
        $archive = $this->runOpenSpec(dirname(__DIR__), 'validate', '--archived', '--strict');
        Assert::notSame([], $archive['items']);
    }

    public function testProposalUsesProjectRules(): void {
        // Ask the real CLI for a proposal without touching any developer's active changes.
        $project = __DIR__ . '/output/openspec-' . bin2hex(random_bytes(8));
        try {
            FileSystem::createDir($project . '/openspec/changes/zkouska');
            FileSystem::copy(__DIR__ . '/../openspec/config.yaml', $project . '/openspec/config.yaml');
            $proposal = $this->runOpenSpec($project, 'instructions', 'proposal', '--change', 'zkouska');
        } finally {
            FileSystem::delete($project);
        }

        Assert::same('spec-driven', $proposal['schemaName']);
        Assert::hasKey('context', $proposal);
        Assert::contains('UserDB', $proposal['context']);
        Assert::contains('AGENTS.md', $proposal['context']);
        Assert::hasKey('rules', $proposal);
        Assert::contains('GitHub issue', implode("\n", $proposal['rules']));
    }

    /** @return array<string, mixed> */
    private function runOpenSpec(string $project, string ...$arguments): array {
        Assert::same('0', getenv('OPENSPEC_TELEMETRY'));
        $binary = getenv('FLOX_ENV') . '/bin/openspec';
        Assert::true(is_executable($binary), 'The project Flox environment must provide OpenSpec.');
        $command = [$binary, ...array_values($arguments), '--json'];
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes, $project);
        Assert::true(is_resource($process));
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        Assert::same(0, proc_close($process), (string) $output);
        $result = Json::decode((string) $output, forceArrays: true);
        Assert::true(is_array($result));
        return $result;
    }
}

(new OpenSpecTest())->run();
