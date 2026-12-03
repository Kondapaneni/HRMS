<?php
require __DIR__.'/../vendor/autoload.php';
use App\Utils\{BrowserSession,AssessmentDeadline,AttendanceLocation,PrivacyMask,RecruitmentNotification,SafeError,UploadSecurity};
use Firebase\JWT\JWT;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
function check($condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS: $message\n";
}
function rejects(callable $fn): bool {
    try {$fn();return false;} catch (InvalidArgumentException $e) {return true;}
}
$_ENV['APP_ENV']='production';
$_ENV['FRONTEND_URL']='https://karyahr.onrender.com';
$req=(new ServerRequestFactory())->createServerRequest('POST','https://karyahr.onrender.com/api/test');
check(!BrowserSession::csrfAllowed($req),'Missing CSRF request header rejected');
check(BrowserSession::csrfAllowed($req->withHeader('X-KaryaHR-Request','1')->withHeader('Origin','https://karyahr.onrender.com')),'Same origin verified request allowed');
check(!BrowserSession::csrfAllowed($req->withHeader('X-KaryaHR-Request','1')->withHeader('Origin','https://attacker.invalid')),'Foreign origin rejected');
check(!BrowserSession::csrfAllowed($req->withHeader('X-KaryaHR-Request','1')->withHeader('Sec-Fetch-Site','cross-site')),'Cross site rejected');
check(!BrowserSession::allowedOrigin('http://localhost:5173'),'Production localhost rejected');
$secret=str_repeat('fixture-test-',6);
$token=JWT::encode(['type'=>'access','transport'=>'cookie','exp'=>time()+600],$secret,'HS256');
$response=new Response(200);
$response->getBody()->write(json_encode(['token'=>$token,'user'=>['role'=>'employee']]));
$response=BrowserSession::establish($response->withHeader('Content-Type','application/json'),$secret);
$cookie=$response->getHeaderLine('Set-Cookie');
$data=json_decode((string)$response->getBody(),true);
check(!isset($data['token'])&&$data['sessionEstablished']===true,'Access token removed from response');
check(str_contains($cookie,'HttpOnly')&&str_contains($cookie,'Secure')&&str_contains($cookie,'SameSite=Strict')&&str_contains($cookie,'Path=/'),'Secure cookie attributes');
check(BrowserSession::token($req->withCookieParams([BrowserSession::COOKIE=>$token]))===$token,'Cookie token accepted');
check(str_contains(BrowserSession::clear(new Response())->getHeaderLine('Set-Cookie'),'Max-Age=0'),'Logout clears cookie');
check(AssessmentDeadline::assigned('["employee-a"]','employee-a')&&!AssessmentDeadline::assigned('["employee-a"]','employee-b'),'Assessment assignment scoped');
$deadline=AssessmentDeadline::deadline('2026-01-01T00:00:00Z',10);
check(AssessmentDeadline::onTime($deadline,$deadline)&&!AssessmentDeadline::onTime($deadline,$deadline+6),'Server deadline and bounded grace');
check(AssessmentDeadline::answers(['q'=>'saved'],['q'=>'late'],$deadline,$deadline+6)===['q'=>'saved'],'Late answers cannot replace saved answers');
$fences=[['latitude'=>17.0,'longitude'=>80.0,'radius'=>100]];
check(AttendanceLocation::inside(17.0,80.0,$fences)&&!AttendanceLocation::inside(18.0,80.0,$fences),'Geofence inside and outside');
check(!AttendanceLocation::inside(17,80,[])&&!AttendanceLocation::coordinates(999,80),'Missing fences and invalid coordinates fail closed');
check(PrivacyMask::phone('1234567890')==='12XXXXXX90'&&PrivacyMask::address('private address')!=='private address','API contact masking');
[$subject,$html]=RecruitmentNotification::render('Shortlisted','<img src=x>','Test','<script>alert(1)</script>','https://attacker.invalid');
check(!str_contains($html,'<script>')&&!str_contains($html,'<img src=x>')&&!str_contains($html,'attacker.invalid')&&str_contains($html,'&lt;script&gt;'),'Server-rendered escaped notification');
check(rejects(fn()=>RecruitmentNotification::render('Unknown','a','b','','')),'Unknown email status rejected');
check(!str_contains(SafeError::message(new PDOException('SQLSTATE private database credentials')),'SQLSTATE'),'Internal error redacted');
check(rejects(fn()=>UploadSecurity::inspect('EICAR-STANDARD-ANTIVIRUS-TEST-FILE')),'Known test marker rejected');
check(rejects(fn()=>UploadSecurity::pdf('%PDF-1.4 /Java#53cript')),'Obfuscated PDF active content rejected');
check(rejects(fn()=>UploadSecurity::wordXml('<Relationship TargetMode="External"/>')),'External Word relationship rejected');
UploadSecurity::pdf('%PDF-1.4 harmless fixture');
echo "Phase 06 security regression passed.\n";
