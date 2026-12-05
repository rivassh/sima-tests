Feature: HR Kanban search and scroll pagination
  As an HR operator
  I want to search candidates from the kanban board via Elasticsearch
  So that I can filter the board columns by name, skill or location

  Background:
    Given the candidates table contains 3 candidates

  Scenario: Searching by name filters kanban columns and shows total count
    Given an authenticated HR user
    And Elasticsearch search is unavailable
    When I request the kanban search with query "Ali"
    Then the kanban search response should have status 200
    And the kanban search response source should be "database"
    And the kanban search response should be marked degraded
    And the kanban search response total should be 1
    And the kanban search response should return 1 results

  Scenario: Empty query restores the full board with all candidates
    Given an authenticated HR user
    And Elasticsearch search is unavailable
    When I request the kanban search with no query
    Then the kanban search response should have status 200
    And the kanban search response total should be 3
    And the kanban search response should return 3 results

  Scenario: Search with no matches returns an empty state with total zero
    Given an authenticated HR user
    And Elasticsearch search is unavailable
    When I request the kanban search with query "zzz-no-match"
    Then the kanban search response should have status 200
    And the kanban search response total should be 0
    And the kanban search response should return 0 results

  Scenario: Unauthenticated API call returns 401
    When I request the kanban search without authentication
    Then the kanban search response should have status 401