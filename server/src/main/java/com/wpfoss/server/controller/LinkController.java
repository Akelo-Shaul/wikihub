package com.wpfoss.server.controller;

import com.wpfoss.server.model.Link;
import com.wpfoss.server.model.User;
import com.wpfoss.server.payload.DashboardOrderRequest;
import com.wpfoss.server.repository.UserRepository;
import com.wpfoss.server.service.LinkService;
import com.wpfoss.server.service.UserPreferenceService;
import lombok.RequiredArgsConstructor;
import org.springframework.http.ResponseEntity;
import org.springframework.security.access.prepost.PreAuthorize;
import org.springframework.security.core.Authentication;
import org.springframework.security.core.context.SecurityContextHolder;
import org.springframework.security.core.userdetails.UsernameNotFoundException;
import org.springframework.web.bind.annotation.*;

@CrossOrigin(origins = "*", maxAge = 3600)
@RestController
@RequestMapping("/api/links")
@RequiredArgsConstructor
public class LinkController {

    private final LinkService linkService;
    private final UserPreferenceService userPreferenceService;
    private final UserRepository userRepository;

    private User getCurrentUser() {
        Authentication authentication = SecurityContextHolder.getContext().getAuthentication();
        String username = authentication.getName();
        return userRepository.findByUsername(username)
                .orElseThrow(() -> new UsernameNotFoundException("User Not Found with username: " + username));
    }

    @PostMapping("/category/{categoryId}")
    @PreAuthorize("hasRole('ADMIN')")
    public ResponseEntity<Link> createLink(@PathVariable("categoryId") Long categoryId, @RequestBody Link link) {
        return ResponseEntity.ok(linkService.createLink(categoryId, link));
    }

    @PutMapping("/{id}")
    @PreAuthorize("hasRole('ADMIN')")
    public ResponseEntity<Link> updateLink(@PathVariable("id") Long id, @RequestBody Link link) {
        return ResponseEntity.ok(linkService.updateLink(id, link));
    }

    @DeleteMapping("/{id}")
    @PreAuthorize("hasRole('ADMIN')")
    public ResponseEntity<?> deleteLink(@PathVariable("id") Long id) {
        linkService.deleteLink(id);
        return ResponseEntity.ok().build();
    }

    @PutMapping("/category/{categoryId}/order")
    public ResponseEntity<?> updateLinkOrder(@PathVariable("categoryId") Long categoryId,
            @RequestBody DashboardOrderRequest request) {
        User user = getCurrentUser();
        userPreferenceService.updateLinkOrder(user, categoryId, request.getCategoryIds()); // reusing payload class for
                                                                                           // list of longs
        return ResponseEntity.ok().build();
    }
}
