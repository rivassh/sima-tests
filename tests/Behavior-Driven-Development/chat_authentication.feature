Feature: Chat API Authentication
  As a QA engineer
  I want to verify that all chat endpoints require authentication
  So that unauthorized users cannot access the chat bot

  Background:
    Given the chat API base URL is configured

  Scenario: Unauthenticated user cannot access chat completions
    Given no authentication token is provided
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"سلام"}]}
      """
    Then the response status should be 401
    And the response body should indicate authentication is required

  Scenario: Unauthenticated user cannot access chat query
    Given no authentication token is provided
    When I send a POST request to "/api/v1/chat/query" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"سلام"}],"collection_id":"jobvision-chat","top_k":5}
      """
    Then the response status should be 401

  Scenario: Unauthenticated user cannot list collections
    Given no authentication token is provided
    When I send a GET request to "/api/v1/chat/collections"
    Then the response status should be 401

  Scenario: Unauthenticated user cannot access conversation history
    Given no authentication token is provided
    When I send a GET request to "/api/v1/chat/conversations"
    Then the response status should be 401

  Scenario: Authenticated user can access chat completions
    Given a user is authenticated with a valid Sanctum bearer token
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"سلام، چه خبر؟"}]}
      """
    Then the response status should be 200
    And the response should contain a "model" field
    And the response should contain a "choices" array

  Scenario: Authenticated user can access legacy chat query
    Given a user is authenticated with a valid Sanctum bearer token
    When I send a POST request to "/api/v1/chat/query" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"سلام"}],"collection_id":"jobvision-chat","top_k":5}
      """
    Then the response status should be 200
    And the response should contain a "model" field
    And the response should contain a "choices" array

  Scenario: User cannot access another user's conversation
    Given user A owns conversation with slug_id "abc-123-def"
    And user B is authenticated with a different user id
    When user B sends a GET request to "/api/v1/chat/conversations/abc-123-def"
    Then the response status should be 404
    And the response body should say "Conversation not found"

  Scenario: Admin can store JobVision token
    Given an admin is authenticated
    When they send POST "/api/v1/chat/jobvision/token" with payload:
      """
      {"token":"eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..."}
      """
    Then the response status should be 200
    And the response should contain success=true
    And the response should contain expires_in_seconds

  Scenario: Non-admin user cannot store JobVision token
    Given a regular user is authenticated without admin.jobvision.token permission
    When they send POST "/api/v1/chat/jobvision/token" with payload:
      """
      {"token":"eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..."}
      """
    Then the response status should be 403
