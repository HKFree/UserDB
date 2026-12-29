<?php

declare(strict_types=1);

namespace Test;

use Nette\Utils\FileSystem;
use Tester\Assert;
use Tester\TestCase;

require_once __DIR__ . '/../vendor/autoload.php';
\Tester\Environment::setup();

/**
 * The production image (Dockerfile) holds only the packages the application runs on. The tests read the files the
 * image is built from; the built image is checked by scripts/userdb_production_image_check.sh in docker-build.yml.
 */
final class ProductionImageTest extends TestCase
{
    public function testComposerLeavesOutDevelopmentPackages(): void {
        preg_match_all('~^RUN .*\bcomposer (?:install|update|require)\b.*$~m', FileSystem::read(__DIR__ . '/../Dockerfile'), $commands);
        Assert::count(1, $commands[0]);
        Assert::match('~^RUN composer install\b.* --no-dev\b~', $commands[0][0]);
    }

    /** `COPY . /opt/userdb` would otherwise put vendor/ of the checkout over the packages Composer installed in the image. */
    public function testVendorOfTheCheckoutStaysOutOfTheImage(): void {
        $patterns = array_map(trim(...), explode("\n", FileSystem::read(__DIR__ . '/../.dockerignore')));
        Assert::contains('vendor', $patterns);
        Assert::same([], preg_grep('~^!.*vendor~', $patterns), 'No exception may return a part of vendor/ to the image.');
    }
}

(new ProductionImageTest())->run();
