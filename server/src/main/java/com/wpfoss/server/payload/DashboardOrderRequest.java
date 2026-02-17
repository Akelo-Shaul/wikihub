package com.wpfoss.server.payload;

import lombok.Data;
import java.util.List;

@Data
public class DashboardOrderRequest {
    private List<Long> categoryIds;
}
