<?php

/*
 *
 *  _          _   _     __  __  ____ _      __  __    _         _   _
 * | |   _   _| |_| |__ |  \/  |/ ___( )___  \ \/ /   / \  _   _| |_| |__
 * | |  | | | | __| '_ \| |\/| | |   |// __|  \  /   / _ \| | | | __| '_ \
 * | |__| |_| | |_| | | | |  | | |___  \__ \  /  \  / ___ \ |_| | |_| | | |
 * |_____\__,_|\__|_| |_|_|  |_|\____| |___/ /_/\_\/_/   \_\__,_|\__|_| |_|
 *
 * This program is free software: you can redistribute and/or modify
 * it under the terms of the CSSM Unlimited License v2.0.
 *
 * This license permits unlimited use, modification, and distribution
 * for any purpose while maintaining authorship attribution.
 *
 * The software is provided "as is" without warranty of any kind.
 *
 * @author LuthMC
 * @author Serhii Cherneha
 * @link https://chernega.eu.org/
 *
 *
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from the command line.\n");
    exit(1);
}

if ((bool)ini_get('phar.readonly')) {
    fwrite(STDERR, "Error: phar.readonly is enabled. Run with: php -d phar.readonly=0 tools/build-phar.php\n");
    exit(1);
}

/**
 * Parses CLI options:
 *   --output=<path>          Output PHAR file path (default: build/XAuth.phar)
 *   --virion=<dir>           Virion directory containing virion.yml and src/ (repeatable)
 *   --no-vendor              Do not require or bundle vendor/
 */
function parseCliOptions(array $argv): array {
    $output = 'build/XAuth.phar';
    $virions = [];
    $includeVendor = true;

    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--output=')) {
            $output = substr($arg, strlen('--output='));
        } elseif (str_starts_with($arg, '--virion=')) {
            $virions[] = substr($arg, strlen('--virion='));
        } elseif ($arg === '--no-vendor') {
            $includeVendor = false;
        } else {
            fwrite(STDERR, "Unknown argument: {$arg}\n");
            exit(1);
        }
    }

    return [
        'output' => $output,
        'virions' => $virions,
        'includeVendor' => $includeVendor,
    ];
}

/**
 * Extracts top-level scalar string keys from a simple YAML file (plugin.yml / virion.yml).
 *
 * @return array<string, string>
 */
function parseSimpleYaml(string $path): array {
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException("Failed to read YAML file: {$path}");
    }

    $result = [];
    foreach ($lines as $line) {
        if (preg_match('/^([A-Za-z0-9_-]+):\s*(.+?)\s*$/', $line, $m) === 1) {
            $value = trim($m[2]);
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }
            $result[$m[1]] = $value;
        }
    }

    return $result;
}

/**
 * Rewrites PHP namespace and symbol tokens for all shaded virion antigens.
 *
 * @param array<string, string> $shadeMap Map of antigen => antibody (e.g. 'SOFe\AwaitGenerator' => 'ChernegaSergiy\XAuth\libs\SOFe\AwaitGenerator')
 */
function shadePhpSource(string $source, array $shadeMap): string {
    if ($shadeMap === []) {
        return $source;
    }

    $tokens = token_get_all($source);
    $output = '';

    foreach ($tokens as $token) {
        if (!is_array($token)) {
            $output .= $token;
            continue;
        }

        [$id, $text] = $token;

        if ($id === T_NAME_QUALIFIED) {
            foreach ($shadeMap as $antigen => $antibody) {
                if ($text === $antigen || str_starts_with($text, $antigen . '\\')) {
                    $text = $antibody . substr($text, strlen($antigen));
                    break;
                }
            }
        } elseif ($id === T_NAME_FULLY_QUALIFIED) {
            foreach ($shadeMap as $antigen => $antibody) {
                $fqAntigen = '\\' . $antigen;
                if ($text === $fqAntigen || str_starts_with($text, $fqAntigen . '\\')) {
                    $text = '\\' . $antibody . substr($text, strlen($fqAntigen));
                    break;
                }
            }
        }

        $output .= $text;
    }

    return $output;
}

/**
 * Recursively iterates files in a directory.
 *
 * @return array<int, array{absolute: string, relative: string}>
 */
function collectFiles(string $baseDir): array {
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS)
    );

    $baseLen = strlen(rtrim($baseDir, '/\\')) + 1;

    /** @var SplFileInfo $fileInfo */
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }
        $abs = $fileInfo->getPathname();
        $rel = str_replace('\\', '/', substr($abs, $baseLen));
        $files[] = ['absolute' => $abs, 'relative' => $rel];
    }

    usort($files, static fn(array $a, array $b): int => strcmp($a['relative'], $b['relative']));

    return $files;
}

