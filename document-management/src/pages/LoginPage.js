// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { useState, useEffect } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import { useAuth } from "../context/AuthContext";
import { useGoogleLogin } from "@react-oauth/google";
import { authApi } from "../services/api";
import { FiEye, FiEyeOff, FiShield } from "react-icons/fi";

export default function LoginPage() {
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [googleLoading, setGoogleLoading] = useState(false);
  const [googleError, setGoogleError] = useState(null);

  // 2FA step
  const [twoFaPending, setTwoFaPending] = useState(false);
  const [pendingToken, setPendingToken] = useState(null);
  const [twoFaCode, setTwoFaCode] = useState("");
  const [twoFaError, setTwoFaError] = useState(null);
  const [twoFaSubmitting, setTwoFaSubmitting] = useState(false);

  const [googleConfigured, setGoogleConfigured] = useState(false);

  const { login, verifyTwoFactor, loginWithGoogle, authError } = useAuth();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const isSuspended = searchParams.get("license_suspended") === "1";

  useEffect(() => {
    authApi.setupStatus().then((res) => {
      setGoogleConfigured(!!res.googleConfigured);
    }).catch(() => { });
  }, []);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setSubmitting(true);
    try {
      const result = await login(username, password);
      if (result.requiresTwoFactor) {
        setPendingToken(result.pendingToken);
        setTwoFaPending(true);
      } else if (!result.error) {
        navigate("/dashboard");
      }
    } finally {
      setSubmitting(false);
    }
  };

  const handleTwoFaSubmit = async (e) => {
    e.preventDefault();
    setTwoFaError(null);
    setTwoFaSubmitting(true);
    try {
      const ok = await verifyTwoFactor(pendingToken, twoFaCode);
      if (ok) {
        navigate("/dashboard");
      } else {
        setTwoFaError("Invalid code. Please try again.");
      }
    } finally {
      setTwoFaSubmitting(false);
    }
  };

  const handleGoogleSuccess = async (tokenResponse) => {
    setGoogleError(null);
    setGoogleLoading(true);
    try {
      const result = await loginWithGoogle(tokenResponse.access_token);
      if (result.status === "ok") {
        navigate("/dashboard");
      } else if (result.status === "pending_2fa") {
        setPendingToken(result.pendingToken);
        setTwoFaPending(true);
      } else if (result.status === "new") {
        setGoogleError("No account found for this Google account. Please ask your administrator for an invite.");
      } else if (result.status === "error") {
        setGoogleError(authError || "Google sign-in failed. Please try again.");
      }
    } finally {
      setGoogleLoading(false);
    }
  };

  const openGoogleLogin = useGoogleLogin({
    scope: "openid email profile",
    onSuccess: handleGoogleSuccess,
    onError: () => setGoogleError("Google sign-in failed. Please try again."),
  });

  // 2FA verification step
  if (twoFaPending) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-gray-100">
        <div className="bg-white p-8 rounded-lg shadow-md w-full max-w-sm">
          <div className="flex justify-center mb-4">
            <div className="w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center">
              <FiShield size={22} className="text-blue-600" />
            </div>
          </div>
          <h1 className="text-xl font-bold text-center text-gray-800 mb-1">Two-Factor Authentication</h1>
          <p className="text-sm text-center text-gray-500 mb-6">
            Enter the 6-digit code from your authenticator app.
          </p>
          <form onSubmit={handleTwoFaSubmit} className="space-y-4">
            <input
              type="text"
              inputMode="numeric"
              maxLength={6}
              value={twoFaCode}
              onChange={(e) => setTwoFaCode(e.target.value.replace(/\D/g, ""))}
              placeholder="000000"
              autoFocus
              required
              className="w-full px-3 py-2 border border-gray-300 rounded-md text-center text-xl tracking-widest focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
            {twoFaError && <p className="text-red-500 text-sm text-center">{twoFaError}</p>}
            <button
              type="submit"
              disabled={twoFaSubmitting || twoFaCode.length < 6}
              className="w-full bg-blue-600 text-white py-2 rounded-md hover:bg-blue-700 transition-colors font-medium disabled:opacity-50"
            >
              {twoFaSubmitting ? "Verifying…" : "Verify"}
            </button>
            <button
              type="button"
              onClick={() => { setTwoFaPending(false); setPendingToken(null); setTwoFaCode(""); }}
              className="w-full text-sm text-gray-500 hover:text-gray-700 mt-1"
            >
              Back to sign in
            </button>
          </form>
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-screen flex items-center justify-center bg-gray-100">
      <div className="bg-white p-8 rounded-lg shadow-md w-full max-w-sm">
        <h1 className="text-2xl font-bold text-center text-gray-800 mb-6">
          WikiHub
        </h1>

        {isSuspended && (
          <div className="mb-4 bg-red-50 border border-red-200 text-red-700 px-3 py-2 rounded-md text-sm text-center">
            <strong>License Issue Detected</strong>
            <p className="mt-1">
              Your organization's license has expired or been suspended.
              Please contact the administrator at <a href="mailto:noreply@wpfoss.com" className="font-semibold underline">noreply@wpfoss.com</a> immediately to restore access.
            </p>
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-4">
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Username or Email
            </label>
            <input
              type="text"
              value={username}
              onChange={(e) => setUsername(e.target.value)}
              required
              className="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
              placeholder="Username or email"
            />
          </div>
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Password
            </label>
            <div className="relative">
              <input
                type={showPassword ? "text" : "password"}
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                required
                className="w-full px-3 py-2 pr-10 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                placeholder="••••••••"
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
            <div className="text-right mt-1">
              <button
                type="button"
                onClick={() => navigate("/forgot-password")}
                className="text-xs text-blue-600 hover:text-blue-500"
              >
                Forgot password?
              </button>
            </div>
          </div>
          {authError && (
            <p className="text-red-500 text-sm text-center">{authError}</p>
          )}
          <button
            type="submit"
            disabled={submitting}
            className="w-full bg-blue-600 text-white py-2 rounded-md hover:bg-blue-700 transition-colors font-medium disabled:opacity-50"
          >
            {submitting ? "Signing in..." : "Sign In"}
          </button>
        </form>

        {/* Google sign-in — only shown when OAuth credentials are configured */}
        {googleConfigured && (
          <>
            <div className="flex items-center gap-3 my-4">
              <div className="flex-1 h-px bg-gray-200" />
              <span className="text-xs text-gray-400">or</span>
              <div className="flex-1 h-px bg-gray-200" />
            </div>
            <div className="flex justify-center">
              <button
                type="button"
                onClick={openGoogleLogin}
                disabled={googleLoading}
                className="w-80 flex items-center justify-center gap-3 px-4 py-2.5 border border-gray-300 rounded text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
              >
                <svg width="18" height="18" viewBox="0 0 24 24">
                  <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
                  <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
                  <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" />
                  <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" />
                </svg>
                {googleLoading ? "Signing in…" : "Continue with Google"}
              </button>
            </div>
            {googleError && (
              <p className="text-red-500 text-sm text-center mt-2">{googleError}</p>
            )}
          </>
        )}

        <div className="mt-8 pt-6 border-t border-gray-100 flex flex-wrap justify-center gap-x-4 gap-y-2 text-xs text-gray-400">
          <button onClick={() => navigate("/eula")} className="hover:text-blue-600 transition-colors">EULA</button>
          <button onClick={() => navigate("/privacy")} className="hover:text-blue-600 transition-colors">Privacy Policy</button>
          <button onClick={() => navigate("/terms")} className="hover:text-blue-600 transition-colors">Terms of Service</button>
        </div>
      </div>
    </div>
  );
}
