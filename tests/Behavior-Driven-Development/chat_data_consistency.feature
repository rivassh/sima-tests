Feature: Data Consistency
  As a QA engineer
  I want to verify database consistency for chat data
  So that chat records are stored correctly

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And the chat API base URL is configured

  Scenario: Conversation slug_id is UUID
    Given a new conversation is created
    When I check the slug_id field
    Then it should be a valid UUID format

  Scenario: Message role is valid
    Given a message is stored in chat_messages
    When I check the role field
    Then it should be either "user" or "assistant"

  Scenario: Conversation list query does not cause N+1
    Given a user has many conversations with many messages
    When they request the conversation list
    Then the query should not execute N+1 queries for message counts
    And the response should be fast
