Feature: JobVision Token Management
  As a QA engineer
  I want to verify JobVision token storage
  So that the crawler can authenticate with the JobVision API

  Background:
    Given the chat API base URL is configured

  Scenario: Store valid JobVision token
    Given an admin is authenticated
    When they send a POST request to "/api/v1/chat/jobvision/token" with payload:
      """
      {"token":"eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..."}
      """
    Then the response status should be 200
    And the response should contain success=true
    And the response should contain expires_in_seconds

  Scenario: Store invalid token returns 422
    Given an admin is authenticated
    When they send a POST request to "/api/v1/chat/jobvision/token" with payload:
      """
      {"token":"invalid-token"}
      """
    Then the response status should be 422
    And the response should contain an error message about token validation

  Scenario: Missing token field returns validation error
    Given an admin is authenticated
    When they send a POST request to "/api/v1/chat/jobvision/token" with payload:
      """
      {}
      """
    Then the response status should be 422
    And the error should indicate token is required
