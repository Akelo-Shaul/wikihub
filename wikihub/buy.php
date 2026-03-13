<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Get WikiHub — WPfoss</title>
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Red+Hat+Display:wght@600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Red+Hat+Display:wght@600;700&display=swap" rel="stylesheet"></noscript>
    <style>
        :root { --primary-color: #00A86B; }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', sans-serif; background-color: #f8f9fa; color: #333; line-height: 1.6; }
        .container { max-width: 1296px; margin: 0 auto; padding: 0 24px; }
        header { background: rgba(255,255,255,.95); backdrop-filter: blur(10px); height: 130px; position: sticky; top: 0; z-index: 1000; border-bottom: 1px solid #e0e0e0; box-shadow: 0 2px 10px rgba(0,0,0,.05); width: 100%; }
        .header-content { display: flex; justify-content: space-between; align-items: center; }
        .logo img { height: 180px; width: auto; max-height: 100%; display: flex; }
        nav ul { display: flex; list-style: none; gap: 40px; }
        nav a { color: #333; text-decoration: none; font-weight: 500; transition: color 0.3s; }
        nav a:hover, nav a.active { color: var(--primary-color); }

        /* Purchase card */
        .checkout-section { padding: 80px 0; }
        .checkout-wrap { max-width: 520px; margin: 0 auto; }
        .back-link { font-size: .875rem; color: var(--primary-color); text-decoration: none; display: inline-flex; align-items: center; gap: .4rem; margin-bottom: 2rem; }
        .back-link:hover { opacity: .8; }
        .card { background: #fff; border: 1px solid #e0e0e0; border-radius: 24px; padding: 2.5rem; }
        .card-title { font-family: 'Red Hat Display', sans-serif; font-size: 1.75rem; font-weight: 700; color: #111; margin-bottom: .25rem; }
        .card-sub { color: #6b7280; font-size: .9rem; margin-bottom: 2rem; }
        .price-row { display: flex; align-items: baseline; gap: .5rem; margin-bottom: 1.5rem; }
        .price { font-size: 2.5rem; font-weight: 900; color: #111; font-family: 'Red Hat Display', sans-serif; }
        .price-note { font-size: .875rem; color: #6b7280; }
        .features { list-style: none; margin-bottom: 2rem; display: flex; flex-direction: column; gap: .6rem; }
        .features li { display: flex; align-items: center; gap: .6rem; font-size: .9rem; color: #374151; }
        .features li::before { content: '✓'; color: var(--primary-color); font-weight: 700; flex-shrink: 0; font-size: 1rem; }
        .divider { border: none; border-top: 1px solid #f1f5f9; margin: 1.5rem 0; }
        label { display: block; font-size: .85rem; font-weight: 600; color: #374151; margin-bottom: .4rem; }
        input[type=email], input[type=text], input[type=tel] {
            width: 100%; padding: .75rem 1rem; border: 1px solid #d1d5db;
            border-radius: 10px; font-size: 1rem; outline: none; font-family: inherit;
        }
        input[type=email]:focus, input[type=text]:focus, input[type=tel]:focus {
            border-color: var(--primary-color); box-shadow: 0 0 0 3px rgba(0,168,107,.12);
        }
        .btn { width: 100%; margin-top: 1rem; padding: 1rem; background: var(--primary-color); color: #fff; border: none; border-radius: 12px; font-size: 1rem; font-weight: 700; cursor: pointer; font-family: inherit; transition: background .2s; }
        .btn:hover { background: #008f5a; }
        .btn:disabled { opacity: .7; cursor: not-allowed; }
        .error { background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: .75rem 1rem; font-size: .875rem; color: #b91c1c; margin-top: 1rem; display: none; }
        .error.show { display: block; }
        .stripe-note { display: flex; align-items: center; gap: .4rem; margin-top: 1rem; font-size: .75rem; color: #9ca3af; justify-content: center; }
        .resend-link { margin-top: 1.5rem; text-align: center; font-size: .8rem; color: #9ca3af; }
        .resend-link a { color: var(--primary-color); text-decoration: none; }

        /* Payment method tabs */
        .pay-tabs { display: flex; gap: 0; border: 1px solid #e0e0e0; border-radius: 12px; overflow: hidden; margin-bottom: 1.5rem; }
        .pay-tab { flex: 1; padding: .7rem 1rem; background: #f9fafb; border: none; font-family: inherit; font-size: .875rem; font-weight: 600; color: #6b7280; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: .5rem; transition: background .15s, color .15s; }
        .pay-tab:first-child { border-right: 1px solid #e0e0e0; }
        .pay-tab.active { background: #fff; color: #111; box-shadow: inset 0 -3px 0 var(--primary-color); }
        .pay-tab-icon { width: 18px; height: 18px; flex-shrink: 0; }

        /* M-Pesa status */
        .mpesa-status-box { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: .85rem 1rem; margin-top: 1rem; font-size: .875rem; color: #166534; display: none; }
        .mpesa-status-box.show { display: flex; align-items: center; gap: .6rem; }
        .spinner { width: 16px; height: 16px; border: 2px solid #bbf7d0; border-top-color: #16a34a; border-radius: 50%; animation: spin .7s linear infinite; flex-shrink: 0; }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* Shared site styles */
        .top-bar { background: linear-gradient(135deg, var(--primary-color), #00a86b); color: white; padding: 12px 0; font-size: 14px; }
        .top-bar-content { display: flex; justify-content: flex-end; align-items: center; gap: 32px; max-width: 1296px; margin: 0 auto; padding: 0 24px; }
        .top-bar-item { display: flex; align-items: center; gap: 8px; color: white; text-decoration: none; transition: opacity 0.3s; }
        .top-bar-item:hover { opacity: 0.8; }
        footer { background: #f8f9fa; border-top: 1px solid #e0e0e0; padding: 60px 0 30px; margin-top: 80px; }
        .footer-content { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 40px; margin-bottom: 40px; }
        .footer-section h4 { color: #333; font-size: 18px; margin-bottom: 20px; }
        .footer-section ul { list-style: none; }
        .footer-section a { color: #666; text-decoration: none; display: block; padding: 8px 0; transition: color 0.3s; }
        .footer-section a:hover { color: var(--primary-color); }
        .footer-section p { color: #666; }
        .footer-bottom { text-align: center; padding-top: 30px; border-top: 1px solid #e0e0e0; color: #666; }
        .social-media { display: flex; justify-content: center; align-items: center; gap: 20px; margin-bottom: 24px; }
        .social-icon { width: 25px; height: 25px; display: flex; align-items: center; justify-content: center; transition: transform 0.3s; }
        .social-icon:hover { transform: translateY(-3px); }
        .social-icon img { width: 100%; height: 100%; object-fit: contain; }
        .whatsapp-container { position: fixed; bottom: 30px; right: 30px; z-index: 9999; }
        .whatsapp-float { width: 60px; height: 60px; background-color: #25D366; border: none; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; box-shadow: 0 4px 12px rgba(37,211,102,.4); transition: all 0.3s ease; }
        .whatsapp-float:hover { background-color: #128C7E; transform: scale(1.1); box-shadow: 0 6px 20px rgba(37,211,102,.6); }
        .whatsapp-popup { position: absolute; bottom: 75px; right: 0; background: white; border-radius: 16px; padding: 16px 20px; box-shadow: 0 8px 24px rgba(0,0,0,.15); min-width: 280px; opacity: 0; visibility: hidden; transform: translateY(10px); transition: all 0.3s ease; }
        .whatsapp-popup.show { opacity: 1; visibility: visible; transform: translateY(0); }
        .whatsapp-close { position: absolute; top: 8px; right: 8px; background: none; border: none; cursor: pointer; padding: 4px; border-radius: 50%; transition: background 0.2s; }
        .whatsapp-close:hover { background: #f0f0f0; }
        .whatsapp-popup-link { display: flex; align-items: center; gap: 12px; text-decoration: none; color: #666; transition: color 0.2s; }
        .whatsapp-popup-link:hover { color: #25D366; }
        .whatsapp-popup-icon { width: 40px; height: 40px; background: #E8F5E9; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
        .whatsapp-popup-text { font-size: 16px; font-weight: 500; }
        @media (max-width: 768px) {
            .checkout-section { padding: 40px 0; }
            .card { padding: 1.75rem; }
            header { height: 80px; }
            .logo img { height: 180px; width: auto; max-height: 100%; display: flex; }
            nav { position: fixed; top: 64px; left: 0; width: 100%; height: calc(100vh - 64px); background: #fff; transform: translateX(100%); transition: transform 0.3s ease; padding: 40px 24px; }
            nav.active { transform: translateX(0); }
            nav ul { flex-direction: column; gap: 24px; align-items: flex-start; }
            .hamburger { display: flex; flex-direction: column; gap: 5px; background: none; border: none; cursor: pointer; }
            .hamburger span { width: 24px; height: 2px; background: #333; display: block; }
        }
    </style>
</head>
<body>
<?php include_once $_SERVER['DOCUMENT_ROOT'] . '/header.php'; ?>

<main>
    <section class="checkout-section">
        <div class="container">
            <div class="checkout-wrap">
                <a href="./index.php" class="back-link">&#8592; Back to WikiHub</a>

                <!-- ── Plan choice banner ─────────────────────────────── -->
                <div style="display:flex;gap:12px;margin-bottom:1.5rem;">
                    <div style="flex:1;background:#dbeafe;border:2px solid #2563eb;border-radius:14px;padding:1rem;cursor:pointer;" onclick="window.location='https://app.wpfoss.com/signup'">
                        <p style="font-size:.7rem;font-weight:700;color:#1d4ed8;text-transform:uppercase;letter-spacing:.05em;margin-bottom:.25rem;">☁ Cloud</p>
                        <!-- NOTE: Test price KES 100. Update to KES 5,000 before launch -->
                        <p style="font-size:1.1rem;font-weight:900;color:#111;">KES 100</p>
                        <p style="font-size:.75rem;color:#4b5563;margin-top:.2rem;">Hosted by us · 14-day trial</p>
                        <p style="font-size:.75rem;color:#2563eb;font-weight:600;margin-top:.4rem;">Start free trial →</p>
                    </div>
                    <div style="flex:1;background:#f0fdf4;border:2px solid #00A86B;border-radius:14px;padding:1rem;">
                        <p style="font-size:.7rem;font-weight:700;color:#166534;text-transform:uppercase;letter-spacing:.05em;margin-bottom:.25rem;">🖥 Self-Hosted</p>
                        <!-- NOTE: Test price KES 100. Update to KES 3,500 before launch -->
                        <p style="font-size:1.1rem;font-weight:900;color:#111;">KES 100</p>
                        <p style="font-size:.75rem;color:#4b5563;margin-top:.2rem;">Your server · Full control</p>
                        <p style="font-size:.75rem;color:#00A86B;font-weight:600;margin-top:.4rem;">Pay below ↓</p>
                    </div>
                </div>

                <div class="card">
                    <h1 class="card-title">WikiHub Self-Hosted</h1>
                    <p class="card-sub">One-time purchase. Install on your own server.</p>

                    <div class="price-row">
                        <!-- NOTE: Test price KES 100. Update to KES 3,500 before launch -->
                        <span class="price">KES 100</span>
                        <span class="price-note">one-time &middot; single site</span>
                    </div>

                    <ul class="features">
                        <li>Unlimited users &amp; categories</li>
                        <li>Google Drive WikiHub sync</li>
                        <li>Two-factor authentication</li>
                        <li>Lifetime updates included</li>
                        <li>Self-hosted — your data, your server</li>
                        <li>Free installation &amp; support</li>
                    </ul>

                    <hr class="divider">

                    <?php
                    $error = htmlspecialchars($_GET['error'] ?? '', ENT_QUOTES);
                    $email = htmlspecialchars($_GET['email'] ?? '', ENT_QUOTES);
                    ?>

                    <?php if ($error): ?>
                    <div class="error show"><?= $error ?></div>
                    <?php endif; ?>

                    <!-- ── Payment method tabs ──────────────────────────── -->
                    <div class="pay-tabs" role="tablist">
                        <button class="pay-tab active" id="tab-stripe" onclick="switchTab('stripe')" type="button" role="tab" aria-selected="true">
                            <!-- Card icon -->
                            <svg class="pay-tab-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                            Card / Stripe
                        </button>
                        <button class="pay-tab" id="tab-mpesa" onclick="switchTab('mpesa')" type="button" role="tab" aria-selected="false">
                            <!-- Phone icon -->
                            <svg class="pay-tab-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                            M-Pesa
                        </button>
                    </div>

                    <!-- ── Stripe tab ──────────────────────────────────── -->
                    <div id="pane-stripe">
                        <form method="post" action="https://oauth.wpfoss.com/create-checkout-session.php" id="buy-form">
                            <div>
                                <label for="stripe-email">Your email — license key will be sent here</label>
                                <input type="email" id="stripe-email" name="email"
                                       placeholder="you@example.com"
                                       value="<?= $email ?>"
                                       required autofocus>
                            </div>
                            <button type="submit" class="btn" id="stripe-btn">Buy WikiHub &rarr;</button>
                        </form>
                        <div class="stripe-note">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            Secured by Stripe. We never see your card details.
                        </div>
                    </div>

                    <!-- ── M-Pesa tab ──────────────────────────────────── -->
                    <div id="pane-mpesa" style="display:none">
                        <div>
                            <label for="mpesa-phone">M-Pesa phone number</label>
                            <input type="tel" id="mpesa-phone" placeholder="0712 345 678"
                                   autocomplete="tel" inputmode="numeric">
                        </div>
                        <div style="margin-top:.85rem">
                            <label for="mpesa-email">Your email — license key will be sent here</label>
                            <input type="email" id="mpesa-email" placeholder="you@example.com"
                                   value="<?= $email ?>"
                                   autocomplete="email">
                        </div>
                        <button type="button" class="btn" id="mpesa-btn" onclick="initMpesaPayment()">
                            Pay KES 100 via M-Pesa &rarr;
                        </button>
                        <div class="mpesa-status-box" id="mpesa-status-box">
                            <div class="spinner" id="mpesa-spinner"></div>
                            <span id="mpesa-status-text">Check your phone for the M-Pesa prompt and enter your PIN.</span>
                        </div>
                        <div class="error" id="mpesa-error"></div>
                        <p style="font-size:.75rem;color:#9ca3af;margin-top:.85rem;text-align:center">
                            A push notification will be sent to your phone. Enter your M-Pesa PIN to confirm.
                        </p>
                    </div>

                </div>

                <div class="resend-link">
                    Already purchased? <a href="./resend.php">Resend my license key</a>
                </div>
            </div>
        </div>
    </section>
</main>

<?php include_once $_SERVER['DOCUMENT_ROOT'] . '/footer.php'; ?>

<script>
const MPESA_STK_URL    = 'https://oauth.wpfoss.com/mpesa-stk.php';
const MPESA_STATUS_URL = 'https://oauth.wpfoss.com/mpesa-status.php';
const SUCCESS_URL      = './purchase-success.php?method=mpesa';
const POLL_INTERVAL_MS = 3000;
const POLL_MAX         = 30; // 90 seconds

// ── Tab switching ────────────────────────────────────────────────────────────
function switchTab(tab) {
    document.getElementById('pane-stripe').style.display = tab === 'stripe' ? '' : 'none';
    document.getElementById('pane-mpesa').style.display  = tab === 'mpesa'  ? '' : 'none';
    document.getElementById('tab-stripe').classList.toggle('active', tab === 'stripe');
    document.getElementById('tab-mpesa').classList.toggle('active',  tab === 'mpesa');
    document.getElementById('tab-stripe').setAttribute('aria-selected', tab === 'stripe');
    document.getElementById('tab-mpesa').setAttribute('aria-selected',  tab === 'mpesa');
    hideMpesaError();
}

// ── Stripe form ──────────────────────────────────────────────────────────────
document.getElementById('buy-form').addEventListener('submit', function() {
    var btn = document.getElementById('stripe-btn');
    btn.disabled = true;
    btn.textContent = 'Redirecting to checkout\u2026';
});

// ── M-Pesa payment ───────────────────────────────────────────────────────────
async function initMpesaPayment() {
    const phone = document.getElementById('mpesa-phone').value.trim();
    const email = document.getElementById('mpesa-email').value.trim();
    const btn   = document.getElementById('mpesa-btn');

    hideMpesaError();

    if (!phone) { showMpesaError('Please enter your M-Pesa phone number.'); return; }
    if (!email) { showMpesaError('Please enter your email address.'); return; }
    if (!isValidEmail(email)) { showMpesaError('Please enter a valid email address.'); return; }

    btn.disabled    = true;
    btn.textContent = 'Sending M-Pesa prompt\u2026';

    try {
        const resp = await fetch(MPESA_STK_URL, {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({ phone, email }),
        });
        const data = await resp.json();

        if (!data.ok) {
            showMpesaError(data.error || 'Failed to initiate payment. Please try again.');
            resetMpesaBtn(btn);
            return;
        }

        // Show waiting state
        btn.textContent = 'Waiting for payment\u2026';
        showMpesaStatus('Check your phone for the M-Pesa prompt and enter your PIN.');
        pollMpesaStatus(data.checkout_request_id, 0, btn);

    } catch (e) {
        showMpesaError('Network error. Please check your connection and try again.');
        resetMpesaBtn(btn);
    }
}

function pollMpesaStatus(checkoutRequestId, attempts, btn) {
    if (attempts >= POLL_MAX) {
        hideMpesaStatus();
        showMpesaError('Payment timed out. Please try again or switch to card payment.');
        resetMpesaBtn(btn);
        return;
    }

    setTimeout(async () => {
        try {
            const resp = await fetch(MPESA_STATUS_URL + '?id=' + encodeURIComponent(checkoutRequestId));
            const data = await resp.json();

            if (data.status === 'paid') {
                showMpesaStatus('Payment confirmed! Redirecting\u2026');
                document.getElementById('mpesa-spinner').style.display = 'none';
                setTimeout(() => { window.location.href = SUCCESS_URL; }, 800);
                return;
            }

            if (data.status === 'cancelled') {
                hideMpesaStatus();
                showMpesaError('Payment was cancelled. Press Pay again to retry.');
                resetMpesaBtn(btn);
                return;
            }

            if (data.status === 'failed') {
                hideMpesaStatus();
                showMpesaError('Payment failed. Please try again or use card payment.');
                resetMpesaBtn(btn);
                return;
            }

            // Still pending — keep polling
            pollMpesaStatus(checkoutRequestId, attempts + 1, btn);

        } catch (e) {
            // Network error during polling — keep trying
            pollMpesaStatus(checkoutRequestId, attempts + 1, btn);
        }
    }, POLL_INTERVAL_MS);
}

// ── Helpers ──────────────────────────────────────────────────────────────────
function resetMpesaBtn(btn) {
    btn.disabled    = false;
    btn.textContent = 'Pay KES 100 via M-Pesa \u2192';
}

function showMpesaStatus(msg) {
    const box = document.getElementById('mpesa-status-box');
    document.getElementById('mpesa-status-text').textContent = msg;
    document.getElementById('mpesa-spinner').style.display = '';
    box.classList.add('show');
}

function hideMpesaStatus() {
    document.getElementById('mpesa-status-box').classList.remove('show');
}

function showMpesaError(msg) {
    const el = document.getElementById('mpesa-error');
    el.textContent = msg;
    el.classList.add('show');
}

function hideMpesaError() {
    document.getElementById('mpesa-error').classList.remove('show');
}

function isValidEmail(e) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e);
}
</script>
</body>
</html>
