package com.wpfoss.server.model;

import jakarta.persistence.*;
import lombok.Data;
import lombok.NoArgsConstructor;
import lombok.AllArgsConstructor;
import java.util.Set;

@Entity
@Data
@NoArgsConstructor
@AllArgsConstructor
@Table(name = "users")
public class User {

    @Id
    @GeneratedValue(strategy = GenerationType.IDENTITY)
    private Long id;

    @Column(nullable = false, unique = true)
    private String username;

    @Column(nullable = false, unique = true)
    private String email;

    @Column(nullable = false)
    private String password;

    @ElementCollection(fetch = FetchType.EAGER)
    @Enumerated(EnumType.STRING)
    private Set<Role> roles;

    @ManyToOne
    @JoinColumn(name = "organization_id")
    private Organization organization;

    // JSON String (e.g., "[1, 5, 2]")
    @Column(columnDefinition = "TEXT")
    private String dashboardCategoryIds;

    // JSON String (Map of CatID -> List)
    @Column(columnDefinition = "TEXT")
    private String dashboardLinkIds;

    @Column(nullable = false)
    private boolean verified = false;
}
