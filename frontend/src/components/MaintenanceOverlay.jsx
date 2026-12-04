import { useId } from 'react';
import SystemNotice from './SystemNotice';

export default function MaintenanceOverlay({ message }) {
  const titleId = useId();
  return (
    <div className="system-maintenance-overlay">
      <div className="system-maintenance-dialog" role="dialog" aria-modal="true" aria-labelledby={titleId}>
        <SystemNotice status="maintenance" message={message} titleId={titleId} />
      </div>
    </div>
  );
}
