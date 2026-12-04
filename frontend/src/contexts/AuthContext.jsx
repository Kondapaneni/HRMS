import React, { createContext, useContext, useEffect, useState, useCallback, useRef } from 'react';
import { useLocation } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import api from '../api/axios';
import { SERVICE_MESSAGE, validateAuthResponse } from '../api/authResponse';
import SplashScreen from '../components/SplashScreen';
import { warmAuthenticatedRoute } from '../api/routeModules';

const AuthContext = createContext({});

export const AuthProvider = ({ children }) => {
  const queryClient = useQueryClient();
  const location = useLocation();
  const [user, setUser] = useState(null);
  const [profile, setProfile] = useState(null);
  const [loading, setLoading] = useState(true);
  const [profileLoading, setProfileLoading] = useState(false);
  const [isInitialized, setIsInitialized] = useState(false);
  const fetchInProgress = useRef(null);
  const clearLegacyStorage = () => {
    localStorage.removeItem('token');
    localStorage.removeItem('REACT_QUERY_OFFLINE_CACHE');
    for (const key of ['current_loan_lead','current_sale_lead','current_loan_member','current_sale_member']) sessionStorage.removeItem(key);
  };

  const fetchProfile = useCallback(() => {
    if (fetchInProgress.current) return fetchInProgress.current;
    const task = async () => {
    setProfileLoading(true);
    try {
      const response = await api.get('/me');
      const profileData = validateAuthResponse('/me', response.data);
      void warmAuthenticatedRoute(profileData, window.location.pathname);
      setProfile(profileData);
      setUser({ email: profileData.email, id: profileData.id });
      return true;
    } catch (error) {
      if ((error.response && (error.response.status === 401 || error.response.status === 403))) {
        // User is simply not logged in or session expired
        await queryClient.cancelQueries();
        queryClient.clear();
        setProfile(null);
        setUser(null);
      } else {
        console.error('Failed to fetch profile');
      }
      return false;
    } finally {
      setProfileLoading(false);
      fetchInProgress.current = null;
    }
    };
    fetchInProgress.current = task();
    return fetchInProgress.current;
  }, [queryClient]);

  useEffect(() => {
    if (isInitialized) return;

    // Remove legacy browser-stored credentials and recover the HttpOnly session via /me.
    clearLegacyStorage();
    const initializeAuth = async () => {
      const startTime = Date.now();
      
      await fetchProfile();
      
      const elapsed = Date.now() - startTime;
      const minDelay = 1200;
      
      if (elapsed < minDelay) {
        await new Promise(resolve => setTimeout(resolve, minDelay - elapsed));
      }
      
      setLoading(false);
      setIsInitialized(true);
    };

    initializeAuth();
  }, [fetchProfile, isInitialized, location.pathname]);

  const completeSignIn = async (data, endpoint) => {
    const { user: userData } = validateAuthResponse(endpoint, data);
    await queryClient.cancelQueries();
    queryClient.clear();
    if (!(await fetchProfile())) {
      try { await api.post('/logout'); } catch { /* no usable session */ }
      setUser(null);
      setProfile(null);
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
    try {
      await api.post('/logout');
    } catch (err) {
      // Do not claim sign-out if the server could not revoke the HttpOnly session.
      if (err.response?.status !== 401) throw err;
    }
    clearLegacyStorage();
    setProfile(null);
    setUser(null);
    await queryClient.cancelQueries();
    queryClient.clear();
    try { if ('caches' in window) await Promise.all((await caches.keys()).map(key=>caches.delete(key))); } catch { /* Browser cache unavailable */ }
  };

  const value = {
    user,
    profile,
    loading,
    profileLoading,
    isInitialized,
    signIn,
    verifyMfa,
    sendLoginOtp,
    signInWithOtp,
    signOut,
    fetchProfile,
  };

  return (
    <AuthContext.Provider value={value}>
      {loading ? <SplashScreen /> : children}
    </AuthContext.Provider>
  );
};

export const useAuth = () => {
  return useContext(AuthContext);
};
