import api from '../api/axios';
import { fetchPrivateMediaBlob } from '../api/privateImageCache.js';
const types={'application/pdf':'pdf','image/jpeg':'jpg','image/png':'png','image/webp':'webp'};
export async function fetchExpenseReceipt(id){
  const data=await fetchPrivateMediaBlob(api,'/expense-files/'+encodeURIComponent(id));
  if(!(data instanceof Blob)||!types[data.type]||data.size<1||data.size>5*1024*1024)throw Error('Invalid receipt');
  return {url:URL.createObjectURL(data),mime:data.type};
}
export async function downloadExpenseReceipt(id){
  const result=await fetchExpenseReceipt(id);
  try{
    const a=document.createElement('a');a.href=result.url;a.download='receipt.'+types[result.mime];
    document.body.appendChild(a);a.click();a.remove();
  }finally{setTimeout(()=>URL.revokeObjectURL(result.url),1000);}
}
