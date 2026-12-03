import { Smartphone, RotateCw } from 'lucide-react';

export default function RotateDevice() {
  return (
    <main className="rotate-device-page" aria-labelledby="rotate-device-title">
      <div className="rotate-device-content">
        <div className="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-[var(--brand-tint)] text-[var(--brand-deep)]" aria-hidden="true">
          <Smartphone size={32} strokeWidth={1.8} />
          <RotateCw size={17} strokeWidth={1.8} className="ml-[-5px] mt-[-24px]" />
        </div>
        <div className="min-w-0">
          <p className="mb-1 text-xs font-semibold tracking-wide text-[var(--muted)]">KaryaHR</p>
          <h1 id="rotate-device-title" className="text-xl font-semibold leading-tight text-[var(--text)] sm:text-2xl">Rotate your device</h1>
          <p className="mt-2 text-sm leading-relaxed text-[var(--muted)]">Please turn your device upright to continue using KaryaHR.</p>
          <p className="mt-3 text-xs font-medium text-[var(--brand-deep)]">Your workspace resumes automatically.</p>
        </div>
      </div>
    </main>
  );
}
