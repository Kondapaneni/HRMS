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


use App\Utils\PrivateMedia;
$owner='11111111-1111-4111-8111-111111111111';
$prefix=$owner.'/'.str_repeat('a',48);
check(PrivateMedia::mime('holidays',$prefix.'.webp')==='image/webp','holiday key accepted');
check(PrivateMedia::mime('holidays',$prefix.'.pdf')===null,'holiday PDF denied');
check(PrivateMedia::mime('expenses',$prefix.'.pdf')==='application/pdf','expense PDF allowed');
check(!PrivateMedia::owned('expenses',$prefix.'.pdf','22222222-2222-4222-8222-222222222222'),'foreign expense key denied');
check(PrivateMedia::mime('avatars',$prefix.'.webp')==='image/webp','avatar image allowed');
check(PrivateMedia::mime('attendance',$prefix.'.webp')==='image/webp','attendance image key accepted');
check(PrivateMedia::mime('attendance',$prefix.'.pdf')===null,'attendance PDF denied');
check(PrivateMedia::mime('expenses',$owner.'/../file.pdf')===null,'media traversal denied');
function rejectsMedia(string $bucket,string $bytes):bool{
    try{PrivateMedia::sanitize($bucket,$bytes);return false;}catch(InvalidArgumentException $e){return true;}
}
check(rejectsMedia('holidays','<svg xmlns="http://www.w3.org/2000/svg"></svg>'),'SVG denied');
check(rejectsMedia('expenses',str_repeat('a',PrivateMedia::LIMIT+1)),'oversized media denied');
check(rejectsMedia('holidays',"%PDF-1.4\n%%EOF\n"),'image bucket rejects PDF bytes');
$im=imagecreatetruecolor(8,8);
ob_start();imagepng($im);$png=ob_get_clean();imagedestroy($im);
[$clean,$ext]=PrivateMedia::sanitize('holidays',$png.'TEST_TRAILING_METADATA');
check($ext==='webp' && (new finfo(FILEINFO_MIME_TYPE))->buffer($clean)==='image/webp','image re-encoded as WebP');
check(!str_contains($clean,'TEST_TRAILING_METADATA'),'appended image data stripped');
echo "Private media regression suite passed\n";

