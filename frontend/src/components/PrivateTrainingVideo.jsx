import React,{forwardRef,useEffect,useState} from 'react';
import api from '../api/axios';

const PrivateTrainingVideo=forwardRef(function PrivateTrainingVideo({src,className,...props},ref){
  const [url,setUrl]=useState(null);
  const [loading,setLoading]=useState(false);
  const [error,setError]=useState(false);
  const [requested,setRequested]=useState(false);
  useEffect(()=>{
    if(!requested||!src||!/^\/api\/(admin|employee)\/training\/videos\/[0-9a-f-]{36}\/file$/.test(src))return;
    const controller=new AbortController();let objectUrl=null;
    setLoading(true);setError(false);
    api.get(src.slice(4),{responseType:'blob',signal:controller.signal,timeout:150000}).then(({data})=>{
      if(controller.signal.aborted)return;
      if(!(data instanceof Blob)||!['video/mp4','video/quicktime','video/webm'].includes(data.type)||data.size<1||data.size>50*1024*1024)throw Error('Invalid video');
      objectUrl=URL.createObjectURL(data);setUrl(objectUrl);
    }).catch(()=>{if(!controller.signal.aborted)setError(true);}).finally(()=>{if(!controller.signal.aborted)setLoading(false);});
    return ()=>{controller.abort();if(objectUrl)URL.revokeObjectURL(objectUrl);setUrl(null);};
  },[src,requested]);
  if(!url)return <button type="button" disabled={loading||!src} onClick={()=>{if(error){setRequested(false);setTimeout(()=>setRequested(true),0);}else setRequested(true);}} className={className+' flex items-center justify-center text-white bg-black'}>{loading?'Loading private video…':error?'Retry video':src?'Load video':'Video unavailable'}</button>;
  return <video {...props} ref={ref} src={url} className={className}/>;
});
export default PrivateTrainingVideo;
