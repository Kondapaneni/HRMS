import React,{useEffect,useState} from 'react';
import api from '../api/axios';
export function usePrivateAvatar(src) {
  const privatePath=typeof src==='string'&&/^\/api\/media\/avatars\/(employee|candidate)\/[0-9a-f-]{36}\/[a-f0-9]{48}$/.test(src);
  const [result,setResult]=useState(null);
  useEffect(()=>{
    if(!privatePath)return;
    const controller=new AbortController();let objectUrl=null;
    api.get(src.slice(4),{responseType:'blob',signal:controller.signal}).then(({data})=>{
      if(controller.signal.aborted)return;
      if(!(data instanceof Blob)||!['image/webp','image/jpeg','image/png'].includes(data.type)||data.size<1||data.size>5*1024*1024)return;
      objectUrl=URL.createObjectURL(data);setResult({src,url:objectUrl});
    }).catch(()=>{});
    return ()=>{controller.abort();if(objectUrl)URL.revokeObjectURL(objectUrl);};
  },[src,privatePath]);
  if(!privatePath)return src;
  return result?.src===src?result.url:null;
}
export default function PrivateAvatarImage({src,alt='',...props}){
  const url=usePrivateAvatar(src);
  if(!url)return <span aria-label={alt}>{alt?.charAt(0)||'?'}</span>;
  return <img {...props} src={url} alt={alt}/>;
}
