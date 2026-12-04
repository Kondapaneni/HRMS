import { Link } from 'react-router-dom';
import './system-pages.css';

const notices = {
  offline: { badge: 'CONNECTION LOST', title: 'You are offline', description: 'Check your internet connection or Wi-Fi settings to continue using KaryaHR.', action: 'Try again', hint: 'Check your connection, then try again.' },
  404: { code: '404', title: 'Page not found', description: 'The page or workspace resource may have been moved, renamed or is temporarily inaccessible.', action: 'Return to workspace', hint: 'Need help? Contact HR Admin', to: '/' },
  401: { code: '401', title: 'Sign in required', description: 'Your session may have expired. Sign in again to continue to your workspace.', action: 'Sign in', hint: 'Need help? Contact HR Admin', to: '/login' },
  403: { code: '403', title: 'Access denied', description: 'You do not have permission to access this page. Contact HR Admin if you need access.', action: 'Return to workspace', hint: 'Contact HR Admin', to: '/' },
  500: { code: '500', title: 'Something went wrong', description: 'KaryaHR could not complete your request. Please try again in a moment.', action: 'Try again', hint: 'If the issue continues, contact HR Admin.' },
  503: { code: '503', title: 'Service unavailable', description: 'KaryaHR is temporarily unavailable. Please try again shortly.', action: 'Try again', hint: 'If the issue continues, contact HR Admin.' },
  maintenance: { badge: 'MAINTENANCE', title: 'Scheduled maintenance', description: 'KaryaHR is undergoing scheduled maintenance. Please check back shortly.', action: 'Check again / Refresh', hint: 'Thank you for your patience.' },
};

export default function SystemNotice({ status, message, onAction, busy = false, actionLabel, hint, titleId }) {
  const notice = notices[status];
  return (
    <div className="system-notice" data-system-status={status}>
      <p className="system-brand">KaryaHR</p>
      {notice.code && <p className="system-code" aria-hidden="true">{notice.code}</p>}
      {notice.badge && <p className="system-status-label">{notice.badge}</p>}
      <div className="system-message">
        <h1 id={titleId}>{notice.title}</h1>
        <p>{message || notice.description}</p>
      </div>
      {notice.to && !onAction ? (
        <Link className="system-action" to={notice.to}>{notice.action}</Link>
      ) : (
        <button className="system-action" type="button" disabled={busy} onClick={onAction || (() => window.location.reload())}>
          {busy ? 'Checking connection...' : actionLabel || notice.action}
        </button>
      )}
      <p className={`system-hint${notice.code ? ' system-hint--green' : ''}`}>{hint || notice.hint}</p>
    </div>
  );
}
