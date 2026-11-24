Feature: Legacy RAG Query Endpoint
  As a QA engineer
  I want to verify the legacy RAG-based chat query endpoint
  So that collection-grounded queries work correctly

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: RAG query with collection_id returns grounded answer
    When I send a POST request to "/api/v1/chat/query" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"What active jobs do we have?"}],"collection_id":"jobvision-chat","top_k":5}
      """
    Then the response status should be 200
    And the response should contain a "model" field
    And the response should contain a "choices" array

  Scenario: RAG query with missing collection_id returns validation error
    When I send a POST request to "/api/v1/chat/query" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"Hello"}]}
      """
    Then the response status should be 422
    And the error should indicate collection_id is required

  Scenario: RAG query with top_k out of range returns validation error
    When I send a POST request to "/api/v1/chat/query" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"Hello"}],"collection_id":"jobvision-chat","top_k":150}
      """
    Then the response status should be 422
    And the error should indicate top_k must be between 1 and 100

  Scenario: RAG query with empty top_k uses default
    When I send a POST request to "/api/v1/chat/query" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"Hello"}],"collection_id":"jobvision-chat"}
      """
    Then the response status should be 200

  Scenario: RAG query with non-existent collection handled gracefully
    When I send a POST request to "/api/v1/chat/query" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"Hello"}],"collection_id":"non-existent-collection"}
      """
    Then the response status should be 200 or 422
    And the system should handle the missing collection gracefully
