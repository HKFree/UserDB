<?php

declare(strict_types=1);

namespace Test;

use Nette\Utils\FileSystem;
use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';

// Running the whole suite alone would hide OpenSpec in the Nette Tester check again.
$file = __DIR__ . '/../.github/workflows/openspec.yml';
Assert::true(is_file($file), 'OpenSpec must have a separate GitHub Actions check.');
$workflow = FileSystem::read($file);
Assert::match('~^  push:$~m', $workflow);
Assert::match('~^  pull_request:$~m', $workflow);
Assert::match('~^    name: OpenSpec$~m', $workflow);
Assert::match('~^ +(?:run: )?flox activate -- vendor/bin/tester -C -o tap tests/OpenSpecTest\.php$~m', $workflow);
