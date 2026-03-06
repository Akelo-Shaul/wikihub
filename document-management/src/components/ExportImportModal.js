// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect, useRef } from "react";
import Modal from "./Modal";
import { useCategories } from "../context/CategoryContext";
import { useAuth } from "../context/AuthContext";
import { wikiHubApi, categoryApi, authApi } from "../services/api";
import { useGoogleLogin } from "@react-oauth/google";
import { FiDownload, FiCopy, FiExternalLink, FiCloud, FiDownloadCloud, FiAlertTriangle, FiRefreshCw } from "react-icons/fi";

export default function ExportImportModal({ isOpen, onClose, initialTab = "export" }) {
  const { user, updateDriveEmail } = useAuth();
  const { fetchDashboard } = useCategories();
  const [activeTab, setActiveTab] = useState(initialTab);

  // ── JSON Export/Import state ──
  const [exportJson, setExportJson] = useState(null);
  const [exportLoading, setExportLoading] = useState(false);
  const [copied, setCopied] = useState(false);

  // ── WikiHub Mirror state ──
  const [mirrorLoading, setMirrorLoading] = useState(false);
  const [mirrorResult, setMirrorResult] = useState(null);
  const [mirrorError, setMirrorError] = useState(null);

  // ── Google Import state ──
  const [importUrl, setImportUrl] = useState("");
  const [importLoading, setImportLoading] = useState(false);
  const [importError, setImportError] = useState(null);
  const [importResult, setImportResult] = useState(null);

  const [isWarningAccepted, setIsWarningAccepted] = useState(false);

  // Tracks whether mirroring should run automatically after a Google connect
  const pendingSyncRef = useRef(false);

  // Reset when opening
  useEffect(() => {
    if (isOpen) {
      setActiveTab(initialTab);
      setExportJson(null);
      setMirrorResult(null);
      setMirrorError(null);
      setImportResult(null);
      setImportError(null);
      setIsWarningAccepted(false);
      pendingSyncRef.current = false;
    }
  }, [isOpen, initialTab]);

  // ── Core Drive sync logic (extracted so it can be called after connect too) ──
  const runMirrorSync = async () => {
    setMirrorLoading(true);
    setMirrorError(null);
    try {
      const res = await wikiHubApi.setup();
      setMirrorResult(res);
      await fetchDashboard();
    } catch (err) {
      setMirrorError(err.message);
    } finally {
      setMirrorLoading(false);
    }
  };

  // ── Google OAuth for Linking ──
  const triggerGoogleLogin = useGoogleLogin({
    scope: "https://www.googleapis.com/auth/drive openid email",
    flow: "auth-code",
    prompt: "consent",   // always prompt so Google returns a fresh refresh_token
    onSuccess: async (res) => {
      try {
        const response = await authApi.googleLink(null, res.code);
        const email = response.email;
        if (email) {
          updateDriveEmail(email);
          setMirrorError(null);
          setImportError(null);
          // If "Connect & Mirror" was clicked, auto-run sync now that Drive is connected
          if (pendingSyncRef.current) {
            pendingSyncRef.current = false;
            await runMirrorSync();
          }
        } else {
          pendingSyncRef.current = false;
          setMirrorError("Linking succeeded but email was not returned.");
        }
      } catch (err) {
        pendingSyncRef.current = false;
        setMirrorError("Linking failed: " + err.message);
      }
    },
    onError: () => {
      pendingSyncRef.current = false;
      setMirrorError("Google connection failed.");
    },
  });

  const isMismatch = user?.driveConnectedEmail && user.driveConnectedEmail !== user.email;

  // ── Mirror (Setup) ──
  // If Drive isn't connected yet, triggers OAuth first and then auto-runs sync after connect.
  const handleMirrorSync = async () => {
    setMirrorError(null);
    if (!user?.driveConnectedEmail) {
      pendingSyncRef.current = true;
      triggerGoogleLogin();
      return;
    }
    await runMirrorSync();
  };

  // ── Import from Drive ──
  const handleImportFromDrive = async () => {
    if (!importUrl) return;
    setImportLoading(true);
    setImportError(null);
    try {
      const match = importUrl.match(/\/folders\/([a-zA-Z0-9-_]+)/);
      const folderId = match ? match[1] : importUrl.trim();

      const res = await wikiHubApi.importFromDrive(folderId);
      setImportResult(res.message);
      await fetchDashboard();
    } catch (err) {
      setImportError(err.message);
    } finally {
      setImportLoading(false);
    }
  };

  // ── Standard JSON Logic ──
  const handlePreview = async () => {
    setExportLoading(true);
    try {
      const data = await categoryApi.exportCategories();
      setExportJson(data);
    } catch (err) {
      setMirrorError(err.message);
    } finally {
      setExportLoading(false);
    }
  };

  const handleDownload = () => {
    const blob = new Blob([JSON.stringify(exportJson, null, 2)], { type: "application/json" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = `wikihub-export-${new Date().toISOString().slice(0, 10)}.json`;
    a.click();
  };

  return (
    <Modal isOpen={isOpen} onClose={onClose} title="WikiHub Sync & Mirror" size="lg">
      <div className="flex border-b border-gray-200 mb-6 -mt-2">
        {["export", "import"].map((tab) => (
          <button
            key={tab}
            onClick={() => setActiveTab(tab)}
            className={`px-6 py-2.5 text-sm font-semibold capitalize border-b-2 transition-all ${activeTab === tab
              ? "border-blue-600 text-blue-600"
              : "border-transparent text-gray-500 hover:text-gray-700"
              }`}
          >
            {tab === "export" ? "Mirror to Drive" : "Import from Drive"}
          </button>
        ))}
      </div>

      <div className="space-y-6">
        {activeTab === "export" && (
          <div className="animate-in fade-in slide-in-from-bottom-2 duration-300">
            <div className="p-5 bg-gradient-to-br from-blue-50 to-indigo-50 border border-blue-100 rounded-xl shadow-sm">
              <div className="flex items-start gap-4">
                <div className="p-3 bg-blue-600 text-white rounded-lg shadow-md">
                  <FiCloud size={24} />
                </div>
                <div className="flex-1">
                  <h3 className="text-lg font-bold text-gray-900 mb-1">Mirror DMS with Google Drive</h3>
                  <p className="text-sm text-gray-600 leading-relaxed mb-4">
                    Transform your DMS hierarchy into a live Google Drive structure.
                    Categories become folders, and links become shortcuts.
                    This process is <strong>additive only</strong> — nothing is ever deleted.
                  </p>

                  {/* Drive account status */}
                  {user?.driveConnectedEmail ? (
                    <div className="flex items-center justify-between p-3 bg-white/60 border border-blue-100 rounded-lg mb-4">
                      <div className="flex items-center gap-2 overflow-hidden">
                        <div className="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center text-blue-600 flex-shrink-0">
                          <FiCloud size={16} />
                        </div>
                        <div className="truncate">
                          <p className="text-xs text-gray-400 font-bold uppercase tracking-wider">Connected Drive Account</p>
                          <p className="text-sm font-medium text-gray-700 truncate">{user.driveConnectedEmail}</p>
                        </div>
                      </div>
                      <button
                        onClick={() => triggerGoogleLogin()}
                        className="p-2 text-gray-400 hover:text-blue-600 transition-colors"
                        title="Change Account"
                      >
                        <FiRefreshCw size={16} />
                      </button>
                    </div>
                  ) : (
                    <div className="flex items-center gap-3 mb-4">
                      <button
                        onClick={() => triggerGoogleLogin()}
                        className="flex items-center gap-2 px-5 py-2.5 bg-white border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50 hover:shadow transition-all"
                      >
                        <img src="https://www.google.com/favicon.ico" alt="Google" className="w-4 h-4" />
                        Connect Google Account
                      </button>
                    </div>
                  )}

                  {isMismatch && !isWarningAccepted && (
                    <div className="p-4 bg-amber-50 border border-amber-200 rounded-lg flex flex-col gap-3 mb-4">
                      <div className="flex items-start gap-3 text-amber-800">
                        <FiAlertTriangle className="mt-0.5 flex-shrink-0" size={18} />
                        <div>
                          <p className="text-sm font-bold">Email Mismatch Detected</p>
                          <p className="text-xs opacity-90">
                            Your connected Drive account ({user.driveConnectedEmail}) differs from your WikiHub account ({user.email}).
                            Ensure you have permission to create folders in the target Drive.
                          </p>
                        </div>
                      </div>
                      <button
                        onClick={() => setIsWarningAccepted(true)}
                        className="text-xs font-bold text-amber-700 hover:text-amber-800 text-left underline"
                      >
                        I understand, proceed anyway
                      </button>
                    </div>
                  )}

                  {/* Sync button — always visible; triggers OAuth first if not connected */}
                  {(!isMismatch || isWarningAccepted) && (
                    <div className="space-y-3">
                      <button
                        onClick={handleMirrorSync}
                        disabled={mirrorLoading}
                        className={`flex items-center justify-center gap-2 w-full sm:w-auto px-6 py-2.5 text-white rounded-lg font-bold transition-all shadow-md ${mirrorLoading ? "bg-gray-400" : "bg-blue-600 hover:bg-blue-700"}`}
                      >
                        {mirrorLoading ? <FiRefreshCw className="animate-spin" /> : <FiCloud />}
                        {mirrorLoading
                          ? "Mirroring..."
                          : user?.driveConnectedEmail
                          ? "Start Mirroring Now"
                          : "Connect & Mirror to Drive"}
                      </button>

                      {mirrorResult && (
                        <div className="flex items-center gap-3 p-3 bg-white border border-green-200 rounded-lg animate-in slide-in-from-top-1">
                          <span className="text-green-600 font-medium">✓ {mirrorResult.message}</span>
                          <a
                            href={mirrorResult.folderUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="text-blue-600 hover:underline flex items-center gap-1 text-sm font-bold"
                          >
                            View Folder <FiExternalLink size={14} />
                          </a>
                        </div>
                      )}
                    </div>
                  )}
                </div>
              </div>
              {mirrorError && (
                        <div className="mt-3 space-y-2">
                          <p className="text-sm text-red-600 font-medium bg-red-50 p-2 rounded border border-red-100">⚠ {mirrorError}</p>
                          {(mirrorError.includes("Google account not connected") || mirrorError.includes("No access token")) && (
                            <div className="p-3 bg-blue-50 border border-blue-200 rounded-lg">
                              <button
                                type="button"
                                onClick={() => triggerGoogleLogin()}
                                className="w-full py-2 px-4 bg-blue-600 text-white rounded-lg font-semibold text-sm hover:bg-blue-700 flex items-center justify-center gap-2"
                              >
                                <FiCloud size={16} /> Connect Google Account
                              </button>
                            </div>
                          )}
                        </div>
                      )}
            </div>

            <div className="mt-8 border-t border-gray-100 pt-6">
              <h4 className="text-xs font-bold text-gray-400 capitalize mb-4">Fallback: Manual JSON Export</h4>
              <div className="flex gap-3">
                <button
                  onClick={handlePreview}
                  disabled={exportLoading}
                  className="px-4 py-2 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 font-medium transition-colors"
                >
                  {exportLoading ? "Generating..." : "Generate JSON"}
                </button>
                {exportJson && (
                  <div className="flex gap-2">
                    <button
                      onClick={handleDownload}
                      className="flex items-center gap-2 px-4 py-2 text-sm bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium transition-shadow hover:shadow-md"
                    >
                      <FiDownload size={14} /> Download
                    </button>
                    <button
                      onClick={() => {
                        navigator.clipboard.writeText(JSON.stringify(exportJson, null, 2));
                        setCopied(true);
                        setTimeout(() => setCopied(false), 2000);
                      }}
                      className="flex items-center gap-2 px-4 py-2 text-sm border border-gray-300 rounded-lg hover:bg-gray-50 text-gray-600 font-medium"
                    >
                      <FiCopy size={14} /> {copied ? "Copied!" : "Copy"}
                    </button>
                  </div>
                )}
              </div>
            </div>
          </div>
        )}

        {activeTab === "import" && (
          <div className="animate-in fade-in duration-300">
            <div className="p-6 border-2 border-dashed border-gray-200 rounded-2xl bg-gray-50/50">
              <div className="flex flex-col items-center text-center max-w-sm mx-auto">
                <div className="p-4 bg-white rounded-full shadow-sm mb-4">
                  <FiDownloadCloud size={32} className="text-blue-500" />
                </div>
                <h3 className="text-lg font-bold text-gray-900 mb-2">Bulk Import from Drive</h3>
                <p className="text-sm text-gray-500 mb-4 leading-relaxed">
                  Paste the URL of any Google Drive folder. Subfolders become categories and their contents become links.
                </p>

                {/* Drive account status — gates the entire import form */}
                {!user?.driveConnectedEmail ? (
                  <div className="w-full p-4 bg-amber-50 border border-amber-200 rounded-lg text-left">
                    <p className="text-sm font-semibold text-amber-800 mb-1">Google account required</p>
                    <p className="text-xs text-amber-700 mb-3">
                      Connect your Google account so the importer can read your Drive folders.
                    </p>
                    <button
                      type="button"
                      onClick={() => triggerGoogleLogin()}
                      className="w-full py-2 px-4 bg-blue-600 text-white rounded-lg font-semibold text-sm hover:bg-blue-700 flex items-center justify-center gap-2"
                    >
                      <FiCloud size={15} /> Connect Google Account
                    </button>
                  </div>
                ) : (
                  <>
                    <div className="w-full mb-1 flex items-center justify-between px-3 py-2 bg-white/60 border border-blue-100 rounded-lg">
                      <span className="text-xs text-gray-500">Drive: <strong className="text-gray-700">{user.driveConnectedEmail}</strong></span>
                      <button onClick={() => triggerGoogleLogin()} className="text-xs text-blue-500 hover:underline">Change</button>
                    </div>

                    <div className="w-full space-y-3">
                      <input
                        type="text"
                        placeholder="https://drive.google.com/drive/folders/..."
                        value={importUrl}
                        onChange={(e) => setImportUrl(e.target.value)}
                        className="w-full px-4 py-3 bg-white border border-gray-200 rounded-xl shadow-inner focus:ring-2 focus:ring-blue-500 focus:outline-none transition-all"
                      />
                      <button
                        onClick={handleImportFromDrive}
                        disabled={importLoading || !importUrl}
                        className="w-full py-3 bg-blue-600 text-white rounded-xl font-bold hover:bg-blue-700 disabled:opacity-50 transition-all shadow-md active:scale-95 flex items-center justify-center gap-2"
                      >
                        {importLoading ? <FiRefreshCw className="animate-spin" /> : <FiDownloadCloud />}
                        {importLoading ? "Scanning Drive..." : "Start Import"}
                      </button>
                    </div>
                  </>
                )}

                {importResult && (
                  <div className="mt-4 p-3 bg-green-100 text-green-700 rounded-lg text-sm font-medium w-full transition-all">
                    ✓ {importResult}
                  </div>
                )}
                {importError && (
                  <div className="mt-4 w-full space-y-3">
                    <div className="p-3 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm font-medium">
                      ⚠ {importError}
                    </div>
                    {(importError.includes("Google account not connected") || importError.includes("No access token")) && (
                      <div className="p-3 bg-blue-50 border border-blue-200 rounded-lg">
                        <p className="text-sm text-blue-800 font-medium mb-2">Connect your Google account to continue</p>
                        <button
                          type="button"
                          onClick={() => triggerGoogleLogin()}
                          className="w-full py-2.5 px-4 bg-blue-600 text-white rounded-lg font-semibold text-sm hover:bg-blue-700 transition-colors flex items-center justify-center gap-2"
                        >
                          <FiCloud size={16} /> Connect Google Account
                        </button>
                        <p className="text-xs text-blue-600 mt-2">After connecting, try the import again.</p>
                      </div>
                    )}
                  </div>
                )}
              </div>
            </div>
          </div>
        )}
      </div>
    </Modal>
  );
}
