// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect } from "react";
import Modal from "./Modal";
import { useCategories } from "../context/CategoryContext";
import { useAuth } from "../context/AuthContext";
import { FiPlus, FiTrash2, FiSearch } from "react-icons/fi";

export default function ArchiveModal({ isOpen, onClose }) {
  const { isAdmin } = useAuth();
  const {
    availableCategories,
    fetchAvailableCategories,
    addExistingCategoryToDashboard,
    deleteCategoryPermanently,
  } = useCategories();

  const [search, setSearch] = useState("");

  useEffect(() => {
    if (isOpen) {
      setSearch("");
      fetchAvailableCategories();
    }
  }, [isOpen, fetchAvailableCategories]);

  const filtered = availableCategories.filter((c) =>
    c.title.toLowerCase().includes(search.toLowerCase())
  );

  const handleAdd = async (id) => {
    try {
      await addExistingCategoryToDashboard(id);
    } catch { }
  };

  const handleDelete = async (cat) => {
    if (!window.confirm(`Permanently delete "${cat.title}" and all its links?`)) return;
    try {
      await deleteCategoryPermanently(cat.id);
    } catch { }
  };

  return (
    <Modal isOpen={isOpen} onClose={onClose} title="Archive" size="lg">
      {/* Search */}
      <div className="relative mb-4">
        <FiSearch
          className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none"
          size={15}
        />
        <input
          type="text"
          placeholder="Search categories..."
          autoFocus
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          className="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
        />
      </div>

      {/* List */}
      <div className="max-h-80 overflow-y-auto divide-y divide-gray-100">
        {filtered.length === 0 ? (
          <p className="text-sm text-gray-400 text-center py-8">
            {availableCategories.length === 0
              ? "All categories are on your dashboard"
              : "No categories match your search"}
          </p>
        ) : (
          filtered.map((cat) => (
            <div
              key={cat.id}
              className="flex items-center justify-between py-2.5 px-1 gap-3"
            >
              <span className="text-sm text-gray-800 truncate">{cat.title}</span>
              <div className="flex items-center gap-1 shrink-0">
                <button
                  onClick={() => handleAdd(cat.id)}
                  className="flex items-center gap-1 px-2.5 py-1.5 text-xs bg-blue-600 text-white rounded-md hover:bg-blue-700 transition-colors"
                >
                  <FiPlus size={13} /> Add to Dashboard
                </button>
                {isAdmin && (
                  <button
                    onClick={() => handleDelete(cat)}
                    className="p-1.5 text-red-400 hover:text-red-600 hover:bg-red-50 rounded-md transition-colors"
                    title="Delete permanently"
                  >
                    <FiTrash2 size={14} />
                  </button>
                )}
              </div>
            </div>
          ))
        )}
      </div>
    </Modal>
  );
}
