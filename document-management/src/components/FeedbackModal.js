// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useRef, useEffect } from "react";
import Modal from "./Modal";
import { feedbackApi } from "../services/api";
import { FiMessageSquare, FiChevronDown } from "react-icons/fi";

const CATEGORIES = [
  { value: "bug_report",      label: "Bug Report" },
  { value: "feature_request", label: "Feature Request" },
  { value: "general",         label: "General Feedback" },
];

function CategorySelect({ value, onChange }) {
  const [open, setOpen] = useState(false);
  const ref = useRef(null);
  const selected = CATEGORIES.find((c) => c.value === value);

  useEffect(() => {
    function handleClickOutside(e) {
      if (ref.current && !ref.current.contains(e.target)) setOpen(false);
    }
    document.addEventListener("mousedown", handleClickOutside);
    return () => document.removeEventListener("mousedown", handleClickOutside);
  }, []);

  return (
    <div ref={ref} className="relative">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        className="w-full flex items-center justify-between px-3 py-2 text-sm text-gray-700 bg-white border border-gray-300 rounded-lg hover:border-gray-400 transition-colors"
      >
        <span>{selected?.label}</span>
        <FiChevronDown
          size={15}
          className={`text-gray-400 transition-transform duration-150 ${open ? "rotate-180" : ""}`}
        />
      </button>

      {open && (
        <ul className="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg overflow-hidden">
          {CATEGORIES.map((c) => (
            <li key={c.value}>
              <button
                type="button"
                onClick={() => { onChange(c.value); setOpen(false); }}
                className={`w-full text-left px-3 py-2 text-sm transition-colors ${
                  c.value === value
                    ? "bg-blue-50 text-blue-700 font-medium"
                    : "text-gray-700 hover:bg-gray-50"
                }`}
              >
                {c.label}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export default function FeedbackModal({ isOpen, onClose }) {
  const [category, setCategory] = useState("general");
  const [message,  setMessage]  = useState("");
  const [loading,  setLoading]  = useState(false);
  const [error,    setError]    = useState(null);
  const [success,  setSuccess]  = useState(false);

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (!message.trim()) return;
    setLoading(true);
    setError(null);
    try {
      await feedbackApi.submit(category, message.trim());
      setSuccess(true);
      setMessage("");
      setCategory("general");
    } catch (err) {
      setError(err.message || "Failed to send feedback. Please try again.");
    } finally {
      setLoading(false);
    }
  };

  const handleClose = () => {
    setSuccess(false);
    setError(null);
    setMessage("");
    setCategory("general");
    onClose();
  };

  return (
    <Modal isOpen={isOpen} onClose={handleClose} title="Send Feedback" size="sm">
      {success ? (
        <div className="py-6 flex flex-col items-center text-center gap-4">
          <div className="w-14 h-14 rounded-full bg-green-100 flex items-center justify-center">
            <span className="text-2xl">✓</span>
          </div>
          <div>
            <p className="font-semibold text-gray-900">Thank you!</p>
            <p className="text-sm text-gray-500 mt-1">Your feedback has been submitted.</p>
          </div>
          <button
            onClick={handleClose}
            className="px-6 py-2 bg-blue-600 text-white rounded-lg text-sm font-medium hover:bg-blue-700 transition-colors"
          >
            Close
          </button>
        </div>
      ) : (
        <form onSubmit={handleSubmit} className="space-y-4">
          <div className="flex items-start gap-3 p-3 bg-blue-50 rounded-lg">
            <FiMessageSquare className="text-blue-500 mt-0.5 flex-shrink-0" size={18} />
            <p className="text-sm text-blue-700">
              Have a suggestion, found a bug, or just want to share a thought? We'd love to hear from you.
            </p>
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Category</label>
            <CategorySelect value={category} onChange={setCategory} />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Message</label>
            <textarea
              value={message}
              onChange={(e) => setMessage(e.target.value)}
              placeholder="Describe the issue or idea in detail..."
              rows={5}
              maxLength={2000}
              className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none resize-none"
            />
            <p className="text-xs text-gray-400 text-right mt-0.5">{message.length} / 2000</p>
          </div>

          {error && (
            <p className="text-sm text-red-600 bg-red-50 border border-red-100 rounded-lg px-3 py-2">
              {error}
            </p>
          )}

          <div className="flex justify-end gap-2 pt-1">
            <button
              type="button"
              onClick={handleClose}
              className="px-4 py-2 text-sm text-gray-600 hover:text-gray-900 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={loading || !message.trim()}
              className="px-5 py-2 text-sm font-medium bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors"
            >
              {loading ? "Sending…" : "Send Feedback"}
            </button>
          </div>
        </form>
      )}
    </Modal>
  );
}
