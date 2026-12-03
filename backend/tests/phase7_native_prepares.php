<?php
declare(strict_types=1);
// Runs only against a disposable PostgreSQL instance, never production.
require __DIR__.'/../vendor/autoload.php';
use App\Config\LoggingPDO;
use App\Config\LoggingPDOStatement;
$dsn=getenv('PHASE07_TEST_DSN');
if (!$dsn || getenv('PHASE07_ISOLATED_DATABASE') !== '1') {
    throw new RuntimeException('Explicit isolated database required');
}
$db=new LoggingPDO($dsn, getenv('PHASE07_TEST_USER'), getenv('PHASE07_TEST_PASSWORD'));
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
$db->setAttribute(PDO::ATTR_STATEMENT_CLASS,[LoggingPDOStatement::class,[]]);
function expect(bool $value,string $label): void {
    if (!$value) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
$stmt=$db->prepare('SELECT CAST(:n AS integer)+CAST(:n AS integer)');
$stmt->execute(['n'=>7]);
expect((int)$stmt->fetchColumn()===14,'repeated named PostgreSQL parameter');
$stmt=$db->prepare('SELECT CAST(? AS text)');
$payload="x' OR 1=1 --";
$stmt->execute([$payload]);
expect($stmt->fetchColumn()===$payload,'bound input remains data');
$stmt=$db->prepare('SELECT CAST(:id AS uuid), CAST(:flag AS boolean), CAST(:value AS text)');
$stmt->bindValue(':id','00000000-0000-4000-8000-000000000001');
$stmt->bindValue(':flag',false,PDO::PARAM_BOOL);
$stmt->bindValue(':value',null,PDO::PARAM_NULL);
$stmt->execute();
$row=$stmt->fetch(PDO::FETCH_NUM);
expect($row[0]==='00000000-0000-4000-8000-000000000001' && $row[1]===false && $row[2]===null,'typed UUID boolean and null parameters');
$stmt=$db->prepare('SELECT i FROM generate_series(1,5) AS i ORDER BY i LIMIT ? OFFSET ?');
$stmt->bindValue(1,2,PDO::PARAM_INT);
$stmt->bindValue(2,1,PDO::PARAM_INT);
$stmt->execute();
expect(array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN))===[2,3],'native pagination parameters');
