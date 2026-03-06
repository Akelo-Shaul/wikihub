// Copyright (c) 2026 WP-FOSS (brian@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useNotifications } from "../context/NotificationsContext";
import { FiBell, FiCheck, FiInfo, FiAlertCircle, FiShield } from "react-icons/fi";

function typeIcon(type) {
  switch (type) {
    case "account_verified":   return <FiCheck className="text-green-500" size={14} />;
    case "password_reset_by_admin": return <FiAlertCircle className="text-orange-500" size={14} />;
    case "org_suspended":      return <FiShield className="text-red-500" size={14} />;
    case "announcement":       return <FiBell className="text-blue-500" size={14} />;
    default:                   return <FiInfo className="text-gray-400" size={14} />;
  }
}

function relativeTime(dateStr) {
  if (!dateStr) return "";
  const diff = Date.now() - new Date(dateStr).getTime();
  const mins = Math.floor(diff / 60000);
  if (mins < 1)  return "just now";
  if (mins < 60) return `${mins}m ago`;
  const hrs = Math.floor(mins / 60);
  if (hrs < 24)  return `${hrs}h ago`;
  return `${Math.floor(hrs / 24)}d ago`;
}

export default function NotificationsPanel({ onClose }) {
  const { notifications, unreadCount, markRead, markAllRead } = useNotifications();

  return (
    <div className="absolute right-0 top-full mt-2 w-80 bg-white rounded-xl shadow-lg border border-gray-200 z-50 overflow-hidden">
      <div className="flex items-center justify-between px-4 py-3 border-b border-gray-100">
        <span className="text-sm font-semibold text-gray-800">Notifications</span>
        {unreadCount > 0 && (
          <button
            onClick={markAllRead}
            className="text-xs text-blue-600 hover:underline"
          >
            Mark all read
          </button>
        )}
      </div>

      <div className="max-h-80 overflow-y-auto divide-y divide-gray-50">
        {notifications.length === 0 ? (
          <p className="px-4 py-6 text-center text-sm text-gray-400">No notifications</p>
        ) : (
          notifications.map((n) => (
            <button
              key={n.id}
              onClick={() => { if (!n.readAt) markRead(n.id); }}
              className={`w-full text-left px-4 py-3 flex gap-3 items-start hover:bg-gray-50 transition-colors ${
                !n.readAt ? "bg-blue-50/40" : ""
              }`}
            >
              <span className="mt-0.5 shrink-0">{typeIcon(n.type)}</span>
              <div className="flex-1 min-w-0">
                <p className={`text-sm leading-snug ${!n.readAt ? "font-medium text-gray-900" : "text-gray-700"}`}>
                  {n.message}
                </p>
                <p className="text-xs text-gray-400 mt-0.5">{relativeTime(n.createdAt)}</p>
              </div>
              {!n.readAt && (
                <span className="mt-1.5 shrink-0 w-2 h-2 rounded-full bg-blue-500" />
              )}
            </button>
          ))
        )}
      </div>
    </div>
  );
}
