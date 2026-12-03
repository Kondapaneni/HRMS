import {createClient} from "npm:@supabase/supabase-js@2.89.0";
const MAX=5242880;
const types:Record<string,string>={jpg:"image/jpeg",png:"image/png",webp:"image/webp",pdf:"application/pdf"};
const reply=(status:number,data:unknown)=>new Response(JSON.stringify(data),{status,headers:{"Content-Type":"application/json","Cache-Control":"no-store","X-Content-Type-Options":"nosniff"}});
async function readExact(req:Request,size:number){
 if(!req.body||!Number.isInteger(size)||size<1||size>MAX)throw Error("size");
 const rd=req.body.getReader(),out=new Uint8Array(size);let offset=0;
 try{while(true){const {done,value}=await rd.read();if(done)break;if(offset+value.length>size){await rd.cancel();throw Error("size");}out.set(value,offset);offset+=value.length;}}finally{rd.releaseLock();}
 if(offset!==size)throw Error("size");return out;
}
function signature(b:Uint8Array,mime:string){
 const str=(i:number,n:number)=>new TextDecoder().decode(b.subarray(i,i+n));
 if(mime==="application/pdf")return str(0,5)==="%PDF-"&&/%%EOF\s*$/.test(str(Math.max(0,b.length-2048),2048));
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
 if(claim.error||!t||!["holidays","expenses","attendance","job_descriptions","offer_letters"].includes(t.bucket)||!/^[a-f0-9-]{36}\/[a-f0-9]{48}\.(jpg|png|webp|pdf)$/.test(t.object_key)||types[t.object_key.split(".").pop()]!==t.mime||(["holidays","attendance"].includes(t.bucket)&&t.mime==="application/pdf")||(["job_descriptions","offer_letters"].includes(t.bucket)&&t.mime!=="application/pdf"))return reply(401,{error:"unauthorized"});
 const store=client.storage.from(t.bucket);
 if(op==="upload"){
 let b:Uint8Array;try{b=await readExact(req,Number(t.byte_count));}catch{return reply(400,{error:"invalid_length"});}
 const hash=[...new Uint8Array(await crypto.subtle.digest("SHA-256",b))].map(x=>x.toString(16).padStart(2,"0")).join("");
 if(hash!==t.content_hash||req.headers.get("content-type")!==t.mime||!signature(b,t.mime))return reply(400,{error:"invalid_file"});
 const result=await store.upload(t.object_key,b,{contentType:t.mime,upsert:false,cacheControl:"0"});
 return result.error?reply(503,{error:"upload_failed"}):reply(200,{ok:true});
 }
 if(op==="delete"){const r=await store.remove([t.object_key]);return r.error?reply(503,{error:"delete_failed"}):reply(200,{ok:true});}
 const r=await store.download(t.object_key);
 if(r.error||!r.data||r.data.size<1||r.data.size>MAX)return reply(404,{error:"file_unavailable"});
 const b=new Uint8Array(await r.data.arrayBuffer());
 if(!signature(b,t.mime))return reply(503,{error:"invalid_file"});
 return new Response(b,{headers:{"Content-Type":t.mime,"Cache-Control":"private, no-store","X-Content-Type-Options":"nosniff","Content-Disposition":"attachment"}});
 }catch{return reply(503,{error:"storage_unavailable"});}
});