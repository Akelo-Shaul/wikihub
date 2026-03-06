// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useCallback, useRef, useEffect } from "react";
import { useDroppable } from "@dnd-kit/core";
import { useSortable, SortableContext, verticalListSortingStrategy } from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import { useCategories } from "../context/CategoryContext";
import { useAuth } from "../context/AuthContext";
import { useToast } from "../context/ToastContext";
import LinkItem from "./LinkItem";
import Modal from "./Modal";
import InfoTooltip from "./InfoTooltip";
import ManageCategoryAccessModal from "./ManageCategoryAccessModal";
import { categoryApi } from "../services/api";
import {
  FiEdit2,
  FiTrash2,
  FiPlus,
  FiMoreVertical,
  FiChevronDown,
  FiChevronRight,
  FiCloud,
  FiEye,
  FiEyeOff,
  FiLock,
  FiCheck,
  FiAlertTriangle,
  FiArchive
} from "react-icons/fi";

// Strip stored number prefix (e.g. "01. Operations" → "Operations") for display.
// The display number is computed from the category's position in the list (displayIndex).
function stripNumberPrefix(title) {
  return title.replace(/^\d+\.\s+/, "");
}

export default function CategoryCard({
  category,
  displayIndex = null,
  displacement = 0,
  isDragActive = false,
  linkInsertionInfo = null,
  activeMenuId = null,
  setActiveMenuId = () => { },
  isLinkDragActive = false,
  forceExpanded = false,
  isSelecting = false,
  isSelected = false,
  onToggleSelect = () => { },
}) {
  const displayTitle = stripNumberPrefix(category.title);
  const { isAdmin } = useAuth();
  const { showToast } = useToast();
  const { updateCategory, removeCategoryFromDashboard, deleteCategoryPermanently, addLink, fetchDashboard } = useCategories();
  const [editModal, setEditModal] = useState(false);
  const [addLinkModal, setAddLinkModal] = useState(false);
  const [editTitle, setEditTitle] = useState(category.title);
  const [editDesc, setEditDesc] = useState(category.description || "");
  const [newLinkTitle, setNewLinkTitle] = useState("");
  const [newLinkUrl, setNewLinkUrl] = useState("");
  const [newLinkDesc, setNewLinkDesc] = useState("");
  const [isMobile, setIsMobile] = useState(false);
  const [isExpanded, setIsExpanded] = useState(true);
  const [accessModal, setAccessModal] = useState(false);
  const [visibilityLoading, setVisibilityLoading] = useState(false);
  const [editSaving, setEditSaving] = useState(false);
  const [editSaved, setEditSaved] = useState(false);
  const [editError, setEditError] = useState("");
  const [addLinkSaving, setAddLinkSaving] = useState(false);
  const [addLinkSaved, setAddLinkSaved] = useState(false);
  const [addLinkError, setAddLinkError] = useState("");
  const [confirmModal, setConfirmModal] = useState(null); // null | 'remove' | 'delete'

  useEffect(() => {
    const handleResize = () => {
      const mobile = window.innerWidth < 768;
      setIsMobile(mobile);
      // Default to collapsed on mobile, expanded on desktop
      if (mobile) setIsExpanded(false);
      else setIsExpanded(true);
    };
    handleResize();
    window.addEventListener("resize", handleResize);
    return () => window.removeEventListener("resize", handleResize);
  }, []);

  const {
    attributes,
    listeners,
    setNodeRef,
    transform,
    transition,
    isDragging,
  } = useSortable({
    id: `category-${category.id}`,
    data: {
      type: "category",
      category,
    },
  });

  const { setNodeRef: setDroppableRef } = useDroppable({
    id: `cat-body-${category.id}`,
    data: {
      type: "category-body",
      categoryId: category.id,
    },
  });

  // Custom displacement style
  // Desktop (Grid): translateX
  // Mobile (List): translateY (emulating Link drag effect)
  const displacementStyle = {
    transition: isDragging
      ? "none"
      : (isDragActive || isDragging) ? "transform 0.3s cubic-bezier(0.2, 0, 0, 1)" : transition || "transform 0.15s ease",
    transform: isDragging
      ? "none" // Placeholder stays stationary
      : isDragActive && displacement !== 0
        ? `translate3d(${displacement.x}px, ${displacement.y}px, 0)`
        : CSS.Transform.toString(transform),
    opacity: isDragging ? 0 : 1, // Hide placeholder during drag
    zIndex: isDragging ? 0 : (activeMenuId === category.id ? 50 : (displacement !== 0 ? 10 : "auto")),
    position: "relative",
  };

  // Calculate vertical displacement for links when a link is being dragged
  const calculateLinkDisplacement = useCallback(
    (linkIndex) => {
      if (!linkInsertionInfo) return 0;
      const { index: insertIdx, activeIndex } = linkInsertionInfo;
      if (linkIndex === activeIndex) return 0;

      const MAX_SHIFT = 18; // vertical pixels
      const leftOfGap = insertIdx - 1;
      const rightOfGap = insertIdx;

      // Links above the gap shift up
      if (leftOfGap >= 0 && linkIndex <= leftOfGap) {
        const distance = leftOfGap - linkIndex + 1;
        return -MAX_SHIFT / distance;
      }

      // Links below the gap shift down
      if (rightOfGap < category.links.length && linkIndex >= rightOfGap) {
        const distance = linkIndex - rightOfGap + 1;
        return MAX_SHIFT / distance;
      }

      return 0;
    },
    [linkInsertionInfo, category.links.length]
  );

  const linksRef = useRef(null);

  // Compute the indicator's vertical position from actual DOM children
  const getLinkIndicatorTop = () => {
    if (!linkInsertionInfo || !linksRef.current) return 0;
    const container = linksRef.current;
    // Only select the direct sortable link divs (skip the indicator and "no links" text)
    const items = Array.from(container.querySelectorAll(":scope > [data-link-item]"));
    const idx = linkInsertionInfo.index;
    if (items.length === 0) return 0;
    if (idx <= 0) return items[0].offsetTop - 1;
    if (idx >= items.length) {
      const last = items[items.length - 1];
      return last.offsetTop + last.offsetHeight + 1;
    }
    return items[idx].offsetTop - 1;
  };

  const handleUpdateCategory = async (e) => {
    e.preventDefault();
    if (!editTitle.trim()) return;
    setEditSaving(true);
    setEditError("");
    try {
      await updateCategory(category.id, editTitle.trim(), editDesc.trim());
      setEditSaved(true);
      setTimeout(() => { setEditSaved(false); setEditModal(false); }, 900);
    } catch (err) {
      setEditError(err.message || "Failed to save. Please try again.");
    } finally {
      setEditSaving(false);
    }
  };

  const handleAddLink = async (e) => {
    e.preventDefault();
    if (!newLinkTitle.trim() || !newLinkUrl.trim()) return;
    setAddLinkSaving(true);
    setAddLinkError("");
    try {
      await addLink(category.id, newLinkTitle.trim(), newLinkUrl.trim(), newLinkDesc.trim());
      setAddLinkSaved(true);
      setTimeout(() => {
        setAddLinkSaved(false);
        setNewLinkTitle("");
        setNewLinkUrl("");
        setNewLinkDesc("");
        setAddLinkModal(false);
      }, 900);
    } catch (err) {
      setAddLinkError(err.message || "Failed to add link. Please try again.");
    } finally {
      setAddLinkSaving(false);
    }
  };

  const handleSetVisibility = async (newVis) => {
    setActiveMenuId(null);
    setVisibilityLoading(true);
    try {
      await categoryApi.setAccess(category.id, { visibility: newVis, roleNames: [] });
      await fetchDashboard();
      showToast(`Category set to ${newVis}`, "success");
    } catch (err) {
      showToast(err.message || "Failed to update visibility", "error");
    } finally {
      setVisibilityLoading(false);
    }
  };

  const handleRemoveFromDashboard = () => {
    setActiveMenuId(null);
    setConfirmModal("remove");
  };

  const handleDeletePermanently = () => {
    setActiveMenuId(null);
    setConfirmModal("delete");
  };

  const doRemove = async () => {
    setConfirmModal(null);
    try {
      await removeCategoryFromDashboard(category.id);
    } catch { }
  };

  const doDelete = async () => {
    setConfirmModal(null);
    try {
      await deleteCategoryPermanently(category.id);
    } catch { }
  };

  // Compact view for mobile dragging
  if (isMobile && isDragActive) {
    return (
      <div
        ref={setNodeRef}
        style={displacementStyle}
        {...attributes}
        {...listeners}
        className="bg-white px-3 py-2 rounded shadow-sm border border-gray-200 text-sm font-semibold text-gray-800 flex items-center justify-between mb-2 select-none"
      >
        <span className="truncate">
          {displayIndex != null && <span className="text-gray-400 font-normal mr-1">{displayIndex}.</span>}
          {displayTitle}
        </span>
        <span className="text-xs text-gray-400 font-normal">
          ({category.links.length})
        </span>
      </div>
    );
  }

  return (
    <div
      id={`category-card-${category.id}`}
      ref={setNodeRef}
      style={displacementStyle}
      className={`bg-white rounded-lg border border-gray-200 shadow-sm flex flex-col overflow-visible ${isMobile ? "mb-3" : ""
        }`}
    >
      {/* Category Header — drag handle */}
      <div
        {...attributes}
        {...listeners}
        onClick={isMobile && !isSelecting ? () => setIsExpanded(!isExpanded) : undefined}
        className={`flex items-center justify-between px-4 py-3 border-b cursor-grab active:cursor-grabbing select-none transition-colors rounded-t-lg ${isMobile ? "cursor-pointer" : ""} ${
          isSelected
            ? "bg-blue-50 border-blue-200 hover:bg-blue-100"
            : category.visibility === "restricted"
              ? "bg-amber-50 hover:bg-amber-100 border-amber-200 hover:border-amber-300"
              : "bg-gray-50 hover:bg-cyan-100 border-gray-200 hover:border-cyan-200"
        }`}
      >
        <div className="flex items-center gap-2 overflow-visible">
          {isSelecting && (
            <input
              type="checkbox"
              checked={isSelected}
              onPointerDown={(e) => e.stopPropagation()}
              onChange={() => onToggleSelect(category.id)}
              className="w-4 h-4 accent-blue-600 cursor-pointer shrink-0"
            />
          )}
          {isMobile && !isSelecting && (
            <div className="text-gray-400">
              {(isExpanded || forceExpanded) ? <FiChevronDown /> : <FiChevronRight />}
            </div>
          )}
          <h3 className="font-semibold text-gray-800 text-sm flex items-center gap-1 min-w-0">
            <span className="truncate">
              {displayIndex != null && <span className="text-gray-400 font-normal">{displayIndex}.&nbsp;</span>}
              {displayTitle}
            </span>
            {category.visibility === "draft" && (
              <span
                className="shrink-0 px-1.5 py-0.5 text-xs bg-gray-100 text-gray-500 rounded font-medium"
                title="Only visible to admins"
              >Draft</span>
            )}
            {category.visibility === "restricted" && (
              <span
                className="shrink-0 px-1.5 py-0.5 text-xs bg-amber-100 text-amber-700 rounded font-medium"
                title="Visible to selected members only"
              >Restricted</span>
            )}
            {category.description && (
              <span className="shrink-0">
                <InfoTooltip content={category.description} />
              </span>
            )}
          </h3>
          {category.drive_folder_id && (
            <FiCloud className="text-blue-400 shrink-0" size={14} title="Synced with Google Drive" />
          )}
          {isMobile && !isExpanded && !forceExpanded && (
            <span className="text-xs text-gray-400">({category.links.length})</span>
          )}
        </div>

        <div className="relative flex items-center gap-1" onClick={(e) => e.stopPropagation()}>
          {isAdmin && (
            <button
              onPointerDown={(e) => e.stopPropagation()}
              onClick={() => setAddLinkModal(true)}
              className="p-1 text-gray-400 hover:text-blue-600 rounded"
              title="Add link"
            >
              <FiPlus size={16} />
            </button>
          )}
          <button
            onPointerDown={(e) => e.stopPropagation()}
            onClick={() => setActiveMenuId(activeMenuId === category.id ? null : category.id)}
            className="p-1 text-gray-400 hover:text-gray-600 rounded"
            title="Menu"
          >
            <FiMoreVertical size={16} />
          </button>
          {activeMenuId === category.id && (
            <div className="absolute right-0 top-8 bg-white border border-gray-200 rounded-md shadow-lg z-[50] py-1 min-w-[170px]">
              {isAdmin && (
                <button
                  onClick={() => {
                    setEditTitle(category.title);
                    setEditDesc(category.description || "");
                    setEditModal(true);
                    setActiveMenuId(null);
                  }}
                  className="flex items-center gap-2 w-full px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 whitespace-nowrap"
                >
                  <FiEdit2 size={14} /> Rename
                </button>
              )}

              {isAdmin && (
                <button
                  onClick={() => handleSetVisibility(category.visibility === "draft" ? "public" : "draft")}
                  disabled={visibilityLoading}
                  className="flex items-center gap-2 w-full px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 whitespace-nowrap disabled:opacity-50"
                >
                  {category.visibility === "draft" ? <FiEye size={14} /> : <FiEyeOff size={14} />}
                  {category.visibility === "draft" ? "Set as Public" : "Set as Draft"}
                </button>
              )}

              {isAdmin && (
                <button
                  onClick={() => { setAccessModal(true); setActiveMenuId(null); }}
                  className="flex items-center gap-2 w-full px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 whitespace-nowrap"
                >
                  <FiLock size={14} /> Restrict Access…
                </button>
              )}

              <button
                onClick={handleRemoveFromDashboard}
                className="flex items-center gap-2 w-full px-3 py-2 text-sm text-gray-600 hover:text-amber-700 hover:bg-amber-50 whitespace-nowrap"
              >
                <FiArchive size={14} /> Archive
              </button>

              {isAdmin && (
                <button
                  onClick={handleDeletePermanently}
                  className="flex items-center gap-2 w-full px-3 py-2 text-sm text-red-600 hover:bg-red-50 whitespace-nowrap"
                >
                  <FiTrash2 size={14} /> Delete Permanently
                </button>
              )}
            </div>
          )}
        </div>
      </div>

      {/* Links List - Conditionally Rendered */}
      {(isExpanded || !isMobile || forceExpanded) && (
        <SortableContext
          items={category.links.map((l) => `link-${l.id}`)}
          strategy={verticalListSortingStrategy}
        >
          <div
            ref={(node) => {
              setDroppableRef(node);
              linksRef.current = node;
            }}
            className="p-2 min-h-[60px] flex-1 relative rounded-b-lg"
          >
            {category.links.map((link, index) => (
              <LinkItem
                key={link.id}
                link={link}
                categoryId={category.id}
                displacement={calculateLinkDisplacement(index)}
                isLinkDragActive={isLinkDragActive && linkInsertionInfo !== null}
              />
            ))}
            {category.links.length === 0 && (
              <p className="text-xs text-gray-400 text-center py-2">
                No links yet
              </p>
            )}
            {/* Green insertion indicator for link drag */}
            {linkInsertionInfo && isLinkDragActive && (
              <div
                className="absolute left-2 right-2 transition-all duration-200 ease-out pointer-events-none"
                style={{
                  top: getLinkIndicatorTop(),
                  height: 6,
                  borderRadius: 3,
                  background: "rgb(209, 250, 229)",
                  border: "1.5px dashed rgb(134, 239, 172)",
                  zIndex: 10,
                }}
              />
            )}
          </div>
        </SortableContext>
      )}

      {/* Edit Category Modal */}
      <Modal
        isOpen={editModal}
        onClose={() => { setEditModal(false); setEditSaved(false); setEditError(""); }}
        title="Rename Category"
      >
        <form onSubmit={handleUpdateCategory} className="space-y-3">
          <input
            type="text"
            value={editTitle}
            onChange={(e) => setEditTitle(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
            autoFocus
          />
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Description
            </label>
            <textarea
              value={editDesc}
              onChange={(e) => setEditDesc(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
              rows={2}
              placeholder="Category description..."
            />
          </div>
          {editError && (
            <p className="flex items-center gap-1.5 text-sm text-red-600">
              <FiAlertTriangle size={14} /> {editError}
            </p>
          )}
          <div className="flex items-center justify-between">
            {editSaved ? (
              <span className="flex items-center gap-1.5 text-sm text-green-600 font-medium">
                <FiCheck size={14} /> Saved!
              </span>
            ) : <span />}
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => { setEditModal(false); setEditSaved(false); setEditError(""); }}
                className="px-4 py-2 text-sm text-gray-600 hover:text-gray-800"
                disabled={editSaving}
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={editSaving || editSaved}
                className="px-4 py-2 text-sm bg-blue-600 text-white rounded-md hover:bg-blue-700 disabled:opacity-60"
              >
                {editSaving ? "Saving…" : "Save"}
              </button>
            </div>
          </div>
        </form>
      </Modal>

      <ManageCategoryAccessModal
        categoryId={category.id}
        isOpen={accessModal}
        onClose={() => setAccessModal(false)}
        onSaved={() => fetchDashboard()}
      />

      {/* Add Link Modal */}
      <Modal
        isOpen={addLinkModal}
        onClose={() => { setAddLinkModal(false); setAddLinkSaved(false); setAddLinkError(""); }}
        title={`Add Link to "${category.title}"`}
      >
        <form onSubmit={handleAddLink} className="space-y-3">
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Title
            </label>
            <input
              type="text"
              value={newLinkTitle}
              onChange={(e) => setNewLinkTitle(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
              placeholder="Link title"
              autoFocus
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              URL
            </label>
            <input
              type="url"
              value={newLinkUrl}
              onChange={(e) => setNewLinkUrl(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
              placeholder="https://..."
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Description
            </label>
            <textarea
              value={newLinkDesc}
              onChange={(e) => setNewLinkDesc(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
              rows={2}
              placeholder="Link description..."
            />
          </div>
          {addLinkError && (
            <p className="flex items-center gap-1.5 text-sm text-red-600">
              <FiAlertTriangle size={14} /> {addLinkError}
            </p>
          )}
          <div className="flex items-center justify-between">
            {addLinkSaved ? (
              <span className="flex items-center gap-1.5 text-sm text-green-600 font-medium">
                <FiCheck size={14} /> Link added!
              </span>
            ) : <span />}
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => { setAddLinkModal(false); setAddLinkSaved(false); setAddLinkError(""); }}
                className="px-4 py-2 text-sm text-gray-600 hover:text-gray-800"
                disabled={addLinkSaving}
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={addLinkSaving || addLinkSaved}
                className="px-4 py-2 text-sm bg-blue-600 text-white rounded-md hover:bg-blue-700 disabled:opacity-60"
              >
                {addLinkSaving ? "Adding…" : "Add Link"}
              </button>
            </div>
          </div>
        </form>
      </Modal>

      {/* Confirm Remove / Delete Modal */}
      <Modal
        isOpen={!!confirmModal}
        onClose={() => setConfirmModal(null)}
        title={confirmModal === "delete" ? "Delete Category?" : "Archive Category?"}
      >
        <div className="space-y-4">
          {confirmModal === "delete" ? (
            <p className="text-sm text-gray-600">
              Permanently delete <span className="font-semibold">"{category.title}"</span> and all its links?
              This cannot be undone.
            </p>
          ) : (
            <p className="text-sm text-gray-600">
              Archive <span className="font-semibold">"{category.title}"</span>? It will be removed from
              your dashboard but can be re-added from the Browse All view at any time.
            </p>
          )}
          <div className="flex justify-end gap-2">
            <button
              type="button"
              onClick={() => setConfirmModal(null)}
              className="px-4 py-2 text-sm text-gray-600 hover:text-gray-800"
            >
              Cancel
            </button>
            <button
              type="button"
              onClick={confirmModal === "delete" ? doDelete : doRemove}
              className={`px-4 py-2 text-sm text-white rounded-md ${
                confirmModal === "delete"
                  ? "bg-red-600 hover:bg-red-700"
                  : "bg-amber-600 hover:bg-amber-700"
              }`}
            >
              {confirmModal === "delete" ? "Delete Permanently" : "Archive"}
            </button>
          </div>
        </div>
      </Modal>
    </div>
  );
}
