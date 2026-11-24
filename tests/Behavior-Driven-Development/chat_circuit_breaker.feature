Feature: Circuit Breaker and Cost Budget
  As a QA engineer
  I want to verify circuit breaker and cost budget guards
  So that failing providers and exceeded budgets are handled gracefully

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: Circuit breaker open returns service unavailable
    Given the circuit breaker for model "youse" is open
    When a user sends a chat request using model "youse"
    Then the response should be an error with circuit_breaker_open
    And the message should indicate temporary unavailability

  Scenario: Circuit breaker closed allows normal operation
    Given the circuit breaker for model "youse" is closed
    When a user sends a chat request using model "youse"
    Then the response status should be 200

  Scenario: Daily token limit exceeded rejects request
    Given the daily token budget for the user/model is exceeded
    When a user sends a chat request
    Then the response should be an error indicating cost budget exceeded
    And the stream should not open

  Scenario: Within budget allows normal operation
    Given the daily token budget is not exceeded
    When a user sends a chat request
    Then the response status should be 200
