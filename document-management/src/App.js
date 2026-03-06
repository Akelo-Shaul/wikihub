// Copyright (c) 2026 WP-FOSS (brian@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { BrowserRouter, Routes, Route, Navigate } from "react-router-dom";
import { AuthProvider } from "./context/AuthContext";
import { ToastProvider } from "./context/ToastContext";
import { CategoryProvider } from "./context/CategoryContext";
import { WikiHubProvider } from "./context/WikiHubContext";
import { GoogleProvider } from "./context/GoogleContext";
import { NotificationsProvider } from "./context/NotificationsContext";
import LoginPage from "./pages/LoginPage";
import Dashboard from "./pages/Dashboard";
import UserManagement from "./pages/UserManagement";
import ForgotPasswordPage from "./pages/ForgotPasswordPage";
import ResetPasswordPage from "./pages/ResetPasswordPage";
import SettingsPage from "./pages/SettingsPage";
import OrgSettingsPage from "./pages/OrgSettingsPage";
import PrivacyPolicy from "./pages/PrivacyPolicy";
import TermsOfService from "./pages/TermsOfService";
import EULA from "./pages/EULA";
import ProtectedRoute from "./components/ProtectedRoute";
import PublicRoute from "./components/PublicRoute";

function App() {
  return (
    <AuthProvider>
      <ToastProvider>
        <CategoryProvider>
          <WikiHubProvider>
            <GoogleProvider>
              <NotificationsProvider>
                <BrowserRouter>
                  <Routes>
                    <Route path="/" element={<PublicRoute><LoginPage /></PublicRoute>} />
                    <Route path="/forgot-password" element={<ForgotPasswordPage />} />
                    <Route path="/reset-password" element={<ResetPasswordPage />} />
                    <Route
                      path="/dashboard"
                      element={
                        <ProtectedRoute>
                          <Dashboard />
                        </ProtectedRoute>
                      }
                    />
                    <Route
                      path="/admin/users"
                      element={
                        <ProtectedRoute>
                          <UserManagement />
                        </ProtectedRoute>
                      }
                    />
                    <Route
                      path="/settings"
                      element={
                        <ProtectedRoute>
                          <SettingsPage />
                        </ProtectedRoute>
                      }
                    />
                    <Route
                      path="/admin/settings"
                      element={
                        <ProtectedRoute>
                          <OrgSettingsPage />
                        </ProtectedRoute>
                      }
                    />
                    <Route path="/privacy" element={<PrivacyPolicy />} />
                    <Route path="/terms" element={<TermsOfService />} />
                    <Route path="/eula" element={<EULA />} />
                    <Route path="*" element={<Navigate to="/" replace />} />
                  </Routes>
                </BrowserRouter>
              </NotificationsProvider>
            </GoogleProvider>
          </WikiHubProvider>
        </CategoryProvider>
      </ToastProvider>
    </AuthProvider>
  );
}

export default App;
