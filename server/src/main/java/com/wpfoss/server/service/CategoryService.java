package com.wpfoss.server.service;

import com.wpfoss.server.model.Category;
import com.wpfoss.server.model.Role;
import com.wpfoss.server.repository.CategoryRepository;
import lombok.RequiredArgsConstructor;
import org.springframework.stereotype.Service;

import java.util.List;

@Service
@RequiredArgsConstructor
public class CategoryService {
    private final CategoryRepository categoryRepository;

    public List<Category> getAllCategories() {
        return categoryRepository.findAll();
    }

    public List<Category> getCategoriesByMinRole(Role role) {
        // If role is ADMIN, fetch everything. If USER, fetch only USER.
        // But logic is: minRole=USER means EVERYONE sees it. minRole=ADMIN means ONLY
        // ADMIN sees it.
        // So if I am ADMIN, I want (minRole=USER OR minRole=ADMIN).
        // If I am USER, I want (minRole=USER).

        if (role == Role.ROLE_ADMIN) {
            return categoryRepository.findAll();
        } else {
            return categoryRepository.findByMinRole(Role.ROLE_USER);
        }
    }

    public Category createCategory(Category category) {
        if (category.getMinRole() == null) {
            category.setMinRole(Role.ROLE_USER);
        }
        return categoryRepository.save(category);
    }

    public Category getCategoryById(Long id) {
        return categoryRepository.findById(id).orElseThrow(() -> new RuntimeException("Category not found"));
    }

    public Category renameCategory(Long id, String title) {
        Category category = categoryRepository.findById(id)
                .orElseThrow(() -> new RuntimeException("Category not found"));
        category.setTitle(title);
        return categoryRepository.save(category);
    }

    public void deleteCategory(Long id) {
        categoryRepository.deleteById(id);
    }
}
