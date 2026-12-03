import api from '../api/axios';
export async function fetchCandidateDocument(id){
  const result=await api.get('/candidate/documents/'+encodeURIComponent(id)+'/file',{responseType:'blob'});
  if (!(result.data instanceof Blob)||result.data.type.split(';')[0]!=='application/pdf'||result.data.size>5*1024*1024) throw new Error('Invalid document response');
  return URL.createObjectURL(result.data);
}
export async function downloadCandidateDocument(doc){
  const url=await fetchCandidateDocument(doc.id);
  try{
    const link=document.createElement('a');link.href=url;link.download=doc.file_name||'document.pdf';
    document.body.appendChild(link);link.click();link.remove();
  }finally{setTimeout(()=>URL.revokeObjectURL(url),1000);}
}
