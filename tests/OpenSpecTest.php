<?php

declare(strict_types=1);

namespace Test;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';

Assert::same('0', getenv('OPENSPEC_TELEMETRY'));

// Validate the specifications and the archive even while a new proposal is still a draft.
$specs = runOpenSpec(dirname(__DIR__), 'validate', '--specs', '--strict');
Assert::contains('openspec', array_column($specs['items'], 'id'));
$archive = runOpenSpec(dirname(__DIR__), 'validate', '--archived', '--strict');
Assert::notSame([], $archive['items']);

// Ask the real CLI for a proposal without touching any developer's active changes.
$project = __DIR__ . '/output/openspec-' . bin2hex(random_bytes(8));
try {
    FileSystem::createDir($project . '/openspec/changes/zkouska');
    FileSystem::copy(__DIR__ . '/../openspec/config.yaml', $project . '/openspec/config.yaml');
    $proposal = runOpenSpec($project, 'instructions', 'proposal', '--change', 'zkouska');
} finally {
    FileSystem::delete($project);
}

Assert::same('spec-driven', $proposal['schemaName']);
Assert::hasKey('context', $proposal);
Assert::contains('UserDB', $proposal['context']);
Assert::contains('AGENTS.md', $proposal['context']);
Assert::hasKey('rules', $proposal);
Assert::contains('GitHub issue', implode("\n", $proposal['rules']));

/** @return array<string, mixed> */
function runOpenSpec(string $project, string ...$arguments): array {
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
