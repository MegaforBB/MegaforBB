<?php

declare(strict_types=1);

/**
 * Tüm Twig şablonlarını DERLER (sözdizimi + etiket dengesi). Özel fonksiyon/filtre/test adları sahte tanımlanır;
 * yalnızca yapısal hatalar (kapanmayan blok, fazla endfor vb.) yakalanır. Yayından önce çalıştırın: php tools/twig-lint.php
 */
require __DIR__ . '/../Library/vendor/autoload.php';

use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

$twig = new Environment(new ArrayLoader([]));
$twig->registerUndefinedFunctionCallback(static fn (string $n) => new TwigFunction($n, static fn () => null));
$twig->registerUndefinedFilterCallback(static fn (string $n) => new TwigFilter($n, static fn ($v = null) => $v));
$twig->addTest(new TwigTest('callable', static fn () => true));

$root = dirname(__DIR__);
$bad = 0;
$n = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/Inc', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!str_ends_with($f->getFilename(), '.twig')) {
        continue;
    }
    $n++;
    try {
        $twig->parse($twig->tokenize(new Source((string) file_get_contents($f->getPathname()), $f->getPathname())));
    } catch (Throwable $e) {
        $bad++;
        echo 'HATA ' . substr($f->getPathname(), strlen($root) + 1) . ': ' . $e->getMessage() . PHP_EOL;
    }
}
echo ($bad === 0 ? "OK: $n şablon derlendi." : "$bad / $n şablonda hata.") . PHP_EOL;
exit($bad === 0 ? 0 : 1);
