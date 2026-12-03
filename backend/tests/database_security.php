<?php
require __DIR__.'/../vendor/autoload.php';
use App\Config\DatabaseConnectionPolicy as Policy;
use App\Config\DatabaseUnavailableException;

function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
function rejected(callable $call): bool {
    try {$call();return false;}catch(DatabaseUnavailableException $e){return true;}
}
$host='aws-0-example.pooler.supabase.com';
check(Policy::isSupabase($host),'recognize Supavisor host');
check(Policy::isSupabase('db.example.supabase.co'),'recognize direct Supabase host');
check(!Policy::isSupabase('supabase.co.example.invalid'),'reject deceptive hostname');
$dsn=Policy::dsn($host,'6543','postgres');
check(str_contains($dsn,'port=5432;'),'session mode enforced for pooled role state');
check(str_contains($dsn,'sslmode=require'),'TLS required by default');
check(rejected(fn()=>Policy::dsn($host,'5432','postgres','prefer')),'plaintext fallback rejected');
check(rejected(fn()=>Policy::dsn($host,'5432','postgres','disable')),'plaintext transport rejected');
check(rejected(fn()=>Policy::dsn($host.';sslmode=disable','5432','postgres')),'DSN host injection rejected');
check(rejected(fn()=>Policy::dsn($host,'5432;sslmode=disable','postgres')),'DSN port injection rejected');
check(rejected(fn()=>Policy::dsn($host,'5432','postgres;sslmode=disable')),'DSN database injection rejected');
check(rejected(fn()=>Policy::dsn($host,'5432','postgres','verify-full')),'verified TLS requires CA');
check(rejected(fn()=>Policy::dsn($host,'5432','postgres','verify-full','/nonexistent/ca.pem')),'missing CA rejected');
$dsn=Policy::dsn($host,'5432','postgres','verify-full',__FILE__);
check(str_contains($dsn,'sslmode=verify-full;sslrootcert='),'verified TLS mode configurable');
check(Policy::tlsSettings($host,'require','')===['verify-full',Policy::SUPABASE_CA],'Supabase TLS requires verified hostname and certificate');
check(Policy::tlsSettings($host,'disable','/tmp/untrusted.pem')===['verify-full',Policy::SUPABASE_CA],'legacy weak mode and untrusted CA override ignored');
check(Policy::tlsSettings('localhost','verify-full','/tmp/local.pem')===['verify-full','/tmp/local.pem'],'local connection settings preserved');
$ca=Policy::SUPABASE_CA;
check(is_readable($ca),'bundled Supabase CA is readable');
check(str_contains(Policy::dsn($host,'5432','postgres','verify-full',$ca),'sslmode=verify-full;sslrootcert='.$ca),'verified production DSN configured');
$dbSource=file_get_contents(__DIR__.'/../src/Config/Database.php');
check(str_contains($dbSource,'PDO::ATTR_EMULATE_PREPARES, false'),'native prepared statements configured');
check(!str_contains($dbSource,"SET ROLE app_runtime"),'privileged login fallback removed');
$preflight=file_get_contents(__DIR__.'/../bin/database-preflight.php');
check(str_contains($preflight,"['login_role']"),'startup preflight checks actual login role');
echo "Database connection security suite passed\n";
