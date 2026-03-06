// Copyright (c) 2026 WP-FOSS (brian@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState } from "react";
import { useSortable } from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import { useCategories } from "../context/CategoryContext";
import Modal from "./Modal";
import InfoTooltip from "./InfoTooltip";
import { FiEdit2, FiTrash2, FiExternalLink, FiArchive, FiMove, FiCopy } from "react-icons/fi";
import { useAuth } from "../context/AuthContext";
import { useToast } from "../context/ToastContext";
import { linkApi } from "../services/api";

export default function LinkItem({ link, categoryId, displacement = 0, isLinkDragActive = false }) {
  const { isAdmin } = useAuth();
  const { showToast } = useToast();
  const { updateLink, deleteLink, archiveLink, categories, availableCategories, fetchDashboard } = useCategories();
  const [editModal, setEditModal] = useState(false);
  const [editTitle, setEditTitle] = useState(link.title);
  const [editUrl, setEditUrl] = useState(link.url);
  const [editDesc, setEditDesc] = useState(link.description || "");
  const [moveModal, setMoveModal] = useState(false);
  const [moveTo, setMoveTo] = useState("");
  const [moving, setMoving] = useState(false);
  const [dupModal, setDupModal] = useState(false);
  const [dupTargets, setDupTargets] = useState([]);
  const [duplicating, setDuplicating] = useState(false);

  const allCategories = [...(categories || []), ...(availableCategories || [])];
  const moveTargets = allCategories.filter((c) => c.id !== categoryId);

  const openMoveModal = () => {
    if (moveTargets.length > 0) setMoveTo(String(moveTargets[0].id));
    setMoveModal(true);
  };

  const handleMove = async () => {
    if (!moveTo) return;
    setMoving(true);
    try {
      await linkApi.moveLink(link.id, parseInt(moveTo, 10));
      await fetchDashboard();
      setMoveModal(false);
      showToast("Link moved successfully", "success");
    } catch (err) {
      showToast(err.message || "Failed to move link", "error");
    } finally {
      setMoving(false);
    }
  };

  const handleDuplicate = async () => {
    if (dupTargets.length === 0) return;
    setDuplicating(true);
    try {
      await linkApi.duplicateLink(link.id, dupTargets.map(Number));
      await fetchDashboard();
      setDupModal(false);
      setDupTargets([]);
      showToast("Link duplicated successfully", "success");
    } catch (err) {
      showToast(err.message || "Failed to duplicate link", "error");
    } finally {
      setDuplicating(false);
    }
  };

  const toggleDupTarget = (id) => {
    setDupTargets((prev) => prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]);
  };

  const {
    attributes,
    listeners,
    setNodeRef,
    transform,
    transition,
    isDragging,
  } = useSortable({
    id: link.id,
    data: { type: "link", categoryId, title: link.title },
  });

  // During an active link drag, override sortable transforms with custom
  // vertical displacement to create the split/gap effect
  // Placeholder behavior:
  // If this item is being dragged, it's effectively "out" of the list.
  // We use the DragOverlay in Dashboard to show the moving item.
  // The placeholder in the list should either be hidden or stay stationary
  // while other items move to create a gap.
  const style = {
    transition,
    transform: isDragging
      ? "none" // Placeholder stays in its slot
      : isLinkDragActive
        ? `translateY(${displacement}px)`
        : CSS.Transform.toString(transform),
    opacity: isDragging ? 0 : 1, // Completely hide placeholder to avoid confusion with overlay
    pointerEvents: (displacement !== 0 && !isDragging) ? "none" : "auto",
    position: "relative",
    zIndex: isDragging ? 0 : (displacement !== 0 ? 10 : "auto"),
  };

  const handleUpdate = async (e) => {
    e.preventDefault();
    if (editTitle.trim() && editUrl.trim()) {
      try {
        await updateLink(categoryId, link.id, editTitle.trim(), editUrl.trim(), editDesc.trim());
        setEditModal(false);
      } catch {
        // error is set in context
      }
    }
  };

  const handleDelete = async () => {
    try {
      await deleteLink(categoryId, link.id);
    } catch {
      // error is set in context
    }
  };

  return (
    <>
      <div
        ref={setNodeRef}
        data-link-item
        style={style}
        {...attributes}
        {...listeners}
        className={`group flex items-center justify-between px-3 py-1.5 rounded text-sm cursor-grab active:cursor-grabbing ${isDragging ? "bg-blue-50" : ""
          }`}
      >
        <div className="flex items-center gap-1 min-w-0 mr-2">
          <a
            href={link.url}
            target="_blank"
            rel="noopener noreferrer"
            className="text-blue-600 hover:text-blue-800 underline truncate cursor-pointer"
            onClick={(e) => e.stopPropagation()}
            onPointerDown={(e) => {
              e.stopPropagation();
              e.nativeEvent.stopImmediatePropagation();
            }}
          >
            {link.title}
          </a>
          {link.description && (
            <span className="shrink-0">
              <InfoTooltip content={link.description} />
            </span>
          )}
        </div>
        <div className="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
          <a
            href={link.url}
            target="_blank"
            rel="noopener noreferrer"
            className="p-1 text-gray-400 hover:text-blue-600"
            title="Open link"
            onPointerDown={(e) => e.stopPropagation()}
          >
            <FiExternalLink size={12} />
          </a>
          <button
            onPointerDown={(e) => e.stopPropagation()}
            onClick={(e) => {
              e.stopPropagation();
              archiveLink(categoryId, link.id);
            }}
            className="p-1 text-gray-400 hover:text-amber-600"
            title="Archive"
          >
            <FiArchive size={12} />
          </button>
          {isAdmin && (
            <>
              <button
                onPointerDown={(e) => e.stopPropagation()}
                onClick={(e) => {
                  e.stopPropagation();
                  setEditTitle(link.title);
                  setEditUrl(link.url);
                  setEditDesc(link.description || "");
                  setEditModal(true);
                }}
                className="p-1 text-gray-400 hover:text-blue-600"
                title="Edit"
              >
                <FiEdit2 size={12} />
              </button>
              <button
                onPointerDown={(e) => e.stopPropagation()}
                onClick={(e) => { e.stopPropagation(); openMoveModal(); }}
                className="p-1 text-gray-400 hover:text-indigo-600"
                title="Move to…"
              >
                <FiMove size={12} />
              </button>
              <button
                onPointerDown={(e) => e.stopPropagation()}
                onClick={(e) => { e.stopPropagation(); setDupTargets([]); setDupModal(true); }}
                className="p-1 text-gray-400 hover:text-teal-600"
                title="Duplicate to…"
              >
                <FiCopy size={12} />
              </button>
              <button
                onPointerDown={(e) => e.stopPropagation()}
                onClick={(e) => {
                  e.stopPropagation();
                  handleDelete();
                }}
                className="p-1 text-gray-400 hover:text-red-600"
                title="Delete"
              >
                <FiTrash2 size={12} />
              </button>
            </>
          )}
        </div>
      </div>

      {/* Move Link Modal */}
      <Modal isOpen={moveModal} onClose={() => setMoveModal(false)} title="Move Link to…">
        <div className="space-y-4">
          {moveTargets.length === 0 ? (
            <p className="text-sm text-gray-500">No other categories available.</p>
          ) : (
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Select destination category</label>
              <select
                value={moveTo}
                onChange={(e) => setMoveTo(e.target.value)}
                className="w-full px-3 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
              >
                {moveTargets.map((c) => (
                  <option key={c.id} value={c.id}>{c.title}</option>
                ))}
              </select>
            </div>
          )}
          <div className="flex justify-end gap-2">
            <button
              type="button"
              onClick={() => setMoveModal(false)}
              className="px-4 py-2 text-sm text-gray-600 hover:text-gray-800"
            >
              Cancel
            </button>
            <button
              type="button"
              onClick={handleMove}
              disabled={moving || moveTargets.length === 0}
              className="px-4 py-2 text-sm bg-indigo-600 text-white rounded-md hover:bg-indigo-700 disabled:opacity-50"
            >
              {moving ? "Moving…" : "Move"}
            </button>
          </div>
        </div>
      </Modal>

      {/* Duplicate Link Modal */}
      <Modal isOpen={dupModal} onClose={() => setDupModal(false)} title="Duplicate Link to…">
        <div className="space-y-4">
          {allCategories.length === 0 ? (
            <p className="text-sm text-gray-500">No categories available.</p>
          ) : (
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-2">Select target categories</label>
              <div className="space-y-1 max-h-48 overflow-y-auto border border-gray-200 rounded-md p-2">
                {allCategories.map((c) => (
                  <label key={c.id} className="flex items-center gap-2 px-2 py-1 rounded hover:bg-gray-50 cursor-pointer text-sm">
                    <input
                      type="checkbox"
                      checked={dupTargets.includes(c.id)}
                      onChange={() => toggleDupTarget(c.id)}
                      className="accent-teal-600"
                    />
                    <span className={c.id === categoryId ? "text-gray-400" : "text-gray-700"}>
                      {c.title}{c.id === categoryId ? " (current)" : ""}
                    </span>
                  </label>
                ))}
              </div>
            </div>
          )}
          <div className="flex justify-end gap-2">
            <button
              type="button"
              onClick={() => setDupModal(false)}
              className="px-4 py-2 text-sm text-gray-600 hover:text-gray-800"
            >
              Cancel
            </button>
            <button
              type="button"
              onClick={handleDuplicate}
              disabled={duplicating || dupTargets.length === 0}
              className="px-4 py-2 text-sm bg-teal-600 text-white rounded-md hover:bg-teal-700 disabled:opacity-50"
            >
              {duplicating ? "Duplicating…" : `Duplicate to ${dupTargets.length} categor${dupTargets.length === 1 ? "y" : "ies"}`}
            </button>
          </div>
        </div>
      </Modal>

      {/* Edit Link Modal */}
      <Modal
        isOpen={editModal}
        onClose={() => setEditModal(false)}
        title="Edit Link"
      >
        <form onSubmit={handleUpdate} className="space-y-3">
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Title
            </label>
            <input
              type="text"
              value={editTitle}
              onChange={(e) => setEditTitle(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
              autoFocus
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              URL
            </label>
            <input
              type="url"
              value={editUrl}
              onChange={(e) => setEditUrl(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Description
            </label>
            <textarea
              value={editDesc}
              onChange={(e) => setEditDesc(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
              rows={2}
              placeholder="Link description..."
            />
          </div>
          <div className="flex justify-end gap-2">
            <button
              type="button"
              onClick={() => setEditModal(false)}
              className="px-4 py-2 text-sm text-gray-600 hover:text-gray-800"
            >
              Cancel
            </button>
            <button
              type="submit"
              className="px-4 py-2 text-sm bg-blue-600 text-white rounded-md hover:bg-blue-700"
            >
              Save
            </button>
          </div>
        </form>
      </Modal>
    </>
  );
}
