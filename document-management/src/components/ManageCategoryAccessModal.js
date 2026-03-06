// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect } from "react";
import { categoryApi, rolesApi } from "../services/api";
import Modal from "./Modal";
import { FiLoader, FiAlertTriangle } from "react-icons/fi";


export default function ManageCategoryAccessModal({ categoryId, isOpen, onClose, onSaved }) {
  const [roles, setRoles] = useState([]);
  const [grantedNames, setGrantedNames] = useState(new Set());
  const [loading, setLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);

  useEffect(() => {
    if (!isOpen || !categoryId) return;
    setLoading(true);
    setError(null);
    Promise.all([
      rolesApi.getRoles(),
      categoryApi.getAccess(categoryId),
    ])
      .then(([customRoles, access]) => {
        setRoles(customRoles ?? []);
        setGrantedNames(new Set(access.grantedRoles ?? []));
      })
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, [isOpen, categoryId]);

  const toggle = (name) => {
    setGrantedNames((prev) => {
      const next = new Set(prev);
      next.has(name) ? next.delete(name) : next.add(name);
      return next;
    });
  };

  const handleSave = async () => {
    setSaving(true);
    // If no roles are selected, revert the category to public
    const visibility = grantedNames.size > 0 ? "restricted" : "public";
    try {
      await categoryApi.setAccess(categoryId, {
        visibility,
        roleNames: [...grantedNames],
      });
      onSaved?.();
      onClose();
    } catch (err) {
      setError(err.message);
    } finally {
      setSaving(false);
    }
  };

  const allRoles = [
    { label: "Admins only (ROLE_ADMIN)", value: "ROLE_ADMIN" },
    ...roles.map((r) => ({ label: r.name, value: r.name })),
  ];

  return (
    <Modal isOpen={isOpen} onClose={onClose} title="Manage Category Access">
      {loading ? (
        <div className="flex items-center justify-center py-8">
          <FiLoader className="animate-spin text-blue-600" size={24} />
        </div>
      ) : (
        <>
          {error && (
            <p className="mb-3 text-sm text-red-600 bg-red-50 rounded-lg px-3 py-2">{error}</p>
          )}
          <p className="text-sm text-gray-500 mb-3">
            Select which roles can view this category. Check <strong>Admins only</strong> to hide from all regular users. Unchecking all roles will make it <strong>public</strong> again.
          </p>
          <div className="max-h-64 overflow-y-auto space-y-1 border border-gray-100 rounded-lg p-2">
            {allRoles.length === 0 ? (
              <p className="text-sm text-gray-400 text-center py-4">No roles found. Create custom roles first.</p>
            ) : (
              allRoles.map((r) => (
                <label
                  key={r.value}
                  className="flex items-center gap-3 px-2 py-2 rounded-lg hover:bg-gray-50 cursor-pointer"
                >
                  <input
                    type="checkbox"
                    checked={grantedNames.has(r.value)}
                    onChange={() => toggle(r.value)}
                    className="w-4 h-4 rounded border-gray-300 text-blue-600"
                  />
                  <span className="text-sm text-gray-800">{r.label}</span>
                </label>
              ))
            )}
          </div>
          {grantedNames.size === 0 && (
            <p className="mt-3 flex items-center gap-1.5 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
              <FiAlertTriangle size={12} className="shrink-0" />
              No roles selected — saving will remove the restriction and make this category <strong>public</strong>.
            </p>
          )}
          <div className="flex justify-end gap-2 mt-4">
            <button
              onClick={onClose}
              className="px-4 py-2 text-sm rounded-lg border border-gray-200 hover:bg-gray-50"
            >
              Cancel
            </button>
            <button
              onClick={handleSave}
              disabled={saving}
              className="px-4 py-2 text-sm rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50"
            >
              {saving ? "Saving…" : "Save"}
            </button>
          </div>
        </>
      )}
    </Modal>
  );
}
