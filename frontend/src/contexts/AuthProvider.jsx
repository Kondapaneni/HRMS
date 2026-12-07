import { useEffect, useState, useCallback, useRef, useMemo } from 'react';
import { QueryClientProvider } from '@tanstack/react-query';
import { PersistQueryClientProvider } from '@tanstack/react-query-persist-client';
import { createScopedPersistence, clearPersistedQueryCache } from '../api/queryPersistence.js';
import api from '../api/axios';
import { SERVICE_MESSAGE, validateAuthResponse } from '../api/authResponse';
import { createQueryClient } from '../api/queryClient';
import { activatePrivateImageCache, clearPrivateImageCache } from '../api/privateImageCache.js';
import {
  advanceSessionEpoch, currentSessionEpoch, isCurrentSessionEpoch, retireSessionClient,
  sessionScope, sessionDeadline, subscribeSessionStatus, SESSION_CHANGE_KEY, SESSION_RECHECK_MS,
} from '../api/sessionCache.js';
import SplashScreen from '../components/SplashScreen';
import { warmAuthenticatedRoute } from '../api/routeModules';
import { AuthContext } from './authContextValue.js';

function clearLegacyStorage() {
  localStorage.removeItem('token');
  localStorage.removeItem('REACT_QUERY_OFFLINE_CACHE');
  for (const key of ['current_loan_lead','current_sale_lead','current_loan_member','current_sale_member']) {
    sessionStorage.removeItem(key);
  }
}

