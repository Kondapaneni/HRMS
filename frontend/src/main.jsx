import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.jsx'
import { retireLegacyWorkers } from './utils/pwaLifecycle.js'
import { installTransientRouteState } from './api/transientRouteState.js'
installTransientRouteState(window.history)
// Preserve the existing no-caching policy without touching unrelated registrations.
if ('serviceWorker' in navigator) {
  void retireLegacyWorkers(navigator.serviceWorker, window.location.origin);
}

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
