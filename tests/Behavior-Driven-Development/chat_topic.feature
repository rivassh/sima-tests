Feature: Chat Topic Selection
  As a QA engineer
  I want to verify chat topic persistence
  So that users can select and persist chat topics

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: Set chat topic persists to session
    When I send a POST request to "/api/v1/chat/topic" with payload:
      """
      {"topic_slug":"recruitment"}
      """
    Then the response status should be 200
    And the response should contain ok=true
    And the topic should be stored in the user's session

  Scenario: Set chat topic with missing topic_slug returns validation error
    When I send a POST request to "/api/v1/chat/topic" with payload:
      """
      {}
      """
    Then the response status should be 422
    And the error should indicate topic_slug is required
