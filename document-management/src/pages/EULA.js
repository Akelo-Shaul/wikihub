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

export default function EULA() {
    return (
        <div className="min-h-screen bg-gray-50">
            {/* Header */}
            <header className="bg-white border-b border-gray-200 sticky top-0 z-10">
                <div className="max-w-3xl mx-auto px-6 py-4 flex items-center justify-between">
                    <Link to="/" className="text-lg font-bold text-blue-600 hover:text-blue-700">WikiHub</Link>
                    <nav className="flex items-center gap-4 text-sm text-gray-500">
                        <Link to="/eula" className="font-medium text-blue-600">EULA</Link>
                        <Link to="/privacy" className="hover:text-gray-800">Privacy</Link>
                        <Link to="/terms" className="hover:text-gray-800">Terms</Link>
                    </nav>
                </div>
            </header>

            <main className="max-w-3xl mx-auto px-6 py-10">
                <div className="mb-8">
                    <h1 className="text-3xl font-bold text-gray-900">End User License Agreement</h1>
                    <p className="mt-2 text-sm text-gray-400">Effective date: 1 March 2026</p>
                </div>

                <p className="text-sm text-gray-600 mb-8 italic">
                    Please read this End User License Agreement ("Agreement") carefully before installing or using WikiHub ("Software").
                    By installing, copying, or otherwise using the Software, you agree to be bound by the terms of this Agreement.
                </p>

                <Section title="1. Definitions">
                    <ul className="list-disc pl-5 space-y-1">
                        <li><strong>Software</strong> — the WikiHub application and all associated code, compiled output, configuration, templates, and documentation.</li>
                        <li><strong>Licensor</strong> — WP-FOSS Ltd., the entity that owns and distributes the Software commercially.</li>
                        <li><strong>Licensee</strong> — the individual or organisation that has purchased a valid License Key and installs or uses the Software.</li>
                        <li><strong>License Key</strong> — the unique key and token issued by the Licensor upon purchase, required to activate the Software.</li>
                    </ul>
                </Section>

                <Section title="2. Grant of License">
                    <p>Subject to payment of applicable fees and acceptance of this Agreement, the Licensor grants the Licensee a limited, non-exclusive, non-transferable, non-sublicensable license to:</p>
                    <ul className="list-disc pl-5 space-y-1">
                        <li>Install and run one (1) instance of the Software on a single server or hosting environment for internal business use;</li>
                        <li>Use the Software for the Licensee's own purposes by authorised employees or contractors.</li>
                    </ul>
                </Section>

                <Section title="3. Restrictions">
                    <p>The Licensee may not, without prior written permission from the Licensor:</p>
                    <ul className="list-disc pl-5 space-y-1">
                        <li>Decompile, reverse engineer, disassemble, or attempt to derive the source code;</li>
                        <li>Distribute, resell, sublicense, rent, lease, or transfer the Software to any third party;</li>
                        <li>Use the Software as the basis for a competing product or service;</li>
                        <li>Remove or alter any copyright, trademark, or attribution notices.</li>
                    </ul>
                </Section>

                <Section title="4. Intellectual Property">
                    <p>The Software is proprietary and confidential. No source code is provided with the license. This Agreement does not convey any ownership interest in the Software to the Licensee. All rights not expressly granted are reserved by WP-FOSS Ltd.</p>
                </Section>

                <Section title="5. Governing Law">
                    <p>This Agreement is governed by the laws of Kenya. Any disputes are subject to the exclusive jurisdiction of the courts of Kenya.</p>
                </Section>

                <Section title="6. Contact">
                    <p>Licensing enquiries: <a href="mailto:legal@wpfoss.com" className="text-blue-600 hover:underline">legal@wpfoss.com</a></p>
                </Section>
            </main>

            <footer className="border-t border-gray-200 bg-white mt-12">
                <div className="max-w-3xl mx-auto px-6 py-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-sm text-gray-400">
                    <span>© {new Date().getFullYear()} WP-FOSS Ltd. All rights reserved.</span>
                    <div className="flex gap-4">
                        <Link to="/privacy" className="hover:text-gray-600">Privacy Policy</Link>
                        <Link to="/terms" className="hover:text-gray-600">Terms of Service</Link>
                    </div>
                </div>
            </footer>
        </div>
    );
}
