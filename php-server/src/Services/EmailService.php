<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class EmailService
{
    private PHPMailer $mailer;

    public function __construct()
    {
        $host = $_ENV['SMTP_HOST'] ?? '';
        if ($host === '') {
            throw new \RuntimeException('Email is not configured. Set up SMTP in Settings → Email, or re-run the installer.');
        }

        $this->mailer = new PHPMailer(true);
        $this->mailer->isSMTP();
        $this->mailer->SMTPAuth   = true;
        $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $this->mailer->isHTML(true);
        $this->mailer->CharSet    = 'UTF-8';

        $this->mailer->Host     = $host;
        $this->mailer->Username = $_ENV['SMTP_USER'] ?? '';
        $this->mailer->Password = $_ENV['SMTP_PASS'] ?? '';
        $this->mailer->Port     = (int) ($_ENV['SMTP_PORT'] ?? 587);

        $this->mailer->setFrom(
            $_ENV['SMTP_FROM'] ?? $_ENV['SMTP_USER'] ?? '',
            $_ENV['SMTP_FROM_NAME'] ?? 'WikiHub'
        );
    }

    public function sendPasswordReset(string $to, string $resetUrl): void
    {
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'WikiHub';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Reset Your Password</title>
</head>
<body style="margin:0;padding:0;background:#f9fafb;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:40px 0;">
    <tr>
      <td align="center">
        <table width="100%" cellpadding="0" cellspacing="0"
               style="max-width:480px;background:#ffffff;border-radius:8px;
                      padding:48px 40px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
          <tr>
            <td>
              <h1 style="margin:0 0 24px;font-size:24px;font-weight:700;
                         color:#111827;text-align:center;">Reset Your Password</h1>
              <p style="margin:0 0 12px;font-size:15px;color:#374151;line-height:1.6;">
                <a href="mailto:{$to}" style="color:#6d28d9;text-decoration:none;">{$to}</a>
                has requested a password reset for their account.
              </p>
              <p style="margin:0 0 32px;font-size:15px;color:#374151;line-height:1.6;">
                Reset your password by clicking the button below.
              </p>
              <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td align="center">
                    <a href="{$resetUrl}"
                       style="display:inline-block;background:#6d28d9;color:#ffffff;
                              text-decoration:none;font-size:15px;font-weight:600;
                              padding:14px 32px;border-radius:8px;letter-spacing:.3px;">
                      Reset Password
                    </a>
                  </td>
                </tr>
              </table>
              <p style="margin:32px 0 0;font-size:14px;color:#374151;line-height:1.6;">
                <strong>Note</strong>: The link is only valid for <strong>10 minutes</strong>.
                If you did not request a password reset, you can safely ignore this email.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        $plain = "Reset Your Password\n\n"
            . "{$to} has requested a password reset.\n\n"
            . "Click the link below to reset your password:\n{$resetUrl}\n\n"
            . "Note: The link is only valid for 10 minutes.\n"
            . "If you did not request this, ignore this email.";

        $this->mailer->clearAddresses();
        $this->mailer->addAddress($to);
        $this->mailer->Subject  = 'Reset Your Password';
        $this->mailer->Body     = $html;
        $this->mailer->AltBody  = $plain;

        $this->mailer->send();
    }

    public function sendWelcomeEmail(string $to, string $username, string $setupUrl): void
    {
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'WikiHub';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Welcome to {$appName}</title>
</head>
<body style="margin:0;padding:0;background:#f9fafb;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:40px 0;">
    <tr>
      <td align="center">
        <table width="100%" cellpadding="0" cellspacing="0"
               style="max-width:480px;background:#ffffff;border-radius:8px;
                      padding:48px 40px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
          <tr>
            <td>
              <h1 style="margin:0 0 24px;font-size:24px;font-weight:700;
                         color:#111827;text-align:center;">Welcome to {$appName}</h1>
              <p style="margin:0 0 12px;font-size:15px;color:#374151;line-height:1.6;">
                Hi <strong>{$username}</strong>,
              </p>
              <p style="margin:0 0 32px;font-size:15px;color:#374151;line-height:1.6;">
                Your account has been created. Click the button below to set your password and get started.
              </p>
              <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td align="center">
                    <a href="{$setupUrl}"
                       style="display:inline-block;background:#6d28d9;color:#ffffff;
                              text-decoration:none;font-size:15px;font-weight:600;
                              padding:14px 32px;border-radius:8px;letter-spacing:.3px;">
                      Set Your Password
                    </a>
                  </td>
                </tr>
              </table>
              <p style="margin:32px 0 0;font-size:14px;color:#374151;line-height:1.6;">
                <strong>Note</strong>: This link is valid for <strong>48 hours</strong>.
                If you were not expecting this email, you can safely ignore it.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        $plain = "Welcome to {$appName}\n\n"
            . "Hi {$username},\n\n"
            . "Your account has been created. Visit the link below to set your password:\n{$setupUrl}\n\n"
            . "Note: This link is valid for 48 hours.\n"
            . "If you were not expecting this email, you can safely ignore it.";

        $this->mailer->clearAddresses();
        $this->mailer->addAddress($to);
        $this->mailer->Subject = "Welcome to {$appName} — Set Your Password";
        $this->mailer->Body    = $html;
        $this->mailer->AltBody = $plain;

        $this->mailer->send();
    }

    public function sendResendInvite(string $to, string $username, string $setupUrl): void
    {
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'WikiHub';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Your Invite Has Been Resent</title>
</head>
<body style="margin:0;padding:0;background:#f9fafb;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:40px 0;">
    <tr>
      <td align="center">
        <table width="100%" cellpadding="0" cellspacing="0"
               style="max-width:480px;background:#ffffff;border-radius:8px;
                      padding:48px 40px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
          <tr>
            <td>
              <h1 style="margin:0 0 24px;font-size:24px;font-weight:700;
                         color:#111827;text-align:center;">Your Invite Has Been Resent</h1>
              <p style="margin:0 0 12px;font-size:15px;color:#374151;line-height:1.6;">
                Hi <strong>{$username}</strong>,
              </p>
              <p style="margin:0 0 32px;font-size:15px;color:#374151;line-height:1.6;">
                Your invitation to {$appName} has been resent. Click the button below to set your password and get started.
              </p>
              <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td align="center">
                    <a href="{$setupUrl}"
                       style="display:inline-block;background:#6d28d9;color:#ffffff;
                              text-decoration:none;font-size:15px;font-weight:600;
                              padding:14px 32px;border-radius:8px;letter-spacing:.3px;">
                      Set Your Password
                    </a>
                  </td>
                </tr>
              </table>
              <p style="margin:32px 0 0;font-size:14px;color:#374151;line-height:1.6;">
                <strong>Note</strong>: This link is valid for <strong>48 hours</strong>.
                If you were not expecting this email, you can safely ignore it.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        $plain = "Your Invite Has Been Resent\n\n"
            . "Hi {$username},\n\n"
            . "Your invitation to {$appName} has been resent. Visit the link below to set your password:\n{$setupUrl}\n\n"
            . "Note: This link is valid for 48 hours.\n"
            . "If you were not expecting this email, you can safely ignore it.";

        $this->mailer->clearAddresses();
        $this->mailer->addAddress($to);
        $this->mailer->Subject = "Your invite has been resent — {$appName}";
        $this->mailer->Body    = $html;
        $this->mailer->AltBody = $plain;

        $this->mailer->send();
    }

    public function sendPasswordChangedByAdminEmail(string $to, string $username, string $resetUrl): void
    {
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'WikiHub';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Your Password Was Reset by an Admin</title>
</head>
<body style="margin:0;padding:0;background:#f9fafb;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:40px 0;">
    <tr>
      <td align="center">
        <table width="100%" cellpadding="0" cellspacing="0"
               style="max-width:480px;background:#ffffff;border-radius:8px;
                      padding:48px 40px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
          <tr>
            <td>
              <h1 style="margin:0 0 24px;font-size:24px;font-weight:700;
                         color:#111827;text-align:center;">Password Reset Required</h1>
              <p style="margin:0 0 12px;font-size:15px;color:#374151;line-height:1.6;">
                Hi <strong>{$username}</strong>,
              </p>
              <p style="margin:0 0 32px;font-size:15px;color:#374151;line-height:1.6;">
                An administrator has reset your {$appName} password. You must set a new password before you can log in.
                Click the button below to choose a new password.
              </p>
              <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td align="center">
                    <a href="{$resetUrl}"
                       style="display:inline-block;background:#6d28d9;color:#ffffff;
                              text-decoration:none;font-size:15px;font-weight:600;
                              padding:14px 32px;border-radius:8px;letter-spacing:.3px;">
                      Set New Password
                    </a>
                  </td>
                </tr>
              </table>
              <p style="margin:32px 0 0;font-size:14px;color:#374151;line-height:1.6;">
                <strong>Note</strong>: This link is valid for <strong>24 hours</strong>.
                If you did not expect this, please contact your administrator immediately.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        $plain = "Password Reset Required\n\n"
            . "Hi {$username},\n\n"
            . "An administrator has reset your {$appName} password. You must set a new password before you can log in.\n\n"
            . "Visit the link below to set a new password:\n{$resetUrl}\n\n"
            . "Note: This link is valid for 24 hours.\n"
            . "If you did not expect this, please contact your administrator immediately.";

        $this->mailer->clearAddresses();
        $this->mailer->addAddress($to);
        $this->mailer->Subject = "Action required: Set a new {$appName} password";
        $this->mailer->Body    = $html;
        $this->mailer->AltBody = $plain;

        $this->mailer->send();
    }

    public function sendOrgRejectionEmail(string $to, string $orgName, string $reason): void
    {
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'WikiHub';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Organization Application Update</title>
</head>
<body style="margin:0;padding:0;background:#f9fafb;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:40px 0;">
    <tr>
      <td align="center">
        <table width="100%" cellpadding="0" cellspacing="0"
               style="max-width:480px;background:#ffffff;border-radius:8px;
                      padding:48px 40px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
          <tr>
            <td>
              <h1 style="margin:0 0 24px;font-size:24px;font-weight:700;
                         color:#111827;text-align:center;">Organization Application Update</h1>
              <p style="margin:0 0 12px;font-size:15px;color:#374151;line-height:1.6;">
                We have reviewed your application for <strong>{$orgName}</strong> on {$appName}.
              </p>
              <p style="margin:0 0 12px;font-size:15px;color:#374151;line-height:1.6;">
                Unfortunately, we are unable to approve this application at this time.
              </p>
              <p style="margin:0 0 32px;font-size:15px;color:#374151;line-height:1.6;">
                <strong>Reason:</strong> {$reason}
              </p>
              <p style="margin:0 0 0;font-size:14px;color:#374151;line-height:1.6;">
                If you believe this is an error or would like to reapply, please contact our support team.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        $plain = "Organization Application Update\n\n"
            . "We have reviewed your application for {$orgName} on {$appName}.\n\n"
            . "Unfortunately, we are unable to approve this application at this time.\n\n"
            . "Reason: {$reason}\n\n"
            . "If you believe this is an error or would like to reapply, please contact our support team.";

        $this->mailer->clearAddresses();
        $this->mailer->addAddress($to);
        $this->mailer->Subject = "Your {$appName} organization application was not approved";
        $this->mailer->Body    = $html;
        $this->mailer->AltBody = $plain;

        $this->mailer->send();
    }

    public function sendOrgSuspendedEmail(array $emails, string $orgName): void
    {
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'WikiHub';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Organization Suspended</title>
</head>
<body style="margin:0;padding:0;background:#f9fafb;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:40px 0;">
    <tr>
      <td align="center">
        <table width="100%" cellpadding="0" cellspacing="0"
               style="max-width:480px;background:#ffffff;border-radius:8px;
                      padding:48px 40px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
          <tr>
            <td>
              <h1 style="margin:0 0 24px;font-size:24px;font-weight:700;
                         color:#111827;text-align:center;">Organization Suspended</h1>
              <p style="margin:0 0 32px;font-size:15px;color:#374151;line-height:1.6;">
                Your organization <strong>{$orgName}</strong> has been suspended on {$appName}.
                Members will not be able to log in until the suspension is lifted.
                Please contact support for more information.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        $plain = "Organization Suspended\n\n"
            . "Your organization {$orgName} has been suspended on {$appName}.\n"
            . "Members will not be able to log in until the suspension is lifted.\n"
            . "Please contact support for more information.";

        foreach ($emails as $email) {
            $this->mailer->clearAddresses();
            $this->mailer->addAddress($email);
            $this->mailer->Subject = "Your {$appName} organization has been suspended";
            $this->mailer->Body    = $html;
            $this->mailer->AltBody = $plain;
            $this->mailer->send();
        }
    }

    public function sendAdminPasswordReset(string $to, string $username, string $resetUrl): void
    {
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'WikiHub';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Password Reset</title>
</head>
<body style="margin:0;padding:0;background:#f9fafb;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:40px 0;">
    <tr>
      <td align="center">
        <table width="100%" cellpadding="0" cellspacing="0"
               style="max-width:480px;background:#ffffff;border-radius:8px;
                      padding:48px 40px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
          <tr>
            <td>
              <h1 style="margin:0 0 24px;font-size:24px;font-weight:700;
                         color:#111827;text-align:center;">Your Password Has Been Reset</h1>
              <p style="margin:0 0 12px;font-size:15px;color:#374151;line-height:1.6;">
                Hi <strong>{$username}</strong>,
              </p>
              <p style="margin:0 0 32px;font-size:15px;color:#374151;line-height:1.6;">
                An administrator has initiated a password reset for your {$appName} account.
                Click the button below to set a new password.
              </p>
              <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                  <td align="center">
                    <a href="{$resetUrl}"
                       style="display:inline-block;background:#6d28d9;color:#ffffff;
                              text-decoration:none;font-size:15px;font-weight:600;
                              padding:14px 32px;border-radius:8px;letter-spacing:.3px;">
                      Set New Password
                    </a>
                  </td>
                </tr>
              </table>
              <p style="margin:32px 0 0;font-size:14px;color:#374151;line-height:1.6;">
                <strong>Note</strong>: This link is valid for <strong>24 hours</strong>.
                If you did not expect this, please contact your administrator immediately.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        $plain = "Your Password Has Been Reset\n\n"
            . "Hi {$username},\n\n"
            . "An administrator has initiated a password reset for your {$appName} account.\n\n"
            . "Visit the link below to set a new password:\n{$resetUrl}\n\n"
            . "Note: This link is valid for 24 hours.\n"
            . "If you did not expect this, please contact your administrator immediately.";

        $this->mailer->clearAddresses();
        $this->mailer->addAddress($to);
        $this->mailer->Subject = "Your {$appName} Password Has Been Reset";
        $this->mailer->Body    = $html;
        $this->mailer->AltBody = $plain;

        $this->mailer->send();
    }

    public function sendFeedbackNotification(string $fromUsername, string $fromEmail, string $category, string $message): void
    {
        $appName  = $_ENV['SMTP_FROM_NAME'] ?? 'WikiHub';
        $category = ucwords(str_replace('_', ' ', $category));
        $safeMsg  = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>New Feedback</title>
</head>
<body style="margin:0;padding:0;background:#f9fafb;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:40px 0;">
    <tr>
      <td align="center">
        <table width="100%" cellpadding="0" cellspacing="0"
               style="max-width:520px;background:#ffffff;border-radius:8px;
                      padding:48px 40px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
          <tr>
            <td>
              <h1 style="margin:0 0 24px;font-size:22px;font-weight:700;color:#111827;">
                New {$appName} Feedback
              </h1>
              <table width="100%" cellpadding="0" cellspacing="0"
                     style="background:#f3f4f6;border-radius:6px;padding:16px 20px;margin-bottom:24px;">
                <tr>
                  <td style="font-size:13px;color:#6b7280;padding-bottom:6px;">
                    <strong>From:</strong> {$fromUsername} &lt;{$fromEmail}&gt;
                  </td>
                </tr>
                <tr>
                  <td style="font-size:13px;color:#6b7280;">
                    <strong>Category:</strong> {$category}
                  </td>
                </tr>
              </table>
              <p style="margin:0 0 8px;font-size:13px;font-weight:600;color:#374151;text-transform:uppercase;letter-spacing:.5px;">Message</p>
              <div style="font-size:15px;color:#111827;line-height:1.7;border-left:3px solid #6d28d9;padding-left:16px;">
                {$safeMsg}
              </div>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        $plain = "New {$appName} Feedback\n\n"
            . "From: {$fromUsername} <{$fromEmail}>\n"
            . "Category: {$category}\n\n"
            . "Message:\n{$message}";

        $this->mailer->clearAddresses();
        $this->mailer->addAddress('brian@wpfoss.com');
        $this->mailer->Subject = "[{$appName} Feedback] {$category} from {$fromUsername}";
        $this->mailer->Body    = $html;
        $this->mailer->AltBody = $plain;

        $this->mailer->send();
    }
}
