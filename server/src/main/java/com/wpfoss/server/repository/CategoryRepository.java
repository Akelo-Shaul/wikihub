package com.wpfoss.server.repository;

import com.wpfoss.server.model.Category;
import com.wpfoss.server.model.Role;
import org.springframework.data.jpa.repository.JpaRepository;
import org.springframework.stereotype.Repository;

import java.util.List;

@Repository
public interface CategoryRepository extends JpaRepository<Category, Long> {
    List<Category> findByMinRole(Role minRole);
}