export const AuthProvider = ({ children }) => {
  const [session, setSession] = useState(() => ({ client: createQueryClient(), epoch: currentSessionEpoch() }));
  const clientRef = useRef(session.client);
  const identityRef = useRef(null);
  const fetchInProgress = useRef(null);
  const [user, setUser] = useState(null);
  const [profile, setProfile] = useState(null);
  const [loading, setLoading] = useState(true);
  const [profileLoading, setProfileLoading] = useState(false);
  const [isInitialized, setIsInitialized] = useState(false);
  const [expiresAt, setExpiresAt] = useState(0);

  const rotateCache = useCallback(() => {
    const epoch = advanceSessionEpoch();
    clearPrivateImageCache();
    fetchInProgress.current = null;
    retireSessionClient(clientRef.current);
    const client = createQueryClient();
    clientRef.current = client;
    setSession({ client, epoch });
    setProfileLoading(false);
  }, []);

  const clearIdentity = useCallback(() => {
    identityRef.current = null;
    clearPersistedQueryCache();
    rotateCache();
    clearLegacyStorage();
    setProfile(null);
    setUser(null);
    setExpiresAt(0);
  }, [rotateCache]);

  const fetchProfile = useCallback(() => {
    if (fetchInProgress.current) return fetchInProgress.current.promise;
    const epoch = currentSessionEpoch();
    const startedAt = Date.now();
    const request = { promise: null };
    fetchInProgress.current = request;
    request.promise = (async () => {
      setProfileLoading(true);
      try {
        const response = await api.get('/me', { timeout: 15000 });
        if (!isCurrentSessionEpoch(epoch)) return false;
        const next = validateAuthResponse('/me', response.data);
        const deadline = sessionDeadline(next, startedAt);
        if (deadline <= Date.now()) {
          clearIdentity();
          return false;
        }
        const scope = sessionScope(next);
        if (identityRef.current !== null && identityRef.current !== scope) {
          clearPersistedQueryCache();
          rotateCache();
        }
        identityRef.current = scope;
        activatePrivateImageCache(scope);
        setExpiresAt(deadline);
        void warmAuthenticatedRoute(next, window.location.pathname);
        // Periodic /me checks must not reset form state on unchanged identity.
        // Expiry metadata is tracked independently in expiresAt.
        const { sessionRemainingSeconds: remaining, ...displayProfile } = next;
        void remaining;
        setProfile(previous => JSON.stringify(previous) === JSON.stringify(displayProfile) ? previous : displayProfile);
        setUser(previous => previous?.id === next.id && previous?.email === next.email
          ? previous : { email: next.email, id: next.id });
        return true;
      } catch (error) {
        if (!isCurrentSessionEpoch(epoch)) return false;
        if ([401, 403, 404].includes(error.response?.status)) {
          if (identityRef.current !== null) clearIdentity();
          else {
            clearPersistedQueryCache();
            clearPrivateImageCache();
            setProfile(null);
            setUser(null);
          }
        } else {
          console.error('Failed to fetch profile');
        }
        return false;
      } finally {
        if (fetchInProgress.current === request) {
          setProfileLoading(false);
          fetchInProgress.current = null;
        }
      }
    })();
    return request.promise;
  }, [clearIdentity, rotateCache]);

  useEffect(() => {
    let active = true;
    clearLegacyStorage();
    const initializeAuth = async () => {
      const startTime = Date.now();
      await fetchProfile();
      // Let the full two-second splash finish without delaying the profile request.
      const delay = 2000 - (Date.now() - startTime);
      if (delay > 0) await new Promise(resolve => setTimeout(resolve, delay));
      if (active) {
        setLoading(false);
        setIsInitialized(true);
      }
    };
    void initializeAuth();
    return () => { active = false; };
  }, [fetchProfile]);

  useEffect(() => {
    const refresh = () => {
      if (identityRef.current !== null && document.visibilityState !== 'hidden') void fetchProfile();
    };
    const onStatus = kind => {
      if (identityRef.current === null) return;
      if (kind === 'invalid') clearIdentity();
      else void fetchProfile();
    };
    const onStorage = event => {
      if (event.key !== SESSION_CHANGE_KEY) return;
      // Never retain data from a previous cookie, even if the new account has the same role.
      setLoading(true);
      clearIdentity();
      const epoch = currentSessionEpoch();
      void fetchProfile().finally(() => {
        if (isCurrentSessionEpoch(epoch) || identityRef.current === null && fetchInProgress.current === null) setLoading(false);
      });
    };
    const unsubscribe = subscribeSessionStatus(onStatus);
    const timer = setInterval(refresh, SESSION_RECHECK_MS);
    document.addEventListener('visibilitychange', refresh);
    window.addEventListener('focus', refresh);
    window.addEventListener('online', refresh);
    window.addEventListener('storage', onStorage);
    return () => {
      unsubscribe();
      clearInterval(timer);
      document.removeEventListener('visibilitychange', refresh);
      window.removeEventListener('focus', refresh);
      window.removeEventListener('online', refresh);
      window.removeEventListener('storage', onStorage);
    };
  }, [clearIdentity, fetchProfile]);

  useEffect(() => {
    if (!expiresAt) return;
    const expire = () => {
      if (Date.now() < expiresAt || identityRef.current === null) return;
      clearIdentity();
    };
    const timer = setTimeout(expire, Math.max(0, expiresAt - Date.now()));
    // Timers in a background PWA/tab may be throttled.
    document.addEventListener('visibilitychange', expire);
    window.addEventListener('focus', expire);
    return () => {
      clearTimeout(timer);
      document.removeEventListener('visibilitychange', expire);
      window.removeEventListener('focus', expire);
    };
  }, [clearIdentity, expiresAt]);

  // Rotate the query client before reading the new identity, but keep the guest
  // login form mounted until /me has resolved. The authenticated subtree is
  // still keyed by epoch, so account/permission changes discard private UI state.
  const completeSignIn = async (data, endpoint) => {
    const { user: userData } = validateAuthResponse(endpoint, data);
    clearIdentity();
    const epoch = currentSessionEpoch();
    if (!(await fetchProfile())) {
      // A delayed sign-in completion must not revoke a replacement session.
      if (isCurrentSessionEpoch(epoch)) {
        try { await api.post('/logout'); } catch { /* no usable session */ }
        if (isCurrentSessionEpoch(epoch)) clearIdentity();
      }
      throw new Error(SERVICE_MESSAGE);
    }
    return userData;
  };

  const signIn = async (email, password) => {
    const response = await api.post('/login', { email, password });
    validateAuthResponse('/login', response.data);
    if (response.data?.mfaRequired === true) {
      return {
        mfaRequired: true,
        mfaToken: response.data.mfaToken,
        email: response.data.email,
      };
    }
    return completeSignIn(response.data, '/login');
  };

  const verifyMfa = async (mfaToken, code, isBackupCode = false) => {
    const response = await api.post('/auth/mfa/verify', { mfaToken, code, isBackupCode });
    return completeSignIn(response.data, '/auth/mfa/verify');
  };

  const sendLoginOtp = async (email) => {
    const response = await api.post('/auth/otp/send', { email });
    return response.data;
  };

  const signInWithOtp = async (email, otp) => {
    const response = await api.post('/auth/otp/verify', { email, otp });
    validateAuthResponse('/auth/otp/verify', response.data);
    if (response.data?.mfaRequired === true) return { mfaRequired: true, mfaToken: response.data.mfaToken, email: response.data.email };
    return completeSignIn(response.data, '/auth/otp/verify');
  };

  const signOut = async () => {
    const epoch = currentSessionEpoch();
    try {
      await api.post('/logout');
    } catch (err) {
      // Do not claim sign-out if the server could not revoke the HttpOnly session.
      if (err.response?.status !== 401) throw err;
    }
    if (!isCurrentSessionEpoch(epoch)) return;
    clearIdentity();
    try { if ('caches' in window) await Promise.all((await caches.keys()).map(key=>caches.delete(key))); } catch { /* Browser cache unavailable */ }
  };

  const value = {
    user, profile, loading, profileLoading, isInitialized,
    signIn, verifyMfa, sendLoginOtp, signInWithOtp, signOut, fetchProfile,
  };

  const verifiedScope = profile?.sessionCacheScope;
  // Every identity or access-scope replacement advances the epoch before a
  // new client is installed. Guard delayed writes without reading a ref in render.
  const persistence = useMemo(() => createScopedPersistence(verifiedScope, () =>
    isCurrentSessionEpoch(session.epoch)
  ), [verifiedScope, session.epoch]);

  return (
    <AuthContext.Provider value={value}>
      {user && persistence ? (
        <PersistQueryClientProvider key={session.epoch} client={session.client} persistOptions={persistence}>
          {loading ? <SplashScreen /> : children}
        </PersistQueryClientProvider>
      ) : (
        <QueryClientProvider key={user ? session.epoch : 'guest'} client={session.client}>
          {loading ? <SplashScreen /> : children}
        </QueryClientProvider>
      )}
    </AuthContext.Provider>
  );
};
