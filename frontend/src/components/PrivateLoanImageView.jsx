import { useState } from 'react';
import { usePrivateMediaImage } from '../hooks/usePrivateMediaImage.js';
import { isLoanImagePath } from '../api/privateImageCache.js';

export default function PrivateLoanImage({src,alt='',className='',onLoad,onError,...props}){
  const path=typeof src==='string'&&src.startsWith('/api/')&&isLoanImagePath(src.slice(4))?src.slice(4):null;
  const current=usePrivateMediaImage(path);
  const [settled,setSettled]=useState(null);
  const status=settled?.url===current?.url&&current?.url?settled.status:current?.status||(!path?'error':'loading');
  if(!current?.url||status==='error')return <span className={className+' flex items-center justify-center text-xs text-[var(--muted)]'} data-private-loan-image={src} data-private-loan-state={status}>{status==='error'?'Photo unavailable':'Loading...'}</span>;
  return <img {...props} src={current.url} alt={alt} className={className} data-private-loan-image={src} data-private-loan-state={status}
    onLoad={e=>{setSettled({url:current.url,status:'loaded'});onLoad?.(e);}}
    onError={e=>{setSettled({url:current.url,status:'error'});onError?.(e);}}/>;
}
