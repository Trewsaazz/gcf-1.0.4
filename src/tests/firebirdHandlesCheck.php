<?php
/**
 * Comprova handles, transaccions i paràmetres del driver Firebird amb ibase_* simulades (sense BBDD).
 * Executar sense extensions:  php -n src/tests/firebirdHandlesCheck.php
 */

use gcf\cache\cachePlugin;
use gcf\database\DatabaseConnector;
use gcf\database\models\DataMapper;
use gcf\database\SQLQuery;

if (extension_loaded('interbase'))
    exit("Executa'l amb php -n: l'extensió interbase real està carregada\n");

error_reporting(E_ALL & ~E_DEPRECATED);

spl_autoload_register(function (string $class) {
    $file = dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) require_once $file;
});

const IBASE_CONCURRENCY = 2;

final class FakeDb
{
    public static array $log = [], $rows = [], $trans = [];
    public static string $failOn = '';

    public static function handle() { return fopen('php://memory', 'r'); }

    public static function end($res, string $op) : bool
    {
        self::$log[] = $op;
        return !isset(self::$trans[(int)$res]) || fclose($res);
    }
}

function ibase_connect(...$args) { FakeDb::$log[] = 'connect'; return FakeDb::handle(); }
function ibase_close($res) { return fclose($res); }
function ibase_errmsg() { return 'too many open handles to database'; }
function ibase_trans($mode, $cnx) { $t = FakeDb::handle(); FakeDb::$trans[(int)$t] = true; return $t; }
function ibase_commit($res) { return FakeDb::end($res, 'commit'); }
function ibase_rollback($res) { return FakeDb::end($res, 'rollback'); }
function ibase_free_result($res) { return fclose($res); }
function ibase_num_fields($res) { return 1; }
function ibase_field_info($res, $n) { return ['name' => 'ID', 'alias' => 'ID', 'type' => 'INTEGER', 'length' => 4, 'relation' => 'T']; }
function ibase_fetch_assoc($res) { return array_shift(FakeDb::$rows[(int)$res]) ?? false; }
function ibase_fetch_row($res) { $row = ibase_fetch_assoc($res); return $row ? array_values($row) : false; }
function ibase_query($cnx, $sql, ...$params)
{
    if (FakeDb::$failOn !== '' && str_contains($sql, FakeDb::$failOn)) {
        FakeDb::$failOn = '';
        return false;
    }
    FakeDb::$log[] = $sql . ($params ? ' ' . json_encode($params) : '');
    if (!preg_match('/^\s*(select|with|insert.*returning)/i', $sql))
        return 1;
    $res = FakeDb::handle();
    FakeDb::$rows[(int)$res] = [['ID' => 1], ['ID' => 2], ['ID' => 3]];
    return $res;
}

function check(string $what, bool $ok) : void
{
    echo($ok ? "OK    " : "ERROR ") . "$what\n";
    if (!$ok) exit(1);
}

function throws(callable $fn) : bool
{
    try { $fn(); return false; } catch (gcf\database\drivers\errorQuerySQL) { return true; }
}

$db = new DatabaseConnector('host:db', 'user', 'pass');

$mapper = new class($db, 'T', 'ID', 'int') extends DataMapper {};
$mapper->Carrega();
$n = 0;
foreach ($mapper->result as $row) { $n++; $mapper->Carrega(7); }
check('Carrega() dins un foreach del mateix mapper no talla el bucle', $n === 3);

$q = new SQLQuery($db);
$id = $q->iniciTrans();
$q->fer_consulta('update A');
FakeDb::$failOn = 'update B';
check('sense handles a mitja transacció: excepció', throws(fn() => $q->fer_consulta('update B')));
check('... i update B no s\'executa fora de la transacció', !in_array('update B', FakeDb::$log));
$q->ferRollback($id);

$id = $q->iniciTrans();
$q->fer_consulta('update C');
$q->tanca_consulta();
check('tanca_consulta() abans de ferCommit() conserva la transacció', $q->ferCommit($id) && end(FakeDb::$log) === 'commit');

foreach (['with x as (select 1) select * from x', 'insert into T returning ID', 'Select * from T'] as $sql) {
    $q->fer_consulta($sql, true);
    for ($n = 0; !$q->Eof(); $q->Skip()) if ($q->row) $n++;
    check("retorna files: $sql", $n === 3);
}
$q->fer_consulta('update D');
check('un DML sense resultat dona Eof', $q->Eof());

$outer = new SQLQuery($db);
$outer->fer_consulta('select outer', true);
FakeDb::$failOn = 'select inner';
check('sense handles amb un altre cursor obert: excepció', throws(fn() => $q->fer_consulta('select inner')));
for ($n = 0; !$outer->Eof(); $outer->Skip()) $n++;
check('... i el cursor extern continua sencer', $n === 3);

$outer->tanca_consulta();
$mapper->result->close();
FakeDb::$failOn = 'select sol';
FakeDb::$log = [];
$q->fer_consulta('select sol', true);
check('sense res més obert reconnecta i repeteix', $q->row === ['ID' => 1] && in_array('connect', FakeDb::$log));

$cache = new class implements cachePlugin {
    public array $data = [];
    public function set($key, $value, $expireTime = 0) : mixed { return $this->data[$key] = $value; }
    public function get($key) { return $this->data[$key] ?? false; }
    public function delete($key) : bool { unset($this->data[$key]); return true; }
    public function inc($key, ?int $value = null) {}
    public function dec($key, ?int $value = null) {}
};
$sql = 'select * from T where ID = ?';
foreach ([1, 2] as $param) (new SQLQuery($db, $cache))->fer_consulta($sql, true, [$param]);
check('la clau de cache distingeix els paràmetres', count($cache->data) === 2);

FakeDb::$log = [];
$q->fer_consulta($sql, true, ["' or 1=1"]);
$q->LastRecord();
check('consulta i LastRecord() envien els paràmetres a part', FakeDb::$log === array_fill(0, 2, $sql . ' ["\' or 1=1"]'));

echo "Tot correcte\n";
