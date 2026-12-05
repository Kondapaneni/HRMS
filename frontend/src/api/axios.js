import axios from 'axios';
import toast from 'react-hot-toast';
import { SERVICE_MESSAGE, isAuthEndpoint, validateAuthResponse } from './authResponse';
import { currentSessionEpoch, isCurrentSessionEpoch, publishSessionChange, reportSessionStatus } from './sessionCache.js';

const DEACTIVATED_ACCOUNT_MESSAGE = 'Your account has been deactivated. Please contact your administrator.';
let deactivationRedirectScheduled = false;

export const isNativeApp = false;
export const isIOS = (() => {
  if (typeof window === 'undefined') return false;
  const ua = window.navigator.userAgent || window.navigator.vendor || window.opera || '';
  const platform = window.navigator.platform || '';
  const isApple = (/iPad|iPhone|iPod/i.test(ua) || /iPad|iPhone|iPod/i.test(platform)) && !window.MSStream;
  const isIPadOS = (platform === 'MacIntel' || /Macintosh/i.test(ua)) && window.navigator.maxTouchPoints > 1;
  return Boolean(isApple || isIPadOS);
})();
export const REMOTE_API_URL = import.meta.env.VITE_API_URL || (import.meta.env.VITE_BACKEND_URL ? `${import.meta.env.VITE_BACKEND_URL}/api` : '/api');
export const REMOTE_ORIGIN = import.meta.env.VITE_BACKEND_URL || (typeof window !== 'undefined' ? window.location.origin : '');

export const getAssetUrl = (path) => {
  if (!path) return '';
  if (path.startsWith('http://') || path.startsWith('https://') || path.startsWith('data:')) return path;
  const base = window.location.origin;
  const cleanPath = path.startsWith('/') ? path : `/${path}`;
  return `${base}${cleanPath}`;
};

const api = axios.create({
  baseURL: '/api',
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
  },
});

api.interceptors.request.use((config) => {
  config.headers['X-KaryaHR-Request'] = '1';
  config.karyaSessionEpoch = currentSessionEpoch();
  return config;
}, undefined, { synchronous: true });

// Helper to recursively convert Postgres timestamps to ISO UTC format
const isPostgresTimestamp = (value) => {
  return typeof value === 'string' && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d+)?$/.test(value);
};

const convertDates = (obj) => {
  if (obj === null || obj === undefined || typeof obj !== 'object') {
    return obj;
  }
  
  if (Array.isArray(obj)) {
    for (let i = 0; i < obj.length; i++) {
      if (isPostgresTimestamp(obj[i])) {
        // Postgres returns IST (because we changed DB timezone), so append +05:30
        obj[i] = obj[i].replace(' ', 'T') + '+05:30';
      } else if (typeof obj[i] === 'object') {
        convertDates(obj[i]);
      }
    }
  } else {
    for (const key of Object.keys(obj)) {
      if (isPostgresTimestamp(obj[key])) {
        obj[key] = obj[key].replace(' ', 'T') + '+05:30';
      } else if (typeof obj[key] === 'object') {
        convertDates(obj[key]);
      }
    }
  }
  return obj;
};

api.interceptors.response.use(
  (response) => {
    if (!isCurrentSessionEpoch(response.config.karyaSessionEpoch)) {
      return Promise.reject(new axios.CanceledError('Session changed'));
    }
    validateAuthResponse(response.config?.url, response.data);
    convertDates(response.data);
    if (response.data?.sessionEstablished === true && isAuthEndpoint(response.config?.url)) {
      publishSessionChange();
    } else if (response.config?.url === '/logout') {
      publishSessionChange();
    }
    return response;
  },
  (error) => {
    const config = error.config;
    if (config && !isCurrentSessionEpoch(config.karyaSessionEpoch)) {
      return Promise.reject(new axios.CanceledError('Session changed'));
    }
    const headers = error.response?.headers;
    if (config?.url === '/logout' && error.response?.status === 401) publishSessionChange();
    if (config && config.url !== '/me' && config.url !== '/logout') {
      if (headers?.['x-karyahr-session-invalid'] === '1') {
        reportSessionStatus(config.karyaSessionEpoch, 'invalid');
      } else if (headers?.['x-karyahr-access-changed'] === '1') {
        reportSessionStatus(config.karyaSessionEpoch, 'access');
      }
    }
    if (isAuthEndpoint(error.config?.url) && (!error.response || error.response.status >= 500 ||
        typeof error.response.data?.error !== 'string')) {
      return Promise.reject(new Error(SERVICE_MESSAGE));
    }
    if (error.response && error.response.status === 401) {
      // 401s are expected authentication states. We pass the rejection down 
      // so AuthContext can handle it silently without generic error logging.
      return Promise.reject(error);
    } else if (error.response && error.response.status === 403) {
      if (error.response.data?.error === DEACTIVATED_ACCOUNT_MESSAGE) {
        if (!deactivationRedirectScheduled) {
          deactivationRedirectScheduled = true;
          toast.error(DEACTIVATED_ACCOUNT_MESSAGE, {
            id: 'account-deactivated',
            duration: 5000,
          });
          // The session provider clears identity and routes immediately. Avoid a delayed
          // redirect that could interrupt a newly established session.
        }
      }
    } else if (error.response && error.response.status === 429) {
      // 429 errors are now handled directly by the components to show inline countdowns
    } else {
      // Log unexpected errors (500s, network failures, etc.)
      if (import.meta.env.DEV) console.error('API request failed');
    }
    return Promise.reject(error);
  }
);

export default api;
