import { useEffect, useState } from 'react';
import { useReducedMotion } from 'framer-motion';

// Existing promotional content: illustrative only, never organizational data.
const carouselSlides = [
  {
    id: 'workforce',
    cardTitle: 'Workforce Hub',
    cardSubtitle: '248 Active Staff',
    cardBadge: 'People Ops',
    cardProgress: '96%',
    headline: 'Make your work easier and organized with KaryaHR',
    description: 'Streamline team directories, organizational hierarchy, and employee onboarding.',
    themeAccent: '#10B981',
  },
  {
    id: 'attendance',
    cardTitle: 'Smart Attendance',
    cardSubtitle: 'Shift Geofenced',
    cardBadge: 'Live Verified',
    cardProgress: '98%',
    headline: 'Automated attendance & real-time shift verification',
    description: 'Geofenced check-ins, automated leave approvals, and dynamic shift roster tracking.',
    themeAccent: '#0D9488',
  },
  {
    id: 'payroll',
    cardTitle: 'Payroll Engine',
    cardSubtitle: 'Disbursements Ready',
    cardBadge: 'Compliant',
    cardProgress: '100%',
    headline: 'Frictionless payroll processing & tax compliance',
    description: 'Automated salary disbursements, tax deductions, and verified employee pay slips.',
    themeAccent: '#5B86C2',
  },
];

