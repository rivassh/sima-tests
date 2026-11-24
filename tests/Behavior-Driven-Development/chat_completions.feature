Feature: Chat Completions - Basic Functionality
  As a QA engineer
  I want to verify the OpenAI-compatible chat completions endpoint
  So that users can send messages and receive assistant responses

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: Simple chat message returns assistant response
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"سلام، چه خبر؟"}]}
      """
    Then the response status should be 200
    And the response should contain a non-empty assistant message content
    And the response should not contain internal chain-of-thought text

  Scenario: Chat with temperature parameter
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse","temperature":0.7,"messages":[{"role":"user","content":"Hello"}]}
      """
    Then the response status should be 200

  Scenario: Chat with max_tokens parameter
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse","max_tokens":500,"messages":[{"role":"user","content":"Hello"}]}
      """
    Then the response status should be 200

  Scenario: Chat message content truncated at 4000 characters
    Given a message with content longer than 4000 characters
    When I send a POST request to "/api/v1/chat/completions" with that message
    Then the response status should be 200
    And the system should have sanitized the message to 4000 characters

  Scenario: Messages array limited to 50 items
    When I send a POST request to "/api/v1/chat/completions" with 51 messages
    Then the response status should be 422
    And the error should reference the messages max limit

  Scenario: Invalid role in messages returns validation error
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse","messages":[{"role":"invalid","content":"Hello"}]}
      """
    Then the response status should be 422
    And the error should indicate role must be system/user/assistant

  Scenario: Missing model returns validation error
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"messages":[{"role":"user","content":"Hello"}]}
      """
    Then the response status should be 422
    And the error should indicate model is required

  Scenario: Missing messages returns validation error
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse"}
      """
    Then the response status should be 422
    And the error should indicate messages is required

  Scenario: Temperature out of range returns validation error
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse","temperature":2.5,"messages":[{"role":"user","content":"Hello"}]}
      """
    Then the response status should be 422
    And the error should indicate temperature must be between 0 and 2

  Scenario: max_tokens out of range returns validation error
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse","max_tokens":9000,"messages":[{"role":"user","content":"Hello"}]}
      """
    Then the response status should be 422
    And the error should indicate max_tokens must be between 1 and 8192

  Scenario: Invalid conversation_id format returns validation error
    When I send a POST request to "/api/v1/chat/completions" with payload:
      """
      {"model":"youse","conversation_id":"abc","messages":[{"role":"user","content":"Hello"}]}
      """
    Then the response status should be 422
    And the error should indicate conversation_id must be an integer
