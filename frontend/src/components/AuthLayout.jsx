import { useEffect, useRef } from 'react';
import AuthSideCarousel from './AuthSideCarousel';
import EntryPeoplePanel from './EntryPeoplePanel';
import './entry-login.css';
import './auth-responsive.css';

/** Shared, scroll-safe authentication shell. No authentication or route logic. */
export default function AuthLayout({ children, login = false, centered = false, system = false }) {
  const screen = useRef(null);
  const useEntryDesign = login || !system;
  useEffect(() => {
    const viewport = window.visualViewport;
    const element = screen.current;
    if (!viewport || !element) return undefined;
    const resize = () => {
      if (Math.abs(viewport.scale - 1) < 0.01) {
        element.style.setProperty('--auth-visible-height', `${Math.floor(viewport.height)}px`);
      } else {
        element.style.removeProperty('--auth-visible-height');
      }
    };
    resize();
    viewport.addEventListener('resize', resize);
    return () => {
      viewport.removeEventListener('resize', resize);
      element.style.removeProperty('--auth-visible-height');
    };
  }, []);

  return (
    <main ref={screen} className={`auth-screen${login ? ' auth-screen--login' : ' auth-screen--secondary'}${system ? ' auth-screen--system' : ''}${!login && useEntryDesign ? ' auth-screen--entry' : ''}`}>
      <div className="auth-card">
        <div className={`auth-form-region${centered ? ' auth-form-region--centered' : ''}`}>
          {children}
        </div>
        {useEntryDesign ? <EntryPeoplePanel /> : <AuthSideCarousel system={system} />}
      </div>
    </main>
  );
}
