import { useEffect, useRef, useState } from 'react';
import SystemPage from '../components/SystemPage';

export default function Offline() {
  const [isOnline, setIsOnline] = useState(() => navigator.onLine);
  const [isChecking, setIsChecking] = useState(false);
  const timer = useRef(null);

  useEffect(() => {
    const online = () => { clearTimeout(timer.current); setIsChecking(false); setIsOnline(true); };
    const offline = () => setIsOnline(false);
    window.addEventListener('online', online);
    window.addEventListener('offline', offline);
    return () => {
      clearTimeout(timer.current);
      window.removeEventListener('online', online);
      window.removeEventListener('offline', offline);
    };
  }, []);

  function retry() {
    clearTimeout(timer.current);
    setIsChecking(true);
    timer.current = setTimeout(() => {
      setIsOnline(navigator.onLine);
      setIsChecking(false);
    }, 600);
  }

  if (isOnline) return null;
  return <div className="system-overlay" role="alert"><SystemPage status="offline" busy={isChecking} onAction={retry} /></div>;
}
