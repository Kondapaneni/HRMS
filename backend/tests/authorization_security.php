<?php
// Route-level regression tests: real Slim router and real signed JWT checks,
// deterministic in-memory PDO test doubles, no network, no production writes.
namespace App\Config {
    class Database {
        public static $connection;
        public function getConnection() { return self::$connection; }
    }
}
namespace {
    require __DIR__.'/../vendor/autoload.php';
    use App\Config\Database;
    use App\Utils\AccessPolicy;
    use App\Utils\HierarchyHelper;
    use Firebase\JWT\JWT;
    use Slim\Factory\AppFactory;
    use Slim\Psr7\Factory\ServerRequestFactory;

    final class PolicyPDO extends PDO {
        public string $role='employee';
        public string $uid='11111111-1111-4111-8111-111111111111';
        public string $owner='22222222-2222-4222-8222-222222222222';
        public string $other='33333333-3333-4333-8333-333333333333';
        public string $same='44444444-4444-4444-8444-444444444444';
        public string $branch='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        public string $otherBranch='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        public array $features=[];
        public array $writes=[];
        public bool $tx=false;
        public ?string $lockedLoan=null;
        public function __construct() {}
        public function prepare(string $query,array $options=[]): PDOStatement|false { return new PolicyStmt($this,$query); }
        public function beginTransaction(): bool { $this->tx=true;return true; }
        public function rollBack(): bool { $this->tx=false;$this->lockedLoan=null;return true; }
        public function commit(): bool { $this->tx=false;$this->lockedLoan=null;return true; }
        public function inTransaction(): bool { return $this->tx; }
    }
    final class PolicyStmt extends PDOStatement {
        private mixed $result=false;
        private int $affected=0;
        public function __construct(private PolicyPDO $db,private string $sql) {}
        public function execute(?array $params=null): bool {
            $p=array_values($params??[]);$q=$this->sql;$d=$this->db;
            $this->result=false;$this->affected=0;
            if (str_contains($q,'FROM auth_sessions s JOIN users')) {
                $this->result=($p[1]===$d->uid && $p[4]===$d->role)?1:false;
            } elseif (str_contains($q,'FROM users WHERE id = ?') && str_contains($q,'mfa_configured')) {
                $this->result=['email'=>'test@example.invalid','role'=>$d->role,'isActive'=>true,'forcePasswordChange'=>false,'mfa_configured'=>false,'maintenance_mode'=>'false'];
            } elseif (preg_match('/SELECT "([^"]+)" FROM (?:public\.)?user_feature_access/',$q,$m)) {
                $value=$d->features[$m[1]]??false;
                $this->result=str_contains($q,'FROM public.')?$value:[$m[1]=>$value];
            } elseif (str_contains($q,'set_config(')) {
                $this->result=true;
            } elseif (str_contains($q,'e.branch::text FROM public.employee')) {
                $this->result=in_array($p[0],[$d->uid,$d->same],true)?$d->branch:(in_array($p[0],[$d->owner,$d->other],true)?$d->otherBranch:false);
            } elseif (str_contains($q,'FROM employee e') && str_contains($q,'branch_name') && str_contains($q,'WHERE e."userId"')) {
                $this->result=['id'=>$d->uid,'userId'=>$d->uid,'branch'=>$d->branch,'firstName'=>'Test','lastName'=>'User','position'=>'Officer'];
            } elseif (str_contains($q,'SELECT department FROM employee')) {
                $this->result='Operations';
            } elseif (str_contains($q,'SELECT id, "userId", "employeeId", department FROM employee')) {
                $this->result=['id'=>$d->uid,'userId'=>$d->uid,'employeeId'=>'TEST'];
            } elseif (str_contains($q,'WITH RECURSIVE downstream_hierarchy')) {
                $this->result=[];
            } elseif (str_contains($q,'SELECT id FROM public.loan_applications WHERE (id::text=? OR application_id=?)') && str_contains($q,'FOR UPDATE')) {
                if (!$d->tx || !str_contains($q,'created_by=? OR ?=') || count($p)!==4 || $p[0]!==$p[1] || $p[2]!==$d->uid || $p[3]!==$d->role) throw new \RuntimeException('Unscoped loan deletion lock');
                if (in_array($p[0],[$d->other,'LA111111'],true) && ($p[2]===$d->owner || $p[3]==='admin')) {
                    $this->result=$d->other;$d->lockedLoan=$d->other;
                }
            } elseif (str_contains($q,'FROM public.loan_applications') && (str_contains($q,'FOR UPDATE')||str_contains($q,'created_by=? OR ? ='))) {
                // The query must itself bind the record-owner or branch predicate.
                if (str_contains($q,'created_by=? OR ? =') || str_contains($q,'created_by=? OR ?=')) {
                    if (count($p)!==4) throw new \RuntimeException('Owner predicate not bound');
                    if ($p[2]===$d->owner || $p[3]==='admin') $this->result=['id'=>$d->other,'form_data'=>'{}','application_id'=>'LA111111','lead_id'=>null];
                } elseif (str_contains($q,'AND branch = ?')) {
                    if (count($p)!==3) throw new \RuntimeException('Branch predicate not bound');
                    if ($p[2]===$d->otherBranch) $this->result=['id'=>$d->other,'form_data'=>'{}'];
                } else { throw new \RuntimeException('Unscoped loan read'); }
            } elseif (str_contains($q,'FROM public.loan_applications WHERE id::text=?')) {
                $key=$d->other.'/'.str_repeat('a',48).'.webp';
                $this->result=['id'=>$d->other,'created_by'=>$d->owner,'branch'=>$d->otherBranch,'status'=>'Under Review','form_data'=>json_encode(['timeline'=>[['stage'=>'Branch Operations']]]),'signatures'=>json_encode(['Origination'=>$key])];
            } elseif (str_contains($q,'DELETE FROM public.loan_documents WHERE application_uuid=?')) {
                if (!$d->tx || $d->lockedLoan===null || $p!==[$d->lockedLoan]) throw new \RuntimeException('Unscoped document delete');
                $d->writes[]='locked-document-delete';$this->affected=1;
            } elseif (str_contains($q,'DELETE FROM public.loan_applications')) {
                if (!$d->tx || $d->lockedLoan===null || !str_contains($q,'created_by=?') || $p!==[$d->lockedLoan,$d->uid,$d->role] || ($d->uid!==$d->owner && $d->role!=='admin') || end($d->writes)!=='locked-document-delete') throw new \RuntimeException('Unscoped or misordered loan delete');
                $d->writes[]='scoped-parent-delete';$this->affected=1;
            } elseif (str_contains($q,'FROM public.origination_activities') && str_contains($q,'FOR UPDATE')) {
                $this->result=['id'=>$d->other,'created_by'=>$d->owner,'assigned_to'=>$d->other];
            } elseif (str_contains($q,'FROM assessments WHERE id = ?')) {
                $this->result=['id'=>$d->other,'assigned_employee_ids'=>json_encode([$d->owner])];
            } elseif (str_contains($q,'SELECT storage_key FROM public.candidate_resumes')) {
                if (count($p)!==2||$p[1]!==$d->uid||!str_contains($q,'candidate_id::text=?')||!str_contains($q,'active')) throw new \RuntimeException('Unscoped resume download');
                $this->result=false;
            } elseif (str_contains($q,'SELECT r.storage_key,r.candidate_id FROM public.applications')) {
                if ($d->role!=='admin'&&(count($p)!==2||$p[1]!==$d->uid||!str_contains($q,'a.candidate_id::text=?'))) throw new \RuntimeException('Unscoped application resume');
                $this->result=false;
            } elseif (str_contains($q,'SELECT candidate_id,offer_letter_key FROM public.applications')) {
                if ($d->role!=='admin' && (!str_contains($q,'candidate_id::text=?') || count($p)!==2 || $p[1]!==$d->uid || !str_contains($q,'status IN'))) throw new \RuntimeException('Unscoped candidate offer access');
                $this->result=false;
            } elseif (str_contains($q,'SELECT tv.video_url,tv.created_by FROM public.training_videos')) {
                if ($d->role!=='admin' && (count($p)!==2||$p[1]!==$d->uid||!str_contains($q,'assigned_employee_ids @>'))) throw new \RuntimeException('Unscoped training video access');
                $this->result=false;
            } elseif (str_contains($q,'SELECT description_pdf_url FROM public.jobs')) {
                if ($d->role!=='admin' && !str_contains($q,"status='Published'")) throw new \RuntimeException('Unpublished job file exposed');
                $this->result=false; // Simulate a missing or unpublished job.
            } elseif (preg_match('/^\s*(?:INSERT|UPDATE|DELETE)\b/i',$q)) {
                $d->writes[]=$q;$this->affected=1;
            } else { throw new \RuntimeException('Unexpected SQL in route test: '.$q); }
            return true;
        }
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return $this->result;}
        public function fetchColumn(int $column=0): mixed {return $this->result;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return is_array($this->result)?$this->result:[];}
        public function rowCount(): int {return $this->affected;}
    }
    function check(bool $pass,string $name): void {
        if (!$pass) throw new \RuntimeException('FAIL: '.$name);
        echo 'PASS: '.$name.PHP_EOL;
    }
    $_ENV['JWT_SECRET']=str_repeat('test-only-policy-key-',5);
    $db=new PolicyPDO(); Database::$connection=$db;
    $app=AppFactory::create();
    foreach (['admin_reports_routes','admin_performance_routes','admin_employees_routes','origination_loans_application_routes','branch_operations_application_routes','origination_activities_routes','employee_assessments_routes','admin_chatbot_routes','employee_training_routes','admin_recruitment_routes','candidate_recruitment_routes'] as $file) {
        require __DIR__.'/../public/'.$file.'.php';
    }
    function callApi($app,PolicyPDO $db,string $method,string $path,array $body=[],bool $authenticated=true): int {
        $req=(new ServerRequestFactory())->createServerRequest($method,'https://test.invalid'.$path);
        if ($authenticated) {
            $jwt=JWT::encode(['iss'=>'acme_hrms','id'=>$db->uid,'email'=>'test@example.invalid','role'=>$db->role,'iat'=>time(),'exp'=>time()+300,'type'=>'access','transport'=>'cookie','jti'=>str_repeat('a',64),'ver'=>'1','mfa'=>false],$_ENV['JWT_SECRET'],'HS256');
            $req=$req->withCookieParams([\App\Utils\BrowserSession::COOKIE=>$jwt])->withHeader('X-KaryaHR-Request','1');
        }
        if ($body) $req=$req->withParsedBody($body);
        $parts=parse_url($path);
        if (isset($parts['query'])) {parse_str($parts['query'],$query);$req=$req->withQueryParams($query);}
        return $app->handle($req)->getStatusCode();
    }
    check(callApi($app,$db,'GET','/api/admin/reports/employees',[],false)===401,'reports require authentication');
    foreach (['employees','attendance','payroll'] as $report) check(callApi($app,$db,'GET','/api/admin/reports/'.$report)===403,'employee denied '.$report.' report');
    $db->features=['canPayroll'=>true];
    check(callApi($app,$db,'GET','/api/admin/reports/payroll')===403,'payroll delegate cannot export global admin report');
    $db->features=[];
    check(callApi($app,$db,'GET','/api/admin/performance?id='.$db->other)===403,'ordinary employee denied admin performance');
    $db->features=['canAttendance'=>true];
    check(callApi($app,$db,'GET','/api/admin/performance?id='.$db->other)===404,'attendance delegate denied unrelated employee');
    $db->features=[];
    check(callApi($app,$db,'POST','/api/admin/chatbot/query')===403,'ordinary employee denied admin AI data');
    foreach ([['GET','/api/loans/applications'],['POST','/api/loans/applications'],['POST','/api/loans/applications/'.$db->other.'/documents'],['DELETE','/api/loans/applications/'.$db->other.'/documents/file'],['PATCH','/api/loans/applications/'.$db->other.'/status'],['DELETE','/api/loans/applications/'.$db->other]] as [$verb,$url])
        check(callApi($app,$db,$verb,$url)===403,'loan permission required: '.$verb.' '.$url);
    check(callApi($app,$db,'GET','/api/branch-operations/applications')===403,'branch permission required');
    $db->features=['canLoanOrigination'=>true];
    $id=$db->other;
    check(callApi($app,$db,'POST','/api/loans/applications/'.$id.'/documents',['documents'=>['test'=>'https://example.invalid/test']])===404,'loan delegate cannot attach to foreign application');
    check(callApi($app,$db,'DELETE','/api/loans/applications/'.$id.'/documents/test')===404,'loan delegate cannot delete foreign document');
    check(callApi($app,$db,'PATCH','/api/loans/applications/'.$id.'/status',['status'=>'Created'])===404,'loan delegate cannot change foreign application status');
    check(callApi($app,$db,'DELETE','/api/loans/applications/'.$id)===404,'loan delegate cannot delete foreign application');
    check(callApi($app,$db,'GET','/api/origination/activities?scope=branch')===403,'loan delegate cannot read branch-wide activities');
    check(callApi($app,$db,'PATCH','/api/origination/activities/'.$id.'/reassign',['assignedTo'=>$db->uid])===404,'loan delegate cannot reassign foreign activity');
    check(!AccessPolicy::canAssign($db,(object)['id'=>$db->uid,'role'=>'employee'],$db->same),'personal origination cannot assign colleagues');
    $db->features=['canBranchOperations'=>true];
    check(callApi($app,$db,'PUT','/api/branch-operations/applications/'.$id,['form_data'=>['applicant_name'=>'Test']])===404,'branch delegate cannot edit another branch');
    check(AccessPolicy::canAssign($db,(object)['id'=>$db->uid,'role'=>'employee'],$db->same),'branch delegate can assign active same-branch employee');
    check(!AccessPolicy::canAssign($db,(object)['id'=>$db->uid,'role'=>'employee'],$db->other),'branch delegate cannot assign other branch');
    check(!AccessPolicy::canManageActivity($db,(object)['id'=>$db->uid,'role'=>'employee'],['created_by'=>$db->owner,'assigned_to'=>$db->other]),'branch delegate denied foreign branch activity');
    check(AccessPolicy::canManageActivity($db,(object)['id'=>$db->uid,'role'=>'employee'],['created_by'=>$db->same]),'branch delegate allowed same-branch activity');
    $db->features=['canAssets'=>true];
    $actor=(object)['id'=>$db->uid,'role'=>'employee'];
    check(!AccessPolicy::hasAnyFeature($db,$actor,['employees','payroll']),'assets permission does not disclose salary');
    $db->features=['canPayroll'=>true];
    check(AccessPolicy::hasAnyFeature($db,$actor,['employees','payroll']),'payroll permission allows salary');
    $db->features=[];
    check(callApi($app,$db,'GET','/api/employee/assessments/'.$id)===404,'unassigned assessment details denied');
    $db->role='candidate';
    $db->features=['canLoanOrigination'=>true,'canBranchOperations'=>true];
    check(callApi($app,$db,'GET','/api/loans/applications')===403,'candidate cannot access finance features');
    check(callApi($app,$db,'GET','/api/employee/training/videos')===403,'candidate cannot access employee training');
    check(callApi($app,$db,'GET','/api/employee/training/videos/'.$id.'/file')===403,'candidate cannot download employee video');
    check(callApi($app,$db,'GET','/api/employee/training/videos/'.$id.'/file',[],false)===401,'video requires login');
    check(callApi($app,$db,'GET','/api/admin/jobs/'.$id.'/description',[],false)===401,'job document requires authentication');
    check(callApi($app,$db,'GET','/api/admin/jobs/'.$id.'/description')===403,'candidate cannot use admin job document route');
    check(callApi($app,$db,'GET','/api/candidate/jobs/'.$id.'/description')===404,'candidate cannot download missing or unpublished job document');
    check(callApi($app,$db,'GET','/api/admin/applications/'.$id.'/offer-letter',[],false)===401,'offer requires login');
    check(callApi($app,$db,'GET','/api/admin/applications/'.$id.'/offer-letter')===403,'candidate denied admin offer route');
    check(callApi($app,$db,'POST','/api/admin/applications/'.$id.'/offer-letter')===403,'candidate cannot issue offer');
    check(callApi($app,$db,'GET','/api/candidate/applications/'.$id.'/offer-letter')===404,'candidate denied missing or foreign offer');
    check(callApi($app,$db,'GET','/api/candidate/resumes/'.$id,[],false)===401,'resume requires login');
    check(callApi($app,$db,'GET','/api/candidate/resumes/'.$id)===404,'candidate denied foreign or missing resume');
    check(callApi($app,$db,'GET','/api/admin/applications/'.$id.'/resume')===403,'candidate denied admin resume route');
    check(callApi($app,$db,'GET','/api/candidate/applications/'.$id.'/resume')===404,'candidate denied foreign application resume');
    check(callApi($app,$db,'POST','/api/candidate/applications',['job_id'=>$id,'resume_url'=>'https://example.invalid/resume.pdf'])===400,'untrusted resume URL rejected');
    $loanFile='/api/media/loan-applications/'.$id.'/documents/applicant_photo/'.str_repeat('a',48);
    $signatureFile='/api/media/loan-applications/'.$id.'/signature/'.str_repeat('a',48);
    check(callApi($app,$db,'GET',$loanFile,[],false)===401,'loan file requires authentication');
    check(callApi($app,$db,'GET',$signatureFile)===403,'candidate denied loan signature');
    $db->role='employee';$db->features=[];
    check(callApi($app,$db,'GET',$loanFile)===403,'ordinary employee denied loan photo');
    $db->features=['canLoanOrigination'=>true];
    check(callApi($app,$db,'GET',$loanFile)===404,'loan delegate denied foreign photo');
    check(callApi($app,$db,'POST','/api/loans/applications/'.$id.'/transfer')===404,'loan delegate denied foreign transfer');
    $db->features=['canBranchOperations'=>true];
    check(callApi($app,$db,'GET',$signatureFile)===404,'branch delegate denied foreign signature');
    $signed=['id'=>$id,'created_by'=>$db->owner,'branch'=>$db->branch,'form_data'=>['timeline'=>[['stage'=>'Branch Operations']]],'signatures'=>['Origination'=>$id.'/'.str_repeat('a',48).'.webp']];
    check(\App\Utils\LoanFiles::canRead($db,(object)['id'=>$db->uid,'role'=>'employee'],$signed),'same branch delegate allowed signed transfer');
    $signed['signatures']=[];
    check(!\App\Utils\LoanFiles::canRead($db,(object)['id'=>$db->uid,'role'=>'employee'],$signed),'same branch cannot read untransferred application');
    check(!$db->tx,'denied routes close transactions');
    // Authorization is checked before either DELETE, so denial performs no writes.
    check($db->writes===[],'denied requests performed no writes');
    $db->role='employee';$db->uid=$db->owner;$db->features=['canLoanOrigination'=>true];
    check(callApi($app,$db,'DELETE','/api/loans/applications/'.$id)===200,'authorized owner can delete loan application');
    check($db->writes===['locked-document-delete','scoped-parent-delete'],'authorized deletion removes only locked child records before scoped parent');
    check(!$db->tx && $db->lockedLoan===null,'authorized deletion closes transaction');
    echo "Authorization regression suite passed\n";
}
