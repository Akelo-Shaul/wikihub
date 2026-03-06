// Copyright (c) 2026 WP-FOSS (brian@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
const BASE_URL = process.env.REACT_APP_API_URL || "";

function getToken() {
  return localStorage.getItem("dms_token");
}

async function request(path, options = {}) {
  const token = getToken();
  const headers = { "Content-Type": "application/json", ...options.headers };
  if (token) {
    headers["Authorization"] = `Bearer ${token}`;
  }

  let res;
  try {
    res = await fetch(`${BASE_URL}${path}`, { ...options, headers });
  } catch (err) {
    // Check if we have a token - if so, a network error might mean the server is cleared/restarted
    // and our old session is likely stale or problematic.
    if (token && !path.startsWith("/api/auth/")) {
      console.error("Network error, forcing logout:", err);
      localStorage.removeItem("dms_token");
      localStorage.removeItem("dms_user");
      window.location.replace("/");
    }
    throw err;
  }

  if (!res.ok) {
    if (res.status === 402) {
      localStorage.removeItem("dms_token");
      localStorage.removeItem("dms_user");
      window.location.replace("/?license_suspended=1");
      throw new Error("License expired or suspended.");
    }
    // 401 Unauthorized or 403 Forbidden — force re-login
    if ((res.status === 401 || res.status === 403) && !path.startsWith("/api/auth/")) {
      localStorage.removeItem("dms_token");
      localStorage.removeItem("dms_user");
      window.location.replace("/");
      throw new Error("Session expired. Please log in again.");
    }
    const body = await res.json().catch(() => null);
    const message = body?.message || `Request failed (${res.status})`;
    throw new Error(message);
  }

  const text = await res.text();
  return text ? JSON.parse(text) : null;
}

// ── Auth ──

export const authApi = {
  signup(data) {
    const body =
      typeof data === "object" && data !== null
        ? data
        : {
          username: data,
          email: arguments[1],
          password: arguments[2],
          organizationId: arguments[3],
          googleIdToken: arguments[4],
        };
    return request("/api/auth/signup", {
      method: "POST",
      body: JSON.stringify(body),
    });
  },

  signin(username, password) {
    return request("/api/auth/signin", {
      method: "POST",
      body: JSON.stringify({ username, password }),
    });
  },

  signout() {
    const token = getToken();
    return request("/api/auth/signout", {
      method: "POST",
      headers: { Authorization: `Bearer ${token}` },
    });
  },

  forgotPassword(email) {
    return request("/api/auth/forgot-password", {
      method: "POST",
      body: JSON.stringify({ email }),
    });
  },

  resetPassword(token, newPassword) {
    return request("/api/auth/reset-password", {
      method: "POST",
      body: JSON.stringify({ token, newPassword }),
    });
  },

  googleSignin(accessToken) {
    return request("/api/auth/google/signin", {
      method: "POST",
      body: JSON.stringify({ accessToken }),
    });
  },

  googleLink(idToken, code = null) {
    return request("/api/auth/google/link", {
      method: "POST",
      body: JSON.stringify({ idToken, code }),
    });
  },

  googleUnlink() {
    return request("/api/auth/google/link", { method: "DELETE" });
  },

  // Drive connection (auth-code flow, email mismatch handling)
  connectDrive(code, confirm = false) {
    return request("/api/auth/google/connect-drive", {
      method: "POST",
      body: JSON.stringify({ code, confirm }),
    });
  },

  disconnectDrive() {
    return request("/api/auth/google/disconnect-drive", { method: "POST" });
  },

  getDriveStatus() {
    return request("/api/auth/google/drive-status");
  },

  setupStatus() {
    return request("/api/auth/setup-status");
  },

  verifyTwoFactor(pendingToken, code) {
    return request("/api/auth/2fa/verify", {
      method: "POST",
      body: JSON.stringify({ pendingToken, code }),
    });
  },

  getTwoFactorStatus() {
    return request("/api/auth/2fa/status");
  },

  setupTwoFactor() {
    return request("/api/auth/2fa/setup", { method: "POST" });
  },

  enableTwoFactor(code) {
    return request("/api/auth/2fa/enable", {
      method: "POST",
      body: JSON.stringify({ code }),
    });
  },

  disableTwoFactor(code) {
    return request("/api/auth/2fa/disable", {
      method: "POST",
      body: JSON.stringify({ code }),
    });
  },
};

// ── WikiHub ──

