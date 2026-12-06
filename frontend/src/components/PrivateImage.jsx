import { usePrivateMediaImage } from '../hooks/usePrivateMediaImage.js';
import { isHolidayPath } from '../api/privateImageCache.js';

export default function PrivateImage({src,alt,revision='',...props}){
  const result=usePrivateMediaImage(isHolidayPath(src)?src:null,revision);
  const url=typeof src==='string'&&src.startsWith('blob:')?src:result?.url;
  return url?<img {...props} src={url} alt={alt}/>:<span {...props} role="img" aria-label={alt}/>;
}
