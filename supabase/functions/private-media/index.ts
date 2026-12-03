import {createClient} from "npm:@supabase/supabase-js@2.89.0";
const MAX=5242880;
const limit=(bucket:string)=>bucket==='training_videos'?52428800:bucket==='loan_documents'?10485760:bucket==='loan_signatures'?2097152:MAX;
const types:Record<string,string>={jpg:"image/jpeg",png:"image/png",webp:"image/webp",pdf:"application/pdf",doc:"application/msword",docx:"application/vnd.openxmlformats-officedocument.wordprocessingml.document",mp4:"video/mp4",mov:"video/quicktime",webm:"video/webm"};
const images=[types.jpg,types.png,types.webp];
const allowed:Record<string,string[]>={holidays:images,expenses:[...images,types.pdf],attendance:images,avatars:images,loan_documents:images,loan_signatures:images,job_descriptions:[types.pdf],offer_letters:[types.pdf],resumes:[types.pdf,types.doc,types.docx],training_videos:[types.mp4,types.mov,types.webm]};
const reply=(status:number,data:unknown)=>new Response(JSON.stringify(data),{status,headers:{"Content-Type":"application/json","Cache-Control":"no-store","X-Content-Type-Options":"nosniff"}});
async function readExact(req:Request,size:number,max:number){
 if(!req.body||!Number.isInteger(size)||size<1||size>max)throw Error("size");
 const rd=req.body.getReader(),out=new Uint8Array(size);let offset=0;
 try{while(true){const {done,value}=await rd.read();if(done)break;if(offset+value.length>size){await rd.cancel();throw Error("size");}out.set(value,offset);offset+=value.length;}}finally{rd.releaseLock();}
 if(offset!==size)throw Error("size");return out;
}
function signature(b:Uint8Array,mime:string){
 const str=(i:number,n:number)=>new TextDecoder().decode(b.subarray(i,i+n));
 if(mime===types.mp4||mime===types.mov)return b.length>=16&&str(4,4)==="ftyp";
 if(mime===types.webm)return b.length>=16&&[26,69,223,163].every((v,i)=>b[i]===v);
 if(mime==="application/pdf")return str(0,5)==="%PDF-"&&/%%EOF\s*$/.test(str(Math.max(0,b.length-2048),2048));
 if(mime===types.doc)return b.length>=512&&[208,207,17,224,161,177,26,225].every((v,i)=>b[i]===v);
 if(mime===types.docx)return b.length>=22&&[80,75,3,4].every((v,i)=>b[i]===v);
 if(mime==="image/jpeg")return b[0]===255&&b[1]===216&&b[2]===255&&b[b.length-2]===255&&b[b.length-1]===217;
 if(mime==="image/png")return b.length>20&&[137,80,78,71,13,10,26,10].every((v,i)=>b[i]===v);
 return mime==="image/webp"&&str(0,4)==="RIFF"&&str(8,4)==="WEBP";
}
Deno.serve(async req=>{
 if(req.method!=="POST")return reply(405,{error:"method_not_allowed"});
 const token=req.headers.get("x-file-ticket")||"",op=req.headers.get("x-file-operation")||"";
 if(!/^[a-f0-9]{64}$/.test(token)||!["upload","download","delete"].includes(op))return reply(401,{error:"unauthorized"});
 try{
 const client=createClient(Deno.env.get("SUPABASE_URL")!,Deno.env.get("SUPABASE_SERVICE_ROLE_KEY")!,{auth:{persistSession:false,autoRefreshToken:false}});
 const claim=await client.rpc("claim_media_file_ticket",{p_token:token,p_operation:op});
 const t=claim.data?.[0];
 if(claim.error||!t||!allowed[t.bucket]?.includes(t.mime)||!/^[a-f0-9-]{36}\/[a-f0-9]{48}\.(jpg|png|webp|pdf|doc|docx|mp4|mov|webm)$/.test(t.object_key)||types[t.object_key.split(".").pop()]!==t.mime)return reply(401,{error:"unauthorized"});
 const store=client.storage.from(t.bucket);
 if(op==="upload"){
 let b:Uint8Array;try{b=await readExact(req,Number(t.byte_count),limit(t.bucket));}catch{return reply(400,{error:"invalid_length"});}
 const hash=[...new Uint8Array(await crypto.subtle.digest("SHA-256",b))].map(x=>x.toString(16).padStart(2,"0")).join("");
 if(hash!==t.content_hash||req.headers.get("content-type")!==t.mime||!signature(b,t.mime))return reply(400,{error:"invalid_file"});
 const result=await store.upload(t.object_key,b,{contentType:t.mime,upsert:false,cacheControl:"0"});
 return result.error?reply(503,{error:"upload_failed"}):reply(200,{ok:true});
 }
 if(op==="delete"){const r=await store.remove([t.object_key]);return r.error?reply(503,{error:"delete_failed"}):reply(200,{ok:true});}
 const r=await store.download(t.object_key);
 if(r.error||!r.data||r.data.size<1||r.data.size>limit(t.bucket))return reply(404,{error:"file_unavailable"});
 const b=new Uint8Array(await r.data.arrayBuffer());
 if(!signature(b,t.mime))return reply(503,{error:"invalid_file"});
 return new Response(b,{headers:{"Content-Type":t.mime,"Cache-Control":"private, no-store","X-Content-Type-Options":"nosniff","Content-Disposition":"attachment"}});
 }catch{return reply(503,{error:"storage_unavailable"});}
});