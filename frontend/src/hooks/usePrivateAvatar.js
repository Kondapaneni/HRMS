import { usePrivateMediaImage } from './usePrivateMediaImage.js';
import { isAvatarPath } from '../api/privateImageCache.js';

export function usePrivateAvatar(src) {
  const path = typeof src === 'string' && src.startsWith('/api/') && isAvatarPath(src.slice(4)) ? src.slice(4) : null;
  const result = usePrivateMediaImage(path);
  return path ? result?.url ?? null : src;
}
