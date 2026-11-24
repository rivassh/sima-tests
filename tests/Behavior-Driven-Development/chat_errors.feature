Feature: Error Handling and Edge Cases
  As a QA engineer
  I want to verify error handling for chat endpoints
  So that failures are graceful and secure

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: Malformed JSON body returns 422
    When I send a request with malformed JSON body
    Then the response status should be 422

  Scenario: Empty messages array returns validation error
    When I send a POST request to "/api/v1/chat/completions" with messages: []
    Then the response status should be 422

  Scenario: Message content missing returns validation error
    When I send a message object without content field
    Then the response status should be 422

  Scenario: LLM provider failure returns graceful error
    Given the LLM provider is unavailable
    When a user sends a chat request
    Then the response should return a graceful error
    And should not expose stack traces or internal details

  Scenario: Provider fallback attempted on infrastructure failure
    Given the primary provider fails with HTTP 5xx
    And fallback is enabled
    When a chat request is sent
    Then the system should retry against the fallback provider (ollama)
    And return the fallback response

  Scenario: Provider fallback NOT attempted for validation failures
    Given a request has a schema validation failure
    When the request is sent
    Then the system should NOT attempt fallback
    And should return the validation error immediately

  Scenario: Stream error returns SSE error event
    Given a streaming request fails mid-stream
    Then the SSE stream should emit an error event
    And the stream should terminate cleanly
