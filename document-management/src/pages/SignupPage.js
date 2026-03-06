// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect } from "react";
import { useNavigate } from "react-router-dom";
import { authApi } from "../services/api";
import { FiEye, FiEyeOff } from "react-icons/fi";

export default function SignupPage() {
    const navigate = useNavigate();

    const [checking, setChecking] = useState(true);
    const [needsSetup, setNeedsSetup] = useState(false);

    const [username, setUsername] = useState("");
    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    const [orgName, setOrgName] = useState("");
    const [showPassword, setShowPassword] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState(null);
    const [success, setSuccess] = useState(false);

    useEffect(() => {
        authApi.setupStatus()
            .then((data) => setNeedsSetup(!!data?.needsSetup))
            .catch(() => setNeedsSetup(false))
            .finally(() => setChecking(false));
    }, []);

    const handleSubmit = async (e) => {
        e.preventDefault();
        setError(null);
        setSubmitting(true);
        try {
            await authApi.signup({ username, email, password, createNewOrg: true, newOrgName: orgName.trim() });
            setSuccess(true);
        } catch (err) {
            setError(err.message);
        } finally {
            setSubmitting(false);
        }
    };

    if (checking) {
        return (
            <div className="min-h-screen flex items-center justify-center bg-gray-100">
                <p className="text-gray-500">Loading…</p>
            </div>
        );
    }

    // Already set up — show invite-only message
    if (!needsSetup) {
        return (
            <div className="min-h-screen flex items-center justify-center bg-gray-100">
                <div className="bg-white p-8 rounded-lg shadow-md w-full max-w-sm text-center">
                    <div className="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4">
                        <FiEye size={22} className="text-blue-600" />
                    </div>
                    <h2 className="text-xl font-bold text-gray-800 mb-2">Invite Only</h2>
                    <p className="text-gray-500 text-sm mb-6">
                        This platform is already set up. To join, ask your administrator to send you an invite link.
                    </p>
                    <button
                        onClick={() => navigate("/")}
                        className="w-full bg-blue-600 text-white py-2 rounded-md hover:bg-blue-700 transition-colors font-medium"
                    >
                        Back to Sign In
                    </button>
                </div>
            </div>
        );
    }

    if (success) {
        return (
            <div className="min-h-screen flex items-center justify-center bg-gray-100">
                <div className="bg-white p-8 rounded-lg shadow-md w-full max-w-sm text-center">
                    <div className="w-12 h-12 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                        <svg className="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <h2 className="text-xl font-bold text-gray-800 mb-2">Setup Complete!</h2>
                    <p className="text-gray-500 text-sm mb-6">
                        Your owner account and organization have been created. You can now sign in.
                    </p>
                    <button
                        onClick={() => navigate("/")}
                        className="w-full bg-blue-600 text-white py-2 rounded-md hover:bg-blue-700 transition-colors font-medium"
                    >
                        Sign In
                    </button>
                </div>
            </div>
        );
    }

    // First-run setup wizard
    return (
        <div className="min-h-screen flex items-center justify-center bg-gray-100">
            <div className="bg-white p-8 rounded-lg shadow-md w-full max-w-sm">
                <h1 className="text-2xl font-bold text-center text-gray-800 mb-1">First-Time Setup</h1>
                <p className="text-sm text-center text-gray-400 mb-6">Create your owner account and organization</p>

                <form onSubmit={handleSubmit} className="space-y-4">
                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Organization Name</label>
                        <input
                            type="text"
                            value={orgName}
                            onChange={(e) => setOrgName(e.target.value)}
                            required
                            placeholder="Acme Corp"
                            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Username</label>
                        <input
                            type="text"
                            value={username}
                            onChange={(e) => setUsername(e.target.value)}
                            required
                            placeholder="admin"
                            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Email</label>
                        <input
                            type="email"
                            value={email}
                            onChange={(e) => setEmail(e.target.value)}
                            required
                            placeholder="owner@example.com"
                            className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Password</label>
                        <div className="relative">
                            <input
                                type={showPassword ? "text" : "password"}
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
                                required
                                minLength={6}
                                placeholder="••••••••"
                                className="w-full px-3 py-2 pr-10 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"
                            />
                            <button
                                type="button"
                                onClick={() => setShowPassword((v) => !v)}
                                className="absolute inset-y-0 right-0 px-3 flex items-center text-gray-400 hover:text-gray-600"
                                tabIndex={-1}
                            >
                                {showPassword ? <FiEyeOff size={16} /> : <FiEye size={16} />}
                            </button>
                        </div>
                    </div>

                    {error && <p className="text-red-500 text-sm text-center">{error}</p>}

                    <button
                        type="submit"
                        disabled={submitting}
                        className="w-full bg-blue-600 text-white py-2 rounded-md hover:bg-blue-700 transition-colors font-medium disabled:opacity-50"
                    >
                        {submitting ? "Setting up…" : "Create Setup"}
                    </button>
                    <div className="text-center mt-2">
                        <button
                            type="button"
                            onClick={() => navigate("/")}
                            className="text-sm text-blue-600 hover:text-blue-500 font-medium"
                        >
                            Already have an account? Sign In
                        </button>
                    </div>
                </form>

                <div className="mt-8 pt-6 border-t border-gray-100 flex flex-wrap justify-center gap-x-4 gap-y-2 text-xs text-gray-400">
                    <button onClick={() => navigate("/eula")} className="hover:text-blue-600 transition-colors">EULA</button>
                    <button onClick={() => navigate("/privacy")} className="hover:text-blue-600 transition-colors">Privacy Policy</button>
                    <button onClick={() => navigate("/terms")} className="hover:text-blue-600 transition-colors">Terms of Service</button>
                </div>
            </div>
        </div>
    );
}
