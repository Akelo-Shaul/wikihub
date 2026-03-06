// Copyright (c) 2026 WP-FOSS (brian@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useRef, useEffect, useCallback } from "react";
import { authApi } from "../services/api";
import { FiShield, FiChevronDown, FiChevronUp, FiCheck, FiSmartphone, FiAlertTriangle, FiLoader, FiArrowRight, FiExternalLink } from "react-icons/fi";
import { Link } from "react-router-dom";

const STEPS = ["Privacy Policy", "Terms of Service", "Security Setup"];

// ── Inline document content ───────────────────────────────────────────────────

function PrivacyPolicyContent() {
  return (
    <div className="text-sm text-gray-600 leading-relaxed space-y-5">
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">1. Introduction</h3>
        <p>WikiHub is a self-hosted document and link management platform for internal organisational use. This Privacy Policy explains how we collect, use, and protect information when you use our application.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">2. Information We Collect</h3>
        <ul className="list-disc pl-5 space-y-1">
          <li><strong>Account data:</strong> Your name, email address, and hashed password when your account is created.</li>
          <li><strong>Content:</strong> Categories, links, and descriptions you add to the platform.</li>
          <li><strong>Authentication data:</strong> If you enable 2FA, an encrypted TOTP secret. Passwords are always bcrypt-hashed and never stored in plaintext.</li>
          <li><strong>Google account data (optional):</strong> An AES-256 encrypted OAuth refresh token if you connect Google Drive. We only access Drive data necessary for the integration.</li>
          <li><strong>Activity logs:</strong> Administrative actions are logged internally for security and auditing.</li>
        </ul>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">3. How We Use Your Information</h3>
        <ul className="list-disc pl-5 space-y-1">
          <li>To operate the WikiHub platform for your organisation</li>
          <li>To authenticate users and maintain session security</li>
          <li>To send transactional emails (invitations, password resets, security alerts)</li>
          <li>To enable Google Drive synchronisation if you opt in</li>
          <li>To maintain an internal audit log for security oversight</li>
        </ul>
        <p className="mt-2">We do not use your information for advertising or profiling.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">4. Google API Limited Use</h3>
        <p>WikiHub's use of information received from Google APIs adheres to the <a href="https://developers.google.com/terms/api-services-user-data-policy" className="text-blue-600 hover:underline" target="_blank" rel="noopener noreferrer">Google API Services User Data Policy</a>, including the Limited Use requirements. Google user data is only used to provide the Drive feature you explicitly authorise, and is never transferred to others or used for advertising.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">5. Data Security</h3>
        <ul className="list-disc pl-5 space-y-1">
          <li>Passwords are hashed using bcrypt — never stored in plaintext</li>
          <li>Google OAuth tokens are encrypted using AES-256-CBC</li>
          <li>All API access requires valid JWT authentication</li>
          <li>Rate limiting is applied to login endpoints</li>
        </ul>
        <p className="mt-2">We encourage all users to use strong passwords and enable Two-Factor Authentication.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">6. Cookies & Local Storage</h3>
        <p>WikiHub uses your browser's localStorage to store your authentication token and session preferences. We do not use tracking or advertising cookies.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">7. Data Sharing</h3>
        <p>As a self-hosted application, your data resides on your organisation's own server. We do not sell or share your personal information. Data is only shared with Google APIs when you enable Drive integration, and with your configured SMTP provider for email delivery.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">8. Your Rights</h3>
        <p>You may access, correct, or request deletion of your personal data by contacting your organisation's WikiHub administrator. You can disconnect Google Drive at any time from your Settings page.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">9. Contact</h3>
        <p>For questions about this Privacy Policy, contact your administrator or see the full policy at{" "}
          <Link to="/privacy" target="_blank" className="text-blue-600 hover:underline inline-flex items-center gap-0.5">
            /privacy <FiExternalLink size={11} />
          </Link>.
        </p>
      </div>
    </div>
  );
}