function shouldSkipVendorFile(string $relativePath): bool {
    $skipPatterns = [
        '#/\.git/#',
        '#/(tests|test|Tests|Test|docs|doc|examples|benchmark)/#',
        '#\.md$#i',
        '#(^|/)\.gitignore$#',
        '#(^|/)\.gitattributes$#',
        '#(^|/)phpunit\.xml(\.dist)?$#i',
        '#(^|/)phpstan\.neon(\.dist)?$#i',
    ];

    foreach ($skipPatterns as $pattern) {
        if (preg_match($pattern, $relativePath) === 1) {
            return true;
        }
    }

    return false;
}

$options = parseCliOptions($argv);
$rootDir = dirname(__DIR__);

$pluginYmlPath = $rootDir . '/plugin.yml';
if (!is_file($pluginYmlPath)) {
    fwrite(STDERR, "Error: plugin.yml not found in {$rootDir}\n");
    exit(1);
}

$pluginMeta = parseSimpleYaml($pluginYmlPath);
foreach (['name', 'version', 'main'] as $requiredKey) {
    if (!isset($pluginMeta[$requiredKey]) || $pluginMeta[$requiredKey] === '') {
        fwrite(STDERR, "Error: plugin.yml is missing required key '{$requiredKey}'.\n");
        exit(1);
    }
}

$mainClass = ltrim($pluginMeta['main'], '\\');
$lastSep = strrpos($mainClass, '\\');
if ($lastSep === false) {
    fwrite(STDERR, "Error: plugin.yml 'main' must include a namespace: {$mainClass}\n");
    exit(1);
}
$pluginNamespace = substr($mainClass, 0, $lastSep);
$libsNamespacePrefix = $pluginNamespace . '\\libs\\';

$shadeMap = [];
$virionSpecs = [];

foreach ($options['virions'] as $virionInput) {
    $virionDir = str_starts_with($virionInput, '/') ? $virionInput : $rootDir . '/' . $virionInput;
    $virionDir = realpath($virionDir);
    if ($virionDir === false || !is_dir($virionDir)) {
        fwrite(STDERR, "Error: Virion directory not found: {$virionInput}\n");
        exit(1);
    }

    $virionYmlPath = $virionDir . '/virion.yml';
    if (!is_file($virionYmlPath)) {
        fwrite(STDERR, "Error: virion.yml not found in {$virionDir}\n");
        exit(1);
    }

    $virionMeta = parseSimpleYaml($virionYmlPath);
    $antigen = trim($virionMeta['antigen'] ?? '', '\\');
    if ($antigen === '') {
        fwrite(STDERR, "Error: virion.yml in {$virionDir} is missing 'antigen'.\n");
        exit(1);
    }

    $virionSrcDir = $virionDir . '/src';
    if (!is_dir($virionSrcDir)) {
        fwrite(STDERR, "Error: Virion src/ directory not found in {$virionDir}\n");
        exit(1);
    }

    $antibody = $libsNamespacePrefix . $antigen;
    $shadeMap[$antigen] = $antibody;
    $virionSpecs[] = [
        'name' => $virionMeta['name'] ?? basename($virionDir),
        'version' => $virionMeta['version'] ?? 'unknown',
        'antigen' => $antigen,
        'antibody' => $antibody,
        'srcDir' => $virionSrcDir,
    ];
}

