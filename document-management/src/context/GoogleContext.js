// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { createContext, useContext, useState, useEffect, useCallback } from "react";
import { useGoogleLogin } from "@react-oauth/google";
import { authApi, adminApi } from "../services/api";
import { useAuth } from "./AuthContext";

const GoogleContext = createContext(null);

export function GoogleProvider({ children }) {
  const { user } = useAuth();

  const [driveConnected,   setDriveConnected]  = useState(false);
  const [driveEmail,       setDriveEmail]       = useState(null);
  const [driveLoading,     setDriveLoading]     = useState(false);
  const [driveError,       setDriveError]       = useState(null);
  const [pendingMismatch,  setPendingMismatch]  = useState(null); // { connectedEmail, dmsEmail, code }
  const [orgFolderId,      setOrgFolderId]      = useState(null);
  const [orgFolderUrl,     setOrgFolderUrl]     = useState(null);
  const [driveSyncPending, setDriveSyncPending] = useState(false);

  // Load Drive status and org folder whenever the user changes
  useEffect(() => {
    if (!user) {
      setDriveConnected(false);
      setDriveEmail(null);
      setOrgFolderId(null);
      setOrgFolderUrl(null);
      return;
    }

    // Drive connection state comes from the auth token response
    setDriveConnected(!!user.driveConnectedEmail);
    setDriveEmail(user.driveConnectedEmail || null);

    if (user.organizationId) {
      adminApi
        .getOrgDriveFolder(user.organizationId)
        .then((res) => {
          setOrgFolderId(res.folderId || null);
          setOrgFolderUrl(res.folderUrl || null);
        })
        .catch(() => {});
    }
  }, [user]);

  // Auth-code flow: browser gets a one-time code, sends to PHP
  // PHP exchanges it for tokens — frontend never sees the tokens
  const triggerDriveConnect = useGoogleLogin({
    flow: "auth-code",
    scope: "https://www.googleapis.com/auth/drive openid email",
    prompt: "consent",
    onSuccess: async ({ code }) => {
      setDriveLoading(true);
      setDriveError(null);
      try {
        const res = await authApi.connectDrive(code);
        if (res.status === "email_mismatch") {
          setPendingMismatch({
            connectedEmail: res.connectedEmail,
            dmsEmail: res.dmsEmail,
            code,
          });
        } else {
          setDriveConnected(true);
          setDriveEmail(res.connectedEmail);
        }
      } catch (err) {
        setDriveError(err.message || "Failed to connect Drive. Please try again.");
      } finally {
        setDriveLoading(false);
      }
    },
    onError: () => {
      setDriveError("Google sign-in was cancelled or failed. Please try again.");
    },
  });

  const confirmMismatch = useCallback(async () => {
    if (!pendingMismatch) return;
    setDriveLoading(true);
    setDriveError(null);
    try {
      const res = await authApi.connectDrive(pendingMismatch.code, true);
      setDriveConnected(true);
      setDriveEmail(res.connectedEmail);
      setPendingMismatch(null);
    } catch (err) {
      setDriveError(err.message || "Connection failed.");
    } finally {
      setDriveLoading(false);
    }
  }, [pendingMismatch]);

  const disconnectDrive = useCallback(async () => {
    try {
      await authApi.disconnectDrive();
    } catch (_) {}
    setDriveConnected(false);
    setDriveEmail(null);
  }, []);

  const updateOrgFolder = useCallback((id, url) => {
    setOrgFolderId(id);
    setOrgFolderUrl(url);
  }, []);

  return (
    <GoogleContext.Provider
      value={{
        driveConnected,
        driveEmail,
        driveLoading,
        driveError,
        setDriveError,
        pendingMismatch,
        setPendingMismatch,
        orgFolderId,
        orgFolderUrl,
        driveSyncPending,
        setDriveSyncPending,
        triggerDriveConnect,
        confirmMismatch,
        disconnectDrive,
        updateOrgFolder,
      }}
    >
      {children}
    </GoogleContext.Provider>
  );
}

export function useGoogle() {
  const ctx = useContext(GoogleContext);
  if (!ctx) throw new Error("useGoogle must be used within GoogleProvider");
  return ctx;
}
