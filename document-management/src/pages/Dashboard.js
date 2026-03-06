// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useRef, useCallback, useEffect, useMemo } from "react";
import { useNavigate } from "react-router-dom";
import {
  DndContext,
  closestCenter,
  MouseSensor,
  TouchSensor,
  useSensor,
  useSensors,
  DragOverlay,
} from "@dnd-kit/core";
import {
  SortableContext,
  rectSortingStrategy,
  arrayMove,
} from "@dnd-kit/sortable";
import { useAuth } from "../context/AuthContext";
import { useCategories } from "../context/CategoryContext";
import { useWikiHub } from "../context/WikiHubContext";
import { useGoogle } from "../context/GoogleContext";
import { useNotifications } from "../context/NotificationsContext";
import { useToast } from "../context/ToastContext";
import { organizationApi, adminApi, authApi, wikiHubApi, userApi, categoryApi, rolesApi, systemApi } from "../services/api";
import NotificationsPanel from "../components/NotificationsPanel";
import OnboardingModal from "../components/OnboardingModal";
import CategoryCard from "../components/CategoryCard";
import CategoryCardOverlay from "../components/CategoryCardOverlay";
import Modal from "../components/Modal";
import ExportImportModal from "../components/ExportImportModal";
import UpdateModal from "../components/UpdateModal";
import FeedbackModal from "../components/FeedbackModal";
import InfoTooltip from "../components/InfoTooltip";
import { FiPlus, FiLogOut, FiRefreshCw, FiEdit2, FiShield, FiSearch, FiX, FiArchive, FiTrash2, FiUpload, FiDownload, FiCheck, FiRotateCcw, FiHelpCircle, FiCheckSquare, FiSettings, FiBell, FiLock } from "react-icons/fi";
import { SiGoogledrive } from "react-icons/si";

