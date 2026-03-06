// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { createContext, useContext, useState, useEffect } from "react";
import { notificationsApi } from "../services/api";
import { useAuth } from "./AuthContext";

const NotificationsContext = createContext(null);

export function NotificationsProvider({ children }) {
  const { isAuthenticated } = useAuth();
  const [notifications, setNotifications] = useState([]);
  const [announcements, setAnnouncements] = useState([]);
  const [unreadCount, setUnreadCount] = useState(0);

  useEffect(() => {
    if (!isAuthenticated) {
      setNotifications([]);
      setAnnouncements([]);
      setUnreadCount(0);
      return;
    }

    const fetchAll = () => {
      notificationsApi
        .getNotifications()
        .then((res) => {
          setNotifications(res.notifications ?? []);
          setAnnouncements(res.announcements ?? []);
          setUnreadCount(res.unreadCount ?? 0);
        })
        .catch(() => {});
    };

    fetchAll();
    const interval = setInterval(fetchAll, 30000);
    return () => clearInterval(interval);
  }, [isAuthenticated]);

  const markRead = async (id) => {
    await notificationsApi.markRead(id).catch(() => {});
    setNotifications((prev) =>
      prev.map((n) =>
        n.id === id ? { ...n, readAt: new Date().toISOString() } : n
      )
    );
    setUnreadCount((prev) => Math.max(0, prev - 1));
  };

  const markAllRead = async () => {
    await notificationsApi.markAllRead().catch(() => {});
    setNotifications((prev) =>
      prev.map((n) => ({ ...n, readAt: n.readAt ?? new Date().toISOString() }))
    );
    setUnreadCount(0);
  };

  const dismissAnnouncement = async (id) => {
    await notificationsApi.dismissAnnouncement(id).catch(() => {});
    setAnnouncements((prev) => prev.filter((a) => a.id !== id));
  };

  return (
    <NotificationsContext.Provider
      value={{
        notifications,
        announcements,
        unreadCount,
        markRead,
        markAllRead,
        dismissAnnouncement,
      }}
    >
      {children}
    </NotificationsContext.Provider>
  );
}

export function useNotifications() {
  const ctx = useContext(NotificationsContext);
  if (!ctx) throw new Error("useNotifications must be used within NotificationsProvider");
  return ctx;
}
