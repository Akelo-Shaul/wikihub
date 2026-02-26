<?php

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class EmailService
{
    private PHPMailer $mailer;

    public function __construct()
    {
        $this->mailer = new PHPMailer(true);

        $this->mailer->isSMTP();
        $this->mailer->Host       = $_ENV['SMTP_HOST']      ?? '';
        $this->mailer->SMTPAuth   = true;
        $this->mailer->Username   = $_ENV['SMTP_USER']      ?? '';
        $this->mailer->Password   = $_ENV['SMTP_PASS']      ?? '';
        $this->mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $this->mailer->Port       = (int) ($_ENV['SMTP_PORT'] ?? 587);

        $this->mailer->setFrom(
            $_ENV['SMTP_FROM']      ?? $_ENV['SMTP_USER'] ?? '',
            $_ENV['SMTP_FROM_NAME'] ?? 'Document Manager'
        );

        $this->mailer->isHTML(true);
        $this->mailer->CharSet = 'UTF-8';
    }

    public function sendPasswordReset(string $to, string $resetUrl): void
    {
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'Document Manager';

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
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'Document Manager';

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

    public function sendAdminPasswordReset(string $to, string $username, string $resetUrl): void
    {
        $appName = $_ENV['SMTP_FROM_NAME'] ?? 'Document Manager';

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
}
