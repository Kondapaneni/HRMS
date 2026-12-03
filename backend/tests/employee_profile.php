<?php
require __DIR__.'/../vendor/autoload.php';
use App\Utils\EmployeeProfile;

function ensure(bool $condition,string $label):void {
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
function invalid(array $p):bool {
    try { EmployeeProfile::validate($p); return false; }
    catch (InvalidArgumentException) { return true; }
}
$profile=[
 'firstName'=>'Test','lastName'=>'Fixture','email'=>'TEST@example.invalid','phone'=>'0000000000',
 'department'=>'Test','position'=>'Test','branch'=>'11111111-1111-4111-8111-111111111111',
 'joinDate'=>'2026-12-01','salary'=>0,'gender'=>'Other','maritalStatus'=>'Single','nationality'=>'Test',
 'address'=>'Test address','panNumber'=>'TESTX0000X','dateOfBirth'=>'2000-01-01','bloodGroup'=>'O+',
 'workEmail'=>'work@example.invalid','employmentType'=>'full-time','noticePeriod'=>0,
 'shiftTime'=>'Test shift','workMode'=>'office','weekOff'=>'sunday','emergencyContact'=>'Test contact','emergencyPhone'=>'0000000000'
];
$p=EmployeeProfile::validate($profile);
ensure($p['managerId']===null,'Reporting manager is optional');
ensure($p['email']==='test@example.invalid','Personal email normalized');
ensure($p['salary']==='0' && $p['noticePeriod']==='0','Zero numeric values are valid');
ensure($p['weekOff']==='Sunday','Existing lowercase weekly-off values normalized');
foreach (EmployeeProfile::REQUIRED as $key) {
    $missing=$profile; unset($missing[$key]);
    ensure(invalid($missing),$key.' required');
    $blank=$profile; $blank[$key]=' ';
    ensure(invalid($blank),$key.' rejects blank input');
}
foreach (['salary'=>-1,'noticePeriod'=>'1.5','workEmail'=>'bad','dateOfBirth'=>'2000-02-30','managerId'=>'bad','workMode'=>'unknown'] as $key=>$bad) {
    $candidate=$profile; $candidate[$key]=$bad;
    ensure(invalid($candidate),$key.' rejects invalid input');
}
$profile['password']='not allowed'; $profile['role']='admin';
$p=EmployeeProfile::validate($profile);
ensure(!array_key_exists('password',$p) && !array_key_exists('role',$p),'Profile allowlist excludes credentials and roles');