function TermsContent() {
  return (
    <div className="text-sm text-gray-600 leading-relaxed space-y-5">
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">1. Acceptance of Terms</h3>
        <p>By using WikiHub, you agree to be bound by these Terms of Service. If you do not agree, you may not use the Service.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">2. Description of the Service</h3>
        <p>WikiHub is an internal knowledge-management and link-organisation tool for authorised members of your organisation. It allows you to create categorised collections of links, share resources with team members, and optionally synchronise content with Google Drive.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">3. Account Requirements</h3>
        <ul className="list-disc pl-5 space-y-1">
          <li>Access is by invitation only from your organisation's administrator</li>
          <li>You must provide accurate information when setting up your account</li>
          <li>You must keep your login credentials confidential and not share them</li>
          <li>You are responsible for all activity that occurs under your account</li>
        </ul>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">4. User Responsibilities</h3>
        <ul className="list-disc pl-5 space-y-1">
          <li>Use the Service only for lawful, legitimate organisational purposes</li>
          <li>Maintain the confidentiality of sensitive information shared on the platform</li>
          <li>Keep your password secure and enable Two-Factor Authentication where possible</li>
          <li>Report any security vulnerabilities or misuse to your administrator promptly</li>
          <li>Comply with your organisation's acceptable use policies and applicable laws</li>
        </ul>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">5. Prohibited Uses</h3>
        <p>You may not use WikiHub to:</p>
        <ul className="list-disc pl-5 space-y-1">
          <li>Upload, store, or share illegal, harmful, or offensive content</li>
          <li>Attempt to gain unauthorised access to restricted areas</li>
          <li>Interfere with or disrupt the Service's operation or security</li>
          <li>Use automated tools to extract data without authorisation</li>
          <li>Circumvent security features including authentication mechanisms</li>
        </ul>
        <p className="mt-2">Violations may result in immediate account suspension at the administrator's discretion.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">6. Google Services Integration</h3>
        <p>The optional Google Drive integration is governed by <a href="https://policies.google.com/terms" className="text-blue-600 hover:underline" target="_blank" rel="noopener noreferrer">Google's Terms of Service</a>. You can disconnect your Google account at any time in Settings.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">7. Intellectual Property</h3>
        <p>WikiHub is open-source software licensed under AGPL-3.0. Content you create within WikiHub remains your organisation's property. WikiHub does not claim ownership of your content.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">8. Disclaimer of Warranties</h3>
        <p>WikiHub is provided "as is" without warranties of any kind. We do not guarantee uninterrupted, error-free operation of the Service.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">9. Limitation of Liability</h3>
        <p>To the fullest extent permitted by law, WikiHub's developers and administrators shall not be liable for any indirect, incidental, or consequential damages arising from your use of the Service.</p>
      </div>
      <div>
        <h3 className="font-semibold text-gray-800 mb-1">10. Changes to Terms</h3>
        <p>These Terms may be updated from time to time. Continued use after changes are posted constitutes acceptance. See the full Terms at{" "}
          <Link to="/terms" target="_blank" className="text-blue-600 hover:underline inline-flex items-center gap-0.5">
            /terms <FiExternalLink size={11} />
          </Link>.
        </p>
      </div>
    </div>
  );
}

// ── How to set up 2FA guide ───────────────────────────────────────────────────

function HowTo2FA() {
  return (
    <div className="bg-blue-50 border border-blue-100 rounded-xl p-4 space-y-3">
      <h4 className="font-semibold text-blue-900 flex items-center gap-2">
        <FiSmartphone size={15} /> How to set up Two-Factor Authentication
      </h4>
      <ol className="text-sm text-blue-800 space-y-3 list-none">
        <li className="flex gap-3">
          <span className="shrink-0 w-6 h-6 rounded-full bg-blue-600 text-white text-xs flex items-center justify-center font-bold">1</span>
          <div>
            <strong>Download an authenticator app</strong><br />
            <span className="text-blue-700">Install one of the following on your phone:</span>
            <ul className="mt-1 space-y-0.5 text-blue-700">
              <li>• <strong>Google Authenticator</strong> (iOS / Android)</li>
              <li>• <strong>Authy</strong> (iOS / Android / Desktop)</li>
              <li>• <strong>Microsoft Authenticator</strong> (iOS / Android)</li>
              <li>• Any TOTP-compatible authenticator app</li>
            </ul>
          </div>
        </li>
        <li className="flex gap-3">
          <span className="shrink-0 w-6 h-6 rounded-full bg-blue-600 text-white text-xs flex items-center justify-center font-bold">2</span>
          <div>
            <strong>Click "Enable Two-Factor Authentication" below</strong><br />
            <span className="text-blue-700">A QR code will appear. Open your authenticator app, tap the "+" or "Add account" button, and scan the QR code with your phone's camera.</span>
          </div>
        </li>
        <li className="flex gap-3">
          <span className="shrink-0 w-6 h-6 rounded-full bg-blue-600 text-white text-xs flex items-center justify-center font-bold">3</span>
          <div>
            <strong>Or enter the key manually</strong><br />
            <span className="text-blue-700">If you can't scan the QR code, your authenticator app will have an option to enter a setup key manually. Copy and paste the key shown below the QR code.</span>
          </div>
        </li>
        <li className="flex gap-3">
          <span className="shrink-0 w-6 h-6 rounded-full bg-blue-600 text-white text-xs flex items-center justify-center font-bold">4</span>
          <div>
            <strong>Enter the 6-digit verification code</strong><br />
            <span className="text-blue-700">Your authenticator app will generate a new 6-digit code every 30 seconds. Enter the current code in the field provided and click "Verify & Enable".</span>
          </div>
        </li>
        <li className="flex gap-3">
          <span className="shrink-0 w-6 h-6 rounded-full bg-blue-600 text-white text-xs flex items-center justify-center font-bold">5</span>
          <div>
            <strong>Done!</strong><br />
            <span className="text-blue-700">From now on, each time you log in you'll be asked for your authenticator code after your password. Keep your phone with you — you'll need it to log in.</span>
          </div>
        </li>
      </ol>
      <p className="text-xs text-blue-700 mt-2 flex items-start gap-1.5">
        <FiAlertTriangle size={12} className="shrink-0 mt-0.5" />
        <span>Important: If you lose access to your authenticator app, contact your administrator to disable 2FA on your account.</span>
      </p>
    </div>
  );
}