export const wikiHubApi = {
  setup() {
    return request("/api/wikihub/setup", { method: "POST" });
  },
  syncCategory(id) {
    return request(`/api/wikihub/sync/category/${id}`, { method: "POST" });
  },
  syncLink(id) {
    return request(`/api/wikihub/sync/link/${id}`, { method: "POST" });
  },
  importFromDrive(folderId) {
    return request("/api/wikihub/import", {
      method: "POST",
      body: JSON.stringify({ folderId }),
    });
  },
  readForImport(folderUrl) {
    return request("/api/wikihub/read-for-import", {
      method: "POST",
      body: JSON.stringify({ folderUrl }),
    });
  },
  getDiscrepancies() {
    return request("/api/wikihub/discrepancies");
  },
  pingAppsScript(url, secret) {
    return request("/api/wikihub/apps-script/ping", {
      method: "POST",
      body: JSON.stringify({ url, secret }),
    });
  },
};

// ── User Settings ──

export const userApi = {
  getProfile() {
    return request("/api/users/me");
  },
  changePassword(currentPassword, newPassword) {
    return request("/api/users/me/password", {
      method: "PUT",
      body: JSON.stringify({ currentPassword, newPassword }),
    });
  },
  changeEmail(email) {
    return request("/api/users/me/email", {
      method: "PUT",
      body: JSON.stringify({ email }),
    });
  },
};

// ── Categories ──

export const categoryApi = {
  getDashboard() {
    return request("/api/categories/dashboard");
  },

  createCategory(title, description = "") {
    return request("/api/categories", {
      method: "POST",
      body: JSON.stringify({ title, description }),
    });
  },

  reorderDashboard(categoryIds) {
    return request("/api/categories/dashboard", {
      method: "PUT",
      body: JSON.stringify({ categoryIds }),
    });
  },

  renameCategory(categoryId, title, description = "") {
    return request(`/api/categories/${categoryId}`, {
      method: "PUT",
      body: JSON.stringify({ title, description }),
    });
  },

  removeFromDashboard(categoryId) {
    return request(`/api/categories/${categoryId}/remove`, {
      method: "DELETE",
    });
  },

  deleteCategory(categoryId) {
    return request(`/api/categories/${categoryId}`, {
      method: "DELETE",
    });
  },

  getAvailable() {
    return request("/api/categories/available");
  },

  addToDashboard(categoryId) {
    return request(`/api/categories/${categoryId}/add`, {
      method: "POST",
    });
  },

  exportCategories(ids) {
    const query = ids && ids.length ? `?ids=${ids.join(",")}` : "";
    return request(`/api/categories/export${query}`);
  },

  importCategories(data) {
    return request("/api/categories/import", {
      method: "POST",
      body: JSON.stringify(data),
    });
  },

  bulkCategoryAction(action, ids) {
    return request("/api/categories/bulk", {
      method: "POST",
      body: JSON.stringify({ action, ids }),
    });
  },

  checkImportConflicts(data) {
    return request("/api/categories/import/check", {
      method: "POST",
      body: JSON.stringify(data),
    });
  },

  undoImport(undo) {
    return request("/api/categories/import/undo", {
      method: "POST",
      body: JSON.stringify({ undo }),
    });
  },

  getAccess(categoryId) {
    return request(`/api/categories/${categoryId}/access`);
  },

  setAccess(categoryId, data) {
    return request(`/api/categories/${categoryId}/access`, {
      method: "PUT",
      body: JSON.stringify(data),
    });
  },
};

// ── Links ──

export const linkApi = {
  createLink(categoryId, title, url, description = "") {
    return request(`/api/links/category/${categoryId}`, {
      method: "POST",
      body: JSON.stringify({ title, url, description }),
    });
  },

  updateLink(linkId, title, url, description = "") {
    return request(`/api/links/${linkId}`, {
      method: "PUT",
      body: JSON.stringify({ title, url, description }),
    });
  },

  deleteLink(linkId) {
    return request(`/api/links/${linkId}`, { method: "DELETE" });
  },

  reorderLinks(categoryId, linkIds) {
    return request(`/api/links/category/${categoryId}/order`, {
      method: "PUT",
      body: JSON.stringify({ categoryIds: linkIds }),
    });
  },

  archiveLink(linkId) {
    return request(`/api/links/${linkId}/archive`, { method: "POST" });
  },

  restoreLink(linkId) {
    return request(`/api/links/${linkId}/restore`, { method: "POST" });
  },

  getArchivedLinks() {
    return request("/api/links/archived");
  },

  moveLink(linkId, toCategoryId) {
    return request(`/api/links/${linkId}/move`, {
      method: "PUT",
      body: JSON.stringify({ toCategoryId }),
    });
  },

  duplicateLink(linkId, categoryIds) {
    return request(`/api/links/${linkId}/duplicate`, {
      method: "POST",
      body: JSON.stringify({ toCategoryIds: categoryIds }),
    });
  },
};

