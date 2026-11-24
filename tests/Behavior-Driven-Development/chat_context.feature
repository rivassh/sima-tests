Feature: Conversation Context and Persistence
  As a QA engineer
  I want to verify conversation context and persistence
  So that follow-up questions understand context and history is saved

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: Conversation history is replayed with each prompt
    Given a conversation has previous turns (user + assistant messages)
    When the user sends a follow-up message with conversation_id
    Then the system should include previous turns in the prompt context
    And the assistant should reference earlier parts of the conversation

  Scenario: Follow-up question understands context
    Given a user previously asked about "active jobs in Isfahan"
    When they send a follow-up "زیر 30 سال"
    Then the system should understand this refines the previous query
    And return candidates/jobs in Isfahan under 30 years old

  Scenario: Conversation is persisted to database
    Given a user sends a chat message with conversation_id
    When the response is generated
    Then the user message and assistant response should be stored in chat_messages
    And the conversation should be retrievable via GET /api/v1/chat/conversations/{id}

  Scenario: New conversation created when no conversation_id provided
    When a user sends a chat message without conversation_id
    Then a new ChatConversation record should be created
    And messages should be associated with the new conversation

  Scenario: Conversation title remains null
    Given a conversation is created
    When I check the conversation record
    Then title should be NULL

  Scenario: Chat messages have correct timestamps
    Given a conversation has multiple messages
    When I check created_at for messages in the same conversation
    Then timestamps should not all be identical

  Scenario: Conversation slug_id is UUID
    Given a new conversation is created
    When I check the slug_id field
    Then it should be a valid UUID format

  Scenario: Message role is valid
    Given a message is stored in chat_messages
    When I check the role field
    Then it should be either "user" or "assistant"
