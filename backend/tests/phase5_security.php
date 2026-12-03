<?php
require __DIR__.'/../vendor/autoload.php';
use App\Middleware\AuthMiddleware;
use App\Utils\MapsBrowserKey;

function requireCheck(bool $result,string $message): void {
    if (!$result) { fwrite(STDERR, "FAIL: ".$message.PHP_EOL); exit(1); }
    echo "PASS: ".$message.PHP_EOL;
}
foreach ([false,0,'0','f','false'] as $value) requireCheck(!AuthMiddleware::maintenanceEnabled($value),'maintenance off value');
foreach ([true,1,'1','t','true',null,'invalid'] as $value) requireCheck(AuthMiddleware::maintenanceEnabled($value),'maintenance on or unknown value');
$_ENV['GOOGLE_MAPS_API_KEY']='test-browser-key';
$_ENV['GOOGLE_GEOCODING_API_KEY']='test-private-key';
requireCheck(MapsBrowserKey::value()==='test-browser-key','only separate browser key returned');
$_ENV['GOOGLE_MAPS_API_KEY']='test-private-key';
requireCheck(MapsBrowserKey::value()==='','shared private key rejected');
$_ENV['GOOGLE_MAPS_API_KEY']='';
requireCheck(MapsBrowserKey::value()==='','missing browser key does not fall back');
$root=dirname(__DIR__,2);
$src=dirname(__DIR__);
foreach (['admin_chatbot_routes.php','employee_chatbot_routes.php'] as $file) {
    $content=file_get_contents($src.'/public/'.$file);
    requireCheck(!str_contains($content,'generativelanguage.googleapis.com'),'no external chatbot transmission '.$file);
    requireCheck(!str_contains($content,'CURLOPT_SSL_VERIFYPEER, false'),'no TLS bypass '.$file);
}
$guard=file_get_contents($src.'/src/Middleware/AuthMiddleware.php');
requireCheck(str_contains($guard,'self::FEATURE_COLUMNS, true'),'closed feature-column allowlist');
requireCheck(!str_contains($guard,'preg_match(\'/\\Acan'),'no regex-only column admission');
echo "Phase 05 backend static and policy checks passed".PHP_EOL;
