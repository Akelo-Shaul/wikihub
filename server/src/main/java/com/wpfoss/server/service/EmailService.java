package com.wpfoss.server.service;

import jakarta.mail.MessagingException;
import jakarta.mail.internet.MimeMessage;
import org.springframework.beans.factory.annotation.Value;
import org.springframework.mail.javamail.JavaMailSender;
import org.springframework.mail.javamail.MimeMessageHelper;
import org.springframework.stereotype.Service;

@Service
public class EmailService {

    private final JavaMailSender mailSender;

    @Value("${app.smtp.from}")
    private String fromAddress;

    @Value("${app.smtp.from-name:Document Manager}")
    private String fromName;

    public EmailService(JavaMailSender mailSender) {
        this.mailSender = mailSender;
    }

    public void sendPasswordResetEmail(String to, String resetUrl) throws MessagingException {
        MimeMessage message = mailSender.createMimeMessage();
        MimeMessageHelper helper = new MimeMessageHelper(message, true, "UTF-8");

        helper.setFrom(fromAddress, fromName);
        helper.setTo(to);
        helper.setSubject("Reset Your Password");

        String html = """
            <!DOCTYPE html>
            <html lang="en">
            <head>
              <meta charset="UTF-8" />
              <meta name="viewport" content="width=device-width, initial-scale=1.0" />
              <title>Reset Your Password</title>
            </head>
            <body style="margin:0;padding:0;background:#f9fafb;font-family:Arial,Helvetica,sans-serif;">
              <table width="100%%" cellpadding="0" cellspacing="0" style="background:#f9fafb;padding:40px 0;">
                <tr>
                  <td align="center">
                    <table width="100%%" cellpadding="0" cellspacing="0"
                           style="max-width:480px;background:#ffffff;border-radius:8px;
                                  padding:48px 40px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
                      <tr>
                        <td>
                          <h1 style="margin:0 0 24px;font-size:24px;font-weight:700;
                                     color:#111827;text-align:center;">Reset Your Password</h1>
                          <p style="margin:0 0 12px;font-size:15px;color:#374151;line-height:1.6;">
                            <a href="mailto:%s" style="color:#6d28d9;text-decoration:none;">%s</a>
                            has requested a password reset for their account.
                          </p>
                          <p style="margin:0 0 32px;font-size:15px;color:#374151;line-height:1.6;">
                            Reset your password by clicking the button below.
                          </p>
                          <table width="100%%" cellpadding="0" cellspacing="0">
                            <tr>
                              <td align="center">
                                <a href="%s"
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
            """.formatted(to, to, resetUrl);

        String plain = "Reset Your Password\\n\\n"
                + to + " has requested a password reset.\\n\\n"
                + "Click the link below to reset your password:\\n" + resetUrl + "\\n\\n"
                + "Note: The link is only valid for 10 minutes.\\n"
                + "If you did not request this, ignore this email.";

        helper.setText(plain, html);
        mailSender.send(message);
    }
}
