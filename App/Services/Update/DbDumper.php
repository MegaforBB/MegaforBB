<?php
declare(strict_types=1);

namespace App\Services\Update;

use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * Saf PHP veritabanı yedeği (mysqldump gerektirmez). Her SQL ifadesi tek satırdır (veri içindeki satır sonları
 * PDO::quote ile kaçırılır); ifadeler tek başına duran "/*#*" + "/" satırıyla ayrılır.
 * Not: view/trigger/routine yedeklenmez (projede kullanılmıyor).
 */
final class DbDumper
{
    private const SEP = "/*#*/\n";

    /** @return array{tables: list<string>, statements: int} */
    public static function dump(string $gzPath): array
    {
        $pdo = Capsule::connection()->getPdo();
        $gz = gzopen($gzPath, 'wb6');
        if ($gz === false) {
            throw new \RuntimeException(lang('admin.update.err_dump_create'));
        }
        $tables = array_map(static fn ($r) => (string) array_values((array) $r)[0], Capsule::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
        $n = 0;
        $w = static function (string $sql) use ($gz, &$n): void {
            gzwrite($gz, $sql . "\n" . self::SEP);
            $n++;
        };
        foreach ($tables as $t) {
            $create = (string) array_values((array) Capsule::selectOne('SHOW CREATE TABLE `' . $t . '`'))[1];
            $w('DROP TABLE IF EXISTS `' . $t . '`;');
            $w(str_replace(["\r", "\n"], ' ', $create) . ';');

            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            try {
                $st = $pdo->query('SELECT * FROM `' . $t . '`');
                $batch = [];
                $cols = '';
                while (($row = $st->fetch(\PDO::FETCH_NUM)) !== false) {
                    if ($cols === '') {
                        $cols = '`' . implode('`,`', array_map(static fn ($i) => $st->getColumnMeta($i)['name'], range(0, $st->columnCount() - 1))) . '`';
                    }
                    $batch[] = '(' . implode(',', array_map(static fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
                    if (count($batch) >= 200) {
                        $w('INSERT INTO `' . $t . '` (' . $cols . ') VALUES ' . implode(',', $batch) . ';');
                        $batch = [];
                    }
                }
                if ($batch !== []) {
                    $w('INSERT INTO `' . $t . '` (' . $cols . ') VALUES ' . implode(',', $batch) . ';');
                }
                $st->closeCursor();
            } finally {
                $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }
        }
        gzclose($gz);

        return ['tables' => $tables, 'statements' => $n];
    }

    /** Yedeğin tamamını okuyup ifade sayısını doğrular (bozuk/kesik yedeği yakalar). */
    public static function verify(string $gzPath, int $expectedStatements): bool
    {
        $gz = gzopen($gzPath, 'rb');
        if ($gz === false) {
            return false;
        }
        $n = 0;
        while (($line = gzgets($gz)) !== false) {
            if ($line === self::SEP) {
                $n++;
            }
        }
        $eof = gzeof($gz);
        gzclose($gz);

        return $eof && $n === $expectedStatements;
    }

    /** @param list<string> $tables yedeklenen tablolar; yedekte olmayan (güncellemenin eklediği) tablolar silinir */
    public static function restore(string $gzPath, array $tables): void
    {
        $pdo = Capsule::connection()->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $pdo->exec("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO'");
        foreach (Capsule::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $r) {
            $t = (string) array_values((array) $r)[0];
            if (!in_array($t, $tables, true)) {
                $pdo->exec('DROP TABLE IF EXISTS `' . $t . '`');
            }
        }
        $gz = gzopen($gzPath, 'rb');
        if ($gz === false) {
            throw new \RuntimeException(lang('admin.update.err_dump_open'));
        }
        $buf = '';
        while (($line = gzgets($gz)) !== false) {
            if ($line === self::SEP) {
                $pdo->exec($buf);
                $buf = '';
            } else {
                $buf .= $line;
            }
        }
        gzclose($gz);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}
