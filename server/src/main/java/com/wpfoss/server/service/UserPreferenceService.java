package com.wpfoss.server.service;

import com.fasterxml.jackson.core.JsonProcessingException;
import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.wpfoss.server.model.Category;
import com.wpfoss.server.model.Role;
import com.wpfoss.server.model.User;
import com.wpfoss.server.repository.CategoryRepository;
import com.wpfoss.server.repository.UserRepository;
import lombok.RequiredArgsConstructor;
import org.springframework.stereotype.Service;
import org.springframework.util.StringUtils;

import java.util.ArrayList;
import java.util.Collections;
import java.util.List;
import java.util.stream.Collectors;

@Service
@RequiredArgsConstructor
public class UserPreferenceService {
    private final UserRepository userRepository;
    private final CategoryService categoryService;
    private final ObjectMapper objectMapper = new ObjectMapper();

    // Determine highest role for user
    private Role getUserHighestRole(User user) {
        if (user.getRoles().contains(Role.ROLE_ADMIN)) {
            return Role.ROLE_ADMIN;
        }
        return Role.ROLE_USER;
    }

    public List<Category> getUserDashboardCategories(User user) {
        Role role = getUserHighestRole(user);
        List<Category> allAvailable = categoryService.getCategoriesByMinRole(role);

        String dashboardIdsJson = user.getDashboardCategoryIds();

        // If empty or null, return ALL available (Default View)
        if (!StringUtils.hasText(dashboardIdsJson) || "[]".equals(dashboardIdsJson)) {
            // Even in default view, we might need to sort links if link preferences exist
            allAvailable.forEach(cat -> sortLinksForCategory(user, cat));
            return allAvailable;
        }

        try {
            List<Long> ids = objectMapper.readValue(dashboardIdsJson, new TypeReference<List<Long>>() {
            });

            // Filter available categories to only include those in the list, and order them
            List<Category> ordered = new ArrayList<>();
            for (Long id : ids) {
                allAvailable.stream()
                        .filter(c -> c.getId().equals(id))
                        .findFirst()
                        .ifPresent(cat -> {
                            // Sort links for this category
                            sortLinksForCategory(user, cat);
                            ordered.add(cat);
                        });
            }
            return ordered;
        } catch (JsonProcessingException e) {
            throw new RuntimeException("Error parsing dashboard preferences", e);
        }
    }

    private void sortLinksForCategory(User user, Category category) {
        String linkIdsJson = user.getDashboardLinkIds();
        if (!StringUtils.hasText(linkIdsJson) || "{}".equals(linkIdsJson)) {
            return; // Default order
        }

        try {
            java.util.Map<Long, List<Long>> linkMap = objectMapper.readValue(linkIdsJson,
                    new TypeReference<java.util.Map<Long, List<Long>>>() {
                    });
            List<Long> order = linkMap.get(category.getId());

            if (order != null && !order.isEmpty()) {
                List<com.wpfoss.server.model.Link> sortedLinks = new ArrayList<>();
                List<com.wpfoss.server.model.Link> originalLinks = category.getLinks();

                if (originalLinks == null)
                    return;

                for (Long linkId : order) {
                    originalLinks.stream()
                            .filter(l -> l.getId().equals(linkId))
                            .findFirst()
                            .ifPresent(sortedLinks::add);
                }

                // Add any new links that aren't in the preference yet
                for (com.wpfoss.server.model.Link l : originalLinks) {
                    if (!order.contains(l.getId())) {
                        sortedLinks.add(l);
                    }
                }

                category.setLinks(sortedLinks);
            }
        } catch (JsonProcessingException e) {
            // Log error but don't fail, just return default order
            System.err.println("Error parsing link preferences: " + e.getMessage());
        }
    }

    public List<Category> getAvailableCategoriesForDropdown(User user) {
        Role role = getUserHighestRole(user);
        List<Category> allAvailable = categoryService.getCategoriesByMinRole(role);

        String dashboardIdsJson = user.getDashboardCategoryIds();

        // If empty (Default View), then ALL are on dashboard, so NONE are in dropdown
        // (except Admin "Add New")
        if (!StringUtils.hasText(dashboardIdsJson) || "[]".equals(dashboardIdsJson)) {
            return Collections.emptyList();
        }

        try {
            List<Long> onDashboardIds = objectMapper.readValue(dashboardIdsJson, new TypeReference<List<Long>>() {
            });

            return allAvailable.stream()
                    .filter(c -> !onDashboardIds.contains(c.getId()))
                    .collect(Collectors.toList());
        } catch (JsonProcessingException e) {
            throw new RuntimeException("Error parsing preferences", e);
        }
    }

    public void addCategoryToDashboard(User user, Long categoryId) {
        try {
            List<Long> currentIds = getDashboardIds(user);

            if (!currentIds.contains(categoryId)) {
                currentIds.add(categoryId);
                user.setDashboardCategoryIds(objectMapper.writeValueAsString(currentIds));
                userRepository.save(user);
            }
        } catch (JsonProcessingException e) {
            throw new RuntimeException("Error updating preferences", e);
        }
    }

    public void removeCategoryFromDashboard(User user, Long categoryId) {
        try {
            List<Long> currentIds;
            String json = user.getDashboardCategoryIds();

            if (!StringUtils.hasText(json) || "[]".equals(json)) {
                // Default state: ALL are visible.
                // User wants to remove ONE.
                // So we must initialize the list with ALL available IDs, then remove the
                // target.
                Role role = getUserHighestRole(user);
                List<Category> allAvailable = categoryService.getCategoriesByMinRole(role);
                currentIds = allAvailable.stream().map(Category::getId).collect(Collectors.toList());
            } else {
                currentIds = objectMapper.readValue(json, new TypeReference<List<Long>>() {
                });
            }

            currentIds.remove(categoryId);
            user.setDashboardCategoryIds(objectMapper.writeValueAsString(currentIds));
            userRepository.save(user);

        } catch (JsonProcessingException e) {
            throw new RuntimeException("Error updating preferences", e);
        }
    }

    public void updateDashboardOrder(User user, List<Long> newOrder) {
        try {
            user.setDashboardCategoryIds(objectMapper.writeValueAsString(newOrder));
            userRepository.save(user);
        } catch (JsonProcessingException e) {
            throw new RuntimeException("Error updating preferences", e);
        }
    }

    public void updateLinkOrder(User user, Long categoryId, List<Long> newOrder) {
        try {
            String json = user.getDashboardLinkIds();
            java.util.Map<Long, List<Long>> linkMap;

            if (!StringUtils.hasText(json)) {
                linkMap = new java.util.HashMap<>();
            } else {
                linkMap = objectMapper.readValue(json, new TypeReference<java.util.Map<Long, List<Long>>>() {
                });
            }

            linkMap.put(categoryId, newOrder);
            user.setDashboardLinkIds(objectMapper.writeValueAsString(linkMap));
            userRepository.save(user);

        } catch (JsonProcessingException e) {
            throw new RuntimeException("Error updating link preferences", e);
        }
    }

    private List<Long> getDashboardIds(User user) throws JsonProcessingException {
        String json = user.getDashboardCategoryIds();
        if (!StringUtils.hasText(json) || "[]".equals(json)) {
            return new ArrayList<>();
        }
        return objectMapper.readValue(json, new TypeReference<List<Long>>() {
        });
    }
}
