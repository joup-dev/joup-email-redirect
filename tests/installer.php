<?php

declare(strict_types=1);

require dirname(__DIR__) . '/plugin/vendor/autoload.php';

use JOUP\EmailRedirect\Info\Version;
use JOUP\EmailRedirect\Installer\Package\Info\Version as PackageVersion;
use JOUP\EmailRedirect\Installer\Package\InstallLock;
use JOUP\EmailRedirect\Installer\Package\MailDirectorInstaller;
use JOUP\EmailRedirect\Installer\Package\Schema\SchemaInstaller;
use JOUP\EmailRedirect\Installer\Package\Source\SourceInstaller;

function get_option(string $name, $default = null) {
    return $GLOBALS['versions'][$name] ?? $default;
}

function update_option(string $name, $value): bool {
    if (($GLOBALS['versions'][$name] ?? null) === $value) {
        return false;
    }
    $GLOBALS['versions'][$name] = $value;
    return true;
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

$lock = new class extends InstallLock {
    public int $runs = 0;
    public bool $held = false;

    public function run(callable $operation): void {
        $this->runs++;
        $this->held = true;
        try {
            $operation();
        } finally {
            $this->held = false;
        }
    }
};
$schema = new class($lock) extends SchemaInstaller {
    public array $operations = [];
    private InstallLock $lock;

    public function __construct(InstallLock $lock) {
        $this->lock = $lock;
    }

    public function install(): void {
        check($this->lock->held, 'Package lock covers schema installation');
        $this->operations[] = 'install';
    }

    protected function migrations(): array {
        return ['1.0.0' => ['target' => '2.0.0', 'apply' => function (): void {
            check($this->lock->held, 'Package lock covers schema migration');
            $this->operations[] = 'migrate';
        }]];
    }
};

$directory = sys_get_temp_dir() . '/maildirector-install-' . bin2hex(random_bytes(6));
mkdir($directory, 0700);
$file = $directory . '/package.txt';
try {
    $installer = new MailDirectorInstaller($schema, new SourceInstaller($directory), $lock);
    $installer->run();
    $sample = file_get_contents($file);
    check(Version::getPluginVersion() === PackageVersion::getPluginVersion()
        && Version::getSchemaVersion() === PackageVersion::getSchemaVersion()
        && strpos($sample, PackageVersion::getPluginVersion()) !== false, 'Fresh installation records both versions and copies the source package');

    file_put_contents($file, 'repair me');
    $installer->run();
    check($lock->runs === 1 && file_get_contents($file) === 'repair me', 'Matching versions skip package work');
    $installer->run(true);
    check($schema->operations === ['install', 'install'] && file_get_contents($file) === $sample,
        'Activation reapplies the schema and overwrites damaged packaged files');

    $GLOBALS['versions'][Version::SCHEMA_OPTION] = 1;
    $GLOBALS['versions'][Version::PLUGIN_OPTION] = '27.0.0';
    file_put_contents($file, 'older package');
    $installer->run();
    check($schema->operations === ['install', 'install', 'migrate']
        && Version::getSchemaVersion() === '2.0.0' && file_get_contents($file) === $sample,
        'An older installation migrates the legacy schema version and updates the source package');

    $GLOBALS['versions'][Version::SCHEMA_OPTION] = 2;
    $installer->run();
    check($lock->runs === 3, 'The existing integer schema version 2 is recognized as current');
} finally {
    if (is_file($file)) {
        unlink($file);
    }
    rmdir($directory);
}