use App\Utils\JobDescriptionFiles;
check(PrivateMedia::mime('job_descriptions',$prefix.'.pdf')==='application/pdf','job description PDF key allowed');
check(PrivateMedia::mime('job_descriptions',$prefix.'.webp')===null,'job description image key denied');
check(rejectsMedia('job_descriptions',$png),'job description image payload denied');
check(rejectsMedia('job_descriptions','<html>fake PDF</html>'),'job description fake PDF denied');
[$jd,$jdExt]=PrivateMedia::sanitize('job_descriptions',"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
check($jdExt==='pdf','valid job description PDF allowed');
$job=['id'=>$owner,'description_pdf_url'=>$prefix.'.pdf'];
check(JobDescriptionFiles::present($job,true)['description_pdf_url']==='/api/admin/jobs/'.$owner.'/description','admin job link contains record ID, not storage key');
check(JobDescriptionFiles::present($job,false)['description_pdf_url']==='/api/candidate/jobs/'.$owner.'/description','candidate job link contains record ID, not storage key');
check(JobDescriptionFiles::present(['id'=>$owner,'description_pdf_url'=>'https://example.invalid/file.pdf'],false)['description_pdf_url']===null,'arbitrary job file URL denied');

use App\Utils\OfferLetterFiles;
check(PrivateMedia::mime('offer_letters',$prefix.'.pdf')==='application/pdf','offer letter PDF allowed');
check(PrivateMedia::mime('offer_letters',$prefix.'.webp')===null,'offer image key denied');
check(rejectsMedia('offer_letters',$png),'offer image payload denied');
check(rejectsMedia('offer_letters','<html>fake PDF</html>'),'fake offer PDF denied');
$offer=['candidate_id'=>$owner,'offer_letter_key'=>$prefix.'.pdf','status'=>'Hired'];
check(OfferLetterFiles::present($offer,false)['offer_letter_available'],'hired candidate offer available');
check(!array_key_exists('offer_letter_key',OfferLetterFiles::present($offer,true)),'raw offer key hidden');
check(!OfferLetterFiles::present(array_merge($offer,['status'=>'Rejected']),false)['offer_letter_available'],'rejected candidate offer denied');
check(!OfferLetterFiles::present(array_merge($offer,['candidate_id'=>'22222222-2222-4222-8222-222222222222']),false)['offer_letter_available'],'foreign offer key denied');
check(OfferLetterFiles::canIssue('Final Round Interview')&&!OfferLetterFiles::canIssue('Rejected')&&!OfferLetterFiles::canIssue('Hired'),'offer issuance restricted to eligible stage');

use App\Utils\ResumeFilePolicy;
use App\Utils\ResumeFiles;
check(PrivateMedia::mime('resumes',$prefix.'.doc')==='application/msword','legacy Word resume key allowed');
check(PrivateMedia::mime('resumes',$prefix.'.docx')==='application/vnd.openxmlformats-officedocument.wordprocessingml.document','DOCX resume key allowed');
check(PrivateMedia::mime('resumes',$prefix.'.webp')===null,'image resume denied');
check(PrivateMedia::mime('expenses',$prefix.'.docx')===null,'Word denied in expense storage');
check(rejectsMedia('resumes','<html>fake resume</html>'),'fake resume denied');
check(ResumeFilePolicy::extension($jd)==='pdf','PDF resume validated');
check(ResumeFilePolicy::safeName('../../bad.txt','pdf')==='bad.pdf','resume name sanitized');
$tmp=tempnam(sys_get_temp_dir(),'resume-test-');$zip=new ZipArchive();
check($zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true,'create isolated DOCX test fixture');
$zip->addFromString('[Content_Types].xml','<Types><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
$zip->addFromString('_rels/.rels','<Relationships/>');
$zip->addFromString('word/document.xml','<document/>');$zip->close();
$docx=file_get_contents($tmp);
check(ResumeFilePolicy::extension($docx)==='docx','valid DOCX structure accepted');
$zip->open($tmp);$zip->addFromString('word/vbaProject.bin','unsafe');$zip->close();
check(rejectsMedia('resumes',file_get_contents($tmp)),'DOCX macro project rejected');
unlink($tmp);
check(ResumeFiles::presentApplication(['id'=>$owner,'resume_id'=>$owner,'resume_name'=>'resume.pdf','resume_url'=>'https://example.invalid/a'],true)['resume_url']==='/api/admin/applications/'.$owner.'/resume','application uses record-scoped resume link');

use App\Utils\TrainingFiles;
check(PrivateMedia::limit('training_videos')===52428800,'video size capped at 50 MiB');
check(PrivateMedia::mime('training_videos',$prefix.'.mp4')==='video/mp4','MP4 video allowed');
check(PrivateMedia::mime('training_videos',$prefix.'.webm')==='video/webm','WebM video allowed');
check(PrivateMedia::mime('training_videos',$prefix.'.pdf')===null,'PDF denied as video');
check(rejectsMedia('training_videos','<html>fake video</html>'),'fake video denied');
check(TrainingFiles::present(['id'=>$owner,'video_url'=>$prefix.'.mp4'],false)['video_url']==='/api/employee/training/videos/'.$owner.'/file','employee video link is record scoped');
check(TrainingFiles::present(['id'=>$owner,'video_url'=>'https://example.invalid/video.mp4'],true)['video_url']===null,'external video URL rejected');

use App\Utils\AvatarFiles;
check(PrivateMedia::mime('avatars',$prefix.'.pdf')===null,'avatar PDF denied');
check(rejectsMedia('avatars','<svg></svg>'),'avatar SVG denied');
check(AvatarFiles::path('employee',$owner,$prefix.'.webp')==='/api/media/avatars/employee/'.$owner.'/'.str_repeat('a',48),'avatar path tied to employee record and version');
check(AvatarFiles::path('employee','22222222-2222-4222-8222-222222222222',$prefix.'.webp')===null,'foreign avatar owner denied');

check(\App\Utils\PrivateMedia::limit('loan_documents')===10485760,'loan photo limit 10 MiB');
check(\App\Utils\PrivateMedia::limit('loan_signatures')===2097152,'loan signature limit 2 MiB');
$loanId='11111111-1111-4111-8111-111111111111';
$loanKey=$loanId.'/'.str_repeat('a',48).'.webp';
check(\App\Utils\LoanFiles::presentDocument($loanId,'applicant_photo',$loanKey)!==null,'canonical loan photo path');
check(\App\Utils\LoanFiles::presentDocument($loanId,'invalid_slot',$loanKey)===null,'unknown photo slot denied');
check(\App\Utils\LoanFiles::presentDocument($loanId,'applicant_photo','https://example.invalid/photo')===null,'external loan photo URL rejected');
check(\App\Utils\LoanFiles::signaturePath($loanId,'22222222-2222-4222-8222-222222222222/'.str_repeat('a',48).'.webp')===null,'foreign signature key denied');
check(\App\Utils\LoanFiles::requiredSlots(['has_co_applicant'=>'Yes','guarantor_2_name'=>'Test'])===['applicant_photo','co_applicant_photo','guarantor_2_photo'],'required photos derived from application');
$transferRow=['id'=>$loanId,'form_data'=>['timeline'=>[['stage'=>'Branch Operations']]],'signatures'=>['Origination'=>$loanKey]];
check(\App\Utils\LoanFiles::hasTransferred($transferRow),'signed transfer recognized');
$transferRow['signatures']=[];
check(!\App\Utils\LoanFiles::hasTransferred($transferRow),'timeline alone cannot grant branch access');
