package com.wpfoss.server.controller;

import com.wpfoss.server.model.Category;
import com.wpfoss.server.model.User;
import com.wpfoss.server.payload.DashboardOrderRequest;
import com.wpfoss.server.repository.UserRepository;
import com.wpfoss.server.service.CategoryService;
import com.wpfoss.server.service.UserPreferenceService;
import lombok.RequiredArgsConstructor;
import org.springframework.http.ResponseEntity;
import org.springframework.security.access.prepost.PreAuthorize;
import org.springframework.security.core.Authentication;
import org.springframework.security.core.context.SecurityContextHolder;
import org.springframework.security.core.userdetails.UsernameNotFoundException;
import org.springframework.web.bind.annotation.*;

import java.util.List;

@CrossOrigin(origins = "*", maxAge = 3600)
@RestController
@RequestMapping("/api/categories")
@RequiredArgsConstructor
public class CategoryController {

    private final CategoryService categoryService;
    private final UserPreferenceService userPreferenceService;
    private final UserRepository userRepository;

    private User getCurrentUser() {
        Authentication authentication = SecurityContextHolder.getContext().getAuthentication();
        String username = authentication.getName();
        return userRepository.findByUsername(username)
                .orElseThrow(() -> new UsernameNotFoundException("User Not Found with username: " + username));
    }

    // Get categories available for the dropdown (that are NOT on the dashboard)
    @GetMapping("/available")
    public List<Category> getAvailableCategories() {
        User user = getCurrentUser();
        return userPreferenceService.getAvailableCategoriesForDropdown(user);
    }

    // Get categories visible on the dashboard (ordered)
    @GetMapping("/dashboard")
    public List<Category> getDashboardCategories() {
        User user = getCurrentUser();
        return userPreferenceService.getUserDashboardCategories(user);
    }

    // Admin creates a NEW category and adds it to their dashboard
    @PostMapping
    @PreAuthorize("hasRole('ADMIN')")
    public ResponseEntity<Category> createCategory(@RequestBody Category category) {
        User user = getCurrentUser();
        category.setOrganization(user.getOrganization());
        Category created = categoryService.createCategory(category);
        userPreferenceService.addCategoryToDashboard(user, created.getId());
        return ResponseEntity.ok(created);
    }

    // Admin renames a category
    @PutMapping("/{id}")
    @PreAuthorize("hasRole('ADMIN')")
    public ResponseEntity<Category> renameCategory(@PathVariable("id") Long id, @RequestBody Category category) {
        return ResponseEntity.ok(categoryService.renameCategory(id, category.getTitle()));
    }

    // Reorder dashboard categories (Full List via drag-and-drop)
    @PutMapping("/dashboard")
    public ResponseEntity<?> updateDashboardOrder(@RequestBody DashboardOrderRequest request) {
        User user = getCurrentUser();
        userPreferenceService.updateDashboardOrder(user, request.getCategoryIds());
        return ResponseEntity.ok().build();
    }

    // Add a category to the dashboard (from dropdown)
    @PostMapping("/{id}/add")
    public ResponseEntity<?> addCategoryToDashboard(@PathVariable("id") Long id) {
        User user = getCurrentUser();
        userPreferenceService.addCategoryToDashboard(user, id);
        return ResponseEntity.ok().build();
    }

    // Remove a category from the dashboard (to dropdown)
    @DeleteMapping("/{id}/remove")
    public ResponseEntity<?> removeCategoryFromDashboard(@PathVariable("id") Long id) {
        User user = getCurrentUser();
        userPreferenceService.removeCategoryFromDashboard(user, id);
        return ResponseEntity.ok().build();
    }

    // Admin DELETE category PERMANENTLY from DB
    @DeleteMapping("/{id}")
    @PreAuthorize("hasRole('ADMIN')")
    public ResponseEntity<?> deleteCategoryPermanently(@PathVariable("id") Long id) {
        categoryService.deleteCategory(id);
        return ResponseEntity.ok().build();
    }
}
