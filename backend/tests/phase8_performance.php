<?php
declare(strict_types=1);
// Disposable CI database only. Never use a production URL or production data.
require __DIR__.'/../vendor/autoload.php';
use App\Config\DatabaseConnectionPolicy;
use App\Config\LoggingPDO;
use App\Config\LoggingPDOStatement;

$dsn=getenv('PHASE07_TEST_DSN') ?: '';
if (getenv('PHASE07_ISOLATED_DATABASE')!=='1' ||
    !preg_match('/\Apgsql:host=phase07-db-[a-zA-Z0-9-]+;port=5432;dbname=hrms_phase07;sslmode=disable\z/',$dsn)) {
    throw new RuntimeException('Disposable Phase 07 CI database required');
}
function requireCheck(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
}
function connectIsolated(): LoggingPDO {
    global $dsn;
    $db=new LoggingPDO($dsn.';connect_timeout=5',getenv('PHASE07_TEST_USER'),getenv('PHASE07_TEST_PASSWORD'));
    $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    $db->setAttribute(PDO::ATTR_STATEMENT_CLASS,[LoggingPDOStatement::class,[]]);
    return $db;
}
function sessionInit(LoggingPDO $db,string $mode): int {
    // Exact baseline SQL sequence vs current shared production helper, using
    // the isolated test login instead of the managed service runtime role.
    LoggingPDO::$queryCount=0;
    $identity=$db->query('SELECT current_user AS effective_role,session_user AS login_role')->fetch();
    $login=getenv('PHASE07_TEST_USER');
    requireCheck($identity['effective_role']===$login && $identity['login_role']===$login,'test login identity');
    if ($mode==='before') {
        requireCheck($db->query('SELECT current_user')->fetchColumn()===$login,'baseline duplicate role check');
        $db->exec("SET search_path TO pg_catalog, public, pg_temp");
        $db->exec("SET statement_timeout TO '20s'");
        $db->exec("SET lock_timeout TO '5s'");
        $db->exec("SET idle_in_transaction_session_timeout TO '30s'");
        $db->exec("SET application_name TO 'hrms-api'");
    } elseif ($mode==='after') {
        DatabaseConnectionPolicy::applySessionSettings($db);
    } else throw new RuntimeException('Unknown benchmark mode');
    return LoggingPDO::$queryCount;
}
function settings(LoggingPDO $db): array {
    return $db->query("SELECT current_setting('search_path') AS path,
        current_setting('statement_timeout') AS statement_timeout,
        current_setting('lock_timeout') AS lock_timeout,
        current_setting('idle_in_transaction_session_timeout') AS idle_timeout,
        current_setting('application_name') AS app")->fetch();
}
function percentile(array $values,float $fraction): float {
    sort($values,SORT_NUMERIC);
    return round((float)$values[max(0,(int)ceil(count($values)*$fraction)-1)],3);
}
if (($argv[1]??'')==='worker') {
    try {
        $mode=$argv[2];$barrier=$argv[3];$deadline=microtime(true)+30;
        while (!file_exists($barrier)) {
            if (microtime(true)>$deadline) throw new RuntimeException('Barrier timed out');
            usleep(10000);clearstatcache(true,$barrier);
        }
        $start=hrtime(true);
        $db=connectIsolated();
        $count=sessionInit($db,$mode);
        $ms=(hrtime(true)-$start)/1e6;
        // Give the monitor a chance to observe overlapping connections.
        usleep(250000);
        echo json_encode(['ok'=>true,'ms'=>$ms,'queries'=>$count,'phpPeakAllocatedBytes'=>memory_get_peak_usage(true)],JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        echo json_encode(['ok'=>false,'error'=>'Isolated worker failed','code'=>(string)$e->getCode()]);
        exit(1);
    }
    exit(0);
}
function concurrency(LoggingPDO $monitor,int $count,string $mode): array {
    $barrier=tempnam(sys_get_temp_dir(),'phase08-');
    unlink($barrier);
    $workers=[];
    try {
        for ($i=0;$i<$count;$i++) {
            $proc=proc_open([PHP_BINARY,__FILE__,'worker',$mode,$barrier],
                [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            requireCheck(is_resource($proc),'worker launch');
            fclose($pipes[0]);$workers[]=[$proc,$pipes[1],$pipes[2]];
        }
        touch($barrier);
        $deadline=microtime(true)+40;$peak=0;
        do {
            // Clear PostgreSQL statistics snapshot between samples.
            $monitor->query('SELECT pg_stat_clear_snapshot()')->closeCursor();
            $peak=max($peak,(int)$monitor->query("SELECT count(*) FROM pg_stat_activity WHERE application_name='hrms-api' AND pid<>pg_backend_pid()")->fetchColumn());
            $active=false;
            foreach ($workers as [$proc]) if (proc_get_status($proc)['running']) $active=true;
            if ($active) {
                requireCheck(microtime(true)<$deadline,'worker deadline');
                usleep(25000);
            }
        } while ($active);
        $samples=[];$memory=[];$errors=0;$queries=[];
        foreach ($workers as [$proc,$out,$err]) {
            $row=json_decode(stream_get_contents($out),true);
            fclose($out);fclose($err);proc_close($proc);
            if (!is_array($row)||empty($row['ok'])) {$errors++;continue;}
            $samples[]=$row['ms'];$queries[]=$row['queries'];$memory[]=$row['phpPeakAllocatedBytes'];
        }
        $workers=[];
        requireCheck($errors===0&&count($samples)===$count,'all isolated workers succeeded');
        requireCheck(count(array_unique($queries))===1&&$queries[0]===($mode==='before'?7:2),'session initialization query count');
        return ['concurrency'=>$count,'mode'=>$mode,'samples'=>count($samples),'errors'=>$errors,'p50Ms'=>percentile($samples,0.5),'p95Ms'=>percentile($samples,0.95),'queriesPerConnection'=>$queries[0],'peakObservedConnections'=>$peak,'maxWorkerPhpAllocatedBytes'=>max($memory)];
    } finally {
        foreach ($workers as [$proc,$out,$err]) {proc_terminate($proc);fclose($out);fclose($err);proc_close($proc);}
        @unlink($barrier);
    }
}
function querySample(LoggingPDO $db,string $sql,array $args=[]): array {
    $times=[];$rows=[];
    for ($n=0;$n<8;$n++) {
        $start=hrtime(true);
        $stmt=$db->prepare($sql);$stmt->execute($args);$rows=$stmt->fetchAll();$stmt->closeCursor();
        if ($n>0) $times[]=(hrtime(true)-$start)/1e6;
    }
    return ['rows'=>$rows,'medianMs'=>percentile($times,0.5),'serializedBytes'=>strlen(json_encode($rows,JSON_THROW_ON_ERROR))];
}
function compareProjection(LoggingPDO $db,string $name,string $before,string $after,array $args=[]): array {
    $b=querySample($db,$before,$args);$a=querySample($db,$after,$args);
    requireCheck(count($b['rows'])===count($a['rows'])&&count($a['rows'])>0,$name.' row count unchanged');
    foreach ($a['rows'] as $i=>$row) foreach ($row as $key=>$value)
        requireCheck(array_key_exists($key,$b['rows'][$i])&&$b['rows'][$i][$key]===$value,$name.' projected values unchanged');
    requireCheck($a['serializedBytes']<$b['serializedBytes'],$name.' payload shrank');
    return ['name'=>$name,'rows'=>count($a['rows']),'beforeColumns'=>count($b['rows'][0]),'afterColumns'=>count($a['rows'][0]),'beforeSerializedBytes'=>$b['serializedBytes'],'afterSerializedBytes'=>$a['serializedBytes'],'beforeMedianMs'=>$b['medianMs'],'afterMedianMs'=>$a['medianMs']];
}
$db=connectIsolated();
requireCheck($db->query('SELECT current_database()')->fetchColumn()==='hrms_phase07','isolated schema name');
requireCheck(sessionInit($db,'before')===7,'baseline setup query count');
$beforeSettings=settings($db);
requireCheck(sessionInit($db,'after')===2,'optimized setup query count');
requireCheck(settings($db)===$beforeSettings&&$beforeSettings===['path'=>'pg_catalog, public, pg_temp','statement_timeout'=>'20s','lock_timeout'=>'5s','idle_timeout'=>'30s','app'=>'hrms-api'],'all session safeguards unchanged');
$db->beginTransaction();
try {
    // Pure CI fixtures in the restored schema. Deliberately wide timeline and
    // personal text fields model the cost of unnecessary employee projections.
    $db->exec("INSERT INTO public.users(id,email,password,\"firstName\")
        SELECT md5('phase08-user-'||g)::uuid,'phase08-'||g||'@example.invalid','not-a-login-credential','CI fixture' FROM generate_series(1,1000) AS g");
    $db->exec("INSERT INTO public.employee(id,\"userId\",\"employeeId\",\"firstName\",\"lastName\",salary,\"joinDate\",address,timeline)
        SELECT md5('phase08-employee-'||g)::uuid,md5('phase08-user-'||g)::uuid,'P08-'||g,'CI','Fixture',25000,date '2025-01-01',repeat('a',256),jsonb_build_array(jsonb_build_object('note',repeat('x',4096))) FROM generate_series(1,1000) AS g");
    $db->exec('ANALYZE public.employee');
    $payroll=file_get_contents(__DIR__.'/../public/admin_payroll_routes.php');
    requireCheck(preg_match('/SELECT ([^\r\n]+), b\.name as branch_name FROM employee e LEFT JOIN branches b ON e\.branch = b\.id WHERE e\."userId" = \?/',$payroll,$m)===1,'actual payroll projection extracted');
    $payrollProjection=$m[1];
    $payrollFrom=' FROM employee e LEFT JOIN branches b ON e.branch=b.id ORDER BY e."userId"';
    $results=[compareProjection($db,'payroll employee projection (batch equivalent)','SELECT e.*, b.name as branch_name'.$payrollFrom,'SELECT '.$payrollProjection.', b.name as branch_name'.$payrollFrom)];
    $join=' FROM employee e LEFT JOIN employee m ON e."managerId"=m.id LEFT JOIN branches b ON b.id=e.branch';
    $labels=', b.name as "branchName", m."firstName" as "managerFirstName", m."lastName" as "managerLastName", m.email as "managerEmail"';
    foreach (['admin','employee'] as $role) {
        $source=file_get_contents(__DIR__.'/../public/'.$role.'_chatbot_routes.php');
        requireCheck(preg_match('/SELECT (e\.[^\n]+),\s+b\.name as "branchName"/',$source,$m)===1,'actual '.$role.' chatbot projection extracted');
        $projection=$m[1];
        // Normalize the legacy text-cast join to the UUID schema for the
        // full-column comparator. The historical join itself is not benchmarked.
        $tail=$role==='admin'?$join.' ORDER BY e.id':$join.' WHERE e."userId"=? ORDER BY e.id';
        $args=$role==='admin'?[]:[$db->query("SELECT md5('phase08-user-500')::uuid")->fetchColumn()];
        $results[]=compareProjection($db,$role.' chatbot projection (UUID-equivalent join)','SELECT e.*'.$labels.$tail,'SELECT '.$projection.$labels.$tail,$args);
    }
    echo json_encode(['phase08ProjectionResults'=>$results,'note'=>'Serialized PHP row bytes, not wire size or full HTTP payload; chatbot full-column comparator uses UUID-compatible joins.'],JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    if ($db->inTransaction()) $db->rollBack();
}
$load=[];
foreach ([1,5,10,25,50] as $n) {
    $load[]=concurrency($db,$n,'before');
    $load[]=concurrency($db,$n,'after');
}
echo json_encode(['phase08ConnectionResults'=>$load,'settingsVerified'=>true,'note'=>'Local direct PostgreSQL connection and session setup only; no managed pooler, TLS latency, HTTP load, server RSS or production capacity claim.'],JSON_THROW_ON_ERROR).PHP_EOL;
