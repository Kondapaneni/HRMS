import React,{useEffect,useState} from 'react';
import api from '../api/axios';

const privatePath=/^\/api\/media\/loan-applications\/[0-9a-f-]{36}\/(?:documents\/(?:applicant_photo|co_applicant_photo|guarantor_[123]_photo)\/|signature\/)[0-9a-f]{48}$/;
export default function PrivateLoanImage({src,alt='',className='',onLoad,onError,...props}){
  const [state,setState]=useState(null);
  useEffect(()=>{
    if(typeof src!=='string'||!privatePath.test(src)) return;
    const controller=new AbortController();let objectUrl=null;
    api.get(src.slice(4),{responseType:'blob',signal:controller.signal}).then(({data})=>{
      if(controller.signal.aborted)return;
      if(!(data instanceof Blob)||data.type!=='image/webp'||data.size<1||data.size>10*1024*1024)throw new Error('Invalid image');
      objectUrl=URL.createObjectURL(data);
      setState({src,url:objectUrl,status:'loading'});
    }).catch(()=>{if(!controller.signal.aborted)setState({src,status:'error'});});
    return ()=>{controller.abort();if(objectUrl)URL.revokeObjectURL(objectUrl);};
  },[src]);
  const current=state?.src===src?state:null;
  if(!current?.url||current.status==='error')return <span className={className+' flex items-center justify-center text-xs text-[var(--muted)]'} data-private-loan-image={src} data-private-loan-state={current?.status||'loading'}>{current?.status==='error'||!privatePath.test(src||'')?'Photo unavailable':'Loading...'}</span>;
  return <img {...props} src={current.url} alt={alt} className={className} data-private-loan-image={src} data-private-loan-state={current.status}
    onLoad={e=>{setState(s=>s?.src===src?{...s,status:'loaded'}:s);onLoad?.(e);}}
    onError={e=>{setState(s=>s?.src===src?{...s,status:'error'}:s);onError?.(e);}}/>;
}

export async function waitForPrivateLoanImages(urls,timeout=6000){
  const unique=[...new Set(urls.filter(Boolean))];
  if(!unique.length)return;
  const end=Date.now()+timeout;
  while(Date.now()<end){
    const nodes=Array.from(document.querySelectorAll('[data-private-loan-image]'));
    if(unique.every(url=>{
      const matches=nodes.filter(n=>n.dataset.privateLoanImage===url);
      return matches.length>0&&matches.every(n=>n.dataset.privateLoanState==='loaded');
    }))return;
    await new Promise(resolve=>setTimeout(resolve,100));
  }
  throw new Error('Private photos have not loaded.');
}