export default function AuthSideCarousel({ system = false }) {
  const [activeSlide, setActiveSlide] = useState(0);
  const [hovered, setHovered] = useState(false);
  const [focused, setFocused] = useState(false);
  const [visible, setVisible] = useState(() => !document.hidden);
  const reducedMotion = useReducedMotion();

  useEffect(() => {
    const update = () => setVisible(!document.hidden);
    document.addEventListener('visibilitychange', update);
    return () => document.removeEventListener('visibilitychange', update);
  }, []);

  useEffect(() => {
    if (hovered || focused || reducedMotion || !visible) return undefined;
    const interval = window.setInterval(() => {
      setActiveSlide(previous => (previous + 1) % carouselSlides.length);
    }, 5000);
    return () => window.clearInterval(interval);
  }, [hovered, focused, reducedMotion, visible, activeSlide]);

  const slide = carouselSlides[activeSlide];
  return (
    <section className="auth-brand-panel" aria-label="KaryaHR features" aria-roledescription="carousel"
      onMouseEnter={() => setHovered(true)} onMouseLeave={() => setHovered(false)}
      onFocusCapture={() => setFocused(true)}
      onBlurCapture={event => { if (!event.currentTarget.contains(event.relatedTarget)) setFocused(false); }}>
      <div className="auth-illustration-stage" aria-hidden="true">
        <div className="auth-character">
          <svg 
                viewBox="0 0 240 230" 
                fill="none" 
                xmlns="http://www.w3.org/2000/svg"
              >
                {/* Floating Green Aura Loops */}
                <path 
                  d="M 50 110 C 25 50, 100 10, 120 45 C 140 10, 215 50, 190 110" 
                  stroke="#86EFAC" 
                  strokeWidth="3.5" 
                  strokeLinecap="round" 
                  fill="none" 
                  strokeDasharray="4 2"
                />
                <path 
                  d="M 45 105 C 15 45, 100 5, 120 40 C 140 5, 225 45, 195 105" 
                  stroke="#A7F3D0" 
                  strokeWidth="2" 
                  strokeLinecap="round" 
                  fill="none" 
                />

                {/* Hair Back */}
                <ellipse cx="120" cy="95" rx="22" ry="24" fill="#1F2937" />
                {/* Neck */}
                <path d="M114 105 L114 120 L126 120 L126 105 Z" fill="#FCD34D" stroke="#1F2937" strokeWidth="2" />
                {/* Face */}
                <ellipse cx="120" cy="92" rx="16" ry="17" fill="#FDE68A" stroke="#1F2937" strokeWidth="2" />

                {/* Hair Front with Center Part */}
                <path d="M104 88 C104 74 136 74 136 88 C136 88 126 82 120 84 C114 82 104 88 104 88 Z" fill="#1F2937" stroke="#1F2937" strokeWidth="1.5" />
                <path d="M104 88 C104 98 107 106 107 106 C107 106 110 94 113 90 Z" fill="#1F2937" />
                <path d="M136 88 C136 98 133 106 133 106 C133 106 130 94 127 90 Z" fill="#1F2937" />

                {/* Serene Closed Eyes */}
                <path d="M111 92 Q114 94 116 92" stroke="#1F2937" strokeWidth="1.8" strokeLinecap="round" fill="none" />
                <path d="M124 92 Q126 94 129 92" stroke="#1F2937" strokeWidth="1.8" strokeLinecap="round" fill="none" />
                {/* Smile */}
                <path d="M117 99 Q120 102 123 99" stroke="#1F2937" strokeWidth="1.8" strokeLinecap="round" fill="none" />

                {/* Green Sweater Body */}
                <path 
                  d="M 96 122 C 84 126, 75 140, 78 178 L 162 178 C 165 140, 156 126, 144 122 Z" 
                  fill="#9FE1B8" 
                  stroke="#1F2937" 
                  strokeWidth="2.5" 
                  strokeLinejoin="round"
                />
                <path d="M110 120 C110 126 130 126 130 120" stroke="#1F2937" strokeWidth="2.5" fill="none" />

                {/* White Heart on Sweater */}
                <path 
                  d="M 120 148 C 120 148, 110 141, 110 134 C 110 129, 115 127, 120 131 C 125 127, 130 129, 130 134 C 130 141, 120 148, 120 148 Z" 
                  fill="none" 
                  stroke="#FFFFFF" 
                  strokeWidth="2.5" 
                  strokeLinejoin="round" 
                />

                {/* Arms in Mudra */}
                <path 
                  d="M 85 130 C 65 145, 55 175, 66 186 C 72 192, 85 186, 96 172" 
                  stroke="#1F2937" 
                  strokeWidth="2.5" 
                  fill="#9FE1B8" 
                  strokeLinejoin="round" 
                />
                <circle cx="68" cy="188" r="5" fill="#FDE68A" stroke="#1F2937" strokeWidth="2" />
                <path d="M65 184 Q62 188 66 191" stroke="#1F2937" strokeWidth="2" fill="none" />

                <path 
                  d="M 155 130 C 175 145, 185 175, 174 186 C 168 192, 155 186, 144 172" 
                  stroke="#1F2937" 
                  strokeWidth="2.5" 
                  fill="#9FE1B8" 
                  strokeLinejoin="round" 
                />
                <circle cx="172" cy="188" r="5" fill="#FDE68A" stroke="#1F2937" strokeWidth="2" />
                <path d="M175 184 Q178 188 174 191" stroke="#1F2937" strokeWidth="2" fill="none" />

                {/* White Trousers / Crossed Legs */}
                <path 
                  d="M 80 178 C 65 182, 45 200, 75 210 C 98 218, 120 205, 120 195" 
                  fill="#FFFFFF" 
                  stroke="#1F2937" 
                  strokeWidth="2.5" 
                  strokeLinejoin="round" 
                />
                <path 
                  d="M 160 178 C 175 182, 195 200, 165 210 C 142 218, 120 205, 120 195" 
                  fill="#FFFFFF" 
                  stroke="#1F2937" 
                  strokeWidth="2.5" 
                  strokeLinejoin="round" 
                />
                {/* Bare Feet */}
                <ellipse cx="100" cy="206" rx="6" ry="4" fill="#FDE68A" stroke="#1F2937" strokeWidth="1.8" />
                <ellipse cx="140" cy="206" rx="6" ry="4" fill="#FDE68A" stroke="#1F2937" strokeWidth="1.8" />
              </svg>
        </div>
        <div className="auth-floating-card" key={slide.id}>
          <div className="auth-floating-heading">
            <h3>{slide.cardTitle}</h3>
            <p>{slide.cardSubtitle}</p>
          </div>
          <div className="auth-floating-meta">
            <span className="auth-floating-badge">{slide.cardBadge}</span>
            <div className="auth-progress-ring">
              <svg viewBox="0 0 36 36" aria-hidden="true">
                <circle cx="18" cy="18" r="15.9155" fill="none" stroke="#e0e5e0" strokeWidth="3.5" />
                <circle cx="18" cy="18" r="15.9155" fill="none" stroke={slide.themeAccent} strokeWidth="3.5"
                  strokeLinecap="round" pathLength="100" strokeDasharray={`${parseInt(slide.cardProgress, 10)} 100`} transform="rotate(-90 18 18)" />
              </svg>
              <span>{slide.cardProgress}</span>
            </div>
          </div>
        </div>
      </div>
      <div className="auth-carousel-pagination" role="group" aria-label="Choose feature illustration">
        {carouselSlides.map((item, index) => (
          <button key={item.id} type="button" className="auth-carousel-dot"
            aria-label={`Go to ${item.cardTitle}`} aria-pressed={index === activeSlide}
            onClick={() => setActiveSlide(index)}><span /></button>
        ))}
      </div>
      {system && <p className="system-carousel-title">{slide.cardTitle}</p>}
      <div className="auth-carousel-copy" aria-live="off">
        {carouselSlides.map((item, index) => (
          <div key={item.id} className="auth-carousel-slide-copy" aria-hidden={index !== activeSlide}
            data-active={index === activeSlide ? 'true' : 'false'}>
            <h2>{item.headline}</h2><p>{item.description}</p>
          </div>
        ))}
      </div>
    </section>
  );
}
