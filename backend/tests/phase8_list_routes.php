<?php
declare(strict_types=1);
// Actual Slim GET routes and AuthMiddleware, with rolled-back test data in disposable PostgreSQL only.
require __DIR__.'/../vendor/autoload.php';
use App\Config\Database;
use App\Config\LoggingPDO;
use App\Config\LoggingPDOStatement;
use App\Utils\SessionSecurity;
use App\Utils\BrowserSession;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
$dsn=getenv('PHASE07_TEST_DSN')?:'';
if(getenv('PHASE07_ISOLATED_DATABASE')!=='1'||!preg_match('/\Apgsql:host=phase07-db-[a-zA-Z0-9-]+;port=5432;dbname=hrms_phase07;sslmode=disable\z/',$dsn))throw new RuntimeException('Disposable database required');
$db=new LoggingPDO($dsn,getenv('PHASE07_TEST_USER'),getenv('PHASE07_TEST_PASSWORD'));
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
$db->setAttribute(PDO::ATTR_STATEMENT_CLASS,[LoggingPDOStatement::class,[]]);
if($db->query('SELECT current_database()')->fetchColumn()!=='hrms_phase07')throw new RuntimeException('Wrong database');
$property=new ReflectionProperty(Database::class,'conn');
$property->setValue(null,$db);
$_ENV['JWT_SECRET']=bin2hex(random_bytes(32));
$app=AppFactory::create();
require __DIR__.'/../public/admin_assessments_routes.php';
require __DIR__.'/../public/admin_payroll_routes.php';
require __DIR__.'/../public/admin_training_routes.php';
require __DIR__.'/../public/admin_recruitment_routes.php';
require __DIR__.'/../public/candidate_recruitment_routes.php';
require __DIR__.'/../public/origination_loans_leads_routes.php';
require __DIR__.'/../public/origination_loans_member_routes.php';
require __DIR__.'/../public/origination_sales_leads_routes.php';
require __DIR__.'/../public/origination_loans_application_routes.php';
require __DIR__.'/../public/branch_operations_application_routes.php';
require __DIR__.'/../public/branch_operations_dashboard_routes.php';
require __DIR__.'/../public/origination_loans_dashboard_routes.php';
require __DIR__.'/../public/origination_sales_dashboard_routes.php';
$factory=new ServerRequestFactory();
$passed=[];
function check(bool $condition,string $name): void {
    global $passed;
    if(!$condition)throw new RuntimeException('FAIL: '.$name);
    $passed[]=$name;
}
function getRoute(string $path,array $params,string $token,int $status=200): array {
    global $app,$factory;
    $request=$factory->createServerRequest('GET','https://ci.example.invalid'.$path)
        ->withQueryParams($params)
        ->withCookieParams($token!==''?[BrowserSession::COOKIE=>$token]:[]);
    $response=$app->handle($request);
    if($response->getStatusCode()!==$status)throw new RuntimeException($path.' expected '.$status.' got '.$response->getStatusCode().' '.(string)$response->getBody());
    return json_decode((string)$response->getBody(),true,512,JSON_THROW_ON_ERROR);
}
function postRoute(string $path,array $body,string $token,int $status=200,string $method='POST'): array {
    global $app,$factory;
    $request=$factory->createServerRequest($method,'https://ci.example.invalid'.$path)
        ->withParsedBody($body)->withHeader('X-KaryaHR-Request','1')
        ->withCookieParams($token!==''?[BrowserSession::COOKIE=>$token]:[]);
    $response=$app->handle($request);
    if($response->getStatusCode()!==$status)throw new RuntimeException($path.' expected '.$status.' got '.$response->getStatusCode().' '.(string)$response->getBody());
    return json_decode((string)$response->getBody(),true,512,JSON_THROW_ON_ERROR);
}
function checkPages(string $path,string $field,string $token,int $total,array $params=[]): array {
    $ids=[];$first=[];
    for($offset=0;$offset<$total;$offset+=25){
        $page=getRoute($path,$params+['limit'=>25,'offset'=>$offset],$token);
        if(!$offset)$first=$page;
        check((int)$page['total']===$total && count($page[$field])===min(25,$total-$offset),$path.' page '.$offset.' count');
        $ids=array_merge($ids,array_column($page[$field],'id'));
    }
    check(count(array_unique($ids))===$total,$path.' all unique records reachable');
    return $first;
}
$db->beginTransaction();
try{
    $db->exec("UPDATE public.global_settings SET maintenance_mode=false");
    $db->exec("INSERT INTO public.users(id,email,password,\"firstName\",\"lastName\",role)
      SELECT md5('p8-list-user-'||g)::uuid,'p8-list-'||g||'@example.invalid','not-a-credential','CI candidate',g::text,CASE WHEN g=0 THEN 'admin' ELSE 'candidate' END
      FROM generate_series(0,2) g");
    $db->exec("INSERT INTO public.department_question_bank(id,department,question_type,question_text,created_by)
      SELECT md5('p8-question-'||g)::uuid,CASE WHEN g%2=0 THEN 'IT' ELSE 'HR' END,CASE WHEN g%2=0 THEN 'mcq_single' ELSE 'mcq_multiple' END,
      'P8 question '||g,md5('p8-list-user-0')::uuid FROM generate_series(1,63) g");
    $db->exec("INSERT INTO public.assessments(id,title,department,status,passing_percentage,selected_questions,created_by)
      SELECT md5('p8-assessment-'||g)::uuid,'P8 assessment '||g,'IT','Active',70,'[]'::jsonb,md5('p8-list-user-0')::uuid FROM generate_series(1,63) g");
    $db->exec("INSERT INTO public.assessment_attempts(id,assessment_id,employee_id,attempt_number,status,score,total_marks,percentage,passed,submit_reason)
      SELECT md5('p8-attempt-'||g)::uuid,md5('p8-assessment-'||g)::uuid,md5('p8-list-user-1')::uuid,1,'completed',CASE WHEN g%2=0 THEN 10 ELSE 0 END,10,CASE WHEN g%2=0 THEN 100 ELSE 0 END,g%2=0,CASE WHEN g%2=0 THEN 'manual' ELSE 'tab_switch_violation' END
      FROM generate_series(1,63) g");
    $db->exec("INSERT INTO public.training_videos(id,title,created_by,video_url,assigned_employee_ids)
      SELECT md5('p8-video-'||g)::uuid,'P8 training '||g,md5('p8-list-user-0')::uuid,md5('p8-list-user-0')::uuid::text||'/'||repeat('a',48)||'.mp4',CASE WHEN g%2=0 THEN jsonb_build_array(md5('p8-list-user-1')::uuid) ELSE '[]'::jsonb END FROM generate_series(1,63) g");
    $db->exec("INSERT INTO public.jobs(id,title,department,type,status,location)
      SELECT md5('p8-job-'||g)::uuid,'P8 job '||g,CASE WHEN g%2=0 THEN 'IT' ELSE 'HR' END,'Full Time','Published','CI City' FROM generate_series(1,63) g");
    $db->exec("INSERT INTO public.candidate_profiles(user_id,phone,experience) VALUES (md5('p8-list-user-1')::uuid,'0000000001','2'),(md5('p8-list-user-2')::uuid,'0000000002','3')");
    $db->exec("INSERT INTO public.candidate_documents(candidate_id,document_type,file_name,status) VALUES (md5('p8-list-user-1')::uuid,'CI fixture','fixture.pdf','pending')");
    $db->exec("INSERT INTO public.applications(id,job_id,candidate_id,status)
      SELECT md5('p8-application-'||g)::uuid,md5('p8-job-'||g)::uuid,md5('p8-list-user-1')::uuid,CASE WHEN g%2=0 THEN 'Shortlisted' ELSE 'Applied' END FROM generate_series(1,63) g");
    $db->exec("INSERT INTO public.applications(id,job_id,candidate_id,status) VALUES (md5('p8-other-app')::uuid,md5('p8-job-63')::uuid,md5('p8-list-user-2')::uuid,'Rejected')");
    $tokens=[];$users=[];
    foreach([0,1,2] as $n){
        $user=$db->query("SELECT id,email,role,auth_version FROM public.users WHERE id=md5('p8-list-user-".$n."')::uuid")->fetch();
        $users[$n]=$user;
        $tokens[$n]=SessionSecurity::issue($db,$user,30,true);
    }
    $admin=$tokens[0];$candidate=$tokens[1];$other=$tokens[2];
    $db->exec("INSERT INTO public.loan_leads(name,phone,address,loan_type,status,created_by,created_at)
      SELECT 'P8 prospect '||g,lpad(g::text,10,'0'),'CI address','Personal Loan',CASE WHEN g%2=0 THEN 'New' ELSE 'Converted' END,md5('p8-list-user-0')::uuid,'2026-01-01' FROM generate_series(1,63) g");
    $l=checkPages('/api/leads/list','leads',$admin,63);
    check($l['stats']['All']===63&&$l['stats']['New']===31&&$l['stats']['Converted']===32,'loan lead totals across pages');
    $l=getRoute('/api/leads/list',['status'=>'Converted','limit'=>25,'offset'=>25],$admin);
    check($l['total']===32&&count($l['leads'])===7&&$l['stats']['All']===63,'loan lead filter across pages');
    $l=getRoute('/api/leads/list',['search'=>'P8 prospect 63','limit'=>25],$admin);
    check($l['total']===1&&$l['leads'][0]['name']==='P8 prospect 63','loan lead search outside first page');
    $l=getRoute('/api/leads/list',[],$admin);
    check(count($l['leads'])===63&&!isset($l['total']),'legacy loan member selection contract');
    getRoute('/api/leads/list',['limit'=>25],$candidate,403);check(true,'candidate cannot access loan leads');
    $m=checkPages('/api/members','members',$admin,32);
    check(count($m['members'][0]['loans'])===1,'member group includes loans');
    $m=getRoute('/api/members',['search'=>'P8 prospect 63','limit'=>25],$admin);
    check($m['total']===1&&$m['members'][0]['name']==='P8 prospect 63','member search outside first page');
    getRoute('/api/members',['limit'=>25],$candidate,403);check(true,'candidate cannot access members');
    $db->exec("INSERT INTO public.sale_leads(name,phone,address,product_type,status,created_by,created_at)
      SELECT 'P8 sale '||g,lpad(g::text,10,'0'),'CI address','Test',CASE WHEN g%2=0 THEN 'New' ELSE 'Converted' END,md5('p8-list-user-0')::uuid,'2026-01-01' FROM generate_series(1,63) g");
    $s=checkPages('/api/sales/leads','leads',$admin,63);
    check($s['stats']['All']===63&&$s['stats']['Converted']===32,'sales global totals');
    $s=getRoute('/api/sales/leads',['status'=>'Converted','limit'=>25,'offset'=>25],$admin);
    check($s['total']===32&&count($s['leads'])===7,'sales filter across pages');
    getRoute('/api/sales/leads',['limit'=>25],$candidate,403);check(true,'candidate cannot access sales leads');
    // Actual specialized routes on the restored isolated schema, including other-branch rows.
    $db->exec("INSERT INTO public.branches(id,name) VALUES(md5('p8-branch-a')::uuid,'Phase08 A'),(md5('p8-branch-b')::uuid,'Phase08 B')");
    $db->exec("INSERT INTO public.employee(id,\"userId\",\"employeeId\",\"firstName\",branch) VALUES(md5('p8-employee')::uuid,md5('p8-list-user-0')::uuid,'EMP-888888','Phase08 Officer',md5('p8-branch-a')::uuid)");
    $db->exec("UPDATE public.loan_leads SET branch=md5('p8-branch-a')::uuid::text WHERE created_by=md5('p8-list-user-0')::uuid");
    $db->exec("UPDATE public.sale_leads SET branch=md5('p8-branch-a')::uuid::text WHERE created_by=md5('p8-list-user-0')::uuid");
    $db->exec("INSERT INTO public.loan_leads(name,phone,address,loan_type,status,branch,created_by) VALUES ('Other branch fixture','9999999999','Other address','Personal Loan','New',md5('p8-branch-b')::uuid::text,md5('p8-list-user-1')::uuid)");
    $db->exec("INSERT INTO public.loan_leads(name,phone,address,loan_type,status,branch,created_by) VALUES ('Second converted loan','0000000063','CI address','Business Loan','Converted',md5('p8-branch-a')::uuid::text,md5('p8-list-user-0')::uuid)");
    $m=getRoute('/api/members',['search'=>'P8 prospect 63','limit'=>25],$admin);
    check($m['total']===1&&count($m['members'][0]['loans'])===2,'member grouping occurs before pagination and retains all loans');
    $l=checkPages('/api/branch-operations/leads','leads',$admin,127);
    check($l['counts']['loans']===64&&$l['counts']['sales']===63,'branch counts exclude other branch');
    $l=getRoute('/api/branch-operations/leads',['pipeline'=>'sales','status'=>'Converted','limit'=>25,'offset'=>25],$admin);
    check($l['total']===32&&count($l['leads'])===7,'branch pipeline and status filtering across pages');
    $l=getRoute('/api/branch-operations/leads',['search'=>'Other branch fixture','limit'=>25],$admin);
    check($l['total']===0,'branch lead search cannot escape branch scope');
    getRoute('/api/branch-operations/leads',['limit'=>25],$candidate,403);check(true,'candidate cannot access branch leads');
    $db->exec("INSERT INTO public.loan_applications(id,application_id,loan_type,status,form_data,branch,signatures,created_by,created_at)
      SELECT md5('p8-loan-'||g)::uuid,'P8-LA-'||g,'Personal Loan',CASE WHEN g%2=0 THEN 'Approved' ELSE 'Under Review' END,
      jsonb_build_object('applicant_name','P8 borrower '||g,'phone_number','0000000000','timeline',jsonb_build_array(jsonb_build_object('stage','Branch Operations','timestamp','2026-01-02T10:00:00Z')),'private_form_field',repeat('x',1000)),
      md5('p8-branch-a')::uuid::text,jsonb_build_object('Origination',md5('p8-loan-'||g)::uuid::text||'/'||repeat('a',48)||'.webp'),md5('p8-list-user-0')::uuid,'2026-01-01' FROM generate_series(1,63) g");
    $db->exec("INSERT INTO public.loan_applications(id,application_id,loan_type,status,form_data,branch,created_by) VALUES(md5('p8-untransferred')::uuid,'P8-DRAFT','Personal Loan','Draft','{}'::jsonb,md5('p8-branch-a')::uuid::text,md5('p8-list-user-0')::uuid)");
    $db->exec("INSERT INTO public.loan_applications(id,application_id,loan_type,status,form_data,branch,signatures,created_by)
      VALUES(md5('p8-other-loan')::uuid,'P8-OTHER','Personal Loan','Under Review',jsonb_build_object('timeline',jsonb_build_array(jsonb_build_object('stage','Branch Operations','timestamp','2026-01-02T10:00:00Z'))),md5('p8-branch-b')::uuid::text,jsonb_build_object('Origination',md5('p8-other-loan')::uuid::text||'/'||repeat('b',48)||'.webp'),md5('p8-list-user-1')::uuid)");
    $db->exec("INSERT INTO public.portal_item_reads(user_id,portal_key,item_type,item_id,last_seen_at) VALUES(md5('p8-list-user-0')::uuid,'branch_operations','loan_application',md5('p8-loan-1')::uuid::text,'2026-01-02T10:00:00Z')");
    $db->exec("INSERT INTO public.loan_documents(application_id,slot_key,url) VALUES(md5('p8-loan-63')::uuid::text,'applicant_photo',md5('p8-loan-63')::uuid::text||'/'||repeat('a',48)||'.webp')");
    $a=checkPages('/api/loans/applications','applications',$admin,65);
    check($a['counts']['Approved']===31&&$a['counts']['Draft']===1,'origination global application counts');
    $a=getRoute('/api/loans/applications',['search'=>'P8 borrower 63','limit'=>10],$admin);
    check($a['total']===1&&strlen($a['applications'][0]['form_data']['private_form_field'])===1000&&isset($a['applications'][0]['documents']['applicant_photo']),'origination page hydrates full form and authorized document');
    $a=checkPages('/api/branch-operations/applications','applications',$admin,63);
    check($a['counts']['New']===62&&$a['counts']['Approved']===31,'branch transfer and read-state counts');
    $a=getRoute('/api/branch-operations/applications',['search'=>'P8 borrower 63','limit'=>10],$admin);
    check($a['total']===1&&$a['applications'][0]['is_new']===true&&isset($a['applications'][0]['documents']['applicant_photo']),'branch page hydrates full authorized application');
    $a=getRoute('/api/branch-operations/applications',['status'=>'New','limit'=>10,'offset'=>60],$admin);
    check($a['total']===62&&count($a['applications'])===2,'branch unread filter before pagination');
    $a=getRoute('/api/branch-operations/applications',['search'=>'P8-OTHER','limit'=>10],$admin);
    check($a['total']===0,'branch application isolation');
    getRoute('/api/branch-operations/applications',['limit'=>10],$candidate,403);check(true,'candidate cannot access branch applications');
    getRoute('/api/loans/applications',['limit'=>10],$candidate,403);check(true,'candidate cannot access origination applications');
    $dashboard=getRoute('/api/branch-operations/dashboard',[],$admin);
    check($dashboard['stats']['active_opportunities']===62&&$dashboard['stats']['converted_leads']===65,'branch dashboard aggregate parity');
    check(count($dashboard['recentLeads'])===10&&count($dashboard['recentApplications'])===10&&count($dashboard['dailyData'])===7&&count($dashboard['monthlyData'])===6,'branch dashboard bounded recent records and chart ranges');
    $dashboard=getRoute('/api/branch-operations/dashboard',['pipeline'=>'sales'],$admin);
    check($dashboard['stats']['converted_leads']===32&&$dashboard['recentApplications']===[],'sales-only branch dashboard scope');
    $dashboard=getRoute('/api/leads/dashboard',[],$admin);
    check($dashboard['stats']['converted_leads']===33&&count($dashboard['dailyData'])===7,'loan dashboard counts and daily range');
    check(count($dashboard['recentLeads'])===5,'loan dashboard returns only five recent owner leads');
    $dashboard=getRoute('/api/sales/dashboard',[],$admin);
    check($dashboard['stats']['converted_leads']===32&&count($dashboard['monthlyData'])===6,'sales dashboard counts and monthly range');
    check(count($dashboard['recentLeads'])===5,'sales dashboard returns only five recent owner leads');
    // Phase 09 dashboard accuracy: move existing owner fixtures outside the comparison months,
    // then insert exact IST-month boundaries into the same disposable transaction.
    $db->exec("UPDATE public.loan_leads SET created_at=(date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - interval '2 months') AT TIME ZONE 'Asia/Kolkata' WHERE created_by=md5('p8-list-user-0')::uuid");
    $db->exec("UPDATE public.sale_leads SET created_at=(date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - interval '2 months') AT TIME ZONE 'Asia/Kolkata' WHERE created_by=md5('p8-list-user-0')::uuid");
    $db->exec("INSERT INTO public.loan_leads(name,status,branch,created_by,created_at)
      SELECT 'P9 loan metric '||g, CASE WHEN g IN (1,2,3) THEN 'New' ELSE 'Converted' END,
      md5('p8-branch-a')::uuid::text,md5('p8-list-user-0')::uuid,
      ((date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - CASE WHEN g IN (1,4,5) THEN interval '1 month' ELSE interval '0 months' END) AT TIME ZONE 'Asia/Kolkata')
      FROM generate_series(1,6) g");
    $db->exec("INSERT INTO public.sale_leads(name,status,branch,created_by,created_at)
      SELECT 'P9 sale metric '||g, CASE WHEN g=1 THEN 'New' ELSE 'Won' END,
      md5('p8-branch-a')::uuid::text,md5('p8-list-user-0')::uuid,
      ((date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - CASE WHEN g=1 THEN interval '1 month' ELSE interval '0 months' END) AT TIME ZONE 'Asia/Kolkata')
      FROM generate_series(1,3) g");
    $dashboard=getRoute('/api/leads/dashboard',[],$admin);
    check($dashboard['stats']['total_leads_month']===3 && $dashboard['stats']['percent_change_total']===0,'IST month boundary and equal loan totals');
    check($dashboard['stats']['percent_change_active']===100 && $dashboard['stats']['percent_change_converted']===-50,'actual loan cohort changes');
    $dashboard=getRoute('/api/sales/dashboard',[],$admin);
    check($dashboard['stats']['percent_change_total']===100 && $dashboard['stats']['percent_change_active']===-100 && $dashboard['stats']['percent_change_converted']===null,'sales zero baseline is undefined and Won is converted');
    $dashboard=getRoute('/api/branch-operations/dashboard',['pipeline'=>'sales'],$admin);
    check($dashboard['stats']['percent_change_converted']===null && $dashboard['stats']['converted_leads']===34,'branch sales Won agrees with sales origination');
    $dashboard=getRoute('/api/branch-operations/dashboard',['pipeline'=>'all'],$admin);
    check($dashboard['stats']['total_leads_month']===5 && $dashboard['stats']['percent_change_total']===25 && $dashboard['stats']['percent_change_active']===0 && $dashboard['stats']['percent_change_converted']===50,'branch all-pipeline cohort comparisons');
    check(\App\Utils\DashboardMetrics::percentChange(0,0)===0 && \App\Utils\DashboardMetrics::percentChange(1,0)===null,'empty and new baseline policy');
    $catalogue=[];
    for($i=1;$i<=63;$i++)$catalogue[]=['id'=>(string)$i,'status'=>$i%2?'Created':'Under Review','applicant_name'=>'Prospect '.$i,'loan_type'=>'Personal Loan','created_at'=>sprintf('2026-01-%02d',1+$i%28),'is_new'=>$i%3===0,'received_at'=>sprintf('2026-02-%02d',1+$i%28)];
    $p=\App\Utils\LoanApplicationPage::select($catalogue,['limit'=>25,'offset'=>50]);
    check($p['total']===63&&count($p['ids'])===13&&$p['counts']['Created']===32,'application page and global counts');
    $p=\App\Utils\LoanApplicationPage::select($catalogue,['limit'=>25,'search'=>'Prospect 63']);
    check($p['total']===1&&$p['ids']===['63'],'application search across pages');
    $p=\App\Utils\LoanApplicationPage::select($catalogue,['limit'=>10,'status'=>'New'],true);
    check($p['total']===21&&count($p['ids'])===10&&$p['counts']['New']===21,'branch unread filter and global count');
    $q=checkPages('/api/admin/questions','data',$admin,63);
    check($q['stats']===['total'=>63,'single'=>31,'multiple'=>32,'depts'=>2],'question stats reflect all records');
    $filter=getRoute('/api/admin/questions',['department'=>'IT','search'=>'P8 question','limit'=>25],$admin);
    check($filter['total']===31&&$filter['stats']['single']===31,'question search and department filter');
    $a=checkPages('/api/admin/assessments','data',$admin,63,['search'=>'P8 assessment']);
    check($a['stats']['active']===63&&$a['stats']['avgPass']===70,'assessment search and aggregate');
    $r=checkPages('/api/admin/assessments/attempts','data',$admin,63);
    check($r['stats']['passedCount']===31&&$r['stats']['violationsCount']===32,'attempt stats reflect all records');
    $r=getRoute('/api/admin/assessments/attempts',['status'=>'passed','search'=>'P8 assessment'],$admin);
    check($r['total']===31&&$r['stats']['total']===63,'attempt server filter preserves global totals');
    $t=checkPages('/api/admin/training/videos','videos',$admin,63);
    check($t['stats']['assignedCourses']===31&&$t['stats']['enrolledStaff']===1,'training aggregate');
    $t=getRoute('/api/admin/training/videos',['assignment'=>'Open','search'=>'P8 training'],$admin);
    check($t['total']===32&&$t['stats']['total']===63,'training filter preserves global totals');
    $j=checkPages('/api/admin/jobs','jobs',$admin,63);
    check($j['published']===63,'published count');
    $j=checkPages('/api/admin/jobs/options','jobs',$admin,63);
    check(count($j['jobs'][0])===2,'lightweight job selector');
    $ar=checkPages('/api/admin/applications','applications',$admin,64);
    check($ar['stats']['total']===64,'recruitment global totals');
    $ar=getRoute('/api/admin/applications',['status'=>'Shortlisted','limit'=>25,'offset'=>25],$admin);
    check($ar['total']===31&&count($ar['applications'])===6,'recruitment status filter applies across pages');
    check($ar['applications'][0]['candidate']['id']===$users[1]['id']&&$ar['applications'][0]['candidate_profile']['phone']==='0000000001'&&$ar['applications'][0]['pending_documents_count']==1,'candidate metadata and pending documents attached to page');
    $j=checkPages('/api/candidate/jobs','jobs',$candidate,63);
    check($j['jobs'][0]['application_status']!==null,'own applied status');
    $j=getRoute('/api/candidate/jobs',['department'=>'IT','type'=>'full-time','search'=>'P8 job'],$candidate);
    check($j['total']===31,'candidate filters across full published catalogue');
    $j=getRoute('/api/candidate/jobs',['search'=>'P8 job 63'],$other);
    check($j['total']===1&&$j['jobs'][0]['application_status']==='Rejected','candidate sees only own application status');
    $j=getRoute('/api/candidate/jobs',['search'=>'P8 job 62'],$other);
    check($j['total']===1&&$j['jobs'][0]['application_status']===null,'other candidate status is not exposed');
    $ca=checkPages('/api/candidate/applications','applications',$candidate,63);
    check($ca['stats']['shortlisted']===31,'own candidate aggregate');
    $ca=getRoute('/api/candidate/applications',[],$other);
    check($ca['total']===1&&$ca['applications'][0]['candidate_id']===$users[2]['id'],'candidate history scoped to own account');
    getRoute('/api/admin/applications',[],$candidate,403);check(true,'candidate cannot access admin applications');
    getRoute('/api/admin/questions',[],'',401);check(true,'anonymous cannot access question bank');

    // Phase 09B: isolated actual single/bulk payroll route parity, not production data.
    $db->exec("INSERT INTO public.users(id,email,password,\"firstName\",role)
      SELECT md5('p9-payroll-'||g)::uuid,'p9-payroll-'||g||'@example.invalid','not-a-credential','CI payroll','employee'
      FROM generate_series(1,2) g");
    $db->exec("INSERT INTO public.employee(\"userId\",\"employeeId\",\"firstName\",salary,\"joinDate\")
      SELECT md5('p9-payroll-'||g)::uuid,'EMP-P9-'||g,'CI payroll',25000,'2026-02-15'::date
      FROM generate_series(1,2) g");
    $db->exec("INSERT INTO public.attendance(\"employeeId\",date,status)
      SELECT md5('p9-payroll-'||g)::uuid,d,'missed'
      FROM generate_series(1,2) g CROSS JOIN (VALUES ('2026-02-01'::date),('2026-02-17'::date)) AS dates(d)");
    $db->exec("INSERT INTO public.leaves(\"employeeId\",\"leaveType\",\"startDate\",\"endDate\",days,status)
      SELECT md5('p9-payroll-'||g)::uuid,'unpaid',d,d,0.5,'approved'
      FROM generate_series(1,2) g CROSS JOIN (VALUES ('2026-02-18'::date),('2026-02-19'::date)) AS dates(d)");
    $payrollIds=$db->query("SELECT \"userId\" FROM public.employee WHERE \"employeeId\" IN ('EMP-P9-1','EMP-P9-2') ORDER BY \"employeeId\"")->fetchAll(PDO::FETCH_COLUMN);
    $period=['month'=>2,'year'=>2026];
    postRoute('/api/admin/payroll/generate',$period+['employeeId'=>$payrollIds[0]],$candidate,403);
    check(true,'candidate cannot generate payroll');
    postRoute('/api/admin/payroll/generate-bulk',$period+['employeeIds'=>$payrollIds],$candidate,403);
    check(true,'candidate cannot generate bulk payroll');
    postRoute('/api/admin/payroll/generate',['month'=>13,'year'=>2026,'employeeId'=>$payrollIds[0]],$admin,400);
    check(true,'invalid payroll month rejected');
    postRoute('/api/admin/payroll/generate',['month'=>1,'year'=>2026,'employeeId'=>$payrollIds[0]],$admin,400);
    check(true,'single payroll rejects pre-joining period');
    $skipped=postRoute('/api/admin/payroll/generate-bulk',['month'=>1,'year'=>2026,'employeeIds'=>$payrollIds],$admin);
    check($skipped['successCount']===0,'bulk payroll skips pre-joining period');
    postRoute('/api/admin/payroll/generate',$period+['employeeId'=>$payrollIds[0]],$admin);
    $bulk=postRoute('/api/admin/payroll/generate-bulk',$period+['employeeIds'=>$payrollIds],$admin);
    check($bulk['successCount']===1&&$bulk['errors']===[],'bulk skips existing and generates second employee');
    $payroll=$db->query("SELECT p.\"earningsJson\",p.\"deductionsJson\",p.\"detailsJson\",p.\"netSalary\" FROM public.payslips p
      JOIN public.employee e ON e.\"userId\"=p.\"employeeId\" WHERE e.\"employeeId\" IN ('EMP-P9-1','EMP-P9-2') ORDER BY e.\"employeeId\"")->fetchAll();
    check(count($payroll)===2,'exactly two payslips stored');
    check($payroll[0]['earningsJson']===$payroll[1]['earningsJson']&&$payroll[0]['deductionsJson']===$payroll[1]['deductionsJson']&&$payroll[0]['netSalary']===$payroll[1]['netSalary'],'single and bulk use identical earnings and deductions');
    foreach($payroll as $slip){
        $details=json_decode($slip['detailsJson'],true,512,JSON_THROW_ON_ERROR);
        check($details['totalWorkingDays']===14&&$details['lossOfPayDays']===2&&$details['daysPayable']===12,'exclude pre-joining absence and aggregate fractional leave');
    }
    postRoute('/api/admin/payroll/generate',$period+['employeeId'=>$payrollIds[0]],$admin,400);
    check(true,'single payroll still rejects duplicates');

    // Shared documents remain available on both the list and dashboard.
    $db->exec("UPDATE public.loan_applications SET created_at=CURRENT_TIMESTAMP+interval '1 second' WHERE id=md5('p8-loan-63')::uuid");
    $dashboard=getRoute('/api/branch-operations/dashboard',[],$admin);
    $recent=array_values(array_filter($dashboard['recentApplications'],static fn($row)=>$row['application_id']==='P8-LA-63'));
    check(count($recent)===1&&isset($recent[0]['documents']['applicant_photo']),'dashboard retains shared authorized document presentation');


    // Job publishing and candidate-application validation are distinct contracts.
    $jobId=$db->query("SELECT id FROM public.jobs WHERE id=md5('p8-job-63')::uuid")->fetchColumn();
    $jobStatusPath='/api/admin/jobs/'.$jobId.'/status';
    postRoute($jobStatusPath,['status'=>'Draft'],$admin,200,'PUT');
    $draftJob=getRoute('/api/candidate/jobs',['search'=>'P8 job 63'],$candidate);
    check($draftJob['total']===0,'unpublishing hides job from candidates');
    postRoute($jobStatusPath,['status'=>'Published'],$admin,200,'PUT');
    $publishedJob=getRoute('/api/candidate/jobs',['search'=>'P8 job 63'],$candidate);
    check($publishedJob['total']===1,'publishing restores candidate visibility');
    postRoute($jobStatusPath,['status'=>'Shortlisted'],$admin,400,'PUT');
    postRoute($jobStatusPath,['status'=>['Draft']],$admin,400,'PUT');
    postRoute($jobStatusPath,['status'=>'Draft'],$candidate,403,'PUT');
    check($db->query("SELECT status FROM public.jobs WHERE id=md5('p8-job-63')::uuid")->fetchColumn()==='Published','invalid or unauthorized job updates do not change state');

    $applicationId=$db->query("SELECT id FROM public.applications WHERE id=md5('p8-application-1')::uuid")->fetchColumn();
    $applicationStatusPath='/api/admin/applications/'.$applicationId.'/status';
    postRoute($applicationStatusPath,['status'=>'Published'],$admin,400,'PUT');
    postRoute($applicationStatusPath,['status'=>['Applied']],$admin,400,'PUT');
    postRoute($applicationStatusPath,['status'=>'Shortlisted','notes'=>['invalid']],$admin,400,'PUT');
    postRoute($applicationStatusPath,['status'=>'Shortlisted','notes'=>str_repeat('x',4001)],$admin,400,'PUT');
    postRoute($applicationStatusPath,[],$admin,400,'PUT');
    check($db->query("SELECT status FROM public.applications WHERE id=md5('p8-application-1')::uuid")->fetchColumn()==='Applied','invalid application status or notes leave state unchanged');

    echo json_encode(['phase08LiveRouteCases'=>$passed,'count'=>count($passed)],JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    if($db->inTransaction())$db->rollBack();
    $property->setValue(null,null);
}
