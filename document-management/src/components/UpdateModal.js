// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState } from "react";
import { systemApi } from "../services/api";
import { FiCheck, FiX, FiDownload, FiAlertTriangle } from "react-icons/fi";

const STEPS = ["confirm", "progress", "complete"];

/**
 * UpdateModal
 *
 * Props:
 *   versionInfo  – object from GET /api/system/version
 *   onClose      – called when modal is closed (after update or on cancel)
 */
export default function UpdateModal({ versionInfo, onClose }) {
  const [step, setStep] = useState("confirm"); // confirm | progress | complete
  const [log, setLog] = useState([]);
  const [error, setError] = useState(null);

  const { latest, releaseNotes, publishedAt, assets = {} } = versionInfo;

  // Determine which packages are available in this release
  const packages = [
    assets.migrations && { key: "migrations", label: "Database migrations" },
    assets.php        && { key: "php",        label: "PHP server"          },
    assets.react      && { key: "react",       label: "React frontend"     },
  ].filter(Boolean);

  const appendLog = (msg) => setLog((prev) => [...prev, msg]);

  const startUpdate = async () => {
    setStep("progress");
    setLog([]);
    setError(null);

    try {
      for (const pkg of packages) {
        appendLog(`Applying ${pkg.label}…`);
        const result = await systemApi.applyUpdate(pkg.key);
        appendLog(`  ✓ ${result.message ?? "Done."}`);
      }
      setStep("complete");
    } catch (err) {
      setError(err.message || "Update failed. Check server logs.");
      appendLog(`  ✗ Error: ${err.message}`);
    }
  };

  return (
    <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
      <div className="bg-white rounded-2xl shadow-xl w-full max-w-md">

        {/* Header */}
        <div className="flex items-center justify-between px-6 pt-5 pb-4 border-b border-gray-100">
          <div>
            <h2 className="text-base font-bold text-gray-900">
              Update to WikiHub v{latest}
            </h2>
            {publishedAt && (
              <p className="text-xs text-gray-400 mt-0.5">Released {publishedAt}</p>
            )}
          </div>
          {step !== "progress" && (
            <button
              onClick={onClose}
              className="text-gray-400 hover:text-gray-600 text-xl leading-none"
              title="Close"
            >
              <FiX />
            </button>
          )}
        </div>

        <div className="px-6 py-5">

          {/* ── Step: confirm ── */}
          {step === "confirm" && (
            <>
              {releaseNotes && (
                <div className="mb-4">
                  <p className="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">
                    Release Notes
                  </p>
                  <div className="bg-gray-50 border border-gray-200 rounded-lg p-3 text-sm text-gray-700 max-h-40 overflow-y-auto whitespace-pre-wrap">
                    {releaseNotes}
                  </div>
                </div>
              )}

              <div className="mb-5">
                <p className="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">
                  Packages to update
                </p>
                <ul className="space-y-1">
                  {packages.map((pkg) => (
                    <li key={pkg.key} className="flex items-center gap-2 text-sm text-gray-700">
                      <FiDownload size={13} className="text-green-500 shrink-0" />
                      {pkg.label}
                    </li>
                  ))}
                </ul>
              </div>

              <div className="bg-amber-50 border border-amber-200 rounded-lg p-3 text-xs text-amber-700 mb-5 flex gap-2">
                <FiAlertTriangle size={13} className="shrink-0 mt-0.5" />
                <span>
                  The update applies automatically. WikiHub will remain available during the update.
                  Back up your database before proceeding if you have important data.
                </span>
              </div>

              <div className="flex gap-3">
                <button
                  onClick={onClose}
                  className="flex-1 px-4 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200"
                >
                  Cancel
                </button>
                <button
                  onClick={startUpdate}
                  disabled={packages.length === 0}
                  className="flex-1 px-4 py-2 text-sm font-semibold text-white bg-green-600 rounded-lg hover:bg-green-700 disabled:opacity-50"
                >
                  Update Now
                </button>
              </div>
            </>
          )}

          {/* ── Step: progress ── */}
          {step === "progress" && (
            <>
              <div className="mb-4">
                <p className="text-sm font-medium text-gray-700 mb-3">Updating WikiHub…</p>
                <div className="bg-gray-900 rounded-lg p-3 font-mono text-xs text-green-400 min-h-[120px] max-h-48 overflow-y-auto space-y-0.5">
                  {log.map((line, i) => (
                    <div key={i}>{line}</div>
                  ))}
                  {!error && log.length > 0 && <div className="animate-pulse">_</div>}
                </div>
              </div>

              {error && (
                <div className="bg-red-50 border border-red-200 rounded-lg p-3 text-sm text-red-700 mb-4">
                  <strong>Update failed.</strong> {error}
                </div>
              )}

              {error && (
                <button
                  onClick={onClose}
                  className="w-full px-4 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200"
                >
                  Close
                </button>
              )}
            </>
          )}

          {/* ── Step: complete ── */}
          {step === "complete" && (
            <>
              <div className="flex flex-col items-center text-center py-4">
                <div className="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center mb-3">
                  <FiCheck size={22} className="text-green-600" />
                </div>
                <h3 className="font-bold text-gray-900 mb-1">Update Complete</h3>
                <p className="text-sm text-gray-500 mb-1">
                  WikiHub has been updated to <strong>v{latest}</strong>.
                </p>
                <p className="text-xs text-gray-400 mb-5">
                  Reload the page to use the new version.
                </p>
                <button
                  onClick={() => window.location.reload()}
                  className="px-6 py-2 text-sm font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700"
                >
                  Reload Page
                </button>
              </div>
            </>
          )}

        </div>
      </div>
    </div>
  );
}
