// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect } from "react";
import { adminApi, rolesApi } from "../services/api";
import { useAuth } from "../context/AuthContext";
import Modal from "../components/Modal";
import { FiUserPlus, FiCheck, FiShield, FiTrash2, FiArrowLeft, FiKey, FiMail, FiCopy, FiRefreshCw, FiCheckSquare, FiPlus } from "react-icons/fi";
import { useNavigate } from "react-router-dom";

export default function UserManagement() {
    const { isAdmin } = useAuth();
    const navigate = useNavigate();
    const [users, setUsers] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);
    const [pendingCount, setPendingCount] = useState(0);
    const [selectedIds, setSelectedIds] = useState(new Set());
    const [bulkVerifying, setBulkVerifying] = useState(false);

    const [resendingId, setResendingId] = useState(null);
    const [resendFallbackUrl, setResendFallbackUrl] = useState(null);
    const [resendModal, setResendModal] = useState(false);

    const [customRoles, setCustomRoles] = useState([]);
    const [newRoleName, setNewRoleName] = useState("");
    const [addRoleLoading, setAddRoleLoading] = useState(false);
    const [createRoleModal, setCreateRoleModal] = useState(false);

    const [addUserModal, setAddUserModal] = useState(false);
    const [newUserData, setNewUserData] = useState({ username: "", email: "", roles: ["ROLE_USER"], customRole: "" });
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [addUserFallbackUrl, setAddUserFallbackUrl] = useState(null);

    const [resetPasswordModal, setResetPasswordModal] = useState(false);
    const [resetTargetUser, setResetTargetUser] = useState(null);
    const [isResetting, setIsResetting] = useState(false);
    const [resetFallbackUrl, setResetFallbackUrl] = useState(null);

    useEffect(() => {
        if (!isAdmin) {
            navigate("/dashboard");
            return;
        }
        fetchUsers();
        adminApi.getPendingCount().then((r) => setPendingCount(r.count ?? 0)).catch(() => {});
        rolesApi.getRoles().then((data) => setCustomRoles(data ?? [])).catch(() => {});
    }, [isAdmin, navigate]);

    const fetchUsers = async () => {
        try {
            setLoading(true);
            const data = await adminApi.getUsers();
            setUsers(data);
        } catch (err) {
            setError(err.message);
        } finally {
            setLoading(false);
        }
    };

    const getUserStatus = (u) => {
        if (u.verified) return "verified";
        if (u.hasInviteToken) return "invited";
        return "pending";
    };

    const handleResendInvite = async (u) => {
        setResendingId(u.id);
        setResendFallbackUrl(null);
        try {
            const result = await adminApi.resendInvite(u.id);
            if (!result.emailSent && result.setupUrl) {
                setResendFallbackUrl(result.setupUrl);
                setResendModal(true);
            }
            // Refresh so token status updates
            fetchUsers();
        } catch (err) {
            alert("Failed to resend invite: " + err.message);
        } finally {
            setResendingId(null);
        }
    };

    const toggleSelect = (id) => {
        setSelectedIds((prev) => {
            const next = new Set(prev);
            next.has(id) ? next.delete(id) : next.add(id);
            return next;
        });
    };

    const handleBulkVerify = async () => {
        if (selectedIds.size === 0) return;
        setBulkVerifying(true);
        try {
            await adminApi.bulkUserAction("verify", [...selectedIds]);
            setSelectedIds(new Set());
            fetchUsers();
        } catch (err) {
            alert("Bulk verify failed: " + err.message);
        } finally {
            setBulkVerifying(false);
        }
    };

    const handleVerify = async (userId) => {
        try {
            await adminApi.verifyUser(userId);
            fetchUsers();
        } catch (err) {
            alert("Failed to verify user: " + err.message);
        }
    };

    const handleMakeAdmin = async (userId) => {
        if (!window.confirm("Are you sure you want to make this user an admin?")) return;
        try {
            await adminApi.updateUserRole(userId, ["ROLE_ADMIN", "ROLE_USER"]);
            fetchUsers();
        } catch (err) {
            alert("Failed to update role: " + err.message);
        }
    };

    const handleDelete = async (userId) => {
        if (!window.confirm("Are you sure you want to delete this user?")) return;
        try {
            await adminApi.deleteUser(userId);
            fetchUsers();
        } catch (err) {
            alert("Failed to delete user: " + err.message);
        }
    };

    const handleAddRole = async () => {
        const name = newRoleName.trim();
        if (!name) return;
        setAddRoleLoading(true);
        try {
            const created = await rolesApi.createRole(name);
            setCustomRoles((prev) => [...prev, created]);
            setNewUserData((d) => ({ ...d, customRole: created.name }));
            setNewRoleName("");
        } catch (err) {
            alert("Failed to create role: " + err.message);
        } finally {
            setAddRoleLoading(false);
        }
    };

    const handleCreateRoleFromModal = async () => {
        const name = newRoleName.trim();
        if (!name) return;
        setAddRoleLoading(true);
        try {
            const created = await rolesApi.createRole(name);
            setCustomRoles((prev) => [...prev, created]);
            setNewRoleName("");
            setCreateRoleModal(false);
        } catch (err) {
            alert("Failed to create role: " + err.message);
        } finally {
            setAddRoleLoading(false);
        }
    };

    const handleDeleteRole = async (role) => {
        try {
            await rolesApi.deleteRole(role.id);
            setCustomRoles((prev) => prev.filter((x) => x.id !== role.id));
            if (newUserData.customRole === role.name) setNewUserData((d) => ({ ...d, customRole: "" }));
        } catch (err) {
            alert("Failed to delete role: " + err.message);
        }
    };

    const handleAddUser = async (e) => {
        e.preventDefault();
        setIsSubmitting(true);
        setAddUserFallbackUrl(null);
        try {
            const result = await adminApi.addUser(newUserData);
            fetchUsers();
            if (!result.emailSent && result.setupUrl) {
                setAddUserFallbackUrl(result.setupUrl);
            } else {
                setAddUserModal(false);
                setNewUserData({ username: "", email: "", roles: ["ROLE_USER"], customRole: "" });
            }
        } catch (err) {
            alert("Failed to add user: " + err.message);
        } finally {
            setIsSubmitting(false);
        }
    };

    const openResetModal = (user) => {
        setResetTargetUser(user);
        setResetFallbackUrl(null);
        setResetPasswordModal(true);
    };

    const handleResetPassword = async (e) => {
        e.preventDefault();
        setIsResetting(true);
        setResetFallbackUrl(null);
        try {
            const result = await adminApi.resetUserPassword(resetTargetUser.id);
            if (!result.emailSent && result.resetUrl) {
                setResetFallbackUrl(result.resetUrl);
            } else {
                setResetPasswordModal(false);
            }
        } catch (err) {
            alert("Failed to send reset link: " + err.message);
        } finally {
            setIsResetting(false);
        }
    };

    const StatusBadge = ({ u }) => {
        const status = getUserStatus(u);
        if (status === "verified") return <span className="inline-flex items-center gap-1 text-green-600 text-sm"><FiCheck size={14} /> Verified</span>;
        if (status === "invited") return <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">Invited</span>;
        return <span className="text-amber-600 text-sm font-medium">Pending</span>;
    };

    const ActionButtons = ({ u }) => (
        <>
            {!u.verified && (
                <button
                    onClick={() => handleVerify(u.id)}
                    className="p-2 text-green-600 hover:bg-green-50 rounded-lg transition-colors"
                    title="Verify User"
                >
                    <FiCheck size={18} />
                </button>
            )}
            {!u.verified && u.hasInviteToken && (
                <button
                    onClick={() => handleResendInvite(u)}
                    disabled={resendingId === u.id}
                    className="p-2 text-purple-600 hover:bg-purple-50 rounded-lg transition-colors disabled:opacity-50"
                    title="Resend Invite"
                >
                    <FiRefreshCw size={18} className={resendingId === u.id ? "animate-spin" : ""} />
                </button>
            )}
            {!u.roles.includes('ROLE_ADMIN') && !u.roles.includes('ROLE_OWNER') && (
                <button
                    onClick={() => handleMakeAdmin(u.id)}
                    className="p-2 text-purple-600 hover:bg-purple-50 rounded-lg transition-colors"
                    title="Make Admin"
                >
                    <FiShield size={18} />
                </button>
            )}
            <button
                onClick={() => openResetModal(u)}
                className="p-2 text-orange-500 hover:bg-orange-50 rounded-lg transition-colors"
                title="Reset Password"
            >
                <FiKey size={18} />
            </button>
            {!u.roles.includes('ROLE_OWNER') && (
                <button
                    onClick={() => handleDelete(u.id)}
                    className="p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                    title="Delete User"
                >
                    <FiTrash2 size={18} />
                </button>
            )}
        </>
    );

    if (loading && users.length === 0) return <div className="p-8 text-center">Loading users...</div>;

    return (
        <div className="min-h-screen bg-gray-50 p-4 md:p-8">
            <div className="max-w-6xl mx-auto">

                {/* Header */}
                <div className="mb-6">
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-4">
                            <button
                                onClick={() => navigate("/dashboard")}
                                className="p-2 hover:bg-white rounded-full transition-colors"
                            >
                                <FiArrowLeft size={20} />
                            </button>
                            <div>
                                <h1 className="text-2xl font-bold text-gray-800">User Management</h1>
                                {pendingCount > 0 && (
                                    <p className="text-sm text-amber-600 font-medium mt-0.5">
                                        {pendingCount} pending verification
                                    </p>
                                )}
                            </div>
                        </div>
                        <div className="hidden md:flex items-center gap-2">
                            <button
                                onClick={() => { setNewRoleName(""); setCreateRoleModal(true); }}
                                className="flex items-center gap-2 px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors"
                            >
                                <FiPlus size={15} /> Create Role
                            </button>
                            <button
                                onClick={() => setAddUserModal(true)}
                                className="flex items-center gap-2 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors"
                            >
                                <FiUserPlus /> Add User
                            </button>
                        </div>
                    </div>
                    {selectedIds.size > 0 && (
                        <div className="mt-3 flex items-center gap-3 p-3 bg-blue-50 border border-blue-200 rounded-lg">
                            <span className="text-sm text-blue-800 font-medium">{selectedIds.size} selected</span>
                            <button
                                onClick={handleBulkVerify}
                                disabled={bulkVerifying}
                                className="flex items-center gap-1.5 px-3 py-1.5 text-sm bg-green-600 text-white rounded-lg hover:bg-green-700 disabled:opacity-50"
                            >
                                <FiCheckSquare size={14} />
                                {bulkVerifying ? "Verifying…" : "Verify Selected"}
                            </button>
                            <button
                                onClick={() => setSelectedIds(new Set())}
                                className="text-sm text-blue-600 hover:underline ml-auto"
                            >
                                Clear
                            </button>
                        </div>
                    )}
                    <button
                        onClick={() => setAddUserModal(true)}
                        className="md:hidden mt-4 w-full flex items-center justify-center gap-2 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors font-medium"
                    >
                        <FiUserPlus /> Add User
                    </button>
                </div>

                {error && <div className="mb-4 p-4 bg-red-50 text-red-600 rounded-lg border border-red-100">{error}</div>}

                {/* Desktop table */}
                <div className="hidden md:block bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
                    <table className="w-full text-left border-collapse">
                        <thead>
                            <tr className="bg-gray-50 border-b border-gray-200">
                                <th className="px-4 py-4 w-10"></th>
                                <th className="px-6 py-4 text-sm font-semibold text-gray-600">User</th>
                                <th className="px-6 py-4 text-sm font-semibold text-gray-600">Organization</th>
                                <th className="px-6 py-4 text-sm font-semibold text-gray-600">Roles</th>
                                <th className="px-6 py-4 text-sm font-semibold text-gray-600">Status</th>
                                <th className="px-6 py-4 text-sm font-semibold text-gray-600 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {users.map((u) => (
                                <tr key={u.id} className={`hover:bg-gray-50 transition-colors ${selectedIds.has(u.id) ? "bg-blue-50/40" : ""}`}>
                                    <td className="px-4 py-4">
                                        <input
                                            type="checkbox"
                                            checked={selectedIds.has(u.id)}
                                            onChange={() => toggleSelect(u.id)}
                                            className="w-4 h-4 rounded border-gray-300 text-blue-600"
                                        />
                                    </td>
                                    <td className="px-6 py-4">
                                        <div className="flex flex-col">
                                            <span className="font-medium text-gray-900">{u.username}</span>
                                            <span className="text-sm text-gray-500">{u.email}</span>
                                        </div>
                                    </td>
                                    <td className="px-6 py-4">
                                        <span className="text-sm text-gray-700">
                                            {u.organization?.name ?? <span className="text-gray-400">—</span>}
                                            {u.organization?.isVerified === false && u.organization?.name && (
                                                <span className="ml-1 text-xs text-amber-600">(org pending)</span>
                                            )}
                                        </span>
                                    </td>
                                    <td className="px-6 py-4">
                                        <div className="flex gap-1 flex-wrap">
                                            {u.roles.map(r => (
                                                <span key={r} className={`px-2 py-0.5 rounded-full text-xs font-medium ${r === 'ROLE_OWNER' ? 'bg-amber-100 text-amber-800' : r === 'ROLE_ADMIN' ? 'bg-purple-100 text-purple-700' : r.startsWith('ROLE_') ? 'bg-blue-100 text-blue-700' : 'bg-green-100 text-green-700'}`}>
                                                    {r.replace('ROLE_', '')}
                                                </span>
                                            ))}
                                        </div>
                                    </td>
                                    <td className="px-6 py-4">
                                        <StatusBadge u={u} />
                                    </td>
                                    <td className="px-6 py-4 text-right">
                                        <div className="flex items-center justify-end gap-2">
                                            <ActionButtons u={u} />
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {users.length === 0 && (
                        <div className="p-12 text-center text-gray-400">No users found.</div>
                    )}
                </div>

                {/* Mobile cards */}
                <div className="md:hidden space-y-3">
                    {users.map((u) => (
                        <div key={u.id} className="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="font-medium text-gray-900 truncate">{u.username}</p>
                                    <p className="text-sm text-gray-500 truncate">{u.email}</p>
                                </div>
                                <div className="flex items-center gap-1 shrink-0">
                                    <ActionButtons u={u} />
                                </div>
                            </div>
                                <div className="mt-3 flex items-center justify-between gap-2">
                                <div className="flex gap-1 flex-wrap">
                                    {u.roles.map(r => (
                                        <span key={r} className={`px-2 py-0.5 rounded-full text-xs font-medium ${r === 'ROLE_OWNER' ? 'bg-amber-100 text-amber-800' : r === 'ROLE_ADMIN' ? 'bg-purple-100 text-purple-700' : r.startsWith('ROLE_') ? 'bg-blue-100 text-blue-700' : 'bg-green-100 text-green-700'}`}>
                                            {r.replace('ROLE_', '')}
                                        </span>
                                    ))}
                                </div>
                                <div className="shrink-0">
                                    <StatusBadge u={u} />
                                </div>
                            </div>
                        </div>
                    ))}
                    {users.length === 0 && (
                        <div className="p-12 text-center text-gray-400">No users found.</div>
                    )}
                </div>

            </div>

            <Modal isOpen={addUserModal} onClose={() => { setAddUserModal(false); setNewUserData({ username: "", email: "", roles: ["ROLE_USER"], customRole: "" }); setAddUserFallbackUrl(null); }} title="Add New User">
                {addUserFallbackUrl ? (
                    <div className="space-y-4">
                        <div className="flex items-start gap-3 p-3 bg-amber-50 border border-amber-200 rounded-lg">
                            <FiMail className="text-amber-600 mt-0.5 shrink-0" size={16} />
                            <p className="text-sm text-amber-800">
                                User created, but the invite email could not be sent. Share this setup link with them directly — it expires in 48 hours.
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <input
                                readOnly
                                value={addUserFallbackUrl}
                                className="flex-1 px-3 py-2 text-xs border border-gray-300 rounded-lg bg-gray-50 text-gray-700 font-mono truncate"
                            />
                            <button
                                type="button"
                                onClick={() => navigator.clipboard.writeText(addUserFallbackUrl)}
                                className="p-2 text-gray-500 hover:text-gray-800 border border-gray-300 rounded-lg hover:bg-gray-50"
                                title="Copy link"
                            >
                                <FiCopy size={15} />
                            </button>
                        </div>
                        <button
                            type="button"
                            onClick={() => { setAddUserModal(false); setNewUserData({ username: "", email: "", roles: ["ROLE_USER"], customRole: "" }); setAddUserFallbackUrl(null); }}
                            className="w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors"
                        >
                            Done
                        </button>
                    </div>
                ) : (
                    <form onSubmit={handleAddUser} className="space-y-4">
                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Username</label>
                            <input
                                type="text"
                                required
                                value={newUserData.username}
                                onChange={(e) => setNewUserData({ ...newUserData, username: e.target.value })}
                                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                            />
                        </div>
                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Email</label>
                            <input
                                type="email"
                                required
                                value={newUserData.email}
                                onChange={(e) => setNewUserData({ ...newUserData, email: e.target.value })}
                                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                            />
                        </div>
                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Access Level</label>
                            <select
                                value={newUserData.roles.includes("ROLE_ADMIN") ? "ROLE_ADMIN" : "ROLE_USER"}
                                onChange={(e) => {
                                    const roles = e.target.value === "ROLE_ADMIN" ? ["ROLE_ADMIN", "ROLE_USER"] : ["ROLE_USER"];
                                    setNewUserData({ ...newUserData, roles });
                                }}
                                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                            >
                                <option value="ROLE_USER">User</option>
                                <option value="ROLE_ADMIN">Admin</option>
                            </select>
                        </div>
                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Department / Custom Role</label>
                            <select
                                value={newUserData.customRole ?? ""}
                                onChange={(e) => setNewUserData({ ...newUserData, customRole: e.target.value })}
                                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none text-sm"
                            >
                                <option value="">None</option>
                                {customRoles.map((r) => (
                                    <option key={r.id} value={r.name}>{r.name}</option>
                                ))}
                            </select>
                            <div className="mt-2 flex items-center gap-2">
                                <input
                                    type="text"
                                    placeholder="New role name…"
                                    value={newRoleName}
                                    onChange={(e) => setNewRoleName(e.target.value)}
                                    onKeyDown={(e) => { if (e.key === "Enter") { e.preventDefault(); handleAddRole(); } }}
                                    className="flex-1 px-2 py-1.5 text-xs border border-gray-300 rounded-lg focus:ring-1 focus:ring-blue-500 outline-none"
                                />
                                <button
                                    type="button"
                                    onClick={handleAddRole}
                                    disabled={addRoleLoading || !newRoleName.trim()}
                                    className="flex items-center gap-1 px-2 py-1.5 text-xs bg-green-600 text-white rounded-lg hover:bg-green-700 disabled:opacity-50"
                                >
                                    <FiPlus size={12} /> Create role
                                </button>
                            </div>
                            <p className="text-xs text-gray-400 mt-1">Create a new department role to assign</p>
                        </div>
                        <p className="text-xs text-gray-500 flex items-center gap-1.5">
                            <FiMail size={12} />
                            An invite email with a password setup link will be sent to the user.
                        </p>
                        <div className="flex gap-3 pt-2">
                            <button
                                type="button"
                                onClick={() => setAddUserModal(false)}
                                className="flex-1 px-4 py-2 border border-gray-300 text-gray-600 rounded-lg hover:bg-gray-50 transition-colors"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={isSubmitting}
                                className="flex-1 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50"
                            >
                                {isSubmitting ? "Sending invite..." : "Add User"}
                            </button>
                        </div>
                    </form>
                )}
            </Modal>

            <Modal
                isOpen={resendModal}
                onClose={() => setResendModal(false)}
                title="Invite Link"
            >
                <div className="space-y-4">
                    <div className="flex items-start gap-3 p-3 bg-amber-50 border border-amber-200 rounded-lg">
                        <FiMail className="text-amber-600 mt-0.5 shrink-0" size={16} />
                        <p className="text-sm text-amber-800">
                            Invite sent but email could not be delivered. Share this link directly — it expires in 48 hours.
                        </p>
                    </div>
                    {resendFallbackUrl && (
                        <div className="flex items-center gap-2">
                            <input readOnly value={resendFallbackUrl}
                                className="flex-1 px-3 py-2 text-xs border border-gray-300 rounded-lg bg-gray-50 text-gray-700 font-mono truncate" />
                            <button onClick={() => navigator.clipboard.writeText(resendFallbackUrl)}
                                className="p-2 text-gray-500 hover:text-gray-800 border border-gray-300 rounded-lg hover:bg-gray-50">
                                <FiCopy size={15} />
                            </button>
                        </div>
                    )}
                    <button onClick={() => setResendModal(false)}
                        className="w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">Done</button>
                </div>
            </Modal>

            <Modal
                isOpen={resetPasswordModal}
                onClose={() => { setResetPasswordModal(false); setResetFallbackUrl(null); }}
                title={`Reset Password — ${resetTargetUser?.username}`}
            >
                {resetFallbackUrl ? (
                    <div className="space-y-4">
                        <div className="flex items-start gap-3 p-3 bg-amber-50 border border-amber-200 rounded-lg">
                            <FiMail className="text-amber-600 mt-0.5 shrink-0" size={16} />
                            <p className="text-sm text-amber-800">
                                Reset initiated, but the notification email could not be sent. Share this link with the user directly — it expires in 24 hours.
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <input
                                readOnly
                                value={resetFallbackUrl}
                                className="flex-1 px-3 py-2 text-xs border border-gray-300 rounded-lg bg-gray-50 text-gray-700 font-mono truncate"
                            />
                            <button
                                type="button"
                                onClick={() => navigator.clipboard.writeText(resetFallbackUrl)}
                                className="p-2 text-gray-500 hover:text-gray-800 border border-gray-300 rounded-lg hover:bg-gray-50"
                                title="Copy link"
                            >
                                <FiCopy size={15} />
                            </button>
                        </div>
                        <button
                            type="button"
                            onClick={() => { setResetPasswordModal(false); setResetFallbackUrl(null); }}
                            className="w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors"
                        >
                            Done
                        </button>
                    </div>
                ) : (
                    <form onSubmit={handleResetPassword} className="space-y-4">
                        <p className="text-sm text-gray-600">
                            A password reset link will be emailed to{" "}
                            <strong className="text-gray-800">{resetTargetUser?.email}</strong>.
                            The user will set their own new password — you won't see it.
                        </p>
                        <p className="text-xs text-gray-500">The link expires in 24 hours.</p>
                        <div className="flex gap-3 pt-2">
                            <button
                                type="button"
                                onClick={() => setResetPasswordModal(false)}
                                className="flex-1 px-4 py-2 border border-gray-300 text-gray-600 rounded-lg hover:bg-gray-50 transition-colors"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                disabled={isResetting}
                                className="flex-1 px-4 py-2 bg-orange-500 text-white rounded-lg hover:bg-orange-600 transition-colors disabled:opacity-50"
                            >
                                {isResetting ? "Sending..." : "Send Reset Link"}
                            </button>
                        </div>
                    </form>
                )}
            </Modal>

            {/* Create Role Modal */}
            <Modal
                isOpen={createRoleModal}
                onClose={() => { setCreateRoleModal(false); setNewRoleName(""); }}
                title="Create Role"
            >
                <div className="space-y-4">
                    <p className="text-sm text-gray-500">
                        Create a department or custom role that can be assigned to users and used to restrict category access.
                    </p>
                    {customRoles.length > 0 && (
                        <div>
                            <p className="text-xs font-medium text-gray-500 uppercase tracking-wide mb-2">Existing roles</p>
                            <div className="flex flex-wrap gap-1.5">
                                {customRoles.map((r) => (
                                    <span key={r.id} className="inline-flex items-center gap-1 px-2 py-0.5 bg-green-50 border border-green-200 rounded-full text-xs text-green-800">
                                        {r.name}
                                        <button
                                            type="button"
                                            onClick={() => handleDeleteRole(r)}
                                            className="text-green-500 hover:text-red-500 transition-colors"
                                            title="Delete role"
                                        >
                                            ×
                                        </button>
                                    </span>
                                ))}
                            </div>
                        </div>
                    )}
                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Role name</label>
                        <div className="flex gap-2">
                            <input
                                type="text"
                                placeholder="e.g. Marketing, Engineering…"
                                value={newRoleName}
                                onChange={(e) => setNewRoleName(e.target.value)}
                                onKeyDown={(e) => { if (e.key === "Enter") { e.preventDefault(); handleCreateRoleFromModal(); } }}
                                className="flex-1 px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none"
                                autoFocus
                            />
                            <button
                                type="button"
                                onClick={handleCreateRoleFromModal}
                                disabled={addRoleLoading || !newRoleName.trim()}
                                className="flex items-center gap-1.5 px-4 py-2 text-sm bg-green-600 text-white rounded-lg hover:bg-green-700 disabled:opacity-50 transition-colors"
                            >
                                <FiPlus size={14} /> Create
                            </button>
                        </div>
                    </div>
                    <div className="flex justify-end">
                        <button
                            type="button"
                            onClick={() => { setCreateRoleModal(false); setNewRoleName(""); }}
                            className="px-4 py-2 text-sm text-gray-600 hover:text-gray-800"
                        >
                            Done
                        </button>
                    </div>
                </div>
            </Modal>
        </div>
    );
}
