/** The current login arrow geometry, with inherited colour for links and buttons. */
export default function AuthForwardArrow({ size = 18 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 18 18" fill="none" aria-hidden="true" focusable="false" className="shrink-0">
      <path d="M3 9H14.25M9.75 13.5L14.25 9L9.75 4.5" stroke="currentColor" strokeWidth="1.2375" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
