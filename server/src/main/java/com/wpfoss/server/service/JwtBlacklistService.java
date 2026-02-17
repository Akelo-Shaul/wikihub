package com.wpfoss.server.service;

import com.wpfoss.server.model.JwtBlacklist;
import com.wpfoss.server.repository.JwtBlacklistRepository;
import lombok.RequiredArgsConstructor;
import org.springframework.scheduling.annotation.Scheduled;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

import java.util.Date;

@Service
@RequiredArgsConstructor
public class JwtBlacklistService {

    private final JwtBlacklistRepository jwtBlacklistRepository;

    public void addToBlacklist(String token, Date expiryDate) {
        JwtBlacklist blacklist = new JwtBlacklist();
        blacklist.setToken(token);
        blacklist.setExpiryDate(expiryDate);
        jwtBlacklistRepository.save(blacklist);
    }

    public boolean isBlacklisted(String token) {
        return jwtBlacklistRepository.findByToken(token).isPresent();
    }

    @Scheduled(cron = "0 0 * * * *") // Run every hour
    @Transactional
    public void purgeExpiredTokens() {
        Date now = new Date();
        jwtBlacklistRepository.deleteByExpiryDateBefore(now);
    }
}
