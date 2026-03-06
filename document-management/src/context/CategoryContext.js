// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import {
  createContext,
  useContext,
  useState,
  useCallback,
  useEffect,
} from "react";
import { useAuth } from "./AuthContext";
import { useToast } from "./ToastContext";
import { categoryApi, linkApi } from "../services/api";

const CategoryContext = createContext(null);

let tempIdCounter = 0;
function tempId() {
  return --tempIdCounter; // negative IDs so they never collide with server IDs
}

export function CategoryProvider({ children }) {
  const { isAuthenticated } = useAuth();
  const { addToast } = useToast();

  const [categories, setCategories] = useState([]);
  const [availableCategories, setAvailableCategories] = useState([]);
  const [archivedLinks, setArchivedLinks] = useState([]);
  const [catLoading, setCatLoading] = useState(false);
  const [catError, setCatError] = useState(null);

  // ── Fetch dashboard on auth ──
  const fetchDashboard = useCallback(async () => {
    setCatLoading(true);
    setCatError(null);
    try {
      const data = await categoryApi.getDashboard();
      setCategories(data);
    } catch (err) {
      setCatError(err.message);
    } finally {
      setCatLoading(false);
    }
  }, []);

  // ── Fetch available categories (for dropdown) ──
  const fetchAvailableCategories = useCallback(async () => {
    try {
      const data = await categoryApi.getAvailable();
      setAvailableCategories(data);
    } catch (err) {
      console.error("Failed to fetch available categories:", err);
    }
  }, []);

  // ── Archived links ──
  const fetchArchivedLinks = useCallback(async () => {
    try {
      const data = await linkApi.getArchivedLinks();
      setArchivedLinks(data);
    } catch (err) {
      console.error("Failed to fetch archived links:", err);
    }
  }, []);

  const archiveLink = useCallback(async (categoryId, linkId) => {
    // Optimistically remove from dashboard
    setCategories((prev) =>
      prev.map((c) =>
        c.id === categoryId ? { ...c, links: c.links.filter((l) => l.id !== linkId) } : c
      )
    );
    try {
      await linkApi.archiveLink(linkId);
      fetchArchivedLinks();
    } catch (err) {
      addToast("Failed to archive link — it has been restored to your dashboard.", "error");
      fetchDashboard();
      throw err;
    }
  }, [addToast, fetchArchivedLinks, fetchDashboard]);

  const restoreLink = useCallback(async (linkId) => {
    // Optimistically remove from archived list
    setArchivedLinks((prev) => prev.filter((l) => l.id !== linkId));
    try {
      await linkApi.restoreLink(linkId);
      fetchDashboard();
    } catch (err) {
      addToast("Failed to restore link. Please try again.", "error");
      fetchArchivedLinks();
      throw err;
    }
  }, [addToast, fetchDashboard, fetchArchivedLinks]);

  const deleteArchivedLink = useCallback(async (linkId) => {
    setArchivedLinks((prev) => prev.filter((l) => l.id !== linkId));
    try {
      await linkApi.deleteLink(linkId);
    } catch (err) {
      addToast("Failed to delete link. Please try again.", "error");
      fetchArchivedLinks();
      throw err;
    }
  }, [addToast, fetchArchivedLinks]);

  useEffect(() => {
    if (isAuthenticated) {
      fetchDashboard();
      fetchAvailableCategories();
    } else {
      setCategories([]);
      setAvailableCategories([]);
    }
  }, [isAuthenticated, fetchDashboard, fetchAvailableCategories]);

  // ── Category CRUD ──

  const addCategory = useCallback(async (title, description = "") => {
    const tid = tempId();
    const optimistic = { id: tid, title, description, links: [] };

    setCategories((prev) => [...prev, optimistic]);

    try {
      const created = await categoryApi.createCategory(title, description);
      setCategories((prev) =>
        prev.map((c) => (c.id === tid ? { ...created, links: created.links || [] } : c))
      );
      return created;
    } catch (err) {
      setCategories((prev) => prev.filter((c) => c.id !== tid));
      addToast("Category could not be saved and was removed. Please try again.", "error");
      throw err;
    }
  }, [addToast]);

  const updateCategory = useCallback(async (categoryId, title, description = "") => {
    let oldTitle, oldDesc;
    setCategories((prev) =>
      prev.map((c) => {
        if (c.id !== categoryId) return c;
        oldTitle = c.title;
        oldDesc = c.description;
        return { ...c, title, description };
      })
    );

    try {
      await categoryApi.renameCategory(categoryId, title, description);
    } catch (err) {
      if (oldTitle !== undefined) {
        setCategories((prev) =>
          prev.map((c) => (c.id === categoryId ? { ...c, title: oldTitle, description: oldDesc } : c))
        );
      }
      addToast("Category rename failed — your original title has been restored.", "error");
      throw err;
    }
  }, [addToast]);

  const removeCategoryFromDashboard = useCallback(async (categoryId) => {
    setCategories((prev) => prev.filter((c) => c.id !== categoryId));

    try {
      await categoryApi.removeFromDashboard(categoryId);
      fetchAvailableCategories();
    } catch (err) {
      addToast("Failed to remove category — it has been restored to your dashboard.", "error");
      fetchDashboard();
      throw err;
    }
  }, [addToast, fetchAvailableCategories, fetchDashboard]);

  const deleteCategoryPermanently = useCallback(async (categoryId) => {
    setCategories((prev) => prev.filter((c) => c.id !== categoryId));
    setAvailableCategories((prev) => prev.filter((c) => c.id !== categoryId));

    try {
      await categoryApi.deleteCategory(categoryId);
    } catch (err) {
      addToast("Failed to delete category — it has been restored.", "error");
      fetchDashboard();
      fetchAvailableCategories();
      throw err;
    }
  }, [addToast, fetchDashboard, fetchAvailableCategories]);

  const addExistingCategoryToDashboard = useCallback(async (categoryId) => {
    const catToAdd = availableCategories.find(c => c.id === categoryId);
    if (!catToAdd) return;

    setAvailableCategories(prev => prev.filter(c => c.id !== categoryId));
    setCategories(prev => [...prev, { ...catToAdd, links: catToAdd.links || [] }]);

    try {
      await categoryApi.addToDashboard(categoryId);
    } catch (err) {
      addToast("Failed to add category to your dashboard. Please try again.", "error");
      fetchDashboard();
      fetchAvailableCategories();
      throw err;
    }
  }, [addToast, availableCategories, fetchDashboard, fetchAvailableCategories]);

  const bulkRemoveFromDashboard = useCallback(async (ids) => {
    setCategories((prev) => prev.filter((c) => !ids.includes(c.id)));

    try {
      await categoryApi.bulkCategoryAction("remove", ids);
      fetchAvailableCategories();
    } catch (err) {
      addToast("Failed to remove selected categories — they have been restored.", "error");
      fetchDashboard();
      fetchAvailableCategories();
      throw err;
    }
  }, [addToast, fetchDashboard, fetchAvailableCategories]);

  const bulkDeletePermanently = useCallback(async (ids) => {
    setCategories((prev) => prev.filter((c) => !ids.includes(c.id)));
    setAvailableCategories((prev) => prev.filter((c) => !ids.includes(c.id)));

    try {
      await categoryApi.bulkCategoryAction("delete", ids);
    } catch (err) {
      addToast("Failed to delete selected categories — they have been restored.", "error");
      fetchDashboard();
      fetchAvailableCategories();
      throw err;
    }
  }, [addToast, fetchDashboard, fetchAvailableCategories]);

  const importCategories = useCallback(async (jsonData, resolutions = {}) => {
    const result = await categoryApi.importCategories({ ...jsonData, resolutions });
    await fetchDashboard();
    await fetchAvailableCategories();
    return result;
  }, [fetchDashboard, fetchAvailableCategories]);

  // ── Link CRUD ──

  const addLink = useCallback(async (categoryId, title, url, description = "") => {
    const tid = tempId();
    const optimisticLink = { id: tid, title, url, description };

    setCategories((prev) =>
      prev.map((c) =>
        c.id === categoryId
          ? { ...c, links: [...c.links, optimisticLink] }
          : c
      )
    );

    try {
      const created = await linkApi.createLink(categoryId, title, url, description);
      setCategories((prev) =>
        prev.map((c) =>
          c.id === categoryId
            ? { ...c, links: c.links.map((l) => (l.id === tid ? created : l)) }
            : c
        )
      );
    } catch (err) {
      setCategories((prev) =>
        prev.map((c) =>
          c.id === categoryId
            ? { ...c, links: c.links.filter((l) => l.id !== tid) }
            : c
        )
      );
      addToast("Link could not be saved and was removed. Please try again.", "error");
      throw err;
    }
  }, [addToast]);

  const updateLink = useCallback(async (categoryId, linkId, title, url, description = "") => {
    let oldLink;
    setCategories((prev) =>
      prev.map((c) => {
        if (c.id !== categoryId) return c;
        return {
          ...c,
          links: c.links.map((l) => {
            if (l.id !== linkId) return l;
            oldLink = l;
            return { ...l, title, url, description };
          }),
        };
      })
    );

    try {
      const updated = await linkApi.updateLink(linkId, title, url, description);
      setCategories((prev) =>
        prev.map((c) =>
          c.id === categoryId
            ? { ...c, links: c.links.map((l) => (l.id === linkId ? updated : l)) }
            : c
        )
      );
    } catch (err) {
      if (oldLink) {
        setCategories((prev) =>
          prev.map((c) =>
            c.id === categoryId
              ? { ...c, links: c.links.map((l) => (l.id === linkId ? oldLink : l)) }
              : c
          )
        );
      }
      addToast("Link update failed — your original details have been restored.", "error");
      throw err;
    }
  }, [addToast]);

  const deleteLink = useCallback(async (categoryId, linkId) => {
    let removedLink;
    setCategories((prev) =>
      prev.map((c) => {
        if (c.id !== categoryId) return c;
        removedLink = c.links.find((l) => l.id === linkId);
        return { ...c, links: c.links.filter((l) => l.id !== linkId) };
      })
    );

    try {
      await linkApi.deleteLink(linkId);
    } catch (err) {
      if (removedLink) {
        setCategories((prev) =>
          prev.map((c) =>
            c.id === categoryId
              ? { ...c, links: [...c.links, removedLink] }
              : c
          )
        );
      }
      addToast("Failed to delete link — it has been restored.", "error");
      throw err;
    }
  }, [addToast]);

  // ── Reorder ──

  const reorderCategories = useCallback(async (newCategories) => {
    const prev = categories;
    setCategories(newCategories);

    try {
      await categoryApi.reorderDashboard(newCategories.map((c) => c.id));
    } catch (err) {
      setCategories(prev);
      addToast("Failed to save category order — reverted to previous order.", "error");
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [addToast, categories]);

  const reorderLinks = useCallback(async (categoryId, newLinks) => {
    setCategories((prev) =>
      prev.map((c) => (c.id === categoryId ? { ...c, links: newLinks } : c))
    );

    try {
      await linkApi.reorderLinks(
        categoryId,
        newLinks.map((l) => l.id)
      );
    } catch (err) {
      addToast("Failed to save link order — reverted to previous order.", "error");
    }
  }, [addToast]);

  const resetData = useCallback(() => {
    fetchDashboard();
  }, [fetchDashboard]);

  return (
    <CategoryContext.Provider
      value={{
        categories,
        availableCategories,
        catLoading,
        catError,
        fetchAvailableCategories,
        addCategory,
        addExistingCategoryToDashboard,
        updateCategory,
        removeCategoryFromDashboard,
        deleteCategoryPermanently,
        bulkRemoveFromDashboard,
        bulkDeletePermanently,
        importCategories,
        archivedLinks,
        fetchArchivedLinks,
        archiveLink,
        restoreLink,
        deleteArchivedLink,
        addLink,
        updateLink,
        deleteLink,
        reorderCategories,
        reorderLinks,
        resetData,
        fetchDashboard,
      }}
    >
      {children}
    </CategoryContext.Provider>
  );
}

export function useCategories() {
  const ctx = useContext(CategoryContext);
  if (!ctx)
    throw new Error("useCategories must be used within CategoryProvider");
  return ctx;
}
