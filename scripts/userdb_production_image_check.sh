#!/usr/bin/env bash
# Checks a built production image (Dockerfile): it holds the packages of composer.lock without the
# development ones, and the console that applies the migrations during a deployment starts.
# The container runs without network. Build from a checkout without app/config/config.local.neon: a local one gets
# into the image and the console reads it.
#
#   docker build . --tag userdb:check
#   scripts/userdb_production_image_check.sh userdb:check
set -euo pipefail

image="${1:?Usage: scripts/userdb_production_image_check.sh <image>}"

run() {
    docker run --rm --network none "$image" "$@"
}

# The directories are checked too: files copied from a checkout are not in the list of installed packages.
run php -r '
    $lock = json_decode(file_get_contents("composer.lock"), true, flags: JSON_THROW_ON_ERROR);
    $installed = json_decode(file_get_contents("vendor/composer/installed.json"), true, flags: JSON_THROW_ON_ERROR);
    // Packages from a branch keep one version for all its commits, the reference tells them apart.
    $version = fn (array $package): string => $package["version"] . " " . ($package["source"]["reference"] ?? $package["dist"]["reference"]);
    $versions = fn (array $packages): array => array_combine(array_column($packages, "name"), array_map($version, $packages));
    $expected = $versions($lock["packages"]);
    $actual = $versions($installed["packages"]);
    ksort($expected);
    ksort($actual);
    $development = array_filter(array_column($lock["packages-dev"], "name"), fn (string $name): bool => is_dir("vendor/$name"));
    if ($expected !== $actual || $development !== []) {
        fwrite(STDERR, "Installed differently from composer.lock: " . json_encode(array_diff_assoc($expected, $actual) + array_diff_assoc($actual, $expected)) . "\n");
        fwrite(STDERR, "Development packages in vendor/: " . implode(", ", $development) . "\n");
        exit(1);
    }
    echo count($actual), " packages of composer.lock, no development ones\n";
'

# Help creates the command without the settings of a deployment; the list of all commands asks for the Digisign keys.
run php bin/console migrations:continue --help >/dev/null
echo "bin/console offers migrations:continue"