// ── 2FA Setup step ────────────────────────────────────────────────────────────

function SecurityStep({ onDone }) {
  const [howToOpen, setHowToOpen] = useState(false);
  const [twoFaEnabled, setTwoFaEnabled] = useState(null); // null=checking, true, false
  const [view, setView] = useState("idle"); // idle | setup | done
  const [setupData, setSetupData] = useState(null); // {qrUri, secret}
  const [code, setCode] = useState("");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    authApi.getTwoFactorStatus()
      .then((d) => {
        setTwoFaEnabled(!!d?.enabled);
        if (d?.enabled) setView("done");
      })
      .catch(() => setTwoFaEnabled(false));
  }, []);

  const handleStartSetup = async () => {
    setLoading(true);
    setError("");
    try {
      const data = await authApi.setupTwoFactor();
      setSetupData(data);
      setView("setup");
      setCode("");
    } catch (err) {
      setError(err.message || "Failed to generate 2FA secret. Please try again.");
    } finally {
      setLoading(false);
    }
  };

  const handleVerify = async (e) => {
    e.preventDefault();
    if (!code.trim()) return;
    setLoading(true);
    setError("");
    try {
      await authApi.enableTwoFactor(code.trim());
      setTwoFaEnabled(true);
      setView("done");
      setSetupData(null);
      setCode("");
    } catch (err) {
      setError(err.message || "Invalid code. Please try again.");
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="space-y-5">
      {/* Why 2FA */}
      <div className="bg-amber-50 border border-amber-200 rounded-xl p-4">
        <h3 className="font-semibold text-amber-900 flex items-center gap-2 mb-2">
          <FiShield size={16} /> Why you should enable Two-Factor Authentication
        </h3>
        <div className="text-sm text-amber-800 space-y-2">
          <p>
            Two-Factor Authentication (2FA) adds an extra layer of security to your account. Even if someone obtains
            your password, they cannot log in without also having access to your authenticator app.
          </p>
          <ul className="list-disc pl-5 space-y-1">
            <li>Protects against password theft, phishing, and credential stuffing attacks</li>
            <li>Ensures only you can access your account — even from unknown devices</li>
            <li>Recommended for all users, especially administrators and owners</li>
          </ul>
        </div>
      </div>

      {/* How to guide — expandable */}
      <div>
        <button
          type="button"
          onClick={() => setHowToOpen((o) => !o)}
          className="flex items-center gap-2 text-sm font-medium text-blue-600 hover:text-blue-700 transition-colors"
        >
          {howToOpen ? <FiChevronUp size={15} /> : <FiChevronDown size={15} />}
          How to set up Two-Factor Authentication
        </button>
        {howToOpen && (
          <div className="mt-3">
            <HowTo2FA />
          </div>
        )}
      </div>

      {/* 2FA action area */}
      {twoFaEnabled === null && (
        <div className="flex items-center gap-2 text-sm text-gray-400">
          <FiLoader size={14} className="animate-spin" /> Checking 2FA status…
        </div>
      )}

      {view === "done" && (
        <div className="flex items-center gap-3 p-4 bg-green-50 border border-green-200 rounded-xl">
          <div className="w-9 h-9 rounded-full bg-green-100 flex items-center justify-center shrink-0">
            <FiCheck size={18} className="text-green-600" />
          </div>
          <div>
            <p className="font-medium text-green-800">Two-Factor Authentication is enabled</p>
            <p className="text-sm text-green-700 mt-0.5">Your account is protected. You'll be asked for a code each time you log in.</p>
          </div>
        </div>
      )}

      {view === "idle" && twoFaEnabled === false && (
        <div className="space-y-3">
          <div className="flex items-start gap-3 p-4 bg-red-50 border border-red-200 rounded-xl">
            <FiAlertTriangle size={16} className="text-red-500 mt-0.5 shrink-0" />
            <div>
              <p className="font-medium text-red-800 text-sm">2FA is not yet enabled on your account</p>
              <p className="text-xs text-red-700 mt-0.5">Your account is only protected by your password. Enable 2FA for much stronger security.</p>
            </div>
          </div>
          {error && <p className="text-sm text-red-600">{error}</p>}
          <button
            type="button"
            onClick={handleStartSetup}
            disabled={loading}
            className="flex items-center gap-2 px-5 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors"
          >
            {loading ? <FiLoader size={14} className="animate-spin" /> : <FiShield size={14} />}
            Enable Two-Factor Authentication
          </button>
        </div>
      )}

      {view === "setup" && setupData && (
        <div className="space-y-4">
          <div className="border border-gray-200 rounded-xl p-4 bg-gray-50 space-y-3">
            <p className="text-sm font-medium text-gray-700">Scan this QR code with your authenticator app:</p>
            <div className="flex justify-center">
              <img
                src={`https://api.qrserver.com/v1/create-qr-code/?data=${encodeURIComponent(setupData.qrUri)}&size=180x180&margin=1`}
                alt="2FA QR Code"
                className="rounded-lg border border-gray-200"
                width={180}
                height={180}
              />
            </div>
            <div>
              <p className="text-xs font-medium text-gray-500 mb-1">Or enter this key manually:</p>
              <div className="font-mono text-sm bg-white border border-gray-200 rounded-lg px-3 py-2 select-all text-gray-800 tracking-widest text-center break-all">
                {setupData.secret}
              </div>
            </div>
          </div>

          <form onSubmit={handleVerify} className="space-y-3">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Enter the 6-digit code from your authenticator app
              </label>
              <input
                type="text"
                inputMode="numeric"
                pattern="[0-9]{6}"
                maxLength={6}
                value={code}
                onChange={(e) => setCode(e.target.value.replace(/\D/g, "").slice(0, 6))}
                placeholder="000000"
                className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none text-center text-xl tracking-widest font-mono"
                autoFocus
              />
            </div>
            {error && <p className="text-sm text-red-600">{error}</p>}
            <div className="flex gap-3">
              <button
                type="button"
                onClick={() => { setView("idle"); setSetupData(null); setCode(""); setError(""); }}
                className="flex-1 px-4 py-2 text-sm border border-gray-300 text-gray-600 rounded-lg hover:bg-gray-50 transition-colors"
              >
                Cancel
              </button>
              <button
                type="submit"
                disabled={loading || code.length !== 6}
                className="flex-1 flex items-center justify-center gap-2 px-4 py-2 text-sm bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors"
              >
                {loading ? <FiLoader size={14} className="animate-spin" /> : <FiCheck size={14} />}
                Verify & Enable
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Skip / Done button */}
      <div className="pt-2 border-t border-gray-100">
        <button
          type="button"
          onClick={onDone}
          className="w-full flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-medium text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
        >
          {view === "done" ? (
            <><FiCheck size={14} className="text-green-600" /> Continue to WikiHub</>
          ) : (
            <>Skip for now — set up 2FA later in Settings <FiArrowRight size={14} /></>
          )}
        </button>
        {view !== "done" && (
          <p className="text-center text-xs text-gray-400 mt-2">
            You can enable 2FA anytime from <strong>Settings → Security</strong>.
          </p>
        )}
      </div>
    </div>
  );
}

// ── Main OnboardingModal ──────────────────────────────────────────────────────

export default function OnboardingModal({ isOpen, onClose }) {
  const [step, setStep] = useState(0); // 0=Privacy, 1=Terms, 2=Security
  const [scrolledToBottom, setScrolledToBottom] = useState([false, false]);
  const scrollRef = useRef(null);

  // Reset state when modal opens
  useEffect(() => {
    if (isOpen) {
      setStep(0);
      setScrolledToBottom([false, false]);
    }
  }, [isOpen]);

  // Reset scroll position and read state when step changes
  useEffect(() => {
    if (scrollRef.current) {
      scrollRef.current.scrollTop = 0;
    }
  }, [step]);

  const handleScroll = useCallback(() => {
    if (step > 1 || !scrollRef.current) return;
    const el = scrollRef.current;
    const atBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 32;
    if (atBottom) {
      setScrolledToBottom((prev) => {
        const next = [...prev];
        next[step] = true;
        return next;
      });
    }
  }, [step]);

  if (!isOpen) return null;

  const canProceed = step > 1 || scrolledToBottom[step];

  const handleNext = () => {
    if (step < STEPS.length - 1) {
      setStep((s) => s + 1);
    }
  };

  const stepContent = [
    <PrivacyPolicyContent key="pp" />,
    <TermsContent key="tos" />,
    <SecurityStep key="sec" onDone={onClose} />,
  ];

  return (
    <div className="fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-2xl flex flex-col max-h-[92vh]">

        {/* Header */}
        <div className="px-6 pt-6 pb-4 border-b border-gray-100 shrink-0">
          <div className="flex items-center justify-between mb-4">
            <h2 className="text-lg font-bold text-gray-900">
              {step === 0 && "Privacy Policy"}
              {step === 1 && "Terms of Service"}
              {step === 2 && "Secure Your Account"}
            </h2>
            <span className="text-xs font-medium text-gray-400 bg-gray-100 px-2.5 py-1 rounded-full">
              Step {step + 1} of {STEPS.length}
            </span>
          </div>

          {/* Step progress bar */}
          <div className="flex gap-1.5">
            {STEPS.map((label, i) => (
              <div key={i} className="flex-1 space-y-1">
                <div className={`h-1.5 rounded-full transition-colors ${i < step ? "bg-blue-500" : i === step ? "bg-blue-400" : "bg-gray-100"}`} />
                <p className={`text-[10px] font-medium truncate transition-colors ${i === step ? "text-blue-600" : i < step ? "text-blue-400" : "text-gray-300"}`}>
                  {label}
                </p>
              </div>
            ))}
          </div>
        </div>

        {/* Step subtitle */}
        {step < 2 && (
          <div className="px-6 pt-3 pb-0 shrink-0">
            <p className="text-sm text-gray-500">
              {step === 0
                ? "Please read our Privacy Policy carefully. Scroll to the bottom to continue."
                : "Please read our Terms of Service carefully. Scroll to the bottom to continue."}
            </p>
            {!scrolledToBottom[step] && (
              <p className="text-xs text-amber-600 mt-1 flex items-center gap-1">
                <FiChevronDown size={12} className="animate-bounce" />
                Scroll down to read the full document before continuing.
              </p>
            )}
            {scrolledToBottom[step] && (
              <p className="text-xs text-green-600 mt-1 flex items-center gap-1">
                <FiCheck size={12} /> You've read this document.
              </p>
            )}
          </div>
        )}

        {/* Scrollable content */}
        <div
          ref={step < 2 ? scrollRef : null}
          onScroll={step < 2 ? handleScroll : undefined}
          className="flex-1 overflow-y-auto px-6 py-4 min-h-0"
        >
          {step === 2 ? (
            // Security step has its own scroll within its sub-sections
            <div>
              {stepContent[2]}
            </div>
          ) : (
            <>
              {stepContent[step]}
              {/* Extra padding so user must actually scroll */}
              <div className="h-6" />
              {/* View full page link */}
              <div className="pt-2 border-t border-gray-100">
                <Link
                  to={step === 0 ? "/privacy" : "/terms"}
                  target="_blank"
                  className="text-xs text-blue-500 hover:text-blue-700 flex items-center gap-1"
                >
                  <FiExternalLink size={11} />
                  View full {step === 0 ? "Privacy Policy" : "Terms of Service"} page
                </Link>
              </div>
            </>
          )}
        </div>

        {/* Footer — only shown for steps 0 and 1 */}
        {step < 2 && (
          <div className="px-6 py-4 border-t border-gray-100 shrink-0 flex items-center justify-between gap-4">
            <p className="text-xs text-gray-400">
              {step === 0
                ? "By continuing you acknowledge our Privacy Policy."
                : "By continuing you agree to our Terms of Service."}
            </p>
            <button
              type="button"
              onClick={handleNext}
              disabled={!canProceed}
              className="flex items-center gap-2 px-5 py-2 text-sm font-medium bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors shrink-0"
            >
              {step === 1 ? "Continue to Security" : "I've Read This"} <FiArrowRight size={14} />
            </button>
          </div>
        )}
      </div>
    </div>
  );
}
