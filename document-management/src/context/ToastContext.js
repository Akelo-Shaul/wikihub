// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { createContext, useContext, useState, useCallback, useRef } from "react";
import { FiX, FiAlertCircle, FiCheckCircle, FiInfo } from "react-icons/fi";

const ToastContext = createContext(null);

let toastIdCounter = 0;

const TYPE_STYLES = {
  error:   "bg-red-600 text-white",
  success: "bg-green-600 text-white",
  info:    "bg-gray-800 text-white",
};

const TYPE_ICONS = {
  error:   FiAlertCircle,
  success: FiCheckCircle,
  info:    FiInfo,
};

function ToastItem({ toast, onDismiss }) {
  const Icon = TYPE_ICONS[toast.type] ?? FiInfo;
  return (
    <div
      role="alert"
      className={`toast-animate flex items-start gap-2 px-4 py-3 rounded-lg shadow-lg w-80 text-sm leading-snug ${TYPE_STYLES[toast.type]}`}
    >
      <Icon size={15} className="shrink-0 mt-0.5" />
      <span className="flex-1">{toast.message}</span>
      <button
        onClick={() => onDismiss(toast.id)}
        className="ml-1 opacity-70 hover:opacity-100 transition-opacity"
        aria-label="Dismiss"
      >
        <FiX size={14} />
      </button>
    </div>
  );
}

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);
  const timers = useRef({});

  const dismiss = useCallback((id) => {
    clearTimeout(timers.current[id]);
    delete timers.current[id];
    setToasts((prev) => prev.filter((t) => t.id !== id));
  }, []);

  const addToast = useCallback(
    (message, type = "error", duration = 5000) => {
      const id = ++toastIdCounter;
      // Keep at most 5 toasts visible
      setToasts((prev) => [...prev.slice(-4), { id, message, type }]);
      timers.current[id] = setTimeout(() => dismiss(id), duration);
    },
    [dismiss]
  );

  return (
    <ToastContext.Provider value={{ addToast, showToast: addToast }}>
      {children}
      <div
        className="fixed bottom-4 right-4 z-[9999] flex flex-col gap-2 pointer-events-none"
        aria-live="polite"
      >
        {toasts.map((t) => (
          <div key={t.id} className="pointer-events-auto">
            <ToastItem toast={t} onDismiss={dismiss} />
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  );
}

export function useToast() {
  const ctx = useContext(ToastContext);
  if (!ctx) throw new Error("useToast must be used within ToastProvider");
  return ctx;
}
