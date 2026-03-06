// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
import { Link } from "react-router-dom";

function Section({ title, children }) {
  return (
    <section className="mb-8">
      <h2 className="text-lg font-semibold text-gray-800 mb-3 pb-2 border-b border-gray-100">{title}</h2>
      <div className="text-sm text-gray-600 leading-relaxed space-y-3">{children}</div>
    </section>
  );
}

export default function PrivacyPolicy() {
  return (
    <div className="min-h-screen bg-gray-50">
      {/* Header */}
      <header className="bg-white border-b border-gray-200 sticky top-0 z-10">
        <div className="max-w-3xl mx-auto px-6 py-4 flex items-center justify-between">
          <Link to="/" className="text-lg font-bold text-blue-600 hover:text-blue-700">WikiHub</Link>
          <nav className="flex items-center gap-4 text-sm text-gray-500">
            <Link to="/privacy" className="font-medium text-blue-600">Privacy Policy</Link>
            <Link to="/terms" className="hover:text-gray-800">Terms of Service</Link>
          </nav>
        </div>
      </header>

      <main className="max-w-3xl mx-auto px-6 py-10">
        <div className="mb-8">
          <h1 className="text-3xl font-bold text-gray-900">Privacy Policy</h1>
          <p className="mt-2 text-sm text-gray-400">Last updated: March 2026</p>
        </div>

        <Section title="1. Introduction">
          <p>
            WikiHub ("we," "us," or "our") is a self-hosted document and link management platform designed for internal
            organisational use. This Privacy Policy explains how we collect, use, and protect information when you use
            our application.
          </p>
          <p>
            By accessing or using WikiHub, you agree to the practices described in this policy. If you do not agree,
            please discontinue use of the application.
          </p>
        </Section>

        <Section title="2. Information We Collect">
          <p><strong>Account Information:</strong> When you are invited to WikiHub, we collect your name, email address,
          and a securely hashed password. Administrators may also assign you organisational roles.</p>

          <p><strong>Profile Data:</strong> You may optionally update your display name and email address within the
          application.</p>

          <p><strong>Content You Create:</strong> We store categories, links, descriptions, and any other content you
          add to the platform on behalf of your organisation.</p>

          <p><strong>Authentication Data:</strong> If you enable Two-Factor Authentication (2FA), we store an encrypted
          TOTP secret associated with your account. We do not store plaintext passwords — all passwords are hashed using
          bcrypt before storage.</p>

          <p><strong>Google Account Data (optional):</strong> If you connect your Google account to enable Google Drive
          integration, we request and store an OAuth refresh token (encrypted at rest using AES-256) to maintain the
          connection. We access only the Drive data necessary to provide the integration feature.</p>

          <p><strong>Usage Data:</strong> We log certain administrative actions (such as user management events) to an
          internal activity log for security and auditing purposes. This data is not shared outside your organisation.</p>

          <p><strong>License Key Data:</strong> During installation, a License Key and License Token are validated with
          our licensing server (oauth.wpfoss.com) and stored in your server's environment configuration file. This data
          is used solely to verify that your installation is properly licensed. The license key, token, and a server
          fingerprint (an MD5 hash of your server's hostname and IP address) are transmitted to our licensing server
          for validation on a daily basis. No personal user data is included in this transmission.</p>
        </Section>

        <Section title="3. How We Use Your Information">
          <p>We use the information collected solely to:</p>
          <ul className="list-disc pl-5 space-y-1">
            <li>Provide and operate the WikiHub platform for your organisation</li>
            <li>Authenticate users and maintain session security</li>
            <li>Send transactional emails such as account invitations, password resets, and security notifications</li>
            <li>Enable optional Google Drive synchronisation if you choose to connect your Google account</li>
            <li>Maintain an internal audit log for security and administrative oversight</li>
            <li>Display in-app notifications and announcements relevant to your account</li>
            <li>Verify that your WikiHub installation holds a valid license</li>
          </ul>
          <p>We do not use your information for advertising, profiling, or any purpose unrelated to operating the service.</p>
        </Section>

        <Section title="4. Data Sharing and Disclosure">
          <p>
            WikiHub is a self-hosted application — your data resides on your organisation's own server infrastructure.
            We do not sell, rent, or share your personal information with third parties except in the following limited
            circumstances:
          </p>
          <ul className="list-disc pl-5 space-y-1">
            <li><strong>Google APIs:</strong> If you enable Google Drive integration, data is exchanged with Google's
            APIs solely to provide that feature. This usage complies with the{" "}
            <a href="https://developers.google.com/terms/api-services-user-data-policy" className="text-blue-600 hover:underline" target="_blank" rel="noopener noreferrer">
              Google API Services User Data Policy
            </a>, including the Limited Use requirements.</li>
            <li><strong>Email delivery:</strong> Your email address is used to send transactional messages via the
            configured SMTP service. No email content is stored by third-party providers beyond standard mail delivery
            logs.</li>
            <li><strong>License validation:</strong> A server fingerprint (MD5 hash of hostname and IP), your license
            key, and license token are transmitted to our licensing relay at oauth.wpfoss.com to verify installation
            validity. No personal user data is shared.</li>
            <li><strong>Legal requirements:</strong> We may disclose information if required by applicable law or to
            protect the rights, property, or safety of users or the organisation.</li>
          </ul>
        </Section>

        <Section title="5. Google API Limited Use Disclosure">
          <p>
            WikiHub's use of information received from Google APIs adheres to the{" "}
            <a href="https://developers.google.com/terms/api-services-user-data-policy" className="text-blue-600 hover:underline" target="_blank" rel="noopener noreferrer">
              Google API Services User Data Policy
            </a>, including the Limited Use requirements. Specifically:
          </p>
          <ul className="list-disc pl-5 space-y-1">
            <li>Google user data is used only to provide the Google Drive integration feature you explicitly authorise.</li>
            <li>We do not transfer Google user data to others except as necessary to provide this feature.</li>
            <li>We do not use Google user data for serving advertisements.</li>
            <li>We do not allow humans to read Google user data unless you explicitly provide consent, it is necessary for
            security purposes, or it is required by law.</li>
          </ul>
        </Section>

        <Section title="6. Data Security">
          <p>We implement appropriate technical and organisational measures to protect your data, including:</p>
          <ul className="list-disc pl-5 space-y-1">
            <li>Passwords are hashed using bcrypt and never stored in plaintext</li>
            <li>Google OAuth refresh tokens are encrypted at rest using AES-256-CBC</li>
            <li>TOTP secrets for 2FA are encrypted in the database</li>
            <li>All API access requires valid authentication tokens (JWT)</li>
            <li>Rate limiting is applied to login and authentication endpoints</li>
          </ul>
          <p>
            While we take security seriously, no system is completely immune to vulnerabilities. We encourage all users
            to use strong passwords and enable Two-Factor Authentication.
          </p>
        </Section>

        <Section title="7. Data Retention">
          <p>
            Your account data is retained for as long as your account is active. Administrators can delete user
            accounts, which removes associated personal data. Archived content may be retained until permanently deleted
            by an administrator.
          </p>
          <p>
            Activity log entries are retained for internal auditing purposes and may be purged by administrators at any
            time.
          </p>
        </Section>

        <Section title="8. Cookies and Local Storage">
          <p>
            WikiHub uses your browser's <strong>localStorage</strong> to store your authentication token (JWT) and
            user session preferences. This is essential for keeping you logged in between page visits.
          </p>
          <p>
            We do not use tracking cookies, advertising cookies, or any third-party analytics cookies. No cookie
            consent banner is required as we only use strictly necessary session storage.
          </p>
        </Section>

        <Section title="9. Your Rights">
          <p>Depending on applicable law, you may have the right to:</p>
          <ul className="list-disc pl-5 space-y-1">
            <li>Access the personal data we hold about you</li>
            <li>Correct inaccurate data in your profile</li>
            <li>Request deletion of your account and associated personal data</li>
            <li>Revoke Google Drive access by disconnecting your Google account in Settings</li>
          </ul>
          <p>To exercise any of these rights, contact your organisation's WikiHub administrator.</p>
        </Section>

        <Section title="10. Changes to This Policy">
          <p>
            We may update this Privacy Policy from time to time. When we do, the "Last updated" date at the top of this
            page will reflect the change. Continued use of WikiHub after changes constitutes acceptance of the revised
            policy.
          </p>
        </Section>

        <Section title="11. Contact">
          <p>
            If you have questions or concerns about this Privacy Policy or our data practices, please contact your
            organisation's administrator or reach us at:
          </p>
          <p className="mt-2 font-mono text-xs bg-gray-100 px-3 py-2 rounded-lg">
            hello@wpfoss.com
          </p>
        </Section>
      </main>

      <footer className="border-t border-gray-200 bg-white mt-12">
        <div className="max-w-3xl mx-auto px-6 py-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-sm text-gray-400">
          <span>© {new Date().getFullYear()} WikiHub. All rights reserved.</span>
          <div className="flex gap-4">
            <Link to="/privacy" className="hover:text-gray-600">Privacy Policy</Link>
            <Link to="/terms" className="hover:text-gray-600">Terms of Service</Link>
          </div>
        </div>
      </footer>
    </div>
  );
}
