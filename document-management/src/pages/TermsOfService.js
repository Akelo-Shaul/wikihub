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

export default function TermsOfService() {
  return (
    <div className="min-h-screen bg-gray-50">
      {/* Header */}
      <header className="bg-white border-b border-gray-200 sticky top-0 z-10">
        <div className="max-w-3xl mx-auto px-6 py-4 flex items-center justify-between">
          <Link to="/" className="text-lg font-bold text-blue-600 hover:text-blue-700">WikiHub</Link>
          <nav className="flex items-center gap-4 text-sm text-gray-500">
            <Link to="/privacy" className="hover:text-gray-800">Privacy Policy</Link>
            <Link to="/terms" className="font-medium text-blue-600">Terms of Service</Link>
          </nav>
        </div>
      </header>

      <main className="max-w-3xl mx-auto px-6 py-10">
        <div className="mb-8">
          <h1 className="text-3xl font-bold text-gray-900">Terms of Service</h1>
          <p className="mt-2 text-sm text-gray-400">Last updated: March 2026</p>
        </div>

        <Section title="1. Acceptance of Terms">
          <p>
            By accessing or using WikiHub ("the Service," "the Application"), you agree to be bound by these Terms of
            Service ("Terms"). If you do not agree to these Terms, you may not use the Service.
          </p>
          <p>
            WikiHub is a self-hosted document and link management platform deployed by and for your organisation. These
            Terms govern your use of the application within that context.
          </p>
        </Section>

        <Section title="2. Description of the Service">
          <p>
            WikiHub is an internal knowledge-management and link-organisation tool that allows authorised members of an
            organisation to:
          </p>
          <ul className="list-disc pl-5 space-y-1">
            <li>Create and manage categorised collections of links and resources</li>
            <li>Share knowledge and documents with team members</li>
            <li>Optionally synchronise content with Google Drive</li>
            <li>Manage organisational users, roles, and access permissions</li>
          </ul>
          <p>
            The Service is provided to authorised users only. Access is granted by invitation from your organisation's
            administrator.
          </p>
        </Section>

        <Section title="3. License Terms">
          <p>
            WikiHub requires a valid commercial license for each installation. Each license key is issued for
            a single installation on a single server and is non-transferable. The following restrictions apply:
          </p>
          <ul className="list-disc pl-5 space-y-1">
            <li><strong>One install per license:</strong> Each license key may be used for one WikiHub installation
            only. Running multiple instances on separate servers or domains requires separate license keys.</li>
            <li><strong>Domain-locked:</strong> The license is bound to the server fingerprint (hostname and IP address)
            recorded at installation time. Moving the installation to a different server requires contacting us for
            a license transfer.</li>
            <li><strong>Non-transferable:</strong> Licenses may not be sold, sublicensed, or transferred to another
            party without prior written consent from WP-FOSS.</li>
            <li><strong>Ongoing validation:</strong> The installation performs a daily background license check with
            our licensing server. Persistent validation failures (after a 3-day grace period) will result in the
            API returning a 402 error until the license is re-validated.</li>
            <li><strong>Revocation:</strong> We reserve the right to revoke a license if these Terms are violated.
            Upon revocation, the installation will cease to function after the grace period.</li>
          </ul>
          <p>
            To obtain a license or request a transfer, contact{" "}
            <a href="mailto:brian@wpfoss.com" className="text-blue-600 hover:underline">brian@wpfoss.com</a>.
          </p>
        </Section>

        <Section title="4. Account Requirements and Eligibility">
          <p>To use WikiHub, you must:</p>
          <ul className="list-disc pl-5 space-y-1">
            <li>Be invited by an authorised administrator of your organisation</li>
            <li>Provide accurate and truthful information when setting up your account</li>
            <li>Be of legal age to enter into a binding agreement under applicable law</li>
            <li>Keep your login credentials confidential and not share them with others</li>
          </ul>
          <p>
            You are responsible for all activities that occur under your account. If you believe your account has been
            compromised, notify your administrator immediately.
          </p>
        </Section>

        <Section title="5. User Responsibilities">
          <p>When using WikiHub, you agree to:</p>
          <ul className="list-disc pl-5 space-y-1">
            <li>Use the Service only for lawful, legitimate organisational purposes</li>
            <li>Maintain the confidentiality of any sensitive information shared within the platform</li>
            <li>Keep your password secure and enable Two-Factor Authentication where possible</li>
            <li>Report any security vulnerabilities or misuse to your administrator promptly</li>
            <li>Comply with your organisation's acceptable use policies and applicable laws</li>
          </ul>
        </Section>

        <Section title="6. Prohibited Uses">
          <p>You may not use WikiHub to:</p>
          <ul className="list-disc pl-5 space-y-1">
            <li>Upload, store, or share illegal, harmful, or offensive content</li>
            <li>Attempt to gain unauthorised access to restricted areas of the application or server</li>
            <li>Interfere with or disrupt the Service's operation, security, or availability</li>
            <li>Use automated tools, bots, or scripts to extract data without authorisation</li>
            <li>Circumvent or disable security features, including authentication mechanisms or license validation</li>
            <li>Share your account credentials with other individuals</li>
            <li>Use the platform for purposes outside of your organisation's intended use</li>
          </ul>
          <p>
            Violation of these prohibitions may result in immediate account suspension or termination at the discretion
            of your organisation's administrator.
          </p>
        </Section>

        <Section title="7. Google Services Integration">
          <p>
            WikiHub offers an optional integration with Google Drive. By connecting your Google account, you
            authorise WikiHub to access your Google Drive solely to provide the integration feature you have
            explicitly enabled.
          </p>
          <p>
            This integration is governed by{" "}
            <a href="https://policies.google.com/terms" className="text-blue-600 hover:underline" target="_blank" rel="noopener noreferrer">
              Google's Terms of Service
            </a>{" "}and{" "}
            <a href="https://policies.google.com/privacy" className="text-blue-600 hover:underline" target="_blank" rel="noopener noreferrer">
              Privacy Policy
            </a>. You can disconnect your Google account at any time in your Settings.
          </p>
        </Section>

        <Section title="8. Intellectual Property">
          <p>
            The WikiHub application software is distributed under the WikiHub Source-Available License.
            The source code is available for internal use and modification. Redistribution, resale,
            or offering the software as a hosted service to third parties is not permitted under this licence.
          </p>
          <p>
            Content you create within WikiHub (categories, links, descriptions) remains your organisation's property.
            WikiHub does not claim ownership of any content you submit to the platform.
          </p>
        </Section>

        <Section title="9. Data and Privacy">
          <p>
            Your use of WikiHub is also governed by our{" "}
            <Link to="/privacy" className="text-blue-600 hover:underline">Privacy Policy</Link>, which is incorporated
            into these Terms by reference.
          </p>
          <p>
            As a self-hosted application, all data is stored on your organisation's infrastructure. We strongly
            recommend implementing appropriate backups, access controls, and server security measures.
          </p>
        </Section>

        <Section title="10. Service Availability">
          <p>
            WikiHub is provided as-is by the organisation's administrator. The Service is hosted on infrastructure
            controlled by your organisation, and availability depends on that infrastructure.
          </p>
          <p>
            We do not guarantee uninterrupted, error-free operation of the Service. Scheduled maintenance, updates,
            or infrastructure issues may cause temporary unavailability.
          </p>
        </Section>

        <Section title="11. Disclaimer of Warranties">
          <p>
            WikiHub is provided on an "as is" and "as available" basis without warranties of any kind, express or
            implied, including but not limited to warranties of merchantability, fitness for a particular purpose, or
            non-infringement.
          </p>
          <p>
            To the fullest extent permitted by applicable law, we disclaim all warranties related to the reliability,
            accuracy, or completeness of any content accessible through the Service.
          </p>
        </Section>

        <Section title="12. Limitation of Liability">
          <p>
            To the fullest extent permitted by applicable law, neither WikiHub's developers nor your organisation's
            administrators shall be liable for any indirect, incidental, special, or consequential damages arising
            from your use of, or inability to use, the Service.
          </p>
          <p>
            This includes, without limitation, loss of data, loss of revenue, or any other losses resulting from
            security breaches, service interruptions, or errors in the application.
          </p>
        </Section>

        <Section title="13. Account Termination">
          <p>
            Your organisation's administrator may suspend or terminate your account at any time for violations of
            these Terms or for any other organisational reason. Upon termination, your access to the Service will
            cease immediately.
          </p>
          <p>
            You may also request account deletion from your administrator, after which your personal data will be
            removed in accordance with our Privacy Policy.
          </p>
        </Section>

        <Section title="14. Changes to These Terms">
          <p>
            These Terms may be updated from time to time. The "Last updated" date at the top of this page reflects
            the most recent revision. Continued use of WikiHub after changes are posted constitutes acceptance of
            the revised Terms.
          </p>
          <p>
            For significant changes, administrators may notify users through the platform's announcement system.
          </p>
        </Section>

        <Section title="15. Governing Law">
          <p>
            These Terms are governed by the laws of the jurisdiction in which your organisation operates. Any
            disputes arising from these Terms shall be subject to the exclusive jurisdiction of the courts of that
            jurisdiction.
          </p>
        </Section>

        <Section title="16. Contact">
          <p>
            If you have questions about these Terms of Service, please contact your organisation's WikiHub
            administrator or reach us at:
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
