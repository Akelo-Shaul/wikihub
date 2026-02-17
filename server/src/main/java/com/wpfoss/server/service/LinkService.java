package com.wpfoss.server.service;

import com.wpfoss.server.model.Category;
import com.wpfoss.server.model.Link;
import com.wpfoss.server.repository.CategoryRepository;
import com.wpfoss.server.repository.LinkRepository;
import lombok.RequiredArgsConstructor;
import org.springframework.stereotype.Service;

import java.util.List;

@Service
@RequiredArgsConstructor
public class LinkService {
    private final LinkRepository linkRepository;
    private final CategoryRepository categoryRepository;

    public Link createLink(Long categoryId, Link link) {
        Category category = categoryRepository.findById(categoryId)
                .orElseThrow(() -> new RuntimeException("Category not found"));
        link.setCategory(category);
        return linkRepository.save(link);
    }

    public Link updateLink(Long id, Link linkDetails) {
        Link link = linkRepository.findById(id)
                .orElseThrow(() -> new RuntimeException("Link not found"));
        link.setTitle(linkDetails.getTitle());
        link.setUrl(linkDetails.getUrl());
        return linkRepository.save(link);
    }

    public void deleteLink(Long id) {
        linkRepository.deleteById(id);
    }
}
