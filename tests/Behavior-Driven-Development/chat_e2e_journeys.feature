Feature: End-to-End Chat User Journeys
  As a QA engineer
  I want to verify complete chat user journeys
  So that real-world scenarios work end to end

  Background:
    Given the chat API base URL is configured

  Scenario: User starts chat, asks about jobs, views history
    Given a user is authenticated
    When they send a chat message "What active jobs do we have?"
    And the assistant responds with job listings
    And they send a follow-up "Show me candidates for the Laravel developer role"
    And the candidates tool returns matching candidates
    Then the conversation should be persisted with all messages
    When they request GET /api/v1/chat/conversations
    Then the conversation should appear in the list
    When they request GET /api/v1/chat/conversations/{id}
    Then all messages including tool results should be visible

  Scenario: HR user collects JobVision data and monitors progress
    Given an HR user is authenticated with hr.candidates.collect permission
    When they trigger POST /api/v1/chat/collect
    And the job is dispatched successfully
    Then they poll GET /api/v1/chat/collect/status
    And the progress should show current, total, and remaining
    And when complete, remaining should be 0

  Scenario: Admin stores token then HR collects data
    Given an admin stores a valid JobVision token
    When an HR user triggers data collection
    Then the crawler should use the stored token
    And collection should proceed without token errors
