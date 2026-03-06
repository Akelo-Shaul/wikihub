// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect, useRef } from "react";
import { useNavigate, useLocation } from "react-router-dom";
import { useGoogleLogin } from "@react-oauth/google";
import { useAuth } from "../context/AuthContext";
import { useWikiHub } from "../context/WikiHubContext";
import { useToast } from "../context/ToastContext";
import { userApi, authApi, adminApi, systemApi } from "../services/api";
import UpdateModal from "../components/UpdateModal";
import { FiArrowLeft, FiUser, FiMail, FiEye, FiEyeOff, FiShield, FiCheck } from "react-icons/fi";
import { SiGoogledrive } from "react-icons/si";

function Section({ title, children }) {
  return (
    <div className="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
      <div className="px-6 py-4 border-b border-gray-100 bg-gray-50">
        <h2 className="text-sm font-semibold text-gray-700 uppercase tracking-wide">{title}</h2>
      </div>
      <div className="px-6 py-5">{children}</div>
    </div>
  );
}

export default function SettingsPage() {
  const navigate = useNavigate();
  const location = useLocation();
  const { user, isOwner, updateEmail, updateDriveEmail } = useAuth();
  const { linkGoogle } = useWikiHub();
  const { addToast } = useToast();

  // ── 2FA state ──
  const [twoFaEnabled, setTwoFaEnabled] = useState(null); // null=loading
  const [twoFaSetupData, setTwoFaSetupData] = useState(null); // {secret, qrUri}
  const [twoFaCode, setTwoFaCode]       = useState("");
  const [twoFaLoading, setTwoFaLoading] = useState(false);
  const [twoFaView, setTwoFaView]       = useState("idle"); // idle | setup | disable
  const [twoFaHighlighted, setTwoFaHighlighted] = useState(false);
  const twoFaRef = useRef(null);

  // ── Application version state ──
  const [versionInfo, setVersionInfo]       = useState(null);
  const [versionLoading, setVersionLoading] = useState(false);
  const [updateModalOpen, setUpdateModalOpen] = useState(false);

  // ── Google OAuth state ──
  const [googleClientId, setGoogleClientId]         = useState("");
  const [googleOAuthSaving, setGoogleOAuthSaving]     = useState(false);
  const [googleOAuthRemoving, setGoogleOAuthRemoving] = useState(false);
  const [googleOAuthConfigured, setGoogleOAuthConfigured] = useState(false);
  const [googleOAuthHighlighted, setGoogleOAuthHighlighted] = useState(false);
  const [showGoogleGuide, setShowGoogleGuide]         = useState(false);
  const googleOAuthRef = useRef(null);
  const appOrigin = window.location.origin;

  useEffect(() => {
    authApi.getTwoFactorStatus()
      .then((data) => setTwoFaEnabled(!!data?.enabled))
      .catch(() => setTwoFaEnabled(false));
  }, []);

  // Scroll to and highlight the 2FA section when navigated from the banner
  useEffect(() => {
    if (location.state?.scrollTo !== "2fa" || !twoFaRef.current) return;
    const t = setTimeout(() => {
      twoFaRef.current?.scrollIntoView({ behavior: "smooth", block: "center" });
      setTwoFaHighlighted(true);
      setTimeout(() => setTwoFaHighlighted(false), 2500);
    }, 150);
    return () => clearTimeout(t);
  }, [location.state]);

  // Scroll to and highlight Google OAuth section when navigated from the banner
  useEffect(() => {
    if (location.state?.scrollTo !== "google-oauth" || !googleOAuthRef.current) return;
    const t = setTimeout(() => {
      googleOAuthRef.current?.scrollIntoView({ behavior: "smooth", block: "center" });
      setGoogleOAuthHighlighted(true);
      setTimeout(() => setGoogleOAuthHighlighted(false), 2500);
    }, 150);
    return () => clearTimeout(t);
  }, [location.state]);

  // Load version info (owner only)
  useEffect(() => {
    if (!isOwner) return;
    setVersionLoading(true);
    systemApi.getVersion()
      .then((data) => setVersionInfo(data))
      .catch(() => {})
      .finally(() => setVersionLoading(false));
  }, [isOwner]);

  // Pre-fill the current Google Client ID (secret is never returned)
  useEffect(() => {
    if (!isOwner) return;
    adminApi.getGoogleOAuth()
      .then((d) => {
        setGoogleClientId(d.clientId ?? "");
        setGoogleOAuthConfigured(!!d.configured);
      })
      .catch(() => {});
  }, [isOwner]);

  const handleSetup2FA = async () => {
    setTwoFaLoading(true);
    try {
      const data = await authApi.setupTwoFactor();
      setTwoFaSetupData(data);
      setTwoFaView("setup");
      setTwoFaCode("");
    } catch (err) {
      addToast(err.message || "Failed to generate 2FA secret", "error");
    } finally {
      setTwoFaLoading(false);
    }
  };

  const handleEnable2FA = async (e) => {
    e.preventDefault();
    setTwoFaLoading(true);
    try {
      await authApi.enableTwoFactor(twoFaCode);
      setTwoFaEnabled(true);
      setTwoFaView("idle");
      setTwoFaSetupData(null);
      setTwoFaCode("");
      addToast("Two-factor authentication enabled", "success");
    } catch (err) {
      addToast(err.message || "Invalid code", "error");
    } finally {
      setTwoFaLoading(false);
    }
  };

  const handleDisable2FA = async (e) => {
    e.preventDefault();
    setTwoFaLoading(true);
    try {
      await authApi.disableTwoFactor(twoFaCode);
      setTwoFaEnabled(false);
      setTwoFaView("idle");
      setTwoFaCode("");
      addToast("Two-factor authentication disabled", "success");
    } catch (err) {
      addToast(err.message || "Invalid code", "error");
    } finally {
      setTwoFaLoading(false);
    }
  };

  // ── Password state ──
  const [pwCurrentPass, setPwCurrentPass] = useState("");
  const [pwNewPass, setPwNewPass]         = useState("");
  const [pwConfirm, setPwConfirm]         = useState("");
  const [pwLoading, setPwLoading]         = useState(false);
  const [showCurrent, setShowCurrent]     = useState(false);
  const [showNew, setShowNew]             = useState(false);

  // ── Email state ──
  const [newEmail, setNewEmail]     = useState("");
  const [emailLoading, setEmailLoading] = useState(false);

  // ── Google Drive state ──
  const [driveLoading, setDriveLoading] = useState(false);

  const driveLogin = useGoogleLogin({
    scope: "https://www.googleapis.com/auth/drive openid email",
    flow: "auth-code",
    prompt: "consent",
    onSuccess: async (res) => {
      setDriveLoading(true);
      try {
        const result = await linkGoogle(res.code);
        const email = typeof result === "string" ? result : null;
        updateDriveEmail(email);
        addToast("Google Drive connected successfully", "success");
      } catch (err) {
        addToast(err.message || "Connection failed", "error");
      } finally {
        setDriveLoading(false);
      }
    },
    onError: () => {
      addToast("Google sign-in was cancelled or failed", "error");
    },
  });

  const handleChangePassword = async (e) => {
    e.preventDefault();
    if (pwNewPass !== pwConfirm) {
      addToast("New passwords do not match", "error");
      return;
    }
    setPwLoading(true);
    try {
      await userApi.changePassword(pwCurrentPass, pwNewPass);
      addToast("Password updated successfully", "success");
      setPwCurrentPass("");
      setPwNewPass("");
      setPwConfirm("");
    } catch (err) {
      addToast(err.message || "Failed to update password", "error");
    } finally {
      setPwLoading(false);
    }
  };

  const handleChangeEmail = async (e) => {
    e.preventDefault();
    if (!newEmail.trim()) return;
    setEmailLoading(true);
    try {
      const res = await userApi.changeEmail(newEmail.trim());
      updateEmail(res.email);
      addToast("Email updated successfully", "success");
      setNewEmail("");
    } catch (err) {
      addToast(err.message || "Failed to update email", "error");
    } finally {
      setEmailLoading(false);
    }
  };

  const handleDisconnectDrive = async () => {
    try {
      await authApi.googleUnlink();
      updateDriveEmail(null);
      addToast("Google Drive disconnected", "success");
    } catch (err) {
      addToast(err.message || "Failed to disconnect", "error");
    }
  };

  const roleLabels = {
    ROLE_OWNER: "Owner",
    ROLE_ADMIN: "Admin",
    ROLE_USER: "User",
  };

  const displayRoles = (user?.roles ?? [])
    .map((r) => roleLabels[r] ?? r)
    .join(", ");

  return (
    <div className="min-h-screen bg-gray-50">
      {/* Header */}
      <header className="bg-white border-b border-gray-200 shadow-sm">
        <div className="max-w-2xl mx-auto px-4 py-4 flex items-center gap-3">
          <button
            onClick={() => navigate("/dashboard")}
            className="p-2 rounded-md text-gray-500 hover:text-gray-700 hover:bg-gray-100 transition-colors"
            title="Back to Dashboard"
          >
            <FiArrowLeft size={18} />
          </button>
          <h1 className="text-lg font-bold text-gray-800">Account Settings</h1>
        </div>
      </header>

      <main className="max-w-2xl mx-auto px-4 py-8 space-y-6">

        {/* ── Account Info ── */}
        <Section title="Account Info">
          <dl className="space-y-3 text-sm">
            <div className="flex items-center gap-2">
              <FiUser size={14} className="text-gray-400 shrink-0" />
              <dt className="w-32 text-gray-500 shrink-0">Username</dt>
              <dd className="font-medium text-gray-800">{user?.username}</dd>
            </div>
            <div className="flex items-center gap-2">
              <FiMail size={14} className="text-gray-400 shrink-0" />
              <dt className="w-32 text-gray-500 shrink-0">Email</dt>
              <dd className="font-medium text-gray-800">{user?.email}</dd>
            </div>
            <div className="flex items-center gap-2">
              <span className="w-4" />
              <dt className="w-32 text-gray-500 shrink-0">Organization</dt>
              <dd className="font-medium text-gray-800">{user?.organizationName || "—"}</dd>
            </div>
            <div className="flex items-center gap-2">
              <span className="w-4" />
              <dt className="w-32 text-gray-500 shrink-0">Role(s)</dt>
              <dd className="font-medium text-gray-800">{displayRoles || "User"}</dd>
            </div>
          </dl>
        </Section>

        {/* ── Change Password ── */}
        <Section title="Change Password">
          <form onSubmit={handleChangePassword} className="space-y-4">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Current Password
              </label>
              <div className="relative">
                <input
                  type={showCurrent ? "text" : "password"}
                  value={pwCurrentPass}
                  onChange={(e) => setPwCurrentPass(e.target.value)}
                  required
                  className="w-full px-3 py-2 pr-10 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                />
                <button
                  type="button"
                  onClick={() => setShowCurrent((v) => !v)}
                  className="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                >
                  {showCurrent ? <FiEyeOff size={16} /> : <FiEye size={16} />}
                </button>
              </div>
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                New Password
              </label>
              <div className="relative">
                <input
                  type={showNew ? "text" : "password"}
                  value={pwNewPass}
                  onChange={(e) => setPwNewPass(e.target.value)}
                  required
                  minLength={6}
                  maxLength={40}
                  className="w-full px-3 py-2 pr-10 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                />
                <button
                  type="button"
                  onClick={() => setShowNew((v) => !v)}
                  className="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                >
                  {showNew ? <FiEyeOff size={16} /> : <FiEye size={16} />}
                </button>
              </div>
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Confirm New Password
              </label>
              <input
                type="password"
                value={pwConfirm}
                onChange={(e) => setPwConfirm(e.target.value)}
                required
                className={`w-full px-3 py-2 border rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none ${
                  pwConfirm && pwConfirm !== pwNewPass
                    ? "border-red-400 bg-red-50"
                    : "border-gray-300"
                }`}
              />
              {pwConfirm && pwConfirm !== pwNewPass && (
                <p className="mt-1 text-xs text-red-600">Passwords do not match</p>
              )}
            </div>
            <button
              type="submit"
              disabled={pwLoading || (pwConfirm && pwConfirm !== pwNewPass)}
              className="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors font-medium"
            >
              {pwLoading ? "Updating…" : "Update Password"}
            </button>
          </form>
        </Section>

        {/* ── Change Email ── */}
        <Section title="Change Email">
          <p className="text-sm text-gray-500 mb-4">
            Current email: <span className="font-medium text-gray-700">{user?.email}</span>
          </p>
          <form onSubmit={handleChangeEmail} className="flex gap-3">
            <input
              type="email"
              placeholder="New email address"
              value={newEmail}
              onChange={(e) => setNewEmail(e.target.value)}
              required
              className="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
            />
            <button
              type="submit"
              disabled={emailLoading || !newEmail.trim()}
              className="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors font-medium shrink-0"
            >
              {emailLoading ? "Saving…" : "Update Email"}
            </button>
          </form>
        </Section>

        {/* ── Two-Factor Authentication ── */}
        <div
          ref={twoFaRef}
          className={`rounded-xl transition-all duration-700 ${twoFaHighlighted ? "ring-2 ring-amber-400 ring-offset-2 shadow-amber-100 shadow-lg" : ""}`}
        >
        <Section title="Two-Factor Authentication (2FA)">
          {twoFaEnabled === null ? (
            <p className="text-sm text-gray-400">Loading…</p>
          ) : twoFaEnabled ? (
            <>
              <div className="flex items-center gap-2 mb-4">
                <FiCheck size={16} className="text-green-500" />
                <span className="text-sm font-medium text-green-700">2FA is enabled on your account.</span>
              </div>
              {twoFaView === "disable" ? (
                <form onSubmit={handleDisable2FA} className="space-y-3">
                  <p className="text-sm text-gray-600">Enter the 6-digit code from your authenticator app to disable 2FA.</p>
                  <input
                    type="text"
                    inputMode="numeric"
                    maxLength={6}
                    value={twoFaCode}
                    onChange={(e) => setTwoFaCode(e.target.value.replace(/\D/g, ""))}
                    placeholder="000000"
                    className="w-40 px-3 py-2 border border-gray-300 rounded-lg text-sm text-center tracking-widest focus:ring-2 focus:ring-red-500 focus:outline-none"
                    autoFocus
                    required
                  />
                  <div className="flex gap-2">
                    <button type="submit" disabled={twoFaLoading || twoFaCode.length < 6}
                      className="px-4 py-2 bg-red-600 text-white text-sm rounded-lg hover:bg-red-700 disabled:opacity-50">
                      {twoFaLoading ? "Disabling…" : "Disable 2FA"}
                    </button>
                    <button type="button" onClick={() => { setTwoFaView("idle"); setTwoFaCode(""); }}
                      className="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">
                      Cancel
                    </button>
                  </div>
                </form>
              ) : (
                <button onClick={() => setTwoFaView("disable")}
                  className="px-4 py-2 border border-red-300 text-red-600 text-sm rounded-lg hover:bg-red-50">
                  Disable 2FA
                </button>
              )}
            </>
          ) : twoFaView === "setup" && twoFaSetupData ? (
            <form onSubmit={handleEnable2FA} className="space-y-4">
              <p className="text-sm text-gray-600">
                Scan this QR code in <strong>Google Authenticator</strong> (or enter the secret manually), then enter the 6-digit code to confirm.
              </p>
              <div className="flex flex-col items-start gap-3">
                <img
                  src={`https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=${encodeURIComponent(twoFaSetupData.qrUri)}`}
                  alt="2FA QR Code"
                  className="border border-gray-200 rounded-lg"
                />
                <div className="text-xs text-gray-500">
                  Manual entry key: <code className="bg-gray-100 px-1 py-0.5 rounded font-mono">{twoFaSetupData.secret}</code>
                </div>
              </div>
              <input
                type="text"
                inputMode="numeric"
                maxLength={6}
                value={twoFaCode}
                onChange={(e) => setTwoFaCode(e.target.value.replace(/\D/g, ""))}
                placeholder="000000"
                className="w-40 px-3 py-2 border border-gray-300 rounded-lg text-sm text-center tracking-widest focus:ring-2 focus:ring-blue-500 focus:outline-none"
                required
                autoFocus
              />
              <div className="flex gap-2">
                <button type="submit" disabled={twoFaLoading || twoFaCode.length < 6}
                  className="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700 disabled:opacity-50">
                  {twoFaLoading ? "Verifying…" : "Enable 2FA"}
                </button>
                <button type="button" onClick={() => { setTwoFaView("idle"); setTwoFaSetupData(null); setTwoFaCode(""); }}
                  className="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">
                  Cancel
                </button>
              </div>
            </form>
          ) : (
            <>
              <p className="text-sm text-gray-500 mb-4">
                Add an extra layer of security with Google Authenticator. You'll need to enter a 6-digit code each time you sign in.
              </p>
              <button
                onClick={handleSetup2FA}
                disabled={twoFaLoading}
                className="flex items-center gap-2 px-4 py-2 border border-gray-300 rounded-lg text-sm hover:bg-gray-50 disabled:opacity-50"
              >
                <FiShield size={15} className="text-blue-500" />
                {twoFaLoading ? "Generating…" : "Set Up 2FA"}
              </button>
            </>
          )}
        </Section>
        </div>

        {/* ── Google Account (owner only) ── */}
        {isOwner && <Section title="Google Account">
          {user?.driveConnectedEmail ? (
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-3">
                <div className="w-9 h-9 rounded-full bg-blue-100 flex items-center justify-center text-blue-600 font-bold text-sm shrink-0">
                  {user.driveConnectedEmail[0].toUpperCase()}
                </div>
                <div>
                  <p className="text-xs text-gray-400 font-medium uppercase tracking-wide">Connected Drive Account</p>
                  <p className="text-sm font-medium text-gray-800">{user.driveConnectedEmail}</p>
                </div>
              </div>
              <div className="flex gap-2">
                <button
                  onClick={() => driveLogin()}
                  disabled={driveLoading}
                  className="px-3 py-1.5 text-xs border border-gray-300 rounded-lg hover:bg-gray-50 text-gray-600 disabled:opacity-50"
                >
                  Change
                </button>
                <button
                  onClick={handleDisconnectDrive}
                  className="px-3 py-1.5 text-xs border border-red-300 rounded-lg hover:bg-red-50 text-red-600"
                >
                  Disconnect
                </button>
              </div>
            </div>
          ) : (
            <div>
              <p className="text-sm text-gray-500 mb-3">
                Connect your Google account to enable Drive sync for WikiHub.
              </p>
              <button
                onClick={() => driveLogin()}
                disabled={driveLoading}
                className="flex items-center gap-2 px-4 py-2 border border-gray-300 rounded-lg text-sm hover:bg-gray-50 disabled:opacity-50 transition-colors"
              >
                <SiGoogledrive size={15} className="text-blue-500" />
                {driveLoading ? "Connecting…" : "Connect Google Drive"}
              </button>
            </div>
          )}
        </Section>}


        {/* ── Application (owner only) ── */}
        {isOwner && (
          <Section title="Application">
            {versionLoading ? (
              <p className="text-sm text-gray-400">Checking for updates…</p>
            ) : versionInfo ? (
              <div className="space-y-3">
                <div className="flex items-center justify-between">
                  <div>
                    <p className="text-xs text-gray-400 font-medium uppercase tracking-wide mb-0.5">Current Version</p>
                    <p className="text-sm font-semibold text-gray-800 font-mono">v{versionInfo.current}</p>
                  </div>
                  <div className="text-right">
                    <p className="text-xs text-gray-400 font-medium uppercase tracking-wide mb-0.5">Latest Available</p>
                    <p className={`text-sm font-semibold font-mono ${versionInfo.hasUpdate ? "text-green-600" : "text-gray-800"}`}>
                      v{versionInfo.latest}
                    </p>
                  </div>
                </div>

                {versionInfo.hasUpdate ? (
                  <div className="flex items-center gap-3 p-3 bg-green-50 border border-green-200 rounded-lg">
                    <div className="flex-1">
                      <p className="text-sm font-medium text-green-800">
                        WikiHub v{versionInfo.latest} is available
                        {versionInfo.publishedAt && <span className="text-green-600 font-normal ml-1">({versionInfo.publishedAt})</span>}
                      </p>
                    </div>
                    <button
                      onClick={() => setUpdateModalOpen(true)}
                      className="px-4 py-1.5 text-sm font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700 shrink-0"
                    >
                      Update
                    </button>
                  </div>
                ) : (
                  <p className="text-sm text-gray-500">WikiHub is up to date.</p>
                )}
              </div>
            ) : (
              <p className="text-sm text-gray-400">Could not reach version server.</p>
            )}
          </Section>
        )}

      </main>

      {updateModalOpen && versionInfo?.hasUpdate && (
        <UpdateModal
          versionInfo={versionInfo}
          onClose={() => setUpdateModalOpen(false)}
        />
      )}
    </div>
  );
}
