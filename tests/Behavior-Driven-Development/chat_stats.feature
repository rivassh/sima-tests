Feature: Chat Statistics
  As a QA engineer
  I want to verify the chat stats endpoint
  So that deterministic table snapshots are accurate

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: Stats endpoint returns deterministic counts
    When I send a GET request to "/api/v1/chat/stats"
    Then the response status should be 200
    And the response should contain data.candidates with total, applied, shortlisted, hired
    And the response should contain data.job_posts with total and active
    And the response should contain data.hr with employees_total, employees_active, departments
    And the response should contain data.last_sync_at

  Scenario: Stats counts match database
    Given there are N candidates in the database
    When I send a GET request to "/api/v1/chat/stats"
    Then data.candidates.total should equal N
