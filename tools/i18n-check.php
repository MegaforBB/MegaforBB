<?php

declare(strict_types=1);

/**
 * i18n denetimi (bağımlılıksız, DB'siz).
 *
 *   php tools/i18n-check.php                 # kontroller: tr/en eşitliği, :param, çift tanım, çakışma, tanımsız anahtar
 *   php tools/i18n-check.php hardcode        # Twig/PHP hardcode envanteri (dosya bazlı; --json ile makine okunur)
 *   php tools/i18n-check.php --fix-baseline  # mevcut durumu tools/i18n-baseline.json'a yazar (yalnızca azalmayı kabul etmek için)
 *
 * Çıkış kodu 1: baseline'da olmayan yeni hata var (veya hardcode sayısı bir dosyada arttı).
 * Dinamik anahtar öneki izni: kodda `// i18n-dynamic: onek.` veya `{# i18n-dynamic: onek. #}` yorumu.
 * Not: hardcode sayıları regex sezgiseldir (alt sınıra yakın); amaç dosya bazlı iş listesi + gerilememe kapısı.
 */

$root = dirname(__DIR__);
$baselineFile = __DIR__ . DIRECTORY_SEPARATOR . 'i18n-baseline.json';
$args = array_slice($argv, 1);
$json = in_array('--json', $args, true);
$fix = in_array('--fix-baseline', $args, true);
$mode = in_array('hardcode', $args, true) || in_array('--hardcode', $args, true) ? 'hardcode' : 'check';

/** @return string[] */
function i18n_files(string $dir, array $exts): array
{
    $out = [];
    if (!is_dir($dir)) {
        return $out;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && in_array(strtolower($f->getExtension()), $exts, true)) {
            $out[] = str_replace('\\', '/', $f->getPathname());
        }
    }
    sort($out);
    return $out;
}

function i18n_rel(string $root, string $p): string
{
    return ltrim(substr($p, strlen(str_replace('\\', '/', $root))), '/');
}

/** Dil dosyasındaki girdiler: [anahtar => değer] ve çift tanım listesi (satır bazlı). */
function i18n_load_file(string $file, array &$dups): array
{
    $dups = [];
    $seen = [];
    foreach (file($file) as $i => $ln) {
        if (preg_match('/^\s*\x27((?:[^\x27\x5c]|\x5c.)*)\x27\s*=>/', $ln, $m)) {
            $k = stripcslashes($m[1]);
            if (isset($seen[$k])) {
                $dups[$k] = ($dups[$k] ?? 1) + 1;
            }
            $seen[$k] = true;
        }
    }
    return (array) require $file;
}

/** Eklenti 'translator.lines' filtre içeriği (class'ı include edip çağırır; DB/app gerekmez). */
function i18n_plugin_hook_lines(string $pluginDir, string $loc): array
{
    $f = $pluginDir . '/PluginHooks.php';
    if (!is_file($f) || !str_contains((string) file_get_contents($f), 'function translatorLines')) {
        return [];
    }
    try {
        if (!preg_match('/namespace\s+([^;]+);/', (string) file_get_contents($f), $m)) {
            return [];
        }
        $cls = '\\' . trim($m[1]) . '\\PluginHooks';
        if (!class_exists($cls, false)) {
            require_once $f;
        }
        return (array) $cls::translatorLines([], $loc);
    } catch (\Throwable $e) {
        return [];
    }
}

/** @return array{layers: array<string, array<string,string>>, dups: array<string, array>} kaynak adı => satırlar */
function i18n_layers(string $root, string $loc): array
{
    $layers = [];
    $dups = [];
    $base = $root . '/Inc/Lang/' . $loc . '.php';
    if (is_file($base)) {
        $d = [];
        $layers['base'] = i18n_load_file($base, $d);
        if ($d) {
            $dups['Inc/Lang/' . $loc . '.php'] = $d;
        }
    }
    foreach (glob($root . '/Inc/Lang/' . $loc . '.d/*.php') ?: [] as $f) {
        $d = [];
        $layers['.d/' . basename($f)] = i18n_load_file($f, $d);
        if ($d) {
            $dups['Inc/Lang/' . $loc . '.d/' . basename($f)] = $d;
        }
    }
    foreach (glob($root . '/Inc/Plugin/*', GLOB_ONLYDIR) ?: [] as $p) {
        $lines = [];
        if (is_file($p . '/lang/' . $loc . '.php')) {
            $lines = (array) require $p . '/lang/' . $loc . '.php';
        }
        $lines = array_merge($lines, i18n_plugin_hook_lines(str_replace('\\', '/', $p), $loc));
        if ($lines) {
            $layers['plugin:' . basename($p)] = $lines;
        }
    }
    return ['layers' => $layers, 'dups' => $dups];
}

