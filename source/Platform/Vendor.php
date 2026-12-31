<?php

declare(strict_types=1);

namespace Source\Platform;

use Composer\Autoload\ClassLoader;

/** Classes do vendor sem o vendor/autoload.php, que abriria uma loja ao ser incluído. */
final class Vendor
{
    private static bool $ready = false;

    public static function load(): void
    {
        if (self::$ready || class_exists(ClassLoader::class, false)) {
            return;
        }
        self::$ready = true;
        $folder = dirname(__DIR__, 2) . '/vendor/composer';
        require_once "{$folder}/ClassLoader.php";
        $loader = new ClassLoader();
        foreach (require "{$folder}/autoload_psr4.php" as $namespace => $folders) {
            $loader->setPsr4($namespace, $folders);
        }
        $loader->register();
    }
}
