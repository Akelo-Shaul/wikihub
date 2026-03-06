// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect } from "react";
import { adminApi, linkApi } from "../services/api";
import Modal from "./Modal";
import { FiLoader, FiTrash2, FiExternalLink } from "react-icons/fi";

export default function DuplicateLinksModal({ isOpen, onClose }) {
  const [groups, setGroups] = useState([]);
  const [loading, setLoading] = useState(false);
  const [removing, setRemoving] = useState({});
  const [error, setError] = useState(null);

  useEffect(() => {
    if (!isOpen) return;
    setLoading(true);
    setError(null);
    adminApi
      .getDuplicateLinks()
      .then(setGroups)
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, [isOpen]);

  const removeExtras = async (group) => {
    const extras = group.links.slice(1); // keep first, delete the rest
    setRemoving((prev) => ({ ...prev, [group.url]: true }));
    try {
      for (const link of extras) {
        await linkApi.deleteLink(link.id);
      }
      setGroups((prev) => prev.filter((g) => g.url !== group.url));
    } catch (err) {
      setError(err.message);
    } finally {
      setRemoving((prev) => ({ ...prev, [group.url]: false }));
    }
  };

  return (
    <Modal isOpen={isOpen} onClose={onClose} title="Duplicate Links">
      {loading ? (
        <div className="flex items-center justify-center py-8">
          <FiLoader className="animate-spin text-blue-600" size={24} />
        </div>
      ) : (
        <>
          {error && (
            <p className="mb-3 text-sm text-red-600 bg-red-50 rounded-lg px-3 py-2">{error}</p>
          )}
          {groups.length === 0 ? (
            <p className="text-center text-sm text-gray-500 py-6">No duplicate links found.</p>
          ) : (
            <div className="space-y-4 max-h-96 overflow-y-auto">
              {groups.map((group) => (
                <div key={group.url} className="border border-gray-200 rounded-lg overflow-hidden">
                  <div className="flex items-center justify-between gap-2 px-3 py-2 bg-gray-50">
                    <div className="flex items-center gap-2 min-w-0">
                      <a
                        href={group.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="text-xs text-blue-600 hover:underline truncate"
                      >
                        {group.url}
                      </a>
                      <FiExternalLink size={12} className="text-gray-400 shrink-0" />
                    </div>
                    <span className="text-xs font-medium text-red-600 shrink-0">
                      {group.count}×
                    </span>
                  </div>
                  <div className="divide-y divide-gray-100">
                    {group.links.map((link, i) => (
                      <div
                        key={link.id}
                        className="flex items-center gap-2 px-3 py-2 text-sm text-gray-700"
                      >
                        {i === 0 && (
                          <span className="text-xs bg-green-100 text-green-700 px-1.5 py-0.5 rounded font-medium">
                            keep
                          </span>
                        )}
                        <span className="flex-1">{link.title}</span>
                        <span className="text-xs text-gray-400">{link.categoryTitle}</span>
                      </div>
                    ))}
                  </div>
                  <div className="px-3 py-2 border-t border-gray-100">
                    <button
                      onClick={() => removeExtras(group)}
                      disabled={removing[group.url]}
                      className="flex items-center gap-1.5 text-xs text-red-600 hover:text-red-700 disabled:opacity-50"
                    >
                      <FiTrash2 size={12} />
                      {removing[group.url] ? "Removing…" : `Remove ${group.count - 1} duplicate${group.count - 1 > 1 ? "s" : ""}`}
                    </button>
                  </div>
                </div>
              ))}
            </div>
          )}
          <div className="flex justify-end mt-4">
            <button
              onClick={onClose}
              className="px-4 py-2 text-sm rounded-lg border border-gray-200 hover:bg-gray-50"
            >
              Close
            </button>
          </div>
        </>
      )}
    </Modal>
  );
}