function i18n_hardcode_twig(string $src): array
{
    $hits = [];
    $src = preg_replace('/\{#.*?#\}/s', '', $src);
    $scripts = '';
    $src = preg_replace_callback('#<(script|style)\b[^>]*>(.*?)</\1>#is', function ($m) use (&$scripts) {
        if (strtolower($m[1]) === 'script') {
            $scripts .= "\n" . $m[2];
        }
        return '';
    }, $src);
    $src = preg_replace(['/\{%.*?%\}/s', '/\{\{.*?\}\}/s'], '', $src);
    // öznitelikler
    if (preg_match_all('/\b(?:title|placeholder|aria-label|alt|data-confirm)\s*=\s*"([^"]*)"/i', $src, $m)) {
        foreach ($m[1] as $v) {
            if (preg_match('/\p{L}{2}/u', html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) {
                $hits[] = ['attr', trim($v)];
            }
        }
    }
    // metin düğümleri
    foreach (preg_split('/<[^>]*>/s', $src) as $t) {
        $t = trim(html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($t !== '' && preg_match('/\p{L}{2}/u', $t)) {
            $hits[] = ['text', preg_replace('/\s+/', ' ', $t)];
        }
    }
    // <script> içi sabit metinler
    $scripts = preg_replace(['#/\*.*?\*/#s', '#(?<![:\x27"])//[^\n]*#'], '', $scripts);
    if (preg_match_all('/(["\x27])((?:\x5c.|(?!\1).){3,}?)\1/u', $scripts, $m)) {
        foreach ($m[2] as $s) {
            if (str_contains($s, '{{') || str_contains($s, '{%')) {
                continue;
            }
            if (preg_match('/\p{L}{3}/u', $s) && (str_contains($s, ' ') || preg_match('/[^\x00-\x7F]/', $s)) && !preg_match('/^[a-z0-9_\-\s.#:\/\[\]=>,()*+~]+$/', $s)) {
                $hits[] = ['js', $s];
            }
        }
    }
    return $hits;
}

function i18n_hardcode_php(string $src): array
{
    $hits = [];
    $pats = [
        '/->(?:set|add|flash|with)\(\s*\x27(?:error|success|warning|info|status)\x27\s*,\s*(\x27|")(.+?)\1/',
        '/\x27(?:error|errors|message|msg)\x27\s*=>\s*(\x27|")(.+?)\1/',
        '/\$errors?\[[^\]]*\]\s*=\s*(\x27|")(.+?)\1/',
        '/throw\s+new\s+[\\\\\w]+\(\s*(\x27|")(.+?)\1/',
    ];
    foreach (preg_split('/\R/', $src) as $line) {
        if (preg_match('/\b(lang|core__|admin__)\(/', $line) || preg_match('~^\s*(//|\*|#)~', $line)) {
            continue;
        }
        foreach ($pats as $p) {
            if (preg_match($p, $line, $m)) {
                $s = $m[2];
                if (preg_match('/\p{L}{3}/u', $s) && (str_contains($s, ' ') || preg_match('/[^\x00-\x7F]/', $s)) && !str_contains($s, '$')) {
                    $hits[] = ['php', $s];
                    break;
                }
            }
        }
    }
    return $hits;
}

// ---- hardcode envanteri -----------------------------------------------------------------
function i18n_hardcode_inventory(string $root): array
{
    $inv = ['twig' => [], 'php' => []];
    $detail = [];
    foreach (array_merge(i18n_files($root . '/Inc/Template', ['twig']), i18n_files($root . '/Inc/Plugin', ['twig'])) as $f) {
        $h = i18n_hardcode_twig((string) file_get_contents($f));
        if ($h) {
            $inv['twig'][i18n_rel($root, $f)] = count($h);
            $detail[i18n_rel($root, $f)] = $h;
        }
    }
    foreach (array_merge(i18n_files($root . '/App', ['php']), i18n_files($root . '/Inc/Plugin', ['php'])) as $f) {
        if (str_contains($f, '/Database/migrations/')) {
            continue;
        }
        $h = i18n_hardcode_php((string) file_get_contents($f));
        if ($h) {
            $inv['php'][i18n_rel($root, $f)] = count($h);
            $detail[i18n_rel($root, $f)] = $h;
        }
    }
    arsort($inv['twig']);
    arsort($inv['php']);
    return [$inv, $detail];
}

$baseline = is_file($baselineFile) ? (array) json_decode((string) file_get_contents($baselineFile), true) : [];

// ---- hardcode modu ----------------------------------------------------------------------
if ($mode === 'hardcode') {
    [$inv, $detail] = i18n_hardcode_inventory($root);
    if ($json) {
        echo json_encode(['twig' => $inv['twig'], 'php' => $inv['php'], 'detail' => $detail], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
        exit(0);
    }
    $themes = [];
    foreach ($inv['twig'] as $f => $n) {
        $parts = explode('/', $f);
        $k = ($parts[1] ?? '') . '/' . ($parts[2] ?? '') . (($parts[0] ?? '') === 'Inc' && ($parts[1] ?? '') === 'Plugin' ? '' : '');
        $themes[$k] = ($themes[$k] ?? 0) + $n;
    }
    echo "== Twig hardcode: " . array_sum($inv['twig']) . " bulgu, " . count($inv['twig']) . " dosya\n";
    foreach ($themes as $k => $n) {
        echo sprintf("   %-32s %d\n", $k, $n);
    }
    echo "== PHP hardcode: " . array_sum($inv['php']) . " bulgu, " . count($inv['php']) . " dosya\n";
    foreach (array_slice($inv['php'], 0, 15, true) as $f => $n) {
        echo sprintf("   %-60s %d\n", $f, $n);
    }
    echo "== En kötü 30 Twig dosyası\n";
    foreach (array_slice($inv['twig'], 0, 30, true) as $f => $n) {
        echo sprintf("   %3d  %s\n", $n, $f);
    }
    echo "(ayrıntı: --json; baseline: --fix-baseline)\n";
    if ($fix) {
        $baseline['hardcode'] = $inv;
        file_put_contents($baselineFile, json_encode($baseline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
        echo "baseline güncellendi.\n";
        exit(0);
    }
    $new = [];
    foreach (['twig', 'php'] as $t) {
        foreach ($inv[$t] as $f => $n) {
            if ($n > ($baseline['hardcode'][$t][$f] ?? 0) && isset($baseline['hardcode'])) {
                $new[] = "$f ($n > " . ($baseline['hardcode'][$t][$f] ?? 0) . ")";
            }
        }
    }
    if ($new) {
        echo "HATA: hardcode arttı:\n  " . implode("\n  ", $new) . "\n";
        exit(1);
    }
    exit(0);
}

// ---- normal kontroller ----------------------------------------------------------------------
$errors = [];     // her zaman hata
$newIssues = [];  // baseline'a göre yeni
$info = [];

$L = [];
$merged = [];
$dupAll = [];
$collisions = [];
foreach (['tr', 'en'] as $loc) {
    $L[$loc] = i18n_layers($root, $loc);
    $merged[$loc] = [];
    $owner = [];
    foreach ($L[$loc]['layers'] as $src => $lines) {
        foreach ($lines as $k => $v) {
            if (isset($owner[$k])) {
                $collisions[$loc . ':' . $k] = $owner[$k] . ' -> ' . $src;
            }
            $owner[$k] = $src;
            $merged[$loc][$k] = (string) $v;
        }
    }
    foreach ($L[$loc]['dups'] as $file => $d) {
        foreach ($d as $k => $n) {
            $dupAll[$file . ':' . $k] = $n;
        }
    }
}

// 1) tr/en eşitliği ve :param
$onlyTr = array_diff_key($merged['tr'], $merged['en']);
$onlyEn = array_diff_key($merged['en'], $merged['tr']);
$paramMismatch = [];
foreach (array_intersect_key($merged['tr'], $merged['en']) as $k => $v) {
    preg_match_all('/:[A-Za-z_]\w*/', $v, $a);
    preg_match_all('/:[A-Za-z_]\w*/', $merged['en'][$k], $b);
    $a = array_unique($a[0]);
    $b = array_unique($b[0]);
    sort($a);
    sort($b);
    if ($a !== $b) {
        $paramMismatch[] = $k;
    }
}
$same = [];
foreach (array_intersect_key($merged['tr'], $merged['en']) as $k => $v) {
    if ($v === $merged['en'][$k] && preg_match('/\p{L}{3}/u', $v)) {
        $same[] = $k;
    }
}

// 3) tanımsız anahtarlar
$used = [];
$dynamic = [];
$allowPrefix = [];
$files = array_merge(
    i18n_files($root . '/Inc/Template', ['twig']),
    i18n_files($root . '/Inc/Plugin', ['twig', 'php']),
    i18n_files($root . '/App', ['php']),
    i18n_files($root . '/Forecor', ['php']),
    i18n_files($root . '/Route', ['php'])
);
foreach ($files as $f) {
    $src = (string) file_get_contents($f);
    if (preg_match_all('/i18n-dynamic:\s*([\w.\-]+)/', $src, $m)) {
        foreach ($m[1] as $p) {
            $allowPrefix[$p] = true;
        }
    }
    if (preg_match_all('/(?<![\w$>\x27"])(lang|core__|admin__)\(\s*(\x27|")([\w.\-]+)\2\s*([~.]?)/', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) {
            if ($x[4] !== '') {
                $dynamic[$x[3]] = true;
                continue;
            }
            $used[$x[3] . '|' . ($x[1] === 'admin__' ? 'a' : 'c')][i18n_rel($root, $f)] = true;
        }
    }
}
$undefined = [];
foreach ($used as $kk => $where) {
    [$k, $t] = explode('|', $kk);
    $defined = isset($merged['tr'][$k]) || isset($merged['en'][$k])
        || ($t === 'a' && (isset($merged['tr']['admin.' . $k]) || isset($merged['en']['admin.' . $k])));
    if ($defined) {
        continue;
    }
    foreach (array_keys($allowPrefix) as $p) {
        if (str_starts_with($k, $p)) {
            continue 2;
        }
    }
    $undefined[$k] = array_key_first($where);
}
ksort($undefined);

$report = [
    'tr_keys' => count($merged['tr']), 'en_keys' => count($merged['en']),
    'only_tr' => array_keys($onlyTr), 'only_en' => array_keys($onlyEn),
    'param_mismatch' => $paramMismatch,
    'duplicates' => array_keys($dupAll),
    'collisions' => array_keys($collisions),
    'undefined' => array_keys($undefined),
    'dynamic_prefixes' => array_keys($dynamic),
    'tr_equals_en' => count($same),
];

[$hc] = i18n_hardcode_inventory($root);

if ($fix) {
    $baseline = [
        'duplicates' => $report['duplicates'], 'collisions' => $report['collisions'],
        'undefined' => $report['undefined'], 'only_tr' => $report['only_tr'], 'only_en' => $report['only_en'],
        'param_mismatch' => $report['param_mismatch'], 'hardcode' => $hc,
    ];
    file_put_contents($baselineFile, json_encode($baseline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
    echo "baseline yazıldı: " . $baselineFile . "\n";
}

foreach (['only_tr', 'only_en', 'param_mismatch', 'duplicates', 'collisions', 'undefined'] as $c) {
    foreach (array_diff($report[$c], (array) ($baseline[$c] ?? [])) as $k) {
        $extra = $c === 'undefined' ? ' (' . $undefined[$k] . ')' : ($c === 'collisions' ? ' (' . $collisions[$k] . ')' : '');
        $newIssues[] = "[$c] $k$extra";
    }
}
foreach (['twig', 'php'] as $t) {
    foreach ($hc[$t] as $f => $n) {
        if (isset($baseline['hardcode']) && $n > ($baseline['hardcode'][$t][$f] ?? 0)) {
            $newIssues[] = "[hardcode-$t] $f ($n > " . ($baseline['hardcode'][$t][$f] ?? 0) . ")";
        }
    }
}

if ($json) {
    echo json_encode($report + ['new_issues' => $newIssues, 'hardcode' => $hc], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
} else {
    printf("tr=%d en=%d | tr'de olup en'de yok=%d | en'de olup tr'de yok=%d | :param uyuşmazlık=%d\n", count($merged['tr']), count($merged['en']), count($onlyTr), count($onlyEn), count($paramMismatch));
    printf("çift tanım=%d | dosyalar arası çakışma=%d | tanımsız anahtar=%d | dinamik önek=%d | tr==en aynı değer=%d (uyarı)\n", count($dupAll), count($collisions), count($undefined), count($dynamic), count($same));
    printf("hardcode (baseline kapısı): twig=%d, php=%d\n", array_sum($hc['twig']), array_sum($hc['php']));
    if ($undefined) {
        echo "-- tanımsız:\n";
        foreach ($undefined as $k => $f) {
            echo "   $k  ($f)\n";
        }
    }
    if ($collisions) {
        echo "-- çakışmalar:\n";
        foreach ($collisions as $k => $s) {
            echo "   $k  $s\n";
        }
    }
    if ($newIssues) {
        echo "\nHATA: baseline'da olmayan " . count($newIssues) . " yeni sorun:\n  " . implode("\n  ", $newIssues) . "\n";
    } else {
        echo "\nOK: baseline'a göre yeni sorun yok.\n";
    }
}
exit($newIssues ? 1 : 0);
