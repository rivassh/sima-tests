Feature: JobVision Data Collection
  As a QA engineer
  I want to verify JobVision data collection endpoints
  So that data collection jobs can be dispatched and monitored

  Background:
    Given the chat API base URL is configured

  Scenario: Collect endpoint dispatches collection job
    Given a user with hr.candidates.collect permission is authenticated
    When they send a POST request to "/api/v1/chat/collect"
    Then the response status should be 200
    And the response should contain success=true
    And the response should indicate the job was dispatched to the queue

  Scenario: Collect endpoint respects lock (concurrent collection blocked)
    Given a JobVision collection is already in progress
    When a user sends a POST request to "/api/v1/chat/collect"
    Then the response status should be 409
    And the response should indicate an operation is in progress

  Scenario: Collect endpoint without permission returns 403
    Given a user without hr.candidates.collect permission is authenticated
    When they send a POST request to "/api/v1/chat/collect"
    Then the response status should be 403

  Scenario: Collect status endpoint returns progress snapshot
    Given a JobVision collection job has been dispatched
    When I send a GET request to "/api/v1/chat/collect/status"
    Then the response status should be 200
    And the response should contain data with current, total, and remaining

  Scenario: Collect status when no job is running returns zero progress
    Given no JobVision collection job is running
    When I send a GET request to "/api/v1/chat/collect/status"
    Then the response status should be 200
    And data.current should be 0
    And data.total should be 0
    And data.remaining should be 0

  Scenario: Collect endpoint failure returns 500
    Given the queue is unavailable or job dispatch fails
    When a user sends a POST request to "/api/v1/chat/collect"
    Then the response status should be 500
    And the response should contain an error message
