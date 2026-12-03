import React, { createContext, useContext, useEffect, useState, useCallback, useRef } from 'react';
import { useLocation } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import api from '../api/axios';
import { SERVICE_MESSAGE, validateAuthResponse } from '../api/authResponse';
import SplashScreen from '../components/SplashScreen';

const AuthContext = createContext({});

const PUBLIC_ROUTES = [
  '/',
  '/candidate/login',
  '/candidate/activate',
  '/forgot-password',
  '/reset-password',
];

export const AuthProvider = ({ children }) => {
  const queryClient = useQueryClient();
  const location = useLocation();
  const [user, setUser] = useState(null);
  const [profile, setProfile] = useState(null);
  const [loading, setLoading] = useState(true);
  const [profileLoading, setProfileLoading] = useState(false);
  const [isInitialized, setIsInitialized] = useState(false);
  const fetchInProgress = useRef(false);

  const fetchProfile = useCallback(async () => {
    if (fetchInProgress.current) return;
    
    fetchInProgress.current = true;
    setProfileLoading(true);
    try {
      if (!localStorage.getItem('token')) {
        throw new Error('No token found');
      }
      const response = await api.get('/me');
      const profileData = validateAuthResponse('/me', response.data);
      setProfile(profileData);
      setUser({ email: profileData.email, id: profileData.id });
      return true;
    } catch (error) {
      if (error.message === 'No token found' || (error.response && (error.response.status === 401 || error.response.status === 403))) {
        // User is simply not logged in or session expired
        localStorage.removeItem('token');
        setProfile(null);
        setUser(null);
      } else {
        console.error('Failed to fetch profile');
      }
      return false;
    } finally {
      setProfileLoading(false);
      fetchInProgress.current = false;
    }
  }, []);

  useEffect(() => {
    if (isInitialized) return;

    // Check if the current route is exactly a public route
    const isPublicRoute = PUBLIC_ROUTES.includes(location.pathname);
    const hasToken = !!localStorage.getItem('token');

    if (isPublicRoute && !hasToken) {
      // Don't fetch on public routes if no token exists, finish initialization immediately
      setLoading(false);
      setIsInitialized(true);
      return;
    }

    // On protected routes or if returning with a token, fetch profile with minimum 1200ms splash delay
    const initializeAuth = async () => {
      if (!hasToken) {
        setLoading(false);
        setIsInitialized(true);
        return;
      }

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
    const { token, user: userData } = validateAuthResponse(endpoint, data);
    localStorage.setItem('token', token);
    if (!(await fetchProfile())) {
      localStorage.removeItem('token');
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
      console.error('Logout error', err);
    }
    localStorage.removeItem('token');
    setProfile(null);
    setUser(null);
    queryClient.clear();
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
