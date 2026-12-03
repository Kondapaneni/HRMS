import { createClient } from "npm:@supabase/supabase-js@2.89.0";

const MAX_BYTES=5*1024*1024;
const json=(status:number,value:unknown)=>new Response(JSON.stringify(value),{status,headers:{"Content-Type":"application/json","Cache-Control":"no-store","X-Content-Type-Options":"nosniff"}});
async function readExact(req:Request,size:number):Promise<Uint8Array>{
  if(!req.body||size<1||size>MAX_BYTES)throw new Error("invalid_length");
  const declared=req.headers.get("content-length");
  if(declared!==null&&Number(declared)!==size)throw new Error("invalid_length");
  const reader=req.body.getReader();
  const buffer=new Uint8Array(size);let offset=0;
  try{
    while(true){
      const {done,value}=await reader.read();if(done)break;
      if(offset+value.length>size){await reader.cancel();throw new Error("invalid_length");}
      buffer.set(value,offset);offset+=value.length;
    }
  }finally{reader.releaseLock();}
  if(offset!==size)throw new Error("invalid_length");return buffer;
}
async function hash(bytes:Uint8Array):Promise<string>{
  return [...new Uint8Array(await crypto.subtle.digest("SHA-256",bytes))].map(x=>x.toString(16).padStart(2,"0")).join("");
}
Deno.serve(async(req)=>{
 if(req.method!=="POST")return json(405,{error:"method_not_allowed"});
 const token=req.headers.get("x-file-ticket")||"";
 const op=req.headers.get("x-file-operation")||"";
 if(!/^[a-f0-9]{64}$/.test(token)||!["upload","download","delete"].includes(op))return json(401,{error:"unauthorized"});
 try{
   const client=createClient(Deno.env.get("SUPABASE_URL")!,Deno.env.get("SUPABASE_SERVICE_ROLE_KEY")!,{auth:{persistSession:false,autoRefreshToken:false}});
   const claim=await client.rpc("claim_candidate_file_ticket",{p_token:token,p_operation:op});
   const ticket=claim.data?.[0];
   if(claim.error||!ticket||!/^[a-f0-9-]{36}\/[a-f0-9]{48}\.pdf$/.test(ticket.object_key))return json(401,{error:"unauthorized"});
   const storage=client.storage.from("candidate_documents");
   if(op==="upload"){
     let bytes:Uint8Array;
     try{bytes=await readExact(req,Number(ticket.byte_count));}catch{return json(400,{error:"invalid_length"});}
     const decoder=new TextDecoder();
     if(req.headers.get("content-type")!=="application/pdf"||
        !decoder.decode(bytes.subarray(0,5)).startsWith("%PDF-")||
        !/%%EOF\s*$/.test(decoder.decode(bytes.subarray(Math.max(0,bytes.length-2048))))||
        await hash(bytes)!==ticket.content_hash)return json(400,{error:"invalid_file"});
     const result=await storage.upload(ticket.object_key,bytes,{contentType:"application/pdf",upsert:false,cacheControl:"0"});
     return result.error?json(503,{error:"storage_upload_failed"}):json(200,{ok:true});
   }
   if(op==="download"){
     const result=await storage.download(ticket.object_key);
     if(result.error||!result.data||result.data.size<1||result.data.size>MAX_BYTES)return json(404,{error:"file_unavailable"});
     return new Response(result.data,{status:200,headers:{"Content-Type":"application/pdf","Cache-Control":"private, no-store","X-Content-Type-Options":"nosniff","Content-Disposition":"attachment"}});
   }
   const result=await storage.remove([ticket.object_key]);
   return result.error?json(503,{error:"storage_delete_failed"}):json(200,{ok:true});
 }catch{return json(503,{error:"storage_unavailable"});}
});