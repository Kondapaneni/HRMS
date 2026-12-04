import { usePrivateAvatar } from '../hooks/usePrivateAvatar.js';
export default function PrivateAvatarImage({src,alt='',...props}){
  const url=usePrivateAvatar(src);
  if(!url)return <span aria-label={alt}>{alt?.charAt(0)||'?'}</span>;
  return <img {...props} src={url} alt={alt}/>;
}
