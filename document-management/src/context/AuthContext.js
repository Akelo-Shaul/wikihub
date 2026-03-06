// Copyright (c) 2026 WP-FOSS (brian@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { createContext, useContext, useState, useCallback, useEffect } from "react";
import { authApi } from "../services/api";

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [authError, setAuthError] = useState(null);

  const isAuthenticated = user !== null;
  const isOwner = user?.roles?.includes("ROLE_OWNER") ?? false;
  const isAdmin = (user?.roles?.includes("ROLE_ADMIN") || user?.roles?.includes("ROLE_OWNER")) ?? false;
  const isVerified = user?.verified ?? false;

  // Restore session on mount
  useEffect(() => {
    const token = localStorage.getItem("dms_token");
    const saved = localStorage.getItem("dms_user");
    if (token && saved) {
      try {
        setUser(JSON.parse(saved));
      } catch {
        localStorage.removeItem("dms_token");
        localStorage.removeItem("dms_user");
      }
    }
    setLoading(false);
  }, []);

  const loginWithGoogle = useCallback(async (accessToken) => {
    setAuthError(null);
    try {
      const data = await authApi.googleSignin(accessToken);
      if (data.status === "new") {
        return { status: "new", email: data.email, suggestedUsername: data.suggestedUsername };
      }
      if (data.requiresTwoFactor) {
        return { status: "pending_2fa", pendingToken: data.pendingToken };
      }
      localStorage.setItem("dms_token", data.token);
      const userObj = {
        id: data.id,
        username: data.username,
        email: data.email,
        roles: data.roles,
        organizationId: data.organizationId,
        organizationName: data.organizationName,
        orgVerified: data.orgVerified,
        driveConnectedEmail: data.driveConnectedEmail,
        createdAt: data.createdAt ?? null,
      };
      localStorage.setItem("dms_user", JSON.stringify(userObj));
      setUser(userObj);
      return { status: "ok" };
    } catch (err) {
      setAuthError(err.message);
      return { status: "error" };
    }
  }, []);

  const _applySession = useCallback((data) => {
    localStorage.setItem("dms_token", data.token);
    const userObj = {
      id: data.id,
      username: data.username,
      email: data.email,
      roles: data.roles,
      organizationId: data.organizationId,
      organizationName: data.organizationName,
      orgVerified: data.orgVerified,
      driveConnectedEmail: data.driveConnectedEmail,
      forcePasswordChange: data.forcePasswordChange ?? false,
      createdAt: data.createdAt ?? null,
    };
    localStorage.setItem("dms_user", JSON.stringify(userObj));
    setUser(userObj);
  }, []);

  const login = useCallback(async (username, password) => {
    setAuthError(null);
    try {
      const data = await authApi.signin(username, password);
      if (data.requiresTwoFactor) {
        // Return pending token for 2FA step — do NOT store session yet
        return { requiresTwoFactor: true, pendingToken: data.pendingToken };
      }
      _applySession(data);
      return { requiresTwoFactor: false };
    } catch (err) {
      setAuthError(err.message);
      return { requiresTwoFactor: false, error: err.message };
    }
  }, [_applySession]);

  const verifyTwoFactor = useCallback(async (pendingToken, code) => {
    setAuthError(null);
    try {
      const data = await authApi.verifyTwoFactor(pendingToken, code);
      _applySession(data);
      return true;
    } catch (err) {
      setAuthError(err.message);
      return false;
    }
  }, [_applySession]);

  const logout = useCallback(async () => {
    try {
      await authApi.signout();
    } catch {
      // ignore — clear local state regardless
    }
    localStorage.removeItem("dms_token");
    localStorage.removeItem("dms_user");
    setUser(null);
  }, []);

  const updateOrganizationName = useCallback((newName) => {
    setUser((prev) => {
      if (!prev) return prev;
      const updated = { ...prev, organizationName: newName };
      localStorage.setItem("dms_user", JSON.stringify(updated));
      return updated;
    });
  }, []);

  const updateDriveEmail = useCallback((email) => {
    setUser((prev) => {
      if (!prev) return prev;
      const updated = { ...prev, driveConnectedEmail: email || null };
      localStorage.setItem("dms_user", JSON.stringify(updated));
      return updated;
    });
  }, []);

  const updateEmail = useCallback((email) => {
    setUser((prev) => {
      if (!prev) return prev;
      const updated = { ...prev, email };
      localStorage.setItem("dms_user", JSON.stringify(updated));
      return updated;
    });
  }, []);

  const clearForcePasswordChange = useCallback(() => {
    setUser((prev) => {
      if (!prev) return prev;
      const updated = { ...prev, forcePasswordChange: false };
      localStorage.setItem("dms_user", JSON.stringify(updated));
      return updated;
    });
  }, []);

  return (
    <AuthContext.Provider
      value={{ user, isAuthenticated, isAdmin, isOwner, isVerified, loading, authError, login, verifyTwoFactor, loginWithGoogle, logout, updateOrganizationName, updateDriveEmail, updateEmail, clearForcePasswordChange }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used within AuthProvider");
  return ctx;
}
