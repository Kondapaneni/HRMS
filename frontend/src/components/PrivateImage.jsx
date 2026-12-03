import React,{useEffect,useState} from 'react';
import api from '../api/axios';
export default function PrivateImage({src,alt,...props}){
  const [asset,setAsset]=useState(null);
  useEffect(()=>{
    let active=true,local=null;
    setAsset(null);
    if(typeof src==='string'&&/^\/holiday-files\/[0-9a-f-]{36}$/i.test(src)){
      api.get(src,{responseType:'blob'}).then(({data})=>{
        if(!active||!(data instanceof Blob)||!['image/jpeg','image/png','image/webp'].includes(data.type)||data.size>5*1024*1024)return;
        local=URL.createObjectURL(data);setAsset({src,url:local});
      }).catch(()=>{});
    }
    return ()=>{active=false;if(local)URL.revokeObjectURL(local);};
  },[src]);
  const url=typeof src==='string'&&src.startsWith('blob:')?src:asset?.src===src?asset.url:null;
  return url?<img {...props} src={url} alt={alt}/>:<span {...props} role="img" aria-label={alt}/>;
}
