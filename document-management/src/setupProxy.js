// Copyright (c) 2026 WP-FOSS (brian@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.
// Sets Cross-Origin-Opener-Policy during local development so Google OAuth
// popups can communicate back to the opener window (fixes COOP warnings).
module.exports = function (app) {
  app.use((req, res, next) => {
    res.setHeader("Cross-Origin-Opener-Policy", "same-origin-allow-popups");
    next();
  });
};
