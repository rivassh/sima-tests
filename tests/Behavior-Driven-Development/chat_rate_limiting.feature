Feature: Rate Limiting
  As a QA engineer
  I want to verify rate limiting on chat endpoints
  So that excessive requests are throttled

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: Chat completions endpoint is rate limited
    When I send excessive requests to "/api/v1/chat/completions"
    Then the response should eventually return 429 Too Many Requests

  Scenario: Chat query endpoint is rate limited
    When I send excessive requests to "/api/v1/chat/query"
    Then the response should eventually return 429 Too Many Requests
