Feature: Knowledge Collections
  As a QA engineer
  I want to verify the collections endpoint
  So that clients can discover available knowledge corpora

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: List collections returns available corpora
    When I send a GET request to "/api/v1/chat/collections"
    Then the response status should be 200
    And the response should contain a "data" array
    And each collection should have id, label, description, source_type, and doc_type
    And the jobvision-chat collection should be present in the list

  Scenario: Disabled collections are not listed
    Given a collection is marked as disabled in the registry
    When I send a GET request to "/api/v1/chat/collections"
    Then the disabled collection should not appear in the response data
