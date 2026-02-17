package com.wpfoss.server.payload;

import lombok.Data;
import java.util.List;

@Data
public class JwtResponse {
    private String token;
    private String type = "Bearer";
    private Long id;
    private String username;
    private String email;
    private List<String> roles;
    private Long organizationId;
    private String organizationName;

    public JwtResponse(String accessToken, Long id, String username, String email, List<String> roles,
            Long organizationId, String organizationName) {
        this.token = accessToken;
        this.id = id;
        this.username = username;
        this.email = email;
        this.roles = roles;
        this.organizationId = organizationId;
        this.organizationName = organizationName;
    }
}