export default function Dashboard() {
  const { logout, user, isAdmin, isOwner, updateOrganizationName, clearForcePasswordChange } = useAuth();
  const { announcements, unreadCount, dismissAnnouncement } = useNotifications();
  const { pendingMismatch, setPendingMismatch, confirmMismatch, driveLoading: googleDriveLoading, driveSyncPending, setDriveSyncPending } = useGoogle();
  const {
    categories, catLoading, catError, addCategory, reorderCategories, reorderLinks, resetData,
    bulkRemoveFromDashboard, bulkDeletePermanently,
    availableCategories, fetchAvailableCategories, addExistingCategoryToDashboard, deleteCategoryPermanently,
    archivedLinks, fetchArchivedLinks, restoreLink, deleteArchivedLink,
  } = useCategories();
  const navigate = useNavigate();

  const [searchQuery, setSearchQuery] = useState("");
  const [addCatModal, setAddCatModal] = useState(false);
  const [newCatTitle, setNewCatTitle] = useState("");
  const [newCatDesc, setNewCatDesc] = useState("");
  const [newCatVisibility, setNewCatVisibility] = useState("public");
  const [newCatGrantedRoles, setNewCatGrantedRoles] = useState(new Set());
  const [modalRoles, setModalRoles] = useState([]);
  const [modalRolesLoading, setModalRolesLoading] = useState(false);
  const [isSelecting, setIsSelecting] = useState(false);
  const [selectedIds, setSelectedIds] = useState([]);
  const [showSelectHint, setShowSelectHint] = useState(false);
  const [archiveOpen, setArchiveOpen] = useState(false);
  const [archiveSearch, setArchiveSearch] = useState("");
  const [archiveTab, setArchiveTab] = useState("categories"); // "categories" | "links"
  const [exportModalOpen, setExportModalOpen] = useState(false);
  const [exportInitialTab, setExportInitialTab] = useState("export");
  const [feedbackModalOpen, setFeedbackModalOpen] = useState(false);
  const [exportImportMenuOpen, setExportImportMenuOpen] = useState(false);

  const [activeCatId, setActiveCatId] = useState(null);
  const [activeLinkData, setActiveLinkData] = useState(null);
  const [insertionIndex, setInsertionIndex] = useState(null);
  const [linkInsertionInfo, setLinkInsertionInfo] = useState(null);
  const [activeMenuId, setActiveMenuId] = useState(null);
  const [editOrgModal, setEditOrgModal] = useState(false);
  const [editOrgName, setEditOrgName] = useState("");
  const [notifPanelOpen, setNotifPanelOpen] = useState(false);
  const [pendingUserCount, setPendingUserCount] = useState(0);
  const [forcePwModal, setForcePwModal] = useState(false);
  const [forcePwNew, setForcePwNew] = useState("");
  const [forcePwConfirm, setForcePwConfirm] = useState("");
  const [forcePwError, setForcePwError] = useState("");
  const [forcePwSaving, setForcePwSaving] = useState(false);
  const [showOnboarding, setShowOnboarding] = useState(false);
  const [twoFaEnabled, setTwoFaEnabled] = useState(null); // null=checking, true, false
  const [twoFaBannerDismissed, setTwoFaBannerDismissed] = useState(false);
  const [googleConfigured, setGoogleConfigured] = useState(true); // assume true until checked
  const [googleBannerDismissed, setGoogleBannerDismissed] = useState(false);
  const [updateInfo, setUpdateInfo] = useState(null); // { latest, releaseNotes, publishedAt }
  const [updateBannerDismissed, setUpdateBannerDismissed] = useState(false);
  const [updateModalOpen, setUpdateModalOpen] = useState(false);

  const archiveRef = useRef(null);
  const exportImportMenuRef = useRef(null);

  const gridRef = useRef(null);
  const cachedLayout = useRef({ cols: 4, cardRects: [], gridRect: null });
  // Ref to track drag state without stale closures
  const dragStateRef = useRef({ type: null, activeId: null, activeIndex: -1, categoryId: null });
  // Refs that mirror state so useCallback handlers stay stable
  const insertionIndexRef = useRef(null);
  insertionIndexRef.current = insertionIndex;
  const linkInsertionInfoRef = useRef(null);
  linkInsertionInfoRef.current = linkInsertionInfo;
  const categoriesRef = useRef(categories);
  categoriesRef.current = categories;


  const isSearching = searchQuery.trim().length > 0;

  // ── Bulk-select first-time hint ────────────────────────────────────────────
  const dismissSelectHint = useCallback(() => {
    setShowSelectHint(false);
    if (user?.id) localStorage.setItem(`bulk_select_hint_${user.id}`, "1");
  }, [user]);

  // Show once per user account, keyed by user ID so different accounts on the
  // same browser each get their own first-time experience.
  useEffect(() => {
    if (!user?.id) return;
    if (!localStorage.getItem(`bulk_select_hint_${user.id}`)) {
      setShowSelectHint(true);
    }
  }, [user]);

  // Show onboarding modal once per user — keyed by user ID
  useEffect(() => {
    if (!user?.id) return;
    setShowOnboarding(!localStorage.getItem(`onboarding_v1_done_${user.id}_${user.createdAt ?? ''}`));
  }, [user?.id]); // eslint-disable-line react-hooks/exhaustive-deps

  // Auto-dismiss after 8 seconds so it never blocks the UI indefinitely.
  useEffect(() => {
    if (!showSelectHint) return;
    const t = setTimeout(dismissSelectHint, 8000);
    return () => clearTimeout(t);
  }, [showSelectHint, dismissSelectHint]);
  // ──────────────────────────────────────────────────────────────────────────

  // Fetch version info once on mount for owner (shows update banner if update available)
  useEffect(() => {
    if (!isOwner) return;
    systemApi.getVersion()
      .then((data) => { if (data?.hasUpdate) setUpdateInfo(data); })
      .catch(() => {});
  }, [isOwner]); // eslint-disable-line react-hooks/exhaustive-deps

  // Load custom roles when Add Category modal opens (admin only)
  useEffect(() => {
    if (!addCatModal || !isAdmin) return;
    setModalRolesLoading(true);
    rolesApi.getRoles()
      .then((data) => setModalRoles(data ?? []))
      .catch(() => {})
      .finally(() => setModalRolesLoading(false));
  }, [addCatModal, isAdmin]);

  const filteredCategories = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return categories;

    return categories.reduce((acc, cat) => {
      // Category title or description match → include full card with all its links
      if (
        cat.title.toLowerCase().includes(q) ||
        (cat.description && cat.description.toLowerCase().includes(q))
      ) {
        acc.push(cat);
        return acc;
      }
      // Link title, URL, or description match → include card with only the matching links
      const matchingLinks = cat.links.filter(
        (l) =>
          l.title.toLowerCase().includes(q) ||
          l.url.toLowerCase().includes(q) ||
          (l.description && l.description.toLowerCase().includes(q))
      );
      if (matchingLinks.length > 0) {
        acc.push({ ...cat, links: matchingLinks });
      }
      return acc;
    }, []);
  }, [categories, searchQuery]);

  // Handle click outside category menus
  useEffect(() => {
    function handleClickOutside(event) {
      if (!event.target.closest('[id^="category-card-"]')) {
        setActiveMenuId(null);
      }
    }
    document.addEventListener("mousedown", handleClickOutside);
    return () => document.removeEventListener("mousedown", handleClickOutside);
  }, []);

  // Close archive dropdown on outside click
  useEffect(() => {
    function handleClickOutside(event) {
      if (archiveRef.current && !archiveRef.current.contains(event.target)) {
        setArchiveOpen(false);
      }
      if (exportImportMenuRef.current && !exportImportMenuRef.current.contains(event.target)) {
        setExportImportMenuOpen(false);
      }

    }
    document.addEventListener("mousedown", handleClickOutside);
    return () => document.removeEventListener("mousedown", handleClickOutside);
  }, []);

  // Fetch available categories + archived links whenever the archive dropdown opens
  useEffect(() => {
    if (archiveOpen) {
      setArchiveSearch("");
      fetchAvailableCategories();
      fetchArchivedLinks();
    }
  }, [archiveOpen, fetchAvailableCategories, fetchArchivedLinks]);

  // Force password change modal
  useEffect(() => {
    if (user?.forcePasswordChange) setForcePwModal(true);
  }, [user?.forcePasswordChange]);

  // Pending user count for admins
  useEffect(() => {
    if (!isAdmin) return;
    adminApi.getPendingCount().then((r) => setPendingUserCount(r.count ?? 0)).catch(() => {});
  }, [isAdmin]);

  // Check 2FA status and Google OAuth config to show security banners
  useEffect(() => {
    authApi.getTwoFactorStatus()
      .then((d) => setTwoFaEnabled(!!d?.enabled))
      .catch(() => setTwoFaEnabled(null));
    authApi.setupStatus()
      .then((d) => setGoogleConfigured(!!d?.googleConfigured))
      .catch(() => {});
  }, []);

  const sensors = useSensors(
    useSensor(MouseSensor, {
      activationConstraint: {
        distance: 3,
      },
    }),
    useSensor(TouchSensor, {
      activationConstraint: {
        delay: 250,
        tolerance: 5,
      },
    })
  );

  // Custom modifier to restrict link drags within their parent category card
  const restrictToParent = ({ transform, active, draggingNodeRect }) => {
    if (!active || !draggingNodeRect || active.data.current?.type !== "link") {
      return transform;
    }

    const categoryId = active.data.current.categoryId;
    const parent = document.getElementById(`category-card-${categoryId}`);
    if (!parent) return transform;

    const parentRect = parent.getBoundingClientRect();

    return {
      ...transform,
      x: Math.max(
        parentRect.left - draggingNodeRect.left,
        Math.min(transform.x, parentRect.right - draggingNodeRect.right)
      ),
      y: Math.max(
        parentRect.top - draggingNodeRect.top,
        Math.min(transform.y, parentRect.bottom - draggingNodeRect.bottom)
      ),
    };
  };

  // Cache grid layout on drag start for performant hit-testing
  const cacheGridLayout = useCallback(() => {
    if (!gridRef.current) return;
    const children = Array.from(gridRef.current.children);
    const rects = children.map((c) => c.getBoundingClientRect());
    cachedLayout.current.cardRects = rects;
    cachedLayout.current.gridRect = gridRef.current.getBoundingClientRect();
    if (rects.length > 1) {
      let cols = 1;
      for (let i = 1; i < rects.length; i++) {
        if (Math.abs(rects[i].top - rects[0].top) < 5) cols++;
        else break;
      }
      cachedLayout.current.cols = cols;
    } else {
      cachedLayout.current.cols = 1;
    }
  }, []);

  // Calculate displacement for a card based on proximity to insertion gap
  const getDisplacement = useCallback(
    (cardIndex) => {
      if (insertionIndex === null || activeCatId === null) return 0;
      const activeIndex = categories.findIndex((c) => c.id === activeCatId);
      if (cardIndex === activeIndex) return 0;

      const cols = cachedLayout.current.cols;
      const MAX_SHIFT = 48;
      const leftOfGap = insertionIndex - 1;
      const rightOfGap = insertionIndex;
      const cardRow = Math.floor(cardIndex / cols);

      // Cards on the left side of the gap (same row)
      if (
        leftOfGap >= 0 &&
        Math.floor(leftOfGap / cols) === cardRow &&
        cardIndex <= leftOfGap
      ) {
        const distance = leftOfGap - cardIndex + 1;
        return -MAX_SHIFT / distance;
      }

      // Cards on the right side of the gap (same row)
      if (
        rightOfGap < categories.length &&
        Math.floor(rightOfGap / cols) === cardRow &&
        cardIndex >= rightOfGap
      ) {
        const distance = cardIndex - rightOfGap + 1;
        return MAX_SHIFT / distance;
      }

      return 0;
    },
    [insertionIndex, activeCatId, categories]
  );

  // Get indicator position for the category gap
  const getIndicatorStyle = useCallback(() => {
    if (insertionIndex === null || !cachedLayout.current.gridRect) return null;
    const { cardRects, gridRect } = cachedLayout.current;
    if (!cardRects.length) return null;

    const leftIdx = insertionIndex - 1;
    const rightIdx = insertionIndex;
    let leftEdge, rightEdge, top, height;

    if (leftIdx >= 0 && rightIdx < cardRects.length) {
      const leftRect = cardRects[leftIdx];
      const rightRect = cardRects[rightIdx];
      if (Math.abs(leftRect.top - rightRect.top) < 10) {
        const leftDisp = getDisplacement(leftIdx);
        const rightDisp = getDisplacement(rightIdx);
        leftEdge = leftRect.right + leftDisp - gridRect.left;
        rightEdge = rightRect.left + rightDisp - gridRect.left;
        top = leftRect.top - gridRect.top;
        height = leftRect.height;
      } else {
        const rightDisp = getDisplacement(rightIdx);
        leftEdge = rightRect.left + rightDisp - gridRect.left - 12;
        rightEdge = leftEdge + 12;
        top = rightRect.top - gridRect.top;
        height = rightRect.height;
      }
    } else if (leftIdx < 0 && cardRects[0]) {
      const rightDisp = getDisplacement(0);
      rightEdge = cardRects[0].left + rightDisp - gridRect.left;
      leftEdge = rightEdge - 12;
      top = cardRects[0].top - gridRect.top;
      height = cardRects[0].height;
    } else if (rightIdx >= cardRects.length && cardRects[cardRects.length - 1]) {
      const lastRect = cardRects[cardRects.length - 1];
      const leftDisp = getDisplacement(cardRects.length - 1);
      leftEdge = lastRect.right + leftDisp - gridRect.left;
      rightEdge = leftEdge + 12;
      top = lastRect.top - gridRect.top;
      height = lastRect.height;
    }

    if (leftEdge == null) return null;
    const centerX = (leftEdge + rightEdge) / 2;
    const width = Math.max(rightEdge - leftEdge, 8);

    return {
      position: "absolute",
      left: centerX - width / 2,
      top,
      width,
      height,
      pointerEvents: "none",
      zIndex: 5,
    };
  }, [insertionIndex, getDisplacement]);

  const { syncing, setupDrive } = useWikiHub();
  const { addToast } = useToast();

  const handleSyncDrive = async () => {
    const ok = await setupDrive();
    if (ok) addToast("Drive sync complete.", "success");
    else addToast("Drive sync failed. Check your Google account connection.", "error");
  };

  const handleLogout = async () => {
    await logout();
    navigate("/");
  };

  const handleForcePwSubmit = async (e) => {
    e.preventDefault();
    setForcePwError("");
    if (forcePwNew.length < 6) { setForcePwError("Password must be at least 6 characters."); return; }
    if (forcePwNew !== forcePwConfirm) { setForcePwError("Passwords do not match."); return; }
    setForcePwSaving(true);
    try {
      await userApi.changePassword("", forcePwNew);
      clearForcePasswordChange();
      setForcePwModal(false);
      setForcePwNew("");
      setForcePwConfirm("");
    } catch (err) {
      setForcePwError(err.message);
    } finally {
      setForcePwSaving(false);
    }
  };

  const handleAddCategory = async (e) => {
    e.preventDefault();
    if (!newCatTitle.trim()) return;
    try {
      const created = await addCategory(newCatTitle.trim(), newCatDesc.trim());
      if (newCatVisibility !== "public" && created?.id) {
        await categoryApi.setAccess(created.id, {
          visibility: newCatVisibility,
          roleNames: [...newCatGrantedRoles],
        });
        resetData();
      }
      setNewCatTitle("");
      setNewCatDesc("");
      setNewCatVisibility("public");
      setNewCatGrantedRoles(new Set());
      setAddCatModal(false);
    } catch {
      // error is set in context
    }
  };

  const handleReset = () => {
    if (window.confirm("Reload data from server?")) {
      resetData();
    }
  };

  const handleUpdateOrgName = async (e) => {
    e.preventDefault();
    const trimmedName = editOrgName.trim();

    if (!trimmedName) {
      alert("Please enter a valid organization name.");
      return;
    }

    if (!user?.organizationId) {
      alert("Organization ID not found in your session. Please log out and log in again to refresh your session.");
      return;
    }

    try {
      await organizationApi.updateName(user.organizationId, trimmedName);
      updateOrganizationName(trimmedName);
      setEditOrgModal(false);
    } catch (err) {
      alert("Failed to update organization name: " + err.message);
    }
  };

  const toggleSelect = (id) => {
    setSelectedIds((prev) =>
      prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]
    );
  };

  const handleBulkDelete = async () => {
    if (!window.confirm(`Permanently delete ${selectedIds.length} categor${selectedIds.length === 1 ? "y" : "ies"} and all their links?`)) return;
    try {
      await bulkDeletePermanently(selectedIds);
      setSelectedIds([]);
      setIsSelecting(false);
    } catch { }
  };

  const handleBulkRemove = async () => {
    try {
      await bulkRemoveFromDashboard(selectedIds);
      setSelectedIds([]);
      setIsSelecting(false);
    } catch { }
  };

  const handleBulkExport = () => {
    setExportInitialTab("export");
    setExportModalOpen(true);
  };

  const archiveFiltered = availableCategories.filter((c) =>
    c.title.toLowerCase().includes(archiveSearch.toLowerCase())
  );

  const archivedLinksFiltered = archivedLinks.filter((l) =>
    l.title.toLowerCase().includes(archiveSearch.toLowerCase()) ||
    (l.categoryTitle || "").toLowerCase().includes(archiveSearch.toLowerCase())
  );

  const handleArchiveAdd = async (id) => {
    try {
      await addExistingCategoryToDashboard(id);
    } catch { }
  };

  const handleArchiveDelete = async (cat) => {
    if (!window.confirm(`Permanently delete "${cat.title}" and all its links?`)) return;
    try {
      await deleteCategoryPermanently(cat.id);
    } catch { }
  };

  const handleLinkRestore = async (linkId) => {
    try {
      await restoreLink(linkId);
    } catch { }
  };

  const handleArchivedLinkDelete = async (link) => {
    if (!window.confirm(`Permanently delete "${link.title}"?`)) return;
    try {
      await deleteArchivedLink(link.id);
    } catch { }
  };

  // Shared cleanup for drag end / cancel / pointer-lost
  const resetDragState = useCallback(() => {
    setActiveCatId(null);
    setActiveLinkData(null);
    setInsertionIndex(null);
    setLinkInsertionInfo(null);
    dragStateRef.current = { type: null, activeId: null, activeIndex: -1, categoryId: null };
  }, []);

  // All handlers use useCallback + refs so dnd-kit's internal useLayoutEffect
  // always sees a stable dependency array size.

  const handleDragStart = useCallback((event) => {
    const { active } = event;
    const activeData = active.data.current;

    if (activeData?.type === "link") {
      setActiveLinkData(activeData);
      dragStateRef.current = {
        type: "link",
        activeId: active.id, // e.g., "link-1"
        categoryId: activeData.categoryId,
        activeIndex: -1,
      };
    } else if (activeData?.type === "category") {
      const catIdString = String(active.id);
      const rawId = catIdString.startsWith("category-")
        ? parseInt(catIdString.replace("category-", ""), 10)
        : active.id;

      setActiveCatId(rawId);
      dragStateRef.current = {
        type: "category",
        activeId: active.id, // e.g., "category-1"
        activeIndex: categoriesRef.current.findIndex((c) => c.id === rawId),
        categoryId: null,
      };
      cacheGridLayout();
    }
  }, [cacheGridLayout]);

  const handleDragMove = useCallback((event) => {
    const { active, over, activatorEvent, delta } = event;
    const dragState = dragStateRef.current;
    const cats = categoriesRef.current;

    if (dragState.type === "category") {
      const pointerX = activatorEvent.clientX + delta.x;
      const pointerY = activatorEvent.clientY + delta.y;
      const activeIndex = dragState.activeIndex;
      const { cardRects, cols } = cachedLayout.current;

      if (!cardRects.length) { setInsertionIndex(null); return; }

      const ROW_MARGIN = 40;
      let targetRow = -1;
      for (let r = 0; r * cols < cardRects.length; r++) {
        const rowRect = cardRects[r * cols];
        if (pointerY >= rowRect.top - ROW_MARGIN && pointerY <= rowRect.bottom + ROW_MARGIN) {
          targetRow = r;
          break;
        }
      }

      if (targetRow === -1) {
        // If pointer is below the last row, assume user wants to insert at the very end
        const lastRect = cardRects[cardRects.length - 1];
        if (lastRect && pointerY > lastRect.bottom) {
          targetRow = Math.floor((cardRects.length - 1) / cols);
        } else {
          setInsertionIndex(null);
          return;
        }
      }

      const rowStart = targetRow * cols;
      const rowEnd = Math.min(rowStart + cols, cardRects.length);

      let insertAt = rowEnd;
      for (let i = rowStart; i < rowEnd; i++) {
        const rect = cardRects[i];
        const centerX = rect.left + rect.width / 2;
        if (pointerX < centerX) {
          insertAt = i;
          break;
        }
      }

      if (insertAt === activeIndex || insertAt === activeIndex + 1) {
        setInsertionIndex(null);
        return;
      }

      setInsertionIndex(insertAt);

    } else if (dragState.type === "link") {
      // Isolate link drag effects: if we're not over anything, or over ourself, clear
      if (!over || over.id === active.id) {
        setLinkInsertionInfo(null);
        return;
      }

      const overData = over.data.current;
      const isOverLink = overData?.type === "link";
      const isOverBody = overData?.type === "category-body";

      if (!isOverLink && !isOverBody) {
        setLinkInsertionInfo(null);
        return;
      }

      // Ensure isolation: only show gaps in the parent category
      const overCatId = overData.categoryId;
      if (overCatId !== dragState.categoryId) {
        setLinkInsertionInfo(null);
        return;
      }

      const cat = cats.find((c) => c.id === overCatId);
      if (!cat) { setLinkInsertionInfo(null); return; }

      const activeLinkIndex = cat.links.findIndex((l) => l.id === active.id);
      let insertAt;

      if (isOverLink) {
        const overLinkIndex = cat.links.findIndex((l) => l.id === over.id);
        if (overLinkIndex === -1) { setLinkInsertionInfo(null); return; }

        const pointerY = activatorEvent.clientY + delta.y;
        const overRect = over.rect;

        if (overRect && overRect.top != null) {
          const relativeY = (pointerY - overRect.top) / overRect.height;
          insertAt = relativeY < 0.5 ? overLinkIndex : overLinkIndex + 1;
        } else {
          insertAt = overLinkIndex > activeLinkIndex ? overLinkIndex + 1 : overLinkIndex;
        }
      } else {
        // Over category body - assume append to end
        insertAt = cat.links.length;
      }

      if (insertAt === activeLinkIndex || insertAt === activeLinkIndex + 1) {
        setLinkInsertionInfo(null);
        return;
      }

      setLinkInsertionInfo({
        categoryId: overCatId,
        index: insertAt,
        activeIndex: activeLinkIndex,
      });
    }
  }, []);

  const handleDragEnd = useCallback((event) => {
    const { active, over } = event;
    const savedInsertionIndex = insertionIndexRef.current;
    const savedLinkInsertionInfo = linkInsertionInfoRef.current;
    const cats = categoriesRef.current;

    resetDragState();

    if (!over || active.id === over.id) return;

    // ── Link reordering ──
    const activeData = active.data.current;
    const overData = over.data.current;

    if (activeData?.type === "link") {
      const isOverLink = overData?.type === "link";
      const isOverBody = overData?.type === "category-body";

      if (!isOverLink && !isOverBody) return;

      const categoryId = activeData.categoryId;
      const overCatId = overData.categoryId;

      if (categoryId !== overCatId) return;

      const cat = cats.find((c) => c.id === categoryId);
      if (!cat) return;

      // Extract raw numeric ID from prefixed string ID
      const activeRawId = String(active.id).replace("link-", "");
      const oldIndex = cat.links.findIndex((l) => String(l.id) === activeRawId);

      if (savedLinkInsertionInfo && savedLinkInsertionInfo.categoryId === categoryId) {
        let newIndex = savedLinkInsertionInfo.index;
        if (oldIndex < newIndex) newIndex--;
        if (oldIndex !== -1 && newIndex !== -1 && oldIndex !== newIndex) {
          reorderLinks(categoryId, arrayMove(cat.links, oldIndex, newIndex));
        }
      } else if (isOverLink) {
        const overRawId = String(over.id).replace("link-", "");
        const newIndex = cat.links.findIndex((l) => String(l.id) === overRawId);
        if (oldIndex !== -1 && newIndex !== -1) {
          reorderLinks(categoryId, arrayMove(cat.links, oldIndex, newIndex));
        }
      }
      return;
    }

    // ── Category reordering ──
    if (activeData?.type === "category") {
      const activeRawId = parseInt(String(active.id).replace("category-", ""), 10);
      const oldIndex = cats.findIndex((c) => c.id === activeRawId);

      if (savedInsertionIndex !== null) {
        let newIndex = savedInsertionIndex;
        if (oldIndex < newIndex) newIndex--;
        if (oldIndex !== -1 && newIndex !== -1 && oldIndex !== newIndex) {
          reorderCategories(arrayMove(cats, oldIndex, newIndex));
        }
      } else if (overData?.type === "category") {
        const overRawId = parseInt(String(over.id).replace("category-", ""), 10);
        const newIndex = cats.findIndex((c) => c.id === overRawId);
        if (oldIndex !== -1 && newIndex !== -1) {
          reorderCategories(arrayMove(cats, oldIndex, newIndex));
        }
      }
    }
  }, [resetDragState, reorderCategories, reorderLinks]);

  const handleDragCancel = useCallback(() => {
    resetDragState();
  }, [resetDragState]);

  // When the window loses focus during a drag, dnd-kit may never fire onDragEnd.
  // Clean up so nothing stays stuck.
  useEffect(() => {
    const isDragging = () => dragStateRef.current.type !== null;
    const handleBlur = () => { if (isDragging()) resetDragState(); };

    window.addEventListener("blur", handleBlur);
    return () => {
      window.removeEventListener("blur", handleBlur);
    };
  }, [resetDragState]);

  // Helper to determine if a category card should be expanded in the overlay
  // For the overlay, we generally want it expanded to show its links.
  const isCardExpanded = useCallback((categoryId) => {
    // You might have a state variable for expanded categories,
    // but for the drag overlay, we usually want to show the full content.
    return true;
  }, []);

  // ── Conditional Views for Unverified/No Org ───────────────────────────────
  if (!user?.organizationId) {
      return (
        <>
          <div className="min-h-screen bg-gray-50 flex flex-col items-center justify-center p-4">
            <div className="bg-white p-8 rounded-xl shadow-lg border border-gray-100 max-w-md w-full text-center">
              <div className="w-16 h-16 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center mx-auto mb-6">
                <FiShield size={32} />
              </div>
              <h2 className="text-2xl font-bold text-gray-800 mb-2">No Organization Joined</h2>
              <p className="text-gray-600 mb-8">
                To get started, you need to create a new organization or ask an administrator to add you to an existing one.
              </p>
              <div className="space-y-3">
                <button
                  onClick={() => { setEditOrgName(""); setEditOrgModal(true); }}
                  className="w-full py-3 px-4 bg-blue-600 text-white font-semibold rounded-lg hover:bg-blue-700 transition-colors flex items-center justify-center gap-2"
                >
                  <FiPlus /> Create New Organization
                </button>
                <button
                  onClick={handleLogout}
                  className="w-full py-2 px-4 text-gray-600 hover:text-red-500 font-medium transition-colors"
                >
                  Logout
                </button>
              </div>
            </div>
          </div>

          <Modal isOpen={editOrgModal} onClose={() => setEditOrgModal(false)} title="Create New Organization">
            <form onSubmit={async (e) => {
              e.preventDefault();
              try {
                await organizationApi.create({ name: editOrgName });
                alert("Organization request submitted! Please wait for a Super Admin to verify it.");
                window.location.reload();
              } catch (err) {
                alert(err.message);
              }
            }} className="space-y-4">
              <p className="text-sm text-gray-500 italic">
                Note: Creating a new organization requires verification by a platform Super Admin.
              </p>
              <input
                type="text"
                value={editOrgName}
                onChange={(e) => setEditOrgName(e.target.value)}
                placeholder="Unique organization name..."
                required
                className="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500"
              />
              <div className="flex justify-end gap-2 pt-2">
                <button type="button" onClick={() => setEditOrgModal(false)} className="px-4 py-2 text-gray-600">Cancel</button>
                <button type="submit" className="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">Submit Request</button>
              </div>
            </form>
          </Modal>
        </>
      );
    }

    if (!user?.orgVerified) {
      return (
        <div className="min-h-screen bg-gray-50 flex flex-col items-center justify-center p-4">
          <div className="bg-white p-8 rounded-xl shadow-lg border border-gray-100 max-w-md w-full text-center">
            <div className="w-16 h-16 bg-amber-100 text-amber-600 rounded-full flex items-center justify-center mx-auto mb-6">
              <FiCheck size={32} />
            </div>
            <h2 className="text-2xl font-bold text-gray-800 mb-2">Pending Verification</h2>
            <p className="text-gray-600 mb-4">
              Your account is pending verification by an admin.
            </p>
            <p className="text-sm text-gray-400 mb-8 italic">
              Once verified, you will have full access to create and manage categories.
            </p>
            <div className="space-y-3">
              <button
                onClick={() => window.location.reload()}
                className="w-full py-3 px-4 bg-gray-100 text-gray-700 font-semibold rounded-lg hover:bg-gray-200 transition-colors flex items-center justify-center gap-2"
              >
                <FiRefreshCw /> Check Status
              </button>
              <button
                onClick={handleLogout}
                className="w-full py-2 px-4 text-gray-600 hover:text-red-500 font-medium transition-colors"
              >
                Logout
              </button>
            </div>
          </div>
        </div>
      );
    }

  const handleDriveSyncNow = async () => {
    try {
      await wikiHubApi.setup();
      setDriveSyncPending(false);
    } catch (_) {}
  };

  return (
    <div className="min-h-screen bg-gray-100">
      {/* Drive sync pending banner */}
      {driveSyncPending && (
        <div className="bg-amber-50 border-b border-amber-200 px-4 py-2 flex items-center justify-between text-sm">
          <span className="text-amber-800">
            WikiHub Drive is out of sync — some recent changes haven't been uploaded.
          </span>
          <button
            onClick={handleDriveSyncNow}
            className="ml-4 text-amber-800 font-medium underline hover:text-amber-900"
          >
            Sync Now
          </button>
        </div>
      )}

      {/* Drive email mismatch dialog */}
      {pendingMismatch && (
        <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
          <div className="bg-white rounded-xl shadow-2xl max-w-md w-full p-6">
            <h2 className="text-lg font-semibold text-gray-900 mb-3">Different Google Account</h2>
            <p className="text-sm text-gray-600 mb-2">
              You selected <strong className="text-gray-900">{pendingMismatch.connectedEmail}</strong> but your DMS account uses <strong className="text-gray-900">{pendingMismatch.dmsEmail}</strong>.
            </p>
            <p className="text-sm text-gray-600 mb-5">
              This is fine if <strong>{pendingMismatch.connectedEmail}</strong> is your Google Drive account. WikiHub will sync using that Google account.
            </p>
            <div className="flex gap-3 justify-end">
              <button
                onClick={() => setPendingMismatch(null)}
                className="px-4 py-2 text-sm text-gray-600 hover:text-gray-900 border border-gray-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                onClick={confirmMismatch}
                disabled={googleDriveLoading}
                className="px-4 py-2 text-sm font-medium bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50"
              >
                {googleDriveLoading ? "Connecting…" : "Connect Anyway"}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Header */}
      <header className="bg-white shadow-sm border-b border-gray-200">
        <div className="max-w-7xl mx-auto px-4 py-3">
          <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div className="group relative flex items-center gap-2">
              <h1 className="text-xl font-bold text-gray-800 shrink-0">
                {user?.organizationName || "Document Management"}
              </h1>
              {isAdmin && (
                <button
                  onClick={() => {
                    setEditOrgName(user?.organizationName || "");
                    setEditOrgModal(true);
                  }}
                  className="opacity-0 group-hover:opacity-100 transition-opacity p-1.5 text-gray-400 hover:text-blue-600 rounded-md hover:bg-gray-100"
                  title="Edit organization name"
                >
                  <FiEdit2 size={16} />
                </button>
              )}
            </div>

            <div className="w-full md:w-auto">
              <div className="flex items-center gap-2">
                {/* Notification bell */}
                <div className="relative">
                  <button
                    onClick={() => setNotifPanelOpen((p) => !p)}
                    className="relative flex items-center gap-1 px-3 py-2 text-sm text-gray-600 hover:text-gray-800 border border-gray-300 rounded-md hover:bg-gray-50"
                    title="Notifications"
                  >
                    <FiBell size={14} />
                    {unreadCount > 0 && (
                      <span className="absolute -top-1 -right-1 w-4 h-4 bg-red-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center">
                        {unreadCount > 9 ? "9+" : unreadCount}
                      </span>
                    )}
                  </button>
                  {notifPanelOpen && (
                    <NotificationsPanel onClose={() => setNotifPanelOpen(false)} />
                  )}
                </div>
                <button
                  onClick={() => navigate("/settings")}
                  className="flex items-center gap-1 px-3 py-2 text-sm text-gray-600 hover:text-gray-800 border border-gray-300 rounded-md hover:bg-gray-50"
                  title="Account Settings"
                >
                  <FiSettings size={14} />
                </button>
                <button
                  onClick={handleReset}
                  className="flex items-center gap-1 px-3 py-2 text-sm text-gray-600 hover:text-gray-800 border border-gray-300 rounded-md hover:bg-gray-50"
                  title="Reload data"
                >
                  <FiRefreshCw size={14} />
                </button>
                {isAdmin && (
                  <>
                    <button
                      onClick={() => navigate("/admin/users")}
                      className="relative flex items-center gap-1 px-3 py-2 text-sm bg-purple-600 text-white rounded-md hover:bg-purple-700 transition-colors"
                    >
                      <FiShield size={14} /> Manage Users
                      {pendingUserCount > 0 && (
                        <span className="ml-1 bg-white text-purple-700 text-xs font-bold px-1.5 py-0.5 rounded-full">
                          {pendingUserCount}
                        </span>
                      )}
                    </button>
                    <button
                      onClick={() => navigate("/admin/settings")}
                      className="flex items-center gap-1 px-3 py-2 text-sm bg-gray-100 text-gray-700 border border-gray-200 rounded-md hover:bg-gray-200 transition-colors"
                    >
                      <FiSettings size={14} /> Org Settings
                    </button>
                  </>
                )}
                <button
                  onClick={() => setFeedbackModalOpen(true)}
                  className="flex items-center justify-center w-9 h-9 text-gray-500 hover:text-blue-600 border border-gray-300 rounded-md hover:bg-blue-50 transition-colors"
                  title="Send Feedback"
                >
                  <FiHelpCircle size={16} />
                </button>
                <button
                  onClick={handleLogout}
                  className="flex items-center gap-1 px-3 py-2 text-sm text-gray-600 hover:text-red-600 border border-gray-300 rounded-md hover:bg-gray-50"
                >
                  <FiLogOut size={14} /> Logout
                </button>
              </div>
            </div>
          </div>
        </div>
      </header>

      <main className="max-w-7xl mx-auto px-4 py-6">
        {/* 2FA security banner */}
        {twoFaEnabled === false && !twoFaBannerDismissed && (
          <div className="mb-3 flex items-center gap-3 px-4 py-3 bg-amber-50 border border-amber-300 rounded-lg text-sm text-amber-900">
            <FiShield size={15} className="shrink-0 text-amber-600" />
            <span className="flex-1">
              <strong>Your account is not protected by Two-Factor Authentication.</strong>{" "}
              Enable 2FA to secure your account against unauthorised access.
            </span>
            <button
              onClick={() => navigate("/settings", { state: { scrollTo: "2fa" } })}
              className="shrink-0 px-3 py-1 text-xs font-semibold bg-amber-600 text-white rounded-md hover:bg-amber-700 transition-colors"
            >
              Enable 2FA
            </button>
            <button
              onClick={() => setTwoFaBannerDismissed(true)}
              className="shrink-0 text-amber-400 hover:text-amber-700 text-lg leading-none"
              title="Dismiss"
            >&times;</button>
          </div>
        )}

        {/* Google OAuth setup banner — owner only, shown when not configured */}
        {isOwner && !googleConfigured && !googleBannerDismissed && (
          <div className="mb-3 flex items-center gap-3 px-4 py-3 bg-blue-50 border border-blue-300 rounded-lg text-sm text-blue-900">
            <FiShield size={15} className="shrink-0 text-blue-600" />
            <span className="flex-1">
              <strong>Google sign-in is not configured.</strong>{" "}
              Set up Google OAuth to allow users to log in with their Google account.
            </span>
            <button
              onClick={() => navigate("/settings", { state: { scrollTo: "google-oauth" } })}
              className="shrink-0 px-3 py-1 text-xs font-semibold bg-blue-600 text-white rounded-md hover:bg-blue-700 transition-colors"
            >
              Set up Google
            </button>
            <button
              onClick={() => setGoogleBannerDismissed(true)}
              className="shrink-0 text-blue-400 hover:text-blue-700 text-lg leading-none"
              title="Dismiss"
            >&times;</button>
          </div>
        )}

        {/* Announcement banners */}
        {announcements.length > 0 && (
          <div className="mb-4 space-y-2">
            {announcements.map((a) => (
              <div key={a.id} className="flex items-start gap-3 p-3 bg-blue-50 border border-blue-200 rounded-lg text-sm text-blue-800">
                <FiBell size={14} className="shrink-0 mt-0.5 text-blue-500" />
                <span className="flex-1">{a.message}</span>
                <button onClick={() => dismissAnnouncement(a.id)}
                  className="shrink-0 text-blue-400 hover:text-blue-600 text-lg leading-none">&times;</button>
              </div>
            ))}
          </div>
        )}

        {/* Update available banner (owner only) */}
        {isOwner && updateInfo && !updateBannerDismissed && (
          <div className="mb-4 flex items-center gap-3 p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-800">
            <span className="flex-1">
              <strong>WikiHub v{updateInfo.latest} is available.</strong>
              {updateInfo.publishedAt && <span className="text-green-600 ml-1">({updateInfo.publishedAt})</span>}
              {" "}
              <button
                onClick={() => setUpdateModalOpen(true)}
                className="underline font-semibold hover:text-green-900"
              >
                View &amp; Update
              </button>
            </span>
            <button
              onClick={() => setUpdateBannerDismissed(true)}
              className="shrink-0 text-green-400 hover:text-green-600 text-lg leading-none"
              title="Dismiss"
            >&times;</button>
          </div>
        )}

        {/* Force password change modal */}
        {forcePwModal && (
          <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
            <div className="bg-white rounded-2xl shadow-xl w-full max-w-sm p-6">
              <h2 className="text-lg font-bold text-gray-900 mb-1">Set a new password</h2>
              <p className="text-sm text-gray-500 mb-5">An administrator has reset your password. You must set a new password before continuing.</p>
              <form onSubmit={handleForcePwSubmit} className="space-y-4">
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">New password</label>
                  <input type="password" required minLength={6} value={forcePwNew}
                    onChange={(e) => setForcePwNew(e.target.value)}
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-blue-500" />
                </div>
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-1">Confirm password</label>
                  <input type="password" required value={forcePwConfirm}
                    onChange={(e) => setForcePwConfirm(e.target.value)}
                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-blue-500" />
                </div>
                {forcePwError && <p className="text-sm text-red-600">{forcePwError}</p>}
                <button type="submit" disabled={forcePwSaving}
                  className="w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 text-sm font-medium">
                  {forcePwSaving ? "Saving…" : "Set Password"}
                </button>
              </form>
            </div>
          </div>
        )}

        {/* Toolbar row */}
        <div className="mb-3 flex items-center gap-2">
          {/* Archive dropdown — all users */}
          <div ref={archiveRef} className="relative shrink-0">
            <button
              onClick={() => setArchiveOpen((o) => !o)}
              className={`flex items-center gap-1.5 px-3 py-2 text-sm border rounded-md transition-colors ${archiveOpen
                ? "bg-gray-100 text-gray-800 border-gray-400"
                : "text-gray-600 border-gray-300 hover:bg-gray-50"
                }`}
              title="Browse archived categories"
            >
              <FiArchive size={15} />
              <span className="hidden sm:inline">Archive</span>
            </button>

            {archiveOpen && (
              <div className="absolute left-0 top-full mt-1 z-50 bg-white border border-gray-200 rounded-lg shadow-xl w-80">
                {/* Search */}
                <div className="p-2 border-b border-gray-100">
                  <div className="relative">
                    <FiSearch className="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" size={13} />
                    <input
                      type="text"
                      placeholder={archiveTab === "categories" ? "Search categories..." : "Search links..."}
                      autoFocus
                      value={archiveSearch}
                      onChange={(e) => setArchiveSearch(e.target.value)}
                      className="w-full pl-8 pr-3 py-1.5 text-sm border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                    />
                  </div>
                </div>
                {/* Tab bar */}
                <div className="flex p-1 gap-1 border-b border-gray-100">
                  <button
                    onClick={() => { setArchiveTab("categories"); setArchiveSearch(""); }}
                    className={`flex-1 py-1.5 text-xs font-medium rounded transition-colors ${
                      archiveTab === "categories" ? "bg-gray-100 text-gray-800" : "text-gray-500 hover:text-gray-700"
                    }`}
                  >
                    Categories
                  </button>
                  <button
                    onClick={() => { setArchiveTab("links"); setArchiveSearch(""); }}
                    className={`flex-1 py-1.5 text-xs font-medium rounded transition-colors ${
                      archiveTab === "links" ? "bg-gray-100 text-gray-800" : "text-gray-500 hover:text-gray-700"
                    }`}
                  >
                    Links {archivedLinks.length > 0 && (
                      <span className="ml-1 text-gray-400">({archivedLinks.length})</span>
                    )}
                  </button>
                </div>
                {/* List */}
                <div className="max-h-72 overflow-y-auto divide-y divide-gray-50">
                  {archiveTab === "categories" ? (
                    archiveFiltered.length === 0 ? (
                      <p className="text-sm text-gray-400 text-center py-6">
                        {availableCategories.length === 0
                          ? "All categories are on your dashboard"
                          : "No categories match your search"}
                      </p>
                    ) : (
                      archiveFiltered.map((cat) => (
                        <div key={cat.id} className="flex items-center justify-between px-3 py-2 hover:bg-gray-50">
                          <span className="text-sm text-gray-800 truncate">{cat.title}</span>
                          <div className="flex items-center gap-1 shrink-0 ml-2">
                            <button
                              onClick={() => handleArchiveAdd(cat.id)}
                              className="flex items-center gap-1 px-2 py-1 text-xs bg-blue-600 text-white rounded hover:bg-blue-700 transition-colors whitespace-nowrap"
                            >
                              <FiPlus size={12} /> Add to Dashboard
                            </button>
                            {isAdmin && (
                              <button
                                onClick={() => handleArchiveDelete(cat)}
                                className="p-1 text-red-400 hover:text-red-600 hover:bg-red-50 rounded transition-colors"
                                title="Delete permanently"
                              >
                                <FiTrash2 size={13} />
                              </button>
                            )}
                          </div>
                        </div>
                      ))
                    )
                  ) : (
                    archivedLinksFiltered.length === 0 ? (
                      <p className="text-sm text-gray-400 text-center py-6">
                        {archivedLinks.length === 0
                          ? "No archived links"
                          : "No links match your search"}
                      </p>
                    ) : (
                      archivedLinksFiltered.map((link) => (
                        <div key={link.id} className="flex items-center justify-between px-3 py-2 hover:bg-gray-50">
                          <div className="min-w-0 flex-1">
                            <p className="text-sm text-gray-800 truncate">{link.title}</p>
                            <p className="text-xs text-gray-400 truncate">{link.categoryTitle}</p>
                          </div>
                          <div className="flex items-center gap-1 shrink-0 ml-2">
                            <button
                              onClick={() => handleLinkRestore(link.id)}
                              className="flex items-center gap-1 px-2 py-1 text-xs bg-blue-600 text-white rounded hover:bg-blue-700 transition-colors whitespace-nowrap"
                              title="Restore link"
                            >
                              <FiRotateCcw size={12} /> Restore
                            </button>
                            {isAdmin && (
                              <button
                                onClick={() => handleArchivedLinkDelete(link)}
                                className="p-1 text-red-400 hover:text-red-600 hover:bg-red-50 rounded transition-colors"
                                title="Delete permanently"
                              >
                                <FiTrash2 size={13} />
                              </button>
                            )}
                          </div>
                        </div>
                      ))
                    )
                  )}
                </div>
              </div>
            )}
          </div>

          {/* Quick Export / Import */}
          {isOwner && <div ref={exportImportMenuRef} className="relative shrink-0">
            <button
              onClick={() => setExportImportMenuOpen((o) => !o)}
              className={`flex items-center gap-1.5 px-3 py-2 text-sm border rounded-md transition-colors ${exportImportMenuOpen
                ? "bg-gray-100 text-gray-800 border-gray-400"
                : "text-gray-600 border-gray-300 hover:bg-gray-50"
                }`}
              title="Export or Import categories"
            >
              <FiUpload size={15} />
              <span className="hidden sm:inline">Export / Import</span>
            </button>

            {exportImportMenuOpen && (
              <div className="absolute left-0 top-full mt-1 z-50 bg-white border border-gray-200 rounded-lg shadow-xl w-48 py-1">
                <button
                  onClick={() => { setExportInitialTab("export"); setExportModalOpen(true); setExportImportMenuOpen(false); }}
                  className="w-full flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors"
                >
                  <SiGoogledrive size={14} className="text-gray-400" />
                  Export to Drive
                </button>
                <button
                  onClick={() => { setExportInitialTab("import"); setExportModalOpen(true); setExportImportMenuOpen(false); }}
                  className="w-full flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors"
                >
                  <FiDownload size={14} className="text-gray-400" />
                  Import from Drive
                </button>
              </div>
            )}
          </div>}

          {/* Sync with Drive — admin only */}
          {isAdmin && (
            <div className="flex items-center gap-2">
              <button
                onClick={handleSyncDrive}
                disabled={syncing}
                className={`flex items-center gap-1.5 px-3 py-2 text-sm border rounded-md transition-colors ${syncing
                  ? "bg-gray-50 text-gray-400 border-gray-200 cursor-not-allowed"
                  : "text-blue-600 border-blue-200 hover:bg-blue-50"
                  }`}
                title="Create a Google Drive backup for this organization"
              >
                <SiGoogledrive size={15} className={syncing ? "animate-pulse" : ""} />
                <span className="hidden sm:inline">
                  {syncing ? "Syncing..." : "Sync with Drive"}
                </span>
                <InfoTooltip text="Bulk export all categories and links to a secure Google Drive folder. Changes in DMS will sync to Drive automatically." />
              </button>
            </div>
          )}

          {/* Add Category — admin only */}
          {isAdmin && (
            <button
              onClick={() => { setNewCatTitle(""); setAddCatModal(true); }}
              className="flex items-center gap-1 px-3 py-2 text-sm bg-blue-600 text-white rounded-md hover:bg-blue-700 transition-colors shrink-0"
            >
              <FiPlus size={16} />
              <span className="hidden sm:inline">Add Category</span>
            </button>
          )}

          {/* Search bar — grows */}
          <div className="relative flex-1">
            <FiSearch className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none" size={16} />
            <input
              type="text"
              placeholder="Search categories or links..."
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              className="w-full pl-9 pr-9 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            />
            {isSearching && (
              <button
                onClick={() => setSearchQuery("")}
                className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 transition-colors"
                title="Clear search"
              >
                <FiX size={14} />
              </button>
            )}
          </div>

          {/* Select — admin only */}
          {isAdmin && (
            <div className="relative shrink-0">
              <button
                onClick={() => {
                  setIsSelecting(!isSelecting);
                  setSelectedIds([]);
                  if (!isSelecting) dismissSelectHint();
                }}
                title="Select multiple categories for bulk delete, remove, or export"
                className={`flex items-center gap-1.5 px-3 py-2 text-sm rounded-md border transition-colors ${isSelecting
                  ? "bg-gray-800 text-white border-gray-800 hover:bg-gray-700"
                  : "text-gray-600 border-gray-300 hover:bg-gray-50"
                  }`}
              >
                <FiCheckSquare size={14} />
                {isSelecting ? "Cancel" : "Select"}
              </button>

              {/* First-time hint callout */}
              {showSelectHint && !isSelecting && (
                <div className="absolute right-0 top-full mt-2 z-50 w-64 bg-gray-900 text-white rounded-lg shadow-xl p-3 text-xs">
                  {/* Caret pointing up at the button */}
                  <div className="absolute -top-1.5 right-5 w-3 h-3 bg-gray-900 rotate-45" />
                  <div className="flex items-start justify-between gap-2 mb-1">
                    <span className="font-semibold text-blue-300">Bulk select</span>
                    <button
                      onClick={dismissSelectHint}
                      className="text-gray-400 hover:text-white transition-colors mt-0.5"
                      aria-label="Dismiss tip"
                    >
                      <FiX size={12} />
                    </button>
                  </div>
                  <p className="text-gray-300 leading-relaxed">
                    Choose multiple categories at once to delete, remove from your dashboard, or export them in one go.
                  </p>
                </div>
              )}
            </div>
          )}
        </div>

        {isSearching && (
          <p className="mb-3 text-xs text-gray-400">
            {filteredCategories.length === 0
              ? "No results"
              : `${filteredCategories.length} categor${filteredCategories.length === 1 ? "y" : "ies"} matched`}
          </p>
        )}

        {/* Bulk action bar */}
        {isSelecting && (
          <div className="mb-4 flex flex-wrap items-center gap-2 px-4 py-3 bg-blue-50 border border-blue-200 rounded-lg">
            <label className="flex items-center gap-2 cursor-pointer">
              <input
                type="checkbox"
                checked={
                  filteredCategories.length > 0 &&
                  selectedIds.length === filteredCategories.length
                }
                ref={(el) => {
                  if (el)
                    el.indeterminate =
                      selectedIds.length > 0 &&
                      selectedIds.length < filteredCategories.length;
                }}
                onChange={() => {
                  if (selectedIds.length === filteredCategories.length) {
                    setSelectedIds([]);
                  } else {
                    setSelectedIds(filteredCategories.map((c) => c.id));
                  }
                }}
                className="w-4 h-4 accent-blue-600 cursor-pointer"
              />
              <span className="text-sm font-medium text-blue-700">
                {selectedIds.length} selected
              </span>
            </label>
            <div className="flex items-center gap-2 ml-auto">
              <button
                onClick={handleBulkDelete}
                disabled={selectedIds.length === 0}
                className="px-3 py-1.5 text-sm bg-red-600 text-white rounded-md hover:bg-red-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
              >
                Delete
              </button>
              <button
                onClick={handleBulkRemove}
                disabled={selectedIds.length === 0}
                className="px-3 py-1.5 text-sm bg-orange-500 text-white rounded-md hover:bg-orange-600 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
              >
                Remove
              </button>
              <button
                onClick={handleBulkExport}
                disabled={selectedIds.length === 0}
                className="px-3 py-1.5 text-sm bg-green-600 text-white rounded-md hover:bg-green-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
              >
                Export
              </button>
              <button
                onClick={() => { setIsSelecting(false); setSelectedIds([]); }}
                className="px-3 py-1.5 text-sm text-gray-600 hover:text-gray-800 border border-gray-300 rounded-md hover:bg-gray-50 transition-colors"
              >
                Cancel
              </button>
            </div>
          </div>
        )}

        {catLoading && (
          <div className="text-center py-20 text-gray-400">
            <p className="text-lg">Loading categories...</p>
          </div>
        )}
        {catError && !catLoading && (
          <div className="text-center py-20">
            <p className="text-red-500 mb-3">{catError}</p>
            <button
              onClick={resetData}
              className="px-4 py-2 text-sm bg-blue-600 text-white rounded-md hover:bg-blue-700"
            >
              Retry
            </button>
          </div>
        )}
        {!catLoading && !catError && (
          <>
            <DndContext
              sensors={sensors}
              collisionDetection={closestCenter}
              onDragStart={handleDragStart}
              onDragMove={handleDragMove}
              onDragEnd={handleDragEnd}
              onDragCancel={handleDragCancel}
            >
              <SortableContext
                items={filteredCategories.map((c) => c.id)}
                strategy={rectSortingStrategy}
              >
                <div className="relative">
                  <div
                    ref={gridRef}
                    className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4"
                  >
                    {filteredCategories.map((cat, index) => (
                      <CategoryCard
                        key={cat.id}
                        category={cat}
                        displayIndex={index + 1}
                        displacement={getDisplacement(index)}
                        isDragActive={activeCatId !== null}
                        linkInsertionInfo={
                          linkInsertionInfo?.categoryId === cat.id
                            ? linkInsertionInfo
                            : null
                        }
                        isLinkDragActive={activeLinkData !== null}
                        activeMenuId={activeMenuId}
                        setActiveMenuId={setActiveMenuId}
                        forceExpanded={isSearching}
                        isSelecting={isSelecting}
                        isSelected={selectedIds.includes(cat.id)}
                        onToggleSelect={toggleSelect}
                      />
                    ))}
                  </div>
                  {/* Gap indicator between split cards */}
                  {insertionIndex !== null &&
                    (() => {
                      const style = getIndicatorStyle();
                      if (!style) return null;
                      // Scale to 80% and center within the original bounds
                      const w = style.width;
                      const h = style.height;
                      const scaledW = w * 0.95;
                      const scaledH = h * 0.95;
                      return (
                        <div
                          style={{
                            ...style,
                            width: scaledW,
                            height: scaledH,
                            left: style.left + (w - scaledW) / 2,
                            top: style.top + (h - scaledH) / 2,
                            borderRadius: 8,
                            background: "rgb(209, 250, 229)",
                            border: "2px dashed rgb(134, 239, 172)",
                            opacity: 0.85,
                            boxShadow: "0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.04)",
                          }}
                          className="transition-all duration-300 ease-out"
                        />
                      );
                    })()}
                </div>
              </SortableContext>

              {/* Drag overlay — the floating card that follows the cursor */}
              <DragOverlay
                dropAnimation={null}
                style={{ pointerEvents: "none" }}
                modifiers={activeLinkData ? [restrictToParent] : []}
              >
                <div style={{ cursor: "grabbing" }}>
                  {activeCatId ? (
                    <CategoryCardOverlay
                      category={categories.find((c) => c.id === activeCatId)}
                      isExpanded={isCardExpanded(activeCatId)}
                    />
                  ) : activeLinkData ? (
                    <div className="bg-white px-3 py-1.5 rounded text-sm border border-blue-200 shadow-lg text-blue-600 ring-2 ring-blue-100">
                      {activeLinkData.title}
                    </div>
                  ) : null}
                </div>
              </DragOverlay>
            </DndContext>

            {filteredCategories.length === 0 && (
              <div className="text-center py-20 text-gray-400">
                {isSearching ? (
                  <>
                    <p className="text-lg">No results for "{searchQuery}"</p>
                    <p className="text-sm mt-1">Try a different search term</p>
                  </>
                ) : (
                  <>
                    <p className="text-lg">No categories yet</p>
                    <p className="text-sm mt-1">Click "Add Category" to get started</p>
                  </>
                )}
              </div>
            )}
          </>
        )}
      </main>

      {/* Onboarding / Terms + 2FA Modal — shown every login session */}
      <OnboardingModal
        isOpen={showOnboarding}
        onClose={() => {
          localStorage.setItem(`onboarding_v1_done_${user?.id}_${user?.createdAt ?? ''}`, "1");
          setShowOnboarding(false);
        }}
      />

      {/* Add Category Modal */}
      <Modal
        isOpen={addCatModal}
        onClose={() => {
          setAddCatModal(false);
          setNewCatVisibility("public");
          setNewCatGrantedRoles(new Set());
        }}
        title="Add New Category"
      >
        <form onSubmit={handleAddCategory} className="space-y-3">
          <input
            type="text"
            value={newCatTitle}
            onChange={(e) => setNewCatTitle(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
            placeholder="Category title"
            autoFocus
          />
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Description
            </label>
            <textarea
              value={newCatDesc}
              onChange={(e) => setNewCatDesc(e.target.value)}
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
              rows={2}
              placeholder="Category description..."
            />
          </div>
          {isAdmin && (
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Visibility</label>
              <div className="flex gap-2">
                {["public", "draft", "restricted"].map((v) => (
                  <button
                    key={v}
                    type="button"
                    onClick={() => setNewCatVisibility(v)}
                    className={`flex-1 px-2 py-1.5 text-sm rounded-md border capitalize transition-colors ${
                      newCatVisibility === v
                        ? "bg-blue-600 text-white border-blue-600"
                        : "border-gray-300 text-gray-600 hover:border-blue-400"
                    }`}
                  >
                    {v}
                  </button>
                ))}
              </div>
            </div>
          )}
          {isAdmin && newCatVisibility === "restricted" && (
            <div className="border border-gray-200 rounded-lg p-3 bg-gray-50">
              <p className="text-xs font-medium text-gray-500 uppercase tracking-wide flex items-center gap-1 mb-2">
                <FiLock size={10} /> Who can view
              </p>
              {modalRolesLoading ? (
                <p className="text-xs text-gray-400">Loading roles…</p>
              ) : (
                <>
                  <select
                    value=""
                    onChange={(e) => {
                      const v = e.target.value;
                      if (v) setNewCatGrantedRoles((prev) => new Set([...prev, v]));
                    }}
                    className="w-full px-3 py-2 text-sm border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:outline-none"
                  >
                    <option value="">+ Add role…</option>
                    {[
                      { label: "Admins only (ROLE_ADMIN)", value: "ROLE_ADMIN" },
                      ...modalRoles.map((r) => ({ label: r.name, value: r.name })),
                    ]
                      .filter((r) => !newCatGrantedRoles.has(r.value))
                      .map((r) => (
                        <option key={r.value} value={r.value}>{r.label}</option>
                      ))}
                  </select>
                  {newCatGrantedRoles.size > 0 && (
                    <div className="mt-2 flex flex-wrap gap-1.5">
                      {[...newCatGrantedRoles].map((name) => (
                        <span
                          key={name}
                          className="inline-flex items-center gap-1 px-2 py-0.5 text-xs bg-blue-100 text-blue-800 rounded-full font-medium"
                        >
                          {name}
                          <button
                            type="button"
                            onClick={() => setNewCatGrantedRoles((prev) => {
                              const next = new Set(prev);
                              next.delete(name);
                              return next;
                            })}
                            className="text-blue-500 hover:text-red-500 transition-colors"
                          >
                            <FiX size={10} />
                          </button>
                        </span>
                      ))}
                    </div>
                  )}
                  {newCatGrantedRoles.size === 0 && (
                    <p className="mt-1.5 text-xs text-amber-600">No roles selected — nobody can view this category.</p>
                  )}
                </>
              )}
            </div>
          )}
          <div className="flex justify-end gap-2">
            <button
              type="button"
              onClick={() => {
                setAddCatModal(false);
                setNewCatVisibility("public");
                setNewCatGrantedRoles(new Set());
              }}
              className="px-4 py-2 text-sm text-gray-600 hover:text-gray-800"
            >
              Cancel
            </button>
            <button
              type="submit"
              className="px-4 py-2 text-sm bg-blue-600 text-white rounded-md hover:bg-blue-700"
            >
              Create
            </button>
          </div>
        </form>
      </Modal>

      {/* Edit Organization Name Modal */}
      <Modal
        isOpen={editOrgModal}
        onClose={() => setEditOrgModal(false)}
        title="Edit Organization Name"
      >
        <form onSubmit={handleUpdateOrgName} className="space-y-3">
          <input
            type="text"
            value={editOrgName}
            onChange={(e) => setEditOrgName(e.target.value)}
            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
            placeholder="Organization name"
            autoFocus
          />
          <div className="flex justify-end gap-2">
            <button
              type="button"
              onClick={() => setEditOrgModal(false)}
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

      {/* Export / Import Modal */}
      <ExportImportModal
        isOpen={exportModalOpen}
        onClose={() => { setExportModalOpen(false); setExportInitialTab("export"); }}
        initialTab={exportInitialTab}
      />

      {/* Feedback Modal */}
      <FeedbackModal
        isOpen={feedbackModalOpen}
        onClose={() => setFeedbackModalOpen(false)}
      />

      {/* Update Modal (owner only) */}
      {updateModalOpen && updateInfo && (
        <UpdateModal
          versionInfo={updateInfo}
          onClose={() => setUpdateModalOpen(false)}
        />
      )}
    </div>
  );
}
