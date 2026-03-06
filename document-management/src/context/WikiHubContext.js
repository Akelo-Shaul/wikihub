// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { createContext, useContext, useState, useCallback } from "react";
import { authApi, wikiHubApi } from "../services/api";
import { useAuth } from "./AuthContext";

const WikiHubContext = createContext(null);

export function WikiHubProvider({ children }) {
    const { isAdmin } = useAuth();
    const [syncing, setSyncing] = useState(false);
    const [error, setError] = useState(null);

    const linkGoogle = useCallback(async (authCode) => {
        setError(null);
        const res = await authApi.googleLink(null, authCode);
        return res?.email || true; // return email string so callers can update state
    }, []);

    const setupDrive = useCallback(async () => {
        if (!isAdmin) return;
        setSyncing(true);
        setError(null);
        try {
            await wikiHubApi.setup();
            return true;
        } catch (err) {
            setError(err.message);
            return false;
        } finally {
            setSyncing(false);
        }
    }, [isAdmin]);

    const syncCategory = useCallback(async (categoryId) => {
        if (!isAdmin) return;
        try {
            await wikiHubApi.syncCategory(categoryId);
            return true;
        } catch (err) {
            console.error("Sync category failed:", err);
            return false;
        }
    }, [isAdmin]);

    return (
        <WikiHubContext.Provider value={{ syncing, error, linkGoogle, setupDrive, syncCategory }}>
            {children}
        </WikiHubContext.Provider>
    );
}

export function useWikiHub() {
    const ctx = useContext(WikiHubContext);
    if (!ctx) throw new Error("useWikiHub must be used within WikiHubProvider");
    return ctx;
}
