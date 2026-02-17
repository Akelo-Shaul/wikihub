package com.wpfoss.server.service;

import com.wpfoss.server.model.Organization;
import com.wpfoss.server.repository.OrganizationRepository;
import lombok.RequiredArgsConstructor;
import org.springframework.stereotype.Service;

import java.util.List;
import java.util.Optional;

@Service
@RequiredArgsConstructor
public class OrganizationService {
    private final OrganizationRepository organizationRepository;

    public List<Organization> getAllOrganizations() {
        return organizationRepository.findAll();
    }

    public Organization getOrganizationById(Long id) {
        return organizationRepository.findById(id)
                .orElseThrow(() -> new RuntimeException("Organization not found with id: " + id));
    }

    public Organization createOrganization(Organization organization) {
        return organizationRepository.save(organization);
    }

    public Organization updateOrganization(Long id, Organization organizationDetails) {
        Organization organization = getOrganizationById(id);
        organization.setName(organizationDetails.getName());
        organization.setLogoUrl(organizationDetails.getLogoUrl());
        organization.setDescription(organizationDetails.getDescription());
        organization.setDetails(organizationDetails.getDetails());
        return organizationRepository.save(organization);
    }

    public void deleteOrganization(Long id) {
        organizationRepository.deleteById(id);
    }

    public Organization updateOrganizationName(Long id, String name) {
        Organization organization = getOrganizationById(id);
        organization.setName(name);
        return organizationRepository.save(organization);
    }
}
