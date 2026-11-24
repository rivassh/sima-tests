Feature: Conversation History
  As a QA engineer
  I want to verify conversation history endpoints
  So that users can list and retrieve their chat conversations

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: List conversations returns user's threads
    Given the user has 3 existing conversations in the database
    When I send a GET request to "/api/v1/chat/conversations"
    Then the response status should be 200
    And the response should contain 3 conversation objects
    And each conversation should have id, slug_id, title, message_count, last_message_at, created_at

  Scenario: List conversations is limited by max_turns config
    Given a user has 25 conversations
    When I send a GET request to "/api/v1/chat/conversations"
    Then the response should return at most 20 conversations

  Scenario: List conversations ordered by most recent first
    Given a user has multiple conversations with different created_at timestamps
    When I send a GET request to "/api/v1/chat/conversations"
    Then the conversations should be ordered by id descending

  Scenario: List conversations for user with no conversations returns empty array
    Given a user is authenticated with no conversations
    When I send a GET request to "/api/v1/chat/conversations"
    Then the response status should be 200
    And the response data should be an empty array

  Scenario: Get conversation messages returns message history
    Given a user owns conversation with id 5
    And the conversation has messages with roles user and assistant
    When I send a GET request to "/api/v1/chat/conversations/5"
    Then the response status should be 200
    And the response should contain messages ordered by created_at ascending
    And each message should have id, conversation_id, role, content, metadata, created_at

  Scenario: Get conversation messages limited by max_turns
    Given a conversation has 25 messages
    When I send a GET request to "/api/v1/chat/conversations/{id}"
    Then the response should return at most 20 messages

  Scenario: Get non-existent conversation returns 404
    When I send a GET request to "/api/v1/chat/conversations/999999"
    Then the response status should be 404

  Scenario: Get conversation by slug_id works
    Given a conversation has slug_id "550e8400-e29b-41d4-a716-446655440000"
    When I send a GET request to "/api/v1/chat/conversations/550e8400-e29b-41d4-a716-446655440000"
    Then the response status should be 200

  Scenario: User can only see their own conversations in list
    Given user A has 2 conversations and user B has 3 conversations
    When user A requests the conversation list
    Then only user A's 2 conversations should be returned
