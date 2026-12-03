<?php
// Isolated runtime regression tests. No production DB or network access.
namespace App\Config {
    class Database {
        public static $connection;
        public function getConnection() {
            if (self::$connection === null) throw new \RuntimeException('Test database unavailable');
            return self::$connection;
        }
    }
}
namespace {
    require __DIR__.'/../vendor/autoload.php';
    use App\Config\Database;
    use App\Middleware\AuthMiddleware;
    use App\Utils\SessionSecurity;
    use App\Utils\TotpHelper;
    use Firebase\JWT\JWT;
    use Firebase\JWT\Key;
    use Slim\Psr7\Factory\ServerRequestFactory;
    use Slim\Psr7\Response;
    use Psr\Http\Message\ServerRequestInterface;
    use Psr\Http\Message\ResponseInterface;
    use Psr\Http\Server\RequestHandlerInterface;
    final class TestPDO extends PDO {
        public array $identity;
        public bool $revoked=false;
        public bool $consumed=false;
        public bool $feature=false;
        public ?int $step=null;
        public function __construct() {
            $this->identity=['email'=>'test@example.invalid','role'=>'employee','isActive'=>true,'forcePasswordChange'=>false,'mfa_configured'=>false,'maintenance_mode'=>'false','auth_version'=>'1'];
        }
        public function prepare(string $query, array $options=[]): PDOStatement|false { return new TestStatement($this,$query); }
    }
    final class TestStatement extends PDOStatement {
        private mixed $value=false;
        private int $affected=0;
        public function __construct(private TestPDO $db,private string $sql) {}
        public function execute(?array $params=null): bool {
            $params=$params??[];
            $this->value=false; $this->affected=0;
            if (str_contains($this->sql,'INSERT INTO auth_sessions')) {
                $this->affected=1;
            } elseif (str_contains($this->sql,'FROM auth_sessions s JOIN users')) {
                $u=$this->db->identity;
                $this->value=(!$this->db->revoked && !$this->db->consumed && $u['isActive'] && $params[3]===$u['auth_version'] && $params[4]===$u['role'] && $params[5]===$u['email'])?1:false;
            } elseif (str_contains($this->sql,'UPDATE auth_sessions s SET revoked_at')) {
                if (!$this->db->consumed) {$this->db->consumed=true;$this->affected=1;}
            } elseif (str_contains($this->sql,'UPDATE mfa_secrets SET last_used_step')) {
                if ($this->db->step===null || $this->db->step<$params[0]) {$this->db->step=$params[0];$this->affected=1;}
            } elseif (str_contains($this->sql,'FROM user_feature_access')) {
                $this->value=['canPayroll'=>$this->db->feature];
            } elseif (str_contains($this->sql,'FROM users WHERE id')) {
                $this->value=$this->db->identity;
            } elseif (str_contains($this->sql,'set_config(')) {
                $this->value=true;
            } else { throw new \RuntimeException('Unexpected query in test: '.$this->sql); }
            return true;
        }
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return $this->value;}
        public function fetchColumn(int $column=0): mixed {return $this->value;}
        public function rowCount(): int {return $this->affected;}
    }
    $_ENV['JWT_SECRET']=str_repeat('test-only-key-',6);
    $uid='11111111-1111-4111-8111-111111111111';
    $db=new TestPDO();
    Database::$connection=$db;
    $claims=['iss'=>'acme_hrms','id'=>$uid,'role'=>'employee','email'=>'test@example.invalid','iat'=>time(),'exp'=>time()+300,'type'=>'access','transport'=>'cookie','jti'=>str_repeat('a',64),'ver'=>'1','mfa'=>false];
    function token(array $claims): string {return JWT::encode($claims,$_ENV['JWT_SECRET'],'HS256');}
    function check(bool $pass,string $name): void {if (!$pass) throw new \RuntimeException('FAIL: '.$name); echo 'PASS: '.$name.PHP_EOL;}
    function callGuard(AuthMiddleware $guard, ?string $token, string $path='/api/me'): array {
        $req=(new ServerRequestFactory())->createServerRequest('GET','https://test.invalid'.$path);
        if ($token!==null) $req=$req->withCookieParams([\App\Utils\BrowserSession::COOKIE=>$token]);
        $handler=new class implements RequestHandlerInterface {
            public int $calls=0;
            public function handle(ServerRequestInterface $request): ResponseInterface {$this->calls++;return new Response(200);}
        };
        $r=$guard($req,$handler);
        return [$r->getStatusCode(),$handler->calls];
    }
    check(callGuard(new AuthMiddleware(),null)===[401,0],'missing token denied');
    check(callGuard(new AuthMiddleware(),'invalid')===[401,0],'bad signature/token denied');
    check(callGuard(new AuthMiddleware(),token(array_replace($claims,['type'=>'mfa_pending'])))===[401,0],'pending MFA token denied');
    check(callGuard(new AuthMiddleware(),token($claims))===[200,1],'valid access session accepted');
    check(callGuard(new AuthMiddleware(['admin']),token($claims))===[403,0],'employee cannot enter admin endpoint');
    check(callGuard(new AuthMiddleware([],'payroll'),token($claims))===[403,0],'feature-only endpoint requires permission');
    $db->feature=true;
    check(callGuard(new AuthMiddleware([],'payroll'),token($claims))===[200,1],'feature-only permission accepted');
    $db->feature=false;
    check(callGuard(new AuthMiddleware(),token(array_replace($claims,['role'=>'admin'])))===[401,0],'stale administrator role denied');
    $db->revoked=true;
    check(callGuard(new AuthMiddleware(),token($claims))===[401,0],'revoked token denied');
    $db->revoked=false;
    $db->identity['auth_version']='2';
    check(callGuard(new AuthMiddleware(),token($claims))===[401,0],'older credential version denied');
    $db->identity['auth_version']='1';
    $db->identity['isActive']=false;
    check(callGuard(new AuthMiddleware(),token($claims))===[401,0],'inactive user denied');
    $db->identity['isActive']=true;
    $db->identity['mfa_configured']=true;
    check(callGuard(new AuthMiddleware(),token($claims))===[401,0],'MFA required but not completed');
    check(callGuard(new AuthMiddleware(),token(array_replace($claims,['mfa'=>true])))===[200,1],'MFA completed session accepted');
    $db->identity['mfa_configured']=false;
    $db->identity['maintenance_mode']='true';
    check(callGuard(new AuthMiddleware(['employee']),token($claims),'/api/employee/profile')===[503,0],'maintenance blocks employee API');
    check(callGuard(new AuthMiddleware(),token($claims),'/api/me')===[200,1],'maintenance allows identity');
    check(callGuard(new AuthMiddleware(),token($claims),'/api/logout')===[200,1],'maintenance allows logout');
    $db->identity['role']='candidate';
    check(callGuard(new AuthMiddleware(['candidate']),token(array_replace($claims,['role'=>'candidate'])),'/api/candidate/profile')===[503,0],'maintenance blocks candidate API');
    $db->identity['role']='admin';
    check(callGuard(new AuthMiddleware(['admin']),token(array_replace($claims,['role'=>'admin'])),'/api/admin/settings')===[200,1],'maintenance permits authenticated administrator');
    $db->identity['role']='employee';
    $db->identity['maintenance_mode']='false';
    check(callGuard(new AuthMiddleware([],'unknownFeature'),token($claims),'/api/test')===[403,0],'unknown feature rejected');
    $db->identity['forcePasswordChange']=true;
    check(callGuard(new AuthMiddleware(),token($claims),'/api/admin/reports')===[403,0],'mandatory password update enforced');
    check(callGuard(new AuthMiddleware(),token($claims),'/api/change-password')===[200,1],'password change remains available');
    $db->identity['forcePasswordChange']=false;
    Database::$connection=null;
    check(callGuard(new AuthMiddleware(),token($claims))===[503,0],'identity DB outage fails closed');
    Database::$connection=$db;
    check(callGuard(new AuthMiddleware(),token(array_replace($claims,['exp'=>time()-1])))===[401,0],'expired JWT denied');
    $new=SessionSecurity::issue($db,['id'=>$uid,'email'=>$claims['email'],'role'=>'employee','auth_version'=>'1'],'never');
    $decoded=JWT::decode($new,new Key($_ENV['JWT_SECRET'],'HS256'));
    check($decoded->exp-$decoded->iat===86400 && $decoded->type==='access','session max lifetime capped');
    $pending=(object)array_replace($claims,['type'=>'mfa_pending']);
    check(SessionSecurity::valid($db,$pending,'mfa_pending',true),'challenge accepted once');
    check(!SessionSecurity::valid($db,$pending,'mfa_pending',true),'challenge replay rejected');
    $secret='JBSWY3DPEHPK3PXP';
    $code=TotpHelper::generateCode($secret);
    check(SessionSecurity::consumeTotp($db,$uid,$secret,$code),'TOTP accepted once');
    check(!SessionSecurity::consumeTotp($db,$uid,$secret,$code),'TOTP replay rejected');
    echo "Authentication regression suite passed\n";
}
