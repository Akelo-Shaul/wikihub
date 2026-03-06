// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect } from "react";
import { useNavigate } from "react-router-dom";
import { adminApi, organizationApi } from "../services/api";
import { useAuth } from "../context/AuthContext";
import { useToast } from "../context/ToastContext";
import Modal from "../components/Modal";
import DuplicateLinksModal from "../components/DuplicateLinksModal";
import { FiArrowLeft, FiLoader, FiUsers, FiLayers, FiLink, FiCloud, FiShield, FiRefreshCw } from "react-icons/fi";

export default function OrgSettingsPage() {
    const { user, isAdmin, isOwner, updateOrganizationName } = useAuth();
    const { showToast } = useToast();
    const navigate = useNavigate();

    const orgId = user?.organizationId;

    const [orgName, setOrgName] = useState(user?.organizationName ?? "");
    const [orgDesc, setOrgDesc] = useState("");
    const [savingInfo, setSavingInfo] = useState(false);

    const [stats, setStats] = useState(null);
    const [statsLoading, setStatsLoading] = useState(true);

    const [orgUsers, setOrgUsers] = useState([]);
    const [transferTarget, setTransferTarget] = useState("");
    const [transferModal, setTransferModal] = useState(false);
    const [transferring, setTransferring] = useState(false);

    const [dupOpen, setDupOpen] = useState(false);

    useEffect(() => {
        if (!isAdmin) { navigate("/dashboard"); return; }
        if (!orgId) return;

        adminApi.getOrgStats(orgId)
            .then(setStats)
            .catch(() => {})
            .finally(() => setStatsLoading(false));

        adminApi.getUsers()
            .then((users) => {
                const eligibles = users.filter(
                    (u) => u.verified && u.id !== user.id && !u.roles.includes("ROLE_OWNER")
                );
                setOrgUsers(eligibles);
                if (eligibles.length > 0) setTransferTarget(String(eligibles[0].id));
            })
            .catch(() => {});
    }, [isAdmin, orgId, user?.id, navigate]);

    const handleSaveInfo = async (e) => {
        e.preventDefault();
        setSavingInfo(true);
        try {
            const result = await organizationApi.update(orgId, { name: orgName, description: orgDesc });
            updateOrganizationName(result.name ?? orgName);
            showToast("Organization info updated", "success");
        } catch (err) {
            showToast(err.message, "error");
        } finally {
            setSavingInfo(false);
        }
    };

    const handleTransferAdmin = async () => {
        if (!transferTarget) return;
        setTransferring(true);
        try {
            await adminApi.transferAdmin(parseInt(transferTarget, 10));
            showToast("Admin role transferred successfully", "success");
            navigate("/dashboard");
        } catch (err) {
            showToast(err.message, "error");
        } finally {
            setTransferring(false);
            setTransferModal(false);
        }
    };

    return (
        <div className="min-h-screen bg-gray-50 py-8">
            <div className="max-w-2xl mx-auto px-4 space-y-6">
                {/* Header */}
                <div className="flex items-center gap-4">
                    <button
                        onClick={() => navigate("/dashboard")}
                        className="p-2 bg-white border border-gray-200 rounded-lg text-gray-400 hover:text-gray-600 shadow-sm"
                    >
                        <FiArrowLeft size={20} />
                    </button>
                    <div>
                        <h1 className="text-2xl font-bold text-gray-800">Organization Settings</h1>
                        <p className="text-sm text-gray-500">Manage your organization's information and settings</p>
                    </div>
                </div>

                {/* Org Info */}
                <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                    <h2 className="text-base font-semibold text-gray-800 mb-4">Organization Info</h2>
                    <form onSubmit={handleSaveInfo} className="space-y-4">
                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Name</label>
                            <input
                                type="text"
                                required
                                value={orgName}
                                onChange={(e) => setOrgName(e.target.value)}
                                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none text-sm"
                            />
                        </div>
                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Description</label>
                            <textarea
                                value={orgDesc}
                                onChange={(e) => setOrgDesc(e.target.value)}
                                rows={3}
                                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none text-sm resize-none"
                                placeholder="Optional description of your organization"
                            />
                        </div>
                        <div className="flex justify-end">
                            <button
                                type="submit"
                                disabled={savingInfo}
                                className="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 disabled:opacity-50"
                            >
                                {savingInfo ? "Saving…" : "Save Changes"}
                            </button>
                        </div>
                    </form>
                </div>

                {/* Stats */}
                <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                    <h2 className="text-base font-semibold text-gray-800 mb-4">Statistics</h2>
                    {statsLoading ? (
                        <div className="flex justify-center py-6">
                            <FiLoader className="animate-spin text-blue-600" size={24} />
                        </div>
                    ) : stats ? (
                        <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                            {[
                                { label: "Total Users",  value: stats.userCount,     icon: <FiUsers size={18} /> },
                                { label: "Admins",        value: stats.adminCount,    icon: <FiShield size={18} /> },
                                { label: "Categories",    value: stats.categoryCount, icon: <FiLayers size={18} /> },
                                { label: "Links",         value: stats.linkCount,     icon: <FiLink size={18} /> },
                                { label: "Drive Status",  value: stats.driveConnected ? "Connected" : "Not connected", icon: <FiCloud size={18} /> },
                            ].map((s) => (
                                <div key={s.label} className="flex flex-col items-center justify-center p-4 rounded-lg bg-gray-50 border border-gray-100">
                                    <span className="text-gray-400 mb-1">{s.icon}</span>
                                    <span className="text-xl font-bold text-gray-900">{s.value}</span>
                                    <span className="text-xs text-gray-500">{s.label}</span>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="text-sm text-gray-400">Could not load statistics.</p>
                    )}
                </div>

                {/* Transfer Admin */}
                <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                    <h2 className="text-base font-semibold text-gray-800 mb-1">Transfer Admin</h2>
                    <p className="text-sm text-gray-500 mb-4">
                        Transfer your admin role to another verified member. You will lose admin access immediately.
                    </p>
                    {orgUsers.length === 0 ? (
                        <p className="text-sm text-gray-400">No other verified users in your organization.</p>
                    ) : (
                        <div className="flex gap-3 items-end">
                            <div className="flex-1">
                                <label className="block text-sm font-medium text-gray-700 mb-1">Select user</label>
                                <select
                                    value={transferTarget}
                                    onChange={(e) => setTransferTarget(e.target.value)}
                                    className="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-blue-500"
                                >
                                    {orgUsers.map((u) => (
                                        <option key={u.id} value={u.id}>{u.username} ({u.email})</option>
                                    ))}
                                </select>
                            </div>
                            <button
                                onClick={() => setTransferModal(true)}
                                className="px-4 py-2 bg-orange-500 text-white text-sm rounded-lg hover:bg-orange-600 flex items-center gap-2"
                            >
                                <FiRefreshCw size={14} /> Transfer
                            </button>
                        </div>
                    )}
                </div>

                {/* Google Drive Folder (owner only) */}
                {isOwner && (
                    <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                        <h2 className="text-base font-semibold text-gray-800 mb-1">Google Drive Folder</h2>
                        <p className="text-sm text-gray-500 mb-4">
                            Set the Google Drive folder used by WikiHub for this organization. Connect your personal Google account in{" "}
                            <button onClick={() => navigate("/settings")} className="text-blue-600 hover:underline">Account Settings</button>.
                        </p>
                        {stats?.driveConnected ? (
                            <p className="text-sm text-green-600 font-medium">Drive is connected.</p>
                        ) : (
                            <p className="text-sm text-amber-600">Drive is not connected. Go to Account Settings to connect.</p>
                        )}
                    </div>
                )}

                {/* Link Hygiene */}
                <div className="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                    <h2 className="text-base font-semibold text-gray-800 mb-1">Link Hygiene</h2>
                    <p className="text-sm text-gray-500 mb-4">Find and remove duplicate links across your categories.</p>
                    <button
                        onClick={() => setDupOpen(true)}
                        className="px-4 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200 border border-gray-200"
                    >
                        Check for Duplicates
                    </button>
                </div>
            </div>

            {/* Transfer confirm modal */}
            <Modal isOpen={transferModal} onClose={() => setTransferModal(false)} title="Confirm Transfer">
                <div className="space-y-4">
                    <p className="text-sm text-gray-700">
                        You are about to transfer your admin role to{" "}
                        <strong>{orgUsers.find((u) => String(u.id) === transferTarget)?.username}</strong>.
                        You will immediately lose admin access.
                    </p>
                    <p className="text-sm text-red-600 font-medium">This action cannot be undone.</p>
                    <div className="flex gap-3">
                        <button onClick={() => setTransferModal(false)}
                            className="flex-1 px-4 py-2 border border-gray-200 text-gray-600 rounded-lg hover:bg-gray-50 text-sm">
                            Cancel
                        </button>
                        <button onClick={handleTransferAdmin} disabled={transferring}
                            className="flex-1 px-4 py-2 bg-orange-500 text-white rounded-lg hover:bg-orange-600 text-sm disabled:opacity-50">
                            {transferring ? "Transferring…" : "Confirm Transfer"}
                        </button>
                    </div>
                </div>
            </Modal>

            <DuplicateLinksModal isOpen={dupOpen} onClose={() => setDupOpen(false)} />
        </div>
    );
}
