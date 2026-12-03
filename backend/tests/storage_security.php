<?php
require __DIR__.'/../vendor/autoload.php';
use App\Utils\CandidateFileStorage as Storage;
function check(bool $pass,string $label):void{if(!$pass)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label.PHP_EOL;}
$owner='11111111-1111-4111-8111-111111111111';
$key=Storage::newKey($owner);
check(Storage::validKey($key,$owner),'opaque owner-bound PDF key');
check(Storage::newKey($owner)!==$key,'immutable random object names');
check(!Storage::validKey($key,'22222222-2222-4222-8222-222222222222'),'cross-owner key denied');
check(!Storage::validKey($owner.'/../other.pdf',$owner),'path traversal rejected');
check(!Storage::validKey('https://example.invalid/file.pdf',$owner),'external URL rejected');
check(!Storage::validPdf('<html>fake PDF</html>'),'disguised HTML rejected');
check(!Storage::validPdf('%PDF-1.7 without EOF'),'truncated PDF rejected');
check(!Storage::validPdf(str_repeat('x',Storage::MAX_BYTES+1)),'oversized bytes rejected');
check(Storage::validPdf("%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n"),'PDF signature and MIME recognized');
check(Storage::safeFilename("../../test\r\n.pdf")==='test__.pdf','filename header injection sanitized');
check(Storage::safeFilename('test.html')==='document.pdf','unsupported filename extension replaced');
echo "Storage security suite passed\n";
