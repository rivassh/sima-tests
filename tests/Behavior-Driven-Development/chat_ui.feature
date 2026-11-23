Feature: Frontend Chat UI
  As a QA engineer
  I want to verify the chat frontend pages
  So that users can access the chat interface

  Background:
    Given a user is authenticated
    And the chat API base URL is configured

  Scenario: Chat page loads without chat ID starts a new chat
    When I visit /chat
    Then the page should load the chat view
    And a new chat should be initialized

  Scenario: Chat page with chat ID loads existing conversation
    Given a conversation exists with id "uuid-123"
    When I visit /chat/uuid-123
    Then the page should load the existing conversation
    And the initial chat ID should be set to uuid-123

  Scenario: Chat history page loads
    When I visit /chat/history
    Then the chat-history view should load
    And the page should read the token from localStorage

  Scenario: Chat history redirects to login on 401
    Given a user is not authenticated
    When I visit /chat/history
    And the API returns 401
    Then the page should redirect to /chat?auth=1
