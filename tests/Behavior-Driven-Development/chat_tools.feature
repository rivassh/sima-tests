Feature: Tool Calling
  As a QA engineer
  I want to verify chat tool calling (candidates, screen_candidate)
  So that the assistant can use tools to answer user queries

  Background:
    Given a user is authenticated with a valid Sanctum bearer token
    And chat tools are enabled (CHAT_TOOLS_ENABLED=true)
    And the chat API base URL is configured

  Scenario: Candidate search invokes candidates tool
    Given the recruitment topic allows the candidates tool
    When I send a message "Find candidates for a mechanical engineer role"
    Then the LLM should call the candidates tool
    And the response should contain candidate search results
    And the assistant should synthesize the tool results into a final answer

  Scenario: Candidate search with skills extracts requirements
    When I send a message "Show me candidates with Python and Django experience"
    Then the system should extract Python and Django as skill requirements
    And the candidates tool should be called with those requirements
    And the results should match the skills

  Scenario: Candidate search in Persian
    When I send a message "کارجویان مرتبط با مهندسی مکانیک را پیدا کن"
    Then the system should handle the Persian query
    And return relevant mechanical engineer candidates

  Scenario: Tool not allowed for topic degrades to RAG
    Given the selected topic does not allow the candidates tool
    When I send a message asking to search for candidates
    Then the response should degrade to a normal RAG answer
    And should not return a 403 tool authorization error

  Scenario: Screen candidate with valid candidate_id
    Given a candidate exists with a valid UUID
    When I ask to screen that candidate for a job
    Then the screen_candidate tool should be called with the valid candidate_id
    And the response should contain screening results

  Scenario: Screen candidate with placeholder candidate_id is rejected
    When the LLM emits a placeholder candidate_id like "UUID of the candidate"
    Then the tool should validate the candidate_id is a real UUID
    And return an error instead of querying the database
    And the turn should not crash

  Scenario: Screen candidate validates job_requirements
    When the screen_candidate tool is called with empty or invalid job_requirements
    Then the tool should return an error
    And should not query the database
