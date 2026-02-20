package com.wpfoss.server.controller;

import com.wpfoss.server.model.PasswordResetToken;
import com.wpfoss.server.model.User;
import com.wpfoss.server.payload.JwtResponse;
import com.wpfoss.server.payload.LoginRequest;
import com.wpfoss.server.payload.MessageResponse;
import com.wpfoss.server.payload.SignupRequest;
import com.wpfoss.server.repository.PasswordResetTokenRepository;
import com.wpfoss.server.repository.UserRepository;
import com.wpfoss.server.security.JwtUtils;
import com.wpfoss.server.security.UserDetailsImpl;
import com.wpfoss.server.service.AuthService;
import com.wpfoss.server.service.EmailService;
import jakarta.validation.Valid;
import lombok.RequiredArgsConstructor;
import org.springframework.beans.factory.annotation.Value;
import org.springframework.http.HttpStatus;
import org.springframework.http.ResponseEntity;
import org.springframework.security.authentication.AuthenticationManager;
import org.springframework.security.authentication.UsernamePasswordAuthenticationToken;
import org.springframework.security.core.Authentication;
import org.springframework.security.core.context.SecurityContextHolder;
import org.springframework.security.crypto.password.PasswordEncoder;
import org.springframework.web.bind.annotation.*;

import java.security.SecureRandom;
import java.time.LocalDateTime;
import java.util.HexFormat;
import java.util.List;
import java.util.Map;
import java.util.stream.Collectors;

@CrossOrigin(origins = "*", maxAge = 3600)
@RestController
@RequestMapping("/api/auth")
@RequiredArgsConstructor
public class AuthController {

    private final AuthService authService;
    private final AuthenticationManager authenticationManager;
    private final UserRepository userRepository;
    private final JwtUtils jwtUtils;
    private final PasswordResetTokenRepository resetTokenRepository;
    private final EmailService emailService;
    private final PasswordEncoder passwordEncoder;

    @Value("${app.url:http://localhost:3000}")
    private String appUrl;

    @PostMapping("/signin")
    public ResponseEntity<?> authenticateUser(@Valid @RequestBody LoginRequest loginRequest) {

        Authentication authentication = authenticationManager.authenticate(
                new UsernamePasswordAuthenticationToken(loginRequest.getUsername(), loginRequest.getPassword()));

        SecurityContextHolder.getContext().setAuthentication(authentication);
        String jwt = jwtUtils.generateJwtToken((UserDetailsImpl) authentication.getPrincipal());

        UserDetailsImpl userDetails = (UserDetailsImpl) authentication.getPrincipal();
        List<String> roles = userDetails.getAuthorities().stream()
                .map(item -> item.getAuthority())
                .collect(Collectors.toList());

        // Fetch user's organization
        var user = userRepository.findByUsername(userDetails.getUsername())
                .orElseThrow(() -> new RuntimeException("User not found"));

        if (!user.isVerified()) {
            return ResponseEntity.status(HttpStatus.FORBIDDEN)
                    .body(new MessageResponse("Your account is pending admin verification. Please contact an administrator."));
        }

        Long orgId = user.getOrganization() != null ? user.getOrganization().getId() : null;
        String orgName = user.getOrganization() != null ? user.getOrganization().getName() : null;

        return ResponseEntity.ok(new JwtResponse(jwt,
                userDetails.getId(),
                userDetails.getUsername(),
                userDetails.getEmail(),
                roles,
                orgId,
                orgName));
    }

    @PostMapping("/signup")
    public ResponseEntity<?> registerUser(@Valid @RequestBody SignupRequest signUpRequest) {
        try {
            authService.registerUser(signUpRequest.getUsername(),
                    signUpRequest.getEmail(),
                    signUpRequest.getPassword(),
                    signUpRequest.getRole());
            return ResponseEntity.ok(new MessageResponse("User registered successfully!"));
        } catch (RuntimeException e) {
            return ResponseEntity.badRequest().body(new MessageResponse(e.getMessage()));
        }
    }

    @PostMapping("/signout")
    public ResponseEntity<?> logoutUser(@RequestHeader("Authorization") String token) {
        if (token != null && token.startsWith("Bearer ")) {
            token = token.substring(7);
        }
        authService.logoutUser(token);
        return ResponseEntity.ok(new MessageResponse("Log out successful!"));
    }

    @PostMapping("/forgot-password")
    public ResponseEntity<?> forgotPassword(@RequestBody Map<String, String> body) {
        String email = body.getOrDefault("email", "").trim();
        if (email.isEmpty()) {
            return ResponseEntity.badRequest().body(new MessageResponse("Email is required"));
        }

        // Cleanup tokens older than 10 minutes
        resetTokenRepository.deleteByCreatedAtBefore(LocalDateTime.now().minusMinutes(10));

        userRepository.findByEmail(email).ifPresent(user -> {
            // Remove any existing token for this email
            resetTokenRepository.deleteByEmail(email);

            // Generate secure 64-char hex token
            byte[] bytes = new byte[32];
            new SecureRandom().nextBytes(bytes);
            String token = HexFormat.of().formatHex(bytes);

            resetTokenRepository.save(new PasswordResetToken(email, token));

            String resetUrl = appUrl.stripTrailing() + "/reset-password?token=" + token;
            try {
                emailService.sendPasswordResetEmail(email, resetUrl);
            } catch (Exception e) {
                // Log silently — never expose email errors to the caller
                System.err.println("Password reset email failed: " + e.getMessage());
            }
        });

        return ResponseEntity.ok(new MessageResponse(
                "If that email is registered, a reset link has been sent."));
    }

    @PostMapping("/reset-password")
    public ResponseEntity<?> resetPassword(@RequestBody Map<String, String> body) {
        String token       = body.getOrDefault("token",       "").trim();
        String newPassword = body.getOrDefault("newPassword", "");

        if (token.isEmpty()) {
            return ResponseEntity.badRequest().body(new MessageResponse("Reset token is required"));
        }
        if (newPassword.length() < 6 || newPassword.length() > 40) {
            return ResponseEntity.badRequest()
                    .body(new MessageResponse("Password must be between 6 and 40 characters"));
        }

        // Cleanup expired tokens
        resetTokenRepository.deleteByCreatedAtBefore(LocalDateTime.now().minusMinutes(10));

        PasswordResetToken resetToken = resetTokenRepository.findByToken(token)
                .filter(t -> t.getCreatedAt().isAfter(LocalDateTime.now().minusMinutes(10)))
                .orElse(null);

        if (resetToken == null) {
            return ResponseEntity.badRequest().body(new MessageResponse("Invalid or expired reset link"));
        }

        User user = userRepository.findByEmail(resetToken.getEmail()).orElse(null);
        if (user == null) {
            return ResponseEntity.status(HttpStatus.NOT_FOUND).body(new MessageResponse("User not found"));
        }

        user.setPassword(passwordEncoder.encode(newPassword));
        userRepository.save(user);

        // Delete token immediately (single-use)
        resetTokenRepository.delete(resetToken);

        return ResponseEntity.ok(new MessageResponse("Password reset successfully."));
    }
}
