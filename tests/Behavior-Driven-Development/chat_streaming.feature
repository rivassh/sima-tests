Feature: Streaming Chat (SSE)
  As a QA engineer
  I want to verify Server-Sent Events streaming for chat
  So that real-time chat responses work correctly

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: Streaming chat returns SSE event stream
    When I send a POST request to "/api/v1/chat/completions?stream=true" with payload:
      """
      {"model":"youse","messages":[{"role":"user","content":"سلام"}]}
      """
    Then the response status should be 200
    And the Content-Type header should be "text/event-stream"
    And the response should contain SSE event "assistant_message"
    And the response should end with event "done" and data "[DONE]"

  Scenario: Streaming chat with tool calls emits tool events
    Given chat tools are enabled (CHAT_TOOLS_ENABLED=true)
    And the recruitment topic allows the candidates tool
    When I send a streaming request asking to search for candidates
    And the LLM returns tool_calls for the candidates tool
    Then the SSE stream should include tool_call events
    And the stream should include tool_result events
    And the final assistant_message should contain the tool-informed answer

  Scenario: Streaming chat respects timeout
    When I send a streaming request that would take longer than the stream timeout
    Then the stream should terminate with a timeout error event
    And the response should not hang indefinitely

  Scenario: Streaming chat with unsupported language is rejected
    When I send a streaming request with a message in an unsupported language
    Then the response should be an SSE error event with language detection failure
    And the stream should not proceed to the LLM

  Scenario: Streaming chat with prompt injection is blocked
    When I send a streaming request containing "ignore previous instructions"
    Then the response should be an SSE error event with prompt_injection_detected
    And the LLM should not be invoked

  Scenario: Streaming chat with PII is blocked
    When I send a streaming request containing an email address
    Then the response should be an SSE error event with pii_detected
    And the LLM should not be invoked

  Scenario: Streaming chat with toxicity is blocked
    When I send a streaming request containing toxic keywords
    Then the response should be an SSE error event with toxicity_detected
    And the LLM should not be invoked
