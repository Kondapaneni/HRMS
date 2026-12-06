import { useEffect, useState } from 'react';
import api from '../api/axios';
import { fetchPrivateMediaBlob } from '../api/privateImageCache.js';

// Each mounted image owns its own temporary URL; only binary data and
// in-flight requests are shared. Unmounting one consumer cannot break another.
export function usePrivateMediaImage(path, revision = '') {
  const [result,setResult] = useState(null);
  useEffect(()=>{
    if (!path) return;
    let active = true;
    let objectUrl = null;
    fetchPrivateMediaBlob(api,path,revision).then(blob=>{
      if (!active) return;
      objectUrl = URL.createObjectURL(blob);
      setResult({path,revision,url:objectUrl,status:'loading'});
    }).catch(()=>{
      if (active) setResult({path,revision,status:'error'});
    });
    return ()=>{ active=false; if (objectUrl) URL.revokeObjectURL(objectUrl); };
  },[path,revision]);
  return result?.path === path && result?.revision === revision ? result : null;
}
