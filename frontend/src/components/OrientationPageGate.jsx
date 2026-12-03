import { useLocation } from 'react-router-dom';
import RotateDevice from '../pages/RotateDevice';

const AUTH_ROUTES = new Set(['/', '/login', '/forgot-password', '/reset-password', '/change-password', '/candidate/login', '/candidate/activate']);

// The media query selects one normal page, not a fixed overlay. Keep the
// workspace mounted so routes, forms, assessments and pending requests survive.
export default function OrientationPageGate({ children }) {
  const { pathname } = useLocation();
  const applies = !AUTH_ROUTES.has(pathname.replace(/\/+$/, '') || '/');

  return (
    <div className="orientation-page-gate" data-rotation-guard={applies ? 'enabled' : 'disabled'}>
      {applies && <RotateDevice />}
      <div className="orientation-workspace">{children}</div>
    </div>
  );
}