// Sort longest antigen first so nested namespaces match deterministically.
uksort($shadeMap, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

$vendorDir = $rootDir . '/vendor';
if ($options['includeVendor']) {
    if (!is_file($vendorDir . '/autoload.php')) {
        fwrite(STDERR, "Error: vendor/autoload.php not found. Run 'composer install --no-dev --optimize-autoloader' first (or pass --no-vendor).\n");
        exit(1);
    }
    if (is_dir($vendorDir . '/pocketmine')) {
        fwrite(STDERR, "Error: vendor/pocketmine detected! Run 'composer install --no-dev' so PocketMine-MP is not bundled into the plugin PHAR.\n");
        exit(1);
    }
}

$outputPath = str_starts_with($options['output'], '/')
    ? $options['output']
    : $rootDir . '/' . $options['output'];
$outputDir = dirname($outputPath);
if (!is_dir($outputDir) && !mkdir($outputDir, 0775, true) && !is_dir($outputDir)) {
    fwrite(STDERR, "Error: Unable to create output directory: {$outputDir}\n");
    exit(1);
}

if (is_file($outputPath) && !unlink($outputPath)) {
    fwrite(STDERR, "Error: Unable to remove existing output file: {$outputPath}\n");
    exit(1);
}

$phar = new Phar($outputPath);
$phar->setSignatureAlgorithm(Phar::SHA256);
$phar->startBuffering();
$phar->setStub("<?php __HALT_COMPILER();\n");

$fileCount = 0;

// 1. Add root metadata files.
foreach (['plugin.yml', 'LICENSE'] as $rootFile) {
    $abs = $rootDir . '/' . $rootFile;
    if (is_file($abs)) {
        $phar->addFile($abs, $rootFile);
        $fileCount++;
    }
}

// 2. Add resources/.
$resourcesDir = $rootDir . '/resources';
if (is_dir($resourcesDir)) {
    foreach (collectFiles($resourcesDir) as $entry) {
        $phar->addFile($entry['absolute'], 'resources/' . $entry['relative']);
        $fileCount++;
    }
}

// 3. Add plugin src/ with virion references shaded.
$srcDir = $rootDir . '/src';
foreach (collectFiles($srcDir) as $entry) {
    $pharPath = 'src/' . $entry['relative'];
    if (str_ends_with($entry['relative'], '.php')) {
        $content = file_get_contents($entry['absolute']);
        if ($content === false) {
            throw new RuntimeException("Failed to read {$entry['absolute']}");
        }
        $phar->addFromString($pharPath, shadePhpSource($content, $shadeMap));
    } else {
        $phar->addFile($entry['absolute'], $pharPath);
    }
    $fileCount++;
}

// 4. Add shaded virions under src/<PluginNamespace>/libs/<Antigen>/.
$libsPathPrefix = 'src/' . str_replace('\\', '/', $libsNamespacePrefix);
foreach ($virionSpecs as $virion) {
    $antigenPath = str_replace('\\', '/', $virion['antigen']);
    $shadedFiles = 0;

    foreach (collectFiles($virion['srcDir']) as $entry) {
        if (!str_ends_with($entry['relative'], '.php')) {
            continue;
        }
        if ($entry['relative'] !== $antigenPath && !str_starts_with($entry['relative'], $antigenPath . '/')) {
            continue;
        }
        $content = file_get_contents($entry['absolute']);
        if ($content === false) {
            throw new RuntimeException("Failed to read {$entry['absolute']}");
        }
        $targetPharPath = $libsPathPrefix . $entry['relative'];
        $phar->addFromString($targetPharPath, shadePhpSource($content, $shadeMap));
        $fileCount++;
        $shadedFiles++;
    }

    echo sprintf(
        "Shaded virion %s (%s): %s -> %s (%d files)\n",
        $virion['name'],
        $virion['version'],
        $virion['antigen'],
        $virion['antibody'],
        $shadedFiles
    );
}

// 5. Add runtime Composer vendor/ directory (e.g. grpc/grpc, google/protobuf).
if ($options['includeVendor']) {
    $vendorFiles = 0;
    foreach (collectFiles($vendorDir) as $entry) {
        $rel = $entry['relative'];
        if (shouldSkipVendorFile($rel)) {
            continue;
        }
        $phar->addFile($entry['absolute'], 'vendor/' . $rel);
        $fileCount++;
        $vendorFiles++;
    }
    echo sprintf("Bundled runtime vendor/: %d files\n", $vendorFiles);
}

$phar->setMetadata([
    'name' => $pluginMeta['name'],
    'version' => $pluginMeta['version'],
    'main' => $pluginMeta['main'],
    'api' => $pluginMeta['api'] ?? '',
    'creationTime' => time(),
    'shadedVirions' => array_map(
        static fn(array $v): array => [
            'name' => $v['name'],
            'version' => $v['version'],
            'antigen' => $v['antigen'],
            'antibody' => $v['antibody'],
        ],
        $virionSpecs
    ),
]);

if (extension_loaded('zlib')) {
    $phar->compressFiles(Phar::GZ);
}

$phar->stopBuffering();

$sizeKb = round((filesize($outputPath) ?: 0) / 1024, 1);
echo sprintf(
    "Built %s (%s v%s): %d files, %.1f KiB\n",
    $outputPath,
    $pluginMeta['name'],
    $pluginMeta['version'],
    $fileCount,
    $sizeKb
);
