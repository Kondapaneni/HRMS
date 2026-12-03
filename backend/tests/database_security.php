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
echo "Database connection security suite passed\n";