// ── Organizations ──

export const organizationApi = {
  updateName(organizationId, name) {
    return request(`/api/organizations/${organizationId}/name`, {
      method: "PATCH",
      body: JSON.stringify({ name }),
      headers: { "Content-Type": "application/json" },
    });
  },
  create(data) {
    return request("/api/organizations", {
      method: "POST",
      body: JSON.stringify(data),
    });
  },
  update(orgId, data) {
    return request(`/api/organizations/${orgId}`, {
      method: "PUT",
      body: JSON.stringify(data),
    });
  },
};

// ── Admin ──

export const adminApi = {
  getGoogleOAuth() {
    return request("/api/owner/google-oauth");
  },
  saveGoogleOAuth(clientId) {
    return request("/api/owner/google-oauth", { method: "PUT", body: JSON.stringify({ clientId }) });
  },
  removeGoogleOAuth() {
    return request("/api/owner/google-oauth", { method: "DELETE" });
  },

  getOrgMemberEmails() {
    return request("/api/users/org-emails");
  },

  getUsers() {
    return request("/api/admin/users");
  },

  addUser(userData) {
    return request("/api/admin/users", {
      method: "POST",
      body: JSON.stringify(userData),
    });
  },

  verifyUser(userId) {
    return request(`/api/admin/users/${userId}/verify`, {
      method: "PUT",
    });
  },

  updateUserRole(userId, roles) {
    return request(`/api/admin/users/${userId}/role`, {
      method: "PUT",
      body: JSON.stringify({ roles }),
    });
  },

  deleteUser(userId) {
    return request(`/api/admin/users/${userId}`, {
      method: "DELETE",
    });
  },

  resetUserPassword(userId) {
    return request(`/api/admin/users/${userId}/reset-password`, {
      method: "POST",
    });
  },

  getOrgMembers() {
    return request("/api/users/org-members");
  },

  getOrgDriveFolder(orgId) {
    return request(`/api/organizations/${orgId}/drive-folder`);
  },

  saveOrgDriveFolder(orgId, folderId, folderUrl) {
    return request(`/api/organizations/${orgId}/drive-folder`, {
      method: "PUT",
      body: JSON.stringify({ folderId, folderUrl }),
    });
  },

  resendInvite(id) {
    return request(`/api/admin/users/${id}/resend-invite`, { method: "PUT" });
  },

  getPendingCount() {
    return request("/api/admin/users/pending/count");
  },

  bulkUserAction(action, ids) {
    return request("/api/admin/users/bulk", {
      method: "POST",
      body: JSON.stringify({ action, ids }),
    });
  },

  getOrgStats(orgId) {
    return request(`/api/admin/organizations/${orgId}/stats`);
  },

  transferAdmin(targetUserId) {
    return request("/api/admin/transfer-admin", {
      method: "POST",
      body: JSON.stringify({ targetUserId }),
    });
  },

  getDuplicateLinks() {
    return request("/api/admin/links/duplicates");
  },

};

export const feedbackApi = {
  submit(category, message) {
    return request("/api/feedback", {
      method: "POST",
      body: JSON.stringify({ category, message }),
    });
  },

  list() {
    return request("/api/feedback");
  },
};

// ── Notifications ──

export const notificationsApi = {
  getNotifications() {
    return request("/api/notifications");
  },

  markRead(id) {
    return request(`/api/notifications/${id}/read`, { method: "PUT" });
  },

  markAllRead() {
    return request("/api/notifications/read-all", { method: "PUT" });
  },

  dismissAnnouncement(id) {
    return request(`/api/announcements/${id}/dismiss`, { method: "POST" });
  },
};

// ── Announcements (owner only) ──

export const announcementsApi = {
  createAnnouncement(data) {
    return request("/api/owner/announcements", {
      method: "POST",
      body: JSON.stringify(data),
    });
  },

  listAnnouncements() {
    return request("/api/owner/announcements");
  },
};

// ── Custom Roles ──

export const rolesApi = {
  getRoles() {
    return request("/api/roles");
  },

  createRole(name) {
    return request("/api/roles", {
      method: "POST",
      body: JSON.stringify({ name }),
    });
  },

  deleteRole(id) {
    return request(`/api/roles/${id}`, { method: "DELETE" });
  },
};

// ── System (version / updates) ──

export const systemApi = {
  getVersion() {
    return request("/api/system/version");
  },

  applyUpdate(asset) {
    return request("/api/system/update", {
      method: "POST",
      body: JSON.stringify({ asset }),
    });
  },
};
