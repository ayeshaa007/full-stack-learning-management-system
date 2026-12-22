import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { AuthContext } from './AuthContext';
import { authApi, clearAuthToken, readAuthToken, saveAuthToken } from '../services/authApi';

const AuthProvider = ({ children }) => {
  const [user, setUser] = useState(null);
  const [token, setToken] = useState(() => readAuthToken());
  const [initializing, setInitializing] = useState(() => Boolean(readAuthToken()));

  useEffect(() => {
    const storedToken = readAuthToken();
    if (!storedToken) {
      setInitializing(false);
      return undefined;
    }

    let cancelled = false;

    const restoreUser = async () => {
      try {
        const currentUser = await authApi.me(storedToken);
        if (!cancelled) {
          setUser(currentUser);
          setToken(storedToken);
        }
      } catch {
        if (!cancelled) {
          clearAuthToken();
          setUser(null);
          setToken(null);
        }
      } finally {
        if (!cancelled) setInitializing(false);
      }
    };

    restoreUser();

    return () => {
      cancelled = true;
    };
  }, []);

  const login = useCallback(async ({ email, password }) => {
    const data = await authApi.login({ email, password });
    saveAuthToken(data.token);
    setToken(data.token);
    setUser(data.user);
    return data.user;
  }, []);

  const register = useCallback(async ({ name, email, password, role }) => {
    const data = await authApi.register({ name, email, password, role });
    saveAuthToken(data.token);
    setToken(data.token);
    setUser(data.user);
    return data.user;
  }, []);

  const logout = useCallback(async () => {
    const currentToken = token || readAuthToken();
    try {
      if (currentToken) await authApi.logout(currentToken);
    } catch {
      // Local sign-out must still complete if the network/API rejects logout.
    } finally {
      clearAuthToken();
      setToken(null);
      setUser(null);
    }
  }, [token]);

  const value = useMemo(
    () => ({
      user,
      token,
      initializing,
      isAuthenticated: Boolean(user),
      login,
      register,
      logout,
    }),
    [user, token, initializing, login, register, logout],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
};

export default AuthProvider;
