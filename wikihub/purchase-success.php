<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Purchase Successful — WikiHub</title>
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
        .section { padding: 80px 0; display: flex; align-items: center; justify-content: center; min-height: 60vh; }
        .card { background: #fff; border: 1px solid #e0e0e0; border-radius: 24px; padding: 3rem 2.5rem; max-width: 520px; width: 100%; text-align: center; }
        .icon { font-size: 3rem; margin-bottom: 1.25rem; }
        h1 { font-family: 'Red Hat Display', sans-serif; font-size: 1.75rem; font-weight: 700; color: #111; margin-bottom: .75rem; }
        .sub { color: #6b7280; font-size: .95rem; line-height: 1.7; margin-bottom: 2rem; }
        .steps { list-style: none; text-align: left; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 1.5rem; margin-bottom: 2rem; display: flex; flex-direction: column; gap: .85rem; }
        .steps li { display: flex; align-items: flex-start; gap: .75rem; font-size: .9rem; color: #374151; }
        .step-num { background: var(--primary-color); color: #fff; border-radius: 50%; width: 22px; height: 22px; display: flex; align-items: center; justify-content: center; font-size: .72rem; font-weight: 700; flex-shrink: 0; margin-top: 1px; }
        .btn { display: inline-block; padding: .9rem 2.5rem; background: var(--primary-color); color: #fff; border-radius: 12px; text-decoration: none; font-weight: 700; font-size: 1rem; transition: background .2s; }
        .btn:hover { background: #008f5a; }
        .footer-links { margin-top: 1.5rem; font-size: .8rem; color: #9ca3af; }
        .footer-links a { color: var(--primary-color); text-decoration: none; }
        @media (max-width: 768px) { header { height: 80px; } .section { padding: 40px 0; } }
        /* ── Shared site styles (header nav / top-bar / footer / whatsapp) ── */
        .header-content { display: flex; justify-content: space-between; align-items: center; }
        .logo img { height: 180px; width: auto; max-height: 100%; display: flex; }
        nav ul { display: flex; list-style: none; gap: 40px; }
        nav a { color: #333; text-decoration: none; font-weight: 500; transition: color 0.3s; }
        nav a:hover, nav a.active { color: var(--primary-color); }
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
    <section class="section">
        <div class="container">
            <div class="card">
                <div class="icon">&#10003;</div>
                <h1>Payment received — thank you!</h1>
                <p class="sub">
                    Your WikiHub license is being prepared and will be emailed to you within a few minutes.
                    Please check your inbox (and spam folder).
                </p>

                <ol class="steps">
                    <li>
                        <span class="step-num">1</span>
                        <span>Check your email for a message from <strong>noreply@wpfoss.com</strong> with your License Key and License Token.</span>
                    </li>
                    <li>
                        <span class="step-num">2</span>
                        <span>Download WikiHub from the link in the email.</span>
                    </li>
                    <li>
                        <span class="step-num">3</span>
                        <span>Upload the files to your server and open <strong>install.php</strong>.</span>
                    </li>
                    <li>
                        <span class="step-num">4</span>
                        <span>Enter your License Key and Token when prompted to activate.</span>
                    </li>
                </ol>

                <a href="./index.php" class="btn">Back to WikiHub</a>

                <div class="footer-links">
                    Didn't receive the email? <a href="./resend.php">Resend license key</a>
                    &nbsp;&middot;&nbsp;
                    <a href="mailto:hello@wpfoss.com">Contact support</a>
                </div>
            </div>
        </div>
    </section>
</main>

<?php include_once $_SERVER['DOCUMENT_ROOT'] . '/footer.php'; ?>
</body>
</html>
